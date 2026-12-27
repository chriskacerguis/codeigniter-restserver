<?php

/*
 * A fake LDAP directory. PHP looks for functions in the calling namespace first, so these are used
 * instead of the ldap extension, which does not need to be installed.
 *
 * REST_TEST_OPTIONS['ldap'] holds 'users' (uid => password) and optionally 'fail', the step that fails.
 */

namespace chriskacerguis\RestServer\Traits;

const LDAP_OPT_NETWORK_TIMEOUT = 20485;
const LDAP_ESCAPE_FILTER = 1;

function ldap_fails($step)
{
    return (REST_TEST_OPTIONS['ldap']['fail'] ?? '') === $step;
}

function ldap_connect($host, $port)
{
    return ldap_fails('connect') ? false : 'connection';
}

function ldap_set_option($connection, $option, $value)
{
    return true;
}

function ldap_bind($connection, $dn, $password)
{
    if ($dn === 'cn=service') {
        return !ldap_fails('service') && $password === 'service-password';
    }

    // Like many real servers, accept an empty password as an "unauthenticated bind"
    preg_match('/^uid=(.*),dc=example$/', $dn, $match);

    return $password === '' || REST_TEST_OPTIONS['ldap']['users'][$match[1]] === $password;
}

function ldap_escape($value, $ignore, $flags)
{
    return str_replace(['\\', '*', '(', ')', "\0"], ['\5c', '\2a', '\28', '\29', '\00'], $value);
}

function ldap_search($connection, $base, $filter)
{
    if (ldap_fails('search')) {
        return false;
    }

    // Only the wildcard is supported: that is what an injected username would use
    return array_values(array_filter(array_keys(REST_TEST_OPTIONS['ldap']['users']), function ($uid) use ($filter) {
        return fnmatch(substr($filter, 4), $uid, FNM_NOESCAPE);
    }));
}

function ldap_count_entries($connection, $result)
{
    return count($result);
}

function ldap_first_entry($connection, $result)
{
    return ldap_fails('entry') ? false : $result[0];
}

function ldap_get_dn($connection, $entry)
{
    return ldap_fails('dn') ? false : 'uid='.$entry.',dc=example';
}

function ldap_close($connection)
{
    return true;
}
