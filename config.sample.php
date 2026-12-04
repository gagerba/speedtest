<?php
// Copy this file to config.php and edit it. config.php is never committed.
return [
    // MySQL / MariaDB connection
    'db' => [
        'host'    => 'localhost',
        'port'    => 3306,
        'name'    => 'speedtest',
        'user'    => 'speedtest',
        'pass'    => 'change-me',
    ],

    // Admin login. Generate the hash with:  php tools/hashpw.php 'your-password'
    'admin_user'          => 'admin',
    'admin_password_hash' => '',

    // Random secret used to sign test tokens. Generate with:
    //   php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
    'secret' => '',

    // Name shown on the front page and on the built-in local server.
    'site_name'         => 'Speedtest',
    'local_server_name' => 'This server',
    // Location of the main server, used for nearest-server routing.
    'local_server' => [
        'city' => '', 'country' => '', 'latitude' => null, 'longitude' => null,
    ],

    // IP lookup for ASN, ISP and location. 'ipinfo' uses https://ipinfo.io
    // (a free token is recommended: https://ipinfo.io/signup). 'none' disables it.
    'ip_lookup'       => 'ipinfo',
    'ipinfo_token'    => '',
    'ip_cache_hours'  => 24,

    // Set to the header your reverse proxy / CDN uses for the client IP,
    // e.g. 'HTTP_X_FORWARDED_FOR' or 'HTTP_CF_CONNECTING_IP'. Leave empty if
    // PHP is reached directly, otherwise clients could spoof their IP.
    'client_ip_header' => '',
];
