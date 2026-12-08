<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // Free public APIs for importing publications: works by DOI, and a lecturer's ORCID record.
    'crossref' => [
        'url' => env('CROSSREF_URL', 'https://api.crossref.org'),
    ],

    'orcid' => [
        'url' => env('ORCID_URL', 'https://pub.orcid.org'),
    ],

    'sinta' => [
        // Public site: links to a lecturer's profile, and the page read until the API is set up.
        'url' => env('SINTA_URL', 'https://sinta.kemdiktisaintek.go.id'),
        // How the app names itself to SINTA when reading a profile page; empty uses
        // "<APP_NAME>Bot/1.0 (+<APP_URL>; ...)". Keep it an honest bot name, never a browser's.
        'user_agent' => env('SINTA_USER_AGENT'),
        // Official API account issued by the SINTA team; once filled in, syncing uses the API.
        'api' => [
            'url' => env('SINTA_API_URL', 'http://apisinta.kemdikbud.go.id'),
            'env' => env('SINTA_API_ENV', 'prod'),
            'uniq' => env('SINTA_API_UNIQ'),
            'username' => env('SINTA_API_USERNAME'),
            'password' => env('SINTA_API_PASSWORD'),
        ],
    ],

    // Copies of backups in Google Drive; the OAuth client is set in Sistem > Pencadangan.
    'google_drive' => [
        'auth_url' => 'https://accounts.google.com/o/oauth2/v2/auth',
        'token_url' => env('GOOGLE_TOKEN_URL', 'https://oauth2.googleapis.com/token'),
        'revoke_url' => env('GOOGLE_REVOKE_URL', 'https://oauth2.googleapis.com/revoke'),
        'api_url' => env('GOOGLE_DRIVE_API_URL', 'https://www.googleapis.com/drive/v3'),
        'upload_url' => env('GOOGLE_DRIVE_UPLOAD_URL', 'https://www.googleapis.com/upload/drive/v3'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
