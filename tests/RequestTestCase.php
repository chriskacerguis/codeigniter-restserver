<?php

namespace chriskacerguis\RestServer\Tests;

use PHPUnit\Framework\TestCase;
use SebastianBergmann\CodeCoverage\RawCodeCoverageData;
use SQLite3;

/**
 * Sends requests to a real CodeIgniter application (tests/app) that uses the library.
 *
 * Every request runs in its own php-cgi process, because the library ends requests with exit.
 * Lines covered in that process are added to PHPUnit's own coverage report.
 */
abstract class RequestTestCase extends TestCase
{
    const CLIENT_IP = '192.0.2.10';

    /** @var string Temporary directory holding this test's database, sessions and logs */
    protected $dir;

    /** @var SQLite3 */
    protected $db;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/restserver-'.bin2hex(random_bytes(8));
        mkdir($this->dir, 0700);

        $this->db = new SQLite3($this->dir.'/test.sqlite');
        $this->db->exec('
            CREATE TABLE keys (id INTEGER PRIMARY KEY, user_id INT, key TEXT, level INT, ignore_limits INT DEFAULT 0,
                is_private_key INT DEFAULT 0, ip_addresses TEXT, expires INT DEFAULT 0);
            CREATE TABLE logs (id INTEGER PRIMARY KEY, uri TEXT, method TEXT, params TEXT, api_key TEXT, ip_address TEXT,
                time INT, rtime REAL, authorized TEXT, response_code INT);
            CREATE TABLE access (id INTEGER PRIMARY KEY, key TEXT, all_access INT, controller TEXT);
            CREATE TABLE limits (id INTEGER PRIMARY KEY, uri TEXT, count INT, hour_started INT, api_key TEXT);
        ');
    }

    protected function tearDown(): void
    {
        $this->db->close();
        foreach (glob($this->dir.'/*') as $file) {
            unlink($file);
        }
        rmdir($this->dir);
    }

    /**
     * @param string $uri     Path and query string
     * @param array  $options 'method', 'headers', 'body' and 'server' describe the request; 'config' overrides
     *                        rest.php; 'props' sets controller properties; 'ldap', 'ini', 'fpm' and 'unset' (names to
     *                        remove from $_SERVER) set up the environment
     */
    protected function request($uri, array $options = [])
    {
        $parts = explode('?', $uri, 2);
        $body = $options['body'] ?? '';
        $coverage = $this->getTestResultObject()->getCodeCoverage();
        $coverageFile = $this->dir.'/coverage.json';
        $front = __DIR__.'/app/public/index.php';

        $env = [
            'PATH'              => getenv('PATH'),
            'REDIRECT_STATUS'   => '200',
            'SCRIPT_FILENAME'   => $front,
            'SCRIPT_NAME'       => '/index.php',
            'PATH_INFO'         => $parts[0],
            'REQUEST_URI'       => $uri,
            'QUERY_STRING'      => $parts[1] ?? '',
            'REQUEST_METHOD'    => $options['method'] ?? 'GET',
            'CONTENT_LENGTH'    => (string) strlen($body),
            'REMOTE_ADDR'       => self::CLIENT_IP,
            'HTTP_HOST'         => 'api.example.com',
            'SERVER_PROTOCOL'   => 'HTTP/1.1',
            'REST_TEST_DIR'     => $this->dir,
            'REST_TEST_OPTIONS' => json_encode([
                'config' => $options['config'] ?? [],
                'props'  => $options['props'] ?? [],
                'ldap'   => $options['ldap'] ?? [],
                'fpm'    => $options['fpm'] ?? false,
                'unset'  => $options['unset'] ?? [],
            ]),
            'REST_TEST_COVERAGE' => $coverage ? $coverageFile : '',
        ];
        foreach ($options['headers'] ?? [] as $name => $value) {
            $name = strtoupper(str_replace('-', '_', $name));
            $env[$name === 'CONTENT_TYPE' ? $name : 'HTTP_'.$name] = $value;
        }
        $env = ($options['server'] ?? []) + $env;

        $command = 'exec php-cgi';
        $ini = ($options['ini'] ?? []) + [
            'auto_prepend_file' => __DIR__.'/app/prepend.php',
            'display_errors'    => '0',
            'opcache.enable'    => '0',
            'pcov.enabled'      => $coverage ? '1' : '0',
            'pcov.directory'    => dirname(__DIR__).'/src',
        ];
        foreach ($ini as $name => $value) {
            $command .= ' -d '.escapeshellarg($name.'='.$value);
        }

        $process = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], ['file', $this->dir.'/stderr', 'a']], $pipes, null, $env);
        fwrite($pipes[0], $body);
        fclose($pipes[0]);
        $raw = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        proc_close($process);

        if ($coverage) {
            $this->assertFileExists($coverageFile, 'The request did not report coverage: '.$raw);
            $lines = json_decode(file_get_contents($coverageFile), true);
            unlink($coverageFile);
            $coverage->append(
                class_exists(RawCodeCoverageData::class) ? RawCodeCoverageData::fromXdebugWithoutPathCoverage($lines) : $lines,
                $this
            );
        }

        return new Response($raw);
    }

    protected function insert($table, array $row)
    {
        $statement = $this->db->prepare(sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $table,
            implode(',', array_keys($row)),
            implode(',', array_fill(0, count($row), '?'))
        ));
        foreach (array_values($row) as $i => $value) {
            $statement->bindValue($i + 1, $value);
        }
        $statement->execute();
    }

    protected function row($table)
    {
        return $this->db->querySingle("SELECT * FROM $table ORDER BY id DESC LIMIT 1", true);
    }

    /** The application's CodeIgniter log */
    protected function appLog()
    {
        return implode('', array_map('file_get_contents', glob($this->dir.'/log-*')));
    }

    protected static function basic($username, $password)
    {
        return ['Authorization' => 'Basic '.base64_encode($username.':'.$password)];
    }

    protected function assertRefused($status, $message, Response $response)
    {
        $this->assertSame(['status' => false, 'error' => $message], $response->json(), $response->body);
        $this->assertSame($status, $response->status);
    }

    protected function assertRan($handler, Response $response)
    {
        $this->assertSame(['ran' => $handler], $response->json(), $response->body);
        $this->assertSame(200, $response->status);
    }
}
