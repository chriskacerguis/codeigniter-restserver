<?php

// Front controller of the test application, equivalent to CodeIgniter's own index.php
$root = dirname(__DIR__, 3);

define('ENVIRONMENT', 'production');
define('SELF', 'index.php');
define('BASEPATH', $root.'/vendor/codeigniter/framework/system/');
define('FCPATH', __DIR__.'/');
define('SYSDIR', 'system');
define('APPPATH', dirname(__DIR__).'/application/');
define('VIEWPATH', $root.'/vendor/codeigniter/framework/application/views/');

error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED & ~E_USER_NOTICE & ~E_USER_DEPRECATED);

require_once BASEPATH.'core/CodeIgniter.php';
