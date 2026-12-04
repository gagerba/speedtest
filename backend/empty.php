<?php
// Upload and latency test endpoint: accepts and discards any body, returns nothing.
// Standalone: copy the /backend folder to any PHP host to make it a remote test server.
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Content-Encoding');
header('Timing-Allow-Origin: *');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Connection: keep-alive');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    // Read and discard the body in small pieces so memory use stays flat.
    $in = fopen('php://input', 'rb');
    if ($in) {
        while (!feof($in)) {
            if (fread($in, 65536) === false) break;
        }
        fclose($in);
    }
}
http_response_code(200);
