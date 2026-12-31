<?php
declare(strict_types=1);
error_reporting(E_ALL);
ini_set('display_errors', '0');

$cfgFile = getenv('RPANEL_CONFIG') ?: __DIR__ . '/config.php';
if (!is_file($cfgFile)) {
    http_response_code(500);
    
    exit('Copy rpanel/config.sample.php to rpanel/config.php and complete the settings.');
}
ob_start(); // swallow stray output (e.g. a BOM saved into config.php) so JSON stays valid
$CFG = require $cfgFile;
if (empty($CFG['owner_user']) || (empty($CFG['owner_password_hash']) &&
    (strlen($CFG['owner_password'] ?? '') < 12 || $CFG['owner_password'] === 'ChangeMe123!'))) {
    http_response_code(503);
    exit('Set a unique owner password (12+ characters) or password hash in config.php.');
}
require __DIR__ . '/support.php';
require __DIR__ . '/business.php';
require __DIR__ . '/policy.php';
require __DIR__ . '/pro-features.php';
require __DIR__ . '/stock.php';
set_exception_handler(function (Throwable $e): void {
    $where = basename($e->getFile()) . ':' . $e->getLine();
    $summary = get_class($e) . ' @ ' . $where . ' — ' . mb_substr($e->getMessage(), 0, 240);
    error_log('rpanel: ' . $summary);
    try {
        if (function_exists('db')) {
            $p = db();
            if ($p->inTransaction()) $p->rollBack();
            $p->prepare('INSERT INTO logs(ts,actor,action,detail,ip) VALUES(?,?,?,?,?)')
                ->execute([time(), 'سیستم', 'خطای سیستم', $summary, $_SERVER['REMOTE_ADDR'] ?? '?']);
        }
    } catch (Throwable) {
    }
    $isOwner = (($_SESSION['me']['role'] ?? '') === 'owner');
    $msg = $isOwner
        ? ('خطای داخلی پنل (' . $where . '): ' . mb_substr($e->getMessage(), 0, 180))
        : 'خطای داخلی پنل. گزارش خطای سیستم در بخش لاگ‌ها ثبت شد.';
    fail($msg, 500);
});
ini_set('session.use_strict_mode', '1');

$cookiePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/') . '/';
session_set_cookie_params([
    'path'     => $cookiePath,
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_name('rp_' . substr(hash('sha256', __DIR__ . '|' . $cookiePath), 0, 16));
if (!session_start()) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('ذخیره نشست PHP روی هاست در دسترس نیست.');
}

/* ───────────── helpers ───────────── */
function out(array $d, int $code = 200): never {
    if (!empty($GLOBALS['QUIET'])) exit;
    if (function_exists('policy_output')) policy_output($d,$code);
    while (ob_get_level() > 0) ob_end_clean();
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function fail(string $msg, int $code = 400): never { out(['ok' => false, 'error' => $msg], $code); }
function ok(array $d = []): never { out(['ok' => true] + $d); }
function ip(): string { return $_SERVER['REMOTE_ADDR'] ?? '?'; }

function col_exists(PDO $p, string $t, string $c): bool {
    foreach ($p->query("PRAGMA table_info($t)")->fetchAll() as $x) if ($x['name'] === $c) return true;
    return false;
}
function col_add(PDO $p, string $t, string $c, string $def): void {
    if (col_exists($p, $t, $c)) return;
    $p->exec("ALTER TABLE $t ADD COLUMN $c $def");
}
function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $dir = data_dir();
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    if (!is_file("$dir/.htaccess")) @file_put_contents("$dir/.htaccess", "Require all denied\n");
    if (!is_file("$dir/index.html")) @file_put_contents("$dir/index.html", '');
    $pdo = new PDO('sqlite:' . $dir . '/panel_db.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    try { $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false); } catch (Throwable) {}
    $pdo->exec('PRAGMA busy_timeout=8000');
    $pdo->exec('PRAGMA synchronous=NORMAL');
    if ((int)$pdo->query('PRAGMA user_version')->fetchColumn() === 16) return $pdo;
    $schemaLock = @fopen("$dir/schema.lock", 'c');
    $locked = $schemaLock && function_exists('flock') ? @flock($schemaLock, LOCK_EX) : false;
    if ((int)$pdo->query('PRAGMA user_version')->fetchColumn() === 16) {
        if ($locked) @flock($schemaLock, LOCK_UN);
        if ($schemaLock) @fclose($schemaLock);
        return $pdo;
    }
    if ((int)$pdo->query('PRAGMA user_version')->fetchColumn()>=11 && (int)$pdo->query('PRAGMA user_version')->fetchColumn()<16) {
        $prior=backup_dir().'/pre-upgrade-'.gmdate('Y-m-d-His').'-'.bin2hex(random_bytes(4)).'.sqlite';
        $pdo->exec('VACUUM INTO '.$pdo->quote($prior));
        $check=new PDO('sqlite:'.$prior);
        if ($check->query('PRAGMA quick_check')->fetchColumn()!=='ok') throw new RuntimeException('پشتیبان پیش از ارتقا تأیید نشد.');
        unset($check);
    }
    $GLOBALS['IN_DB_INIT'] = true;
    $defPanel = $pdo->quote(default_panel_id());
    $pdo->exec('BEGIN IMMEDIATE');
    $pdo->exec("CREATE TABLE IF NOT EXISTS resellers(
        id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT UNIQUE NOT NULL, pass_hash TEXT NOT NULL,
        name TEXT NOT NULL DEFAULT '', prefix TEXT NOT NULL DEFAULT '', max_users INTEGER NOT NULL DEFAULT 0,
        max_gb INTEGER NOT NULL DEFAULT 0, group_ids TEXT NOT NULL DEFAULT '', active INTEGER NOT NULL DEFAULT 1,
        created INTEGER NOT NULL)");
    col_add($pdo, 'resellers', 'price_gb', 'INTEGER NOT NULL DEFAULT 0');
    col_add($pdo, 'resellers', 'brand_name', "TEXT NOT NULL DEFAULT ''");
    col_add($pdo, 'resellers', 'brand_logo', "TEXT NOT NULL DEFAULT ''");
    col_add($pdo, 'resellers', 'brand_color', "TEXT NOT NULL DEFAULT '#f26a1b'");
    col_add($pdo, 'resellers', 'support', "TEXT NOT NULL DEFAULT ''");
    col_add($pdo, 'resellers', 'session_version', 'INTEGER NOT NULL DEFAULT 0');
    col_add($pdo, 'resellers', 'permissions', "TEXT NOT NULL DEFAULT ''");
    col_add($pdo, 'resellers', 'archived', 'INTEGER NOT NULL DEFAULT 0');
    col_add($pdo, 'resellers', 'panel_groups', "TEXT NOT NULL DEFAULT ''");
    col_add($pdo, 'resellers', 'panel_prices', "TEXT NOT NULL DEFAULT ''");
    $pdo->exec("CREATE TABLE IF NOT EXISTS accounts(
        panel_id TEXT NOT NULL DEFAULT $defPanel, username TEXT NOT NULL, reseller_id INTEGER NOT NULL,
        gb REAL NOT NULL DEFAULT 0, created INTEGER NOT NULL, remote_id INTEGER NOT NULL DEFAULT 0,
        PRIMARY KEY (panel_id, username))");
    $pdo->exec("CREATE TABLE IF NOT EXISTS logs(
        id INTEGER PRIMARY KEY AUTOINCREMENT, ts INTEGER NOT NULL, actor TEXT NOT NULL,
        action TEXT NOT NULL, detail TEXT NOT NULL DEFAULT '', ip TEXT NOT NULL DEFAULT '')");
    $pdo->exec("CREATE TABLE IF NOT EXISTS attempts(ip TEXT NOT NULL, ts INTEGER NOT NULL)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS events(
        id INTEGER PRIMARY KEY AUTOINCREMENT, ts INTEGER NOT NULL, reseller_id INTEGER NOT NULL, username TEXT NOT NULL,
        type TEXT NOT NULL, gb REAL NOT NULL DEFAULT 0, days INTEGER NOT NULL DEFAULT 0, amount INTEGER NOT NULL DEFAULT 0)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS ev_idx ON events(reseller_id, ts)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS snapshots(ts INTEGER NOT NULL, username TEXT NOT NULL, reseller_id INTEGER NOT NULL, used INTEGER NOT NULL)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS sn_idx ON snapshots(reseller_id, ts)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS payments(
        id INTEGER PRIMARY KEY AUTOINCREMENT, ts INTEGER NOT NULL, reseller_id INTEGER NOT NULL, amount INTEGER NOT NULL, note TEXT NOT NULL DEFAULT '')");
    $pdo->exec("CREATE TABLE IF NOT EXISTS settings(k TEXT PRIMARY KEY, v TEXT NOT NULL)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS sub_tokens(token TEXT PRIMARY KEY, username TEXT NOT NULL, ts INTEGER NOT NULL)");
    $pdo->exec('CREATE INDEX IF NOT EXISTS attempts_ip_idx ON attempts(ip, ts)');
    install_business($pdo);
    install_policy($pdo);
    install_pro($pdo);
    $pdo->exec("CREATE TABLE IF NOT EXISTS customer_sales(
        panel_id TEXT NOT NULL, remote_id INTEGER NOT NULL, username TEXT NOT NULL,
        seller_id INTEGER NOT NULL, price INTEGER NOT NULL CHECK(price>=0),
        paid INTEGER NOT NULL CHECK(paid IN (0,1)), created INTEGER NOT NULL, updated INTEGER NOT NULL,
        PRIMARY KEY(panel_id,remote_id))");
    $pdo->exec("CREATE INDEX IF NOT EXISTS customer_sales_seller ON customer_sales(seller_id,panel_id)");

    $pdo->exec("CREATE TABLE IF NOT EXISTS customer_invoices(
        id INTEGER PRIMARY KEY, panel_id TEXT NOT NULL, remote_id INTEGER NOT NULL,
        username TEXT NOT NULL, seller_id INTEGER NOT NULL, price INTEGER NOT NULL CHECK(price>=0),
        paid INTEGER NOT NULL CHECK(paid IN (0,1)), created INTEGER NOT NULL, updated INTEGER NOT NULL,
        kind TEXT NOT NULL, request_id TEXT UNIQUE)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS invoice_account ON customer_invoices(panel_id,remote_id,seller_id)");
    $pdo->exec("INSERT OR IGNORE INTO customer_invoices(panel_id,remote_id,username,seller_id,price,paid,created,updated,kind,request_id)
        SELECT panel_id,remote_id,username,seller_id,price,paid,created,updated,'legacy','legacy:'||panel_id||':'||remote_id FROM customer_sales");
    col_add($pdo,'renew_jobs','customer_invoice',"TEXT NOT NULL DEFAULT ''");

    // Multi-panel v6 migration (preserves 100% of existing v5 rows on default panel)
    if (!col_exists($pdo, 'accounts', 'panel_id')) {
        $pdo->exec("CREATE TABLE accounts_v6(
            panel_id TEXT NOT NULL DEFAULT $defPanel,
            username TEXT NOT NULL,
            reseller_id INTEGER NOT NULL,
            gb REAL NOT NULL DEFAULT 0,
            created INTEGER NOT NULL,
            remote_id INTEGER NOT NULL DEFAULT 0,
            PRIMARY KEY (panel_id, username))");
        $pdo->exec("INSERT OR IGNORE INTO accounts_v6(panel_id, username, reseller_id, gb, created, remote_id)
            SELECT $defPanel, username, reseller_id, gb, created, COALESCE(remote_id, 0) FROM accounts");
        $pdo->exec("DROP TABLE accounts");
        $pdo->exec("ALTER TABLE accounts_v6 RENAME TO accounts");
    }
    $pdo->exec('CREATE INDEX IF NOT EXISTS acct_reseller_idx ON accounts(reseller_id)');

    if (!col_exists($pdo, 'held_accounts', 'panel_id')) {
        $pdo->exec("CREATE TABLE held_accounts_v6(
            panel_id TEXT NOT NULL DEFAULT $defPanel,
            remote_id INTEGER NOT NULL,
            username TEXT NOT NULL,
            reseller_id INTEGER NOT NULL,
            previous_status TEXT NOT NULL,
            state TEXT NOT NULL,
            ts INTEGER NOT NULL,
            PRIMARY KEY (panel_id, remote_id))");
        $pdo->exec("INSERT OR IGNORE INTO held_accounts_v6(panel_id, remote_id, username, reseller_id, previous_status, state, ts)
            SELECT $defPanel, remote_id, username, reseller_id, previous_status, state, ts FROM held_accounts");
        $pdo->exec("DROP TABLE held_accounts");
        $pdo->exec("ALTER TABLE held_accounts_v6 RENAME TO held_accounts");
    }

    col_add($pdo, 'events', 'panel_id', "TEXT NOT NULL DEFAULT $defPanel");
    col_add($pdo, 'snapshots', 'panel_id', "TEXT NOT NULL DEFAULT $defPanel");
    col_add($pdo, 'sub_tokens', 'panel_id', "TEXT NOT NULL DEFAULT $defPanel");
    col_add($pdo, 'offer_plans', 'panel_id', "TEXT NOT NULL DEFAULT $defPanel");
    col_add($pdo, 'renew_jobs', 'panel_id', "TEXT NOT NULL DEFAULT $defPanel");
    col_add($pdo, 'sale_requests', 'panel_id', "TEXT NOT NULL DEFAULT $defPanel");
    col_add($pdo, 'control_audit', 'panel_id', "TEXT NOT NULL DEFAULT $defPanel");

    col_add($pdo,'events','unit_price','INTEGER');
    col_add($pdo,'events','audit_id','INTEGER');
    $pdo->exec("CREATE TABLE IF NOT EXISTS sale_disputes(event_id INTEGER PRIMARY KEY,reseller_id INTEGER NOT NULL,
        note TEXT NOT NULL,ts INTEGER NOT NULL,reply TEXT NOT NULL DEFAULT '')");
    col_add($pdo,'control_audit','requested_values','TEXT');
    col_add($pdo,'control_audit','expected_amount','INTEGER');
    col_add($pdo,'control_audit','checked_at','INTEGER NOT NULL DEFAULT 0');
    $pdo->exec('CREATE INDEX IF NOT EXISTS audit_target ON control_audit(panel_id,target,id)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS events_audit ON events(audit_id,reseller_id)');
    $pdo->exec('PRAGMA user_version=16');
    $pdo->exec('COMMIT');
    $GLOBALS['IN_DB_INIT'] = false;
    if ($locked) @flock($schemaLock, LOCK_UN);
    if ($schemaLock) @fclose($schemaLock);
    return $pdo;
}
function setting(string $k, ?string $set = null): ?string {
    if ($set !== null) { db()->prepare('INSERT OR REPLACE INTO settings(k,v) VALUES(?,?)')->execute([$k, $set]); return $set; }
    $s = db()->prepare('SELECT v FROM settings WHERE k=?'); $s->execute([$k]);
    $r = $s->fetch(); return $r ? $r['v'] : null;
}

function notify(string $text): void {
    global $CFG;
    $t = $CFG['telegram_bot_token'] ?? ''; $c = $CFG['telegram_chat_id'] ?? '';
    if ($t === '' || $c === '') return;
    $ch = curl_init("https://api.telegram.org/bot$t/sendMessage");
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5,
        CURLOPT_POSTFIELDS => ['chat_id' => $c, 'text' => $text]]);
    $result = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($result === false || $status !== 200) throw new RuntimeException('Telegram delivery failed');
}
function logAct(string $actor, string $action, string $detail = ''): void {
    db()->prepare('INSERT INTO logs(ts,actor,action,detail,ip) VALUES(?,?,?,?,?)')
        ->execute([time(), $actor, $action, $detail, ip()]);
    queue_notice("🔔 $actor · $action\n$detail");
}
function add_event(int $rid, string $user, string $type, float $gb = 0, int $days = 0, int $amount = 0, ?string $pid = null): void {
    if ($rid <= 0) return;
    $panel = valid_panel_id($pid);
    $price=$gb>0 && $amount>0 ? reseller_price_gb(reseller_row($rid),$panel) : null;
    $audit=$GLOBALS['control_audit_id']??null;
    $p=db();
    $p->prepare('INSERT INTO events(ts,reseller_id,username,type,gb,days,amount,panel_id,unit_price,audit_id) VALUES(?,?,?,?,?,?,?,?,?,?)')
        ->execute([time(),$rid,$user,$type,$gb,$days,$amount,$panel,$price,$audit]);
    if ($audit && $amount>0) {
        $q=$p->prepare('SELECT amount FROM events WHERE id=? AND reseller_id=? AND audit_id=?');
        $q->execute([(int)$p->lastInsertId(),$rid,$audit]);
        if ((int)$q->fetchColumn()!==$amount) fail('سند مالی تأیید نشد. عملیات را تکرار نکنید.',409);
    }
}

/* ───────────── PasarGuard multi-panel client ───────────── */
function pg_raw(string $method, string $path, $body = null, ?string $token = null, bool $form = false, ?string $pid = null): array {
    $cfg = panel_cfg($pid);
    $url = $cfg['url'] . $path;
    $ch = curl_init($url);
    $h = ['Accept: application/json'];
    if ($token) $h[] = "Authorization: Bearer $token";
    $statusRequest = $path === '/api/system';
    $opts = [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERAGENT      => 'rpanel/8.2',
        CURLOPT_TIMEOUT        => $statusRequest ? 6 : 15,
        CURLOPT_CONNECTTIMEOUT => $statusRequest ? 4 : 6,
        CURLOPT_FOLLOWLOCATION => false,
    ];
    if ($body !== null) {
        if ($form) { $opts[CURLOPT_POSTFIELDS] = http_build_query($body); $h[] = 'Content-Type: application/x-www-form-urlencoded'; }
        else { $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE); $h[] = 'Content-Type: application/json'; }
    }
    $opts[CURLOPT_HTTPHEADER] = $h;
    curl_setopt_array($ch, $opts);
    $res = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($res === false) return [0, ['detail' => "connection error: $err"]];
    $j = json_decode((string)$res, true);
    return [$code, is_array($j) ? $j : ['raw' => substr((string)$res, 0, 200)]];
}
function pg_token_file(string $pid): string {
    return 'token-' . $pid . '.json';
}
function pg_login_try(?string $pid = null): array {
    $cfg = panel_cfg($pid);
    $id = $cfg['id'];
    [$c, $d] = pg_raw('POST', '/api/admin/token',
        ['username' => $cfg['user'], 'password' => $cfg['pass'], 'grant_type' => 'password'], null, true, $id);
    if ($c !== 200 || empty($d['access_token'])) {
        $msg = 'اتصال به «' . $cfg['name'] . '» ناموفق: ' . ($d['detail'] ?? "HTTP $c") . ' (اطلاعات اتصال را در config.php بررسی کنید)';
        return [false, $msg];
    }
    write_cache(pg_token_file($id), ['t' => $d['access_token'], 'ts' => time()]);
    return [true, (string)$d['access_token']];
}
function pg_login(?string $pid = null): string {
    [$ok, $val] = pg_login_try($pid);
    if (!$ok) fail($val, 502);
    return $val;
}
function pg_token_try(?string $pid = null): array {
    db();
    $id = panel_cfg($pid)['id'];
    $f = data_dir() . '/' . pg_token_file($id);
    if (is_file($f)) {
        $j = json_decode((string)@file_get_contents($f), true);
        if (!empty($j['t']) && time() - ($j['ts'] ?? 0) < 1800) return [true, (string)$j['t']];
    }
    return pg_login_try($id);
}
function pg_token(?string $pid = null): string {
    [$ok, $val] = pg_token_try($pid);
    if (!$ok) fail($val, 502);
    return $val;
}
function pg(string $method, string $path, $body = null, ?string $pid = null): array {
    $id = panel_cfg($pid)['id'];
    [$c, $d] = pg_raw($method, $path, $body, pg_token($id), false, $id);
    if ($c === 401) [$c, $d] = pg_raw($method, $path, $body, pg_login($id), false, $id);
    return [$c, $d];
}
function pg_try(string $method, string $path, $body = null, ?string $pid = null): array {
    $id = panel_cfg($pid)['id'];
    [$ok, $tok] = pg_token_try($id);
    if (!$ok) return [0, ['detail' => $tok]];
    [$c, $d] = pg_raw($method, $path, $body, $tok, false, $id);
    if ($c === 401) {
        [$ok2, $tok2] = pg_login_try($id);
        if (!$ok2) return [0, ['detail' => $tok2]];
        [$c, $d] = pg_raw($method, $path, $body, $tok2, false, $id);
    }
    return [$c, $d];
}
function pg_ok(string $method, string $path, $body = null, ?string $pid = null): array {
    $cfg = panel_cfg($pid);
    [$c, $d] = pg($method, $path, $body, $cfg['id']);
    if ($c < 200 || $c >= 300) {
        $m = $d['detail'] ?? ($d['raw'] ?? "HTTP $c");
        if (is_array($m)) $m = json_encode($m, JSON_UNESCAPED_UNICODE);
        fail($cfg['name'] . ": $m", $c >= 400 && $c < 500 ? 400 : 502);
    }
    return $d;
}
function pg_systems_parallel(array $pids, bool $refresh = false): array {
    $results = [];
    $toFetch = [];
    foreach ($pids as $pid) {
        $cfg = panel_cfg($pid);
        if (!$refresh && ($cached = read_cache("sys-v8-$pid.json", 30)) !== null) {
            $results[$pid] = ['id' => $pid, 'name' => $cfg['name'], 'host' => $cfg['host'], 'ok' => true, 'system' => $cached];
            continue;
        }
        $toFetch[] = $pid;
    }
    if (!$toFetch) return $results;

    $canMulti = count($toFetch) > 1
        && function_exists('curl_multi_init')
        && function_exists('curl_multi_add_handle')
        && function_exists('curl_multi_exec')
        && function_exists('curl_multi_select')
        && function_exists('curl_multi_getcontent')
        && function_exists('curl_multi_remove_handle')
        && function_exists('curl_multi_close');

    if ($canMulti) {
        try {
            $mh = curl_multi_init();
            $handles = [];
            foreach ($toFetch as $pid) {
                $cfg = panel_cfg($pid);
                [$ok, $tok] = pg_token_try($pid);
                if (!$ok) {
                    $results[$pid] = ['id' => $pid, 'name' => $cfg['name'], 'host' => $cfg['host'], 'ok' => false, 'error' => $tok, 'system' => null];
                    continue;
                }
                $ch = curl_init($cfg['url'] . '/api/system');
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_USERAGENT      => 'rpanel/8.2',
                    CURLOPT_TIMEOUT        => 5,
                    CURLOPT_CONNECTTIMEOUT => 3,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_HTTPHEADER     => ['Accept: application/json', "Authorization: Bearer $tok"],
                ]);
                curl_multi_add_handle($mh, $ch);
                $handles[$pid] = $ch;
            }
            if ($handles) {
                do {
                    $status = curl_multi_exec($mh, $active);
                    if ($active && curl_multi_select($mh, 0.2) === -1) usleep(15000);
                } while ($active && $status === CURLM_OK);
                foreach ($handles as $pid => $ch) {
                    $cfg = panel_cfg($pid);
                    $res = curl_multi_getcontent($ch);
                    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    curl_multi_remove_handle($mh, $ch);
                    curl_close($ch);
                    if ($code === 401) {
                        [$code, $sys] = pg_try('GET', '/api/system', null, $pid);
                    } else {
                        $sys = is_string($res) ? json_decode($res, true) : null;
                    }
                    $ok = $code === 200 && is_array($sys);
                    if ($ok) write_cache("sys-v8-$pid.json", $sys);
                    $results[$pid] = [
                        'id'     => $pid,
                        'name'   => $cfg['name'],
                        'host'   => $cfg['host'],
                        'ok'     => $ok,
                        'system' => $ok ? $sys : null,
                    ];
                }
            }
            curl_multi_close($mh);
            $ordered = [];
            foreach ($pids as $pid) if (isset($results[$pid])) $ordered[$pid] = $results[$pid];
            return $ordered;
        } catch (Throwable) {
            // Fall through to sequential fetch on shared hosts where curl_multi is restricted
        }
    }

    foreach ($toFetch as $pid) {
        if (isset($results[$pid])) continue;
        $cfg = panel_cfg($pid);
        [$code, $sys] = pg_try('GET', '/api/system', null, $pid);
        $ok = $code === 200 && is_array($sys);
        if ($ok) write_cache("sys-v8-$pid.json", $sys);
        $results[$pid] = ['id' => $pid, 'name' => $cfg['name'], 'host' => $cfg['host'], 'ok' => $ok, 'system' => $ok ? $sys : null];
    }
    $ordered = [];
    foreach ($pids as $pid) if (isset($results[$pid])) $ordered[$pid] = $results[$pid];
    return $ordered;
}

