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

    // RPC publik gratis tapi dibatasi; untuk rilis isi SOLANA_RPC_URL dengan penyedia RPC sendiri
    'solana' => [
        'rpc_url' => env('SOLANA_RPC_URL') ?: 'https://api.mainnet-beta.solana.com', // ?: agar SOLANA_RPC_URL= kosong tetap pakai bawaan
        // Jaringan untuk KIRIM SOL sungguhan. Bawaan devnet (SOL uji coba, tanpa nilai);
        // ganti ke mainnet hanya setelah diuji: SOLANA_SEND_CLUSTER=mainnet + SOLANA_SEND_RPC_URL
        'send_cluster' => env('SOLANA_SEND_CLUSTER') ?: 'devnet',
        'send_rpc_url' => env('SOLANA_SEND_RPC_URL') ?: 'https://api.devnet.solana.com',
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
