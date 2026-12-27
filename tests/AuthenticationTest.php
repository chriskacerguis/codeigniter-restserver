<?php

namespace chriskacerguis\RestServer\Tests;

class AuthenticationTest extends RequestTestCase
{
    const USERS = ['auth_source' => '', 'rest_valid_logins' => ['alice' => 'se:cret']];
    const BASIC = ['rest_auth' => 'basic'] + self::USERS;
    const LIBRARY = ['auth_source' => 'library', 'auth_library_class' => 'accounts', 'auth_library_function' => 'check'];

    public function testBasicAsksForAPassword()
    {
        $response = $this->request('/items/open', ['config' => self::BASIC]);
        $this->assertRefused(401, 'Unauthorized', $response);
        $this->assertSame('Basic realm="REST API"', $response->header('WWW-Authenticate'));
    }

    public function testBasicLogin()
    {
        $options = ['config' => self::BASIC, 'headers' => self::basic('alice', 'se:cret')];
        $this->assertRan('open', $this->request('/items/open', $options));
        // Some servers do not have PHP split the header, and leave it to the library
        $this->assertRan('open', $this->request('/items/open', $options + ['unset' => ['PHP_AUTH_USER', 'PHP_AUTH_PW']]));
    }

    /**
     * @dataProvider badLogins
     */
    public function testBasicRefuses($authorization)
    {
        $this->assertRefused(401, 'Unauthorized', $this->request('/items/open', [
            'config' => self::BASIC,
            'server' => ['HTTP_AUTHENTICATION' => $authorization],
        ]));
    }

    public function badLogins()
    {
        return [
            'wrong password'     => ['Basic '.base64_encode('alice:nope')],
            'unknown user'       => ['Basic '.base64_encode('bob:se:cret')],
            'no separator'       => ['Basic '.base64_encode('alice')],
            'control characters' => ['Basic '.base64_encode("alice\n:se:cret")],
            'other scheme'       => ['Bearer abc'],
        ];
    }

    public function testLibraryLogin()
    {
        $config = ['rest_auth' => 'basic'] + self::LIBRARY;
        $this->assertRan('open', $this->request('/items/open', ['config' => $config, 'headers' => self::basic('alice', 'secret')]));
        $this->assertSame(401, $this->request('/items/open', ['config' => $config, 'headers' => self::basic('alice', 'nope')])->status);
        // The library returns NULL for unknown users, which must not count as a login
        $this->assertSame(401, $this->request('/items/open', ['config' => $config, 'headers' => self::basic('bob', 'secret')])->status);
    }

    /**
     * @dataProvider incompleteLibraries
     */
    public function testIncompleteLibraryConfigIsRefused($config)
    {
        $config += ['rest_auth' => 'basic'] + self::LIBRARY;
        $this->assertSame(401, $this->request('/items/open', ['config' => $config, 'headers' => self::basic('alice', 'secret')])->status);
        // "0" is empty to PHP
        $this->assertSame(401, $this->request('/items/open', ['config' => $config, 'headers' => self::basic('0', 'secret')])->status);
    }

    public function incompleteLibraries()
    {
        return ['no class' => [['auth_library_class' => '']], 'no function' => [['auth_library_function' => '']]];
    }

    public function testSessionLogin()
    {
        $config = ['rest_auth' => 'session', 'auth_source' => 'user'];
        $this->assertRefused(401, 'Unauthorized', $this->request('/items/open', ['config' => $config]));

        preg_match('/session=[^;]+/', $this->request('/login')->header('Set-Cookie'), $cookie);
        $options = ['headers' => ['Cookie' => $cookie[0]]];
        $this->assertRan('open', $this->request('/items/open', $options + ['config' => $config]));
        $this->assertSame(401, $this->request('/items/open', $options + ['config' => ['auth_source' => null] + $config])->status);
        $this->assertRefused(401, 'IP unauthorized', $this->request('/items/open', $options + [
            'config' => $config + ['rest_ip_whitelist_enabled' => true],
        ]));
    }

    /**
     * @dataProvider ldapLogins
     */
    public function testLdapLogin($username, $password, $fail, $status, $log)
    {
        $response = $this->request('/items/request', [
            'config'  => ['rest_auth' => 'basic', 'auth_source' => 'ldap'],
            'headers' => self::basic($username, $password),
            // PHP versions differ in how they report an empty password, so have the library read the header
            'unset'   => ['PHP_AUTH_USER', 'PHP_AUTH_PW'],
            'ldap'    => ['users' => ['alice' => 'secret', 'bob' => 'hunter2'], 'fail' => $fail],
        ]);
        $this->assertSame($status, $response->status, $response->body);
        $this->assertStringContainsString($log, $this->appLog());
        if ($status === 200) {
            $this->assertSame('uid=alice,dc=example', $response->json()['ldap_dn']);
        }
    }

