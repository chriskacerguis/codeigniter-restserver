<?php

namespace chriskacerguis\RestServer\Traits;

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * LDAP authentication.
 */
trait AuthenticatesWithLdap
{
    /**
     * Perform LDAP Authentication.
     *
     * @param string $username The username to validate
     * @param string $password The password to validate
     *
     * @return bool
     */
    protected function _perform_ldap_auth($username = '', $password = null)
    {
        if (!is_string($username) || $username === '') {
            log_message('debug', 'LDAP Auth: failure, empty username');

            return false;
        }

        // An empty password makes ldap_bind() perform an "unauthenticated bind" (RFC 4513 5.1.2),
        // which many directory servers report as a success. Never let it through.
        if (!is_string($password) || $password === '') {
            log_message('debug', 'LDAP Auth: failure, empty password');

            return false;
        }

        log_message('debug', 'LDAP Auth: Loading configuration');

        $this->config->load('ldap', true);

        $ldap = [
            'timeout' => $this->config->item('timeout', 'ldap'),
            'host'    => $this->config->item('server', 'ldap'),
            'port'    => $this->config->item('port', 'ldap'),
            'rdn'     => $this->config->item('binduser', 'ldap'),
            'pass'    => $this->config->item('bindpw', 'ldap'),
            'basedn'  => $this->config->item('basedn', 'ldap'),
        ];

        log_message('debug', 'LDAP Auth: Connect to '.(isset($ldap['host']) ? $ldap['host'] : '[ldap not configured]'));

        // Connect to the ldap server
        $ldapconn = ldap_connect($ldap['host'], $ldap['port']);
        if (!$ldapconn) {
            log_message('error', 'LDAP Auth: could not connect to '.$ldap['host']);

            return false;
        }

        log_message('debug', 'Setting timeout to '.$ldap['timeout'].' seconds');

        ldap_set_option($ldapconn, LDAP_OPT_NETWORK_TIMEOUT, $ldap['timeout']);

        log_message('debug', 'LDAP Auth: Binding to '.$ldap['host'].' with dn '.$ldap['rdn']);

        // Binding to the ldap server with the service account
        if (@ldap_bind($ldapconn, $ldap['rdn'], $ldap['pass']) === false) {
            log_message('error', 'LDAP Auth: bind was unsuccessful');
            ldap_close($ldapconn);

            return false;
        }

        log_message('debug', 'LDAP Auth: bind successful');

        // Escape the username so it cannot inject filter syntax such as wildcards or extra clauses
        $filter = 'uid='.ldap_escape($username, '', LDAP_ESCAPE_FILTER);

        $user_dn = $this->_ldap_find_user_dn($ldapconn, $ldap['basedn'], $filter);
        if ($user_dn === null) {
            ldap_close($ldapconn);

            return false;
        }

        // User found, now authenticate as that user
        if (@ldap_bind($ldapconn, $user_dn, $password) === false) {
            log_message('error', 'LDAP Auth: Failure, username/password did not match: '.$user_dn);
            ldap_close($ldapconn);

            return false;
        }

        log_message('debug', 'LDAP Auth: Success '.$user_dn.' authenticated successfully');

        $this->_user_ldap_dn = $user_dn;

        ldap_close($ldapconn);

        return true;
    }

    /**
     * Find the distinguished name of the single entry matching an (already escaped) LDAP filter.
     *
     * @param resource|\LDAP\Connection $ldapconn
     * @param string                    $basedn
     * @param string                    $filter
     *
     * @return string|null The DN, or NULL if there is not exactly one match
     */
    private function _ldap_find_user_dn($ldapconn, $basedn, $filter)
    {
        if (($res_id = ldap_search($ldapconn, $basedn, $filter)) === false) {
            log_message('error', 'LDAP Auth: search failed for '.$filter);

            return null;
        }

        if (ldap_count_entries($ldapconn, $res_id) !== 1) {
            log_message('error', 'LDAP Auth: Failure, '.$filter.' did not match exactly one entry');

            return null;
        }

        if (($entry_id = ldap_first_entry($ldapconn, $res_id)) === false) {
            log_message('error', 'LDAP Auth: Failure, entry of search result could not be fetched');

            return null;
        }

        if (($user_dn = ldap_get_dn($ldapconn, $entry_id)) === false) {
            log_message('error', 'LDAP Auth: Failure, user-dn could not be fetched');

            return null;
        }

        return $user_dn;
    }
}
