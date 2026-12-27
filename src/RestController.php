<?php

namespace chriskacerguis\RestServer;

// Absolute path, so the include_path or working directory can never supply a different Format.php,
// and _once so it does not collide with a Format class already loaded by the Composer autoloader
require_once __DIR__.'/Format.php';

use Exception;
use stdClass;

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * CodeIgniter Rest Controller
 * A fully RESTful server implementation for CodeIgniter using one library, one config file and one controller.
 *
 * @link            https://github.com/chriskacerguis/codeigniter-restserver
 *
 * @version         4.0.0
 */
class RestController extends \CI_Controller
{
    /**
     * This defines the rest format
     * Must be overridden it in a controller so that it is set.
     *
     * @var string|null
     */
    protected $rest_format = null;

    /**
     * Defines the list of method properties such as limit, log and level.
     *
     * @var array
     */
    protected $methods = [];

    /**
     * Defines https status.
     */
    protected $http_status = [];

    /**
     * List of allowed HTTP methods.
     *
     * @var array
     */
    protected $allowed_http_methods = ['get', 'delete', 'post', 'put', 'options', 'patch', 'head'];

    /**
     * Contains details about the request
     * Fields: body, format, method, ssl
     * Note: This is a dynamic object (stdClass).
     *
     * @var object
     */
    protected $request = null;

    /**
     * Contains details about the response
     * Fields: format, lang
     * Note: This is a dynamic object (stdClass).
     *
     * @var object
     */
    protected $response = null;

    /**
     * Contains details about the REST API
     * Fields: db, ignore_limits, key, level, user_id
     * Note: This is a dynamic object (stdClass).
     *
     * @var object
     */
    protected $rest = null;

    /**
     * The arguments for the GET request method.
     *
     * @var array
     */
    protected $_get_args = [];

    /**
     * The arguments for the POST request method.
     *
     * @var array
     */
    protected $_post_args = [];

    /**
     * The arguments for the PUT request method.
     *
     * @var array
     */
    protected $_put_args = [];

    /**
     * The arguments for the DELETE request method.
     *
     * @var array
     */
    protected $_delete_args = [];

    /**
     * The arguments for the PATCH request method.
     *
     * @var array
     */
    protected $_patch_args = [];

    /**
     * The arguments for the HEAD request method.
     *
     * @var array
     */
    protected $_head_args = [];

    /**
     * The arguments for the OPTIONS request method.
     *
     * @var array
     */
    protected $_options_args = [];

    /**
     * The arguments for the query parameters.
     *
     * @var array
     */
    protected $_query_args = [];

    /**
     * The arguments from GET, POST, PUT, DELETE, PATCH, HEAD and OPTIONS request methods combined.
     *
     * @var array
     */
    protected $_args = [];

    /**
     * The insert_id of the log entry (if we have one).
     *
     * @var string
     */
    protected $_insert_id = '';

    /**
     * If the request is allowed based on the API key provided.
     *
     * @var bool
     */
    protected $_allow = true;

    /**
     * The LDAP Distinguished Name of the User post authentication.
     *
     * @var string
     */
    protected $_user_ldap_dn = '';

    /**
     * The start of the response time from the server.
     *
     * @var number
     */
    protected $_start_rtime;

    /**
     * The end of the response time from the server.
     *
     * @var number
     */
    protected $_end_rtime;

    /**
     * List all supported methods, the first will be the default format.
     *
     * @var array
     */
    protected $_supported_formats = [
        'json'       => 'application/json',
        'array'      => 'application/json',
        'csv'        => 'application/csv',
        'html'       => 'text/html',
        'jsonp'      => 'application/javascript',
        'php'        => 'text/plain',
        'serialized' => 'application/vnd.php.serialized',
        'xml'        => 'application/xml',
    ];

    /**
     * Information about the current API user.
     *
     * @var object
     */
    protected $_apiuser;

    /**
     * Whether or not to perform a CORS check and apply CORS headers to the request.
     *
     * @var bool
     */
    protected $check_cors = null;

    /**
     * Enable XSS flag
     * Determines whether the XSS filter is always active when
     * GET, OPTIONS, HEAD, POST, PUT, DELETE and PATCH data is encountered
     * Set automatically based on config setting.
     *
     * @var bool
     */
    protected $_enable_xss = false;

    /**
     * Request headers and arguments whose values are never written to the log table (case-insensitive).
     * The configured API key header ('rest_key_name') is always redacted as well.
     *
     * @var array
     */
    protected $log_redacted_params = [
        'Authorization', 'Proxy-Authorization', 'Authentication', 'Cookie', 'password', 'passwd', 'pwd',
        'token', 'access_token', 'refresh_token', 'client_secret', 'secret', 'api_key',
    ];

    private $is_valid_request = true;

    /**
     * Set when a digest response used a correctly signed but expired nonce, so the
     * challenge can tell the client to retry with a fresh nonce instead of re-prompting.
     *
     * @var bool
     */
    private $digest_nonce_stale = false;

    /**
     * Common HTTP status codes and their respective description.
     *
     * @link http://www.restapitutorial.com/httpstatuscodes.html
     */
    const HTTP_OK = 200;
    const HTTP_CREATED = 201;
    const HTTP_NOT_MODIFIED = 304;
    const HTTP_BAD_REQUEST = 400;
    const HTTP_UNAUTHORIZED = 401;
    const HTTP_FORBIDDEN = 403;
    const HTTP_NOT_FOUND = 404;
    const HTTP_METHOD_NOT_ALLOWED = 405;
    const HTTP_NOT_ACCEPTABLE = 406;
    const HTTP_INTERNAL_ERROR = 500;

    /**
     * @var Format
     */
    protected $format;

    /**
     * @var bool
     */
    protected $auth_override;

    /**
     * Extend this function to apply additional checking early on in the process.
     *
     * @return void
     */
    protected function early_checks()
    {
    }

