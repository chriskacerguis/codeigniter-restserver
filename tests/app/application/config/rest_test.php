<?php

defined('BASEPATH') or exit('No direct script access allowed');

// The shipped configuration, with the changes requested by the test
require dirname(APPPATH, 3).'/src/rest.php';

$config = array_replace($config, REST_TEST_OPTIONS['config']);
