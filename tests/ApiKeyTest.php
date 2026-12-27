<?php

namespace chriskacerguis\RestServer\Tests;

class ApiKeyTest extends RequestTestCase
{
    const KEYS = ['rest_enable_keys' => true];
    const LOGGED = ['rest_enable_keys' => true, 'rest_enable_logging' => true];

    public function testValidKey()
    {
        $this->addKey();
        $this->assertSame(7, $this->call('/items/request')->json()['user_id']);
        $this->assertRan('open', $this->request('/items/open?X-API-KEY=good', ['config' => self::KEYS]));
    }

    /**
     * @dataProvider badKeys
     */
    public function testRefusedKeys($uri, $headers, $shown)
    {
        $this->addKey();
        $response = $this->request($uri, ['config' => self::LOGGED, 'headers' => $headers]);
        $this->assertRefused(403, 'Invalid API key '.$shown, $response);
        $this->assertSame('', $this->row('logs')['authorized'] ?: '');
        $this->assertSame($shown, $this->row('logs')['api_key']);
    }

    public function badKeys()
    {
        return [
            'missing'     => ['/items/open', [], ''],
            'unknown'     => ['/items/open', ['X-API-KEY' => 'bad'], 'bad'],
            // Malformed keys must not get as far as the database, so they are not recorded either
            'too long'    => ['/items/open', ['X-API-KEY' => str_repeat('a', 256)], ''],
            'not ascii'   => ['/items/open?X-API-KEY=good%E2%80%8B', [], ''],
            'with spaces' => ['/items/open?X-API-KEY=go%20od', [], ''],
            'array'       => ['/items/open?X-API-KEY[]=good', [], ''],
        ];
    }

    public function testInvalidKeyOnOptionsHasNoBody()
    {
        $this->assertSame('', $this->request('/items/open', ['method' => 'OPTIONS', 'config' => self::KEYS])->body);
    }

    public function testKeyIsOptionalPerMethod()
    {
        $props = ['methods' => ['open_get' => ['key' => false]]];
        $this->assertRan('open', $this->request('/items/OPEN', ['config' => self::KEYS, 'props' => $props]));
        $this->assertSame(403, $this->request('/items/secure', ['config' => self::KEYS, 'props' => $props])->status);
    }

    public function testExpiry()
    {
        $this->addKey(['key' => 'old', 'expires' => time() - 10]);
        $this->addKey(['key' => 'new', 'expires' => time() + 1000]);
        $config = ['rest_keys_expire' => true];
        $this->assertSame(403, $this->call('/items/open', $config, [], 'old')->status);
        $this->assertRan('open', $this->call('/items/open', $config, [], 'new'));
        $this->assertRan('open', $this->call('/items/open', [], [], 'old'));
    }

    public function testPrivateKeys()
    {
        $this->addKey(['key' => 'here', 'is_private_key' => 1, 'ip_addresses' => '10.0.0.1, '.self::CLIENT_IP]);
        $this->addKey(['key' => 'elsewhere', 'is_private_key' => 1, 'ip_addresses' => '10.0.0.1']);
        $this->addKey(['key' => 'nowhere', 'is_private_key' => 1]);
        $this->assertRan('open', $this->call('/items/open', [], [], 'here'));
        $this->assertSame(403, $this->call('/items/open', [], [], 'elsewhere')->status);
        $this->assertSame(403, $this->call('/items/open', [], [], 'nowhere')->status);
    }

    public function testKeyAndLogin()
    {
        $this->addKey();
        $config = ['rest_auth' => 'basic', 'auth_source' => ''];
        $this->assertSame(401, $this->call('/items/open', $config)->status);
        $this->assertRan('open', $this->call('/items/open', $config + ['allow_auth_and_keys' => false]));
    }

    public function testLevels()
    {
        $this->addKey(['level' => 5]);
        $props = ['methods' => ['secure_get' => ['level' => 10], 'open_get' => ['level' => 5]]];
        $this->assertRan('open', $this->call('/items/open', [], $props));
        foreach (['/items/secure', '/items/SECURE'] as $uri) {
            $this->assertRefused(401, 'This API key does not have enough permissions', $this->call($uri, ['rest_enable_logging' => true], $props));
        }
    }

    public function testControllerAccess()
    {
        $this->addKey();
        $config = ['rest_enable_access' => true, 'rest_enable_logging' => true];
        $this->assertRefused(401, 'This API key does not have access to the requested controller', $this->call('/items/open', $config));
        $this->assertSame('items/open', $this->row('logs')['uri']);

        $this->insert('access', ['key' => 'good', 'all_access' => 1, 'controller' => '/items']);
        $this->assertRan('open', $this->call('/items/open', $config));
    }

