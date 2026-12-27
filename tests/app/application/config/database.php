<?php

defined('BASEPATH') or exit('No direct script access allowed');

$active_group = 'default';
$query_builder = true;

$db['default'] = [
    'dsn'      => '',
    'database' => getenv('REST_TEST_DIR').'/test.sqlite',
    'dbdriver' => 'sqlite3',
    'dbprefix' => '',
    'pconnect' => false,
    'db_debug' => true,
    'char_set' => 'utf8',
];
