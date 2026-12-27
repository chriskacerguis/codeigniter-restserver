<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * An application that has not copied rest.php, so the packaged one is used.
 */
class Packaged extends chriskacerguis\RestServer\RestController
{
    public function index_get()
    {
        $this->response(['realm' => $this->config->item('rest_realm')]);
    }
}
