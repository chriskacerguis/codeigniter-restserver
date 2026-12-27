<?php

namespace chriskacerguis\RestServer;

use Exception;

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Format class
 * Help convert between various formats such as XML, JSON, CSV, etc.
 *
 * @author    Phil Sturgeon, Chris Kacerguis, @softwarespot
 * @license   MIT (See LICENSE)
 */
class Format
{
    /**
     * Array output format.
     */
    const ARRAY_FORMAT = 'array';

    /**
     * Comma Separated Value (CSV) output format.
     */
    const CSV_FORMAT = 'csv';

    /**
     * Json output format.
     */
    const JSON_FORMAT = 'json';

    /**
     * HTML output format.
     */
    const HTML_FORMAT = 'html';

    /**
     * PHP output format.
     */
    const PHP_FORMAT = 'php';

    /**
     * Serialized output format.
     */
    const SERIALIZED_FORMAT = 'serialized';

    /**
     * XML output format.
     */
    const XML_FORMAT = 'xml';

    /**
     * Default format of this class.
     */
    const DEFAULT_FORMAT = self::JSON_FORMAT; // Couldn't be DEFAULT, as this is a keyword

    /**
     * CodeIgniter instance.
     *
     * @var object
     */
    private $_CI;

    /**
     * Data to parse.
     *
     * @var mixed
     */
    protected $_data = [];

    /**
     * Type to convert from.
     *
     * @var string
     */
    protected $_from_type = null;

    /**
     * DO NOT CALL THIS DIRECTLY, USE factory().
     *
     * @param null $data
     * @param null $from_type
     *
     * @throws Exception
     */
    public function __construct($data = null, $from_type = null)
    {
        // Get the CodeIgniter reference
        $this->_CI = &get_instance();

        // Load the inflector helper
        $this->_CI->load->helper('inflector');

        // If the provided data is already formatted we should probably convert it to an array
        if ($from_type !== null) {
            if (method_exists($this, '_from_'.$from_type)) {
                $data = call_user_func([$this, '_from_'.$from_type], $data);
            } else {
                throw new Exception('Format class does not support conversion from "'.$from_type.'".');
            }
        }

        // Set the member variable to the data passed
        $this->_data = $data;
    }

    /**
     * Create an instance of the format class
     * e.g: echo $this->format->factory(['foo' => 'bar'])->to_csv();.
     *
     * @param mixed  $data      Data to convert/parse
     * @param string $from_type Type to convert from e.g. json, csv, html
     *
     * @return object Instance of the format class
     */
    public static function factory($data, $from_type = null)
    {
        // $class = __CLASS__;
        // return new $class();

        return new static($data, $from_type);
    }

    // FORMATTING OUTPUT ---------------------------------------------------------

    /**
     * Format data as an array.
     *
     * @param mixed|null $data Optional data to pass, so as to override the data passed
     *                         to the constructor
     *
     * @return array Data parsed as an array; otherwise, an empty array
     */
    public function to_array($data = null)
    {
        // If no data is passed as a parameter, then use the data passed
        // via the constructor
        if ($data === null && func_num_args() === 0) {
            $data = $this->_data;
        }

        // Cast as an array if not already
        if (is_array($data) === false) {
            $data = (array) $data;
        }

        $array = [];
        foreach ((array) $data as $key => $value) {
            if (is_object($value) === true || is_array($value) === true) {
                $array[$key] = $this->to_array($value);
            } else {
                $array[$key] = $value;
            }
        }

        return $array;
    }

