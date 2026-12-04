<?php
// Called once when the front page loads: client details, server list and settings.
require __DIR__ . '/../inc/bootstrap.php';

$ip = client_ip();
$info = ip_info($ip);
[$browser, $os] = parse_ua((string)($_SERVER['HTTP_USER_AGENT'] ?? ''));

$servers = rank_servers(server_list(), $info['latitude'], $info['longitude']);
// Hide raw coordinates from the public list.
$servers = array_map(fn($s) => [
    'id' => $s['id'], 'name' => $s['name'], 'url' => $s['base_url'],
    'city' => $s['city'], 'country' => $s['country'], 'sponsor' => $s['sponsor'],
    'distance_km' => $s['distance_km'],
], $servers);

$showIp = setting_on('show_ip_info');
json_out([
    'client' => [
        'ip'      => $showIp ? $ip : null,
        'asn'     => $showIp ? $info['asn'] : null,
        'isp'     => $showIp ? $info['isp'] : null,
        'country' => $showIp ? $info['country'] : null,
        'city'    => $showIp ? $info['city'] : null,
        'browser' => $browser,
        'os'      => $os,
        'located' => $info['latitude'] !== null,
    ],
    'servers'  => $servers,
    'settings' => [
        'record'       => setting_on('record_results'),
        'permalinks'   => permalinks_active(),
        'fields'       => setting_on('record_results') ? recorded_fields() : [],
        'auto_select'  => setting_on('auto_select_server'),
        'duration'     => max(3, min(30, (int)setting('test_duration'))),
        'streams'      => max(1, min(16, (int)setting('streams'))),
    ],
    'token' => make_token(),
]);
