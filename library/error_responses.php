<?php
namespace App;
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}

class ErrorStatus
{
    private const MESSAGES = array(
        400 => 'Bad Request',
        401 => 'Unauthorized',
        402 => 'Payment required',
        403 => 'Access forbidden',
        404 => 'Not Found',
        405 => 'Method Not Allowed',
        406 => 'Not Acceptable',
        407 => 'Proxy Authentication Required',
        408 => 'Request Timeout',
        409 => 'Conflict',
        410 => 'Gone',
        411 => 'Length Required',
        412 => 'Precondition Failed',
        413 => 'Payload Too Large',
        414 => 'Request-URI Too Long',
        415 => 'Unsupported Media Type',
        416 => 'Requested Range Not Satisfiable',
        417 => 'Expectation Failed',
        418 => 'I\'m a teapot',
        421 => 'Misdirected Request',
        422 => 'Unprocessable Entity',
        423 => 'Locked',
        424 => 'Failed Dependency',
        426 => 'Upgrade Required',
        428 => 'Precondition Required',
        429 => 'Too Many Requests',
        431 => 'Request Header Fields Too Large',
        444 => 'Connection Closed Without Response',
        451 => 'Unavailable For Legal Reasons',
        499 => 'Client Closed Request',
        500 => 'Internal Server Error',
    );

    private static $instance;

    public static function getInstance() {
        if (self::$instance == null) {
            self::$instance = new ErrorStatus();
        }
        return self::$instance;
    }

    /**
     * The JSON body for a status code: its standard message, and the given error text when there is one.
     */
    public static function body($statuscode, $errors)
    {
        $body = array('errorMsg' => self::MESSAGES[$statuscode]);
        if (isset($errors)) {
            $body['errors'] = $errors;
        }
        return json_encode($body, JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * Sends the error and ends the request. A status code that is not in the list is sent as 500.
     */
    public function response($statuscode, $errors)
    {
        if (!isset(self::MESSAGES[$statuscode])) {
            $statuscode = 500;
        }
        header("HTTP/1.1 " . $statuscode);

        echo self::body($statuscode, $errors);

        exit();
    }
}