    /**
     * Constructor for the REST API.
     *
     * @param string $config Configuration filename minus the file extension
     *                       e.g: my_rest.php is passed as 'my_rest'
     */
    public function __construct($config = 'rest')
    {
        parent::__construct();

        // Set the default value of global xss filtering. Same approach as CodeIgniter 3
        $this->_enable_xss = ($this->config->item('global_xss_filtering') === true);

        // Don't try to parse template variables like {elapsed_time} and {memory_usage}
        // when output is displayed for not damaging data accidentally
        $this->output->parse_exec_vars = false;

        // Load the rest.php configuration file
        $this->get_local_config($config);

        // Log the loading time to the log table
        if ($this->config->item('rest_enable_logging') === true) {
            // Start the timer for how long the request takes
            $this->_start_rtime = microtime(true);
        }

        // Determine supported output formats from configuration
        $supported_formats = $this->config->item('rest_supported_formats');

        // Validate the configuration setting output formats
        if (empty($supported_formats)) {
            $supported_formats = [];
        }

        if (!is_array($supported_formats)) {
            $supported_formats = [$supported_formats];
        }

        // Add silently the default output format if it is missing
        $default_format = $this->_get_default_output_format();
        if (!in_array($default_format, $supported_formats)) {
            $supported_formats[] = $default_format;
        }

        // Now update $this->_supported_formats
        $this->_supported_formats = array_intersect_key($this->_supported_formats, array_flip($supported_formats));

        // Get the language
        $language = $this->config->item('rest_language');
        if ($language === null) {
            $language = 'english';
        }

        // Load the language file
        $this->lang->load('rest_controller', $language, false, true, __DIR__.'/../');

        // Initialise the response, request and rest objects
        $this->request = new stdClass();
        $this->response = new stdClass();
        $this->rest = new stdClass();

        // Check to see if the current IP address is blacklisted
        if ($this->config->item('rest_ip_blacklist_enabled') === true) {
            $this->_check_blacklist_auth();
        }

        // Determine whether the connection is HTTPS
        $this->request->ssl = is_https();

        // How is this request being made? GET, POST, PATCH, DELETE, INSERT, PUT, HEAD or OPTIONS
        $this->request->method = $this->_detect_method();

        // Check for CORS access request
        $check_cors = $this->config->item('check_cors');
        if ($check_cors === true) {
            $this->_check_cors();
        }

        // Create an argument container if it doesn't exist e.g. _get_args
        if (isset($this->{'_'.$this->request->method.'_args'}) === false) {
            $this->{'_'.$this->request->method.'_args'} = [];
        }

        // Set up the query parameters
        $this->_parse_query();

        // Set up the GET variables
        $this->_get_args = array_merge($this->_get_args, $this->uri->ruri_to_assoc());

        // Try to find a format for the request (means we have a request body)
        $this->request->format = $this->_detect_input_format();

        // Not all methods have a body attached with them
        $this->request->body = null;

        $this->{'_parse_'.$this->request->method}();

        // Fix parse method return arguments null
        if ($this->{'_'.$this->request->method.'_args'} === null) {
            $this->{'_'.$this->request->method.'_args'} = [];
        }

        // Which format should the data be returned in?
        $this->response->format = $this->_detect_output_format();

        // Which language should the data be returned in?
        $this->response->lang = $this->_detect_lang();

        // Now we know all about our request, let's try and parse the body if it exists
        if ($this->request->format && $this->request->body) {
            $this->request->body = Format::factory($this->request->body, $this->request->format)->to_array();

            // Assign payload arguments to proper method container
            $this->{'_'.$this->request->method.'_args'} = $this->request->body;
        }

        //get header vars
        $this->_head_args = $this->input->request_headers();

        // Merge both for one mega-args variable
        $this->_args = array_merge(
            $this->_get_args,
            $this->_options_args,
            $this->_patch_args,
            $this->_head_args,
            $this->_put_args,
            $this->_post_args,
            $this->_delete_args,
            $this->{'_'.$this->request->method.'_args'}
        );

        // Extend this function to apply additional checking early on in the process
        $this->early_checks();

        // Load DB if its enabled
        if ($this->config->item('rest_database_group') && ($this->config->item('rest_enable_keys') || $this->config->item('rest_enable_logging'))) {
            $this->rest->db = $this->load->database($this->config->item('rest_database_group'), true);
        }

        // Use whatever database is in use (isset returns FALSE)
        elseif (property_exists($this, 'db')) {
            $this->rest->db = $this->db;
        }

        // Refuse plain HTTP before asking for, or checking, any credentials
        if ($this->config->item('force_https') && $this->request->ssl === false) {
            $this->response([
                $this->config->item('rest_status_field_name')  => false,
                $this->config->item('rest_message_field_name') => $this->lang->line('text_rest_unsupported'),
            ], self::HTTP_FORBIDDEN);
        }

        // Check if there is a specific auth type for the current class/method
        // _auth_override_check could exit so we need $this->rest->db initialized before
        $this->auth_override = $this->_auth_override_check();

        // The global whitelist applies whichever login type is used, including none at all.
        // Only an explicit auth override for the class/method takes precedence
        if ($this->config->item('rest_ip_whitelist_enabled') && $this->auth_override === false) {
            $this->_check_whitelist_auth();
        }

        // Checking for keys? GET TO WorK!
        // Skip keys test for $config['auth_override_class_method']['class'['method'] = 'none'
        if ($this->config->item('rest_enable_keys') && $this->auth_override !== true) {
            $this->_allow = $this->_detect_api_key();
        }

        // Only allow ajax requests
        if ($this->input->is_ajax_request() === false && $this->config->item('rest_ajax_only')) {
            // Display an error response
            $this->response([
                $this->config->item('rest_status_field_name')  => false,
                $this->config->item('rest_message_field_name') => $this->lang->line('text_rest_ajax_only'),
            ], self::HTTP_NOT_ACCEPTABLE);
        }

        // When there is no specific override for the current class/method, use the default auth value set in the config
        if ($this->auth_override === false &&
            (!($this->config->item('rest_enable_keys') && $this->_allow === true) ||
                ($this->config->item('allow_auth_and_keys') === true && $this->_allow === true))) {
            $rest_auth = strtolower((string) $this->config->item('rest_auth'));
            switch ($rest_auth) {
                case '':
                case 'none':
                    break;
                case 'basic':
                    $this->_prepare_basic_auth();
                    break;
                case 'digest':
                    $this->_prepare_digest_auth();
                    break;
                case 'session':
                    $this->_check_php_session();
                    break;
                default:
                    $this->_deny_unknown_auth($rest_auth);
            }
        }
    }

    /**
     * @param $config_file
     */
    private function get_local_config($config_file)
    {
        if (file_exists(APPPATH.'config/'.$config_file.'.php')) {
            $this->load->config($config_file, false);
        } else {
            if (file_exists(__DIR__.'/'.$config_file.'.php')) {
                $config = [];
                include __DIR__.'/'.$config_file.'.php';
                foreach ($config as $key => $value) {
                    $this->config->set_item($key, $value);
                }
            }
        }
    }

    /**
     * De-constructor.
     *
     * @author Chris Kacerguis
     *
     * @return void
     */
    public function __destruct()
    {
        // Log the loading time to the log table
        if ($this->config->item('rest_enable_logging') === true) {
            // Get the current timestamp
            $this->_end_rtime = microtime(true);

            $this->_log_access_time();
        }
    }

    /**
     * Requests are not made to methods directly, the request will be for
     * an "object". This simply maps the object and method to the correct
     * Controller method.
     *
     * @param string $object_called
     * @param array  $arguments     The arguments passed to the controller method
     *
     * @throws Exception
     */
    public function _remap($object_called, $arguments = [])
    {
        // Should we answer if not over SSL?
        if ($this->config->item('force_https') && $this->request->ssl === false) {
            $this->response([
                $this->config->item('rest_status_field_name')  => false,
                $this->config->item('rest_message_field_name') => $this->lang->line('text_rest_unsupported'),
            ], self::HTTP_FORBIDDEN);
        }

        // Remove the supported format from the function name e.g. index.json => index
        $object_called = $this->_strip_format_extension($object_called);

        // Does this method exist? If not, try executing an index method
        $controller_method = $this->_find_handler($object_called.'_'.$this->request->method);
        if ($controller_method === null) {
            $controller_method = $this->_find_handler('index_'.$this->request->method);
            array_unshift($arguments, $object_called);
        }

        // Do we want to log this method (if allowed by config)?
        $log_method = $this->_method_setting($controller_method, 'log') !== false;

        // Use keys for this method?
        $use_key = $this->_method_setting($controller_method, 'key') !== false;

        // They provided a key, but it wasn't valid, so get them out of here
        if ($this->config->item('rest_enable_keys') && $use_key && $this->_allow === false) {
            if ($this->config->item('rest_enable_logging') && $log_method) {
                $this->_log_request();
            }

            // fix cross site to option request error
            if ($this->request->method == 'options') {
                exit;
            }

            $this->response([
                $this->config->item('rest_status_field_name')  => false,
                $this->config->item('rest_message_field_name') => sprintf($this->lang->line('text_rest_invalid_api_key'), $this->rest->key),
            ], self::HTTP_FORBIDDEN);
        }

        // Check to see if this key has access to the requested controller
        if ($this->config->item('rest_enable_keys') && $use_key && empty($this->rest->key) === false && $this->_check_access() === false) {
            if ($this->config->item('rest_enable_logging') && $log_method) {
                $this->_log_request();
            }

            $this->response([
                $this->config->item('rest_status_field_name')  => false,
                $this->config->item('rest_message_field_name') => $this->lang->line('text_rest_api_key_unauthorized'),
            ], self::HTTP_UNAUTHORIZED);
        }

        // Sure it exists, but can they do anything with it?
        if ($controller_method === null) {
            $this->response([
                $this->config->item('rest_status_field_name')  => false,
                $this->config->item('rest_message_field_name') => $this->lang->line('text_rest_unknown_method'),
            ], self::HTTP_METHOD_NOT_ALLOWED);
        }

        // Doing key related stuff? Can only do it if they have a key right?
        if ($this->config->item('rest_enable_keys') && empty($this->rest->key) === false) {
            // Check the limit
            if ($this->config->item('rest_enable_limits') && $this->_check_limit($controller_method) === false) {
                $response = [$this->config->item('rest_status_field_name') => false, $this->config->item('rest_message_field_name') => $this->lang->line('text_rest_api_key_time_limit')];
                $this->response($response, self::HTTP_UNAUTHORIZED);
            }

            // If no level is set use 0, they probably aren't using permissions
            $level = $this->_method_setting($controller_method, 'level') ?? 0;

            // If no level is set, or it is lower than/equal to the key's level
            $authorized = $level <= $this->rest->level;
            // IM TELLIN!
            if ($this->config->item('rest_enable_logging') && $log_method) {
                $this->_log_request($authorized);
            }
            if ($authorized === false) {
                // They don't have good enough perms
                $response = [$this->config->item('rest_status_field_name') => false, $this->config->item('rest_message_field_name') => $this->lang->line('text_rest_api_key_permissions')];
                $this->response($response, self::HTTP_UNAUTHORIZED);
            }
        }

        //check request limit by ip without login
        elseif ($this->config->item('rest_limits_method') == 'IP_ADDRESS' && $this->config->item('rest_enable_limits') && $this->_check_limit($controller_method) === false) {
            $response = [$this->config->item('rest_status_field_name') => false, $this->config->item('rest_message_field_name') => $this->lang->line('text_rest_ip_address_time_limit')];
            $this->response($response, self::HTTP_UNAUTHORIZED);
        }

        // No key stuff, but record that stuff is happening
        elseif ($this->config->item('rest_enable_logging') && $log_method) {
            $this->_log_request($authorized = true);
        }

        // Call the controller method and passed arguments
        try {
            if ($this->is_valid_request) {
                call_user_func_array([$this, $controller_method], $arguments);
            }
        } catch (Exception $ex) {
            if ($this->config->item('rest_handle_exceptions') === false) {
                throw $ex;
            }

            $_error = &load_class('Exceptions', 'core');
            $_error->log_exception('error', 'Exception: '.$ex->getMessage(), $ex->getFile(), $ex->getLine());

            // Only show the message, file names and backtrace where PHP is configured to display errors
            if (filter_var(ini_get('display_errors'), FILTER_VALIDATE_BOOLEAN) || in_array(strtolower((string) ini_get('display_errors')), ['stdout', 'stderr'], true)) {
                set_status_header(self::HTTP_INTERNAL_ERROR);
                $_error->show_exception($ex);

                return;
            }

            $this->response([
                $this->config->item('rest_status_field_name')  => false,
                $this->config->item('rest_message_field_name') => 'Internal server error',
            ], self::HTTP_INTERNAL_ERROR);
        }
    }

