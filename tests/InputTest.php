<?php

namespace chriskacerguis\RestServer\Tests;

class InputTest extends RequestTestCase
{
    const FORM = ['Content-Type' => 'application/x-www-form-urlencoded'];
    const JSON = ['Content-Type' => 'application/json; charset=utf-8'];

    /**
     * @dataProvider requests
     */
    public function testArguments($method, $uri, $headers, $body, $all)
    {
        $response = $this->request($uri, ['method' => $method, 'headers' => $headers, 'body' => $body]);
        $this->assertSame(['all' => $all, 'name' => 'x', 'missing' => null], $response->json(), $response->body);
    }

    public function requests()
    {
        $name = ['name' => 'x'];

        return [
            'get, query string'  => ['GET', '/items/input?name=x', [], '', $name],
            'get, uri segments'  => ['GET', '/items/input/name/x', [], '', $name],
            'post, form'         => ['POST', '/items/input', self::FORM, 'name=x', $name],
            'post, json'         => ['POST', '/items/input', self::JSON, '{"name":"x","n":{"m":5}}', $name + ['n' => ['m' => 5]]],
            'post, xml'          => ['POST', '/items/input', ['Content-Type' => 'application/xml'], '<r><name>x</name></r>', $name],
            'post, query string' => ['POST', '/items/query?name=x', [], '', $name],
            'put, form'          => ['PUT', '/items/input', self::FORM, 'name=x', $name],
            'put, json'          => ['PUT', '/items/input', self::JSON, '{"name":"x"}', $name],
            'patch, form'        => ['PATCH', '/items/input', self::FORM, 'name=x', $name],
            'patch, json'        => ['PATCH', '/items/input', self::JSON, '{"name":"x"}', $name],
            'delete, form'       => ['DELETE', '/items/input', self::FORM, 'name=x', $name],
            'options'            => ['OPTIONS', '/items/input?name=x', [], '', $name],
        ];
    }

    public function testHeadArgumentsAreTheRequestHeaders()
    {
        $response = $this->request('/items/input', ['method' => 'HEAD', 'headers' => ['Name' => 'x']]);
        $this->assertSame('x', $response->header('X-Name'));
        $this->assertSame('null', $response->header('X-Missing'));
        $this->assertSame('true', $response->header('X-Has-All'));
        $this->assertSame('', $response->body);
    }

    public function testSerializedBodiesAreNotParsed()
    {
        $response = $this->request('/items/input', [
            'method'  => 'POST',
            'headers' => ['Content-Type' => 'application/vnd.php.serialized'],
            'body'    => 'a:1:{s:4:"name";s:1:"x";}',
        ]);
        $this->assertNull($response->json()['name']);
    }

    public function testXssFilterAppliesToEveryArgument()
    {
        $options = ['method' => 'PUT', 'headers' => self::JSON, 'body' => '{"name":"<script>1</script>"}'];
        $this->assertSame('<script>1</script>', $this->request('/items/input', $options)->json()['name']);

        $filtered = $this->request('/items/input', $options + ['config' => ['global_xss_filtering' => true]])->json();
        $this->assertStringNotContainsString('<script>', $filtered['name']);
        $this->assertSame($filtered['name'], $filtered['all']['name']);
    }

    public function testValidationErrors()
    {
        $this->assertSame(
            ['The Name field is required.', 'The Email field is required.'],
            $this->request('/items/validate', ['method' => 'POST'])->json()
        );
    }

    public function testUnsetArgumentListsBecomeEmpty()
    {
        $this->assertSame(['get' => [], 'db' => 'own connection'], $this->request('/unusual')->json());
        $this->assertSame(['put' => []], $this->request('/unusual', ['method' => 'PUT'])->json());
    }

    /**
     * @dataProvider overrides
     */
    public function testMethodEmulation($method, $body, $headers, $enabled, $handledAs)
    {
        $this->insert('keys', ['user_id' => 1, 'key' => 'k', 'level' => 1]);
        $this->request('/items/input', [
            'method'  => $method,
            'headers' => self::FORM + $headers + ['X-API-KEY' => 'k'],
            'body'    => $body,
            'config'  => ['enable_emulate_request' => $enabled, 'rest_enable_keys' => true, 'rest_enable_logging' => true],
        ]);
        $this->assertSame($handledAs, $this->row('logs')['method']);
    }

    public function overrides()
    {
        return [
            'field'          => ['POST', '_method=PUT', [], true, 'put'],
            'header'         => ['POST', 'a=1', ['X-HTTP-Method-Override' => 'PUT'], true, 'put'],
            'disabled'       => ['POST', '_method=PUT', [], false, 'post'],
            'not a text'     => ['POST', '_method[]=PUT', [], true, 'post'],
            'never from GET' => ['GET', '', ['X-HTTP-Method-Override' => 'PUT'], true, 'get'],
        ];
    }
}
