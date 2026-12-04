<?php
require __DIR__ . '/inc/bootstrap.php';
$name = (string)(config('site_name') ?: 'Speedtest');
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($name) ?></title>
<meta name="description" content="Test your internet download, upload, latency and jitter.">
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<header class="top">
  <a class="brand" href="./"><span class="dot"></span><?= h($name) ?></a>
</header>

<main class="wrap">
  <section class="gauge-box" aria-live="polite">
    <svg class="gauge" viewBox="0 0 200 200" aria-hidden="true">
      <path class="track" d="M 43.4 156.6 A 80 80 0 1 1 156.6 156.6" />
      <path class="bar" id="bar" d="M 43.4 156.6 A 80 80 0 1 1 156.6 156.6" />
    </svg>
    <div class="gauge-center">
      <div class="phase" id="phase">Ready</div>
      <div class="value" id="value">&ndash;</div>
      <div class="unit" id="unit">Mbps</div>
    </div>
    <button class="go" id="go" type="button">Start</button>
  </section>

  <section class="stats">
    <div class="stat" id="s-download"><span class="label">Download</span><span class="num">&ndash;</span><span class="u">Mbps</span></div>
    <div class="stat" id="s-upload"><span class="label">Upload</span><span class="num">&ndash;</span><span class="u">Mbps</span></div>
    <div class="stat" id="s-ping"><span class="label">Latency</span><span class="num">&ndash;</span><span class="u">ms</span></div>
    <div class="stat" id="s-jitter"><span class="label">Jitter</span><span class="num">&ndash;</span><span class="u">ms</span></div>
  </section>

  <section class="share" id="share" hidden>
    <span>Your result link</span>
    <input id="permalink" type="text" readonly>
    <button id="copy" type="button">Copy</button>
  </section>

  <section class="meta">
    <div class="row"><span class="k">Server</span>
      <select id="server" aria-label="Test server"><option>Loading&hellip;</option></select>
    </div>
    <div class="row" id="row-isp" hidden><span class="k">Provider</span><span class="v" id="isp"></span></div>
    <div class="row" id="row-ip" hidden><span class="k">IP</span><span class="v" id="ip"></span></div>
    <div class="row"><span class="k">Browser</span><span class="v" id="browser"></span></div>
  </section>

  <p class="notice" id="notice" hidden></p>
</main>

<script src="assets/speedtest.js"></script>
<script src="assets/app.js"></script>
</body>
</html>
