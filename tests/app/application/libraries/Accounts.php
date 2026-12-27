<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * An authentication library, see 'auth_library_class' in rest.php.
 */
class Accounts
{
    public function check($username, $password)
    {
        if ($username !== 'alice') {
            return; // NULL, as from a query without a result
        }

        return $password === true ? md5('alice:REST API:secret') : $password === 'secret';
    }
}
