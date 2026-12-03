<?php

return [
    'enabled' => env('ENTERPRISE_SSO_ENABLED', false),
    'issuer' => env('ENTERPRISE_SSO_ISSUER'),
    'authorization_url' => env('ENTERPRISE_SSO_AUTHORIZATION_URL'),
    'token_url' => env('ENTERPRISE_SSO_TOKEN_URL'),
    'redirect_uri' => env('ENTERPRISE_SSO_REDIRECT_URI'),
    'client_id' => env('ENTERPRISE_SSO_CLIENT_ID'),
    'client_secret' => env('ENTERPRISE_SSO_CLIENT_SECRET'),
    'public_key' => env('ENTERPRISE_SSO_PUBLIC_KEY_BASE64'),
];
