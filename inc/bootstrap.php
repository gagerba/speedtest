<?php
// Shared helpers for the main site. The /backend folder does NOT use this file,
// so it can be copied alone to a remote test server.
declare(strict_types=1);

const APP_ROOT = __DIR__ . '/..';

// Fields an admin can choose to record. Speeds, ping, jitter and date/time are always stored.
const RECORDABLE_FIELDS = [
    'ip'         => 'IP address',
    'asn'        => 'ASN',
    'isp'        => 'ISP / organisation',
    'location'   => 'Location (country, city, coordinates)',
    'browser'    => 'Browser and OS',
    'user_agent' => 'Full user agent string',
    'server'     => 'Test server',
];

const DEFAULT_SETTINGS = [
    'record_results'     => '1',
    'recorded_fields'    => 'ip,asn,isp,location,browser,user_agent,server',
    'anonymize_ip'       => '0',
    'permalinks_enabled' => '1',
    'show_ip_info'       => '1',
    'auto_select_server' => '1',
    'retention_days'     => '0',
    'test_duration'      => '10',
    'streams'            => '6',
];

function config(?string $key = null)
{
    static $cfg = null;
    if ($cfg === null) {
        $file = APP_ROOT . '/config.php';
        if (!is_file($file)) {
            http_response_code(500);
            exit('Missing config.php. Copy config.sample.php to config.php and edit it (see README).');
        }
        $cfg = require $file;
    }
    return $key === null ? $cfg : ($cfg[$key] ?? null);
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = config('db');
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], (int)($c['port'] ?? 3306), $c['name']);
        $pdo = new PDO($dsn, $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec("SET time_zone = '+00:00'");
    }
    return $pdo;
}

// ---------- settings ----------

function settings(): array
{
    static $s = null;
    if ($s === null) {
        $s = DEFAULT_SETTINGS;
        foreach (db()->query('SELECT name, value FROM settings') as $row) {
            $s[$row['name']] = $row['value'];
        }
    }
    return $s;
}

function setting(string $name): string
{
    return (string)(settings()[$name] ?? '');
}

function setting_on(string $name): bool
{
    return setting($name) === '1';
}

function save_setting(string $name, string $value): void
{
    db()->prepare('INSERT INTO settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)')
        ->execute([$name, $value]);
}

function recorded_fields(): array
{
    return array_values(array_intersect(array_keys(RECORDABLE_FIELDS), explode(',', setting('recorded_fields'))));
}

function permalinks_active(): bool
{
    return setting_on('record_results') && setting_on('permalinks_enabled');
}

// ---------- output ----------

function json_out($data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function h(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function base_path(): string
{
    // URL path of the app root, e.g. "/" or "/speedtest/"
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/');
    $rel = str_replace('\\', '/', substr(realpath($_SERVER['SCRIPT_FILENAME'] ?? __FILE__) ?: '', strlen(realpath(APP_ROOT) ?: '')));
    $base = $rel !== '' && str_ends_with($script, $rel) ? substr($script, 0, -strlen($rel)) : dirname($script);
    return rtrim($base, '/') . '/';
}

function site_url(string $path = ''): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' && config('client_ip_header'));
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return ($https ? 'https' : 'http') . '://' . $host . base_path() . ltrim($path, '/');
}

// ---------- client details ----------

function client_ip(): string
{
    $hdr = (string)config('client_ip_header');
    if ($hdr !== '' && !empty($_SERVER[$hdr])) {
        $ip = trim(explode(',', (string)$_SERVER[$hdr])[0]);
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }
    }
    return (string)($_SERVER['REMOTE_ADDR'] ?? '');
}

function anonymize_ip(string $ip): string
{
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        return preg_replace('/\.\d+$/', '.0', $ip);
    }
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        $bin = inet_pton($ip);
        return inet_ntop(substr($bin, 0, 6) . str_repeat("\0", 10)); // keep /48
    }
    return $ip;
}

function is_public_ip(string $ip): bool
{
    return (bool)filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
}

/**
 * ASN, ISP and approximate location for an IP, cached in the ip_cache table.
 * Returns ['asn','isp','country','city','latitude','longitude'] (values may be null).
 */
