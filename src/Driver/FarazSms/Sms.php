<?php
namespace Poirot\Sms\Driver\FarazSms;

use Poirot\ApiClient\Interfaces\iPlatform;
use Poirot\ApiClient\Interfaces\Request\iApiCommand;
use Poirot\ApiClient\Interfaces\Response\iResponse;
use Poirot\ApiClient\Request\Command;
use Poirot\Sms\Exceptions\exMessageMalformed;
use Poirot\Sms\Exceptions\exMessaging;
use Poirot\Sms\Interfaces\iClientOfSMS;
use Poirot\Sms\Interfaces\iMessage;
use Poirot\Sms\Interfaces\iSentMessage;
use Poirot\Sms\Driver\FarazSms\Rest\PlatformRest;
use Poirot\Sms\Entity\SMSentMessage;
use Poirot\Std\ConfigurableSetter;
use Poirot\Std\Struct\DataEntity;

/*
$sms = new Poirot\Sms\Driver\FarazSms\Sms([
    'api_key'     => 'your_api_key',
    'sender_line' => '90008361'
]);
*/

class Sms
    extends ConfigurableSetter
    implements iClientOfSMS
{
    protected $apiKey;
    protected $sender;
    protected $numberFormat = 'english';

    protected $platform;


    /**
     * Send Message To Recipients
     *
     * @param array $recipients Receivers of message
     * @param iMessage $message Message
     *
     * @return iSentMessage[] Message(s) with given uid
     * @throws exMessaging
     */
    function sendTo(array $recipients, iMessage $message)
    {
        $body = $message->getBody();
        if ( empty($body) && !($body === 0 || $body === '0') )
            throw new exMessageMalformed('Message is Empty.');

        # Validate Given Recipients Mobile Number
        $normalized = [];
        foreach ($recipients as $rMobNum) {
            if (! \Poirot\Sms\isValidMobileNum($rMobNum))
                throw new exMessageMalformed(sprintf(
                    'Invalid Recipient Phone Number for (%s).'
                    , $rMobNum
                ));

            $normalized[] = $this->_normalizeMobileNum($rMobNum);
        }


        # Make Command
        $command = $this->_newCommand('Simple', array(
            'text'          => $message->getBody(),
            'recipients'    => $normalized,
            'line_number'   => $this->sender,
            'number_format' => $this->numberFormat,
        ));

        # Send Through Platform
        $apiResponse = $this->call($command);
        if ($ex = $apiResponse->hasException())
            throw $ex;


        # Message With Given UID from Server
        /** @var DataEntity $apiResponse */
        $apiResponse = $apiResponse->expected();
        $data        = $this->_asArray($apiResponse->get('data'));

        $result = [];
        foreach ($normalized as $recipient) {
            $rMessage = new SMSentMessage;
            $rMessage
                ->setUid(isset($data['id']) ? $data['id'] : null)
                ->setBody($message->getBody())
                ->setContributor($this->sender)
                ->setRecipients([$recipient])
                ->setStatus($this->_transMessageStatus(isset($data['status']) ? $data['status'] : null))
                ->setFlash($message->isFlash())
                ->setCoding($message->getCoding())
                ->setDateTimeCreated($message->getDateTimeCreated())
            ;

            $result[] = $rMessage;
        }

        return $result;
    }

    /**
     * Send Pattern / OTP Message To Receptor
     *
     * @param string $receptor Receiver of message
     * @param string $template Pattern code
     * @param array  $tokens   ['var1' => (string), ...]
     *
     * @return iSentMessage[] Message(s) with given uid
     * @throws exMessaging
     */
    function sendVerificationTo($receptor, $template, array $tokens)
    {
        # Validate Given Recipients Mobile Number
        if (! \Poirot\Sms\isValidMobileNum($receptor))
            throw new exMessageMalformed(sprintf(
                'Invalid Recipient Phone Number for (%s).'
                , $receptor
            ));

        $recipient = $this->_normalizeMobileNum($receptor);

        # Make Command
        $command = $this->_newCommand('Pattern', array(
            'code'          => $template,
            'attributes'    => $tokens,
            'recipient'     => $recipient,
            'line_number'   => $this->sender,
            'number_format' => $this->numberFormat,
        ));

        # Send Through Platform
        $apiResponse = $this->call($command);
        if ($ex = $apiResponse->hasException())
            throw $ex;


        # Message With Given UID from Server
        /** @var DataEntity $apiResponse */
        $apiResponse = $apiResponse->expected();
        $data        = $this->_asArray($apiResponse->get('data'));

        $rMessage = new SMSentMessage;
        $rMessage
            ->setUid(isset($data['id']) ? $data['id'] : null)
            ->setBody($template)
            ->setContributor($this->sender)
            ->setRecipients([$recipient])
            ->setStatus($this->_transMessageStatus(isset($data['status']) ? $data['status'] : null))
            ->setDateTimeCreated(new \DateTime)
        ;

        return [$rMessage];
    }

    /**
     * Get Message Delivery Status
     *
     * @param iSentMessage[] $messages
     *
     * @return array [$messageUid => iSMessage::STATUS_*]
     * @throws \Exception
     */
    function getMessageStatus(array $messages)
    {
        $result = [];
        foreach ($messages as $m) {
            if (! $mId = $m->getUid() )
                throw new \Exception('Message has no Unique Identifier.');

            # Make Command
            $command = $this->_newCommand('SendRequest', array(
                'send_request_id' => $mId,
            ));

            # Send Through Platform
            $apiResponse = $this->call($command);
            if ($ex = $apiResponse->hasException())
                throw $ex;


            # Build Result
            /** @var DataEntity $apiResponse */
            $apiResponse = $apiResponse->expected();
            $data        = $this->_asArray($apiResponse->get('data'));
            $sendRequest = isset($data['sendRequest']) ? $this->_asArray($data['sendRequest']) : $data;

            $result[$mId] = $this->_transMessageStatus(isset($sendRequest['status']) ? $sendRequest['status'] : null);
        }

        return $result;
    }

    /**
     * Find Sent Message With Given ID
     *
     * @param mixed[] $messageIds
     *
     * @return iSentMessage[]
     */
    function getSentMessageWithId(array $messageIds)
    {
        $result = [];
        foreach ($messageIds as $mId) {
            # Make Command
            $command = $this->_newCommand('SendRequest', array(
                'send_request_id' => $mId,
            ));

            # Send Through Platform
            $apiResponse = $this->call($command);
            if ($ex = $apiResponse->hasException())
                throw $ex;


            # Build Result
            /** @var DataEntity $apiResponse */
            $apiResponse = $apiResponse->expected();
            $data        = $this->_asArray($apiResponse->get('data'));
            $sendRequest = isset($data['sendRequest']) ? $this->_asArray($data['sendRequest']) : $data;

            $line = isset($sendRequest['line']) ? $this->_asArray($sendRequest['line']) : [];

            $rMessage = new SMSentMessage;
            $rMessage
                ->setUid(isset($sendRequest['id']) ? $sendRequest['id'] : $mId)
                ->setBody(isset($sendRequest['sent_text']) ? $sendRequest['sent_text'] : '')
                ->setContributor(isset($line['number']) ? $line['number'] : $this->sender)
                ->setRecipients([])
                ->setStatus($this->_transMessageStatus(isset($sendRequest['status']) ? $sendRequest['status'] : null))
            ;

            if (!empty($sendRequest['created_at']))
                $rMessage->setDateTimeCreated(new \DateTime($sendRequest['created_at']));

            $result[] = $rMessage;
        }

        return $result;
    }

    /**
     * Get Inbox
     *
     * @param int $offset Page number
     * @param int $limit
     *
     * @return mixed
     */
    function getInbox($offset = null, $limit = null)
    {
        # Make Command
        $command = $this->_newCommand('Inbox', array(
            'page'  => ($offset === null) ? 1 : $offset,
            'limit' => ($limit  === null) ? 10 : $limit,
        ));

        # Send Through Platform
        $apiResponse = $this->call($command);
        if ($ex = $apiResponse->hasException())
            throw $ex;


        # Build Result
        /** @var DataEntity $apiResponse */
        $apiResponse = $apiResponse->expected();
        $data        = $this->_asArray($apiResponse->get('data'));
        $entries     = isset($data['data']) ? $data['data'] : [];

        $result = [];
        foreach ($entries as $entry) {
            $entry = $this->_asArray($entry);
            $receivedAt = null;
            if (!empty($entry['recievedAt']))
                $receivedAt = $entry['recievedAt'];
            elseif (!empty($entry['receivedAt']))
                $receivedAt = $entry['receivedAt'];

            $uid = md5(
                (isset($entry['from']) ? $entry['from'] : '')
                .'|'
                .(isset($entry['to']) ? $entry['to'] : '')
                .'|'
                .(isset($entry['text']) ? $entry['text'] : '')
                .'|'
                .($receivedAt ?: '')
            );

            $rMessage = new SMSentMessage;
            $rMessage
                ->setUid($uid)
                ->setBody(isset($entry['text']) ? $entry['text'] : '')
                ->setContributor(isset($entry['from']) ? $entry['from'] : null)
                ->setRecipients(isset($entry['to']) ? [$entry['to']] : [])
                ->setStatus(iSentMessage::STATUS_DELIVERED)
            ;

            if ($receivedAt)
                $rMessage->setDateTimeCreated(new \DateTime($receivedAt));

            $result[] = $rMessage;
        }

        return $result;
    }

    /**
     * Count Total Message Inbox
     *
     * @return int
     */
    function getCountTotalInbox()
    {
        # Make Command
        $command = $this->_newCommand('Inbox', array(
            'page'  => 1,
            'limit' => 1,
        ));

        # Send Through Platform
        $apiResponse = $this->call($command);
        if ($ex = $apiResponse->hasException())
            throw $ex;


        # Build Result
        /** @var DataEntity $apiResponse */
        $apiResponse = $apiResponse->expected();
        $data        = $this->_asArray($apiResponse->get('data'));

        return isset($data['total']) ? (int) $data['total'] : 0;
    }

    /**
     * Get Remaining Account Credit
     *
     * @return int
     */
    function getRemainCredit()
    {
        $command = $this->_newCommand('Balance');

        # Send Through Platform
        $apiResponse = $this->call($command);
        if ($ex = $apiResponse->hasException())
            throw $ex;


        # Build Result
        /** @var DataEntity $apiResponse */
        $apiResponse = $apiResponse->expected();
        $data        = $this->_asArray($apiResponse->get('data'));

        if (isset($data['balanceAmount']))
            return $data['balanceAmount'];

        return isset($data['balanceCount']) ? $data['balanceCount'] : 0;
    }


    // ...

    /**
     * Get Client Platform
     *
     * - used by request to build params for
     *   server execution call and response
     *
     * @return iPlatform
     */
    function platform()
    {
        if (!$this->platform)
            $this->setPlatform(new PlatformRest);

        return $this->platform;
    }

    /**
     * Execute Request
     *
     * - prepare/validate Transporter with platform
     * - build expression via method/params with platform
     * - send expression as request with Transporter
     *    . build response with platform
     * - return response
     *
     * @param iApiCommand $command Server Exec Method
     *
     * @throws \Exception
     *
     * throws Exception when $method Object is null
     *
     * @return iResponse
     */
    protected function call(iApiCommand $command)
    {
        $platform = $this->platform();
        $platform = $platform->withCommand($command);
        $response = $platform->send();

        return $response;
    }


    // Options

    /**
     * Set Platform
     *
     * @param iPlatform $platform
     *
     * @return $this
     */
    function setPlatform(iPlatform $platform)
    {
        $this->platform = $platform;
        return $this;
    }

    /**
     * Set Authorization Number
     * ! used by Auth() command
     *
     * @param string $apiKey
     *
     * @return $this
     */
    function setApiKey($apiKey)
    {
        $this->apiKey = (string) $apiKey;
        return $this;
    }

    /**
     * Set Sender Line Number
     *
     * note: if not given default will used
     *
     * @param string $lineNumber
     *
     * @return $this
     */
    function setSenderLine($lineNumber)
    {
        $this->sender = (string) $lineNumber;
        return $this;
    }

    /**
     * Set Number Format
     *
     * @param string $numberFormat english|persian
     *
     * @return $this
     */
    function setNumberFormat($numberFormat)
    {
        $this->numberFormat = (string) $numberFormat;
        return $this;
    }


    // ..

    protected function _newCommand($methodName, array $args = null)
    {
        $method = new Command;
        $method->setMethodName($methodName);
        ## account data options
        ## these arguments is mandatory on each call
        $defAccParams = array(
            'apiKey' => $this->apiKey,
            'sender' => $this->sender,
        );
        $args = ($args !== null) ? array_merge($defAccParams, $args) : $defAccParams;
        $method->setArguments($args);
        return $method;
    }

    /**
     * Translate Message Status From Given Response To Global Meaningful Const
     *
     * @param string $status
     *
     * @return null|string
     */
    protected function _transMessageStatus($status)
    {
        $return = iSentMessage::STATUS_UNKNOWN;

        switch ($status) {
            case 'init':
            case 'pending-approval':
            case 'in-queue':
            case 'not-started':
                $return = iSentMessage::STATUS_PENDING; break;
            case 'sent':
                $return = iSentMessage::STATUS_SENT; break;
            case 'delivered':
                $return = iSentMessage::STATUS_DELIVERED; break;
            case 'send-failure':
            case 'delivery-failure':
            case 'system-error':
            case 'insufficient-balance':
                $return = iSentMessage::STATUS_FAILED; break;
            case 'cancelled':
            case 'rejected':
                $return = iSentMessage::STATUS_NOTSENT; break;
            case 'blacklist':
                $return = iSentMessage::STATUS_BANNED; break;
            case 'delivery-undetermined':
                $return = iSentMessage::STATUS_UNKNOWN; break;
        }

        return $return;
    }

    /**
     * Normalize Mobile Number To 09XXXXXXXXX
     *
     * @param string $mobileNumber
     *
     * @return string
     */
    protected function _normalizeMobileNum($mobileNumber)
    {
        $digits = preg_replace('/\D+/', '', (string) $mobileNumber);

        if (strpos($digits, '0098') === 0)
            $digits = substr($digits, 4);
        elseif (strpos($digits, '98') === 0 && strlen($digits) >= 12)
            $digits = substr($digits, 2);

        if (strpos($digits, '9') === 0 && strlen($digits) === 10)
            $digits = '0'.$digits;

        return $digits;
    }

    /**
     * Convert Expected Nested Value To Array
     *
     * @param mixed $value
     *
     * @return array
     */
    protected function _asArray($value)
    {
        if ($value instanceof DataEntity) {
            if (method_exists($value, 'toArray'))
                return $value->toArray();

            $result = [];
            foreach (['id', 'type', 'status', 'metadata', 'schedule', 'sendRequest', 'line',
                         'sent_text', 'created_at', 'data', 'total', 'balanceAmount', 'balanceCount',
                         'from', 'to', 'text', 'recievedAt', 'receivedAt', 'number'] as $key) {
                $item = $value->get($key);
                if ($item !== null)
                    $result[$key] = $item;
            }

            return $result;
        }

        if (is_array($value))
            return $value;

        if ($value instanceof \Traversable)
            return iterator_to_array($value);

        return [];
    }
}