    /**
     * @dataProvider limitMethods
     */
    public function testLimits($method, $uri, $countedAs)
    {
        $this->addKey();
        $config = ['rest_enable_limits' => true, 'rest_limits_method' => $method];
        $props = ['methods' => ['open_get' => ['limit' => 2]]];

        $this->assertRan('open', $this->call($uri, $config, $props));
        $this->assertRan('open', $this->call($uri, $config, $props));
        $this->assertRefused(401, 'This API key has reached the time limit for this method', $this->call($uri, $config, $props));
        $this->assertSame($countedAs, $this->row('limits')['uri']);
        $this->assertSame(2, $this->row('limits')['count']);

        // The count starts again once the period is over
        $this->db->exec('UPDATE limits SET hour_started = hour_started - 3601');
        $this->assertRan('open', $this->call($uri, $config, $props));
        $this->assertSame(1, $this->row('limits')['count']);
    }

    public function limitMethods()
    {
        return [
            'key'            => ['API_KEY', '/items/open', 'api-key:good'],
            'method'         => ['METHOD_NAME', '/items/OPEN', 'method-name:open_get'],
            'url'            => ['ROUTED_URL', '/items/open', 'uri:items/open:get'],
            'url and format' => ['ROUTED_URL', '/items/open.json', 'uri:items/open:get'],
            'address'        => ['IP_ADDRESS', '/items/open', 'ip-address:'.self::CLIENT_IP],
        ];
    }

    public function testNoLimits()
    {
        $this->addKey();
        $this->addKey(['key' => 'special', 'ignore_limits' => 1]);
        $config = ['rest_enable_limits' => true];
        $this->assertRan('open', $this->call('/items/open', $config));
        $this->assertRan('open', $this->call('/items/open', $config, ['methods' => ['open_get' => ['limit' => 0]]], 'special'));
        $this->assertSame([], $this->row('limits'));
    }

    public function testAddressLimitWithoutKeys()
    {
        $options = [
            'config' => ['rest_enable_limits' => true, 'rest_limits_method' => 'IP_ADDRESS', 'rest_enable_logging' => true],
            'props'  => ['methods' => ['open_get' => ['limit' => 1, 'time' => 60]]],
        ];
        $this->assertRan('open', $this->request('/items/open', $options));
        $this->assertRefused(401, 'This IP Address has reached the time limit for this method', $this->request('/items/open', $options));
    }

    public function testRequestLog()
    {
        $this->addKey();
        $this->assertRan('open', $this->call('/items/open', ['rest_enable_logging' => true]));

        $row = $this->row('logs');
        $this->assertSame('items/open', $row['uri']);
        $this->assertSame('get', $row['method']);
        $this->assertSame('good', $row['api_key']);
        $this->assertSame(self::CLIENT_IP, $row['ip_address']);
        $this->assertSame('1', $row['authorized']);
        $this->assertSame(200, $row['response_code']);
        $this->assertGreaterThan(0, $row['rtime']);
        $this->assertSame('[REDACTED]', unserialize($row['params'], ['allowed_classes' => false])['X-Api-Key']);
    }

    public function testLoggingCanBeTurnedOffPerMethod()
    {
        $options = ['config' => ['rest_enable_logging' => true]];
        $this->request('/items/open', $options + ['props' => ['methods' => ['open_get' => ['log' => false]]]]);
        $this->assertSame([], $this->row('logs'));
        $this->request('/items/open', $options);
        $this->assertSame('items/open', $this->row('logs')['uri']);
    }

    public function testCredentialsAreNotLogged()
    {
        $this->request('/items/input/token/s3cret/name/x', [
            'method'  => 'POST',
            'headers' => ['Content-Type' => 'application/json', 'Cookie' => 'id=s3cret'] + self::basic('alice', 's3cret'),
            'body'    => '{"name":"x","user":{"password":"s3cret","tags":["a"]}}',
            'config'  => ['rest_enable_logging' => true, 'rest_logs_json_params' => true],
        ]);

        $row = $this->row('logs');
        $this->assertSame('items/input/token/[REDACTED]/name/x', $row['uri']);
        $this->assertStringNotContainsString('s3cret', $row['params']);
        $params = json_decode($row['params'], true);
        $this->assertSame('x', $params['name']);
        $this->assertSame(['password' => '[REDACTED]', 'tags' => ['a']], $params['user']);
        $this->assertSame('[REDACTED]', $params['Authorization']);
        $this->assertSame('[REDACTED]', $params['Cookie']);
    }

    private function addKey(array $row = [])
    {
        $this->insert('keys', $row + ['user_id' => 7, 'key' => 'good', 'level' => 1]);
    }

    private function call($uri, array $config = [], array $props = [], $key = 'good')
    {
        return $this->request($uri, ['config' => $config + self::KEYS, 'props' => $props, 'headers' => ['X-API-KEY' => $key]]);
    }
}
