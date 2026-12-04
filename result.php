<?php
// Public permalink page for a recorded test: result.php?id=XXXXXXXXXXXX
require __DIR__ . '/inc/bootstrap.php';
$name = (string)(config('site_name') ?: 'Speedtest');

$r = null;
$id = (string)($_GET['id'] ?? '');
if (permalinks_active() && preg_match('/^[A-Za-z0-9]{12}$/', $id)) {
    $st = db()->prepare('SELECT * FROM results WHERE public_id = ?');
    $st->execute([$id]);
    $r = $st->fetch() ?: null;
}
if (!$r) {
    http_response_code(404);
}
$fmt = fn($v, int $d = 2) => $v === null ? '–' : number_format((float)$v, (float)$v >= 100 ? 0 : ($d));
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= $r ? h($fmt($r['download_mbps'], 1) . ' Mbps down / ' . $fmt($r['upload_mbps'], 1) . ' Mbps up') . ' · ' : '' ?><?= h($name) ?></title>
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<header class="top">
  <a class="brand" href="./"><span class="dot"></span><?= h($name) ?></a>
</header>
<main class="wrap">
<?php if (!$r): ?>
  <h1 class="title">Result not found</h1>
  <p class="when">This result does not exist, has expired, or links are turned off.</p>
<?php else: ?>
  <h1 class="title">Speed test result</h1>
  <p class="when"><time datetime="<?= h(str_replace(' ', 'T', $r['created_at'])) ?>Z"><?= h($r['created_at']) ?> UTC</time></p>

  <section class="stats">
    <div class="stat done"><span class="label">Download</span><span class="num"><?= $fmt($r['download_mbps']) ?></span><span class="u">Mbps</span></div>
    <div class="stat done"><span class="label">Upload</span><span class="num"><?= $fmt($r['upload_mbps']) ?></span><span class="u">Mbps</span></div>
    <div class="stat done"><span class="label">Latency</span><span class="num"><?= $fmt($r['ping_ms']) ?></span><span class="u">ms</span></div>
    <div class="stat done"><span class="label">Jitter</span><span class="num"><?= $fmt($r['jitter_ms']) ?></span><span class="u">ms</span></div>
  </section>

  <section class="meta">
    <?php if ($r['server_name']): ?><div class="row"><span class="k">Server</span><span class="v"><?= h($r['server_name']) ?></span></div><?php endif; ?>
    <?php if ($r['isp'] || $r['asn']): ?><div class="row"><span class="k">Provider</span><span class="v"><?= h(implode(' · ', array_filter([$r['isp'], $r['asn']]))) ?></span></div><?php endif; ?>
    <?php if ($r['city'] || $r['country']): ?><div class="row"><span class="k">Location</span><span class="v"><?= h(implode(', ', array_filter([$r['city'], $r['country']]))) ?></span></div><?php endif; ?>
    <?php if ($r['browser']): ?><div class="row"><span class="k">Browser</span><span class="v"><?= h($r['browser'] . ' on ' . $r['os']) ?></span></div><?php endif; ?>
  </section>
<?php endif; ?>
  <p class="footer-link"><a class="btn" href="./">Run your own test</a></p>
</main>
<script>
  // Show the test time in the visitor's own time zone.
  document.querySelectorAll('time[datetime]').forEach(function (t) {
    var d = new Date(t.getAttribute('datetime'));
    if (!isNaN(d)) t.textContent = d.toLocaleString(undefined, { dateStyle: 'long', timeStyle: 'short' });
  });
</script>
</body>
</html>
