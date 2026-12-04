<?php
// Download test: streams incompressible random data.
// Standalone: copy the /backend folder to any PHP host to make it a remote test server.
// ?ckSize=N  number of 1 MiB chunks to send (default 100, max 1024)
@ini_set('zlib.output_compression', 'Off');
@ini_set('output_buffering', 'Off');
@ini_set('max_execution_time', '120');
if (function_exists('apache_setenv')) {
    @apache_setenv('no-gzip', '1');
}
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    exit;
}
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Content-Type: application/octet-stream');
header('Content-Encoding: identity');
header('X-Accel-Buffering: no');

$chunks = isset($_GET['ckSize']) ? (int)$_GET['ckSize'] : 100;
$chunks = max(1, min(1024, $chunks));
header('Content-Length: ' . ($chunks * 1048576));

while (ob_get_level() > 0) {
    ob_end_clean();
}
$data = random_bytes(1048576);
for ($i = 0; $i < $chunks; $i++) {
    echo $data;
    flush();
    if (connection_aborted()) {
        break;
    }
}
