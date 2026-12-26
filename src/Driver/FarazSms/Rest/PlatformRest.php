<?php
namespace Poirot\Sms\Driver\FarazSms\Rest;

use Poirot\ApiClient\Exceptions\exConnection;
use Poirot\ApiClient\Exceptions\exHttpResponse;
use Poirot\ApiClient\Interfaces\iPlatform;
use Poirot\ApiClient\Interfaces\Request\iApiCommand;
use Poirot\ApiClient\Interfaces\Response\iResponse;
use Poirot\ApiClient\Request\Command;
use Poirot\Std\ConfigurableSetter;


class PlatformRest
    extends ConfigurableSetter
    implements iPlatform
{
    /** @var Command */
    protected $Command;

    // Options:
    protected $usingSsl  = true;
    protected $serverUrl = 'https://api.farazsms.com';


    /**
     * Build Platform Specific Expression To Send Trough Transporter
     *
     * @param iApiCommand $command Method Interface
     *
     * @return iPlatform Self or Copy/Clone
     */
    function withCommand(iApiCommand $command)
    {
        $self = clone $this;
        $self->Command = $command;
        return $self;
    }

    /**
     * Build Response with send Expression over Transporter
     *
     * - Result must be compatible with platform
     * - Throw exceptions if response has error
     *
     * @throws \Exception Command Not Set
     * @return iResponse
     */
    function send()
    {
        if (!$command = $this->Command)
            throw new \Exception('No Command Is Specified.');


        # Get Connect To Server and Send Data

        $cmArguments = $command->getArguments();

        $data = [];
        foreach ($cmArguments as $key => $val) {
            // Filter null values ...
            if ($val === null) continue;
            if ($key === 'apiKey' || $key === 'sender' || $key === 'send_request_id') continue;

            $data[$key] = $val;
        }

        $response = $this->_sendViaCurl(
            $this->_getServerHttpFullUrlFromCommand($command)
            , $this->_getHttpMethodFromCommand($command)
            , $data
            , isset($cmArguments['apiKey']) ? $cmArguments['apiKey'] : null
        );
        return $response;
    }


    // Options

    /**
     * Set Server Url
     *
     * @param string $url
     *
     * @return $this
     */
    function setServerUrl($url)
    {
        $this->serverUrl = (string) $url;
        return $this;
    }

    /**
     * Server Url
     *
     * @return string
     */
    function getServerUrl()
    {
        return $this->serverUrl;
    }

    /**
     * Using SSl While Send Request To Server
     *
     * @param bool $flag
     *
     * @return $this
     */
    function setUsingSsl($flag = true)
    {
        $this->usingSsl = (bool) $flag;
        return $this;
    }

    /**
     * Ssl Enabled?
     *
     * @return bool
     */
    function isUsingSsl()
    {
        return $this->usingSsl;
    }


    // ..

    protected function _sendViaCurl($url, $httpMethod, $data, $apiKey)
    {
        if (!extension_loaded('curl'))
            throw new \Exception('cURL library is not loaded');

        if (!$apiKey)
            throw new \Exception('Command must include Api Key.');

        $headers = array(
            'Api-Key: '.$apiKey,
            'Accept: application/json',
            'Content-Type: application/json',
        );


        $handle = curl_init();
        curl_setopt($handle, CURLOPT_URL, $url);
        curl_setopt($handle, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($handle, CURLOPT_SSL_VERIFYHOST, $this->usingSsl ? 2 : false);
        curl_setopt($handle, CURLOPT_SSL_VERIFYPEER, $this->usingSsl ? true : false);

        if (strtoupper($httpMethod) === 'GET') {
            curl_setopt($handle, CURLOPT_HTTPGET, true);
            if (!empty($data)) {
                $url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($data);
                curl_setopt($handle, CURLOPT_URL, $url);
            }
        } else {
            curl_setopt($handle, CURLOPT_POST, true);
            curl_setopt($handle, CURLOPT_POSTFIELDS, json_encode($data));
        }

        # Send Request
        $cResponse     = curl_exec($handle);
        $cResponseCode = curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $cContentType  = curl_getinfo($handle, CURLINFO_CONTENT_TYPE);


        if ($curl_errno = curl_errno($handle)) {
            // Connection Error
            $curl_error = curl_error($handle);
            $errorMessage = $curl_error.' '."When {$httpMethod}: $url";
            throw new exConnection($errorMessage, $curl_errno);
        }

        $exception = null;
        if (! ($cResponseCode >= 200 && $cResponseCode < 300) ) {
            $message = $cResponse;
            if ($cResponseCode >= 300 && $cResponseCode < 400)
                $message = 'Response Redirected To Another Uri.';

            $exception = new exHttpResponse($message, $cResponseCode);
        }

        $response = new Response(
            $cResponse
            , $cResponseCode
            , ['content_type' => $cContentType]
            , $exception
        );

        return $response;
    }

    /**
     * Determine Server Http Url
     *
     * provide:
     * https://api.farazsms.com/ws/v1/sms/simple
     *
     * @param Command $command
     *
     * @return string
     * @throws \Exception
     */
    protected function _getServerHttpFullUrlFromCommand(Command $command)
    {
        $cmMethod = strtolower($command->getMethodName());
        $args     = $command->getArguments();

        $apiKey = (isset($args['apiKey'])) ? $args['apiKey'] : null;
        if (!$apiKey)
            throw new \Exception('Command must include Api Key.');

        $serverUrl = rtrim($this->getServerUrl(), '/');

        switch ($cmMethod) {
            case 'simple':
                $serverUrl .= '/ws/v1/sms/simple';
                break;
            case 'pattern':
                $serverUrl .= '/ws/v1/sms/pattern';
                break;
            case 'balance':
                $serverUrl .= '/ws/v1/account/balance';
                break;
            case 'inbox':
                $serverUrl .= '/ws/v1/inbox';
                break;
            case 'sendrequest':
                $sendRequestId = isset($args['send_request_id']) ? $args['send_request_id'] : null;
                if (!$sendRequestId)
                    throw new \Exception('Command must include Send Request Id.');
                $serverUrl .= '/ws/v1/send_request/'.$sendRequestId;
                break;
            case 'sendrequestitems':
                $sendRequestId = isset($args['send_request_id']) ? $args['send_request_id'] : null;
                if (!$sendRequestId)
                    throw new \Exception('Command must include Send Request Id.');
                $serverUrl .= '/ws/v1/send_request/'.$sendRequestId.'/items';
                break;
            default:
                throw new \Exception(sprintf('Unknown Command (%s).', $command->getMethodName()));
        }

        return $serverUrl;
    }

    /**
     * HTTP Method For Command
     *
     * @param Command $command
     *
     * @return string
     */
    protected function _getHttpMethodFromCommand(Command $command)
    {
        $cmMethod = strtolower($command->getMethodName());

        switch ($cmMethod) {
            case 'balance':
            case 'inbox':
            case 'sendrequest':
            case 'sendrequestitems':
                return 'GET';
        }

        return 'POST';
    }
}