    /**
     * Remove a supported format from the end of a method name e.g. index.json => index.
     *
     * @param string $name
     *
     * @return string
     */
    private function _strip_format_extension($name)
    {
        return preg_replace('/^(.*)\.(?:'.implode('|', array_keys($this->_supported_formats)).')$/', '$1', $name);
    }

    /**
     * Find the public method that handles a request.
     *
     * PHP method names are case-insensitive but config lookups are not, so the name is returned exactly
     * as declared. Otherwise /api/USERS would run users_get() without the rules configured for it.
     *
     * @param string $name e.g. 'users_get'
     *
     * @return string|null The declared method name, or NULL if there is no such public method
     */
    private function _find_handler($name)
    {
        if (!method_exists($this, $name)) {
            return null;
        }

        $method = new \ReflectionMethod($this, $name);

        return $method->isPublic() ? $method->getName() : null;
    }

    /**
     * Read a setting from $this->methods, ignoring the case of the method name.
     *
     * @param string|null $controller_method e.g. 'users_get'
     * @param string      $setting           'level', 'limit', 'time', 'log' or 'key'
     *
     * @return mixed|null NULL if it is not set
     */
    private function _method_setting($controller_method, $setting)
    {
        return $this->_lookup($this->_lookup($this->methods, $controller_method), $setting);
    }

    /**
     * Case-insensitive array lookup. An exact match is preferred.
     *
     * @param mixed       $array
     * @param string|null $key
     *
     * @return mixed|null NULL if $array is not an array or has no such key
     */
    private function _lookup($array, $key)
    {
        if (!is_array($array) || $key === null) {
            return null;
        }

        return $array[$key] ?? array_change_key_case($array, CASE_LOWER)[strtolower($key)] ?? null;
    }

    /**
     * Takes mixed data and optionally a status code, then creates the response.
     *
     * @param array|null $data      Data to output to the user
     * @param int|null   $http_code HTTP status code
     * @param bool       $continue  TRUE to flush the response to the client and continue
     *                              running the script; otherwise, exit
     */
    public function response($data = null, $http_code = null, $continue = false)
    {
        // If the HTTP status is not NULL, then cast as an integer so as to be safe later on in the process
        if ($http_code !== null) {
            $http_code = (int) $http_code;
        }

        $output = null;
        $format = $this->response->format ?? null;

        // If data is NULL and no HTTP status code provided, then respond with a 404
        if ($data === null && $http_code === null) {
            $http_code = self::HTTP_NOT_FOUND;
        } elseif ($data !== null) {
            // If the format method exists, call and return the output in that format
            $formatter = null;
            if ($format !== null && $this->format && method_exists($this->format, 'to_'.$format)) {
                $formatter = $this->format::factory($data);
            } elseif ($format !== null && method_exists(Format::class, 'to_'.$format)) {
                $formatter = Format::factory($data);
            }

            if ($formatter !== null) {
                $output = $formatter->{'to_'.$format}();

                // JSONP is only served as JavaScript when a valid callback was supplied; otherwise the
                // output is plain JSON and must be labelled as such (CORB / content sniffing protection)
                $content_type = $this->_supported_formats[$format];
                if ($format === 'jsonp' && Format::jsonp_callback() === null) {
                    $content_type = $this->_supported_formats['json'] ?? 'application/json';
                }
                $this->output->set_content_type($content_type, strtolower($this->config->item('charset')));

                // An array must be parsed as a string, so as not to cause an array to string error
                // Json is the most appropriate form for such a data type
                if ($format === 'array') {
                    $output = Format::factory($output)->to_json();
                }
            } else {
                // If an array or object, then parse as a json, so as to be a 'string'
                if (is_array($data) || is_object($data)) {
                    $data = Format::factory($data)->to_json();
                    $this->output->set_content_type('application/json', strtolower((string) $this->config->item('charset')));
                }

                // Format is not supported, so output the raw data as a string
                $output = $data;
            }
        }

        // If not greater than zero, then set the HTTP status code as 200 by default
        $http_code > 0 || $http_code = self::HTTP_OK;

        $this->output->set_status_header($http_code);

        // Stop browsers from sniffing a response into an executable or renderable type
        $this->output->set_header('X-Content-Type-Options: nosniff');

        if ($this->config->item('rest_enable_logging') === true) {
            $this->_log_response_code($http_code);
        }

        $this->output->set_output($output);

        if ($continue === false) {
            // Display the data and stop execution. This must always exit: every authentication and
            // authorization failure relies on response() to prevent the controller method from running
            $this->output->_display();
            exit;
        }

        if (is_callable('fastcgi_finish_request')) {
            // Send the response to the client now and keep running the script (PHP-FPM only)
            ignore_user_abort(true);
            $this->output->_display();
            fastcgi_finish_request();
        }
        // Otherwise the framework sends the buffered output once the controller method returns
    }

    /**
     * Takes mixed data and optionally a status code, then creates the response
     * within the buffers of the Output class. The response is sent to the client
     * lately by the framework, after the current controller's method termination.
     * All the hooks after the controller's method termination are executable.
     *
     * @param array|null $data      Data to output to the user
     * @param int|null   $http_code HTTP status code
     */
    public function set_response($data = null, $http_code = null)
    {
        $this->response($data, $http_code, true);
    }

    /**
     * Get the input format e.g. json or xml.
     *
     * @return string|null Supported input format; otherwise, NULL
     */
    protected function _detect_input_format()
    {
        // Get the CONTENT-TYPE value from the SERVER variable
        $content_type = $this->input->server('CONTENT_TYPE');

        if (empty($content_type) === false) {
            // If a semi-colon exists in the string, then explode by ; and get the value of where
            // the current array pointer resides. This will generally be the first element of the array
            $content_type = (strpos($content_type, ';') !== false ? current(explode(';', $content_type)) : $content_type);

            $content_type = strtolower(trim($content_type));

            // Check all formats against the CONTENT-TYPE header
            foreach ($this->_supported_formats as $type => $mime) {
                // Only accept request bodies in formats that Format knows how to parse. This deliberately
                // excludes PHP serialized bodies, which must never be unserialized from an untrusted client
                if ($content_type === $mime && method_exists(Format::class, '_from_'.$type)) {
                    return $type;
                }
            }
        }

        return null;
    }