    public function ldapLogins()
    {
        return [
            'correct'               => ['alice', 'secret', null, 200, 'authenticated successfully'],
            'wrong password'        => ['alice', 'nope', null, 401, 'did not match: uid=alice'],
            'empty password'        => ['alice', '', null, 401, 'empty password'],
            'unknown user'          => ['carol', 'x', null, 401, 'did not match exactly one entry'],
            'injected wildcard'     => ['al*', 'secret', null, 401, 'uid=al\2a did not match'],
            'no connection'         => ['alice', 'secret', 'connect', 401, 'could not connect'],
            'service account fails' => ['alice', 'secret', 'service', 401, 'bind was unsuccessful'],
            'search fails'          => ['alice', 'secret', 'search', 401, 'search failed'],
            'entry fails'           => ['alice', 'secret', 'entry', 401, 'entry of search result'],
            'dn fails'              => ['alice', 'secret', 'dn', 401, 'user-dn could not be fetched'],
        ];
    }

    public function testDigestLogin()
    {
        foreach ([self::USERS, self::LIBRARY] as $users) {
            $password = $users === self::USERS ? 'se:cret' : 'secret';
            $config = ['rest_auth' => 'digest'] + $users;
            $nonce = $this->digestNonce($config);

            $this->assertRan('open', $this->request('/items/open', ['config' => $config, 'headers' => ['Authorization' => $this->digest($nonce, $password)]]));
            $this->assertRan('open', $this->request('/items/open', ['config' => $config, 'server' => ['PHP_AUTH_DIGEST' => substr($this->digest($nonce, $password), 7)]]));
            $this->assertRefused(401, 'Invalid credentials', $this->request('/items/open', ['config' => $config, 'headers' => ['Authorization' => $this->digest($nonce, 'nope')]]));
        }
    }

    /**
     * @dataProvider badDigests
     */
    public function testDigestRefuses($changes)
    {
        $config = ['rest_auth' => 'digest'] + self::USERS;
        $response = $this->request('/items/open', [
            'config'  => $config,
            'headers' => ['Authorization' => $this->digest($this->digestNonce($config), 'se:cret', $changes)],
        ]);
        $this->assertRefused(401, 'Unauthorized', $response);
        $this->assertStringNotContainsString('stale', $response->header('WWW-Authenticate'));
    }

    public function badDigests()
    {
        return [
            'missing field'      => [['cnonce' => '']],
            'other protection'   => [['qop' => 'auth-int']],
            'other address'      => [['uri' => '/items/secure']],
            'unknown user'       => [['username' => 'bob']],
            'malformed nonce'    => [['nonce' => 'abc']],
            'forged nonce'       => [['nonce' => time().'.00.00']],
        ];
    }

    public function testExpiredDigestNonceIsStale()
    {
        $config = ['rest_auth' => 'digest', 'rest_digest_nonce_lifetime' => 60] + self::USERS;
        $signed = (time() - 100).'.00';
        $nonce = $signed.'.'.hash_hmac('sha256', $signed, hash_hmac('sha256', 'rest-server-digest-nonce', 'test-key', true));
        $response = $this->request('/items/open', ['config' => $config, 'headers' => ['Authorization' => $this->digest($nonce, 'se:cret')]]);
        $this->assertStringContainsString('stale=true', $response->header('WWW-Authenticate'));
    }

    public function testDigestNeedsAnEncryptionKey()
    {
        $config = ['rest_auth' => 'digest', 'encryption_key' => ''] + self::USERS;
        $nonce = $this->digestNonce($config);
        $this->assertSame(401, $this->request('/items/open', ['config' => $config, 'headers' => ['Authorization' => $this->digest($nonce, 'se:cret')]])->status);
        $this->assertStringContainsString('requires $config[\'encryption_key\']', $this->appLog());
    }

    public function testDigestIsNotPossibleWithLdap()
    {
        $config = ['rest_auth' => 'digest', 'auth_source' => 'ldap'];
        $response = $this->request('/items/open', ['config' => $config, 'headers' => ['Authorization' => $this->digest($this->digestNonce($config), 'x')]]);
        $this->assertSame(401, $response->status);
        $this->assertStringContainsString('not supported with auth_source "ldap"', $this->appLog());
    }

    /**
     * Different ways to write the address of a method must all get the rules set for it.
     *
     * @dataProvider overriddenAddresses
     */
    public function testOverrideCannotBeAvoided($uri, $rules)
    {
        $this->assertSame(401, $this->request($uri, ['config' => $rules + self::USERS])->status);
        $this->assertSame(200, $this->request($uri, ['config' => $rules + self::USERS, 'headers' => self::basic('alice', 'se:cret')])->status);
    }

    public function overriddenAddresses()
    {
        $method = ['auth_override_class_method' => ['items' => ['secure' => 'basic', 'index' => 'basic']]];
        $verb = ['auth_override_class_method_http' => ['items' => ['secure' => ['get' => 'basic']]]];

        return [
            'as configured'      => ['/items/secure', $method],
            'method case'        => ['/items/SECURE', $method],
            'class case'         => ['/Items/secure', $method],
            'format extension'   => ['/items/secure.json', $method],
            'index'              => ['/items', $method],
            'index by fallback'  => ['/items/other', $method],
            'per http method'    => ['/Items/SECURE.json', $verb],
            'whole class'        => ['/items/open', ['auth_override_class_method' => ['items' => ['*' => 'basic']]]],
            'class and verb'     => ['/items/open', ['auth_override_class_method_http' => ['items' => ['*' => ['get' => 'basic']]]]],
            'rule for a missing method' => ['/items/other', ['auth_override_class_method' => ['items' => ['other' => 'basic']]]],
        ];
    }