function sub_url(array $u, ?string $pid = null): string {
    $cfg = panel_cfg($pid ?? ($u['panel_id'] ?? null));
    $sub = (string)($u['subscription_url'] ?? '');
    if ($sub !== '' && $sub[0] === '/') $sub = $cfg['url'] . $sub;
    return $sub;
}
function sub_token(string $sub): string {
    $p = trim((string)parse_url($sub, PHP_URL_PATH), '/');
    return $p === '' ? '' : basename($p);
}
function norm_user(array $u, array $own, ?string $pid = null): array {
    $exp = $u['expire'] ?? null;
    if (is_numeric($exp)) $exp = (int)$exp > 0 ? gmdate('c', (int)$exp) : null;
    $name = (string)$u['username'];
    $panel = $pid ?? (string)($u['panel_id'] ?? default_panel_id());
    $pName = panels_map()[$panel]['name'] ?? $panel;
    $k = acct_key($panel, $name);
    return [
        'panel_id' => $panel, 'panel_name' => $pName,
        'username' => $name, 'status' => $u['status'] ?? '', 'used' => (int)($u['used_traffic'] ?? 0),
        'limit' => (int)($u['data_limit'] ?? 0), 'expire' => $exp ?: null,
        'note' => $u['note'] ?? '', 'online_at' => $u['online_at'] ?? null,
        'created_at' => $u['created_at'] ?? null, 'hwid_count' => $u['hwid_count'] ?? null,
        'owner' => $own[$k] ?? ($own[$name] ?? null),
    ];
}
function fetch_panel_users(string $pid, bool $refresh = false, bool $strict = true): ?array {
    static $panelCache = [];
    if (!$refresh && isset($panelCache[$pid])) return $panelCache[$pid];
    $cacheFile = 'users-v8-' . $pid . '.json';
    $cached = $refresh ? null : read_cache($cacheFile, 25);
    if ($cached !== null) {
        foreach ($cached as &$item) $item['panel_id'] = $pid;
        unset($item);
        return $panelCache[$pid] = $cached;
    }
    $cfg = panel_cfg($pid);
    $all = []; $off = 0; $lim = 200; $seenPages = [];
    $keys = array_flip(['id','username','status','used_traffic','data_limit','expire','note','online_at','created_at','hwid_count']);
    while (true) {
        [$c, $d] = $strict ? [200, pg_ok('GET', "/api/users?offset=$off&limit=$lim", null, $pid)] : pg_try('GET', "/api/users?offset=$off&limit=$lim", null, $pid);
        if ($c < 200 || $c >= 300 || !isset($d['users']) || !is_array($d['users'])) {
            $errMsg = $cfg['name'] . ': ' . (is_string($d['detail'] ?? null) ? $d['detail'] : 'پاسخ فهرست اکانت نامعتبر است');
            if ($strict) fail($errMsg, 502);
            $GLOBALS['PANEL_ERRORS'][$pid] = $errMsg;
            return null;
        }
        $batch = $d['users'];
        if ($batch) {
            $page = hash('sha256', serialize(array_column($batch, 'username')));
            if (isset($seenPages[$page])) {
                if ($strict) fail($cfg['name'] . ': پنل مادر یک صفحه تکراری برگرداند.', 502);
                $GLOBALS['PANEL_ERRORS'][$pid] = $cfg['name'] . ': صفحه تکراری از پنل مادر';
                return null;
            }
            $seenPages[$page] = true;
        }
        foreach ($batch as $u) {
            $clean = array_intersect_key($u, $keys);
            $clean['panel_id'] = $pid;
            $all[$u['username']] = $clean;
        }
        $off += count($batch);
        if (!$batch || (isset($d['total']) ? $off >= (int)$d['total'] : count($batch) < $lim)) break;
    }
    if (!empty($d['total']) && $off < (int)$d['total']) {
        if ($strict) fail('فهرست اکانت‌های «' . $cfg['name'] . '» کامل دریافت نشد.', 502);
        $GLOBALS['PANEL_ERRORS'][$pid] = 'فهرست اکانت‌های «' . $cfg['name'] . '» کامل دریافت نشد.';
        return null;
    }
    $all = array_values($all);
    write_cache($cacheFile, $all);
    return $panelCache[$pid] = $all;
}
function fetch_all_users(bool $refresh = false, ?string $filterPanel = null): array {
    $fp = valid_panel_id($filterPanel ?? 'all', true);
    if ($fp !== 'all') {
        return fetch_panel_users($fp, $refresh, true) ?? [];
    }
    $pids = array_keys(panels_map());
    if (count($pids) === 1) {
        return fetch_panel_users($pids[0], $refresh, true) ?? [];
    }
    $merged = [];
    $okCount = 0;
    foreach ($pids as $pid) {
        $part = fetch_panel_users($pid, $refresh, false);
        if ($part !== null) {
            $okCount++;
            foreach ($part as $u) $merged[] = $u;
        }
    }
    if ($okCount === 0 && !empty($GLOBALS['PANEL_ERRORS'])) {
        fail(implode(' | ', array_values($GLOBALS['PANEL_ERRORS'])), 502);
    }
    return $merged;
}
function exp_ts($e): ?int {
    if ($e === null || $e === '' || $e === 0) return null;
    if (is_numeric($e)) return (int)$e > 0 ? (int)$e : null;
    $t = strtotime((string)$e); return $t ?: null;
}

/* ───────────── auth ───────────── */
function me(): ?array {
    $m = $_SESSION['me'] ?? null;
    if (($m['role'] ?? '') === 'owner') {
        if (hash_equals(owner_session_version(), (string)($m['version'] ?? ''))) return $m;
        unset($_SESSION['me'], $_SESSION['csrf']);
        return null;
    }
    if (($m['role'] ?? '') !== 'reseller') return $m;
    $q = db()->prepare('SELECT active, archived, session_version FROM resellers WHERE id=?');
    $q->execute([$m['id']]);
    $r = $q->fetch();
    if (!$r || !$r['active'] || $r['archived'] || (int)$r['session_version'] !== ($m['version'] ?? -1)) {
        unset($_SESSION['me'], $_SESSION['csrf']);
        return null;
    }
    return $m;
}
function need_login(): array { $m = me(); if (!$m) fail('نیاز به ورود', 401); return $m; }
function need_owner(): array { $m = need_login(); if ($m['role'] !== 'owner') fail('دسترسی ندارید', 403); return $m; }
function csrf_check(): void {
    $t = $_SERVER['HTTP_X_CSRF'] ?? '';
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $t)) fail('CSRF', 403);
}
function actor(array $m): string { return $m['role'] === 'owner' ? 'مدیر' : ('همکار ' . $m['username']); }

function throttle(string $key = '', int $max = 6): void {
    $p = db(); $p->prepare('DELETE FROM attempts WHERE ts < ?')->execute([time() - 900]);
    $s = $p->prepare('SELECT COUNT(*) c FROM attempts WHERE ip=?'); $s->execute([$key . ip()]);
    if ((int)$s->fetch()['c'] >= $max) fail('تلاش بیش از حد. ۱۵ دقیقه بعد دوباره امتحان کنید.', 429);
}
function owner_pass_ok(string $pw): bool {
    global $CFG;
    if (!empty($CFG['owner_password_hash'])) return password_verify($pw, $CFG['owner_password_hash']);
    return ($CFG['owner_password'] ?? '') !== '' && hash_equals($CFG['owner_password'], $pw);
}

/* ───────────── reseller & panel scoping ───────────── */
function resolve_account_panel(string $user, mixed $pid = null, ?array $m = null): string {
    if ($pid !== null && $pid !== '' && $pid !== 'all') return valid_panel_id($pid);
    if ($user !== '') {
        if ($m && ($m['role'] ?? '') === 'reseller') {
            $q = db()->prepare('SELECT panel_id FROM accounts WHERE username=? AND reseller_id=? ORDER BY created DESC LIMIT 1');
            $q->execute([$user, (int)$m['id']]);
        } else {
            $q = db()->prepare('SELECT panel_id FROM accounts WHERE username=? ORDER BY created DESC LIMIT 1');
            $q->execute([$user]);
        }
        $found = $q->fetchColumn();
        if (is_string($found) && isset(panels_map()[$found])) return $found;
    }
    return default_panel_id();
}
function own_ids(?int $rid = null, ?string $filterPanel = null): array {
    $conds = []; $args = [];
    if ($rid) { $conds[] = 'reseller_id=?'; $args[] = $rid; }
    if ($filterPanel !== null && $filterPanel !== '' && $filterPanel !== 'all') {
        $conds[] = 'panel_id=?'; $args[] = valid_panel_id($filterPanel);
    }
    $where = $conds ? (' WHERE ' . implode(' AND ', $conds)) : '';
    $p = db()->prepare('SELECT panel_id, username, reseller_id FROM accounts' . $where);
    $p->execute($args);
    $m = [];
    foreach ($p->fetchAll() as $r) $m[acct_key((string)$r['panel_id'], (string)$r['username'])] = (int)$r['reseller_id'];
    return $m;
}
function own_map(?int $rid = null, ?string $filterPanel = null): array {
    $conds = []; $args = [];
    if ($rid) { $conds[] = 'a.reseller_id=?'; $args[] = $rid; }
    if ($filterPanel !== null && $filterPanel !== '' && $filterPanel !== 'all') {
        $conds[] = 'a.panel_id=?'; $args[] = valid_panel_id($filterPanel);
    }
    $where = $conds ? (' WHERE ' . implode(' AND ', $conds)) : '';
    $p = db()->prepare('SELECT a.panel_id, a.username, r.username AS rname FROM accounts a JOIN resellers r ON r.id=a.reseller_id' . $where);
    $p->execute($args);
    $m = [];
    foreach ($p->fetchAll() as $r) $m[acct_key((string)$r['panel_id'], (string)$r['username'])] = $r['rname'];
    return $m;
}
function reseller_row(int $id): array {
    $p = db()->prepare('SELECT * FROM resellers WHERE id=?'); $p->execute([$id]);
    $r = $p->fetch(); if (!$r) fail('همکار یافت نشد', 404); return $r;
}
function assert_access(array $m, string $user, ?string $pid = null): void {
    $panel = valid_panel_id($pid);
    if ($m['role'] === 'owner') return;
    require_permission($m,'accounts');
    $p = db()->prepare('SELECT remote_id,created FROM accounts WHERE panel_id=? AND username=? AND reseller_id=?');
    $p->execute([$panel, $user, $m['id']]);
    $row=$p->fetch();
    if (!$row) fail('این کاربر متعلق به شما نیست', 403);
    $remote=checked_remote($user, $panel);
    if (!account_identity_matches($row,$remote)) fail('شناسه اکانت با تخصیص قبلی یکسان نیست. مدیر باید مالکیت را بررسی کند.',409);
    if (!(int)$row['remote_id']) {
        db()->prepare('UPDATE accounts SET remote_id=? WHERE panel_id=? AND username=? AND reseller_id=? AND remote_id=0')
           ->execute([(int)$remote['id'],$panel,$user,$m['id']]);
    }
}
function acct_rid(string $user, ?string $pid = null): int {
    $panel = valid_panel_id($pid);
    $p = db()->prepare('SELECT reseller_id FROM accounts WHERE panel_id=? AND username=?'); $p->execute([$panel, $user]);
    $r = $p->fetch(); return $r ? (int)$r['reseller_id'] : 0;
}
function ubase(string $u): string { return '/api/user/' . rawurlencode($u); }
function gb2b($gb): int { return (int)round(((float)$gb) * 1073741824); }
function public_brand(array $r): array {
    return ['name' => $r['brand_name'] !== '' ? $r['brand_name'] : ($r['name'] !== '' ? $r['name'] : $r['username']),
        'logo' => $r['brand_logo'], 'color' => $r['brand_color'] ?: '#00d2e6', 'support' => $r['support'], 'slug' => $r['username']];
}
function clean_brand(array $in): array {
    $color = (string)($in['brand_color'] ?? '#00d2e6');
    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) $color = '#00d2e6';
    $logo = trim((string)($in['brand_logo'] ?? ''));
    if ($logo !== '' && !preg_match('#^https?://[^\s"\'<>]+$#i', $logo)) fail('آدرس لوگو باید با http یا https شروع شود');
    $sup = trim((string)($in['support'] ?? ''));
    if ($sup !== '' && !preg_match('#^(https?://|tg://|mailto:)[^\s"\'<>]+$#i', $sup) && !preg_match('/^@?[A-Za-z0-9_]{4,32}$/', $sup))
        fail('پشتیبانی: لینک یا آیدی تلگرام معتبر وارد کنید');
    return [mb_substr(trim((string)($in['brand_name'] ?? '')), 0, 40), $logo, $color, $sup];
}