    /**
     * Gets the default format from the configuration. Fallbacks to 'json'
     * if the corresponding configuration option $config['rest_default_format']
     * is missing or is empty.
     *
     * @return string The default supported input format
     */
    protected function _get_default_output_format()
    {
        $default_format = (string) $this->config->item('rest_default_format');

        return $default_format === '' ? 'json' : $default_format;
    }

    /**
     * Detect which format should be used to output the data.
     *
     * @return mixed|null|string Output format
     */
    protected function _detect_output_format()
    {
        // Concatenate formats to a regex pattern e.g. \.(csv|json|xml)
        $pattern = '/\.('.implode('|', array_keys($this->_supported_formats)).')($|\/)/';
        $matches = [];

        // Check if a file extension is used e.g. http://example.com/api/index.json?param1=param2
        if (preg_match($pattern, $this->uri->uri_string(), $matches)) {
            return $matches[1];
        }

        // Get the format parameter named as 'format'
        if (isset($this->_get_args['format']) && is_string($this->_get_args['format'])) {
            $format = strtolower($this->_get_args['format']);

            if (isset($this->_supported_formats[$format]) === true) {
                return $format;
            }
        }

        // Get the HTTP_ACCEPT server variable
        $http_accept = $this->input->server('HTTP_ACCEPT');

        // Otherwise, check the HTTP_ACCEPT server variable
        if ($this->config->item('rest_ignore_http_accept') === false && $http_accept !== null) {
            // Check all formats against the HTTP_ACCEPT header
            foreach (array_keys($this->_supported_formats) as $format) {
                // Has this format been requested?
                if (strpos($http_accept, $format) !== false) {
                    if ($format !== 'html' && $format !== 'xml') {
                        // If not HTML or XML assume it's correct
                        return $format;
                    } elseif ($format === 'html' && strpos($http_accept, 'xml') === false) {
                        // HTML or XML have shown up as a match
                        // If it is truly HTML, it wont want any XML
                        return $format;
                    } elseif ($format === 'xml' && strpos($http_accept, 'html') === false) {
                        // If it is truly XML, it wont want any HTML
                        return $format;
                    }
                }
            }
        }

        // Check if the controller has a default format
        if (empty($this->rest_format) === false) {
            return $this->rest_format;
        }

        // Obtain the default format from the configuration
        return $this->_get_default_output_format();
    }

    /**
     * Get the HTTP request string e.g. get or post.
     *
     * @return string|null Supported request method as a lowercase string; otherwise, NULL if not supported
     */
    protected function _detect_method()
    {
        // Declare a variable to store the method
        $method = null;

        // Method emulation is only honoured on POST requests. Allowing it on GET would let a plain link
        // or image tag issue a PUT/PATCH/DELETE, and a safe method must never become an unsafe one
        if ($this->config->item('enable_emulate_request') === true && $this->input->method() === 'post') {
            $method = $this->input->post('_method');
            if ($method === null) {
                $method = $this->input->server('HTTP_X_HTTP_METHOD_OVERRIDE');
            }

            $method = is_string($method) ? strtolower(trim($method)) : null;
        }

        if (empty($method)) {
            // Get the request method as a lowercase string
            $method = $this->input->method();
        }

        return in_array($method, $this->allowed_http_methods) && method_exists($this, '_parse_'.$method) ? $method : 'get';
    }

    /**
     * See if the user has provided an API key.
     *
     * @return bool
     */
    protected function _detect_api_key()
    {
        // Get the api key name variable set in the rest config file
        $api_key_variable = $this->config->item('rest_key_name');

        // Work out the name of the SERVER entry based on config
        $key_name = 'HTTP_'.strtoupper(str_replace('-', '_', $api_key_variable));

        $this->rest->key = null;
        $this->rest->level = null;
        $this->rest->user_id = null;
        $this->rest->ignore_limits = false;

        // Find the key from server or arguments
        $key = isset($this->_args[$api_key_variable]) ? $this->_args[$api_key_variable] : $this->input->server($key_name);

        // Only look up well-formed keys: a string of 1 to 255 printable ASCII characters, without spaces.
        // Anything else (including arrays, e.g. ?X-API-KEY[]=a) is rejected before it reaches the database
        if (is_string($key) && preg_match('/\A[\x21-\x7E]{1,255}\z/', $key) === 1) {
            $this->rest->key = $key;

            if (!($row = $this->rest->db->where($this->config->item('rest_key_column'), $key)->get($this->config->item('rest_keys_table'))->row())) {
                return false;
            }

            if ($this->config->item('rest_keys_expire') === true && $row->{$this->config->item('rest_keys_expiry_column')} < time()) {
                return false;
            }

            isset($row->user_id) && $this->rest->user_id = $row->user_id;
            isset($row->level) && $this->rest->level = $row->level;
            isset($row->ignore_limits) && $this->rest->ignore_limits = $row->ignore_limits;

            $this->_apiuser = $row;

            /*
             * If "is private key" is enabled, compare the ip address with the list
             * of valid ip addresses stored in the database
             */
            if (empty($row->is_private_key) === false) {
                // Check for a list of valid ip addresses
                if (isset($row->ip_addresses)) {
                    // multiple ip addresses must be separated using a comma, explode and loop
                    $list_ip_addresses = explode(',', $row->ip_addresses);
                    $ip_address = $this->input->ip_address();
                    $found_address = false;

                    foreach ($list_ip_addresses as $list_ip) {
                        if ($ip_address === trim($list_ip)) {
                            // there is a match, set the the value to TRUE and break out of the loop
                            $found_address = true;
                            break;
                        }
                    }

                    return $found_address;
                } else {
                    // There should be at least one IP address for this private key
                    return false;
                }
            }

            return true;
        }

        // No key has been sent
        return false;
    }

    /**
     * Preferred return language.
     *
     * @return string|null|array The language code
     */
    protected function _detect_lang()
    {
        $lang = $this->input->server('HTTP_ACCEPT_LANGUAGE');
        if ($lang === null) {
            return;
        }

        // It appears more than one language has been sent using a comma delimiter
        if (strpos($lang, ',') !== false) {
            $langs = explode(',', $lang);

            $return_langs = [];
            foreach ($langs as $lang) {
                // Remove weight and trim leading and trailing whitespace
                list($lang) = explode(';', $lang);
                $return_langs[] = trim($lang);
            }

            return $return_langs;
        }

        // Otherwise simply return as a string
        return $lang;
    }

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
        if (!is_array($params)) {
            return $params;
        }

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

