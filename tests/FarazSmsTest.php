<?php
/**
 * Standalone unit tests for the Faraz SMS driver.
 *
 * Run: php tests/FarazSmsTest.php
 */

require __DIR__ . '/bootstrap.php';

use Poirot\ApiClient\Exceptions\exHttpResponse;
use Poirot\ApiClient\Interfaces\iPlatform;
use Poirot\ApiClient\Interfaces\Request\iApiCommand;
use Poirot\ApiClient\Request\Command;
use Poirot\Sms\Driver\FarazSms\Rest\PlatformNull;
use Poirot\Sms\Driver\FarazSms\Rest\PlatformRest;
use Poirot\Sms\Driver\FarazSms\Rest\Response;
use Poirot\Sms\Driver\FarazSms\Sms;
use Poirot\Sms\Entity\SMSMessage;
use Poirot\Sms\Entity\SMSentMessage;
use Poirot\Sms\Exceptions\exAuthentication;
use Poirot\Sms\Exceptions\exAuthNoCredit;
use Poirot\Sms\Exceptions\exMessageMalformed;
use Poirot\Sms\Interfaces\iSentMessage;

$failures = 0;
$passes   = 0;

function faraz_assert($condition, $message)
{
    global $failures, $passes;
    if ($condition) {
        $passes++;
        echo "PASS  {$message}\n";
        return;
    }

    $failures++;
    echo "FAIL  {$message}\n";
}

function faraz_assert_throws($class, $callback, $message)
{
    try {
        $callback();
        faraz_assert(false, $message . ' (no exception)');
    } catch (\Exception $e) {
        faraz_assert($e instanceof $class, $message . ' (' . get_class($e) . ': ' . $e->getMessage() . ')');
    }
}


class FarazSmsRecordingPlatform implements iPlatform
{
    /** @var \stdClass Shared so clones keep recorded commands */
    public $state;
    /** @var iApiCommand */
    public $command;

    function __construct($responseBody = null, $responseCode = 200)
    {
        $this->state = new \stdClass;
        $this->state->commands = [];
        $this->state->command = null;
        $this->state->responseBody = $responseBody ?: json_encode([
            'status'  => 'success',
            'message' => '',
            'data'    => [
                'id'       => 6976329,
                'type'     => 'simple',
                'status'   => 'in-queue',
                'metadata' => new \stdClass,
                'schedule' => null,
            ],
        ]);
        $this->state->responseCode = $responseCode;
    }

    function withCommand(iApiCommand $command)
    {
        $self = clone $this;
        $self->command = $command;
        $self->state->command = $command;
        return $self;
    }

    function send()
    {
        $this->state->commands[] = $this->command;
        $exception = null;
        $code = $this->state->responseCode;
        $body = $this->state->responseBody;
        if (!($code >= 200 && $code < 300))
            $exception = new exHttpResponse($body, $code);

        return new Response(
            $body
            , $code
            , ['content_type' => 'application/json']
            , $exception
        );
    }
}

class FarazSmsTestablePlatformRest extends PlatformRest
{
    public function urlFor(Command $command)
    {
        return $this->_getServerHttpFullUrlFromCommand($command);
    }

    public function methodFor(Command $command)
    {
        return $this->_getHttpMethodFromCommand($command);
    }
}


echo "Faraz SMS driver tests\n";
echo str_repeat('-', 40) . "\n";


# Platform defaults
$platform = new PlatformRest;
faraz_assert($platform->getServerUrl() === 'https://api.farazsms.com', 'PlatformRest default server URL is https://api.farazsms.com');
faraz_assert($platform->isUsingSsl() === true, 'PlatformRest enables SSL by default');


# URL and method mapping
$rest = new FarazSmsTestablePlatformRest;
$command = new Command;
$command->setMethodName('Simple');
$command->setArguments(['apiKey' => 'test-key']);
faraz_assert($rest->urlFor($command) === 'https://api.farazsms.com/ws/v1/sms/simple', 'Simple command maps to POST /ws/v1/sms/simple');
faraz_assert($rest->methodFor($command) === 'POST', 'Simple command uses POST');

