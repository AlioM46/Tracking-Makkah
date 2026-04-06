<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Default Firebase Project
    |--------------------------------------------------------------------------
    |
    | This option controls the default Firebase project that gets used while
    | using this library. This project is used when another is not explicitly
    | specified when executing a given Firebase function.
    |
    */

    'default' => env('FIREBASE_PROJECT', 'app'),

    /*
    |--------------------------------------------------------------------------
    | Firebase Projects
    |--------------------------------------------------------------------------
    |
    | Here you may configure as many Firebase projects as you wish, and you
    | may even configure multiple projects for the same Firebase service.
    | This gives you flexibility in managing multiple Firebase projects.
    |
    */

    'projects' => [

        'app' => [

            /*
            |--------------------------------------------------------------------------
            | Firebase Credentials
            |--------------------------------------------------------------------------
            |
            | The path to the credentials file (service account JSON).
            | You can also use the environment variable FIREBASE_CREDENTIALS
            | or GOOGLE_APPLICATION_CREDENTIALS.
            |
            */

            'credentials' => env('FIREBASE_CREDENTIALS', storage_path('app/firebase/service-account.json')),

            /*
            |--------------------------------------------------------------------------
            | Firebase Database URL
            |--------------------------------------------------------------------------
            |
            | The URL to the Firebase Realtime Database.
            |
            */

            'database' => [
                'url' => env('FIREBASE_DATABASE_URL'),
            ],

            /*
            |--------------------------------------------------------------------------
            | Firebase Storage
            |--------------------------------------------------------------------------
            |
            | The default storage bucket.
            |
            */

            'storage' => [
                'default_bucket' => env('FIREBASE_STORAGE_DEFAULT_BUCKET'),
            ],

            /*
            |--------------------------------------------------------------------------
            | Firebase Cache
            |--------------------------------------------------------------------------
            |
            | Configuration for caching Firebase data.
            |
            */

            'cache_store' => env('FIREBASE_CACHE_STORE', 'file'),

            /*
            |--------------------------------------------------------------------------
            | Firebase Logging
            |--------------------------------------------------------------------------
            |
            | Configuration for Firebase HTTP request logging.
            |
            */

            'logging' => [
                'http_log_channel' => env('FIREBASE_HTTP_LOG_CHANNEL'),
                'http_debug_log_channel' => env('FIREBASE_HTTP_DEBUG_LOG_CHANNEL'),
            ],

            /*
            |--------------------------------------------------------------------------
            | Firebase HTTP Client Options
            |--------------------------------------------------------------------------
            |
            | Additional options for the Firebase HTTP client.
            |
            */

            'http_client_options' => [
                'timeout' => 30,
                'proxy' => env('FIREBASE_HTTP_PROXY'),
            ],

        ],

    ],

];
