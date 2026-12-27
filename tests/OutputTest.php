<?php

namespace chriskacerguis\RestServer\Tests;

class OutputTest extends RequestTestCase
{
    const ALL = ['rest_supported_formats' => ['json', 'array', 'csv', 'html', 'jsonp', 'php', 'serialized', 'xml']];

    /**
     * @dataProvider formats
     */
    public function testFormatSelection($uri, $accept, $type, $body)
    {
        $response = $this->request($uri, ['headers' => $accept ? ['Accept' => $accept] : [], 'config' => self::ALL]);
        $this->assertSame($type.'; charset=utf-8', $response->header('Content-Type'));
        $this->assertStringContainsString($body, $response->body);
        $this->assertSame('nosniff', $response->header('X-Content-Type-Options'));
    }

    public function formats()
    {
        return [
            'default'                => ['/items/data', null, 'application/json', '[{"id":1'],
            'extension'              => ['/items/data.xml', null, 'application/xml', '<name>&lt;b&gt;</name>'],
            'parameter'              => ['/items/data?format=html', null, 'text/html', '<td>&lt;b&gt;</td>'],
            'unknown parameter'      => ['/items/data?format=exe', null, 'application/json', '[{"id":1'],
            'array is sent as json'  => ['/items/data?format=array', null, 'application/json', '[{"id":1'],
            'accept json'            => ['/items/data', 'application/json', 'application/json', '[{"id":1'],
            'accept html'            => ['/items/data', 'text/html', 'text/html', '<td>'],
            'accept xml'             => ['/items/data', 'application/xml', 'application/xml', '<item>'],
            'browsers accept both'   => ['/items/data', 'text/html,application/xml', 'application/json', '[{"id":1'],
            'jsonp'                  => ['/items/data?format=jsonp&callback=fn', null, 'application/javascript', '/**/fn(['],
            'jsonp without callback' => ['/items/data?format=jsonp', null, 'application/json', '[{"id":1'],
        ];
    }

    public function testJsonpIsOffByDefault()
    {
        $this->assertSame('application/json; charset=utf-8', $this->request('/items/data?format=jsonp&callback=fn')->header('Content-Type'));
    }

    /**
     * @dataProvider supportedFormats
     */
    public function testSupportedFormatsSetting($config, $format)
    {
        $this->assertSame($format, $this->request('/items/request?format=xml', ['config' => $config])->json()['format']);
    }

    public function supportedFormats()
    {
        return [
            'none'                => [['rest_supported_formats' => null], 'json'],
            'a single name'       => [['rest_supported_formats' => 'json'], 'json'],
            'default is added'    => [['rest_supported_formats' => ['csv'], 'rest_default_format' => 'array'], 'array'],
            'no default is json'  => [['rest_supported_formats' => ['csv'], 'rest_default_format' => ''], 'json'],
        ];
    }

    public function testControllerDefaultFormat()
    {
        $this->assertStringContainsString('<ran>open</ran>', $this->request('/items/open', ['props' => ['rest_format' => 'xml']])->body);
    }

    public function testUnknownFormatIsSentAsIs()
    {
        $options = ['props' => ['rest_format' => 'unknown']];
        $this->assertSame('plain text', $this->request('/items/text', $options)->body);

        $response = $this->request('/items/open', $options);
        $this->assertRan('open', $response);
        $this->assertSame('application/json; charset=utf-8', $response->header('Content-Type'));
    }

    public function testCustomFormatClass()
    {
        $response = $this->request('/items/custom', ['props' => [
            'rest_format'        => 'shout',
            '_supported_formats' => ['json' => 'application/json', 'shout' => 'text/shout'],
        ], 'config' => ['rest_supported_formats' => ['shout', 'json']]]);
        $this->assertSame('HELLO', $response->body);
        $this->assertSame('text/shout; charset=utf-8', $response->header('Content-Type'));
    }

    public function testNoDataAndNoStatusIsNotFound()
    {
        $response = $this->request('/items/nothing');
        $this->assertSame(404, $response->status);
        $this->assertSame('', $response->body);
    }

    /**
     * @dataProvider servers
     */
    public function testContinuingAfterTheResponse($fpm)
    {
        $response = $this->request('/items/continue', ['fpm' => $fpm]);
        $this->assertSame(['ran' => 'continue'], $response->json(), $response->body);
        $this->assertSame(201, $response->status);
        $this->assertSame($fpm, file_exists($this->dir.'/finished'));
        $this->assertFileExists($this->dir.'/continued');
    }

    public function servers()
    {
        return ['PHP-FPM' => [true], 'other servers' => [false]];
    }

    /**
     * @dataProvider languages
     */
    public function testLanguageDetection($header, $expected)
    {
        $response = $this->request('/items/request', ['headers' => $header === null ? [] : ['Accept-Language' => $header]]);
        $this->assertSame($expected, $response->json()['lang']);
    }

    public function languages()
    {
        return [
            'none'    => [null, null],
            'one'     => ['de', 'de'],
            'several' => ['de, en;q=0.5', ['de', 'en']],
        ];
    }

    public function testMessagesAreTranslated()
    {
        $options = ['method' => 'DELETE', 'config' => ['rest_language' => 'german']];
        $english = $this->request('/items/open', ['config' => ['rest_language' => null]] + $options);
        $this->assertRefused(405, 'Unknown method', $english);

        $german = $this->request('/items/open', $options);
        $this->assertSame(405, $german->status);
        $this->assertNotSame($english->body, $german->body);
    }
}