    /**
     * Check if the requests to a controller method exceed a limit.
     *
     * @param string $controller_method The method being called
     *
     * @return bool TRUE the call limit is below the threshold; otherwise, FALSE
     */
    protected function _check_limit($controller_method)
    {
        // They are special, or it might not even have a limit
        if (empty($this->rest->ignore_limits) === false) {
            // Everything is fine
            return true;
        }

        $api_key = isset($this->rest->key) ? $this->rest->key : '';

        switch ($this->config->item('rest_limits_method')) {
            case 'IP_ADDRESS':
                $api_key = $this->input->ip_address();
                $limited_uri = 'ip-address:'.$api_key;
                break;

            case 'API_KEY':
                $limited_uri = 'api-key:'.$api_key;
                break;

            case 'METHOD_NAME':
                $limited_uri = 'method-name:'.$controller_method;
                break;

            case 'ROUTED_URL':
            default:
                $limited_uri = $this->uri->ruri_string();
                if (strpos(strrev($limited_uri), strrev($this->response->format)) === 0) {
                    $limited_uri = substr($limited_uri, 0, -strlen($this->response->format) - 1);
                }
                $limited_uri = 'uri:'.$limited_uri.':'.$this->request->method; // It's good to differentiate GET from PUT
                break;
        }

        // How many times can you get to this method in a defined time_limit (default: 1 hour)?
        $limit = $this->_method_setting($controller_method, 'limit');
        if ($limit === null) {
            // Everything is fine
            return true;
        }

        $time_limit = $this->_method_setting($controller_method, 'time') ?? 3600; // 3600 = 60 * 60

        // Get data about a keys' usage and limit to one row
        $result = $this->rest->db
            ->where('uri', $limited_uri)
            ->where('api_key', $api_key)
            ->get($this->config->item('rest_limits_table'))
            ->row();

        // No calls have been made for this key
        if ($result === null) {
            // Create a new row for the following key
            $this->rest->db->insert($this->config->item('rest_limits_table'), [
                'uri'          => $limited_uri,
                'api_key'      => $api_key,
                'count'        => 1,
                'hour_started' => time(),
            ]);
        }

        // Been a time limit (or by default an hour) since they called
        elseif ($result->hour_started < (time() - $time_limit)) {
            // Reset the started period and count
            $this->rest->db
                ->where('uri', $limited_uri)
                ->where('api_key', $api_key)
                ->set('hour_started', time())
                ->set('count', 1)
                ->update($this->config->item('rest_limits_table'));
        }

        // They have called within the hour, so lets update
        else {
            // The limit has been exceeded
            if ($result->count >= $limit) {
                return false;
            }

            // Increase the count by one
            $this->rest->db
                ->where('uri', $limited_uri)
                ->where('api_key', $api_key)
                ->set('count', 'count + 1', false)
                ->update($this->config->item('rest_limits_table'));
        }

        return true;
    }

    /**
     * Check if there is a specific auth type set for the current class/method/HTTP-method being called.
     *
     * @return bool
     */
    protected function _auth_override_check()
    {
        $http_method = $this->request->method;

        // Match the rules against the method that will really run, resolved the same way as in _remap()
        $requested = $this->_strip_format_extension($this->router->method);
        $method = $requested;
        if ($this->_find_handler($requested.'_'.$http_method) === null && $this->_find_handler('index_'.$http_method) !== null) {
            $method = 'index';
        }

        $by_method = $this->_lookup($this->config->item('auth_override_class_method'), $this->router->class);
        $by_http_method = $this->_lookup($this->config->item('auth_override_class_method_http'), $this->router->class);

        // The first override wins, checked in this order (same order as previous releases)
        $candidates = [
            $this->_lookup($by_method, '*'),
            $this->_lookup($by_method, $method),
            $this->_lookup($this->_lookup($by_http_method, '*'), $http_method),
            $this->_lookup($this->_lookup($by_http_method, $method), $http_method),
        ];

        // A rule for the requested name still applies if index is about to run instead,
        // but it must not open index up
        if ($method !== $requested) {
            foreach ([
                $this->_lookup($by_method, $requested),
                $this->_lookup($this->_lookup($by_http_method, $requested), $http_method),
            ] as $auth_type) {
                $candidates[] = $auth_type === 'none' ? null : $auth_type;
            }
        }

        foreach ($candidates as $auth_type) {
            if (!empty($auth_type)) {
                $this->_apply_auth_override($auth_type);

                return true;
            }
        }

        return false;
    }

    /**
     * Run the authentication check for an override value from the config.
     *
     * @param string $auth_type One of 'none', 'basic', 'digest', 'session' or 'whitelist'
     *
     * @return void
     */
    private function _apply_auth_override($auth_type)
    {
        switch ($auth_type) {
            case 'none':
                break;
            case 'basic':
                $this->_prepare_basic_auth();
                break;
            case 'digest':
                $this->_prepare_digest_auth();
                break;
            case 'session':
                $this->_check_php_session();
                break;
            case 'whitelist':
            case 'white-list': // the spelling used by the config documentation in earlier releases
                $this->_check_whitelist_auth();
                break;
            default:
                $this->_deny_unknown_auth($auth_type);
        }
    }

    /**
     * Refuse the request when the config names an authentication type that does not exist, so that a
     * typing mistake cannot leave an endpoint unprotected.
     *
     * @param mixed $auth_type
     *
     * @return void
     */
    private function _deny_unknown_auth($auth_type)
    {
        log_message('error', 'Unknown REST authentication type in the config: '.json_encode($auth_type));

        $this->response([
            $this->config->item('rest_status_field_name')  => false,
            $this->config->item('rest_message_field_name') => $this->lang->line('text_rest_unauthorized'),
        ], self::HTTP_UNAUTHORIZED);
    }

    /**
     * Parse the GET request arguments.
     *
     * @return void
     */
    protected function _parse_get()
    {
        // Merge both the URI segments and query parameters. This must happen even when there are no
        // URI segment arguments, otherwise $this->get('id') ignores ?id=1 on a plain /api/users URL
        $this->_get_args = array_merge($this->_get_args, (array) $this->_query_args);
    }

    /**
     * Parse the POST request arguments.
     *
     * @return void
     */
    protected function _parse_post()
    {
        $this->_post_args = $_POST;

        if ($this->request->format) {
            $this->request->body = $this->input->raw_input_stream;
        }
    }

    /**
     * Parse the PUT request arguments.
     *
     * @return void
     */
    protected function _parse_put()
    {
        // A formatted body is converted to an array by the constructor once the format is known
        if ($this->request->format) {
            $this->request->body = $this->input->raw_input_stream;
        } elseif ($this->input->method() === 'put') {
            // If no file type is provided, then there are probably just arguments
            $this->_put_args = $this->input->input_stream();
        }
    }

    /**
     * Parse the HEAD request arguments.
     *
     * @return void
     */
    protected function _parse_head()
    {
        // Parse the HEAD variables
        parse_str((string) parse_url((string) $this->input->server('REQUEST_URI'), PHP_URL_QUERY), $head);

        // Merge both the URI segments and HEAD params
        $this->_head_args = array_merge($this->_head_args, $head);
    }

    /**
     * Parse the OPTIONS request arguments.
     *
     * @return void
     */
    protected function _parse_options()
    {
        // Parse the OPTIONS variables
        parse_str((string) parse_url((string) $this->input->server('REQUEST_URI'), PHP_URL_QUERY), $options);

        // Merge both the URI segments and OPTIONS params
        $this->_options_args = array_merge($this->_options_args, $options);
    }

    /**
     * Parse the PATCH request arguments.
     *
     * @return void
     */
    protected function _parse_patch()
    {
        // It might be a HTTP body
        if ($this->request->format) {
            $this->request->body = $this->input->raw_input_stream;
        } elseif ($this->input->method() === 'patch') {
            // If no file type is provided, then there are probably just arguments
            $this->_patch_args = $this->input->input_stream();
        }
    }

    /**
     * Parse the DELETE request arguments.
     *
     * @return void
     */
    protected function _parse_delete()
    {
        // These should exist if a DELETE request
        if ($this->input->method() === 'delete') {
            $this->_delete_args = $this->input->input_stream();
        }
    }

    /**
     * Parse the query parameters.
     *
     * @return void
     */
    protected function _parse_query()
    {
        $this->_query_args = (array) $this->input->get();
    }

    // INPUT FUNCTION --------------------------------------------------------------

    /**
     * Retrieve a value from a GET request.
     *
     * @param string|null $key       Key to retrieve from the GET request
     *                        If NULL an array of arguments is returned
     * @param bool|null $xss_clean Whether to apply XSS filtering
     *
     * @return array|string|null Value from the GET request; otherwise, NULL
     */
    public function get($key = null, $xss_clean = null)
    {
        if ($key === null) {
            return $this->_xss_clean($this->_get_args, $xss_clean);
        }

        return isset($this->_get_args[$key]) ? $this->_xss_clean($this->_get_args[$key], $xss_clean) : null;
    }

    /**
     * Retrieve a value from a OPTIONS request.
     *
     * @param string|null $key       Key to retrieve from the OPTIONS request.
     *                        If NULL an array of arguments is returned
     * @param bool|null $xss_clean Whether to apply XSS filtering
     *
     * @return array|string|null Value from the OPTIONS request; otherwise, NULL
     */
    public function options($key = null, $xss_clean = null)
    {
        if ($key === null) {
            return $this->_xss_clean($this->_options_args, $xss_clean);
        }

        return isset($this->_options_args[$key]) ? $this->_xss_clean($this->_options_args[$key], $xss_clean) : null;
    }

