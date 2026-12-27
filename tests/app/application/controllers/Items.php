<?php

defined('BASEPATH') or exit('No direct script access allowed');

use chriskacerguis\RestServer\RestController;

/**
 * The API that most tests talk to.
 */
class Items extends RestController
{
    public function __construct()
    {
        foreach (REST_TEST_OPTIONS['props'] as $name => $value) {
            $this->$name = $value;
        }

        parent::__construct('rest_test');
    }

    public function index_get()
    {
        $this->response(['ran' => 'index', 'args' => func_get_args()]);
    }

    public function secure_get()
    {
        $this->response(['ran' => 'secure']);
    }

    public function open_get()
    {
        $this->response(['ran' => 'open']);
    }

    public function open_options()
    {
        $this->response(['ran' => 'open options']);
    }

    protected function hidden_get()
    {
        $this->response(['ran' => 'hidden']);
    }

    public function fail_get()
    {
        throw new Exception('secret detail');
    }

    public function request_get()
    {
        $this->response([
            'lang'    => $this->response->lang,
            'format'  => $this->response->format,
            'ldap_dn' => $this->_user_ldap_dn,
            'user_id' => $this->_apiuser->user_id ?? null,
        ]);
    }

    public function ldap_get()
    {
        // A controller may call the login check itself
        $this->response(['ok' => $this->_perform_ldap_auth('', 'x')]);
    }

    public function input_get()
    {
        $this->show('get');
    }

    public function input_post()
    {
        $this->show('post');
    }

    public function input_put()
    {
        $this->show('put');
    }

    public function input_patch()
    {
        $this->show('patch');
    }

    public function input_delete()
    {
        $this->show('delete');
    }

    public function input_options()
    {
        $this->show('options');
    }

    public function input_head()
    {
        // A HEAD response has no body
        header('X-Name: '.$this->head('Name'));
        header('X-Missing: '.json_encode($this->head('missing')));
        header('X-Has-All: '.json_encode(isset($this->head()['Name'])));
        $this->response(null, 200);
    }

    public function query_post()
    {
        $this->show('query');
    }

    public function validate_post()
    {
        $this->load->library('form_validation');
        $this->form_validation->set_data(['name' => '']);
        $this->form_validation->set_rules('name', 'Name', 'required');
        $this->form_validation->set_rules('email', 'Email', 'required');
        $this->form_validation->run();
        $this->response($this->validation_errors());
    }

    public function data_get()
    {
        $this->response([['id' => 1, 'name' => '<b>'], ['id' => 2, 'name' => 'x']]);
    }

    public function text_get()
    {
        $this->response('plain text');
    }

    public function nothing_get()
    {
        $this->response();
    }

    public function continue_get()
    {
        $this->set_response(['ran' => 'continue'], 201);
        file_put_contents(getenv('REST_TEST_DIR').'/continued', 'yes');
    }

    public function custom_get()
    {
        $this->format = new Shouting_format();
        $this->response('hello');
    }

    private function show($type)
    {
        $this->response(['all' => $this->$type(), 'name' => $this->$type('name'), 'missing' => $this->$type('missing')]);
    }
}

class Shouting_format extends chriskacerguis\RestServer\Format
{
    public function to_shout()
    {
        return strtoupper($this->_data);
    }
}