/* ───────────── snapshots (usage history) ───────────── */
function backup_dir(): string {
    $dir = data_dir() . '/backup';
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    if (!is_file("$dir/.htaccess")) @file_put_contents("$dir/.htaccess", "Require all denied\n");
    return $dir;
}
function backup_copy(string $file): void {
    try {
        db()->exec('VACUUM INTO ' . db()->quote($file));
    } catch (Throwable) {
        $src = data_dir() . '/panel_db.sqlite';
        if (!@copy($src, $file)) throw new RuntimeException('ساخت فایل پشتیبان ممکن نشد.');
    }
    @chmod($file, 0600);
    $verify=new PDO('sqlite:'.$file);
    if ($verify->query('PRAGMA quick_check')->fetchColumn()!=='ok') throw new RuntimeException('پشتیبان سالم نیست.');
}

function backup_run(): void {
    $src = data_dir() . '/panel_db.sqlite';
    if (!is_file($src)) return;
    $dir = backup_dir();
    $f = $dir . '/panel-' . gmdate('Y-m-d') . '.sqlite';
    if (!is_file($f)) {
        $temp = $dir . '/backup-' . bin2hex(random_bytes(6)) . '.sqlite';
        try {
            backup_copy($temp);
            if (!@rename($temp, $f)) @copy($temp, $f);
        } catch (Throwable) {
            // Non-fatal on shared hosting
        } finally {
            if (is_file($temp)) @unlink($temp);
        }
    }
    $all = glob($dir . '/panel-*.sqlite') ?: [];
    sort($all);
    foreach (array_slice($all, 0, max(0, count($all) - 14)) as $old) @unlink($old);
}
function snap_run(bool $force = false): int {
    $p = db(); $now = time();
    $stampFile = data_dir() . '/snap.stamp';
    if (!$force && (@filemtime($stampFile) ?: 0) > $now - 1800) return 0;
    $guard = @fopen(data_dir() . '/snapshot.lock', 'c');
    $locked = ($guard && function_exists('flock')) ? @flock($guard, LOCK_EX | LOCK_NB) : true;
    if ($guard && function_exists('flock') && !$locked) { @fclose($guard); return 0; }
    try {
        $last = (int)$p->query('SELECT COALESCE(MAX(ts),0) t FROM snapshots')->fetch()['t'];
        if (!$force) {
            if ($now - $last < 1800) { @file_put_contents($stampFile, (string)$last); return 0; }
            if ($now - (int)(setting('snap_try') ?? 0) < 300) return 0;
        }
        @file_put_contents($stampFile, (string)$now);
        $assigned = [];
        foreach ($p->query('SELECT panel_id,username,reseller_id,remote_id,created FROM accounts')->fetchAll() as $row) {
            $assigned[acct_key((string)$row['panel_id'], (string)$row['username'])] = $row;
        }
        if (!$assigned) return 0;
        setting('snap_try', (string)$now);
        $n = 0;
        $users = fetch_all_users();
        $p->beginTransaction();
        try {
            $st = $p->prepare('INSERT INTO snapshots(ts,username,reseller_id,used,panel_id) VALUES(?,?,?,?,?)');
            foreach ($users as $u) {
                $pid = (string)($u['panel_id'] ?? default_panel_id());
                $local = $assigned[acct_key($pid, $u['username'])] ?? null;
                if (!$local || !account_identity_matches($local, $u)) continue;
                $st->execute([$now, $u['username'], $local['reseller_id'], (int)($u['used_traffic'] ?? 0), $pid]);
                $n++;
            }
            $p->prepare('DELETE FROM snapshots WHERE ts < ?')->execute([$now - 120 * 86400]);
            $p->commit();
        } catch (Throwable $e) {
            if ($p->inTransaction()) $p->rollBack();
            throw $e;
        }
        setting('snap_try', '0');
        backup_run();
        return $n;
    } finally {
        if ($guard) {
            if ($locked && function_exists('flock')) @flock($guard, LOCK_UN);
            @fclose($guard);
        }
    }
}

