<?php
// Small admin area: results, settings and test servers.
require __DIR__ . '/../inc/bootstrap.php';

session_name('st_admin');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
session_start();
header('X-Frame-Options: DENY');
header('Cache-Control: no-store');

$self = 'index.php';
$csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
$hash = (string)config('admin_password_hash');
$error = '';

function redirect(string $to): void { header('Location: ' . $to); exit; }
function flash(?string $msg = null): ?string
{
    if ($msg !== null) { $_SESSION['flash'] = $msg; return null; }
    $m = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $m;
}

// ---------- login / logout ----------
if (isset($_GET['logout'])) {
    $_SESSION = [];
    session_destroy();
    redirect($self);
}
if (empty($_SESSION['admin'])) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $hash !== '') {
        $ok = hash_equals((string)config('admin_user'), (string)($_POST['user'] ?? ''))
            && password_verify((string)($_POST['pass'] ?? ''), $hash);
        if ($ok) {
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            redirect($self);
        }
        sleep(1); // slow down guessing
        $error = 'Wrong username or password.';
    }
    render_head('Sign in');
    ?>
    <form method="post" class="card login">
      <h1>Admin</h1>
      <?php if ($hash === ''): ?>
        <p class="err">No admin password is set. Run <code>php tools/hashpw.php 'your-password'</code> and put the result in <code>admin_password_hash</code> in config.php.</p>
      <?php else: ?>
        <?php if ($error): ?><p class="err"><?= h($error) ?></p><?php endif; ?>
        <label>Username <input name="user" autocomplete="username" required autofocus></label>
        <label>Password <input name="pass" type="password" autocomplete="current-password" required></label>
        <button class="btn primary">Sign in</button>
      <?php endif; ?>
    </form>
    <?php
    render_foot();
    exit;
}

// ---------- actions (POST, CSRF protected) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Invalid form token, go back and reload.');
    }
    $action = (string)($_POST['action'] ?? '');
    $pdo = db();
    switch ($action) {
        case 'settings':
            foreach (['record_results', 'anonymize_ip', 'permalinks_enabled', 'show_ip_info', 'auto_select_server'] as $k) {
                save_setting($k, empty($_POST[$k]) ? '0' : '1');
            }
            $fields = array_values(array_intersect(array_keys(RECORDABLE_FIELDS), (array)($_POST['fields'] ?? [])));
            save_setting('recorded_fields', implode(',', $fields));
            save_setting('retention_days', (string)max(0, (int)($_POST['retention_days'] ?? 0)));
            save_setting('test_duration', (string)max(3, min(30, (int)($_POST['test_duration'] ?? 10))));
            save_setting('streams', (string)max(1, min(16, (int)($_POST['streams'] ?? 6))));
            flash('Settings saved.');
            redirect($self . '?tab=settings');
        case 'delete_result':
            $pdo->prepare('DELETE FROM results WHERE id = ?')->execute([(int)$_POST['id']]);
            flash('Result deleted.');
            redirect($self . '?' . http_build_query(['tab' => 'results', 'p' => (int)($_POST['p'] ?? 1)]));
        case 'delete_all':
            $pdo->exec('DELETE FROM results');
            flash('All results deleted.');
            redirect($self);
        case 'save_server':
            $data = [
                trim((string)$_POST['name']),
                trim((string)$_POST['base_url']),
                trim((string)$_POST['city']) ?: null,
                strtoupper(substr(trim((string)$_POST['country']), 0, 2)) ?: null,
                is_numeric($_POST['latitude'] ?? '') ? (float)$_POST['latitude'] : null,
                is_numeric($_POST['longitude'] ?? '') ? (float)$_POST['longitude'] : null,
                trim((string)$_POST['sponsor']) ?: null,
                empty($_POST['enabled']) ? 0 : 1,
                (int)($_POST['sort_order'] ?? 0),
            ];
            if ($data[0] === '' || !preg_match('~^(https?://|/)~i', $data[1])) {
                flash('A server needs a name and a URL starting with https://, http:// or /.');
                redirect($self . '?tab=servers');
            }
            if (!empty($_POST['id'])) {
                $data[] = (int)$_POST['id'];
                $pdo->prepare('UPDATE servers SET name=?, base_url=?, city=?, country=?, latitude=?, longitude=?, sponsor=?, enabled=?, sort_order=? WHERE id=?')->execute($data);
            } else {
                $pdo->prepare('INSERT INTO servers (name, base_url, city, country, latitude, longitude, sponsor, enabled, sort_order) VALUES (?,?,?,?,?,?,?,?,?)')->execute($data);
            }
            flash('Server saved.');
            redirect($self . '?tab=servers');
        case 'delete_server':
            $pdo->prepare('DELETE FROM servers WHERE id = ?')->execute([(int)$_POST['id']]);
            flash('Server deleted.');
            redirect($self . '?tab=servers');
    }
    redirect($self);
}

