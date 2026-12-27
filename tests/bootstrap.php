<?php

// The library's files refuse to load outside CodeIgniter, so point BASEPATH at the real framework
define('BASEPATH', dirname(__DIR__).'/vendor/codeigniter/framework/system/');
define('APPPATH', __DIR__.'/app/application/');

require dirname(__DIR__).'/vendor/autoload.php';
