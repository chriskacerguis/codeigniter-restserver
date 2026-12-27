<?php

// Runs before every request to the test application, see RequestTestCase::request()
define('REST_TEST_OPTIONS', json_decode(getenv('REST_TEST_OPTIONS'), true));

foreach (REST_TEST_OPTIONS['unset'] as $name) {
    unset($_SERVER[$name]);
}

if (REST_TEST_OPTIONS['ldap']) {
    require __DIR__.'/ldap.php';
}

if (REST_TEST_OPTIONS['fpm']) {
    // Only PHP-FPM has this function
    function fastcgi_finish_request()
    {
        touch(getenv('REST_TEST_DIR').'/finished');

        // The connection is closed: anything printed from here on goes nowhere
        ob_start(function () {
            return '';
        });

        return true;
    }
}

if (getenv('REST_TEST_COVERAGE')) {
    // The final output callback runs after object destructors, so those are covered too
    ob_start(function ($output, $phase) {
        if ($phase & PHP_OUTPUT_HANDLER_FINAL) {
            \pcov\stop();
            file_put_contents(getenv('REST_TEST_COVERAGE'), json_encode(\pcov\collect(\pcov\inclusive, \pcov\waiting())));
        }

        return $output;
    });
    \pcov\start();
}
