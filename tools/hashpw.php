<?php
// Usage: php tools/hashpw.php 'your-password'
if (PHP_SAPI !== 'cli') { exit; }
if ($argc < 2) { fwrite(STDERR, "Usage: php tools/hashpw.php 'your-password'\n"); exit(1); }
echo password_hash($argv[1], PASSWORD_DEFAULT), PHP_EOL;
