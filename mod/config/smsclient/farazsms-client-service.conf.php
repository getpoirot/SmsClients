<?php
return [
    'provider' => new \Poirot\Ioc\instance(
        \Poirot\Sms\Driver\FarazSms\Sms::class
        , [
            'api_key'  => 'xxx',
            'sender_line' => '90008361',
            'platform' => new \Poirot\Ioc\instance(
                \Poirot\Sms\Driver\FarazSms\Rest\PlatformRest::class
            )
        ]
    ),
];
