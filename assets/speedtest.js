/* Speedtest engine: latency, jitter, download, upload. No dependencies.
 * Usage:
 *   const t = new SpeedTest({ url: '/backend/', duration: 10, streams: 6, onProgress });
 *   const { ping, jitter } = await t.latency();
 *   const dl = await t.download();   // Mbps
 *   const ul = await t.upload();     // Mbps
 */
(function (global) {
  'use strict';

  const GRACE = 1.2; // seconds ignored at the start of a transfer (TCP slow start)
  const now = () => performance.now();
  const bust = () => 'r=' + Math.random().toString(36).slice(2);

  class SpeedTest {
    constructor(opts) {
      this.url = opts.url.replace(/\/?$/, '/');
      this.duration = opts.duration || 10;
      this.streams = opts.streams || 6;
      this.onProgress = opts.onProgress || function () {};
      this.aborted = false;
      this.cleanup = [];
    }

    abort() {
      this.aborted = true;
      this.cleanup.forEach((fn) => { try { fn(); } catch (e) { /* ignore */ } });
      this.cleanup = [];
    }

    /* One round trip in ms, using Resource Timing when the browser exposes it. */
    async rtt() {
      const u = this.url + 'empty.php?' + bust();
      const t0 = now();
      await fetch(u, { cache: 'no-store' }).then((r) => r.arrayBuffer());
      let ms = now() - t0;
      const e = performance.getEntriesByName(new URL(u, location.href).href).pop();
      if (e && e.responseStart > 0 && e.requestStart > 0) ms = e.responseStart - e.requestStart;
      return Math.max(ms, 0.01);
    }

    /* Latency = mean of samples, jitter = mean difference between consecutive samples. */
    async latency(count = 12) {
      if (performance.clearResourceTimings) performance.clearResourceTimings();
      await this.rtt(); // warm-up: opens the connection
      const samples = [];
      for (let i = 0; i < count && !this.aborted; i++) {
        samples.push(await this.rtt());
        this.onProgress('ping', samples[samples.length - 1], (i + 1) / count);
      }
      if (performance.clearResourceTimings) performance.clearResourceTimings();
      if (!samples.length) return { ping: null, jitter: null };
      let jit = 0;
      for (let i = 1; i < samples.length; i++) jit += Math.abs(samples[i] - samples[i - 1]);
      return {
        ping: samples.reduce((a, b) => a + b, 0) / samples.length,
        jitter: samples.length > 1 ? jit / (samples.length - 1) : 0,
        min: Math.min.apply(null, samples),
      };
    }

    /* Runs `startStream` on N parallel streams for `duration` seconds and reports Mbps. */
    measure(phase, startStream) {
      return new Promise((resolve) => {
        let bytes = 0, graceBytes = 0, graceAt = 0, done = false;
        const start = now();
        const add = (n) => { bytes += n; };
        const stop = [];
        for (let i = 0; i < this.streams; i++) {
          setTimeout(() => { if (!done) stop.push(startStream(add)); }, i * 120);
        }
        const speed = () => {
          const t = (now() - graceAt) / 1000;
          return t > 0 ? ((bytes - graceBytes) * 8) / t / 1e6 : 0;
        };
        const timer = setInterval(() => {
          const elapsed = (now() - start) / 1000;
          if (!graceAt && elapsed >= GRACE) { graceAt = now(); graceBytes = bytes; }
          if (graceAt) this.onProgress(phase, speed(), Math.min(elapsed / this.duration, 1));
          if (elapsed >= this.duration || this.aborted) finish();
        }, 200);
        const finish = () => {
          if (done) return;
          done = true;
          clearInterval(timer);
          stop.forEach((fn) => fn && fn());
          resolve(this.aborted ? null : speed());
        };
        this.cleanup.push(finish);
      });
    }

    download() {
      return this.measure('download', (add) => {
        const ctrl = new AbortController();
        let stopped = false;
        const loop = async () => {
          while (!stopped) {
            try {
              const res = await fetch(this.url + 'garbage.php?ckSize=100&' + bust(), { cache: 'no-store', signal: ctrl.signal });
              const reader = res.body.getReader();
              for (;;) {
                const { done, value } = await reader.read();
                if (done) break;
                add(value.byteLength);
              }
            } catch (e) {
              if (stopped) return;
              await new Promise((r) => setTimeout(r, 200));
            }
          }
        };
        loop();
        return () => { stopped = true; ctrl.abort(); };
      });
    }

    upload() {
      if (!this.payload) {
        // 4 MiB of random (incompressible) data, built from 64 KiB random blocks.
        const block = new Uint8Array(65536);
        crypto.getRandomValues(block);
        const parts = [];
        for (let i = 0; i < 64; i++) parts.push(block);
        this.payload = new Blob(parts, { type: 'application/octet-stream' });
      }
      return this.measure('upload', (add) => {
        let xhr = null, stopped = false;
        const send = () => {
          if (stopped) return;
          let last = 0;
          xhr = new XMLHttpRequest();
          xhr.upload.onprogress = (e) => { add(e.loaded - last); last = e.loaded; };
          xhr.onload = () => { add(this.payload.size - last); send(); };
          xhr.onerror = () => { if (!stopped) setTimeout(send, 200); };
          xhr.open('POST', this.url + 'empty.php?' + bust(), true);
          xhr.setRequestHeader('Content-Type', 'application/octet-stream');
          xhr.send(this.payload);
        };
        send();
        return () => { stopped = true; if (xhr) xhr.abort(); };
      });
    }
  }

  /* Quick latency probe used to pick the closest server when location is unknown. */
  SpeedTest.probe = async function (url, tries = 3) {
    const t = new SpeedTest({ url });
    let best = Infinity;
    try {
      for (let i = 0; i < tries; i++) best = Math.min(best, await t.rtt());
    } catch (e) { /* unreachable server */ }
    return best;
  };

  global.SpeedTest = SpeedTest;
})(window);
