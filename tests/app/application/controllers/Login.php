<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Starts a session, like the login page of an application would.
 */
class Login extends CI_Controller
{
    public function index()
    {
        $this->load->library('session');
        $this->session->set_userdata('user', 'alice');
    }
}