/* ───────────── reseller analytics ───────────── */
function reseller_detail(int $rid, int $days, ?string $filterPanel = null): array {
    $days = max(1, min(90, $days));
    $fp = valid_panel_id($filterPanel ?? 'all', true);
    $r = reseller_row($rid); $p = db(); $now = time();
    $zone = new DateTimeZone('Asia/Tehran');
    $firstDay = (new DateTimeImmutable('today', $zone))->modify('-' . ($days - 1) . ' days');
    $since = $firstDay->getTimestamp();
    $offset = $firstDay->getOffset();
    $names = owned_rows($rid, $fp);
    $users = [];
    foreach (fetch_all_users(false, $fp) as $u) {
        $pid = (string)($u['panel_id'] ?? default_panel_id());
        $k = acct_key($pid, $u['username']);
        if (isset($names[$k]) && listed_account_status($names[$k], $u)==='verified') $users[$k] = $u;
    }

    $live = ['total' => 0, 'active' => 0, 'limited' => 0, 'expired' => 0, 'disabled' => 0, 'on_hold' => 0,
        'exp3' => 0, 'exp7' => 0, 'near_limit' => 0, 'sold_bytes' => 0, 'used_bytes' => 0, 'missing' => max(0, count($names) - count($users))];
    $list = [];
    $pm = panels_map();
    foreach ($users as $k => $u) {
        $n = (string)$u['username'];
        $pid = (string)($u['panel_id'] ?? default_panel_id());
        $live['total']++; $st = $u['status'] ?? '';
        if (isset($live[$st])) $live[$st]++;
        $used = (int)($u['used_traffic'] ?? 0); $lim = (int)($u['data_limit'] ?? 0);
        $live['used_bytes'] += $used; $live['sold_bytes'] += max(0, $lim);
        $e = exp_ts($u['expire'] ?? null);
        if ($st === 'active') {
            if ($e && $e > $now && $e <= $now + 3 * 86400) $live['exp3']++;
            if ($e && $e > $now && $e <= $now + 7 * 86400) $live['exp7']++;
            if ($lim > 0 && $used / $lim >= 0.9) $live['near_limit']++;
        }
        $list[$k] = ['panel_id' => $pid, 'panel_name' => $pm[$pid]['name'] ?? $pid, 'username' => $n, 'status' => $st, 'used' => $used, 'limit' => $lim, 'expire' => $e ? gmdate('c', $e) : null, 'period_used' => 0];
    }

    $pClause = $fp !== 'all' ? ' AND panel_id=' . $p->quote($fp) : '';
    $sn = $p->prepare("SELECT ts, panel_id, username, used FROM snapshots WHERE reseller_id=? AND ts>=?{$pClause} ORDER BY panel_id, username, ts");
    $sn->execute([$rid, $since - 86400]);
    $prev = []; $usageDay = []; $hasSnap = false;
    foreach ($sn->fetchAll() as $row) {
        $hasSnap = true;
        $k = acct_key((string)($row['panel_id'] ?? default_panel_id()), (string)$row['username']);
        $t1 = (int)$row['ts']; $cur = (int)$row['used'];
        if (isset($prev[$k])) {
            [$t0, $pu] = $prev[$k];
            $d = $cur >= $pu ? $cur - $pu : $cur;
            $span = max(1, $t1 - $t0);
            for ($tt = $t0, $guard = 0; $tt < $t1 && $guard < 400; $guard++) {
                $dayEnd = min($t1, (intdiv($tt + $offset, 86400) + 1) * 86400 - $offset);
                $part = $d * ($dayEnd - $tt) / $span;
                $day = gmdate('Y-m-d', $tt + $offset);
                $usageDay[$day] = ($usageDay[$day] ?? 0) + $part;
                $overlap = max(0, $dayEnd - max($tt, $since));
                if ($overlap > 0 && isset($list[$k])) $list[$k]['period_used'] += (int)round($d * $overlap / $span);
                $tt = $dayEnd;
            }
        }
        $prev[$k] = [$t1, $cur];
    }

    $ev = fn(string $sql, array $a) => (function () use ($p, $sql, $a) { $s = $p->prepare($sql); $s->execute($a); return $s->fetchAll(); })();
    $c = $ev("SELECT COUNT(*) n, COALESCE(SUM(gb),0) g, COALESCE(SUM(amount),0) a FROM events WHERE reseller_id=? AND type='create' AND ts>=?{$pClause}", [$rid, $since])[0];
    $ad = $ev("SELECT COUNT(*) n, COALESCE(SUM(gb),0) g, COALESCE(SUM(amount),0) a FROM events WHERE reseller_id=? AND type IN ('add_gb','replace_volume') AND ts>=?{$pClause}", [$rid, $since])[0];
    $rn = $ev("SELECT COUNT(*) n, COALESCE(SUM(days),0) d, COALESCE(SUM(gb),0) g, COALESCE(SUM(amount),0) a FROM events WHERE reseller_id=? AND type='renew' AND ts>=?{$pClause}", [$rid, $since])[0];
    $tiers = $ev("SELECT gb, COUNT(*) n FROM events WHERE reseller_id=? AND type='create' AND ts>=?{$pClause} GROUP BY gb ORDER BY n DESC", [$rid, $since]);
    $durs = $ev("SELECT days, COUNT(*) n FROM events WHERE reseller_id=? AND type='create' AND ts>=? AND days>0{$pClause} GROUP BY days ORDER BY n DESC", [$rid, $since]);
    $deleted = (int)$ev("SELECT COUNT(*) n FROM events WHERE reseller_id=? AND type='delete' AND ts>=?{$pClause}", [$rid, $since])[0]['n'];
    $dayRows = $ev("SELECT strftime('%Y-%m-%d', ts+?, 'unixepoch') d,
        SUM(CASE WHEN type='create' THEN 1 ELSE 0 END) n,
        SUM(CASE WHEN type='renew' THEN 1 ELSE 0 END) renewals,
        SUM(gb) g, SUM(amount) amount
        FROM events WHERE reseller_id=? AND type IN ('create','add_gb','renew','replace_volume') AND ts>=?{$pClause} GROUP BY d", [$offset, $rid, $since]);
    $dm = array_column($dayRows, null, 'd');
    $daily = []; $usageSeries = [];
    for ($i = 0; $i < $days; $i++) {
        $d = $firstDay->modify("+$i days")->format('Y-m-d');
        $daily[] = ['d' => $d, 'n' => (int)($dm[$d]['n'] ?? 0), 'gb' => round((float)($dm[$d]['g'] ?? 0), 2),
            'renewals' => (int)($dm[$d]['renewals'] ?? 0), 'amount' => (int)($dm[$d]['amount'] ?? 0)];
        $usageSeries[] = ['d' => $d, 'bytes' => (int)($usageDay[$d] ?? 0)];
    }

    $act = array_values(array_filter($list, fn($x) => $x['status'] !== 'disabled'));
    $key = $hasSnap ? 'period_used' : 'used';
    usort($act, fn($a, $b) => $b[$key] <=> $a[$key]);
    $top = array_slice($act, 0, 5);
    $low = array_slice(array_reverse($act), 0, 5);

    // Finance is unified across all panels for the reseller
    $ch = (int)$p->query("SELECT COALESCE(SUM(amount),0) s FROM events WHERE reseller_id=$rid")->fetch()['s'];
    $pay = (int)$p->query("SELECT COALESCE(SUM(amount),0) s FROM payments WHERE reseller_id=$rid")->fetch()['s'];
    $pl = $ev('SELECT id, ts, amount, note FROM payments WHERE reseller_id=? ORDER BY id DESC LIMIT 20', [$rid]);

    $lastLogin = $ev("SELECT MAX(ts) t FROM logs WHERE actor=? AND action='ورود'", ['همکار ' . $r['username']])[0]['t'];
    $lastAct = $ev('SELECT MAX(ts) t FROM logs WHERE actor=?', ['همکار ' . $r['username']])[0]['t'];

    $pPrices = reseller_panel_prices($r);
    return [
        'reseller' => ['id' => (int)$r['id'], 'username' => $r['username'], 'name' => $r['name'], 'price_gb' => (int)$r['price_gb'],
            'panel_prices' => $pPrices,
            'max_users' => (int)$r['max_users'], 'max_gb' => (int)$r['max_gb'], 'active' => (int)$r['active'], 'archived' => (int)$r['archived'], 'due_at'=>(int)$r['due_at'], 'volume_mode'=>$r['volume_mode']] + public_brand($r),
        'days' => $days, 'live' => $live, 'has_history' => $hasSnap,
        'sales' => ['created' => (int)$c['n'], 'created_gb' => round((float)$c['g'], 2), 'amount' => (int)$c['a'] + (int)$ad['a'] + (int)$rn['a'],
            'added_n' => (int)$ad['n'], 'added_gb' => round((float)$ad['g'] + (float)$rn['g'], 2), 'renewals' => (int)$rn['n'], 'renew_days' => (int)$rn['d'],
            'deleted' => $deleted, 'tiers' => $tiers, 'durations' => $durs, 'daily' => $daily],
        'usage_daily' => $usageSeries, 'top' => $top, 'low' => $low,
        'finance' => ['price_gb' => (int)$r['price_gb'], 'panel_prices' => $pPrices, 'charges' => $ch, 'payments' => $pay, 'balance' => $ch - $pay, 'list' => $pl, 'volume_available'=>volume_available($rid)],
        'activity' => ['last_login' => $lastLogin ? (int)$lastLogin : null, 'last_action' => $lastAct ? (int)$lastAct : null],
        'panel_warnings' => $GLOBALS['PANEL_ERRORS'] ?? [],
    ];
}

function overview_rows(int $days, ?string $filterPanel = null): array {
    $rows = [];
    foreach (db()->query('SELECT id FROM resellers ORDER BY id')->fetchAll() as $x) {
        $d = reseller_detail((int)$x['id'], $days, $filterPanel);
        $rows[] = ['id' => $d['reseller']['id'], 'username' => $d['reseller']['username'], 'name' => $d['reseller']['name'],
            'active' => $d['reseller']['active'], 'price_gb' => $d['reseller']['price_gb'], 'panel_prices' => $d['reseller']['panel_prices'], 'live' => $d['live'],
            'sold_gb' => $d['sales']['created_gb'] + $d['sales']['added_gb'], 'created' => $d['sales']['created'],
            'renewals' => $d['sales']['renewals'], 'amount' => $d['sales']['amount'], 'balance' => $d['finance']['balance'],
            'last_action' => $d['activity']['last_action']];
    }
    return $rows;
}

function schedule_snapshot(): void {
    static $scheduled = false;
    if ($scheduled) return;
    $stamp = data_dir() . '/snap.stamp';
    if ((@filemtime($stamp) ?: 0) > time() - 1800) return;
    $scheduled = true;
    register_shutdown_function(function (): void {
        $GLOBALS['QUIET'] = true;
        try {
            if (function_exists('ignore_user_abort')) @ignore_user_abort(true);
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
            snap_run();
        } catch (Throwable $e) {
            error_log('rpanel: snapshot failed - ' . $e->getMessage());
        }
    });
}

/* ───────────── public endpoints ───────────── */
if (isset($_GET['cron'])) {
    $key = setting('cron_key');
    if (!$key) { $key = bin2hex(random_bytes(12)); setting('cron_key', $key); }
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: text/plain; charset=utf-8');
    if (!hash_equals($key, (string)$_GET['cron'])) { http_response_code(403); exit('forbidden'); }
    try { $errors = stock_sync(); $n = snap_run(true); if ($errors) http_response_code(503); echo "ok $n stock_errors=$errors"; } catch (Throwable $e) { http_response_code(500); echo 'error'; }
    exit;
}

if (isset($_GET['sub'])) { // branded customer page across all configured panels
    $token = preg_replace('/[^A-Za-z0-9._~-]/', '', (string)$_GET['sub']);
    header('Cache-Control: private, no-store');
    session_write_close();
    throttle('sub:', 30);
    $found = null;
    $foundPid = null;
    $lastCode = 404;
    $anyTempErr = false;

    if ($token !== '' && strlen($token) >= 8) {
        $pm = panels_map();
        $tryOrder = array_keys($pm);
        $hint = (string)($_GET['p'] ?? '');
        if ($hint !== '' && isset($pm[$hint])) {
            array_unshift($tryOrder, $hint);
        } else {
            $q = db()->prepare('SELECT panel_id FROM sub_tokens WHERE token=?');
            $q->execute([$token]);
            $cachedPid = $q->fetchColumn();
            if (is_string($cachedPid) && isset($pm[$cachedPid])) array_unshift($tryOrder, $cachedPid);
        }
        $tryOrder = array_values(array_unique($tryOrder));

        foreach ($tryOrder as $pid) {
            for ($try = 0; $try < 2; $try++) {
                [$c, $d] = pg_raw('GET', '/sub/' . rawurlencode($token) . '/info', null, null, false, $pid);
                $lastCode = $c;
                if ($c === 200 && !empty($d['username'])) {
                    $found = $d;
                    $found['subscription_url'] = '/sub/' . $token;
                    $foundPid = $pid;
                    break 2;
                }
                if ($c >= 400 && $c < 500) break;
                $anyTempErr = true;
            }
        }
    }
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: text/html; charset=utf-8');
    header('X-Frame-Options: DENY'); header('Referrer-Policy: no-referrer'); header('X-Robots-Tag: noindex');
    if (!$found || !$foundPid) {
        $temporary = $anyTempErr || $lastCode === 0 || $lastCode >= 500;
        if (!$temporary) db()->prepare('INSERT INTO attempts(ip,ts) VALUES(?,?)')->execute(['sub:' . ip(), time()]);
        http_response_code($temporary ? 503 : 404);
        $SUB = null; $BRAND_ARR = ['name' => (string)($CFG['brand'] ?? ''), 'logo' => '', 'color' => '#00d2e6', 'support' => ''];
    } else {
        db()->prepare('INSERT OR REPLACE INTO sub_tokens(token,username,ts,panel_id) VALUES(?,?,?,?)')
            ->execute([$token, (string)$found['username'], time(), $foundPid]);
        $rid = acct_rid((string)$found['username'], $foundPid);
        $BRAND_ARR = ['name' => (string)($CFG['brand'] ?? ''), 'logo' => '', 'color' => '#00d2e6', 'support' => ''];
        if ($rid) $BRAND_ARR = public_brand(reseller_row($rid));
        $SUB = norm_user($found, [], $foundPid) + ['sub' => sub_url($found, $foundPid)];
    }
    require __DIR__ . '/sub.php';
    exit;
}

/* ───────────── Reseller REST API ───────────── */
if (isset($_GET['rapi'])) {
    handle_reseller_api();
    exit;
}

/* ───────────── API ───────────── */
if (isset($_GET['api'])) {
    $act = (string)$_GET['api'];
    header('Cache-Control: no-store');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail('روش درخواست مجاز نیست.', 405);
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in)) fail('بدنه درخواست نامعتبر است.');

    if ($act === 'brand') ok(['brand'=>null]);
    if ($act === 'login') {
        throttle();
        $u = trim((string)($in['username'] ?? '')); $pw = (string)($in['password'] ?? '');
        $good = null;
        if ($CFG['owner_user'] !== '' && hash_equals($CFG['owner_user'], $u) && owner_pass_ok($pw)) {
            $good = ['role' => 'owner', 'username' => $u, 'id' => 0, 'version' => owner_session_version()];
        } else {
            $p = db()->prepare('SELECT * FROM resellers WHERE username=?'); $p->execute([$u]);
            $r = $p->fetch();
            if ($r && (int)$r['active'] === 1 && !(int)$r['archived'] && password_verify($pw, $r['pass_hash']))
                $good = ['role' => 'reseller', 'username' => $r['username'], 'id' => (int)$r['id'], 'version' => (int)$r['session_version']];
        }
        if (!$good) {
            db()->prepare('INSERT INTO attempts(ip,ts) VALUES(?,?)')->execute([ip(), time()]);
            logAct('ناشناس', 'ورود ناموفق', "نام کاربری: $u");
            fail('نام کاربری یا رمز اشتباه است', 401);
        }
        session_regenerate_id(true);
        $_SESSION['me'] = $good; $_SESSION['csrf'] = bin2hex(random_bytes(16));
        logAct(actor($good), 'ورود');
        ok([
            'csrf' => $_SESSION['csrf'],
            'me' => session_identity($good),
            'brand' => $CFG['brand'] ?? '',
            'rb' => $good['role'] === 'reseller' ? session_brand($good) : null,
            'panels' => public_panels($good),
            'default_panel' => default_panel_id(),
            'broadcast' => broadcast_info(),
            'payment_card' => payment_card_info(),
            'trial_cfg' => trial_config(),
            'open_tickets' => open_tickets_count($good),
        ]);
    }
    if ($act === 'session') {
        $m = me();
        ok([
            'me' => $m ? session_identity($m) : null,
            'csrf' => $_SESSION['csrf'] ?? null,
            'brand' => $m ? ($CFG['brand'] ?? '') : '',
            'rb' => ($m && $m['role'] === 'reseller') ? session_brand($m) : null,
            'panels' => $m ? public_panels($m) : [],
            'default_panel' => default_panel_id(),
            'broadcast' => $m ? broadcast_info() : ['text' => '', 'type' => 'info'],
            'payment_card' => $m ? payment_card_info() : ['number' => '', 'holder' => '', 'bank' => ''],
            'trial_cfg' => $m ? trial_config() : ['gb' => 1, 'hours' => 24],
            'open_tickets' => $m ? open_tickets_count($m) : 0,
        ]);
    }

    $m = need_login(); csrf_check();
    $A = actor($m);
    if ($act !== 'logout') session_write_close();
    if ($act==='retry_topup') {
        need_owner();
        lock_changes();
        $retry=checked_topup(valid_int($in['id']??0,1,PHP_INT_MAX,'شماره درخواست'),true);
        if ((int)($in['amount']??0)!==$retry['amount']) fail('مبلغ درخواست تغییر کرده است.',409);
        $in=$retry;
        $act='user_edit';
    }
    if ($act==='sale_quote') {
        $action=$in['operation']??'';
        if (!in_array($action,SALES_ACTIONS,true) || !is_array($in['payload']??null)) fail('پیش‌نمایش نامعتبر است.');
        $act=$action;$in=$in['payload'];$GLOBALS['sale_quote_mode']=true;
    }
    if ($act==='approval_execute') {
        if ($m['role']!=='reseller') fail('درخواست تأییدشده از حساب همان همکار اجرا می‌شود.',403);
        lock_changes();
        if (!me()) fail('نیاز به ورود',401);
        $id=valid_int($in['id']??0,1,PHP_INT_MAX,'درخواست');
        $q=db()->prepare('SELECT * FROM sale_requests WHERE id=? AND reseller_id=?');$q->execute([$id,$m['id']]);
        $req=$q->fetch();
        if ($req&&$req['status']==='done') ok(['executed'=>true]);
        if (!$req||$req['status']!=='approved'||(int)$req['reviewed']<time()-86400||!in_array($req['action'],SALES_ACTIONS,true)) {
            fail('درخواست تأییدشده معتبر پیدا نشد.',409);
        }
        $GLOBALS['sale_approved']=$req;
        $act=$req['action'];$in=json_decode($req['payload'],true);
        if (!is_array($in)) fail('داده درخواست نامعتبر است.',409);
        if (empty($in['panel_id']) && !empty($req['panel_id'])) $in['panel_id'] = $req['panel_id'];
    }
    if (empty($GLOBALS['sale_quote_mode']) && in_array($act, ['user_create','user_trial_create','user_migrate','user_contact_save','customer_sale_save','user_edit','book_missing_topup','sale_dispute','user_reset','user_revoke','user_delete','user_assign','reseller_save','reseller_delete','reseller_api_key','brand_save','user_renew','receipt_submit','receipt_review','payment_add','plan_save','plan_delete','sync_resolve','audit_ack','audit_book','control_save','control_switch','approval_review','control_customer_batch','device_policy_save','broadcast_save','payment_card_save','ticket_create','ticket_reply','panel_save','panel_delete','stock_add','stock_settings','backup_restore'], true)) {
        lock_changes();
        if ($m['role'] === 'reseller' && !me()) fail('نیاز به ورود', 401);
    }
    if (in_array($act, ['user_edit','user_reset','user_delete','user_assign'], true)) {
        $target = (string)($in['username'] ?? '');
        $tPid = resolve_account_panel($target, $in['panel_id'] ?? null, $m);
        $in['panel_id'] = $tPid;
        if ($target !== '') assert_access($m,$target,$tPid);
        check_pending_renewal($target,$tPid);
    }
    if (in_array($act, ['dashboard','stats','overview','reseller_detail','users','report'], true)) schedule_snapshot();

    require __DIR__ . '/policy-actions.php';
    require __DIR__ . '/business-actions.php';
    require __DIR__ . '/pro-actions.php';
    switch ($act) {
    case 'logout':
        session_destroy(); ok();

    case 'groups': {
        $fp = valid_panel_id($in['panel_id'] ?? 'all', true);
        $allPanels = panels_map();
        $rRow = $m['role'] !== 'owner' ? reseller_row((int)$m['id']) : null;
        $targetPids = $fp !== 'all' ? [$fp] : ($rRow ? reseller_allowed_panels($rRow) : array_keys($allPanels));
        $flat = [];
        $byPanel = [];
        foreach ($targetPids as $pid) {
            $pName = $allPanels[$pid]['name'] ?? $pid;
            $list = read_cache("groups-v8-$pid.json", 45);
            if ($list === null) {
                [$c, $d] = count($targetPids) > 1 ? pg_try('GET', '/api/groups/simple', null, $pid) : [200, pg_ok('GET', '/api/groups/simple', null, $pid)];
                if ($c < 200 || $c >= 300 || !is_array($d)) {
                    $byPanel[$pid] = [];
                    continue;
                }
                $list = $d['groups'] ?? (array_is_list($d) ? $d : []);
                write_cache("groups-v8-$pid.json", $list);
            }
            if ($rRow) {
                $allowed = reseller_allowed_groups($rRow, $pid);
                $list = array_values(array_filter($list, fn($g) => in_array((int)($g['id'] ?? 0), $allowed, true)));
            }
            $enriched = [];
            foreach ($list as $g) {
                $item = ['id' => (int)$g['id'], 'name' => (string)$g['name'], 'panel_id' => $pid, 'panel_name' => $pName];
                $enriched[] = $item;
                $flat[] = $item;
            }
            $byPanel[$pid] = $enriched;
        }
        ok(['groups' => $flat, 'by_panel' => $byPanel]);
    }

    case 'dashboard':
    case 'stats': {
        need_owner();
        $fp = valid_panel_id($in['panel_id'] ?? 'all', true);
        $own = own_ids(null, $fp);
        $users = fetch_all_users(false, $fp);
        $assigned = count(array_filter($users, fn($u) => isset($own[acct_key((string)($u['panel_id'] ?? default_panel_id()), $u['username'])])));
        $n = count($users); $act_ = 0; $used = 0; $exp3 = 0; $exp7 = 0; $limited = 0; $expired = 0; $near = 0; $now = time();
        foreach ($users as $u) {
            $u_ = (int)($u['used_traffic'] ?? 0); $lm = (int)($u['data_limit'] ?? 0); $stt = $u['status'] ?? '';
            $used += $u_;
            if ($stt === 'limited') $limited++;
            if ($stt === 'expired') $expired++;
            if ($stt === 'active') {
                $act_++; $e = exp_ts($u['expire'] ?? null);
                if ($e && $e > $now && $e <= $now + 3 * 86400) $exp3++;
                if ($e && $e > $now && $e <= $now + 7 * 86400) $exp7++;
                if ($lm > 0 && $u_ / $lm >= 0.9) $near++;
            }
        }
        $sysPids = $fp !== 'all' ? [$fp] : array_keys(panels_map());
        $systemsMap = pg_systems_parallel($sysPids);
        $firstSys = reset($systemsMap);
        $debt = (int)db()->query('SELECT COALESCE((SELECT SUM(amount) FROM events),0) - COALESCE((SELECT SUM(amount) FROM payments),0) d')->fetch()['d'];
        $result = ['users' => $n, 'active' => $act_, 'used' => $used, 'exp3' => $exp3, 'exp7' => $exp7, 'limited' => $limited, 'expired' => $expired,
            'near_limit' => $near, 'debt' => $debt,
            'system' => ($firstSys && !empty($firstSys['ok'])) ? $firstSys['system'] : null,
            'systems' => array_values($systemsMap),
            'panel_warnings' => $GLOBALS['PANEL_ERRORS'] ?? [],
            'forecast' => renewal_forecast($users, $fp),
            'stock' => owner_stock_summary(),
            'open_tickets' => open_tickets_count($m),
            'resellers' => (int)db()->query('SELECT COUNT(*) c FROM resellers')->fetch()['c'], 'unassigned' => max(0, $n - $assigned)];
        if ($act === 'dashboard') $result['overview'] = overview_rows((int)($in['days'] ?? 7), $fp);
        ok($result);
    }

    case 'overview': {
        need_owner();
        $days = (int)($in['days'] ?? 7);
        $fp = valid_panel_id($in['panel_id'] ?? 'all', true);
        ok(['rows' => overview_rows($days, $fp), 'days' => $days]);
    }

    case 'reseller_detail': {
        $rid = $m['role'] === 'owner' ? (int)($in['id'] ?? 0) : (int)$m['id'];
        if ($rid <= 0) fail('همکار نامعتبر');
        $fp = valid_panel_id($in['panel_id'] ?? 'all', true);
        $d=reseller_detail($rid,(int)($in['days']??7),$fp);
        if (!has_permission($m,'finance')) {
            $d['finance']=null;
            $d['sales']['amount']=0;
            foreach($d['sales']['daily'] as &$day)$day['amount']=0;
            unset($day);
        }
        if (!has_permission($m,'usage')) {
            foreach(['used_bytes','near_limit'] as $k)$d['live'][$k]=0;
            $d['usage_daily']=[];$d['top']=[];$d['low']=[];$d['has_history']=false;
        }
        ok(['d'=>$d]);
    }

    case 'reseller_preview':
    case 'customer_sale_save': {
        require_permission($m,'accounts');
        require_permission($m,'finance');
        $pid=valid_panel_id($in['panel_id']??null);
        $name=(string)($in['username']??'');
        assert_access($m,$name,$pid);
        $remote=checked_remote($name,$pid);
        $id=valid_int($in['remote_id']??null,1,PHP_INT_MAX,'شناسه حساب');
        if ((int)($remote['id']??0)!==$id) fail('شناسهٔ اکانت تغییر کرده است. پرونده را دوباره باز کنید.',409);
        $sale=customer_sale_input($in);
        if (!$sale) fail('مبلغ و وضعیت پرداخت را وارد کنید.');
        $seller=$m['role']==='owner'?acct_rid($name,$pid):(int)$m['id'];
        $invoiceId=valid_int($in['invoice_id']??0,0,PHP_INT_MAX,'شماره خرید');
        $existing=customer_sale_for($m,$pid,$id);
        if ($existing && $existing['username']!==$name) fail('نام حساب با فروش ثبت‌شده مطابقت ندارد.',409);
        if ($invoiceId) {
            $q=db()->prepare('UPDATE customer_invoices SET price=?,paid=?,updated=? WHERE id=? AND panel_id=? AND remote_id=? AND username=? AND (?=1 OR seller_id=?)');
            $q->execute([$sale['price'],$sale['paid'],time(),$invoiceId,$pid,$id,$name,(int)($m['role']==='owner'),$seller]);
            if (!$q->rowCount()) fail('خرید مورد نظر پیدا نشد یا دسترسی ندارید.',403);
        } else {
            if ($existing) fail('خرید مورد نظر را انتخاب کنید.',409);
            record_customer_invoice($pid,$id,$name,$seller,$sale,'manual');
        }
        logAct($A,'ثبت وضعیت پرداخت مشتری',"$pid · $name · ".$sale['price'].' · '.($sale['paid']?'پرداخت شده':'پرداخت نشده'));
        ok(['customer_sale'=>customer_sale_for($m,$pid,$id)]);
    }

    case 'users': {
        $preview=$act==='reseller_preview';
        $viewer=$m;
        if ($preview) {
            need_owner();
            $rid=valid_int($in['reseller_id']??0,1,PHP_INT_MAX,'همکار');
            $partner=reseller_row($rid);
            $viewer=['role'=>'reseller','id'=>$rid];
            if (!$partner['active'] || $partner['archived']) fail('حساب همکار غیرفعال است.',409);
            if (!has_permission($viewer,'accounts')) fail('مجوز مشاهدهٔ اکانت‌ها برای این همکار غیرفعال است.',403);
        }
        $hidden=[];
        require_permission($m,'accounts');
        $isOwner=$viewer['role']==='owner';
        $fp = valid_panel_id($in['panel_id'] ?? 'all', true);
        $allowed=$isOwner ? array_keys(panels_map()) : reseller_allowed_panels(reseller_row((int)$viewer['id']));
        if (!$isOwner && $fp==='all' && count($allowed)===1) $fp=$allowed[0];
        $own=own_map($isOwner?null:$viewer['id'], $fp);
        $hiddenCount = 0;
        $owned=owned_rows($isOwner?null:(int)$viewer['id'], $fp);
        if (!$isOwner && $fp!=='all' && !in_array($fp,$allowed,true)) fail('این سرور در دسترس شما نیست.',403);
        if (!$isOwner && $fp==='all') {
            $remoteUsers=[];
            foreach ($allowed as $panel) {
                $part=fetch_panel_users($panel,!empty($in['refresh']),false);
                if ($part!==null) $remoteUsers=array_merge($remoteUsers,$part);
            }
        } else {
            $remoteUsers=fetch_all_users(!empty($in['refresh']),$fp);
        }
        $trialKeys=[];
        foreach (db()->query('SELECT panel_id, username FROM accounts WHERE is_trial=1')->fetchAll() as $tr) {
            $trialKeys[acct_key((string)$tr['panel_id'], (string)$tr['username'])] = true;
        }
        $contacts = customer_contacts_map($fp);
        $sales = customer_sales_for($viewer,$fp);
        $rows=[];
        foreach ($remoteUsers as $u) {
            $pid = (string)($u['panel_id'] ?? default_panel_id());
            $k = acct_key($pid, $u['username']);
            if (!$isOwner && !isset($owned[$k])) continue;
            $identity='unassigned';
            if (isset($owned[$k])) {
                $identity=listed_account_status($owned[$k],$u);
                if (!$isOwner && $identity!=='verified') {
                    $hiddenCount++;
                    if ($preview) $hidden[]=['username'=>$u['username'],'panel_id'=>$pid,'reason'=>$identity];
                    continue;
                }
            }
            $item = norm_user($u,$own,$pid) + ($contacts[$k] ?? ['customer_name'=>'','customer_phone'=>'','customer_telegram'=>'']);
            $sale=$sales[acct_key($pid,(string)($u['id']??0))]??null;
            if ($sale && $sale['username']===$u['username']) {
                unset($sale['invoices']);
                $item['customer_sale']=$sale;
            }
            $item['is_trial'] = !empty($trialKeys[$k]);
            if ($isOwner) $item['assignment_status']=$identity;
            $rows[]=$item;
        }
        $trialLeft = null;
        if (!$isOwner) {
            $rNow = reseller_row((int)$viewer['id']);
            $lim = max(0, (int)($rNow['daily_trial_limit'] ?? 3));
            $trialLeft = ['limit' => $lim, 'used' => reseller_trials_today((int)$viewer['id'])];
        }
        if ($preview) {
            $seen=[];
            foreach ($remoteUsers as $u) $seen[acct_key($u['panel_id'],$u['username'])]=true;
            foreach ($owned as $k=>$row) {
                if (!isset($seen[$k])) $hidden[]=['username'=>$row['username'],'panel_id'=>$row['panel_id'],
                    'reason'=>isset($GLOBALS['PANEL_ERRORS'][$row['panel_id']])?'offline':'missing'];
            }
            ok(['users'=>$rows,'hidden'=>$hidden]);
        }
        $balance=null;
        if (has_permission($viewer,'finance')) {
            $balance=$isOwner
                ? (int)db()->query("SELECT COALESCE((SELECT SUM(amount) FROM events),0)-COALESCE((SELECT SUM(amount) FROM payments),0)")->fetchColumn()
                : net_debt((int)$viewer['id']);
        }
        ok(['partner_balance'=>$balance,'users' => $rows, 'identity_warnings'=>$hiddenCount, 'trial_quota' => $trialLeft, 'panel_warnings' => $GLOBALS['PANEL_ERRORS'] ?? []]);
    }

    case 'user_name_check': {
        require_permission($m, 'create');
        $pid = valid_panel_id($in['panel_id'] ?? null);
        $pName = panel_cfg($pid)['name'];
        $name = new_account_name($m, $in['username'] ?? '');
        [$code] = pg('GET', ubase($name), null, $pid);
        if ($code === 200) fail("این نام کاربری قبلاً در «{$pName}» ثبت شده است. یک نام دیگر انتخاب کنید.", 409);
        if ($code !== 404) fail("بررسی نام در «{$pName}» ممکن نشد. هنگام ساخت دوباره بررسی می‌شود.", 502);
        ok(['username' => $name, 'panel_id' => $pid]);
    }

    case 'user_create': {
        require_permission($m,'accounts');
        require_permission($m, 'create');
        actor_sale_check($m,$act);
        $name = new_account_name($m, $in['username'] ?? '');
        $owner = $m['role'] === 'owner';
        $pid = valid_panel_id($in['panel_id'] ?? null);
        $planId = (int)($in['plan_id'] ?? 0);
        if ($planId > 0) {
            $q = db()->prepare('SELECT * FROM offer_plans WHERE id=?');
            $q->execute([$planId]); $plan = $q->fetch();
            if (!$plan || (!$owner && !$plan['published'])) fail('این پلن در دسترس نیست.', 403);
            $pid = valid_panel_id($plan['panel_id'] ?? null);
            $in['panel_id'] = $pid;
            $in['gb']=$plan['gb']; $in['days']=$plan['days']; $in['group_ids']=[$plan['group_id']];
        } else {
            $in['panel_id'] = $pid;
        }
        $gb = valid_gb($in['gb'] ?? 0);
        if (!$owner && $planId <= 0) {
            $days = 30; // Reseller manual account creation is always 30 days
        } else {
            $days = valid_int($in['days'] ?? 30, 0, 3650, 'مدت');
        }
        if (!$owner && $gb <= 0) fail('حجم اشتراک را بیشتر از صفر وارد کنید.');
        if (!$owner && $days <= 0) $days = 30;
        $gids = array_values(array_map('intval', (array)($in['group_ids'] ?? [])));
        $price = 0; $r = null; $rid = 0;
        if ($owner) {
            $rid = (int)($in['reseller_id'] ?? 0);
            if ($rid > 0) {
                $r = reseller_row($rid);
                if ($r['archived']) fail('همکار بایگانی شده است.');
                $price = reseller_price_gb($r, $pid);
            }
        } else {
            $r = reseller_row($m['id']);
            $rid = (int)$r['id']; $price = reseller_price_gb($r, $pid);
            if ($r['published_plans_only'] && $planId<=0) fail('برای این همکار فروش از پلن‌های مجاز انجام می‌شود.',403);
            $allowed = reseller_allowed_groups($r, $pid);
            $gids = array_values(array_intersect($gids, $allowed));
            if (!$gids) fail('گروه مجاز در این سرور انتخاب نشده یا برای شما تعریف نشده است.');
            if ($r['max_gb'] > 0) {
                $c = db()->prepare('SELECT COALESCE(SUM(gb),0) FROM accounts WHERE reseller_id=?');
                $c->execute([$rid]);
                if ((float)$c->fetchColumn() + $gb > (float)$r['max_gb']) fail('سقف حجم فروش شما پر شده');
            }
        }
        if (!$gids) fail('حداقل یک گروه برای اشتراک انتخاب کنید.');
        $note=mb_substr(trim((string)($in['note']??'')),0,500);
        if ($note!=='') require_permission($m,'note');
        $body = ['username' => $name, 'status' => 'active', 'data_limit' => gb2b($gb),
            'expire' => $days > 0 ? gmdate('Y-m-d\TH:i:s\Z', time() + $days * 86400) : null,
            'group_ids' => $gids, 'note' => $note, 'data_limit_reset_strategy' => 'no_reset'];
        $deviceLimit=default_device_limit();
        if (array_key_exists('hwid_limit',$in)) {
            if (!$owner) fail('سقف دستگاه در ساخت اشتراک را مدیر تعیین می‌کند.',403);
            $deviceLimit=valid_int($in['hwid_limit'],0,10000,'سقف دستگاه');
        }
        $sale=customer_sale_input($in);
        if ($sale) require_permission($m,'finance');
        $intent=['panel_id'=>$pid,'days'=>$days,'groups'=>$gids,'plan'=>$planId];
        if ($sale) $intent['customer_sale']=$sale;
        if ($deviceLimit!==null) {
            $body['hwid_limit']=$deviceLimit;
            $intent['hwid_limit']=$deviceLimit;
        }
        $debit = volume_debit($r, gb2b($gb));
        $amount=(int)round($gb*$price);
        exact_sale_gate($m,$r,$act,$in,$name,$gb,$amount,$debit,exp_ts($body['expire']),null,$intent,$pid);
        audit_start($A,$rid,$act,$name,[],audit_state($body),$pid,$amount);
        $d = create_upstream_account($body, $pid);
        if ($rid>0 && (int)($d['id']??0)<=0) {
            [$status,$remote]=pg_try('GET',ubase($name),null,$pid);
            if ($status===200 && ($remote['username']??'')===$name) $d['id']=(int)($remote['id']??0);
        }
        $GLOBALS['control_audit_after']=audit_state($d);
        invalidate_users_cache($pid);
        $d=verify_sale_state($pid,$name,$body,(int)($d['id']??0));
        $missingSaleId = $sale && empty($d['id']);
        if ($missingSaleId) $sale=null;
        if ($rid || $sale) db()->beginTransaction();
        if ($rid > 0) {
            db()->prepare('INSERT OR REPLACE INTO accounts(panel_id,username,reseller_id,gb,created,remote_id) VALUES(?,?,?,?,?,?)')->execute([$pid,$name,$rid,$gb,time(),(int)($d['id']??0)]);
            add_event($rid, $name, 'create', $gb, $days, $amount, $pid);
            volume_record($rid, -$debit, 'ساخت ' . $name);
        }
        if ($sale) {
            record_customer_invoice($pid,(int)$d['id'],$name,$rid,$sale,'create');
        }
        if ($rid || $sale) db()->commit();
        $pTitle = panel_cfg($pid)['name'];
        if (!empty($in['customer_name']) || !empty($in['customer_phone']) || !empty($in['customer_telegram'])) {
            save_customer_contact($pid, $name, $in['customer_name'] ?? '', $in['customer_phone'] ?? '', $in['customer_telegram'] ?? '');
        }

        logAct($A, 'ساخت اکانت', "$pTitle · $name · {$gb}GB · {$days} روز");
        $savedLimit=$d['hwid_limit']??null;
        $warning=$deviceLimit!==null && ($savedLimit===null || (int)$savedLimit!==$deviceLimit)
            ? 'اشتراک ساخته شد. پنل مادر سقف دستگاه درخواستی را تأیید نکرد. سقف را در جزئیات اشتراک بررسی کن.' : null;
        if ($missingSaleId) $warning='اشتراک ساخته شد ولی شناسه دریافت نشد. پرداخت مشتری را از پروندهٔ اکانت ثبت کنید.';
        elseif ($rid>0 && (int)($d['id']??0)<=0) $warning='اکانت و مبلغ ثبت شدند. شناسه از پنل مادر دریافت نشد؛ مدیر باید تخصیص را بررسی کند.';
        ok(['user' => norm_user($d, [], $pid) + ['hwid_limit'=>$savedLimit], 'warning'=>$warning]);
    }

    case 'user_edit': {
        $name = (string)($in['username'] ?? '');
        $pid = resolve_account_panel($name, $in['panel_id'] ?? null, $m);
        $in['panel_id'] = $pid;
        assert_access($m, $name, $pid);
        $owner = $m['role'] === 'owner';
        $rid = acct_rid($name, $pid);
        $addGb = valid_gb($in['add_gb'] ?? 0, $owner);
        if ($owner && $addGb > 0 && !$rid && !isset($in['reseller_id'])) {
            fail('همکار را انتخاب کنید یا گزینهٔ حساب شخصی مدیر را بزنید.',409);
        }
        if ($owner && $addGb > 0 && $rid && isset($in['reseller_id']) && (int)$in['reseller_id'] !== $rid) {
            fail('همکار این حساب تغییر کرده است. پرونده را دوباره باز کنید.',409);
        }
        $assignRid = ($owner && $addGb > 0 && !$rid) ? valid_int($in['reseller_id'],0,PHP_INT_MAX,'همکار') : 0;
        if ($assignRid > 0) {
            $ar = reseller_row($assignRid);
            if ($ar['archived'] || !$ar['active']) fail('همکار انتخاب‌شده بایگانی شده است.');
            $rid = $assignRid;
        }
        $r = $rid ? reseller_row($rid) : null;
        $price = reseller_price_gb($r, $pid);
        $cur = checked_remote($name, $pid);
        $body = []; $desc = []; $evs = [];
        $addDays = valid_int($in['add_days'] ?? 0, $owner ? -3650 : 0, 3650, 'تمدید');
        if (isset($in['extend_until'])) {
            if ($addDays || isset($in['expire_date'])) fail('فقط یک روش افزایش زمان را انتخاب کنید.');
            $addDays = extension_days($in['extend_until'], $cur);
        }
        if (isset($retry) && (int)round($addGb*$price)!==$retry['amount']) fail('تعرفه تغییر کرده است. درخواست تازه ثبت کنید.',409);
        if ($addGb > 0 && $r && (int)round($addGb*$price) <= 0) fail('تعرفه هر گیگ این همکار روی سرور انتخابی صفر است. ابتدا تعرفه را تنظیم کنید.',409);
        if ($owner && $rid && ($addGb > 0 || $addDays !== 0 || isset($in['set_gb']))) {
            $local = owned_rows($rid,$pid)[acct_key($pid,$name)] ?? null;
            if ($local && !account_identity_matches($local,$cur)) fail('ابتدا تخصیص حساب به همکار را در تنظیمات و عملیات تأیید کنید.',409);
        }
        if ($owner && $rid && isset($in['set_gb']) && gb2b(valid_gb($in['set_gb'])) > (int)($cur['data_limit']??0)) {
            fail('برای افزایش سقف حساب همکار از دکمهٔ افزایش حجم استفاده کنید تا مبلغ در مانده ثبت شود.');
        }
        if ($assignRid && (int)($cur['id']??0)<=0) fail('شناسهٔ اکانت از سرور دریافت نشد.',502);
        if ($addGb!==0.0) require_permission($m,'volume');
        if ($addDays!==0) {
            require_permission($m,'renew_time');
            if (!$owner && !empty($cur['next_plan'])) fail('ابتدا پلن بعدی را با مدیر بررسی کنید.',409);
        }
        if (isset($in['status'])) require_permission($m,'status');
        if (isset($in['note'])) require_permission($m,'note');
        if (isset($in['status']) && $in['status']==='active') {
            require_unheld((int)($cur['id']??0), $pid);
            if (!$owner && $addGb <= 0) require_finite_account($cur);
        }
        if (!$owner && ($addGb>0||$addDays>0)) actor_sale_check($m,$act);
        $allocated = null;
        $auto30Applied = false;
        if ($addGb != 0 || ($owner && isset($in['set_gb']))) {
            if ($addGb != 0 && isset($in['set_gb'])) fail('یکی از روش‌های تنظیم حجم را انتخاب کنید.');
            $current = (int)($cur['data_limit'] ?? 0);
            if ($addGb != 0) {
                $allocated = $current > 0 ? valid_gb($current / 1073741824 + $addGb) : valid_gb($addGb);
            } else {
                $allocated = valid_gb($in['set_gb']);
            }
            $body['data_limit'] = gb2b($allocated);
            if (!$owner) {
                $q = db()->prepare('SELECT COALESCE(SUM(gb),0) FROM accounts WHERE reseller_id=? AND NOT (panel_id=? AND username=?)');
                $q->execute([$rid, $pid, $name]);
                if ($r['max_gb'] > 0 && (float)$q->fetchColumn() + $allocated > $r['max_gb']) fail('سقف حجم فروش شما پر شده');
            }
            if ($addGb != 0) $evs[] = ['add_gb', $addGb, 0, (int)round($addGb * $price)];
            $desc[] = "حجم={$allocated}GB";

            // Automatic 30-day conversion when adding volume to an unlimited-expire (or expired) account
            $curExp = exp_ts($cur['expire'] ?? null);
            if ($addGb > 0 && $addDays === 0 && !isset($in['expire_date']) && ($curExp === null || $curExp <= time())) {
                $body['expire'] = gmdate('Y-m-d\TH:i:s\Z', time() + 30 * 86400);
                if (($cur['status'] ?? '') !== 'disabled') $body['status'] = 'active';
                $desc[] = 'انقضای خودکار ۳۰ روزه';
                $auto30Applied = true;
            }
        }
        if ($addDays !== 0) {
            $e = exp_ts($cur['expire'] ?? null);
            $base = max($e ?? 0, time());
            $body['expire'] = gmdate('Y-m-d\TH:i:s\Z', $base + $addDays * 86400);
            if ($addDays>0 && ($cur['status']??'')==='expired') $body['status']='active';
            $desc[] = "{$addDays} روز";
            $evs[] = ['renew', 0, $addDays, 0];
        }
        if (isset($in['status'])) {
            $allowed = $owner ? ['active','disabled','on_hold'] : ['active','disabled'];
            if (!in_array($in['status'], $allowed, true)) fail('وضعیت اکانت نامعتبر است.');
            $body['status'] = $in['status']; $desc[] = 'وضعیت=' . $in['status'];
        }
        if (isset($in['note'])) { $body['note'] = mb_substr((string)$in['note'], 0, 500); $desc[] = 'یادداشت'; }
        if ($owner) apply_owner_user_fields($in, $body, $desc);
        else {
            if (isset($in['group_ids'])) {
                require_permission($m,'groups_view');
                require_permission($m,'groups_edit');
                apply_owner_user_fields(['group_ids'=>$in['group_ids']],$body,$desc);
                $allowed=reseller_allowed_groups($r, $pid);
                if (array_diff($body['group_ids'],$allowed)) fail('گروه انتخاب‌شده برای این همکار مجاز نیست.',403);
            }
            if (isset($in['hwid_limit'])) {
                if (default_device_limit()!==null) fail('با فعال بودن سقف پیش‌فرض، تغییر سقف دستگاه در اختیار مدیر است.',403);
                require_permission($m,'devices');
                require_permission($m,'device_limit');
                $body['hwid_limit']=valid_int($in['hwid_limit'],1,10000,'سقف دستگاه');
                $desc[]='سقف دستگاه='.$body['hwid_limit'];
            }
            if (($addGb>0||$addDays>0) && (isset($body['group_ids'])||isset($body['hwid_limit']))) {
                fail('تغییر گروه و سقف دستگاه را جدا از سفارش ثبت کن.');
            }
        }
        if (!$body) fail('تغییری ارسال نشد');
        if (isset($body['expire']) && exp_ts($cur['expire']??null)>exp_ts($body['expire']) && empty($in['confirm_shorter'])) {
            fail('تاریخ جدید اعتبار را کوتاه می‌کند. ابتدا تغییر را تأیید کنید.',409);
        }
        $customerSale=customer_sale_input($in);
        if ($customerSale && $addGb<=0) fail('پرداخت مشتری فقط برای افزایش حجم قابل ثبت است.');
        if ($customerSale) {
            require_permission($m,'finance');
            if (empty($cur['id'])) fail('شناسهٔ اکانت برای ثبت پرداخت دریافت نشد.',409);
            $requestId=$in['request_id']??'';
            if (!is_string($requestId)||!preg_match('/^[a-f0-9]{32}$/D',$requestId)) fail('شناسهٔ درخواست نامعتبر است.');
            $q=db()->prepare('SELECT 1 FROM customer_invoices WHERE request_id=?');
            $q->execute(['topup:'.$requestId]);
            if ($q->fetchColumn()) fail('این افزایش حجم قبلاً ثبت شده است.',409);
        }
        $debit = volume_debit($r,gb2b($addGb));
        if ($addGb>0||$addDays>0) {
            if (!$owner && isset($in['status'])) fail('تغییر وضعیت را جدا از فروش ثبت کن.');
            exact_sale_gate($m,$r,$act,$in,$name,$addGb,(int)round($addGb*$price),$debit,
              exp_ts($body['expire']??$cur['expire']??null),(int)($cur['id']??0),
              ['panel_id'=>$pid,'days'=>$auto30Applied?30:$addDays,'auto_30d'=>$auto30Applied,'prior_volume'=>(int)($cur['data_limit']??0),'prior_expire'=>exp_ts($cur['expire']??null)],$pid);
        } elseif (!empty($GLOBALS['sale_quote_mode'])) fail('حجم جدیدی برای برآورد وارد نشده است.');
        $target=scoped_user_path($m,$name,$pid);
        $expected=$body+array_intersect_key($cur,array_flip(['expire','data_limit']));
        audit_start($A,$rid,$act,$name,audit_state($cur),audit_state($expected),$pid,(int)round($addGb*$price));
        $changed=pg_ok('PUT',$target,$body,$pid);
        $GLOBALS['control_audit_after']=audit_state(array_replace($cur,$body,$changed));
        if ($addGb>0 || $addDays>0 || isset($in['set_gb']) || isset($in['expire_date']) || isset($body['status'])) {
            $changed=verify_sale_state($pid,$name,$expected,(int)($cur['id']??0));
        }
        invalidate_users_cache($pid);
        db()->beginTransaction();
        if ($assignRid > 0) {
            $newGbVal = $allocated !== null ? $allocated : ((int)($cur['data_limit'] ?? 0) / 1073741824);
            db()->prepare('INSERT OR REPLACE INTO accounts(panel_id,username,reseller_id,gb,created,remote_id,is_trial) VALUES(?,?,?,?,?,?,0)')
                ->execute([$pid, $name, $assignRid, $newGbVal, time(), (int)($cur['id'] ?? 0)]);
        } elseif ($allocated !== null && $rid) {
            db()->prepare('UPDATE accounts SET gb=? WHERE panel_id=? AND username=?')->execute([$allocated, $pid, $name]);
        }
        foreach ($evs as $e) add_event($rid, $name, $e[0], $e[1], $e[2], $e[3], $pid);
        if ($customerSale) record_customer_invoice($pid,(int)$cur['id'],$name,$rid,$customerSale,'topup','topup:'.$requestId);
        volume_record($rid,-$debit,'افزایش حجم ' . $name);
        if (isset($retry)) db()->prepare('UPDATE control_audit SET checked_at=? WHERE id=?')->execute([time(),$retry['audit_id']]);
        db()->commit();

        logAct($A, 'ویرایش اکانت', panel_cfg($pid)['name'] . " · $name · " . implode('، ', $desc));
        ok(['amount'=>(int)round($addGb*$price),'balance_after'=>$rid && has_permission($m,'finance') ? net_debt($rid) : null]);
    }

    case 'user_reset':
    case 'user_revoke': {
        require_permission($m, $act === 'user_reset' ? 'reset' : 'revoke');
        $name = (string)($in['username'] ?? '');
        $pid = resolve_account_panel($name, $in['panel_id'] ?? null, $m);
        assert_access($m, $name, $pid);
        if ($act === 'user_reset' && $m['role'] !== 'owner') {
            if (reseller_row($m['id'])['volume_mode'] === 'prepaid') fail('برای شروع دوره جدید از «تمدید اشتراک» استفاده کنید.',403);
            require_finite_account(pg_ok('GET', ubase($name), null, $pid));
        }
        $target=scoped_user_path($m,$name,$pid);
        $rid = acct_rid($name, $pid);
        $prior=checked_remote($name,$pid);
        audit_start($A,$rid,$act,$name,audit_state($prior),$act==='user_reset'?['used_traffic'=>0]:[],$pid);
        $after=pg_ok('POST',$target.($act==='user_reset'?'/reset':'/revoke_sub'),null,$pid);
        $GLOBALS['control_audit_after']=audit_state($after);
        if ($act==='user_reset') verify_sale_state($pid,$name,['used_traffic'=>0],(int)($prior['id']??0));
        invalidate_users_cache($pid);
        if ($act === 'user_reset') add_event($rid, $name, 'reset', 0, 0, 0, $pid);
        else db()->prepare('DELETE FROM sub_tokens WHERE panel_id=? AND username=?')->execute([$pid, $name]);
        logAct($A, $act === 'user_reset' ? 'ریست مصرف' : 'تعویض لینک اشتراک', panel_cfg($pid)['name'] . ' · ' . $name);
        ok();
    }

    case 'user_delete': {
        require_permission($m, 'delete');
        $name = (string)($in['username'] ?? '');
        $pid = resolve_account_panel($name, $in['panel_id'] ?? null, $m);
        assert_access($m, $name, $pid);
        $rid = acct_rid($name, $pid);
        $target=scoped_user_path($m,$name,$pid);
        $prior=checked_remote($name,$pid);
        require_unheld((int)($prior['id']??0), $pid);
        audit_start($A,$rid,$act,$name,audit_state($prior),['status'=>'deleted'],$pid);
        pg_ok('DELETE',$target,null,$pid);
        invalidate_users_cache($pid);
        [$check,$current]=pg_try('GET',ubase($name),null,$pid);
        if ($check!==404) {
            $GLOBALS['control_audit_after']=$check===200?audit_state($current):[];
            fail('حذف در سرور تأیید نشد. وضعیت حساب را در مغایرت‌ها بررسی کنید.',409);
        }
        db()->beginTransaction();
        add_event($rid, $name, 'delete', 0, 0, 0, $pid);
        db()->prepare('DELETE FROM accounts WHERE panel_id=? AND username=?')->execute([$pid, $name]);
        db()->prepare('DELETE FROM sub_tokens WHERE panel_id=? AND username=?')->execute([$pid, $name]);
        db()->prepare('DELETE FROM customer_contacts WHERE panel_id=? AND username=?')->execute([$pid, $name]);
        db()->commit();
        logAct($A, 'حذف اکانت', panel_cfg($pid)['name'] . ' · ' . $name);
        ok();
    }

    case 'user_sub': {
        $name = (string)($in['username'] ?? '');
        $pid = resolve_account_panel($name, $in['panel_id'] ?? null, $m);
        assert_access($m, $name, $pid);
        $d = checked_remote($name, $pid);
        $sub = has_permission($m,'links')?sub_url($d, $pid):'';
        $tok = sub_token($sub);
        if ($tok !== '') {
            db()->prepare('INSERT OR REPLACE INTO sub_tokens(token,username,ts,panel_id) VALUES(?,?,?,?)')
                ->execute([$tok, $name, time(), $pid]);
        }
        $o = db()->prepare('SELECT r.username FROM accounts a JOIN resellers r ON r.id=a.reseller_id WHERE a.panel_id=? AND a.username=?');
        $o->execute([$pid, $name]);
        $assigned = $o->fetchColumn();
        $details = norm_user($d,$assigned?[acct_key($pid,$name)=>$assigned]:[],$pid) + get_customer_contact($pid, $name);
        $details += array_intersect_key($d, array_flip(['id','data_limit_reset_strategy','lifetime_used_traffic','edit_at','on_hold_expire_duration','on_hold_timeout','auto_delete_in_days']));
        if ($m['role']==='owner') {
            $details['reseller_id'] = acct_rid($name,$pid);
            if ($details['reseller_id']) {
                $local=owned_rows($details['reseller_id'],$pid)[acct_key($pid,$name)];
                $details['assignment_status']=account_identity_status($local,$d);
                $details['stored_id']=(int)$local['remote_id'];
                $details['assignment_permissions']=reseller_permissions(reseller_row($details['reseller_id']));
            }
            $details['missing_topups'] = missing_topups($pid,$name,(int)($d['id']??0),$details['reseller_id']);
        }
        $customerSale=customer_sale_for($m,$pid,(int)($d['id']??0));
        if ($customerSale && $customerSale['username']===$name) $details['customer_sale']=$customerSale;
        $details['hwid_limit']=$d['hwid_limit']??null;
        $details['device_limit_editable']=$m['role']==='owner'||(default_device_limit()===null&&has_permission($m,'device_limit'));
        if (has_permission($m,'groups_view')) {
            $ids=array_map('intval',(array)($d['group_ids']??[]));
            if ($m['role']==='reseller') $ids=array_intersect($ids,reseller_allowed_groups(reseller_row((int)$m['id']), $pid));
            $details['group_ids']=array_values($ids);
        }
        if ($m['role']==='owner') $details += array_intersect_key($d,array_flip(['next_plan','proxy_settings','admin']));
        else {
            if (has_permission($m,'next_plan') && is_array($d['next_plan']??null)) {
                $fields=array_flip(['user_template_id','data_limit','expire','add_remaining_traffic']);
                $details['next_plan']=array_intersect_key($d['next_plan'],$fields);
            }
            if (has_permission($m,'proxy_view')) {
                $kinds=['vless'=>'id','vmess'=>'id','trojan'=>'password','shadowsocks'=>'password','hysteria'=>'auth','masque'=>'password','wireguard'=>'public_key'];
                foreach($kinds as $kind=>$credential) {
                    $values=$d['proxy_settings'][$kind]??null;
                    if (is_array($values)&&$values) $details['proxy_settings'][$kind]=[$credential=>!empty($values[$credential])];
                }
            }
        }
        ok(['sub' => $sub, 'token' => $tok, 'panel_id' => $pid, 'details' => $details]);
    }

    case 'user_clients': {
        require_permission($m,'clients');
        $name = (string)($in['username'] ?? '');
        $pid = resolve_account_panel($name, $in['panel_id'] ?? null, $m);
        assert_access($m,$name,$pid);
        $u = checked_remote($name,$pid);
        $id = (int)($u['id'] ?? 0);
        if ($id <= 0) fail('پنل مادر شناسه اکانت را ارائه نکرد.',502);
        $offset = valid_int($in['offset'] ?? 0,0,PHP_INT_MAX-15,'صفحه');
        [$code,$d] = pg('GET','/api/user/by-id/' . $id . '/sub_update?' . http_build_query(['offset'=>$offset,'limit'=>15]),null,$pid);
        if ($code === 403) fail('حساب اتصال مجوز خواندن تاریخچه کلاینت‌ها را ندارد.',403);
        if ($code !== 200 || !is_array($d['updates'] ?? null)) fail('تاریخچه کلاینت‌ها از پنل مادر دریافت نشد.',502);
        $rows = [];
        foreach (array_slice($d['updates'],0,15) as $item) {
            if (!is_array($item)) continue;
            $ip = $item['ip'] ?? '';
            $rows[] = [
                'agent'=>mb_substr((string)($item['user_agent'] ?? ''),0,500),
                'created_at'=>$item['created_at'] ?? null,
                'ip'=>$m['role']==='owner' && is_string($ip) && filter_var($ip,FILTER_VALIDATE_IP) ? $ip : null,
                'has_hwid'=>!empty($item['hwid'])
            ];
        }
        ok(['updates'=>$rows,'count'=>(int)($d['count'] ?? count($rows)),'offset'=>$offset,'limit'=>15]);
    }

    case 'mother_templates': {
        need_owner();
        $pid = valid_panel_id($in['panel_id'] ?? null);
        $offset = valid_int($in['offset'] ?? 0,0,PHP_INT_MAX-15,'صفحه');
        $filter = '?' . http_build_query(['offset'=>$offset,'limit'=>15]);
        [$c,$d]=pg('GET','/api/user_templates'.$filter,null,$pid);
        $details = $c === 200 && array_is_list($d);
        if (!$details) {
            [$c,$d]=pg('GET','/api/user_templates/simple'.$filter,null,$pid);
            if ($c === 403) fail('حساب اتصال مجوز خواندن قالب‌های کاربری پنل مادر را ندارد.',403);
            if ($c !== 200 || !is_array($d['templates'] ?? null)) fail('قالب‌های پنل مادر دریافت نشد.',502);
        }
        $rows = $details ? $d : $d['templates'];
        $total = $details ? null : ($d['total'] ?? $d['count'] ?? null);
        $keys = array_flip($details
            ? ['id','name','data_limit','expire_duration','group_ids','hwid_limit','status','data_limit_reset_strategy','is_disabled']
            : ['id','name']);
        $safe = array_map(fn($x)=>is_array($x)?array_intersect_key($x,$keys):[],array_slice($rows,0,15));
        ok(['templates'=>$safe,'details'=>$details,'offset'=>$offset,'limit'=>15,
            'more'=>$total === null ? count($safe) === 15 : ($offset+count($safe)<(int)$total)]);
    }

    case 'user_devices': {
        require_permission($m,'devices');
        $name = (string)($in['username'] ?? '');
        $pid = resolve_account_panel($name, $in['panel_id'] ?? null, $m);
        assert_access($m,$name,$pid);
        $u = checked_remote($name,$pid);
        $id = (int)($u['id'] ?? 0);
        if ($id <= 0) fail('پنل مادر شناسه اکانت را ارائه نکرد.',502);
        [$code,$d] = pg('GET','/api/user/' . $id . '/hwids',null,$pid);
        if ($code === 403) fail('حساب اتصال به پنل مادر مجوز مشاهده دستگاه‌های ثبت‌شده را ندارد.',403);
        if ($code !== 200 || !is_array($d['hwids'] ?? null)) fail('فهرست دستگاه‌ها از پنل مادر دریافت نشد.',502);
        $keys = array_flip(['device_model','device_os','os_version','created_at','last_used_at']);
        $items = [];
        foreach ($d['hwids'] as $one) {
            if (!is_array($one)) continue;
            $idText = $one['hwid'] ?? '';
            $masked = is_string($idText) && mb_strlen($idText)>8 ? mb_substr($idText,0,3).'…'.mb_substr($idText,-3) : '—';
            $items[] = array_intersect_key($one,$keys) + ['masked_hwid'=>$masked];
        }
        ok(['count'=>(int)($d['count'] ?? count($items)),'devices'=>$items]);
    }

    case 'user_usage': {
        require_permission($m,'usage');
        $name = (string)($in['username'] ?? '');
        $pid = resolve_account_panel($name, $in['panel_id'] ?? null, $m);
        assert_access($m, $name, $pid);
        $days = valid_int($in['days'] ?? 7, 1, 30, 'بازه مصرف');
        $first = (new DateTimeImmutable('today', new DateTimeZone('UTC')))->modify('-' . ($days - 1) . ' days');
        $q = http_build_query(['period'=>'day', 'start'=>$first->format(DATE_ATOM), 'end'=>gmdate('c')]);
        [$code, $d] = pg('GET',scoped_user_path($m,$name,$pid).'/usage?'.$q,null,$pid);
        if ($code === 403) fail('حساب اتصال به پنل مادر اجازه خواندن تاریخچه مصرف را ندارد.', 403);
        if ($code !== 200 || !isset($d['stats']) || !is_array($d['stats'])) fail('تاریخچه مصرف از پنل مادر دریافت نشد.', 502);
        $totals = [];
        for ($i = 0; $i < $days; $i++) $totals[$first->modify("+$i days")->format('Y-m-d')] = 0;
        foreach ($d['stats'] as $items) {
            foreach ($items as $item) {
                $t = exp_ts($item['period_start'] ?? null);
                if ($t === null) continue;
                $day = gmdate('Y-m-d', $t);
                if (isset($totals[$day])) $totals[$day] += max(0, (int)($item['total_traffic'] ?? 0));
            }
        }
        $rows = [];
        foreach ($totals as $date => $bytes) $rows[] = ['d'=>$date, 'bytes'=>$bytes];
        ok(['rows'=>$rows, 'total'=>array_sum($totals)]);
    }

    case 'user_assign': {
        need_owner();
        $name = (string)($in['username'] ?? '');
        $pid = resolve_account_panel($name, $in['panel_id'] ?? null, $m);
        $rid = (int)($in['reseller_id'] ?? 0);
        $old=acct_rid($name, $pid);
        $remote=checked_remote($name, $pid);$id=(int)($remote['id']??0);
        if ($id<=0 || ($remote['username']??'')!==$name) fail('شناسه اکانت از پنل مادر دریافت نشد.',502);
        if (isset($in['remote_id']) && (int)$in['remote_id']!==$id) fail('شناسهٔ حساب تغییر کرده است. پرونده را دوباره باز کنید.',409);
        require_unheld($id, $pid);
        if ($rid<0 || ($rid>0 && reseller_row($rid)['archived'])) fail('همکار قابل تخصیص نیست.');
        audit_start($A,$rid?:$old,$act,$name,['reseller_id'=>$old],['reseller_id'=>$rid,'id'=>$id],$pid);
        if ($rid>0 && $rid===$old) {
            $row = owned_rows($rid,$pid)[acct_key($pid,$name)];
            if ((int)$row['remote_id'] && (int)$row['remote_id']!==$id && empty($in['confirm_identity'])) {
                fail('شناسهٔ حساب با رکورد قبلی متفاوت است. ابتدا تخصیص را دوباره تأیید کنید.',409);
            }
            if ((int)$row['remote_id'] === $id || !(int)$row['remote_id']) {
                db()->prepare('UPDATE accounts SET remote_id=?,gb=? WHERE panel_id=? AND username=? AND reseller_id=?')
                    ->execute([$id,(int)($remote['data_limit']??0)/1073741824,$pid,$name,$rid]);
                logAct($A,'تأیید تخصیص حساب',panel_cfg($pid)['name'].' · '.$name.' · همکار #'.$rid);
                ok();
            }
        }
        if ($rid===0) db()->prepare('DELETE FROM accounts WHERE panel_id=? AND username=?')->execute([$pid, $name]);
        else db()->prepare('INSERT OR REPLACE INTO accounts(panel_id,username,reseller_id,gb,created,remote_id) VALUES(?,?,?,?,?,?)')
            ->execute([$pid,$name,$rid,(int)($remote['data_limit']??0)/1073741824,time(),$id]);
        logAct($A, 'تخصیص اکانت', panel_cfg($pid)['name'] . " · $name → همکار #$rid");
        ok();
    }

    case 'resellers': {
        need_owner();
        $rows = db()->query('SELECT r.id,r.username,r.name,r.prefix,r.max_users,r.max_gb,r.group_ids,r.panel_groups,r.panel_prices,r.active,r.created,r.price_gb,
            r.brand_name,r.brand_logo,r.brand_color,r.support,r.permissions,r.archived,r.volume_mode,r.due_at,r.sales_hold,r.daily_trial_limit,r.api_key,
            (SELECT COUNT(*) FROM accounts a WHERE a.reseller_id=r.id) AS accounts FROM resellers r ORDER BY r.id DESC')->fetchAll();
        foreach($rows as &$row){
            $row['effective_permissions']=reseller_permissions($row);
            $row['panel_groups_map']=reseller_panel_groups($row);
            $row['panel_prices_map']=reseller_panel_prices($row);
        }
        unset($row);
        ok(['resellers' => $rows]);
    }

    case 'reseller_save': {
        need_owner();
        $id = (int)($in['id'] ?? 0);
        $u = trim((string)($in['username'] ?? ''));
        validate_account_name($u, 'نام کاربری همکار');
        $prefix = trim((string)($in['prefix'] ?? ''));
        if ($prefix !== '' && !preg_match('/^[A-Za-z0-9]{1,32}$/D', $prefix)) fail('پیشوند باید از ۱ تا ۳۲ حرف انگلیسی یا رقم تشکیل شود.');

        $allPanels = panels_map();
        $defPid = default_panel_id();
        $pgMap = [];
        if (isset($in['panel_groups']) && is_array($in['panel_groups'])) {
            foreach ($in['panel_groups'] as $pid => $arr) {
                if (!isset($allPanels[(string)$pid]) || !is_array($arr)) continue;
                $clean = array_values(array_unique(array_filter(array_map('intval', $arr), fn($v) => $v > 0)));
                if ($clean) $pgMap[(string)$pid] = $clean;
            }
        } elseif (isset($in['group_ids'])) {
            $clean = array_values(array_unique(array_filter(array_map('intval', (array)$in['group_ids']), fn($v) => $v > 0)));
            if ($clean) $pgMap[$defPid] = $clean;
        }
        $pgJson = json_encode($pgMap, JSON_THROW_ON_ERROR);
        $gids = implode(',', $pgMap[$defPid] ?? []);

        $pw = (string)($in['password'] ?? '');
        $fallbackPrice = valid_int($in['price_gb'] ?? 0, 0, 1000000000, 'قیمت');
        $ppMap = [];
        if (isset($in['panel_prices']) && is_array($in['panel_prices'])) {
            foreach ($allPanels as $pid => $pCfg) {
                $rawP = $in['panel_prices'][$pid] ?? $fallbackPrice;
                $ppMap[$pid] = valid_int($rawP === '' ? 0 : $rawP, 0, 1000000000, 'قیمت ' . $pCfg['name']);
            }
        } else {
            foreach ($allPanels as $pid => $_pCfg) $ppMap[$pid] = $fallbackPrice;
        }
        $price = (int)($ppMap[$defPid] ?? $fallbackPrice);
        $ppJson = json_encode($ppMap, JSON_THROW_ON_ERROR);
        $maxUsers = 0;
        $maxGb = valid_int($in['max_gb'] ?? 0, 0, 10000000, 'سقف حجم');
        $dailyTrialLimit = valid_int($in['daily_trial_limit'] ?? 3, 0, 100, 'سهمیه تست روزانه');
        if ($pw !== '' && strlen($pw) < 8) fail('رمز حداقل ۸ کاراکتر');
        $old = $id > 0 ? reseller_row($id) : null;
        $mode = $in['volume_mode'] ?? ($old['volume_mode'] ?? 'flex');
        if (!in_array($mode,['flex','prepaid'],true)) fail('روش حساب همکار نامعتبر است.');
        $due = array_key_exists('due_date',$in) ? due_date($in['due_date']) : (int)($old['due_at'] ?? 0);
        $initialAmount = $id === 0 ? valid_int($in['initial_amount'] ?? 0,0,1000000000000,'مبلغ اولین واریز') : 0;
        $initialGb = $id === 0 ? valid_gb($in['initial_gb'] ?? 0) : 0.0;
        $initialRef = $id === 0 ? payment_reference($in['initial_ref'] ?? '') : '';
        if ($initialRef !== '' && !$initialAmount) fail('برای شماره پیگیری، مبلغ واریز را هم ثبت کنید.');
        if ($mode === 'prepaid' && !$id && (!$initialAmount || $initialGb <= 0)) fail('برای حساب پیش‌خرید، مبلغ و حجم خرید اول را وارد کنید.');
        if ($initialRef !== '') require_unused_paid_ref($initialRef);
        global $CFG;
        if (strcasecmp($u, (string)$CFG['owner_user']) === 0) fail('این نام کاربری برای مدیر رزرو شده است.');
        $permissions = isset($in['permissions']) ? encode_permissions($in['permissions']) : ($id > 0 ? reseller_row($id)['permissions'] : '');
        [$bn, $bl, $bc, $sp] = clean_brand($in);
        try {
            if ($id === 0) {
                if (strlen($pw) < 8) fail('رمز حداقل ۸ کاراکتر');
                db()->beginTransaction();
                db()->prepare('INSERT INTO resellers(username,pass_hash,name,prefix,max_users,max_gb,group_ids,panel_groups,panel_prices,active,created,price_gb,brand_name,brand_logo,brand_color,support,permissions,volume_mode,due_at,daily_trial_limit) VALUES(?,?,?,?,?,?,?,?,?,1,?,?,?,?,?,?,?,?,?,?)')
                    ->execute([$u, password_hash($pw, PASSWORD_DEFAULT), (string)($in['name'] ?? ''), $prefix, $maxUsers, $maxGb, $gids, $pgJson, $ppJson, time(), $price, $bn, $bl, $bc, $sp, $permissions, $mode, $due, $dailyTrialLimit]);
                $newId = (int)db()->lastInsertId();
                if ($initialAmount > 0) add_payment($newId,$initialAmount,$initialRef,'پرداخت اول خارج از پنل');
                volume_record($newId,gb2b($initialGb),'حجم خرید اول');
                db()->commit();
                logAct($A, 'ساخت همکار', $u);
            } else {
                $intended=array_replace(control_settings($old),['active'=>empty($in['active'])?0:1,'group_ids'=>$gids,'panel_groups'=>$pgMap,'panel_prices'=>$ppMap,
                    'max_gb'=>$maxGb,'price_gb'=>$price,'volume_mode'=>$mode,'due_at'=>$due,'permissions'=>reseller_permissions(['permissions'=>$permissions])]);
                if (!empty($in['active'])) $intended['archived']=0;
                audit_start($A,$id,$act,$u,control_settings($old),$intended);
                db()->beginTransaction();
                db()->prepare('UPDATE resellers SET username=?,name=?,prefix=?,max_users=?,max_gb=?,group_ids=?,panel_groups=?,panel_prices=?,active=?,price_gb=?,brand_name=?,brand_logo=?,brand_color=?,support=?,permissions=?,volume_mode=?,due_at=?,daily_trial_limit=?,archived=CASE WHEN CAST(? AS INTEGER)=1 THEN 0 ELSE archived END,session_version=session_version+1 WHERE id=?')
                    ->execute([$u, (string)($in['name'] ?? ''), $prefix, $maxUsers, $maxGb, $gids, $pgJson, $ppJson, empty($in['active']) ? 0 : 1, $price, $bn, $bl, $bc, $sp, $permissions, $mode, $due, $dailyTrialLimit, empty($in['active']) ? 0 : 1, $id]);
                if ($pw !== '') {
                    if (strlen($pw) < 8) fail('رمز حداقل ۸ کاراکتر');
                    db()->prepare('UPDATE resellers SET pass_hash=? WHERE id=?')->execute([password_hash($pw, PASSWORD_DEFAULT), $id]);
                }
                db()->commit();
                logAct($A, 'ویرایش همکار', $u);
            }
        } catch (PDOException $e) {
            if (db()->inTransaction()) db()->rollBack();
            if ((string)$e->getCode() !== '23000') throw $e;
            fail('این نام کاربری قبلاً برای یک همکار ثبت شده است.', 409);
        }
        ok();
    }

    case 'brand_save': {
        require_permission($m,'branding');
        if ($m['role'] !== 'reseller') fail('فقط همکار', 403);
        [$bn, $bl, $bc, $sp] = clean_brand($in);
        $pw = (string)($in['password'] ?? '');
        if ($pw !== '' && strlen($pw) < 8) fail('رمز حداقل ۸ کاراکتر');
        if ($pw === '') {
            db()->prepare('UPDATE resellers SET brand_name=?,brand_logo=?,brand_color=?,support=? WHERE id=?')
                ->execute([$bn, $bl, $bc, $sp, $m['id']]);
        } else {
            $r = reseller_row($m['id']);
            if (!password_verify((string)($in['current_password'] ?? ''), $r['pass_hash'])) fail('رمز فعلی اشتباه است.');
            db()->prepare('UPDATE resellers SET brand_name=?,brand_logo=?,brand_color=?,support=?,pass_hash=?,session_version=session_version+1 WHERE id=?')
                ->execute([$bn, $bl, $bc, $sp, password_hash($pw, PASSWORD_DEFAULT), $m['id']]);
        }
        logAct($A, 'ویرایش برند/رمز');
        ok(['rb' => session_brand($m), 'reauth' => $pw !== '']);
    }

    case 'reseller_delete': {
        need_owner(); $id = (int)($in['id'] ?? 0); $r = reseller_row($id);
        audit_start($A,$id,$act,$r['username'],control_settings($r),array_replace(control_settings($r),['active'=>0,'archived'=>1]));
        db()->prepare('UPDATE resellers SET active=0,archived=1,session_version=session_version+1 WHERE id=?')->execute([$id]);
        logAct($A, 'بایگانی همکار', $r['username']);
        ok();
    }

    case 'payment_add': {
        need_owner(); $rid = (int)($in['reseller_id'] ?? 0); reseller_row($rid);
        $amt = valid_int($in['amount'] ?? 0,-1000000000000,1000000000000,'مبلغ');
        $gb = valid_gb($in['gb'] ?? 0);
        $ref = payment_reference($in['ref'] ?? '');
        if ($amt === 0 && !$gb) fail('مبلغ یا حجم را وارد کنید.');
        if ($ref !== '' && $amt <= 0) fail('برای شماره پیگیری، مبلغ دریافتی را وارد کنید.');
        if ($ref !== '') require_unused_paid_ref($ref);
        $p = db(); $p->beginTransaction();
        $number = $amt ? add_payment($rid,$amt,$ref,(string)($in['note'] ?? '')) : null;
        volume_record($rid,gb2b($gb),'شارژ ثبت‌شده توسط مدیر');
        $p->commit();
        logAct($A,'ثبت مالی همکار',"همکار #$rid · مبلغ $amt · حجم $gb");
        ok(['payment_id'=>$number]);
    }

    case 'logs': {
        need_owner();
        $w = []; $a = [];
        if (!empty($in['actor'])) { $w[] = 'actor=?'; $a[] = (string)$in['actor']; }
        if (!empty($in['action'])) { $w[] = 'action=?'; $a[] = (string)$in['action']; }
        if (!empty($in['from']) && ($t = strtotime((string)$in['from']))) { $w[] = 'ts>=?'; $a[] = $t; }
        if (!empty($in['to']) && ($t = strtotime((string)$in['to']))) { $w[] = 'ts<?'; $a[] = $t + 86400; }
        if (!empty($in['q'])) { $w[] = "(detail LIKE ? ESCAPE '\\' OR actor LIKE ? ESCAPE '\\' OR action LIKE ? ESCAPE '\\' OR ip LIKE ? ESCAPE '\\')"; $like = '%' . str_replace(['%', '_'], ['\%', '\_'], (string)$in['q']) . '%'; array_push($a, $like, $like, $like, $like); }
        $sql = 'SELECT ts,actor,action,detail,ip FROM logs' . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY id DESC LIMIT 500';
        $s = db()->prepare($sql); $s->execute($a);
        $facets = ['actors' => array_column(db()->query('SELECT DISTINCT actor FROM logs ORDER BY actor')->fetchAll(), 'actor'),
            'actions' => array_column(db()->query('SELECT DISTINCT action FROM logs ORDER BY action')->fetchAll(), 'action')];
        ok(['logs' => $s->fetchAll(), 'facets' => $facets]);
    }

    case 'user_events': {
        require_permission($m,'usage');
        $name = (string)($in['username'] ?? '');
        $pid = resolve_account_panel($name, $in['panel_id'] ?? null, $m);
        assert_access($m, $name, $pid);
        $escName = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $name);
        $since = $m['role']==='owner' ? 0 : (int)(owned_rows((int)$m['id'], $pid)[acct_key($pid, $name)]['created'] ?? time());
        $s = db()->prepare("SELECT ts,actor,action,detail FROM logs WHERE (detail LIKE ? ESCAPE '\\' OR detail LIKE ? ESCAPE '\\') AND ts>=? ORDER BY id DESC LIMIT 15");
        $s->execute([$escName . ' %', '%· ' . $escName . '%', $since]);
        ok(['events' => $s->fetchAll()]);
    }

    case 'report': {
        need_owner();
        $fp = valid_panel_id($in['panel_id'] ?? 'all', true);
        $now = time(); $p = db();
        $zone = new DateTimeZone('Asia/Tehran');
        $dayKey = fn(int $ts) => (new DateTimeImmutable('@'.$ts))->setTimezone($zone)->format('Y-m-d');
        if (!empty($in['from']) || !empty($in['to'])) {
            $parseDate = static function ($value) use ($zone): DateTimeImmutable {
                if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) fail('تاریخ نامعتبر است');
                $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $zone);
                if (!$date || $date->format('Y-m-d') !== $value) fail('تاریخ نامعتبر است');
                return $date;
            };
            $t0 = $parseDate($in['from'] ?? null)->getTimestamp();
            $t1 = min($now, $parseDate($in['to'] ?? null)->modify('+1 day')->getTimestamp());
            if ($t1 <= $t0) fail('بازه تاریخ نامعتبر است');
        } else {
            $days = max(1, min(90, (int)($in['days'] ?? 7)));
            $t1 = $now;
            $t0 = (new DateTimeImmutable('today', $zone))->modify('-'.($days-1).' days')->getTimestamp();
        }
        $len = $t1 - $t0;
        if ($len > 120 * 86400) fail('حداکثر بازه ۱۲۰ روز است');
        $ndays = (int)ceil($len / 86400);
        $shift = $ndays * 86400;
        $p0 = $t0 - $shift;
        $prevEnd = $t1 - $shift;
        $offset = $zone->getOffset(new DateTimeImmutable('@'.$t0));
        $pClause = $fp !== 'all' ? ' AND panel_id=' . $p->quote($fp) : '';
        $eClause = $fp !== 'all' ? ' AND e.panel_id=' . $p->quote($fp) : '';
        $xClause = $fp !== 'all' ? ' AND x.panel_id=' . $p->quote($fp) : '';

        $q = function (string $sql, array $a) use ($p) { $s = $p->prepare($sql); $s->execute($a); return $s->fetchAll(); };
        $agg = function (int $a, int $b) use ($q, $pClause) {
            $r = $q("SELECT
                SUM(CASE WHEN type='create' THEN 1 ELSE 0 END) created,
                SUM(CASE WHEN type IN ('create','add_gb','renew','replace_volume') THEN gb ELSE 0 END) gb,
                SUM(CASE WHEN type IN ('add_gb','renew','replace_volume') THEN gb ELSE 0 END) added_gb,
                SUM(CASE WHEN type='renew' THEN 1 ELSE 0 END) renewals,
                SUM(CASE WHEN type='delete' THEN 1 ELSE 0 END) deleted,
                COALESCE(SUM(amount),0) amount,
                COUNT(CASE WHEN amount>0 THEN 1 END) sales,
                COUNT(DISTINCT CASE WHEN amount>0 THEN panel_id || ':' || username END) buyers,
                COUNT(CASE WHEN type='add_gb' THEN 1 END) topups,
                COUNT(CASE WHEN type='replace_volume' THEN 1 END) replacements,
                SUM(CASE WHEN type='add_gb' THEN gb ELSE 0 END) topup_gb,
                SUM(CASE WHEN type='create' THEN gb ELSE 0 END) created_gb,
                COUNT(DISTINCT CASE WHEN type='renew' THEN panel_id || ':' || username END) renewed_users
                FROM events WHERE ts>=? AND ts<?{$pClause}", [$a, $b])[0];
            $pay = $q("SELECT COALESCE(SUM(amount),0) pay, COUNT(*) n FROM payments WHERE ts>=? AND ts<? AND amount>0", [$a, $b])[0];
            $c = (int)$r['created'];
            return ['created' => $c, 'gb' => round((float)$r['gb'], 2), 'added_gb' => round((float)$r['added_gb'], 2), 'renewals' => (int)$r['renewals'],
                'deleted' => (int)$r['deleted'], 'amount' => (int)$r['amount'], 'renewed_users' => (int)$r['renewed_users'], 'payments' => (int)$pay['pay'], 'payment_count' => (int)$pay['n'],
                'sales' => (int)$r['sales'], 'buyers' => (int)$r['buyers'], 'topups' => (int)$r['topups'],
                'replacements' => (int)$r['replacements'], 'topup_gb' => round((float)$r['topup_gb'],2),
                'avg_sale' => $r['sales'] ? (int)round($r['amount'] / $r['sales']) : 0, 'avg_gb' => $c ? round($r['created_gb'] / $c, 1) : 0];
        };
        $cur = $agg($t0, $t1); $prev = $agg($p0, $prevEnd);

        $dayRows = function (int $a, int $b) use ($q, $pClause, $offset) {
            $m = [];
            foreach ($q("SELECT strftime('%Y-%m-%d', ts + {$offset}, 'unixepoch') d,
                SUM(CASE WHEN type='create' THEN 1 ELSE 0 END) n, SUM(CASE WHEN type IN ('create','add_gb','renew','replace_volume') THEN gb ELSE 0 END) gb,
                SUM(CASE WHEN type='renew' THEN 1 ELSE 0 END) renew, COUNT(CASE WHEN amount>0 THEN 1 END) sales, SUM(amount) amount FROM events WHERE ts>=? AND ts<?{$pClause} GROUP BY d", [$a, $b]) as $x) $m[$x['d']] = $x;
            return $m;
        };
        $cm = $dayRows($t0, $t1); $pm = $dayRows($p0, $prevEnd);
        $trend = [];
        for ($d0 = $t0; $d0 < $t1 && count($trend) < 125; $d0 += 86400) {
            $d = $dayKey($d0); $pd = $dayKey($d0 - $shift);
            $trend[] = ['d' => $d, 'sales' => (int)($cm[$d]['sales'] ?? 0), 'n' => (int)($cm[$d]['n'] ?? 0), 'gb' => round((float)($cm[$d]['gb'] ?? 0), 2), 'renew' => (int)($cm[$d]['renew'] ?? 0),
                'amount' => (int)($cm[$d]['amount'] ?? 0), 'prev_amount' => (int)($pm[$pd]['amount'] ?? 0), 'prev_n' => (int)($pm[$pd]['n'] ?? 0)];
        }

        $own = own_ids(null, $fp); $risk = ['exp3' => 0, 'near_limit' => 0, 'limited' => 0, 'expired_unrenewed' => 0, 'expired_total' => 0];
        $per = [];
        $servers = [];
        foreach (panels_map() as $pid=>$config) {
            if ($fp !== 'all' && $pid !== $fp) continue;
            $servers[$pid] = ['id'=>$pid, 'name'=>$config['name'], 'total'=>0, 'active'=>0, 'expired'=>0,
                'limited'=>0, 'unassigned'=>0, 'sales'=>0, 'amount'=>0, 'gb'=>0];
        }
        foreach ($q("SELECT panel_id, COUNT(CASE WHEN amount>0 THEN 1 END) sales, SUM(amount) amount,
            SUM(CASE WHEN type IN ('create','add_gb','renew','replace_volume') THEN gb ELSE 0 END) gb
            FROM events WHERE ts>=? AND ts<?{$pClause} GROUP BY panel_id", [$t0,$t1]) as $row) {
            $pid = $row['panel_id'];
            if (!isset($servers[$pid])) continue;
            $servers[$pid]['sales'] = (int)$row['sales'];
            $servers[$pid]['amount'] = (int)$row['amount'];
            $servers[$pid]['gb'] = round((float)$row['gb'],2);
        }
        foreach (fetch_all_users(false, $fp) as $u) {
            $pid = (string)($u['panel_id'] ?? default_panel_id());
            $k = acct_key($pid, $u['username']);
            $servers[$pid]['total']++;
            $status = $u['status'] ?? '';
            if (in_array($status,['active','expired','limited'],true)) $servers[$pid][$status]++;
            if (!isset($own[$k])) {
                $servers[$pid]['unassigned']++;
                continue;
            }
            $rid = $own[$k]; $stt = $u['status'] ?? ''; $used = (int)($u['used_traffic'] ?? 0); $lim = (int)($u['data_limit'] ?? 0); $e_ = exp_ts($u['expire'] ?? null);
            $per[$rid] ??= ['accounts' => 0, 'active' => 0, 'used' => 0, 'sold' => 0, 'expired_period' => 0];
            $per[$rid]['accounts']++; $per[$rid]['used'] += $used; $per[$rid]['sold'] += max(0, $lim);
            if ($stt === 'active') {
                $per[$rid]['active']++;
                if ($e_ && $e_ > $now && $e_ <= $now + 3 * 86400) $risk['exp3']++;
                if ($lim > 0 && $used / $lim >= 0.9) $risk['near_limit']++;
            }
            if ($stt === 'limited') $risk['limited']++;
            if ($stt === 'expired') { $risk['expired_total']++; if ($e_ && $e_ >= $t0 && $e_ < $t1) { $risk['expired_unrenewed']++; $per[$rid]['expired_period']++; } }
        }
        $renewedBy = [];
        foreach ($q("SELECT reseller_id, COUNT(DISTINCT panel_id || ':' || username) n FROM events WHERE type='renew' AND ts>=? AND ts<?{$pClause} GROUP BY reseller_id", [$t0, $t1]) as $x) $renewedBy[(int)$x['reseller_id']] = (int)$x['n'];

        $rank = [];
        foreach ($q("SELECT r.id, r.username, r.name, r.price_gb, r.active,
            COALESCE(SUM(CASE WHEN e.type='create' THEN 1 ELSE 0 END),0) created,
            COALESCE(SUM(CASE WHEN e.type IN ('create','add_gb','renew','replace_volume') THEN e.gb ELSE 0 END),0) gb,
            COALESCE(SUM(CASE WHEN e.type='renew' THEN 1 ELSE 0 END),0) renewals,
            COALESCE(SUM(e.amount),0) amount,
            COALESCE((SELECT SUM(amount) FROM events x WHERE x.reseller_id=r.id AND x.ts>=? AND x.ts<?{$xClause}),0) prev_amount,
            COALESCE((SELECT SUM(amount) FROM events x WHERE x.reseller_id=r.id),0) - COALESCE((SELECT SUM(amount) FROM payments y WHERE y.reseller_id=r.id),0) balance,
            (SELECT MAX(ts) FROM logs l WHERE l.actor = 'همکار ' || r.username) last_action
            FROM resellers r LEFT JOIN events e ON e.reseller_id=r.id AND e.ts>=? AND e.ts<?{$eClause} GROUP BY r.id ORDER BY amount DESC", [$p0, $prevEnd, $t0, $t1]) as $x) {
            $rid = (int)$x['id']; $pl = $per[$rid] ?? ['accounts' => 0, 'active' => 0, 'used' => 0, 'sold' => 0, 'expired_period' => 0];
            $ru = $renewedBy[$rid] ?? 0; $base = $ru + $pl['expired_period'];
            $rank[] = ['id' => $rid, 'username' => $x['username'], 'name' => $x['name'], 'active' => (int)$x['active'], 'price_gb' => (int)$x['price_gb'],
                'created' => (int)$x['created'], 'gb' => round((float)$x['gb'], 2), 'renewals' => (int)$x['renewals'], 'amount' => (int)$x['amount'],
                'prev_amount' => (int)$x['prev_amount'], 'balance' => (int)$x['balance'], 'accounts' => $pl['accounts'], 'active_accounts' => $pl['active'],
                'usage_pct' => $pl['sold'] > 0 ? round($pl['used'] / $pl['sold'] * 100, 1) : null,
                'renew_rate' => $base > 0 ? round($ru / $base * 100) : null, 'last_action' => $x['last_action'] ? (int)$x['last_action'] : null];
        }
        $idle = array_values(array_map(fn($r) => $r['username'], array_filter($rank, fn($r) => $r['active'] && (!$r['last_action'] || $r['last_action'] < $now - 7 * 86400))));

        $baseAll = $cur['renewed_users'] + $risk['expired_unrenewed'];
        $cur['renew_rate'] = $baseAll > 0 ? round($cur['renewed_users'] / $baseAll * 100) : null;

        $usage = []; $hasHist = false; $pv = [];
        foreach ($q("SELECT ts, panel_id, username, used FROM snapshots WHERE ts>=? AND ts<?{$pClause} ORDER BY panel_id, username, ts", [$t0 - 86400, $t1 + 1]) as $row) {

            $k = acct_key((string)($row['panel_id'] ?? default_panel_id()), (string)$row['username']);
            $x1 = (int)$row['ts']; $cu = (int)$row['used'];
            if (isset($pv[$k])) {
                [$x0, $pu] = $pv[$k]; $dd = $cu >= $pu ? $cu - $pu : $cu; $span = max(1, $x1 - $x0);
                for ($tt = $x0, $g = 0; $tt < $x1 && $g < 400; $g++) {
                    $de = min($x1, (intdiv($tt + $offset, 86400) + 1) * 86400 - $offset);
                    if ($de > $t0) { $hasHist = true; $day = $dayKey($tt); $usage[$day] = ($usage[$day] ?? 0) + $dd * ($de - max($tt, $t0)) / $span; }
                    $tt = $de;
                }
            }
            $pv[$k] = [$x1, $cu];
        }
        $usageDaily = array_map(fn($r) => ['d' => $r['d'], 'bytes' => isset($usage[$r['d']]) ? (int)$usage[$r['d']] : null], $trend);

        $tiers = $q("SELECT gb, COUNT(*) n FROM events WHERE type='create' AND ts>=? AND ts<?{$pClause} GROUP BY gb ORDER BY n DESC LIMIT 8", [$t0, $t1]);
        $durs = $q("SELECT days, COUNT(*) n FROM events WHERE type='create' AND ts>=? AND ts<? AND days>0{$pClause} GROUP BY days ORDER BY n DESC LIMIT 8", [$t0, $t1]);
        $mix = $q("SELECT type, COUNT(*) n, ROUND(SUM(gb),2) gb, SUM(amount) amount
            FROM events WHERE ts>=? AND ts<?{$pClause} AND type IN ('create','renew','add_gb','replace_volume')
            GROUP BY type ORDER BY amount DESC", [$t0,$t1]);
        $act = $q("SELECT action, COUNT(*) n FROM logs WHERE ts>=? AND ts<? GROUP BY action ORDER BY n DESC", [$t0, $t1]);

        foreach ($servers as $pid=>&$server) {
            $server['available'] = !isset($GLOBALS['PANEL_ERRORS'][$pid]);
        }
        unset($server);
        ok(['servers'=>array_values($servers), 'mix'=>$mix, 'panel_warnings'=>$GLOBALS['PANEL_ERRORS']??[],
            'period' => ['t0' => $t0, 't1' => $t1, 'days' => $ndays, 'previous_start'=>$p0, 'previous_end'=>$prevEnd], 'cur' => $cur, 'prev' => $prev, 'trend' => $trend, 'rank' => $rank,
            'risk' => $risk + ['idle' => $idle], 'usage_daily' => $usageDaily, 'has_history' => $hasHist, 'tiers' => $tiers, 'durations' => $durs, 'by_action' => $act]);
    }
    case 'device_policy': {
        ok(['default_hwid_limit'=>default_device_limit()]);
    }

    case 'device_policy_save': {
        need_owner();
        if (!array_key_exists('limit',$in)) fail('سقف دستگاه را وارد کن.');
        $raw=$in['limit'];
        $limit=$raw===null||$raw===''?null:valid_int($raw,1,10000,'سقف دستگاه پیش‌فرض');
        $prior=default_device_limit();
        setting('default_hwid_limit',$limit===null?'':(string)$limit);
        $label=fn($n)=>$n===null?'پیروی از پنل مادر':(string)$n;
        logAct($A,'تغییر سقف پیش‌فرض دستگاه',$label($prior).' ← '.$label($limit));
        ok(['default_hwid_limit'=>$limit]);
    }

    case 'settings': {
        need_owner();
        $key = setting('cron_key'); if (!$key) { $key = bin2hex(random_bytes(12)); setting('cron_key', $key); }
        $last = (int)db()->query('SELECT COALESCE(MAX(ts),0) t FROM snapshots')->fetch()['t'];
        $since = time() - 86400;
        $fc = db()->prepare("SELECT COUNT(*) c FROM logs WHERE action='ورود ناموفق' AND ts>=?"); $fc->execute([$since]);
        $fl = db()->prepare("SELECT ts,detail,ip FROM logs WHERE action='ورود ناموفق' ORDER BY id DESC LIMIT 8"); $fl->execute();
        $snaps = (int)db()->query('SELECT COUNT(*) c FROM snapshots')->fetch()['c'];
        $panelsOut = [];
        foreach (panels_map() as $id => $pCfg) {
            $panelsOut[] = ['id' => $id, 'name' => $pCfg['name'], 'url' => $pCfg['url'], 'host' => $pCfg['host'], 'user' => $pCfg['user'], 'source' => $pCfg['source'] ?? 'config'];
        }
        ok([
            'default_hwid_limit' => default_device_limit(),
            'cron_key' => $key,
            'last_snapshot' => $last ?: null,
            'snapshots' => $snaps,
            'telegram' => ($CFG['telegram_bot_token'] ?? '') !== '',
            'failed_24h' => (int)$fc->fetch()['c'],
            'failed' => $fl->fetchAll(),
            'backups' => array_map(fn($x) => ['name' => basename($x), 'size' => filesize($x)], array_reverse(array_merge(glob(backup_dir() . '/panel-*.sqlite') ?: [],glob(backup_dir() . '/pre-upgrade-*.sqlite') ?: []))),
            'panel_url' => panel_cfg()['url'],
            'panels' => $panelsOut,
            'owner_user' => (string)$CFG['owner_user'],
            'broadcast' => broadcast_info(),
            'payment_card' => payment_card_info(),
            'trial_cfg' => trial_config(),
            'stock' => owner_stock_summary(),
        ]);
    }

    case 'history_export': {
        need_owner();
        $rows = db()->query('SELECT s.ts, s.panel_id, s.username, r.username AS reseller, s.used FROM snapshots s LEFT JOIN resellers r ON r.id=s.reseller_id ORDER BY s.ts DESC LIMIT 50000')->fetchAll();
        ok(['rows' => $rows]);
    }

    case 'backup_download': {
        need_owner();
        $name = (string)($in['name'] ?? '');
        if ($name==='config') {
            $file=getenv('RPANEL_CONFIG')?:__DIR__.'/config.php';
            if (!is_file($file)) fail('فایل تنظیمات پیدا نشد.',404);
            while (ob_get_level()>0) ob_end_clean();
            header('Content-Type: application/octet-stream');
            header('Cache-Control: no-store');
            header('Content-Disposition: attachment; filename="config.php"');
            readfile($file);
            exit;
        }
        $dir = backup_dir();
        $fresh = $name === '';
        if ($fresh) {
            $name = 'panel-' . gmdate('Y-m-d-His') . '.sqlite';
            $file = $dir . '/download-' . bin2hex(random_bytes(12)) . '.sqlite';
            register_shutdown_function(static function () use ($file): void {
                if (is_file($file)) @unlink($file);
            });
            backup_copy($file);
        } else {
            if (!preg_match('/^(?:panel-\d{4}-\d{2}-\d{2}|pre-upgrade-\d{4}-\d{2}-\d{2}-\d{6}-[a-f0-9]{8})\.sqlite$/D', $name)) fail('نام فایل پشتیبان معتبر نیست.', 400);
            $file = $dir . '/' . $name;
            if (!is_file($file)) fail('فایل پشتیبان پیدا نشد', 404);
        }
        logAct($A, 'دانلود پشتیبان', $name);
        while (ob_get_level() > 0) ob_end_clean();
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . filesize($file));
        readfile($file);
        exit;
    }

    case 'snapshot_now': {
        need_owner(); $n = snap_run(true); logAct($A, 'ثبت تاریخچه مصرف', "$n اکانت"); ok(['n' => $n]);
    }

    case 'test_panel': {
        need_owner();
        $fp = valid_panel_id($in['panel_id'] ?? 'all', true);
        $targetPids = $fp === 'all' ? array_keys(panels_map()) : [$fp];
        $results = [];
        foreach ($targetPids as $pid) {
            @unlink(data_dir() . '/' . pg_token_file($pid));
            $cfg = panel_cfg($pid);
            [$loginOk, $loginVal] = pg_login_try($pid);
            if (!$loginOk) {
                $results[] = ['id' => $pid, 'name' => $cfg['name'], 'url' => $cfg['url'], 'ok' => false, 'http' => 0, 'error' => $loginVal, 'system' => null];
                continue;
            }
            [$c, $sys] = pg('GET', '/api/system', null, $pid);
            $results[] = [
                'id' => $pid,
                'name' => $cfg['name'],
                'url' => $cfg['url'],
                'ok' => $c === 200,
                'http' => $c,
                'error' => $c === 200 ? null : "HTTP $c",
                'system' => $c === 200 ? $sys : null,
            ];
        }
        $summary = implode(' · ', array_map(fn($r) => $r['name'] . ':' . ($r['ok'] ? 'OK' : ($r['error'] ?? 'ERR')), $results));
        logAct($A, 'تست اتصال به پنل', $summary);
        if (count($results) === 1 && !$results[0]['ok']) {
            fail($results[0]['error'] ?: 'دریافت وضعیت پنل مادر ناموفق بود.', 502);
        }
        $first = $results[0] ?? null;
        ok(['results' => $results, 'http' => $first['http'] ?? 200, 'system' => $first['system'] ?? null]);
    }

    case 'test_telegram': {
        need_owner();
        if (($CFG['telegram_bot_token'] ?? '') === '') fail('تلگرام در config.php تنظیم نشده');
        try { notify('✅ تست گزارش تلگرام از ' . ($CFG['brand'] ?? '')); }
        catch (Throwable) { fail('ارسال پیام تست به تلگرام ناموفق بود.', 502); }
        ok();
    }

    default: fail('عملیات ناشناخته', 404);
    }
}

/* ───────────── UI ───────────── */
while (ob_get_level() > 0) ob_end_clean();
header('Content-Type: text/html; charset=utf-8');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
require __DIR__ . '/ui.php';