    /**
     * Retrieve a value from a HEAD request.
     *
     * @param string|null $key       Key to retrieve from the HEAD request
     *                        If NULL an array of arguments is returned
     * @param bool|null $xss_clean Whether to apply XSS filtering
     *
     * @return array|string|null Value from the HEAD request; otherwise, NULL
     */
    public function head($key = null, $xss_clean = null)
    {
        if ($key === null) {
            return $this->_xss_clean($this->_head_args, $xss_clean);
        }

        return isset($this->_head_args[$key]) ? $this->_xss_clean($this->_head_args[$key], $xss_clean) : null;
    }

    /**
     * Retrieve a value from a POST request.
     *
     * @param string|null $key       Key to retrieve from the POST request
     *                        If NULL an array of arguments is returned
     * @param bool|null $xss_clean Whether to apply XSS filtering
     *
     * @return array|string|null Value from the POST request; otherwise, NULL
     */
    public function post($key = null, $xss_clean = null)
    {
        if ($key === null) {
            // xss_clean() walks nested arrays itself; the stored arguments are left untouched
            return $this->_xss_clean($this->_post_args, $xss_clean);
        }

        return isset($this->_post_args[$key]) ? $this->_xss_clean($this->_post_args[$key], $xss_clean) : null;
    }

    /**
     * Retrieve a value from a PUT request.
     *
     * @param string|null $key       Key to retrieve from the PUT request
     *                        If NULL an array of arguments is returned
     * @param bool|null $xss_clean Whether to apply XSS filtering
     *
     * @return array|string|null Value from the PUT request; otherwise, NULL
     */
    public function put($key = null, $xss_clean = null)
    {
        if ($key === null) {
            return $this->_xss_clean($this->_put_args, $xss_clean);
        }

        return isset($this->_put_args[$key]) ? $this->_xss_clean($this->_put_args[$key], $xss_clean) : null;
    }

    /**
     * Retrieve a value from a DELETE request.
     *
     * @param string|null $key       Key to retrieve from the DELETE request
     *                        If NULL an array of arguments is returned
     * @param bool|null $xss_clean Whether to apply XSS filtering
     *
     * @return array|string|null Value from the DELETE request; otherwise, NULL
     */
    public function delete($key = null, $xss_clean = null)
    {
        if ($key === null) {
            return $this->_xss_clean($this->_delete_args, $xss_clean);
        }

        return isset($this->_delete_args[$key]) ? $this->_xss_clean($this->_delete_args[$key], $xss_clean) : null;
    }

    /**
     * Retrieve a value from a PATCH request.
     *
     * @param string|null $key       Key to retrieve from the PATCH request
     *                        If NULL an array of arguments is returned
     * @param bool|null $xss_clean Whether to apply XSS filtering
     *
     * @return array|string|null Value from the PATCH request; otherwise, NULL
     */
    public function patch($key = null, $xss_clean = null)
    {
        if ($key === null) {
            return $this->_xss_clean($this->_patch_args, $xss_clean);
        }

        return isset($this->_patch_args[$key]) ? $this->_xss_clean($this->_patch_args[$key], $xss_clean) : null;
    }

    /**
     * Retrieve a value from the query parameters.
     *
     * @param string|null $key       Key to retrieve from the query parameters
     *                        If NULL an array of arguments is returned
     * @param bool|null $xss_clean Whether to apply XSS filtering
     *
     * @return array|string|null Value from the query parameters; otherwise, NULL
     */
    public function query($key = null, $xss_clean = null)
    {
        if ($key === null) {
            return $this->_xss_clean($this->_query_args, $xss_clean);
        }

        return isset($this->_query_args[$key]) ? $this->_xss_clean($this->_query_args[$key], $xss_clean) : null;
    }

    /**
     * Sanitizes data so that Cross Site Scripting Hacks can be
     * prevented.
     *
     * @param string|array $value     Input data
     * @param bool|null    $xss_clean Whether to apply XSS filtering
     *
     * @return string|array
     */
    protected function _xss_clean($value, $xss_clean)
    {
        is_bool($xss_clean) || $xss_clean = $this->_enable_xss;

        return $xss_clean === true ? $this->security->xss_clean($value) : $value;
    }

    /**
     * Retrieve the validation errors.
     *
     * @return array
     */
    public function validation_errors()
    {
        $string = strip_tags($this->form_validation->error_string());

        return explode(PHP_EOL, trim($string, PHP_EOL));
    }

    // SECURITY FUNCTIONS ---------------------------------------------------------

    /**
     * Perform LDAP Authentication.
     *
     * @param string $username The username to validate
     * @param string $password The password to validate
     *
     * @return bool
     */
    protected function _perform_ldap_auth($username = '', $password = null)
    {
        if (!is_string($username) || $username === '') {
            log_message('debug', 'LDAP Auth: failure, empty username');

            return false;
        }

        // An empty password makes ldap_bind() perform an "unauthenticated bind" (RFC 4513 5.1.2),
        // which many directory servers report as a success. Never let it through.
        if (!is_string($password) || $password === '') {
            log_message('debug', 'LDAP Auth: failure, empty password');

            return false;
        }

        log_message('debug', 'LDAP Auth: Loading configuration');

        $this->config->load('ldap', true);

        $ldap = [
            'timeout' => $this->config->item('timeout', 'ldap'),
            'host'    => $this->config->item('server', 'ldap'),
            'port'    => $this->config->item('port', 'ldap'),
            'rdn'     => $this->config->item('binduser', 'ldap'),
            'pass'    => $this->config->item('bindpw', 'ldap'),
            'basedn'  => $this->config->item('basedn', 'ldap'),
        ];

        log_message('debug', 'LDAP Auth: Connect to '.(isset($ldap['host']) ? $ldap['host'] : '[ldap not configured]'));

        // Connect to the ldap server
        $ldapconn = ldap_connect($ldap['host'], $ldap['port']);
        if (!$ldapconn) {
            log_message('error', 'LDAP Auth: could not connect to '.$ldap['host']);

            return false;
        }

        log_message('debug', 'Setting timeout to '.$ldap['timeout'].' seconds');

        ldap_set_option($ldapconn, LDAP_OPT_NETWORK_TIMEOUT, $ldap['timeout']);

        log_message('debug', 'LDAP Auth: Binding to '.$ldap['host'].' with dn '.$ldap['rdn']);

        // Binding to the ldap server with the service account
        if (@ldap_bind($ldapconn, $ldap['rdn'], $ldap['pass']) === false) {
            log_message('error', 'LDAP Auth: bind was unsuccessful');
            ldap_close($ldapconn);

            return false;
        }

        log_message('debug', 'LDAP Auth: bind successful');

        // Escape the username so it cannot inject filter syntax such as wildcards or extra clauses
        $filter = 'uid='.ldap_escape($username, '', LDAP_ESCAPE_FILTER);

        $user_dn = $this->_ldap_find_user_dn($ldapconn, $ldap['basedn'], $filter);
        if ($user_dn === null) {
            ldap_close($ldapconn);

            return false;
        }

        // User found, now authenticate as that user
        if (@ldap_bind($ldapconn, $user_dn, $password) === false) {
            log_message('error', 'LDAP Auth: Failure, username/password did not match: '.$user_dn);
            ldap_close($ldapconn);

            return false;
        }

        log_message('debug', 'LDAP Auth: Success '.$user_dn.' authenticated successfully');

        $this->_user_ldap_dn = $user_dn;

        ldap_close($ldapconn);

        return true;
    }