// ---------- CSV export ----------
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="speedtest-results-' . gmdate('Ymd-His') . '.csv"');
    $out = fopen('php://output', 'w');
    $first = true;
    foreach (db()->query('SELECT * FROM results ORDER BY id DESC', PDO::FETCH_ASSOC) as $row) {
        if ($first) { fputcsv($out, array_keys($row)); $first = false; }
        fputcsv($out, $row);
    }
    exit;
}

// ---------- pages ----------
$tab = in_array($_GET['tab'] ?? '', ['results', 'settings', 'servers'], true) ? $_GET['tab'] : 'results';
render_head('Admin');
?>
<nav class="tabs">
  <a href="?tab=results" class="<?= $tab === 'results' ? 'on' : '' ?>">Results</a>
  <a href="?tab=settings" class="<?= $tab === 'settings' ? 'on' : '' ?>">Settings</a>
  <a href="?tab=servers" class="<?= $tab === 'servers' ? 'on' : '' ?>">Servers</a>
  <span class="spacer"></span>
  <a href="../" target="_blank">Open site</a>
  <a href="?logout=1">Sign out</a>
</nav>
<?php if ($m = flash()): ?><p class="flash"><?= h($m) ?></p><?php endif; ?>

<?php if ($tab === 'results'):
    $per = 50;
    $page = max(1, (int)($_GET['p'] ?? 1));
    $sum = db()->query('SELECT COUNT(*) n, AVG(download_mbps) dl, AVG(upload_mbps) ul, AVG(ping_ms) ping, AVG(jitter_ms) jit FROM results')->fetch();
    $pages = max(1, (int)ceil($sum['n'] / $per));
    $st = db()->prepare('SELECT * FROM results ORDER BY id DESC LIMIT ? OFFSET ?');
    $st->execute([$per, ($page - 1) * $per]);
    $rows = $st->fetchAll();
    $n = fn($v) => $v === null ? '–' : number_format((float)$v, 1);
