<?php

/*
 * The few parts of CodeIgniter that Format needs when it is tested without an application.
 * The table library and inflector helper are the real ones.
 */

namespace {
    function &get_instance()
    {
        static $instance;
        if (!$instance) {
            $instance = new stdClass();
            $instance->input = new class() {
                public function get($name)
                {
                    return chriskacerguis\RestServer\Tests\FormatTest::$query[$name] ?? null;
                }
            };
            $instance->load = new class() {
                public function helper($name)
                {
                    require_once BASEPATH.'helpers/'.$name.'_helper.php';
                }

                public function library($name)
                {
                    require_once BASEPATH.'libraries/Table.php';
                    get_instance()->table = new CI_Table();
                }
            };
        }

        return $instance;
    }

    function log_message($level, $message)
    {
    }
}

namespace chriskacerguis\RestServer {
    function fopen($file, $mode)
    {
        return Tests\FormatTest::$fopenFails ? false : \fopen($file, $mode);
    }
}
