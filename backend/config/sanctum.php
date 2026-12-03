<?php

return [

    'routes' => false,

    /*
    |--------------------------------------------------------------------------
    | Stateful Domains
    |--------------------------------------------------------------------------
    |
    | This is the list of domains that will be able to authenticate via
    | Sanctum's stateful authentication mechanism. These domains should
    | include your frontend application's domain.
    |
    */

    'stateful' => explode(',', env('SANCTUM_STATEFUL_DOMAINS', 'localhost:3000')),

    /*
    |--------------------------------------------------------------------------
    | Guards
    |--------------------------------------------------------------------------
    |
    | This defines which guards will be used to authenticate requests. For
    | most applications, this will be "web" and "api".
    |
    */

    'guard' => ['web'],

    /*
    |--------------------------------------------------------------------------
    | Expiration Minutes
    |--------------------------------------------------------------------------
    |
    | This value controls the number of minutes that an issued token should
    | be considered valid before it needs to be re-authenticated.
    |
    */

    'expiration' => 10080,

    /*
    |--------------------------------------------------------------------------
    | Token Prefix
    |--------------------------------------------------------------------------
    |
    | This value controls the string prefix that will be applied to all
    | tokens issued by Sanctum.
    |
    */

    'prefix' => 'personal_access_token',

    /*
    |--------------------------------------------------------------------------
    | Middleware
    |--------------------------------------------------------------------------
    |
    | This is the middleware group that will be applied to all Sanctum
    | routes. You may customize this as needed.
    |
    */

    'middleware' => [
        'web',
    ],

];