?>
  <section class="kpis">
    <div class="card"><span>Tests</span><b><?= (int)$sum['n'] ?></b></div>
    <div class="card"><span>Avg download</span><b><?= $n($sum['dl']) ?> <small>Mbps</small></b></div>
    <div class="card"><span>Avg upload</span><b><?= $n($sum['ul']) ?> <small>Mbps</small></b></div>
    <div class="card"><span>Avg latency</span><b><?= $n($sum['ping']) ?> <small>ms</small></b></div>
    <div class="card"><span>Avg jitter</span><b><?= $n($sum['jit']) ?> <small>ms</small></b></div>
  </section>
  <?php if (!setting_on('record_results')): ?><p class="flash warn">Recording is off. New tests are not saved.</p><?php endif; ?>
  <div class="tablewrap">
  <table>
    <thead><tr><th>Date (UTC)</th><th>Down</th><th>Up</th><th>Ping</th><th>Jitter</th><th>IP</th><th>Provider</th><th>Location</th><th>Browser</th><th>Server</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td class="nowrap"><?php if (permalinks_active()): ?><a href="../result.php?id=<?= h($r['public_id']) ?>" target="_blank"><?= h($r['created_at']) ?></a><?php else: ?><?= h($r['created_at']) ?><?php endif; ?></td>
        <td class="num"><?= $n($r['download_mbps']) ?></td>
        <td class="num"><?= $n($r['upload_mbps']) ?></td>
        <td class="num"><?= $n($r['ping_ms']) ?></td>
        <td class="num"><?= $n($r['jitter_ms']) ?></td>
        <td><?= h($r['ip']) ?></td>
        <td><?= h(implode(' · ', array_filter([$r['isp'], $r['asn']]))) ?></td>
        <td><?= h(implode(', ', array_filter([$r['city'], $r['country']]))) ?></td>
        <td title="<?= h($r['user_agent']) ?>"><?= h(trim(($r['browser'] ?? '') . ($r['os'] ? ' / ' . $r['os'] : ''))) ?></td>
        <td><?= h($r['server_name']) ?></td>
        <td><form method="post" onsubmit="return confirm('Delete this result?')"><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="delete_result"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="p" value="<?= $page ?>"><button class="link">Delete</button></form></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="11" class="empty">No results yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
  </div>
  <div class="pager">
    <?php if ($page > 1): ?><a class="btn" href="?tab=results&p=<?= $page - 1 ?>">&larr; Newer</a><?php endif; ?>
    <span>Page <?= $page ?> of <?= $pages ?></span>
    <?php if ($page < $pages): ?><a class="btn" href="?tab=results&p=<?= $page + 1 ?>">Older &rarr;</a><?php endif; ?>
    <span class="spacer"></span>
    <a class="btn" href="?export=csv">Export CSV</a>
    <form method="post" onsubmit="return confirm('Delete ALL results? This cannot be undone.')"><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="delete_all"><button class="btn danger">Delete all</button></form>
  </div>

<?php elseif ($tab === 'settings'):
    $on = fn($k) => setting_on($k) ? 'checked' : '';
    $fields = recorded_fields();
?>
  <form method="post" class="card form">
    <input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="settings">
    <h2>Recording</h2>
    <label class="check"><input type="checkbox" name="record_results" value="1" <?= $on('record_results') ?>> Record test results</label>
    <p class="hint">Download, upload, latency, jitter and the date/time are always stored for a recorded test. Choose the extra fields:</p>
    <div class="grid2">
      <?php foreach (RECORDABLE_FIELDS as $k => $label): ?>
        <label class="check"><input type="checkbox" name="fields[]" value="<?= h($k) ?>" <?= in_array($k, $fields, true) ? 'checked' : '' ?>> <?= h($label) ?></label>
      <?php endforeach; ?>
    </div>
    <label class="check"><input type="checkbox" name="anonymize_ip" value="1" <?= $on('anonymize_ip') ?>> Anonymize stored IP addresses (last IPv4 octet, IPv6 to /48)</label>
    <label>Delete results older than <input type="number" name="retention_days" min="0" value="<?= (int)setting('retention_days') ?>" class="short"> days <span class="hint">(0 = keep forever)</span></label>

    <h2>Permalinks</h2>
    <label class="check"><input type="checkbox" name="permalinks_enabled" value="1" <?= $on('permalinks_enabled') ?>> Give each recorded test a permanent link</label>
    <p class="hint">Links only work while recording is on. Turning this off hides all existing result pages; turning it back on restores them.</p>

    <h2>Front page</h2>
    <label class="check"><input type="checkbox" name="show_ip_info" value="1" <?= $on('show_ip_info') ?>> Show the visitor's IP address and provider</label>
    <label class="check"><input type="checkbox" name="auto_select_server" value="1" <?= $on('auto_select_server') ?>> Pick the nearest server automatically</label>
    <label>Test duration <input type="number" name="test_duration" min="3" max="30" value="<?= (int)setting('test_duration') ?>" class="short"> seconds per direction</label>
    <label>Parallel streams <input type="number" name="streams" min="1" max="16" value="<?= (int)setting('streams') ?>" class="short"></label>
    <button class="btn primary">Save settings</button>
  </form>