    /**
     * Find the distinguished name of the single entry matching an (already escaped) LDAP filter.
     *
     * @param resource|\LDAP\Connection $ldapconn
     * @param string                    $basedn
     * @param string                    $filter
     *
     * @return string|null The DN, or NULL if there is not exactly one match
     */
    private function _ldap_find_user_dn($ldapconn, $basedn, $filter)
    {
        if (($res_id = ldap_search($ldapconn, $basedn, $filter)) === false) {
            log_message('error', 'LDAP Auth: search failed for '.$filter);

            return null;
        }

        if (ldap_count_entries($ldapconn, $res_id) !== 1) {
            log_message('error', 'LDAP Auth: Failure, '.$filter.' did not match exactly one entry');

            return null;
        }

        if (($entry_id = ldap_first_entry($ldapconn, $res_id)) === false) {
            log_message('error', 'LDAP Auth: Failure, entry of search result could not be fetched');

            return null;
        }

        if (($user_dn = ldap_get_dn($ldapconn, $entry_id)) === false) {
            log_message('error', 'LDAP Auth: Failure, user-dn could not be fetched');

            return null;
        }

        return $user_dn;
    }

    /**
     * Perform Library Authentication - Override this function to change the way the library is called.
     *
     * @param string $username The username to validate
     * @param string $password The password to validate
     *
     * @return bool
     */
    protected function _perform_library_auth($username = '', $password = null)
    {
        if (empty($username)) {
            log_message('error', 'Library Auth: Failure, empty username');

            return false;
        }

        $auth_library_class = strtolower($this->config->item('auth_library_class'));
        $auth_library_function = strtolower($this->config->item('auth_library_function'));

        if (empty($auth_library_class)) {
            log_message('debug', 'Library Auth: Failure, empty auth_library_class');

            return false;
        }

        if (empty($auth_library_function)) {
            log_message('debug', 'Library Auth: Failure, empty auth_library_function');

            return false;
        }

        if (is_callable([$auth_library_class, $auth_library_function]) === false) {
            $this->load->library($auth_library_class);
        }

        return $this->{$auth_library_class}->$auth_library_function($username, $password);
    }

    /**
     * Check if the user is logged in.
     *
     * Digest authentication calls this with $password === TRUE and expects back the stored
     * md5(username:realm:password) hash for the user, or FALSE if the user is unknown.
     *
     * @param string      $username The user's name
     * @param bool|string $password The user's password, or TRUE for a digest lookup
     *
     * @return bool|string
     */
    protected function _check_login($username = null, $password = false)
    {
        // Control characters are not allowed in usernames (RFC 7617) and could forge log lines
        if (!is_string($username) || $username === '' || preg_match('/[\x00-\x1F\x7F]/', $username)) {
            return false;
        }

        $auth_source = strtolower((string) $this->config->item('auth_source'));
        $valid_logins = (array) $this->config->item('rest_valid_logins');

        if ($password === true) {
            // Digest: there is no password, only a lookup of the stored HA1 for this user
            if ($auth_source === 'library') {
                log_message('debug', "Performing Library digest lookup for $username");

                return $this->_perform_library_auth($username, true);
            }

            if ($auth_source === 'ldap') {
                // LDAP cannot provide md5(username:realm:password), so digest cannot be verified
                log_message('error', 'Digest authentication is not supported with auth_source "ldap"');

                return false;
            }

            // An unknown user must fail. Hashing an empty password for them would let anyone
            // authenticate as a non-existent user with a blank password.
            if (!isset($valid_logins[$username]) || !is_string($valid_logins[$username])) {
                return false;
            }

            return md5($username.':'.$this->config->item('rest_realm').':'.$valid_logins[$username]);
        }

        if (!is_string($password)) {
            return false;
        }

        if ($auth_source === 'ldap') {
            log_message('debug', "Performing LDAP authentication for $username");

            return $this->_perform_ldap_auth($username, $password);
        }

        if ($auth_source === 'library') {
            log_message('debug', "Performing Library authentication for $username");

            return $this->_perform_library_auth($username, $password);
        }

        if (!isset($valid_logins[$username]) || !is_string($valid_logins[$username])) {
            return false;
        }

        // Constant-time comparison, so response timing does not reveal the password
        return hash_equals($valid_logins[$username], $password);
    }

    /**
     * Check to see if the user is logged in with a PHP session key.
     *
     * @return void
     */
    protected function _check_php_session()
    {
        // If whitelist is enabled it has the first chance to kick them out
        if ($this->config->item('rest_ip_whitelist_enabled')) {
            $this->_check_whitelist_auth();
        }

        // Load library session of CodeIgniter
        $this->load->library('session');

        // Get the auth_source config item
        $key = $this->config->item('auth_source');

        // If false, then the user isn't logged in. Without a name, userdata() would return the whole session
        if (!is_string($key) || $key === '' || !$this->session->userdata($key)) {
            // Display an error response
            $this->response([
                $this->config->item('rest_status_field_name')  => false,
                $this->config->item('rest_message_field_name') => $this->lang->line('text_rest_unauthorized'),
            ], self::HTTP_UNAUTHORIZED);
        }
    }

    /**
     * Prepares for basic authentication.
     *
     * @return void
     */
    protected function _prepare_basic_auth()
    {
        // If whitelist is enabled it has the first chance to kick them out
        if ($this->config->item('rest_ip_whitelist_enabled')) {
            $this->_check_whitelist_auth();
        }

        // Returns NULL if the SERVER variables PHP_AUTH_USER and HTTP_AUTHENTICATION don't exist
        $username = $this->input->server('PHP_AUTH_USER');
        $http_auth = $this->input->server('HTTP_AUTHENTICATION') ?: $this->input->server('HTTP_AUTHORIZATION');

        $password = null;
        if ($username !== null) {
            $password = $this->input->server('PHP_AUTH_PW');
        } elseif ($http_auth !== null && stripos($http_auth, 'basic ') === 0) {
            // Some servers (e.g. CGI) do not populate PHP_AUTH_USER, so decode the header ourselves.
            // Split on the first colon only: the password itself may contain colons (RFC 7617)
            $credentials = explode(':', (string) base64_decode(substr($http_auth, 6), true), 2);
            if (count($credentials) === 2) {
                list($username, $password) = $credentials;
            }
        }

        // Check if the user is logged into the system. Anything but a positive answer is a failure:
        // an authentication library may well return NULL or 0 for an unknown user
        if (!$this->_check_login($username, $password)) {
            $this->_force_login();
        }
    }

    /**
     * Prepares for digest authentication.
     *
     * @return void
     */
    protected function _prepare_digest_auth()
    {
        // If whitelist is enabled it has the first chance to kick them out
        if ($this->config->item('rest_ip_whitelist_enabled')) {
            $this->_check_whitelist_auth();
        }

        // We need to test which server authentication variable to use,
        // because the PHP ISAPI module in IIS acts different from CGI
        $digest_string = $this->input->server('PHP_AUTH_DIGEST');
        if ($digest_string === null) {
            $digest_string = $this->input->server('HTTP_AUTHORIZATION');
            if (is_string($digest_string) && stripos($digest_string, 'digest ') === 0) {
                $digest_string = substr($digest_string, 7);
            }
        }

        // Ask for credentials if none were given
        if (!is_string($digest_string) || $digest_string === '') {
            $this->_force_login($this->_create_digest_nonce());
        }

        $digest = $this->_parse_digest_header($digest_string);

        // Every field used below must be present, and only qop=auth is supported
        foreach (['username', 'nonce', 'uri', 'nc', 'cnonce', 'qop', 'response'] as $field) {
            if (!isset($digest[$field]) || $digest[$field] === '') {
                $this->_force_login($this->_create_digest_nonce());
            }
        }

        if ($digest['qop'] !== 'auth') {
            $this->_force_login($this->_create_digest_nonce());
        }

        // The nonce must be one this server issued, and recently. Without this check a captured
        // Authorization header could be replayed forever.
        $nonce_status = $this->_check_digest_nonce($digest['nonce']);
        if ($nonce_status !== 'valid') {
            $this->digest_nonce_stale = ($nonce_status === 'stale');
            $this->_force_login($this->_create_digest_nonce());
        }

        // The signed uri must be the one actually requested, otherwise a response captured for one
        // endpoint could be replayed against another
        if ($digest['uri'] !== (string) $this->input->server('REQUEST_URI')) {
            $this->_force_login($this->_create_digest_nonce());
        }

        // For digest authentication the library function should return already stored md5(username:restrealm:password)
        // for that username, see rest.php::auth_library_function config
        $ha1 = $this->_check_login($digest['username'], true);
        if (!is_string($ha1) || !preg_match('/^[0-9a-f]{32}$/i', $ha1)) {
            $this->_force_login($this->_create_digest_nonce());
        }

        $ha2 = md5(strtoupper($this->request->method).':'.$digest['uri']);
        $valid_response = md5(strtolower($ha1).':'.$digest['nonce'].':'.$digest['nc'].':'.$digest['cnonce'].':'.$digest['qop'].':'.$ha2);

        // Constant-time comparison of the expected and supplied responses
        if (!hash_equals($valid_response, strtolower($digest['response']))) {
            $this->response([
                $this->config->item('rest_status_field_name')  => false,
                $this->config->item('rest_message_field_name') => $this->lang->line('text_rest_invalid_credentials'),
            ], self::HTTP_UNAUTHORIZED);
        }
    }

