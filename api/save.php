<?php
// Stores a finished test (if recording is on) and returns its permalink.
require __DIR__ . '/../inc/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_out(['error' => 'POST required'], 405);
}
if (!setting_on('record_results')) {
    json_out(['saved' => false]);
}
$in = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($in) || !check_token((string)($in['token'] ?? ''))) {
    json_out(['error' => 'Invalid or expired token, reload the page'], 403);
}

$num = function ($v, float $max) {
    if (!is_numeric($v)) return null;
    $v = (float)$v;
    return ($v >= 0 && $v <= $max) ? round($v, 2) : null;
};
$dl = $num($in['download'] ?? null, 100000);
$ul = $num($in['upload'] ?? null, 100000);
$ping = $num($in['ping'] ?? null, 60000);
$jitter = $num($in['jitter'] ?? null, 60000);
if ($dl === null && $ul === null && $ping === null) {
    json_out(['error' => 'No measurements'], 422);
}

// Simple flood guard: max 30 saved tests per IP per hour.
$ip = client_ip();
$st = db()->prepare('SELECT COUNT(*) FROM results WHERE ip IN (?, ?) AND created_at > UTC_TIMESTAMP() - INTERVAL 1 HOUR');
$st->execute([$ip, anonymize_ip($ip)]);
if ((int)$st->fetchColumn() >= 30) {
    json_out(['error' => 'Too many tests, try again later'], 429);
}

$fields = array_flip(recorded_fields());
$row = [
    'public_id' => new_public_id(), 'download_mbps' => $dl, 'upload_mbps' => $ul,
    'ping_ms' => $ping, 'jitter_ms' => $jitter,
];
if (isset($fields['ip'])) {
    $row['ip'] = setting_on('anonymize_ip') ? anonymize_ip($ip) : $ip;
}
if (isset($fields['asn']) || isset($fields['isp']) || isset($fields['location'])) {
    $info = ip_info($ip);
    if (isset($fields['asn'])) $row['asn'] = $info['asn'];
    if (isset($fields['isp'])) $row['isp'] = $info['isp'] ? mb_substr($info['isp'], 0, 150) : null;
    if (isset($fields['location'])) {
        $row += ['country' => $info['country'], 'city' => $info['city'],
                 'latitude' => $info['latitude'], 'longitude' => $info['longitude']];
    }
}
$ua = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 512);
if (isset($fields['browser'])) {
    [$row['browser'], $row['os']] = parse_ua($ua);
}
if (isset($fields['user_agent'])) {
    $row['user_agent'] = $ua;
}
if (isset($fields['server'])) {
    $sid = (int)($in['server_id'] ?? 0);
    foreach (server_list() as $s) {
        if ($s['id'] === $sid) {
            $row['server_id'] = $sid ?: null;
            $row['server_name'] = $s['name'];
        }
    }
}

$cols = array_keys($row);
$sql = 'INSERT INTO results (created_at, ' . implode(', ', $cols) . ') VALUES (UTC_TIMESTAMP(), '
     . implode(', ', array_fill(0, count($cols), '?')) . ')';
db()->prepare($sql)->execute(array_values($row));

// Housekeeping: apply the retention period now and then.
$days = (int)setting('retention_days');
if ($days > 0 && random_int(1, 20) === 1) {
    db()->prepare('DELETE FROM results WHERE created_at < UTC_TIMESTAMP() - INTERVAL ? DAY')->execute([$days]);
}

json_out([
    'saved'     => true,
    'id'        => $row['public_id'],
    'permalink' => permalinks_active() ? site_url('result.php?id=' . $row['public_id']) : null,
]);
