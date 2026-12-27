<?php

namespace chriskacerguis\RestServer\Traits;

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * IP address whitelist and blacklist.
 */
trait RestrictsIpAddresses
{
    /**
     * Checks if the client's ip is in the 'rest_ip_blacklist' config and generates a 401 response.
     *
     * @return void
     */
    protected function _check_blacklist_auth()
    {
        // Same parsing as the whitelist, so stray whitespace in the config cannot cause a miss
        if (in_array($this->input->ip_address(), $this->_parse_ip_list($this->config->item('rest_ip_blacklist')), true)) {
            // Display an error response
            $this->_error_response($this->lang->line('text_rest_ip_denied'), self::HTTP_UNAUTHORIZED);
        }
    }

    /**
     * Check if the client's ip is in the 'rest_ip_whitelist' config and generates a 401 response.
     *
     * @return void
     */
    protected function _check_whitelist_auth()
    {
        // Only addresses listed in the config are allowed. 0.0.0.0 (what CodeIgniter reports for an
        // invalid client address) and 127.0.0.1 (every client, behind a local reverse proxy) are no
        // longer added implicitly; list 127.0.0.1 explicitly if local callers need access.
        $whitelist = $this->_parse_ip_list($this->config->item('rest_ip_whitelist'));

        if (in_array($this->input->ip_address(), $whitelist, true) === false) {
            $this->_error_response($this->lang->line('text_rest_ip_unauthorized'), self::HTTP_UNAUTHORIZED);
        }
    }

    /**
     * Turn a comma separated list of IP addresses from the config into an array.
     *
     * @param string|array|null $list e.g. '10.0.0.1, 10.0.0.2'
     *
     * @return array
     */
    protected function _parse_ip_list($list)
    {
        if (!is_array($list)) {
            $list = explode(',', (string) $list);
        }

        return array_values(array_filter(array_map('trim', $list), 'strlen'));
    }
}
