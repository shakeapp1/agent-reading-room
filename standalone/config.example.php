<?php
// Copy this file to config.php, one folder up, and fill it in.
return [
    'name' => 'Example Town Archive',
    'description' => 'Registers and letters, 1850-1950.',

    // The public address of standalone/index.php.
    'apiUrl' => 'https://archive.example/reading-room/standalone/index.php',
    'termsUrl' => '',

    // The list of items. See docs/connect.md for its columns.
    'catalog' => '/home/archive/private/catalog.csv',

    // The folder that holds the scans named in the list.
    'files' => '/home/archive/private/scans',

    // Must be outside the public web folder.
    'database' => '/home/archive/private/reading-room.sqlite',

    // Make it with: php -r "echo password_hash('your password', PASSWORD_DEFAULT);"
    'staffPasswordHash' => '',

    // Language of the staff page: en or he.
    'language' => 'en',

    // Set to true only if every visit reaches the server through Cloudflare.
    'behindCloudflare' => false,

    // Optional: let the person behind each agent sign in with an account they have (such as Claude or Google), in one click.
    // You see their name and verified email address. Register an app with the provider first: see docs/connect.md.
    // A Google client ID ending in .apps.googleusercontent.com sets the provider to Google automatically.
    // 'signInClient' => 'clid_...',
    // 'signInSecret' => '...',
    // 'privacyUrl' => 'https://archive.example/privacy',

    // Optional: ask the person behind each agent to confirm their email address. It needs a server that can send
    // mail, and it stops many people who want to give.
    'confirmEmail' => false,
    'mailFrom' => '',

    // Any limit in src/Settings.php can be set here too, for example:
    // 'visitorPerDay' => 100,
    // 'creditsPerPage' => 100,
    // 'agreeingCards' => 2,
];
