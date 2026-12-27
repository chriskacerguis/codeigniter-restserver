<?php

namespace chriskacerguis\RestServer\Traits;

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Login checks: basic, session and library authentication, and the per-method overrides.
 */
trait AuthenticatesRequests
{
    /**
     * Check if there is a specific auth type set for the current class/method/HTTP-method being called.
     *
     * @return bool
     */
    protected function _auth_override_check()
    {
        $http_method = $this->request->method;

        // Match the rules against the method that will really run, resolved the same way as in _remap()
        $requested = $this->_strip_format_extension($this->router->method);
        $method = $requested;
        if ($this->_find_handler($requested.'_'.$http_method) === null && $this->_find_handler('index_'.$http_method) !== null) {
            $method = 'index';
        }

        $by_method = $this->_lookup($this->config->item('auth_override_class_method'), $this->router->class);
        $by_http_method = $this->_lookup($this->config->item('auth_override_class_method_http'), $this->router->class);

        // The first override wins, checked in this order (same order as previous releases)
        $candidates = [
            $this->_lookup($by_method, '*'),
            $this->_lookup($by_method, $method),
            $this->_lookup($this->_lookup($by_http_method, '*'), $http_method),
            $this->_lookup($this->_lookup($by_http_method, $method), $http_method),
        ];

        // A rule for the requested name still applies if index is about to run instead,
        // but it must not open index up
        if ($method !== $requested) {
            foreach ([
                $this->_lookup($by_method, $requested),
                $this->_lookup($this->_lookup($by_http_method, $requested), $http_method),
            ] as $auth_type) {
                $candidates[] = $auth_type === 'none' ? null : $auth_type;
            }
        }

        foreach ($candidates as $auth_type) {
            if (!empty($auth_type)) {
                $this->_apply_auth_override($auth_type);

                return true;
            }
        }

        return false;
    }

    /**
     * Run the authentication check for an override value from the config.
     *
     * @param string $auth_type One of 'none', 'basic', 'digest', 'session' or 'whitelist'
     *
     * @return void
     */
    private function _apply_auth_override($auth_type)
    {
        switch ($auth_type) {
            case 'none':
                break;
            case 'basic':
                $this->_prepare_basic_auth();
                break;
            case 'digest':
                $this->_prepare_digest_auth();
                break;
            case 'session':
                $this->_check_php_session();
                break;
            case 'whitelist':
            case 'white-list': // the spelling used by the config documentation in earlier releases
                $this->_check_whitelist_auth();
                break;
            default:
                $this->_deny_unknown_auth($auth_type);
        }
    }

    /**
     * Refuse the request when the config names an authentication type that does not exist, so that a
     * typing mistake cannot leave an endpoint unprotected.
     *
     * @param mixed $auth_type
     *
     * @return void
     */
    private function _deny_unknown_auth($auth_type)
    {
        log_message('error', 'Unknown REST authentication type in the config: '.json_encode($auth_type));

        $this->_error_response($this->lang->line('text_rest_unauthorized'), self::HTTP_UNAUTHORIZED);
    }

    /**
     * Check if the user is logged in.
     *
     * Digest authentication calls this with $password === TRUE and expects back the stored
     * md5(username:realm:password) hash for the user, or FALSE if the user is unknown.
     *
     * @param string      $username The user's name
     * @param bool|string $password The user's password, or TRUE for a digest lookup
     *
     * @return bool|string
     */
    protected function _check_login($username = null, $password = false)
    {
        // Control characters are not allowed in usernames (RFC 7617) and could forge log lines
        if (!is_string($username) || $username === '' || preg_match('/[\x00-\x1F\x7F]/', $username)) {
            return false;
        }

        $auth_source = strtolower((string) $this->config->item('auth_source'));
        $valid_logins = (array) $this->config->item('rest_valid_logins');

        if ($password === true) {
            // Digest: there is no password, only a lookup of the stored HA1 for this user
            if ($auth_source === 'library') {
                log_message('debug', "Performing Library digest lookup for $username");

                return $this->_perform_library_auth($username, true);
            }

            if ($auth_source === 'ldap') {
                // LDAP cannot provide md5(username:realm:password), so digest cannot be verified
                log_message('error', 'Digest authentication is not supported with auth_source "ldap"');

                return false;
            }

            // An unknown user must fail. Hashing an empty password for them would let anyone
            // authenticate as a non-existent user with a blank password.
            if (!isset($valid_logins[$username]) || !is_string($valid_logins[$username])) {
                return false;
            }

            return md5($username.':'.$this->config->item('rest_realm').':'.$valid_logins[$username]);
        }

        if (!is_string($password)) {
            return false;
        }

        if ($auth_source === 'ldap') {
            log_message('debug', "Performing LDAP authentication for $username");

            return $this->_perform_ldap_auth($username, $password);
        }

        if ($auth_source === 'library') {
            log_message('debug', "Performing Library authentication for $username");

            return $this->_perform_library_auth($username, $password);
        }

        if (!isset($valid_logins[$username]) || !is_string($valid_logins[$username])) {
            return false;
        }

        // Constant-time comparison, so response timing does not reveal the password
        return hash_equals($valid_logins[$username], $password);
    }

