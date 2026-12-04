/* Front page UI. */
(function () {
  'use strict';
  const $ = (id) => document.getElementById(id);
  const ARC = 2 * Math.PI * 80 * 0.75; // gauge arc length
  const FIELD_NAMES = { ip: 'IP address', asn: 'ASN', isp: 'provider', location: 'approximate location', browser: 'browser and OS', user_agent: 'user agent', server: 'test server' };

  let cfg = null;
  let test = null;
  let running = false;

  const fmt = (v) => (v == null || isNaN(v) ? '–' : v >= 100 ? v.toFixed(0) : v >= 10 ? v.toFixed(1) : v.toFixed(2));

  /* Gauge uses a log-like scale so 1 Mbps and 1 Gbps both read well. */
  function gauge(v, max) {
    const f = Math.max(0, Math.min(1, Math.log10(1 + v) / Math.log10(1 + max)));
    $('bar').style.strokeDasharray = (ARC * f).toFixed(1) + ' 1000';
  }

  function setStat(name, v, state) {
    const el = $('s-' + name);
    el.querySelector('.num').textContent = fmt(v);
    el.classList.toggle('active', state === 'active');
    el.classList.toggle('done', state === 'done');
  }

  function show(phase, v, unit, max) {
    $('phase').textContent = phase;
    $('value').textContent = fmt(v);
    $('unit').textContent = unit;
    gauge(v || 0, max);
  }

  async function init() {
    try {
      const r = await fetch('api/init.php', { cache: 'no-store' });
      cfg = await r.json();
    } catch (e) {
      $('phase').textContent = 'Offline';
      return;
    }
    const c = cfg.client;
    if (c.isp || c.asn) {
      $('isp').textContent = [c.isp, c.asn].filter(Boolean).join(' · ') + (c.city ? ' — ' + c.city + (c.country ? ', ' + c.country : '') : '');
      $('row-isp').hidden = false;
    }
    if (c.ip) { $('ip').textContent = c.ip; $('row-ip').hidden = false; }
    $('browser').textContent = c.browser + ' on ' + c.os;

    const sel = $('server');
    sel.innerHTML = '';
    cfg.servers.forEach((s) => {
      const o = document.createElement('option');
      o.value = s.id;
      const place = [s.city, s.country].filter(Boolean).join(', ');
      o.textContent = s.name + (place && place !== s.name ? ' — ' + place : '') + (s.distance_km != null ? ' (' + s.distance_km + ' km)' : '');
      sel.appendChild(o);
    });
    // Servers come sorted nearest first. Without a client location, probe them.
    if (cfg.settings.auto_select && cfg.servers.length > 1 && !c.located) {
      $('phase').textContent = 'Finding server';
      let best = null, bestMs = Infinity;
      for (const s of cfg.servers) {
        const ms = await SpeedTest.probe(s.url);
        if (ms < bestMs) { bestMs = ms; best = s; }
      }
      if (best) sel.value = best.id;
      $('phase').textContent = 'Ready';
    } else if (!cfg.settings.auto_select) {
      sel.value = 0;
    }
    if (cfg.servers.length < 2) sel.disabled = true;

    if (cfg.settings.record && cfg.settings.fields.length) {
      $('notice').textContent = 'Results are recorded with: ' + cfg.settings.fields.map((f) => FIELD_NAMES[f] || f).join(', ') + '.';
      $('notice').hidden = false;
    } else if (cfg.settings.record) {
      $('notice').textContent = 'Results are recorded anonymously.';
      $('notice').hidden = false;
    }
  }

  async function run() {
    if (running) { test && test.abort(); return; }
    if (!cfg) return;
    running = true;
    $('go').textContent = 'Stop';
    $('share').hidden = true;
    ['download', 'upload', 'ping', 'jitter'].forEach((n) => setStat(n, null));
    const server = cfg.servers.find((s) => String(s.id) === $('server').value) || cfg.servers[0];
    $('server').disabled = true;
    const box = document.querySelector('.gauge-box');
    const res = { download: null, upload: null, ping: null, jitter: null };

    test = new SpeedTest({
      url: server.url,
      duration: cfg.settings.duration,
      streams: cfg.settings.streams,
      onProgress(phase, v) {
        if (phase === 'ping') { show('Latency', v, 'ms', 500); setStat('ping', v, 'active'); }
        else { show(phase === 'download' ? 'Download' : 'Upload', v, 'Mbps', 1000); setStat(phase, v, 'active'); }
      },
    });

    try {
      box.classList.remove('upload');
      const lat = await test.latency();
      res.ping = lat.ping; res.jitter = lat.jitter;
      setStat('ping', res.ping, 'done'); setStat('jitter', res.jitter, 'done');
      if (!test.aborted) { res.download = await test.download(); setStat('download', res.download, 'done'); }
      if (!test.aborted) { box.classList.add('upload'); res.upload = await test.upload(); setStat('upload', res.upload, 'done'); }
    } catch (e) {
      $('phase').textContent = 'Error';
      console.error(e);
    }

    const finished = !test.aborted && res.download != null;
    box.classList.remove('upload');
    show(finished ? 'Download' : 'Stopped', finished ? res.download : null, 'Mbps', 1000);
    running = false;
    $('go').textContent = 'Again';
    $('server').disabled = cfg.servers.length < 2;
    if (finished) save(res, server);
  }

  async function save(res, server) {
    if (!cfg.settings.record) return;
    try {
      const r = await fetch('api/save.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(Object.assign({ token: cfg.token, server_id: server.id }, res)),
      });
      const j = await r.json();
      if (j.permalink) {
        $('permalink').value = j.permalink;
        $('share').hidden = false;
      }
    } catch (e) { /* saving is best effort */ }
  }

  $('go').addEventListener('click', run);
  $('copy').addEventListener('click', () => {
    const i = $('permalink');
    i.select();
    (navigator.clipboard ? navigator.clipboard.writeText(i.value) : Promise.reject()).catch(() => document.execCommand('copy'));
    $('copy').textContent = 'Copied';
    setTimeout(() => { $('copy').textContent = 'Copy'; }, 1500);
  });
  init();
})();
