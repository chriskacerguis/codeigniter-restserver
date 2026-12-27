<?php

namespace chriskacerguis\RestServer\Tests;

/**
 * The parsed output of one request to the test application.
 */
class Response
{
    public $status = 200;
    public $headers = [];
    public $body;

    public function __construct($raw)
    {
        list($head, $this->body) = array_pad(explode("\r\n\r\n", $raw, 2), 2, '');

        foreach (explode("\r\n", $head) as $line) {
            list($name, $value) = array_pad(explode(': ', $line, 2), 2, '');
            if ($name === 'Status') {
                $this->status = (int) $value;
            } else {
                $this->headers[strtolower($name)][] = $value;
            }
        }
    }

    public function header($name)
    {
        return isset($this->headers[strtolower($name)]) ? implode(', ', $this->headers[strtolower($name)]) : null;
    }

    public function json()
    {
        return json_decode($this->body, true);
    }
}
