<?php

namespace chriskacerguis\RestServer\Traits;

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * HTTP digest authentication, using signed nonces that expire.
 */
trait AuthenticatesWithDigest
{
    /**
     * Prepares for digest authentication.
     *
     * @return void
     */
    protected function _prepare_digest_auth()
    {
        // If whitelist is enabled it has the first chance to kick them out
        if ($this->config->item('rest_ip_whitelist_enabled')) {
            $this->_check_whitelist_auth();
        }

        // We need to test which server authentication variable to use,
        // because the PHP ISAPI module in IIS acts different from CGI
        $digest_string = $this->input->server('PHP_AUTH_DIGEST');
        if ($digest_string === null) {
            $digest_string = $this->input->server('HTTP_AUTHORIZATION');
            if (is_string($digest_string) && stripos($digest_string, 'digest ') === 0) {
                $digest_string = substr($digest_string, 7);
            }
        }

        // Ask for credentials if none were given
        if (!is_string($digest_string) || $digest_string === '') {
            $this->_force_login($this->_create_digest_nonce());
        }

        $digest = $this->_parse_digest_header($digest_string);

        // Every field used below must be present, and only qop=auth is supported
        foreach (['username', 'nonce', 'uri', 'nc', 'cnonce', 'qop', 'response'] as $field) {
            if (!isset($digest[$field]) || $digest[$field] === '') {
                $this->_force_login($this->_create_digest_nonce());
            }
        }

        if ($digest['qop'] !== 'auth') {
            $this->_force_login($this->_create_digest_nonce());
        }

        // The nonce must be one this server issued, and recently. Without this check a captured
        // Authorization header could be replayed forever.
        $nonce_status = $this->_check_digest_nonce($digest['nonce']);
        if ($nonce_status !== 'valid') {
            $this->digest_nonce_stale = ($nonce_status === 'stale');
            $this->_force_login($this->_create_digest_nonce());
        }

        // The signed uri must be the one actually requested, otherwise a response captured for one
        // endpoint could be replayed against another
        if ($digest['uri'] !== (string) $this->input->server('REQUEST_URI')) {
            $this->_force_login($this->_create_digest_nonce());
        }

        // For digest authentication the library function should return already stored md5(username:restrealm:password)
        // for that username, see rest.php::auth_library_function config
        $ha1 = $this->_check_login($digest['username'], true);
        if (!is_string($ha1) || !preg_match('/^[0-9a-f]{32}$/i', $ha1)) {
            $this->_force_login($this->_create_digest_nonce());
        }

        $ha2 = md5(strtoupper($this->request->method).':'.$digest['uri']);
        $valid_response = md5(strtolower($ha1).':'.$digest['nonce'].':'.$digest['nc'].':'.$digest['cnonce'].':'.$digest['qop'].':'.$ha2);

        // Constant-time comparison of the expected and supplied responses
        if (!hash_equals($valid_response, strtolower($digest['response']))) {
            $this->_error_response($this->lang->line('text_rest_invalid_credentials'), self::HTTP_UNAUTHORIZED);
        }
    }

    /**
     * Parse the parameters of a Digest Authorization header.
     *
     * @param string $digest_string e.g. username="admin", nonce="...", uri="/api/users"
     *
     * @return array Parameter name => value; the first occurrence of a name wins
     */
    protected function _parse_digest_header($digest_string)
    {
        $matches = [];
        preg_match_all('@(\w+)\s*=\s*(?:"((?:[^"\\\\]|\\\\.)*)"|([^\s,]*))@', $digest_string, $matches, PREG_SET_ORDER);

        $digest = [];
        foreach ($matches as $match) {
            $name = strtolower($match[1]);
            if (!isset($digest[$name])) {
                // Quoted values may contain escaped characters, e.g. \" inside a username
                $digest[$name] = isset($match[3]) && $match[3] !== '' ? $match[3] : preg_replace('/\\\\(.)/s', '$1', $match[2]);
            }
        }

        return $digest;
    }

    /**
     * The key used to sign digest nonces, derived from CodeIgniter's encryption_key.
     *
     * @return string|null NULL when no encryption_key is configured
     */
    private function _digest_nonce_key()
    {
        $encryption_key = (string) $this->config->item('encryption_key');
        if ($encryption_key === '') {
            return null;
        }

        return hash_hmac('sha256', 'rest-server-digest-nonce', $encryption_key, true);
    }

    /**
     * Create a nonce for a digest challenge: an issue time signed with a server-side key, so it
     * can be verified later without storing state.
     *
     * @return string
     */
    protected function _create_digest_nonce()
    {
        $key = $this->_digest_nonce_key();
        if ($key === null) {
            // Without a key a nonce cannot be verified, so digest authentication fails closed
            log_message('error', 'Digest authentication requires $config[\'encryption_key\'] to be set');

            return bin2hex(random_bytes(16));
        }

        $issued = (string) time();
        $random = bin2hex(random_bytes(8));

        return $issued.'.'.$random.'.'.hash_hmac('sha256', $issued.'.'.$random, $key);
    }

    /**
     * Verify a nonce returned by the client.
     *
     * @param string $nonce
     *
     * @return string 'valid', 'stale' (signed by us but expired) or 'invalid'
     */
    protected function _check_digest_nonce($nonce)
    {
        $key = $this->_digest_nonce_key();
        $parts = explode('.', $nonce);

        if ($key === null || count($parts) !== 3 || !ctype_digit($parts[0])) {
            return 'invalid';
        }

        list($issued, $random, $signature) = $parts;
        if (!hash_equals(hash_hmac('sha256', $issued.'.'.$random, $key), $signature)) {
            return 'invalid';
        }

        $lifetime = (int) ($this->config->item('rest_digest_nonce_lifetime') ?: 300);
        $age = time() - (int) $issued;

        return ($age >= 0 && $age <= $lifetime) ? 'valid' : 'stale';
    }
}
