<?php

return [

    /*
    |--------------------------------------------------------------------------
    | NAICOM API
    |--------------------------------------------------------------------------
    |
    | Credentials come from the NAICOM Insurers' Portal -> Company -> API Keys.
    | Use the Client Secret exactly as copied. UAT and production use different
    | hosts AND different credentials; never mix them.
    |
    */

    'user_service_url' => env('NAICOM_USER_SERVICE_URL', 'https://user-service-uat.naicom.gov.ng/naicom-user-service/api'),
    'gateway_url'      => env('NAICOM_GATEWAY_URL', 'https://gateway-service-uat.naicom.gov.ng/naicom-gateway-service/api'),

    'client_id'     => env('NAICOM_CLIENT_ID'),
    'client_secret' => env('NAICOM_CLIENT_SECRET'),

    'timeout' => (int) env('NAICOM_TIMEOUT', 30),

    // Used when the login response carries no tokenValidityInSeconds.
    // A 401 from the gateway always triggers one re-login + retry regardless.
    'default_token_ttl' => (int) env('NAICOM_TOKEN_TTL', 600),

    // Safety margin: refresh this many seconds before the token really expires.
    'token_leeway' => 30,

    'cache_key' => 'naicom.client_token',

    // Our insurer code as issued by NAICOM (sent as primaryCompany).
    'company_code' => env('NAICOM_COMPANY_CODE'),

];
