<?php

namespace chriskacerguis\RestServer;

// Absolute path, so the include_path or working directory can never supply a different Format.php,
// and _once so it does not collide with a Format class already loaded by the Composer autoloader
require_once __DIR__.'/Format.php';

use chriskacerguis\RestServer\Traits\AuthenticatesRequests;
use chriskacerguis\RestServer\Traits\AuthenticatesWithDigest;
use chriskacerguis\RestServer\Traits\AuthenticatesWithLdap;
use chriskacerguis\RestServer\Traits\HandlesCors;
use chriskacerguis\RestServer\Traits\LogsRequests;
use chriskacerguis\RestServer\Traits\ManagesApiKeys;
use chriskacerguis\RestServer\Traits\ParsesRequests;
use chriskacerguis\RestServer\Traits\ReadsInput;
use chriskacerguis\RestServer\Traits\RestrictsIpAddresses;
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
    use AuthenticatesRequests;
    use AuthenticatesWithDigest;
    use AuthenticatesWithLdap;
    use HandlesCors;
    use LogsRequests;
    use ManagesApiKeys;
    use ParsesRequests;
    use ReadsInput;
    use RestrictsIpAddresses;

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
            $this->_error_response($this->lang->line('text_rest_unsupported'), self::HTTP_FORBIDDEN);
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
            $this->_error_response($this->lang->line('text_rest_ajax_only'), self::HTTP_NOT_ACCEPTABLE);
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

            $this->_error_response(sprintf($this->lang->line('text_rest_invalid_api_key'), $this->rest->key), self::HTTP_FORBIDDEN);
        }

        // Check to see if this key has access to the requested controller
        if ($this->config->item('rest_enable_keys') && $use_key && empty($this->rest->key) === false && $this->_check_access() === false) {
            if ($this->config->item('rest_enable_logging') && $log_method) {
                $this->_log_request();
            }

            $this->_error_response($this->lang->line('text_rest_api_key_unauthorized'), self::HTTP_UNAUTHORIZED);
        }

        // Sure it exists, but can they do anything with it?
        if ($controller_method === null) {
            $this->_error_response($this->lang->line('text_rest_unknown_method'), self::HTTP_METHOD_NOT_ALLOWED);
        }

        // Doing key related stuff? Can only do it if they have a key right?
        if ($this->config->item('rest_enable_keys') && empty($this->rest->key) === false) {
            // Check the limit
            if ($this->config->item('rest_enable_limits') && $this->_check_limit($controller_method) === false) {
                $this->_error_response($this->lang->line('text_rest_api_key_time_limit'), self::HTTP_UNAUTHORIZED);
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
                $this->_error_response($this->lang->line('text_rest_api_key_permissions'), self::HTTP_UNAUTHORIZED);
            }
        }

        //check request limit by ip without login
        elseif ($this->config->item('rest_limits_method') == 'IP_ADDRESS' && $this->config->item('rest_enable_limits') && $this->_check_limit($controller_method) === false) {
            $this->_error_response($this->lang->line('text_rest_ip_address_time_limit'), self::HTTP_UNAUTHORIZED);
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

            $this->_error_response('Internal server error', self::HTTP_INTERNAL_ERROR);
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
     * Send an error in the configured response structure and stop execution.
     *
     * @param string $message
     * @param int    $http_code HTTP status code
     *
     * @return void
     */
    private function _error_response($message, $http_code)
    {
        $this->response([
            $this->config->item('rest_status_field_name')  => false,
            $this->config->item('rest_message_field_name') => $message,
        ], $http_code);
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
}