    /**
     * Parse the parameters of a Digest Authorization header.
     *
     * @param string $digest_string e.g. username="admin", nonce="...", uri="/api/users"
     *
     * @return array Parameter name => value; the first occurrence of a name wins
     */
    protected function _parse_digest_header($digest_string)
    {
        $matches = [];
        preg_match_all('@(\w+)\s*=\s*(?:"((?:[^"\\\\]|\\\\.)*)"|([^\s,]*))@', $digest_string, $matches, PREG_SET_ORDER);

        $digest = [];
        foreach ($matches as $match) {
            $name = strtolower($match[1]);
            if (!isset($digest[$name])) {
                // Quoted values may contain escaped characters, e.g. \" inside a username
                $digest[$name] = isset($match[3]) && $match[3] !== '' ? $match[3] : preg_replace('/\\\\(.)/s', '$1', $match[2]);
            }
        }

        return $digest;
    }

    /**
     * The key used to sign digest nonces, derived from CodeIgniter's encryption_key.
     *
     * @return string|null NULL when no encryption_key is configured
     */
    private function _digest_nonce_key()
    {
        $encryption_key = (string) $this->config->item('encryption_key');
        if ($encryption_key === '') {
            return null;
        }

        return hash_hmac('sha256', 'rest-server-digest-nonce', $encryption_key, true);
    }

    /**
     * Create a nonce for a digest challenge: an issue time signed with a server-side key, so it
     * can be verified later without storing state.
     *
     * @return string
     */
    protected function _create_digest_nonce()
    {
        $key = $this->_digest_nonce_key();
        if ($key === null) {
            // Without a key a nonce cannot be verified, so digest authentication fails closed
            log_message('error', 'Digest authentication requires $config[\'encryption_key\'] to be set');

            return bin2hex(random_bytes(16));
        }

        $issued = (string) time();
        $random = bin2hex(random_bytes(8));

        return $issued.'.'.$random.'.'.hash_hmac('sha256', $issued.'.'.$random, $key);
    }

    /**
     * Verify a nonce returned by the client.
     *
     * @param string $nonce
     *
     * @return string 'valid', 'stale' (signed by us but expired) or 'invalid'
     */
    protected function _check_digest_nonce($nonce)
    {
        $key = $this->_digest_nonce_key();
        $parts = explode('.', $nonce);

        if ($key === null || count($parts) !== 3 || !ctype_digit($parts[0])) {
            return 'invalid';
        }

        list($issued, $random, $signature) = $parts;
        if (!hash_equals(hash_hmac('sha256', $issued.'.'.$random, $key), $signature)) {
            return 'invalid';
        }

        $lifetime = (int) ($this->config->item('rest_digest_nonce_lifetime') ?: 300);
        $age = time() - (int) $issued;

        return ($age >= 0 && $age <= $lifetime) ? 'valid' : 'stale';
    }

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
            $this->response([
                $this->config->item('rest_status_field_name')  => false,
                $this->config->item('rest_message_field_name') => $this->lang->line('text_rest_ip_denied'),
            ], self::HTTP_UNAUTHORIZED);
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
            $this->response([
                $this->config->item('rest_status_field_name')  => false,
                $this->config->item('rest_message_field_name') => $this->lang->line('text_rest_ip_unauthorized'),
            ], self::HTTP_UNAUTHORIZED);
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

    /**
     * Force logging in by setting the WWW-Authenticate header.
     *
     * @param string $nonce A server-specified data string which should be uniquely generated
     *                      each time
     *
     * @return void
     */
    protected function _force_login($nonce = '')
    {
        $rest_auth = strtolower((string) $this->config->item('rest_auth'));
        $rest_realm = $this->config->item('rest_realm');
        if ($rest_auth === 'basic') {
            // See http://tools.ietf.org/html/rfc2617#page-5
            header('WWW-Authenticate: Basic realm="'.$rest_realm.'"');
        } elseif ($rest_auth === 'digest') {
            // See http://tools.ietf.org/html/rfc2617#page-18
            header(
                'WWW-Authenticate: Digest realm="'.$rest_realm
                .'", qop="auth", nonce="'.$nonce
                .'", opaque="'.md5($rest_realm).'"'
                .($this->digest_nonce_stale ? ', stale=true' : '')
            );
        }

        if ($this->config->item('strict_api_and_auth') === true) {
            $this->is_valid_request = false;
        }

        // Display an error response
        $this->response([
            $this->config->item('rest_status_field_name')  => false,
            $this->config->item('rest_message_field_name') => $this->lang->line('text_rest_unauthorized'),
        ], self::HTTP_UNAUTHORIZED);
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
     * Check to see if the API key has access to the controller and methods.
     *
     * @return bool TRUE the API key has access; otherwise, FALSE
     */
    protected function _check_access()
    {
        // If we don't want to check access, just return TRUE
        if ($this->config->item('rest_enable_access') === false) {
            return true;
        }

        // Fetch controller based on path and controller name
        $controller = implode(
            '/',
            [
                $this->router->directory,
                $this->router->class,
            ]
        );

        // Remove any double slashes for safety
        $controller = str_replace('//', '/', $controller);

        //check if the key has all_access
        $accessRow = $this->rest->db
            ->where('key', $this->rest->key)
            ->where('controller', $controller)
            ->get($this->config->item('rest_access_table'))->row_array();

        if (!empty($accessRow) && !empty($accessRow['all_access'])) {
            return true;
        }

        return false;
    }

    /**
     * Checks allowed domains, and adds appropriate headers for HTTP access control (CORS).
     *
     * @return void
     */
    protected function _check_cors()
    {
        // Convert the config items into strings
        $allowed_headers = implode(', ', $this->config->item('allowed_cors_headers'));
        $allowed_methods = implode(', ', $this->config->item('allowed_cors_methods'));

        // If we want to allow any domain to access the API
        if ($this->config->item('allow_any_cors_domain') === true) {
            header('Access-Control-Allow-Origin: *');
            header('Access-Control-Allow-Headers: '.$allowed_headers);
            header('Access-Control-Allow-Methods: '.$allowed_methods);
        } else {
            // We're going to allow only certain domains access
            // Store the HTTP Origin header
            $origin = $this->input->server('HTTP_ORIGIN');
            if ($origin === null) {
                $origin = '';
            }

            // The response now depends on the Origin header, so caches must not share it across origins
            header('Vary: Origin', false);

            // If the origin domain is in the allowed_cors_origins list, then add the Access Control headers
            if ($origin !== '' && in_array($origin, (array) $this->config->item('allowed_cors_origins'), true)) {
                header('Access-Control-Allow-Origin: '.$origin);
                header('Access-Control-Allow-Headers: '.$allowed_headers);
                header('Access-Control-Allow-Methods: '.$allowed_methods);
            }
        }

        // If there are headers that should be forced in the CORS check, add them now
        if (is_array($this->config->item('forced_cors_headers'))) {
            foreach ($this->config->item('forced_cors_headers') as $header => $value) {
                header($header.': '.$value);
            }
        }

        // If the request HTTP method is 'OPTIONS', kill the response and send it to the client
        if ($this->input->method() === 'options') {
            // Load DB if needed for logging
            if (!isset($this->rest->db) && $this->config->item('rest_enable_logging')) {
                $this->rest->db = $this->load->database($this->config->item('rest_database_group'), true);
            }
            exit;
        }
    }
}
