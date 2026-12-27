<?php

namespace chriskacerguis\RestServer\Tests;

use chriskacerguis\RestServer\Format;
use Exception;
use PHPUnit\Framework\TestCase;

class FormatTest extends TestCase
{
    /** @var array Query string seen by the fake CodeIgniter instance */
    public static $query = [];

    /** @var bool Whether opening a temporary file fails */
    public static $fopenFails = false;

    protected function setUp(): void
    {
        require_once __DIR__.'/codeigniter_stubs.php';
        self::$query = [];
        self::$fopenFails = false;
    }

    public function testUnknownInputTypeIsAnError()
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Format class does not support conversion from "nope".');
        Format::factory('x', 'nope');
    }

    public function testToArray()
    {
        $data = ['a' => (object) ['b' => ['c' => 1]], 'd' => 2];
        $this->assertSame(['a' => ['b' => ['c' => 1]], 'd' => 2], Format::factory($data)->to_array());
        $this->assertSame(['x'], Format::factory([])->to_array('x'));
    }

    public function testToXml()
    {
        $xml = Format::factory([
            'on'    => true,
            'users' => [['name' => 'A & <B>'], ['name' => null]],
            'list'  => [5],
            'é'     => 'accent',
            'link'  => ['_attributes' => (object) ['href' => '/x'], 'text' => 'go'],
        ])->to_xml();

        $this->assertStringContainsString('<on>1</on>', $xml);
        $this->assertStringContainsString('<users><user><name>A &amp; &lt;B&gt;</name></user><user><name/></user></users>', $xml);
        $this->assertStringContainsString('<list><item>5</item></list>', $xml);
        $this->assertStringContainsString('<item>accent</item>', $xml);
        $this->assertStringContainsString('<link href="/x"><text>go</text></link>', $xml);
        $this->assertStringContainsString('<xml><item>scalar</item></xml>', Format::factory('scalar')->to_xml());
    }

    public function testToHtmlEscapesEverything()
    {
        $html = Format::factory([['<i>' => '<b>', 'n' => ['x' => '"']]])->to_html();
        $this->assertStringContainsString('<th>&lt;i&gt;</th>', $html);
        $this->assertStringContainsString('<td>&lt;b&gt;</td>', $html);
        $this->assertStringContainsString('<td>{&quot;x&quot;:&quot;\&quot;&quot;}</td>', $html);
    }

    public function testToHtmlWithOneRow()
    {
        $this->assertStringContainsString('<td>text</td>', Format::factory('text')->to_html());
    }

    public function testToCsv()
    {
        $rows = [['id' => 1, 'name' => 'a,b'], ['id' => 2, 'name' => 'c'], 'not a row', ['id' => 3, 'name' => 'd']];
        $this->assertSame("id,name\n1,\"a,b\"\n2,c\n", $this->csv(Format::factory($rows)->to_csv()));
        $this->assertSame("a;b\n1;'x y'\n", $this->csv(Format::factory([])->to_csv(['a' => 1, 'b' => 'x y'], ';', "'")));
        $this->assertSame("0\n\"x y\"\n", $this->csv(Format::factory([])->to_csv('x y', null, null)));
    }

    public function testToCsvWithoutATemporaryFile()
    {
        self::$fopenFails = true;
        $this->assertNull(Format::factory([1])->to_csv());
    }

    public function testToJsonIgnoresTheCallback()
    {
        self::$query = ['callback' => 'fn'];
        $this->assertSame('{"a":"é"}', Format::factory(['a' => 'é'])->to_json());
    }

    /**
     * @dataProvider callbacks
     */
    public function testToJsonp($callback, $expected)
    {
        self::$query = ['callback' => $callback];
        $this->assertSame($expected, Format::factory([1])->to_jsonp());
    }

    public function callbacks()
    {
        return [
            'valid'      => ['app.fn', '/**/app.fn([1]);'],
            'none'       => [null, '[1]'],
            'array'      => [['fn'], '[1]'],
            'javascript' => ['alert(1)//', '[1]'],
        ];
    }

    public function testToSerializedAndToPhp()
    {
        $this->assertSame('a:1:{i:0;i:1;}', Format::factory([1])->to_serialized());
        $this->assertSame("'x'", Format::factory('x')->to_php());
    }

    public function testFromXml()
    {
        $this->assertSame(['a' => '1'], Format::factory('<r><a>1</a></r>', 'xml')->to_array());
        $this->assertSame(['a' => '1'], Format::factory("\xEF\xBB\xBF<?xml version=\"1.0\" encoding=\"ISO-8859-1\"?><r><a>1</a></r>", 'xml')->to_array());
    }

    /**
     * @dataProvider refusedXml
     */
    public function testFromXmlRefuses($xml)
    {
        $this->assertSame([], Format::factory($xml, 'xml')->to_array());
    }

    public function refusedXml()
    {
        $doctype = '<!DOCTYPE r [<!ENTITY e "EXPANDED">]><r><a>&e;</a></r>';

        return [
            'empty'      => [' '],
            'not a text' => [null],
            'malformed'  => ['<r><a></r>'],
            'not xml'    => ['hello'],
            'doctype'    => ['<!DOCTYPE r SYSTEM "http://example.com/r.dtd"><r><a>1</a></r>'],
            'entity'     => [$doctype],
            'utf-16'     => ["\xFF\xFE".mb_convert_encoding('<?xml version="1.0" encoding="UTF-16"?>'.$doctype, 'UTF-16LE', 'UTF-8')],
            'utf-16 without a byte order mark' => [mb_convert_encoding('<r><a>1</a></r>', 'UTF-16LE', 'UTF-8')],
            'utf-7'      => ['<?xml version="1.0" encoding="UTF-7"?>+ADwAIQ-DOCTYPE r [+ADwAIQ-ENTITY e "EXPANDED"+AD4]+AD4<r><a>+ACY-e+ADs</a></r>'],
        ];
    }

    public function testFromCsvJsonAndPhp()
    {
        $this->assertSame(['a', 'b c'], Format::factory('a,"b c"', 'csv')->to_array());
        $this->assertSame(['a' => ['b' => 1]], Format::factory(' {"a":{"b":1}} ', 'json')->to_array());
        $this->assertSame(['text'], Format::factory(' text ', 'php')->to_array());
    }

    public function testFromCsvDefaults()
    {
        $format = new class() extends Format {
            public function parse($csv)
            {
                return $this->_from_csv($csv, null, null);
            }
        };
        $this->assertSame(['a', 'b'], $format->parse('a,"b"'));
    }

    public function testFromSerializeNeverCreatesObjects()
    {
        $this->assertSame(['a' => 1], Format::factory('a:1:{s:1:"a";i:1;}', 'serialize')->to_array());

        $data = Format::factory(serialize([new Response('')]), 'serialize')->to_array();
        $this->assertSame(Response::class, $data[0]['__PHP_Incomplete_Class_Name']);
    }

    private function csv($utf16)
    {
        return mb_convert_encoding($utf16, 'UTF-8', 'UTF-16LE');
    }
}
