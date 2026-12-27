<?php

defined('BASEPATH') or exit('No direct script access allowed');

$config = [
    'timeout'  => 5,
    'server'   => 'ldap.example.com',
    'port'     => 389,
    'binduser' => 'cn=service',
    'bindpw'   => 'service-password',
    'basedn'   => 'dc=example',
];
