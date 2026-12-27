<?php

defined('BASEPATH') or exit('No direct script access allowed');

$config = [
    'base_url'             => 'http://api.example.com/',
    'index_page'           => 'index.php',
    'uri_protocol'         => 'PATH_INFO',
    'url_suffix'           => '',
    'language'             => 'english',
    'charset'              => 'UTF-8',
    'enable_hooks'         => false,
    'subclass_prefix'      => 'MY_',
    'composer_autoload'    => dirname(APPPATH, 3).'/vendor/autoload.php',
    'permitted_uri_chars'  => 'a-z 0-9~%.:_\-',
    'enable_query_strings' => false,
    'allow_get_array'      => true,
    'log_threshold'        => 4,
    'log_path'             => getenv('REST_TEST_DIR').'/',
    'error_views_path'     => VIEWPATH.'errors/',
    'encryption_key'       => REST_TEST_OPTIONS['config']['encryption_key'] ?? 'test-key',
    'sess_driver'          => 'files',
    'sess_cookie_name'     => 'session',
    'sess_expiration'      => 7200,
    'sess_save_path'       => getenv('REST_TEST_DIR'),
    'global_xss_filtering' => REST_TEST_OPTIONS['config']['global_xss_filtering'] ?? false,
    'csrf_protection'      => false,
    'compress_output'      => false,
    'proxy_ips'            => '',
];
