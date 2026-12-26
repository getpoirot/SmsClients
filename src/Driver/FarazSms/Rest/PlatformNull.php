<?php
namespace Poirot\Sms\Driver\FarazSms\Rest;

use Poirot\ApiClient\Interfaces\iPlatform;
use Poirot\ApiClient\Interfaces\Request\iApiCommand;
use Poirot\ApiClient\Interfaces\Response\iResponse;
use Poirot\ApiClient\Request\Command;

use Poirot\Std\ConfigurableSetter;

// TODO mock platform commands
class PlatformNull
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

            $data[$key] = $val;
        }

        $cmMethod = strtolower($command->getMethodName());
        $body     = $this->_mockBody($cmMethod);

        $response = new Response(
            $body
            , 200
            , ['content_type' => 'application/json']
            , null
        );

        return $response;
    }

    /**
     * @param string $cmMethod
     *
     * @return string
     */
    protected function _mockBody($cmMethod)
    {
        switch ($cmMethod) {
            case 'balance':
                return '{
                  "status": "success",
                  "message": null,
                  "data": {
                    "balanceAmount": 5000,
                    "balanceCount": 25,
                    "details": [
                      {"count": 25, "rate": 200, "amount": 5000}
                    ]
                  }
                }';
            case 'inbox':
                return '{
                  "status": "success",
                  "message": "",
                  "data": {
                    "current_page": 1,
                    "per_page": 10,
                    "total": 1,
                    "last_page": 1,
                    "data": [
                      {
                        "from": "09120000000",
                        "to": "90008361",
                        "text": "hello",
                        "recievedAt": "2026-10-05T10:28:50.000000Z"
                      }
                    ]
                  }
                }';
            case 'sendrequest':
                return '{
                  "status": "success",
                  "message": "",
                  "data": {
                    "sendRequest": {
                      "id": 6976329,
                      "type": "simple",
                      "status": "sent",
                      "rejected_due": null,
                      "schedule": null,
                      "line": {"id": 12, "number": "90008361", "title": null},
                      "sent_text": "Hello ...",
                      "is_hidden": false,
                      "created_at": "2026-10-05T10:28:47.000000Z"
                    }
                  }
                }';
            case 'pattern':
                return '{
                  "status": "success",
                  "message": "",
                  "data": {
                    "id": 6976329,
                    "type": "pattern",
                    "status": "in-queue",
                    "metadata": {},
                    "schedule": null
                  }
                }';
            case 'simple':
            default:
                return '{
                  "status": "success",
                  "message": "",
                  "data": {
                    "id": 6976329,
                    "type": "simple",
                    "status": "in-queue",
                    "metadata": {},
                    "schedule": null
                  }
                }';
        }
    }
}