    public function testOverridesOnlyAffectTheirMethod()
    {
        $config = ['auth_override_class_method' => ['items' => ['secure' => 'basic', 'open' => 'none', 'other' => 'none']]] + self::BASIC;
        $this->assertRan('open', $this->request('/items/open', ['config' => $config]));
        // 'none' for a method that does not exist must not open up index, which runs instead
        $this->assertSame(401, $this->request('/items/other', ['config' => $config])->status);
    }

    /**
     * @dataProvider overrideTypes
     */
    public function testOverrideTypes($type, $message, $whitelist = false)
    {
        $config = ['auth_override_class_method' => ['items' => ['secure' => $type]], 'rest_ip_whitelist_enabled' => $whitelist];
        $this->assertRefused(401, $message, $this->request('/items/secure', ['config' => $config + self::USERS]));
    }

    public function overrideTypes()
    {
        return [
            'session, not whitelisted' => ['session', 'IP unauthorized', true],
            'basic, not whitelisted'  => ['basic', 'IP unauthorized', true],
            'digest, not whitelisted' => ['digest', 'IP unauthorized', true],
            'session'                 => ['session', 'Unauthorized'],
            'whitelist'               => ['whitelist', 'IP unauthorized'],
            'old spelling'            => ['white-list', 'IP unauthorized'],
            'typing mistake'          => ['bsaic', 'Unauthorized'],
        ];
    }

    public function testOverridesAcceptAGoodLogin()
    {
        $config = function ($type) {
            return ['auth_override_class_method' => ['items' => ['open' => $type]], 'rest_ip_whitelist' => self::CLIENT_IP];
        };
        $digest = ['rest_auth' => 'digest'] + self::USERS;
        $this->assertRan('open', $this->request('/items/open', [
            'config'  => $config('digest') + self::USERS,
            'headers' => ['Authorization' => $this->digest($this->digestNonce($digest), 'se:cret')],
        ]));

        preg_match('/session=[^;]+/', $this->request('/login')->header('Set-Cookie'), $cookie);
        $this->assertRan('open', $this->request('/items/open', [
            'config'  => $config('session') + ['auth_source' => 'user'],
            'headers' => ['Cookie' => $cookie[0]],
        ]));

        $this->assertRan('open', $this->request('/items/open', ['config' => $config('whitelist')]));
    }

    public function testUsernameWithoutAPassword()
    {
        $this->assertRefused(401, 'Unauthorized', $this->request('/items/open', [
            'config' => self::BASIC,
            'server' => ['PHP_AUTH_USER' => 'alice'],
        ]));
    }

    public function testDigestHeaderThatPhpDidNotParse()
    {
        $config = ['rest_auth' => 'digest'] + self::USERS;
        $this->assertRan('open', $this->request('/items/open', [
            'config'  => $config,
            'headers' => ['Authorization' => $this->digest($this->digestNonce($config), 'se:cret')],
            'unset'   => ['PHP_AUTH_DIGEST'],
        ]));
    }

    public function testLdapNeedsAUsername()
    {
        $this->assertSame(['ok' => false], $this->request('/items/ldap')->json());
        $this->assertStringContainsString('empty username', $this->appLog());
    }

    public function testUnknownLoginTypeIsRefused()
    {
        $this->assertRefused(401, 'Unauthorized', $this->request('/items/open', ['config' => ['rest_auth' => 'bsaic']]));
        $this->assertStringContainsString('Unknown REST authentication type in the config: "bsaic"', $this->appLog());
        $this->assertRan('open', $this->request('/items/open', ['config' => ['rest_auth' => 'none']]));
    }

    private function digestNonce($config)
    {
        $challenge = $this->request('/items/open', ['config' => $config])->header('WWW-Authenticate');
        $this->assertSame(1, preg_match('/^Digest realm="REST API", qop="auth", nonce="([^"]+)"/', $challenge, $match));

        return $match[1];
    }

    private function digest($nonce, $password, array $changes = [])
    {
        $f = $changes + ['username' => 'alice', 'nonce' => $nonce, 'uri' => '/items/open', 'nc' => '00000001', 'cnonce' => 'c', 'qop' => 'auth'];
        $f['response'] = md5(implode(':', [md5($f['username'].':REST API:'.$password), $f['nonce'], $f['nc'], $f['cnonce'], $f['qop'], md5('GET:'.$f['uri'])]));

        return sprintf(
            'Digest username="%s", realm="REST API", nonce="%s", uri="%s", nc=%s, cnonce="%s", qop=%s, response="%s"',
            $f['username'], $f['nonce'], $f['uri'], $f['nc'], $f['cnonce'], $f['qop'], $f['response']
        );
    }
}
