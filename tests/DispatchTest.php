<?php

namespace chriskacerguis\RestServer\Tests;

class DispatchTest extends RequestTestCase
{
    public function testHandlers()
    {
        $this->assertRan('open', $this->request('/items/open'));
        $this->assertRan('open', $this->request('/items/open.json'));
        $this->assertSame(['ran' => 'index', 'args' => ['other', '5']], $this->request('/items/other/5')->json());
    }

    public function testPackagedConfigIsUsedWithoutAnApplicationConfig()
    {
        $this->assertSame(['realm' => 'REST API'], $this->request('/packaged')->json());
    }

    public function testProtectedMethodsAreNotHandlers()
    {
        $this->assertSame('index', $this->request('/items/hidden')->json()['ran']);
    }

    public function testMissingHandler()
    {
        $this->assertRefused(405, 'Unknown method', $this->request('/items/open', ['method' => 'DELETE']));
    }

    public function testExceptionDetailsAreLoggedAndHidden()
    {
        $this->assertRefused(500, 'Internal server error', $this->request('/items/fail'));
        $this->assertStringContainsString('secret detail', $this->appLog());
    }

    public function testExceptionDetailsAreShownWhenPhpDisplaysErrors()
    {
        $response = $this->request('/items/fail', ['ini' => ['display_errors' => '1']]);
        $this->assertSame(500, $response->status);
        $this->assertStringContainsString('secret detail', $response->body);
    }

    public function testExceptionsCanBeLeftToTheApplication()
    {
        $response = $this->request('/items/fail', ['config' => ['rest_handle_exceptions' => false]]);
        $this->assertSame(500, $response->status);
        $this->assertStringNotContainsString('Internal server error', $response->body);
        $this->assertStringContainsString('secret detail', $this->appLog());
    }

    public function testForceHttps()
    {
        $config = ['force_https' => true, 'rest_auth' => 'basic', 'auth_source' => ''];
        $response = $this->request('/items/open', ['config' => $config]);
        $this->assertRefused(403, 'Unsupported protocol', $response);
        $this->assertNull($response->header('WWW-Authenticate'), 'Asked for a password over plain HTTP');

        $this->assertRan('open', $this->request('/items/open', ['config' => ['force_https' => true], 'server' => ['HTTPS' => 'on']]));
    }

    public function testAjaxOnly()
    {
        $config = ['rest_ajax_only' => true];
        $this->assertRefused(406, 'Only AJAX requests are allowed', $this->request('/items/open', ['config' => $config]));
        $this->assertRan('open', $this->request('/items/open', ['config' => $config, 'headers' => ['X-Requested-With' => 'XMLHttpRequest']]));
    }

    public function testWhitelist()
    {
        $config = ['rest_ip_whitelist_enabled' => true];
        $this->assertRefused(401, 'IP unauthorized', $this->request('/items/open', ['config' => $config]));
        $this->assertRan('open', $this->request('/items/open', ['config' => $config + ['rest_ip_whitelist' => '10.0.0.1, '.self::CLIENT_IP]]));
    }

    public function testBlacklist()
    {
        $config = ['rest_ip_blacklist_enabled' => true];
        $this->assertRan('open', $this->request('/items/open', ['config' => $config + ['rest_ip_blacklist' => '10.0.0.1']]));
        $this->assertRefused(401, 'IP denied', $this->request('/items/open', ['config' => $config + ['rest_ip_blacklist' => ['10.0.0.1', self::CLIENT_IP]]]));
    }

    public function testCorsForListedOrigins()
    {
        $config = [
            'check_cors'           => true,
            'allowed_cors_origins' => ['https://app.example.com'],
            'forced_cors_headers'  => ['Access-Control-Allow-Credentials' => 'true'],
        ];

        $listed = $this->request('/items/open', ['config' => $config, 'headers' => ['Origin' => 'https://app.example.com']]);
        $this->assertRan('open', $listed);
        $this->assertSame('https://app.example.com', $listed->header('Access-Control-Allow-Origin'));
        $this->assertSame('GET, POST, OPTIONS, PUT, PATCH, DELETE', $listed->header('Access-Control-Allow-Methods'));
        $this->assertSame('true', $listed->header('Access-Control-Allow-Credentials'));
        $this->assertSame('Origin', $listed->header('Vary'));

        $this->assertNull($this->request('/items/open', ['config' => $config, 'headers' => ['Origin' => 'https://evil.example']])->header('Access-Control-Allow-Origin'));
        $this->assertNull($this->request('/items/open', ['config' => $config])->header('Access-Control-Allow-Origin'));
    }

    public function testCorsPreflightDoesNotReachTheController()
    {
        $response = $this->request('/items/open', [
            'method' => 'OPTIONS',
            'config' => ['check_cors' => true, 'allow_any_cors_domain' => true, 'rest_enable_logging' => true],
        ]);
        $this->assertSame('', $response->body);
        $this->assertSame('*', $response->header('Access-Control-Allow-Origin'));
        $this->assertStringContainsString('Content-Type', $response->header('Access-Control-Allow-Headers'));
        $this->assertSame([], $this->row('logs'));
    }
}
