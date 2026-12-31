<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'mario' => [
        // The root CLI of the server, for what is not SQL: updates, domains, the engine and the firewall.
        'binary' => env('MARIO_CLI_BINARY', '/usr/local/bin/mario'),

        // Updates: the root updater (scripts/mario-update) keeps its state in a JSON file the panel
        // reads; checking, starting and switching go through `sudo -n mario update …` as root
        // (the exact command lines in /etc/sudoers.d/mario-panel).
        'updates' => [
            'state' => env('MARIO_UPDATE_STATE', '/var/lib/mario-update/state.json'),
            'sudo' => (bool) env('MARIO_UPDATE_SUDO', true),
            'version_file' => env('MARIO_VERSION_FILE', base_path('../VERSION')),
            'repository' => env('MARIO_REPOSITORY_URL', 'https://github.com/andreapollastri/mario'),
        ],

        // Domains (Settings → Domains): the root tool (scripts/mario-domains) moves the database host
        // and the panel to another domain and keeps its state in a JSON file the panel reads; the status
        // and the start of a change go through `sudo -n mario domains status|start` as root (the exact
        // command lines in /etc/sudoers.d/mario-panel; the new domains are written on standard input).
        'domains' => [
            'state' => env('MARIO_DOMAINS_STATE', '/var/lib/mario-domains/state.json'),
            'sudo' => (bool) env('MARIO_DOMAINS_SUDO', true),
        ],

        // Monitor → Performance: how MariaDB and the swap are set for this server (scripts/mario-tune).
        'tuning' => [
            'state' => env('MARIO_TUNE_STATE', '/var/lib/mario-tune/state.json'),
            'sudo' => (bool) env('MARIO_TUNE_SUDO', true),
        ],

        // Settings → Background work: the workers Supervisor keeps running (scripts/mario-workers).
        'workers' => [
            'sudo' => (bool) env('MARIO_WORKERS_SUDO', true),
        ],
    ],

];
