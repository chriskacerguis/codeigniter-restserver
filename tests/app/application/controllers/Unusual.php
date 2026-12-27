<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * A controller that leaves argument lists unset and brings its own database connection.
 */
class Unusual extends chriskacerguis\RestServer\RestController
{
    public $db = 'own connection';

    public function __construct()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $this->_get_args = null;
        }

        parent::__construct('rest_test');
    }

    protected function _parse_put()
    {
        $this->_put_args = null;
    }

    public function index_get()
    {
        $this->response(['get' => $this->get(), 'db' => $this->rest->db]);
    }

    public function index_put()
    {
        $this->response(['put' => $this->put()]);
    }
}