    /**
     * Perform Library Authentication - Override this function to change the way the library is called.
     *
     * @param string $username The username to validate
     * @param string $password The password to validate
     *
     * @return bool
     */
    protected function _perform_library_auth($username = '', $password = null)
    {
        if (empty($username)) {
            log_message('error', 'Library Auth: Failure, empty username');

            return false;
        }

        $auth_library_class = strtolower($this->config->item('auth_library_class'));
        $auth_library_function = strtolower($this->config->item('auth_library_function'));

        if (empty($auth_library_class)) {
            log_message('debug', 'Library Auth: Failure, empty auth_library_class');

            return false;
        }

        if (empty($auth_library_function)) {
            log_message('debug', 'Library Auth: Failure, empty auth_library_function');

            return false;
        }

        if (is_callable([$auth_library_class, $auth_library_function]) === false) {
            $this->load->library($auth_library_class);
        }

        return $this->{$auth_library_class}->$auth_library_function($username, $password);
    }

    /**
     * Check to see if the user is logged in with a PHP session key.
     *
     * @return void
     */
    protected function _check_php_session()
    {
        // If whitelist is enabled it has the first chance to kick them out
        if ($this->config->item('rest_ip_whitelist_enabled')) {
            $this->_check_whitelist_auth();
        }

        // Load library session of CodeIgniter
        $this->load->library('session');

        // Get the auth_source config item
        $key = $this->config->item('auth_source');

        // If false, then the user isn't logged in. Without a name, userdata() would return the whole session
        if (!is_string($key) || $key === '' || !$this->session->userdata($key)) {
            // Display an error response
            $this->_error_response($this->lang->line('text_rest_unauthorized'), self::HTTP_UNAUTHORIZED);
        }
    }

    /**
     * Prepares for basic authentication.
     *
     * @return void
     */
    protected function _prepare_basic_auth()
    {
        // If whitelist is enabled it has the first chance to kick them out
        if ($this->config->item('rest_ip_whitelist_enabled')) {
            $this->_check_whitelist_auth();
        }

        // Returns NULL if the SERVER variables PHP_AUTH_USER and HTTP_AUTHENTICATION don't exist
        $username = $this->input->server('PHP_AUTH_USER');
        $http_auth = $this->input->server('HTTP_AUTHENTICATION') ?: $this->input->server('HTTP_AUTHORIZATION');

        $password = null;
        if ($username !== null) {
            $password = $this->input->server('PHP_AUTH_PW');
        } elseif ($http_auth !== null && stripos($http_auth, 'basic ') === 0) {
            // Some servers (e.g. CGI) do not populate PHP_AUTH_USER, so decode the header ourselves.
            // Split on the first colon only: the password itself may contain colons (RFC 7617)
            $credentials = explode(':', (string) base64_decode(substr($http_auth, 6), true), 2);
            if (count($credentials) === 2) {
                list($username, $password) = $credentials;
            }
        }

        // Check if the user is logged into the system. Anything but a positive answer is a failure:
        // an authentication library may well return NULL or 0 for an unknown user
        if (!$this->_check_login($username, $password)) {
            $this->_force_login();
        }
    }

    /**
     * Force logging in by setting the WWW-Authenticate header.
     *
     * @param string $nonce A server-specified data string which should be uniquely generated
     *                      each time
     *
     * @return void
     */
    protected function _force_login($nonce = '')
    {
        $rest_auth = strtolower((string) $this->config->item('rest_auth'));
        $rest_realm = $this->config->item('rest_realm');
        if ($rest_auth === 'basic') {
            // See http://tools.ietf.org/html/rfc2617#page-5
            header('WWW-Authenticate: Basic realm="'.$rest_realm.'"');
        } elseif ($rest_auth === 'digest') {
            // See http://tools.ietf.org/html/rfc2617#page-18
            header(
                'WWW-Authenticate: Digest realm="'.$rest_realm
                .'", qop="auth", nonce="'.$nonce
                .'", opaque="'.md5($rest_realm).'"'
                .($this->digest_nonce_stale ? ', stale=true' : '')
            );
        }

        if ($this->config->item('strict_api_and_auth') === true) {
            $this->is_valid_request = false;
        }

        // Display an error response
        $this->_error_response($this->lang->line('text_rest_unauthorized'), self::HTTP_UNAUTHORIZED);
    }
}