function ip_info(string $ip): array
{
    $empty = ['asn' => null, 'isp' => null, 'country' => null, 'city' => null, 'latitude' => null, 'longitude' => null];
    if (!is_public_ip($ip)) {
        return array_merge($empty, ['isp' => 'Private network']);
    }
    if (config('ip_lookup') !== 'ipinfo') {
        return $empty;
    }
    $hours = (int)(config('ip_cache_hours') ?? 24);
    $st = db()->prepare('SELECT data FROM ip_cache WHERE ip = ? AND fetched_at > UTC_TIMESTAMP() - INTERVAL ? HOUR');
    $st->execute([$ip, $hours]);
    if ($row = $st->fetch()) {
        return json_decode($row['data'], true) + $empty;
    }

    $url = 'https://ipinfo.io/' . rawurlencode($ip) . '/json';
    if ($token = config('ipinfo_token')) {
        $url .= '?token=' . rawurlencode((string)$token);
    }
    $j = http_get_json($url);
    if (!is_array($j) || isset($j['error'])) {
        // Remember the failure for an hour so a broken lookup doesn't slow every request.
        db()->prepare('REPLACE INTO ip_cache (ip, data, fetched_at) VALUES (?, ?, UTC_TIMESTAMP() - INTERVAL ? HOUR)')
            ->execute([$ip, json_encode($empty), max(0, $hours - 1)]);
        return $empty;
    }
    $info = parse_ipinfo($j);
    db()->prepare('REPLACE INTO ip_cache (ip, data, fetched_at) VALUES (?, ?, UTC_TIMESTAMP())')
        ->execute([$ip, json_encode($info)]);
    return $info;
}

/** Maps an ipinfo.io JSON answer to our fields. */
function parse_ipinfo(array $j): array
{
    $info = ['asn' => null, 'isp' => null, 'country' => null, 'city' => null, 'latitude' => null, 'longitude' => null];
    $org = (string)($j['org'] ?? '');
    if (preg_match('/^(AS\d+)\s*(.*)$/', $org, $m)) {
        $info['asn'] = $m[1];
        $info['isp'] = $m[2] !== '' ? $m[2] : null;
    } elseif ($org !== '') {
        $info['isp'] = $org;
    }
    $info['country'] = !empty($j['country']) ? substr((string)$j['country'], 0, 2) : null;
    $info['city'] = !empty($j['city']) ? (string)$j['city'] : null;
    if (!empty($j['loc']) && str_contains((string)$j['loc'], ',')) {
        [$lat, $lon] = array_map('floatval', explode(',', (string)$j['loc'], 2));
        $info['latitude'] = $lat;
        $info['longitude'] = $lon;
    }
    return $info;
}

/** GET a JSON URL with a short timeout (cURL if available, else streams). */
function http_get_json(string $url): ?array
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 3, CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_HTTPHEADER => ['Accept: application/json']]);
        $raw = curl_exec($ch);
        curl_close($ch);
    } else {
        $ctx = stream_context_create(['http' => ['timeout' => 3, 'ignore_errors' => true, 'header' => "Accept: application/json\r\n"]]);
        $raw = @file_get_contents($url, false, $ctx);
    }
    $j = is_string($raw) ? json_decode($raw, true) : null;
    return is_array($j) ? $j : null;
}

/** Light user agent parser: returns [browser, os]. */
function parse_ua(string $ua): array
{
    $browser = 'Unknown';
    $rules = [
        '/Edg(?:e|A|iOS)?\/([\d]+)/'       => 'Edge',
        '/OPR\/([\d]+)/'                   => 'Opera',
        '/SamsungBrowser\/([\d]+)/'        => 'Samsung Internet',
        '/Vivaldi\/([\d]+)/'               => 'Vivaldi',
        '/YaBrowser\/([\d]+)/'             => 'Yandex',
        '/Firefox\/([\d]+)/'               => 'Firefox',
        '/FxiOS\/([\d]+)/'                 => 'Firefox',
        '/CriOS\/([\d]+)/'                 => 'Chrome',
        '/Chrome\/([\d]+)/'                => 'Chrome',
        '/Version\/([\d]+).*Safari\//'     => 'Safari',
        '/curl\/([\d.]+)/'                 => 'curl',
    ];
    foreach ($rules as $re => $name) {
        if (preg_match($re, $ua, $m)) {
            $browser = $name . ' ' . $m[1];
            break;
        }
    }
    $os = 'Unknown';
    $osRules = [
        '/Windows NT 10/'            => 'Windows 10/11',
        '/Windows NT 6\.3/'          => 'Windows 8.1',
        '/Windows NT 6\.1/'          => 'Windows 7',
        '/Windows/'                  => 'Windows',
        '/(iPhone|iPad|iPod).*OS (\d+)/' => 'iOS',
        '/Android (\d+)/'            => 'Android',
        '/CrOS/'                     => 'ChromeOS',
        '/Mac OS X (\d+)[_.](\d+)/'  => 'macOS',
        '/Linux/'                    => 'Linux',
    ];
    foreach ($osRules as $re => $name) {
        if (preg_match($re, $ua, $m)) {
            $os = $name;
            if ($name === 'iOS') $os .= ' ' . $m[2];
            if ($name === 'Android') $os .= ' ' . $m[1];
            break;
        }
    }
    return [$browser, $os];
}

