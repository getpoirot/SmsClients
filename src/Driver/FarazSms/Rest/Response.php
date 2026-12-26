<?php
namespace Poirot\Sms\Driver\FarazSms\Rest;

use Poirot\ApiClient\Exceptions\exHttpResponse;
use Poirot\ApiClient\Response\ExpectedJson;
use Poirot\ApiClient\ResponseOfClient;
use Poirot\Sms\Exceptions\exAuthentication;
use Poirot\Sms\Exceptions\exAuthNoCredit;
use Poirot\Sms\Exceptions\exMessageMalformed;
use Poirot\Sms\Exceptions\exServerBan;
use Poirot\Sms\Exceptions\exServerError;
use Poirot\Sms\Exceptions\exUnknownError;
use Poirot\Std\Struct\DataEntity;


class Response
    extends ResponseOfClient
{
    /**
     * Has Exception?
     *
     * @return \Exception|false
     */
    function hasException()
    {
        $exception     = $this->exception;
        $exceptionCode = null;
        $exceptionMess = '';
        $payloadStatus = null;
        $payloadData   = null;

        $expected = null;
        try {
            $expected = $this->expected();
        } catch (\Exception $e) {
            $expected = null;
        }

        if ($expected instanceof DataEntity) {
            $payloadStatus = $expected->get('status');
            $exceptionMess = $expected->get('message');
            $payloadData   = $expected->get('data');
            if (is_array($exceptionMess))
                $exceptionMess = '';
        }

        if ($exception instanceof exHttpResponse)
        {
            // While Call To Server From Platform Http Response Instead Of 200 Returned.
            // Get Code
            $exceptionCode = $exception->getCode();
            if (!$exceptionMess)
                $exceptionMess = $exception->getMessage();
        }
        else
        {
            // Check exception from raw response
            // Server Response Status is 200 but Logical Error May Happen And Returned in Response Body
            if ($payloadStatus === 'error')
                $exceptionCode = $this->getResponseCode() ?: 400;
        }

        if (is_array($payloadData) && isset($payloadData['status']) && $payloadData['status'] === 'insufficient-balance')
            return new exAuthNoCredit('Credit Exudes.');


        if ($exceptionCode === null)
            return false;


        $message = $exceptionMess ? (string) $exceptionMess : '';
        $lower   = strtolower($message);

        if ($exceptionCode == 401 || strpos($lower, 'auth') !== false || strpos($lower, 'api-key') !== false)
            return new exAuthentication($message ?: 'Authentication Failed.');

        if ($exceptionCode == 402 || strpos($lower, 'credit') !== false || strpos($lower, 'balance') !== false)
            return new exAuthNoCredit($message ?: 'Credit Exudes.');

        if ($exceptionCode == 422 || $exceptionCode == 400)
            return new exMessageMalformed($message ?: 'Invalid Some Parameter(s).');

        if ($exceptionCode == 403)
            return new exServerBan($message ?: 'Server Ban.');

        if ($exceptionCode >= 500)
            return new exServerError($message ?: 'Server Error.');


        switch ($exceptionCode) {
            case 404:
                $return = new exServerError($message ?: 'Resource Not Found.');
                break;

            default:
                $return = new exUnknownError($message, $exceptionCode);
        }

        return $return;
    }

    /**
     * Process Raw Body As Result
     *
     * :proc
     * mixed function($originResult, $self);
     *
     * @param callable $callable
     *
     * @return mixed
     */
    function expected(/*callable*/ $callable = null)
    {
        $contentType = (string) $this->getMeta('content_type');
        if ( $callable === null && ($contentType === '' || false !== strpos($contentType, 'application/json') || false !== strpos($contentType, 'json')) )
            // Retrieve Json Parsed Data Result
            $callable = new ExpectedJson;

        return parent::expected($callable);
    }
}