$command = new Command;
$command->setMethodName('Pattern');
$command->setArguments(['apiKey' => 'test-key']);
faraz_assert($rest->urlFor($command) === 'https://api.farazsms.com/ws/v1/sms/pattern', 'Pattern command maps to POST /ws/v1/sms/pattern');
faraz_assert($rest->methodFor($command) === 'POST', 'Pattern command uses POST');

$command = new Command;
$command->setMethodName('Balance');
$command->setArguments(['apiKey' => 'test-key']);
faraz_assert($rest->urlFor($command) === 'https://api.farazsms.com/ws/v1/account/balance', 'Balance command maps to GET /ws/v1/account/balance');
faraz_assert($rest->methodFor($command) === 'GET', 'Balance command uses GET');

$command = new Command;
$command->setMethodName('Inbox');
$command->setArguments(['apiKey' => 'test-key']);
faraz_assert($rest->urlFor($command) === 'https://api.farazsms.com/ws/v1/inbox', 'Inbox command maps to GET /ws/v1/inbox');

$command = new Command;
$command->setMethodName('SendRequest');
$command->setArguments(['apiKey' => 'test-key', 'send_request_id' => 6976329]);
faraz_assert($rest->urlFor($command) === 'https://api.farazsms.com/ws/v1/send_request/6976329', 'SendRequest command maps to GET /ws/v1/send_request/{id}');


# sendTo payload
$recorder = new FarazSmsRecordingPlatform;
$sms = new Sms([
    'api_key'     => 'test-key',
    'sender_line' => '90008361',
    'platform'    => $recorder,
]);

$sent = $sms->sendTo(['09120000000', '+989121111111'], new SMSMessage('Hello Faraz'));
faraz_assert(count($sent) === 2, 'sendTo returns one sent message per recipient');
faraz_assert($sent[0]->getUid() == 6976329, 'sendTo stores send request id as uid');
faraz_assert($sent[0]->getStatus() === iSentMessage::STATUS_PENDING, 'in-queue send maps to pending status');
faraz_assert($sent[0]->getContributor() === '90008361', 'sendTo sets contributor line number');
faraz_assert($sent[1]->getRecipients() === ['09121111111'], 'sendTo normalizes +98 numbers to 09 format');

$args = $recorder->state->command->getArguments();
faraz_assert($recorder->state->command->getMethodName() === 'Simple', 'sendTo issues Simple command');
faraz_assert($args['text'] === 'Hello Faraz', 'Simple payload includes text');
faraz_assert($args['recipients'] === ['09120000000', '09121111111'], 'Simple payload includes recipients array');
faraz_assert($args['line_number'] === '90008361', 'Simple payload includes line_number');
faraz_assert($args['number_format'] === 'english', 'Simple payload includes number_format english');
faraz_assert($args['apiKey'] === 'test-key', 'Simple command carries apiKey for Api-Key header');


# validation
faraz_assert_throws(exMessageMalformed::class, function () use ($sms) {
    $sms->sendTo(['09120000000'], new SMSMessage(''));
}, 'sendTo rejects empty message');

faraz_assert_throws(exMessageMalformed::class, function () use ($sms) {
    $sms->sendTo(['12345'], new SMSMessage('Hello'));
}, 'sendTo rejects invalid recipient');


