<?php

namespace chriskacerguis\RestServer\Traits;

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Writes requests to the log table, with credentials redacted.
 */
trait LogsRequests
{
    /**
     * Add the request to the log table.
     *
     * @param bool $authorized TRUE the user is authorized; otherwise, FALSE
     *
     * @return bool TRUE the data was inserted; otherwise, FALSE
     */
    protected function _log_request($authorized = false)
    {
        $params = $this->_redact_log_params($this->_args);

        // Insert the request into the log table
        $is_inserted = $this->rest->db
            ->insert(
                $this->config->item('rest_logs_table'),
                [
                    'uri'        => $this->_redact_log_uri($this->uri->uri_string()),
                    'method'     => $this->request->method,
                    'params'     => $params ? ($this->config->item('rest_logs_json_params') === true ? json_encode($params) : serialize($params)) : null,
                    'api_key'    => isset($this->rest->key) ? $this->rest->key : '',
                    'ip_address' => $this->input->ip_address(),
                    'time'       => time(),
                    'authorized' => $authorized,
                ]
            );

        // Get the last insert id to update at a later stage of the request
        $this->_insert_id = $this->rest->db->insert_id();

        return $is_inserted;
    }

    /**
     * Updates the log table with the total access time.
     *
     * @author Chris Kacerguis
     *
     * @return bool TRUE log table updated; otherwise, FALSE
     */
    protected function _log_access_time()
    {
        if ($this->_insert_id == '') {
            return false;
        }

        return $this->rest->db->update(
            $this->config->item('rest_logs_table'),
            ['rtime' => $this->_end_rtime - $this->_start_rtime],
            [
                'id' => $this->_insert_id,
            ]
        );
    }

    /**
     * Updates the log table with HTTP response code.
     *
     * @author Justin Chen
     *
     * @param $http_code int HTTP status code
     *
     * @return bool TRUE log table updated; otherwise, FALSE
     */
    protected function _log_response_code($http_code)
    {
        if ($this->_insert_id == '') {
            return false;
        }

        return $this->rest->db->update(
            $this->config->item('rest_logs_table'),
            ['response_code' => $http_code],
            [
                'id' => $this->_insert_id,
            ]
        );
    }

    /**
     * Replace credentials in the request arguments before they are written to the log table.
     * The arguments include every request header, so without this the logs would store
     * Basic auth credentials, session cookies and API keys in plain text.
     *
     * @param array $params The combined request arguments
     *
     * @return array The arguments with sensitive values replaced
     */
    protected function _redact_log_params($params)
    {
        $sensitive = $this->_sensitive_log_names();

        foreach ($params as $name => $value) {
            if (in_array($this->_normalize_log_name($name), $sensitive, true)) {
                $params[$name] = '[REDACTED]';
            } elseif (is_array($value)) {
                $params[$name] = $this->_redact_log_params($value);
            }
        }

        return $params;
    }

    /**
     * Replace credentials passed as URI segments, e.g. /api/users/X-API-KEY/secret.
     *
     * @param string $uri
     *
     * @return string
     */
    private function _redact_log_uri($uri)
    {
        $segments = explode('/', $uri);
        $sensitive = $this->_sensitive_log_names();

        foreach ($segments as $i => $segment) {
            if ($i > 0 && in_array($this->_normalize_log_name($segments[$i - 1]), $sensitive, true)) {
                $segments[$i] = '[REDACTED]';
            }
        }

        return implode('/', $segments);
    }

    /**
     * @return array Normalized names whose values must not be logged
     */
    private function _sensitive_log_names()
    {
        return array_map([$this, '_normalize_log_name'], array_merge(
            $this->log_redacted_params,
            [(string) $this->config->item('rest_key_name')]
        ));
    }

    /**
     * Header names reach PHP with - and _ interchanged, so they are treated as the same.
     *
     * @param string|int $name
     *
     * @return string
     */
    private function _normalize_log_name($name)
    {
        return str_replace('-', '_', strtolower((string) $name));
    }
}