<?php else:
    $servers = db()->query('SELECT * FROM servers ORDER BY sort_order, name')->fetchAll();
    $edit = null;
    foreach ($servers as $s) { if ((int)($_GET['edit'] ?? 0) === (int)$s['id']) $edit = $s; }
    $v = fn($k) => h($edit[$k] ?? '');
    $local = config('local_server') ?: [];
?>
  <p class="hint">The main site is always available as <b><?= h((string)(config('local_server_name') ?: 'This server')) ?></b><?= !empty($local['latitude']) ? '' : ' (set its location in config.php to include it in nearest-server routing)' ?>.
  A remote server only needs the <code>backend/</code> folder of this project on any PHP host. Enter the URL of that folder below.
  Visitors are routed to the closest server using their IP location; if it is unknown, the browser pings each server and picks the fastest.</p>
  <div class="tablewrap">
  <table>
    <thead><tr><th>Name</th><th>URL</th><th>Location</th><th>Lat, Lon</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($servers as $s): ?>
      <tr>
        <td><?= h($s['name']) ?><?= $s['sponsor'] ? '<br><small>' . h($s['sponsor']) . '</small>' : '' ?></td>
        <td><?= h($s['base_url']) ?></td>
        <td><?= h(implode(', ', array_filter([$s['city'], $s['country']]))) ?></td>
        <td class="nowrap"><?= $s['latitude'] !== null ? h($s['latitude'] . ', ' . $s['longitude']) : '–' ?></td>
        <td><?= $s['enabled'] ? 'Enabled' : 'Disabled' ?></td>
        <td class="nowrap"><a href="?tab=servers&edit=<?= (int)$s['id'] ?>">Edit</a>
          <form method="post" class="inline" onsubmit="return confirm('Delete this server?')"><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="delete_server"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="link">Delete</button></form></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$servers): ?><tr><td colspan="6" class="empty">No remote servers yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
  </div>

  <form method="post" class="card form">
    <input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="save_server">
    <input type="hidden" name="id" value="<?= $v('id') ?>">
    <h2><?= $edit ? 'Edit server' : 'Add a server' ?></h2>
    <div class="grid2">
      <label>Name <input name="name" value="<?= $v('name') ?>" required placeholder="Zurich"></label>
      <label>Backend URL <input name="base_url" value="<?= $v('base_url') ?>" required placeholder="https://zrh.example.com/backend/"></label>
      <label>City <input name="city" value="<?= $v('city') ?>"></label>
      <label>Country code <input name="country" value="<?= $v('country') ?>" maxlength="2" placeholder="CH"></label>
      <label>Latitude <input name="latitude" value="<?= $v('latitude') ?>" placeholder="47.3769"></label>
      <label>Longitude <input name="longitude" value="<?= $v('longitude') ?>" placeholder="8.5417"></label>
      <label>Sponsor <input name="sponsor" value="<?= $v('sponsor') ?>"></label>
      <label>Sort order <input type="number" name="sort_order" value="<?= (int)($edit['sort_order'] ?? 0) ?>"></label>
    </div>
    <label class="check"><input type="checkbox" name="enabled" value="1" <?= !$edit || $edit['enabled'] ? 'checked' : '' ?>> Enabled</label>
    <button class="btn primary">Save server</button>
    <?php if ($edit): ?><a class="btn" href="?tab=servers">Cancel</a><?php endif; ?>
  </form>
<?php endif;

render_foot();

function render_head(string $title): void
{
    ?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex"><title><?= h($title) ?> · <?= h((string)(config('site_name') ?: 'Speedtest')) ?></title>
<link rel="stylesheet" href="../assets/style.css"><link rel="stylesheet" href="../assets/admin.css"></head>
<body class="admin"><header class="top"><a class="brand" href="./"><span class="dot"></span><?= h((string)(config('site_name') ?: 'Speedtest')) ?> admin</a></header><main class="wide">
<?php
}

function render_foot(): void
{
    echo "</main></body></html>\n";
}