    /**
     * Format data as XML.
     *
     * @param mixed|null $data      Optional data to pass, so as to override the data passed
     *                              to the constructor
     * @param null       $structure
     * @param string     $basenode
     *
     * @return mixed
     */
    public function to_xml($data = null, $structure = null, $basenode = 'xml')
    {
        if ($data === null && func_num_args() === 0) {
            $data = $this->_data;
        }

        if ($structure === null) {
            $structure = simplexml_load_string("<?xml version='1.0' encoding='utf-8'?><$basenode />");
        }

        // Force it to be something useful
        if (is_array($data) === false && is_object($data) === false) {
            $data = (array) $data;
        }

        foreach ($data as $key => $value) {
            //change false/true to 0/1
            if (is_bool($value)) {
                $value = (int) $value;
            }

            // no numeric keys in our xml please!
            if (is_numeric($key)) {
                // make string key...
                $key = (singular($basenode) != $basenode) ? singular($basenode) : 'item';
            }

            // replace anything not alpha numeric
            $key = preg_replace('/[^a-z_\-0-9]/i', '', $key);

            // an element name cannot be empty (e.g. a key made only of non-ASCII characters)
            if ($key === '') {
                $key = 'item';
            }

            if ($key === '_attributes' && (is_array($value) || is_object($value))) {
                $attributes = $value;
                if (is_object($attributes)) {
                    $attributes = get_object_vars($attributes);
                }

                foreach ($attributes as $attribute_name => $attribute_value) {
                    $structure->addAttribute($attribute_name, $attribute_value);
                }
            }
            // if there is another array found recursively call this function
            elseif (is_array($value) || is_object($value)) {
                $node = $structure->addChild($key);

                // recursive call.
                $this->to_xml($value, $node, $key);
            } else {
                // add single node.
                $value = htmlspecialchars(html_entity_decode($value ?? '', ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');

                $structure->addChild($key, $value);
            }
        }

        return $structure->asXML();
    }

    /**
     * Format data as HTML.
     *
     * @param mixed|null $data Optional data to pass, so as to override the data passed
     *                         to the constructor
     *
     * @return mixed
     */
    public function to_html($data = null)
    {
        // If no data is passed as a parameter, then use the data passed
        // via the constructor
        if ($data === null && func_num_args() === 0) {
            $data = $this->_data;
        }

        // Cast as an array if not already
        if (is_array($data) === false) {
            $data = (array) $data;
        }

        // Check if it's a multi-dimensional array
        if (isset($data[0]) && count($data) !== count($data, COUNT_RECURSIVE)) {
            // Multi-dimensional array
            $headings = array_keys($data[0]);
        } else {
            // Single array
            $headings = array_keys($data);
            $data = [$data];
        }

        // Load the table library
        $this->_CI->load->library('table');

        // The table library does not escape anything, so every heading and cell is escaped here.
        // Otherwise any user-supplied value in the data is rendered as live HTML (XSS).
        $this->_CI->table->set_heading(array_map([$this, '_html_cell'], $headings));

        foreach ($data as $row) {
            $this->_CI->table->add_row(array_map([$this, '_html_cell'], (array) $row));
        }

        return $this->_CI->table->generate();
    }

    /**
     * Convert a value to an HTML-escaped table cell.
     *
     * @param mixed $value
     *
     * @return string
     */
    protected function _html_cell($value)
    {
        if (is_array($value) || is_object($value)) {
            $value = json_encode($value, JSON_UNESCAPED_UNICODE);
        }

        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * @link http://www.metashock.de/2014/02/create-csv-file-in-memory-php/
     *
     * @param mixed|null $data      Optional data to pass, so as to override the data passed
     *                              to the constructor
     * @param string     $delimiter The optional delimiter parameter sets the field
     *                              delimiter (one character only). NULL will use the default value (,)
     * @param string     $enclosure The optional enclosure parameter sets the field
     *                              enclosure (one character only). NULL will use the default value (")
     *
     * @return string A csv string
     */
    public function to_csv($data = null, $delimiter = ',', $enclosure = '"')
    {
        // Use a threshold of 1 MB (1024 * 1024)
        $handle = fopen('php://temp/maxmemory:1048576', 'w');
        if ($handle === false) {
            return;
        }

        // If no data is passed as a parameter, then use the data passed
        // via the constructor
        if ($data === null && func_num_args() === 0) {
            $data = $this->_data;
        }

        // If NULL, then set as the default delimiter
        if ($delimiter === null) {
            $delimiter = ',';
        }

        // If NULL, then set as the default enclosure
        if ($enclosure === null) {
            $enclosure = '"';
        }

        // Cast as an array if not already
        if (is_array($data) === false) {
            $data = (array) $data;
        }

        // Check if it's a multi-dimensional array
        if (isset($data[0]) && count($data) !== count($data, COUNT_RECURSIVE)) {
            // Multi-dimensional array
            $headings = array_keys($data[0]);
        } else {
            // Single array
            $headings = array_keys($data);
            $data = [$data];
        }

        // Apply the headings
        fputcsv($handle, $headings, $delimiter, $enclosure);

        foreach ($data as $record) {
            // If the record is not an array, then break. This is because the 2nd param of
            // fputcsv() should be an array
            if (is_array($record) === false) {
                break;
            }

            // Suppressing the "array to string conversion" notice.
            // Keep the "evil" @ here.
            $record = @array_map('strval', $record);

            // Returns the length of the string written or FALSE
            fputcsv($handle, $record, $delimiter, $enclosure);
        }

        // Reset the file pointer
        rewind($handle);

        // Retrieve the csv contents
        $csv = stream_get_contents($handle);

        // Close the handle
        fclose($handle);

        // Convert UTF-8 encoding to UTF-16LE which is supported by MS Excel
        $csv = mb_convert_encoding($csv, 'UTF-16LE', 'UTF-8');

        return $csv;
    }

    /**
     * Encode data as json.
     *
     * @param mixed|null $data Optional data to pass, so as to override the data passed
     *                         to the constructor
     *
     * @return string Json representation of a value
     */
    public function to_json($data = null)
    {
        // If no data is passed as a parameter, then use the data passed
        // via the constructor
        if ($data === null && func_num_args() === 0) {
            $data = $this->_data;
        }

        // Plain JSON only. Wrapping JSON in a callback here would turn every JSON endpoint into a
        // JSONP endpoint, letting any website read authenticated responses with a <script> tag.
        return json_encode($data, JSON_UNESCAPED_UNICODE);
    }

    /**
     * Encode data as JSONP, using the 'callback' query string parameter.
     * Only used when the jsonp format is explicitly requested (e.g. ?format=jsonp or .jsonp).
     *
     * @param mixed|null $data Optional data to pass, so as to override the data passed
     *                         to the constructor
     *
     * @return string JavaScript calling the callback, or plain JSON if no valid callback was given
     */
    public function to_jsonp($data = null)
    {
        if ($data === null && func_num_args() === 0) {
            $data = $this->_data;
        }

        $json = json_encode($data, JSON_UNESCAPED_UNICODE);
        $callback = static::jsonp_callback();

        if ($callback === null) {
            return $json;
        }

        // The leading comment stops the response being interpreted as anything but JavaScript
        // (mitigates Rosetta Flash style attacks that abuse a controllable response prefix)
        return '/**/'.$callback.'('.$json.');';
    }

    /**
     * The 'callback' query string parameter, if it is a valid JavaScript identifier path.
     *
     * @return string|null
     */
    public static function jsonp_callback()
    {
        $callback = get_instance()->input->get('callback');

        if (is_string($callback) && preg_match('/^[a-z_\$][a-z0-9\$_]*(\.[a-z_\$][a-z0-9\$_]*)*$/i', $callback)) {
            return $callback;
        }

        return null;
    }

    /**
     * Encode data as a serialized array.
     *
     * @param mixed|null $data Optional data to pass, so as to override the data passed
     *                         to the constructor
     *
     * @return string Serialized data
     */
    public function to_serialized($data = null)
    {
        // If no data is passed as a parameter, then use the data passed
        // via the constructor
        if ($data === null && func_num_args() === 0) {
            $data = $this->_data;
        }

        return serialize($data);
    }

    /**
     * Format data using a PHP structure.
     *
     * @param mixed|null $data Optional data to pass, so as to override the data passed
     *                         to the constructor
     *
     * @return mixed String representation of a variable
     */
    public function to_php($data = null)
    {
        // If no data is passed as a parameter, then use the data passed
        // via the constructor
        if ($data === null && func_num_args() === 0) {
            $data = $this->_data;
        }

        return var_export($data, true);
    }

    // INTERNAL FUNCTIONS

    /**
     * @param string $data XML string
     *
     * @return array XML element object; otherwise, empty array
     */
    protected function _from_xml($data)
    {
        if (!is_string($data) || trim($data) === '') {
            return [];
        }

        // Request bodies come from untrusted clients: refuse any DOCTYPE, which is how external
        // entities (XXE) and entity expansion ("billion laughs") attacks are declared
        if (stripos($data, '<!DOCTYPE') !== false || stripos($data, '<!ENTITY') !== false) {
            return [];
        }

        // That check only works on ASCII-compatible text, so refuse encodings that could hide a DOCTYPE
        // from it (e.g. UTF-16, UTF-7 or EBCDIC)
        $xml_start = ltrim(strncmp($data, "\xEF\xBB\xBF", 3) === 0 ? substr($data, 3) : $data);
        if ($xml_start === '' || $xml_start[0] !== '<' || strpos($data, "\0") !== false) {
            return [];
        }
        if (preg_match('/^<\?xml\s[^>]*?encoding\s*=\s*["\']([^"\']*)["\']/i', $xml_start, $matches) &&
            !preg_match('/^(utf-?8|us-ascii|ascii|iso-8859-\d{1,2}|windows-125\d)$/i', $matches[1])) {
            return [];
        }

        // Malformed client input should not raise PHP warnings
        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($data, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $xml === false ? [] : (array) $xml;
    }

    /**
     * @param string $data      CSV string
     * @param string $delimiter The optional delimiter parameter sets the field
     *                          delimiter (one character only). NULL will use the default value (,)
     * @param string $enclosure The optional enclosure parameter sets the field
     *                          enclosure (one character only). NULL will use the default value (")
     *
     * @return array A multi-dimensional array with the outer array being the number of rows
     *               and the inner arrays the individual fields
     */
    protected function _from_csv($data, $delimiter = ',', $enclosure = '"')
    {
        // If NULL, then set as the default delimiter
        if ($delimiter === null) {
            $delimiter = ',';
        }

        // If NULL, then set as the default enclosure
        if ($enclosure === null) {
            $enclosure = '"';
        }

        return str_getcsv($data, $delimiter, $enclosure);
    }

    /**
     * @param string $data Encoded json string
     *
     * @return mixed Decoded json string with leading and trailing whitespace removed
     */
    protected function _from_json($data)
    {
        return json_decode(trim($data));
    }

    /**
     * @param string $data Data to unserialize
     *
     * @return mixed Unserialized data
     */
    protected function _from_serialize($data)
    {
        // Request bodies come from untrusted clients before authentication, so never instantiate objects
        return unserialize(trim($data), ['allowed_classes' => false]);
    }

    /**
     * @param string $data Data to trim leading and trailing whitespace
     *
     * @return string Data with leading and trailing whitespace removed
     */
    protected function _from_php($data)
    {
        return trim($data);
    }
}