// ---------- servers & routing ----------

function haversine_km(float $lat1, float $lon1, float $lat2, float $lon2): float
{
    $r = 6371.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
    return 2 * $r * asin(min(1.0, sqrt($a)));
}

/** All enabled servers; id 0 is the built-in local server. */
function server_list(): array
{
    $local = config('local_server') ?: [];
    $servers = [[
        'id'        => 0,
        'name'      => (string)(config('local_server_name') ?: 'This server'),
        'base_url'  => base_path() . 'backend/',
        'city'      => $local['city'] ?: null,
        'country'   => $local['country'] ?: null,
        'latitude'  => isset($local['latitude']) ? (float)$local['latitude'] : null,
        'longitude' => isset($local['longitude']) ? (float)$local['longitude'] : null,
        'sponsor'   => null,
    ]];
    $rows = db()->query('SELECT id, name, base_url, city, country, latitude, longitude, sponsor FROM servers WHERE enabled = 1 ORDER BY sort_order, name');
    foreach ($rows as $r) {
        $r['id'] = (int)$r['id'];
        $r['base_url'] = rtrim($r['base_url'], '/') . '/';
        $r['latitude'] = $r['latitude'] !== null ? (float)$r['latitude'] : null;
        $r['longitude'] = $r['longitude'] !== null ? (float)$r['longitude'] : null;
        $servers[] = $r;
    }
    return $servers;
}

/** Adds distance_km to each server and sorts nearest first when the client location is known. */
function rank_servers(array $servers, ?float $lat, ?float $lon): array
{
    foreach ($servers as &$s) {
        $s['distance_km'] = ($lat !== null && $lon !== null && $s['latitude'] !== null && $s['longitude'] !== null)
            ? round(haversine_km($lat, $lon, $s['latitude'], $s['longitude']))
            : null;
    }
    unset($s);
    usort($servers, function ($a, $b) {
        if ($a['distance_km'] === null && $b['distance_km'] === null) return 0;
        if ($a['distance_km'] === null) return 1;
        if ($b['distance_km'] === null) return -1;
        return $a['distance_km'] <=> $b['distance_km'];
    });
    return $servers;
}

// ---------- test tokens ----------
// The front page gets a signed token so only clients that loaded the page can save results.

function make_token(): string
{
    $ts = (string)time();
    return $ts . '.' . hash_hmac('sha256', $ts . '|' . client_ip(), secret());
}

function check_token(string $token): bool
{
    [$ts, $sig] = array_pad(explode('.', $token, 2), 2, '');
    if (!ctype_digit($ts) || time() - (int)$ts > 3600) {
        return false;
    }
    return hash_equals(hash_hmac('sha256', $ts . '|' . client_ip(), secret()), $sig);
}

function secret(): string
{
    $s = (string)config('secret');
    if ($s === '') {
        // Fallback so a fresh install still works; set 'secret' in config.php.
        $s = hash('sha256', __DIR__ . json_encode(config('db')));
    }
    return $s;
}

function new_public_id(): string
{
    $chars = 'abcdefghijkmnpqrstuvwxyzACDEFGHJKLMNPQRSTUVWXYZ23456789';
    $id = '';
    for ($i = 0; $i < 12; $i++) {
        $id .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $id;
}
