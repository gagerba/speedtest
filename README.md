# Speedtest

A lightweight, self-hosted internet speed test written in plain PHP, MySQL, HTML, CSS and JavaScript. No frameworks, no build step, no external scripts.

- Measures **download**, **upload**, **latency** and **jitter** in the browser.
- Shows the visitor's **IP, provider (ASN)**, location and **browser**.
- Optionally **records results**, with a choice of which fields are stored.
- Optional **permanent link** for each recorded test.
- Small **admin page** for results, settings and test servers.
- **Remote test servers** with a stored location: visitors can pick one, or get routed to the nearest.

Total front-end weight is about 16 KB (uncompressed) across two scripts and one stylesheet.

## Requirements

- PHP 8.0+ with `pdo_mysql` (and `curl` or `allow_url_fopen` for IP lookups)
- MySQL 5.7+ or MariaDB 10.3+
- Apache, Nginx or any web server that runs PHP

## Install

1. **Copy the files** to your web root (or a sub-folder, e.g. `/speedtest/`).

2. **Create the database** and import the schema:

   ```sh
   mysql -u root -p -e "CREATE DATABASE speedtest CHARACTER SET utf8mb4;
     CREATE USER 'speedtest'@'localhost' IDENTIFIED BY 'a-strong-password';
     GRANT ALL ON speedtest.* TO 'speedtest'@'localhost';"
   mysql -u root -p speedtest < install/schema.sql
   ```

3. **Configure:**

   ```sh
   cp config.sample.php config.php
   php tools/hashpw.php 'your-admin-password'     # paste the output into admin_password_hash
   php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'  # paste into secret
   ```

   Edit `config.php` with the database credentials, the admin hash and the secret. Optionally:
   - `ipinfo_token`: a free token from [ipinfo.io](https://ipinfo.io/signup) for ASN, provider and location lookups (works without one at a low rate limit; lookups are cached in the database).
   - `local_server`: the city, country and coordinates of this server, so it takes part in nearest-server routing.
   - `client_ip_header`: set only if you run behind a proxy or CDN (e.g. `HTTP_CF_CONNECTING_IP` for Cloudflare).

4. **Web server settings.** The included `.htaccess` files block `config.php`, `inc/`, `install/` and `tools/` on Apache. On Nginx add:

   ```nginx
   location ~ ^/(config\.php|config\.sample\.php|inc/|install/|tools/) { deny all; }
   location /backend/ { gzip off; fastcgi_buffering off; client_max_body_size 64m; }
   ```

   Make sure **compression is off** for `backend/` (it would distort the results) and `post_max_size` is at least 8 MB (upload chunks are 4 MB). `backend/.user.ini` sets this for PHP-FPM hosts.

5. Open the site and run a test. The admin page is at **`/admin/`**.

## Admin page

- **Results:** latest tests with averages, permalink, per-row delete, delete all, CSV export.
- **Settings:**
  - Record test results on/off.
  - Which fields to record: IP, ASN, ISP, location, browser and OS, full user agent, test server. Speeds, latency, jitter and date/time are always stored for a recorded test.
  - Anonymize stored IPs (IPv4 last octet, IPv6 to /48).
  - Retention period (auto-delete old results).
  - Permalinks on/off. Links work only while recording and permalinks are both on; turning them off hides existing result pages without deleting them.
  - Show IP and provider on the front page, automatic server selection, test duration, parallel streams.
- **Servers:** add, edit, disable or delete remote test servers.

## Remote test servers

A remote test server only needs the **`backend/`** folder (two PHP files, no database). To add one:

1. Copy `backend/` to any PHP host, e.g. `https://zrh.example.com/backend/`. It sends CORS headers so the main site can test against it.
2. In **Admin → Servers**, add its name, backend URL, city, country code and latitude/longitude.

Results are always saved on the main site, with the server used.

**Routing:** when the page loads, the main site looks up the visitor's approximate location from their IP and sorts servers by great-circle distance (haversine), pre-selecting the nearest. If the location is unknown (no lookup available or a private IP), the browser pings each server three times and picks the fastest. Visitors can always choose another server from the list.

## How the test works

- **Latency / jitter:** one warm-up request, then 12 small requests to `backend/empty.php`. Latency is the mean round trip (using the browser's Resource Timing when available); jitter is the mean difference between consecutive samples.
- **Download:** several parallel streams fetch random, incompressible data from `backend/garbage.php` for the configured duration. The first 1.2 s are ignored to skip TCP slow start.
- **Upload:** parallel streams post 4 MB blobs of random data to `backend/empty.php`, counting bytes from upload progress events.
- Speeds are reported in megabits per second (10⁶ bits/s).

## Files

```
index.php            front page
result.php           permalink page (result.php?id=...)
admin/index.php      admin area
api/init.php         client info, server list, settings (called on page load)
api/save.php         stores a finished test
backend/             test endpoints; copy this folder for a remote server
assets/              CSS and JS (speedtest.js is the test engine)
inc/bootstrap.php    shared helpers (DB, settings, IP lookup, routing)
install/schema.sql   database schema
tools/hashpw.php     admin password hash generator
```

## Privacy

The front page tells visitors which fields are recorded. Permalink pages never show the IP address. Saving requires a signed token from the page and is limited to 30 tests per IP per hour (when IP addresses are recorded).