# pattern / OTP
$patternRecorder = new FarazSmsRecordingPlatform(json_encode([
    'status'  => 'success',
    'message' => '',
    'data'    => [
        'id'     => 111,
        'type'   => 'pattern',
        'status' => 'in-queue',
    ],
]));
$smsPattern = new Sms([
    'api_key'     => 'test-key',
    'sender_line' => '90008361',
    'platform'    => $patternRecorder,
]);
$otp = $smsPattern->sendVerificationTo('09120000000', 'otp_pattern', ['var1' => '1234']);
faraz_assert(count($otp) === 1, 'sendVerificationTo returns one sent message');
faraz_assert($otp[0]->getUid() == 111, 'sendVerificationTo stores pattern send id');
$patternArgs = $patternRecorder->state->command->getArguments();
faraz_assert($patternRecorder->state->command->getMethodName() === 'Pattern', 'sendVerificationTo issues Pattern command');
faraz_assert($patternArgs['code'] === 'otp_pattern', 'Pattern payload includes code');
faraz_assert($patternArgs['attributes'] === ['var1' => '1234'], 'Pattern payload includes attributes');
faraz_assert($patternArgs['recipient'] === '09120000000', 'Pattern payload includes recipient');
faraz_assert($patternArgs['line_number'] === '90008361', 'Pattern payload includes line_number');
faraz_assert($patternArgs['number_format'] === 'english', 'Pattern payload includes number_format english');


# credit / inbox / status via PlatformNull
$smsNull = new Sms([
    'api_key'     => 'test-key',
    'sender_line' => '90008361',
    'platform'    => new PlatformNull,
]);
faraz_assert($smsNull->getRemainCredit() == 5000, 'getRemainCredit reads balanceAmount');
faraz_assert($smsNull->getCountTotalInbox() === 1, 'getCountTotalInbox reads inbox total');
$inbox = $smsNull->getInbox();
faraz_assert(count($inbox) === 1, 'getInbox returns inbox messages');
faraz_assert($inbox[0]->getBody() === 'hello', 'getInbox maps message text');
faraz_assert($inbox[0]->getContributor() === '09120000000', 'getInbox maps sender');

$nullSent = $smsNull->sendTo(['09120000000'], new SMSMessage('Hello ...'));
faraz_assert($nullSent[0]->getUid() == 6976329, 'PlatformNull sendTo returns mocked send id');

$statusMessage = new SMSentMessage;
$statusMessage->setUid(6976329);
$statuses = $smsNull->getMessageStatus([$statusMessage]);
faraz_assert($statuses[6976329] === iSentMessage::STATUS_SENT, 'getMessageStatus maps sent request status');

$stored = $smsNull->getSentMessageWithId([6976329]);
faraz_assert($stored[0]->getBody() === 'Hello ...', 'getSentMessageWithId maps sent_text');
faraz_assert($stored[0]->getContributor() === '90008361', 'getSentMessageWithId maps line number');


# response errors
$auth = new Response(
    '{"status":"error","message":"Api-Key not valid","data":null}'
    , 401
    , ['content_type' => 'application/json']
    , new exHttpResponse('{"status":"error","message":"Api-Key not valid","data":null}', 401)
);
faraz_assert($auth->hasException() instanceof exAuthentication, 'HTTP 401 maps to exAuthentication');

$credit = new Response(
    '{"status":"success","message":"","data":{"id":1,"status":"insufficient-balance"}}'
    , 200
    , ['content_type' => 'application/json']
    , null
);
faraz_assert($credit->hasException() instanceof exAuthNoCredit, 'insufficient-balance maps to exAuthNoCredit');

$malformed = new Response(
    '{"status":"error","message":"invalid recipient","data":null}'
    , 422
    , ['content_type' => 'application/json']
    , new exHttpResponse('{"status":"error","message":"invalid recipient","data":null}', 422)
);
faraz_assert($malformed->hasException() instanceof exMessageMalformed, 'HTTP 422 maps to exMessageMalformed');

$ok = new Response(
    '{"status":"success","message":"","data":{"id":1,"status":"in-queue"}}'
    , 200
    , ['content_type' => 'application/json']
    , null
);
faraz_assert($ok->hasException() === false, 'successful JSON response has no exception');


# default platform
$smsDefault = new Sms(['api_key' => 'k', 'sender_line' => '90008361']);
faraz_assert($smsDefault->platform() instanceof PlatformRest, 'Sms defaults to FarazSms REST platform');


echo str_repeat('-', 40) . "\n";
echo "Passed: {$passes}; Failed: {$failures}\n";
exit($failures === 0 ? 0 : 1);
