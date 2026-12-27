<?php
declare(strict_types=1);

function data_dir(): string {
    global $CFG;
    $dir = rtrim((string)($CFG['data_dir'] ?? ''), '/\\');
    return $dir !== '' ? $dir : __DIR__ . '/data';
}

function normalize_panel_url(string $url): string {
    $u = trim($url);
    $u = preg_replace('/#.*$/', '', $u) ?? $u;
    $u = preg_replace('#/dashboard(?:/.*)?$#i', '', $u) ?? $u;
    return rtrim($u, '/');
}

function panels_map(bool $reset = false): array {
    static $map = null;
    if ($reset) $map = null;
    if ($map !== null) return $map;
    global $CFG;
    $map = [];
    if (!empty($CFG['panels']) && is_array($CFG['panels'])) {
        $idx = 1;
        foreach ($CFG['panels'] as $rawId => $item) {
            if (!is_array($item)) continue;
            $id = is_string($rawId) && preg_match('/^[A-Za-z0-9_-]{1,24}$/', $rawId) ? $rawId : ('p' . $idx);
            $url = normalize_panel_url((string)($item['url'] ?? $item['panel_url'] ?? ''));
            if ($url === '') continue;
            $host = (string)(parse_url($url, PHP_URL_HOST) ?: $id);
            $map[$id] = [
                'id'     => $id,
                'name'   => trim((string)($item['name'] ?? '')) ?: ('پنل ' . $idx . ' · ' . $host),
                'url'    => $url,
                'host'   => $host,
                'user'   => (string)($item['user'] ?? $item['panel_user'] ?? ''),
                'pass'   => (string)($item['pass'] ?? $item['panel_pass'] ?? ''),
                'source' => 'config',
            ];
            $idx++;
        }
    }
    if (!$map) {
        $url = normalize_panel_url((string)($CFG['panel_url'] ?? ''));
        $host = (string)(parse_url($url, PHP_URL_HOST) ?: 'p1');
        $map['p1'] = [
            'id'     => 'p1',
            'name'   => 'سرور اصلی' . ($host !== 'p1' ? ' · ' . $host : ''),
            'url'    => $url,
            'host'   => $host,
            'user'   => (string)($CFG['panel_user'] ?? ''),
            'pass'   => (string)($CFG['panel_pass'] ?? ''),
            'source' => 'config',
        ];
    }
    // Merge dynamically added/edited/disabled panels stored in SQLite settings
    if (function_exists('db') && empty($GLOBALS['IN_DB_INIT'])) {
        try {
            $q = db()->prepare("SELECT v FROM settings WHERE k='dynamic_panels'");
            $q->execute();
            $rawDyn = $q->fetchColumn();
            if (is_string($rawDyn) && $rawDyn !== '') {
                $dyn = json_decode($rawDyn, true);
                if (is_array($dyn)) {
                    foreach ($dyn as $rawId => $item) {
                        $id = (string)$rawId;
                        if (!preg_match('/^[A-Za-z0-9_-]{1,24}$/', $id) || !is_array($item)) continue;
                        if (!empty($item['deleted'])) {
                            unset($map[$id]);
                            continue;
                        }
                        $url = normalize_panel_url((string)($item['url'] ?? ''));
                        if ($url === '') continue;
                        $host = (string)(parse_url($url, PHP_URL_HOST) ?: $id);
                        $prev = $map[$id] ?? null;
                        $map[$id] = [
                            'id'     => $id,
                            'name'   => trim((string)($item['name'] ?? '')) ?: ($prev['name'] ?? $id),
                            'url'    => $url,
                            'host'   => $host,
                            'user'   => (string)($item['user'] ?? ($prev['user'] ?? '')),
                            'pass'   => ((string)($item['pass'] ?? '') !== '') ? (string)$item['pass'] : ($prev['pass'] ?? ''),
                            'source' => 'db',
                        ];
                    }
                }
            }
        } catch (Throwable) {
        }
    }
    return $map;
}

function default_panel_id(): string {
    $m = panels_map();
    return (string)array_key_first($m);
}

function valid_panel_id(mixed $pid, bool $allowAll = false): string {
    if ($allowAll && ($pid === 'all' || $pid === '' || $pid === null)) return 'all';
    if ($pid === null || $pid === '') return default_panel_id();
    $id = (string)$pid;
    $m = panels_map();
    if (!isset($m[$id])) fail('سرور انتخاب‌شده معتبر نیست.', 400);
    return $id;
}

function panel_cfg(?string $pid = null): array {
    $m = panels_map();
    $id = ($pid !== null && $pid !== '' && $pid !== 'all') ? valid_panel_id($pid) : default_panel_id();
    return $m[$id];
}

function acct_key(string $pid, string $username): string {
    return $pid . ':' . $username;
}

function reseller_panel_groups(array $r): array {
    $allPanels = panels_map();
    $def = default_panel_id();
    $raw = trim((string)($r['panel_groups'] ?? ''));
    if ($raw !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $out = [];
            foreach ($decoded as $pid => $gids) {
                if (!isset($allPanels[(string)$pid]) || !is_array($gids)) continue;
                $clean = array_values(array_unique(array_filter(array_map('intval', $gids), fn($v) => $v > 0)));
                if ($clean) $out[(string)$pid] = $clean;
            }
            return $out;
        }
    }
    $legacy = array_values(array_unique(array_filter(array_map('intval', explode(',', (string)($r['group_ids'] ?? ''))), fn($v) => $v > 0)));
    return $legacy ? [$def => $legacy] : [];
}

function reseller_allowed_groups(array $r, string $pid): array {
    $pg = reseller_panel_groups($r);
    return $pg[$pid] ?? [];
}

function reseller_allowed_panels(array $r): array {
    $pg = reseller_panel_groups($r);
    $pids = array_keys($pg);
    if (function_exists('db')) {
        $q = db()->prepare('SELECT DISTINCT panel_id FROM accounts WHERE reseller_id=?');
        $q->execute([(int)$r['id']]);
        foreach ($q->fetchAll() as $row) {
            $p = (string)$row['panel_id'];
            if (isset(panels_map()[$p]) && !in_array($p, $pids, true)) $pids[] = $p;
        }
    }
    if (!$pids) $pids = [default_panel_id()];
    return $pids;
}

function reseller_panel_prices(array $r): array {
    $allPanels = panels_map();
    $fallback = max(0, (int)($r['price_gb'] ?? 0));
    $decoded = [];
    $raw = trim((string)($r['panel_prices'] ?? ''));
    if ($raw !== '') {
        $j = json_decode($raw, true);
        if (is_array($j)) $decoded = $j;
    }
    $out = [];
    foreach ($allPanels as $pid => $_cfg) {
        if (array_key_exists($pid, $decoded) && is_numeric($decoded[$pid]) && (int)$decoded[$pid] >= 0) {
            $out[$pid] = (int)$decoded[$pid];
        } else {
            $out[$pid] = $fallback;
        }
    }
    return $out;
}

function reseller_price_gb(?array $r, ?string $pid = null): int {
    if (!$r) return 0;
    $panel = ($pid !== null && $pid !== '' && $pid !== 'all') ? valid_panel_id($pid) : default_panel_id();
    $map = reseller_panel_prices($r);
    return (int)($map[$panel] ?? $r['price_gb'] ?? 0);
}

function public_panels(?array $m = null): array {
    $all = panels_map();
    $allowed = null;
    $pg = [];
    $r = null;
    $isReseller = $m && ($m['role'] ?? '') === 'reseller';
    if ($isReseller) {
        $r = reseller_row((int)$m['id']);
        $allowed = reseller_allowed_panels($r);
        $pg = reseller_panel_groups($r);
    }
    $list = [];
    foreach ($all as $id => $cfg) {
        if ($allowed !== null && !in_array($id, $allowed, true)) continue;
        $item = [
            'id'         => $id,
            'name'       => $cfg['name'],
            'host'       => $isReseller ? '' : $cfg['host'],
            'can_create' => $allowed === null ? true : !empty($pg[$id] ?? []),
            'load'       => function_exists('panel_load_hint') ? panel_load_hint($id) : ['label' => '', 'tone' => ''],
        ];
        if ($isReseller && $r) {
            $item['price_gb'] = has_permission($m, 'finance') ? reseller_price_gb($r, $id) : null;
        }
        $list[] = $item;
    }
    return $list;
}

function read_cache(string $name, int $ttl): ?array {
    $file = data_dir() . '/' . $name;
    $mtime = @filemtime($file);
    if ($mtime === false || time() - $mtime >= $ttl) return null;
    $data = json_decode((string)@file_get_contents($file), true);
    return is_array($data) ? $data : null;
}

function write_cache(string $name, array $data): void {
    $dir = data_dir();
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    $target = $dir . '/' . $name;
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    if (!is_string($json)) return;
    $tmp = $dir . '/.tmp-' . bin2hex(random_bytes(6)) . '.json';
    try {
        if (@file_put_contents($tmp, $json) !== false && @rename($tmp, $target)) {
            return;
        }
    } catch (Throwable) {
    } finally {
        if (is_file($tmp)) @unlink($tmp);
    }
    if (@file_put_contents($target, $json, LOCK_EX) === false) {
        @file_put_contents($target, $json);
    }
}

function invalidate_users_cache(?string $pid = null): void {
    $dir = data_dir();
    if (is_file("$dir/users-v7.json")) @unlink("$dir/users-v7.json");
    if ($pid !== null && $pid !== '' && $pid !== 'all') {
        foreach (["$dir/users-v8-$pid.json", "$dir/sys-v8-$pid.json"] as $f) {
            if (is_file($f)) @unlink($f);
        }
        return;
    }
    foreach (['users-v8-*.json', 'sys-v8-*.json'] as $pat) {
        foreach (glob("$dir/$pat") ?: [] as $f) @unlink($f);
    }
}

function lock_changes(): void {
    static $file;
    if ($file) return;
    db();
    $file = @fopen(data_dir() . '/changes.lock', 'c');
    if (!$file || !function_exists('flock')) return;
    $until = microtime(true) + 3.5;
    do {
        if (@flock($file, LOCK_EX | LOCK_NB)) return;
        usleep(50000);
    } while (microtime(true) < $until);
    // On NFS hosts where advisory flock is unavailable (ENOLCK), allow SQLite busy_timeout to serialize writes
}

function valid_int(mixed $value, int $min, int $max, string $label): int {
    $number = filter_var($value, FILTER_VALIDATE_INT);
    if ($number === false || $number < $min || $number > $max) fail("$label نامعتبر است.");
    return $number;
}

function valid_gb(mixed $value, bool $allowNegative = false): float {
    if (!is_numeric($value)) fail('حجم نامعتبر است.');
    $number = (float)$value;
    if (!is_finite($number) || (!$allowNegative && $number < 0) || abs($number) > 10000000) fail('حجم نامعتبر است.');
    if ($number != 0 && gb2b($number) === 0) fail('حجم واردشده کمتر از یک بایت است.');
    return $number;
}

const ACCOUNT_DETAIL_PERMISSIONS = ['groups_view','groups_edit','proxy_view','clients','devices','device_limit','next_plan'];
const RESELLER_PERMISSIONS = ['accounts','links','usage','finance','receipt','branding','create','volume','renew_time','renew_volume','status','note','reset','revoke','delete',...ACCOUNT_DETAIL_PERMISSIONS];

function legacy_permissions(array $old): array {
    $ret=['accounts','links','usage','finance','receipt','branding'];
    foreach (['create','reset','revoke','delete'] as $key) if (in_array($key,$old,true)) $ret[]=$key;
    if (in_array('edit',$old,true)) {
        array_push($ret,'volume','renew_time','status','note');
        if (in_array('reset',$old,true)) $ret[]='renew_volume';
    }
    return $ret;
}

function encode_permissions(mixed $in): string {
    if (!is_array($in)) fail('دسترسی‌های همکار نامعتبر است.');
    if (in_array('edit',$in,true)) $in=legacy_permissions($in);
    return json_encode(['v'=>2,'keys'=>array_values(array_intersect(RESELLER_PERMISSIONS,array_filter($in,'is_string')))],JSON_THROW_ON_ERROR);
}

function reseller_permissions(array $r): array {
    $raw=$r['permissions']??'';
    if ($raw==='') return array_values(array_diff(RESELLER_PERMISSIONS,ACCOUNT_DETAIL_PERMISSIONS));
    $json=json_decode($raw,true);
    if (!is_array($json)) return [];
    if (array_is_list($json)) return legacy_permissions($json);
    return array_values(array_intersect(RESELLER_PERMISSIONS,array_filter($json['keys']??[],'is_string')));
}

function has_permission(array $m,string $permission): bool {
    return $m['role']==='owner'||in_array($permission,reseller_permissions(reseller_row((int)$m['id'])),true);
}

function require_permission(array $m, string $permission): void {
    if ($m['role'] === 'owner') return;
    $r = reseller_row($m['id']);
    if (!in_array($permission, reseller_permissions($r), true)) fail('دسترسی انجام این عملیات را ندارید.', 403);
}

function owner_session_version(): string {
    global $CFG;
    $verifier = !empty($CFG['owner_password_hash']) ? $CFG['owner_password_hash'] : ($CFG['owner_password'] ?? '');
    return hash('sha256', $CFG['owner_user'] . '|' . $verifier);
}

function session_identity(array $m): array {
    return array_intersect_key($m, array_flip(['role','username','id']));
}

function session_brand(array $m): array {
    $r = reseller_row($m['id']);
    $fin = has_permission($m, 'finance');
    return public_brand($r) + [
        'permissions' => reseller_permissions($r),
        'volume_mode' => $r['volume_mode'],
        'sales_hold'  => (bool)$r['sales_hold'],
        'published_plans_only' => (bool)$r['published_plans_only'],
        'panel_groups' => reseller_panel_groups($r),
        'price_gb'     => $fin ? (int)$r['price_gb'] : 0,
        'panel_prices' => $fin ? reseller_panel_prices($r) : [],
        'daily_trial_limit' => max(0, (int)($r['daily_trial_limit'] ?? 3)),
        'trials_today' => function_exists('reseller_trials_today') ? reseller_trials_today((int)$r['id']) : 0,
        'has_api_key' => trim((string)($r['api_key'] ?? '')) !== '',
        'api_key' => trim((string)($r['api_key'] ?? '')),
    ];
}

function queue_notice(string $message): void {
    global $CFG;
    if (empty($CFG['telegram_bot_token']) || empty($CFG['telegram_chat_id'])) return;
    register_shutdown_function(function () use ($message): void {
        try {
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
            notify($message);
        } catch (Throwable) {
            error_log('rpanel: Telegram delivery failed');
        }
    });
}

function default_device_limit(): ?int {
    $value=setting('default_hwid_limit');
    return $value===null||$value===''?null:(int)$value;
}

function extension_days(mixed $value, array $cur): int {
    $zone = new DateTimeZone('Asia/Tehran');
    $date = is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d',$value,$zone) : false;
    if (!$date || $date->format('Y-m-d') !== $value) fail('تاریخ انتخابی نامعتبر است.');
    $base = max(time(),exp_ts($cur['expire']??null)??0);
    $start = (new DateTimeImmutable('@'.$base))->setTimezone($zone)->setTime(0,0);
    return valid_int($start->diff($date)->format('%r%a'),1,3650,'مدت افزایش زمان');
}

function apply_owner_user_fields(array $in, array &$body, array &$desc): void {
    if (isset($in['group_ids'])) {
        if (!is_array($in['group_ids']) || !$in['group_ids']) fail('حداقل یک گروه انتخاب کنید.');
        $body['group_ids'] = array_values(array_unique(array_map(
            fn($id) => valid_int($id, 1, PHP_INT_MAX, 'شناسه گروه'), $in['group_ids']
        )));
        $desc[] = 'گروه‌ها';
    }
    if (isset($in['expire_date'])) {
        if (isset($body['expire'])) fail('یکی از روش‌های تنظیم انقضا را انتخاب کنید.');
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$in['expire_date'], new DateTimeZone('Asia/Tehran'));
        if (!$date || $date->format('Y-m-d') !== $in['expire_date']) fail('تاریخ انقضا نامعتبر است.');
        $body['expire'] = gmdate('Y-m-d\TH:i:s\Z', $date->setTime(23, 59, 59)->getTimestamp());
        $desc[] = 'تاریخ انقضا';
    }
    if (isset($in['reset_strategy'])) {
        if (!in_array($in['reset_strategy'], ['no_reset','day','week','month','year'], true)) fail('چرخه ریست نامعتبر است.');
        $body['data_limit_reset_strategy'] = $in['reset_strategy'];
        $desc[] = 'چرخه ریست';
    }
    if (isset($in['hwid_limit'])) {
        $body['hwid_limit'] = valid_int($in['hwid_limit'], 0, 10000, 'سقف دستگاه');
        $desc[] = 'سقف دستگاه';
    }
}

function validate_account_name(string $name, string $label = 'نام کاربری'): void {
    $length = strlen($name);
    if ($name === '') fail("$label را وارد کنید.");
    if (!preg_match('/^[A-Za-z0-9_@.\-]+$/D', $name)) {
        fail("$label فقط می‌تواند حروف انگلیسی، عدد و علامت‌های - _ @ . داشته باشد. فاصله و حروف فارسی مجاز نیستند.");
    }
    if ($length < 3 || $length > 128) fail("$label باید ۳ تا ۱۲۸ کاراکتر باشد.");
    if (preg_match('/[-_@.]{2,}/', $name)) fail("در $label دو علامت کنار هم مجاز نیست. نمونه مجاز: arya-1405");
}

function new_account_name(array $m, mixed $input): string {
    if (!is_string($input)) fail('نام کاربری را وارد کنید.');
    $name = trim($input);
    if ($name === '') fail('نام کاربری را وارد کنید.');
    if ($m['role'] === 'reseller') {
        $prefix = reseller_row($m['id'])['prefix'];
        if ($prefix !== '') $name = $prefix . '_' . $name;
    }
    validate_account_name($name);
    return $name;
}

function create_upstream_account(array $body, string $pid): array {
    [$status, $data] = pg('POST', '/api/user', $body, $pid);
    if ($status >= 200 && $status < 300 && isset($data['username'])) return $data;
    $detail = $data['detail'] ?? '';
    $message = is_array($detail) ? json_encode($detail, JSON_UNESCAPED_UNICODE) : (string)$detail;
    $pName = panel_cfg($pid)['name'];
    if ($status === 409 || ($status >= 400 && $status < 500 && preg_match('/already exists|duplicate|already in use|already taken/i', $message))) {
        fail("این نام کاربری قبلاً در «{$pName}» ثبت شده است. یک نام دیگر انتخاب کنید.", 409);
    }
    if ($status >= 400 && $status < 500 && stripos($message, 'username') !== false) {
        fail("پنل مادر ({$pName}) این نام کاربری را نپذیرفت. نامی با حروف انگلیسی یا عدد و بدون علامت‌های پشت‌سرهم وارد کنید.");
    }
    if ($status === 403) fail("حساب اتصال به «{$pName}» اجازه ساخت اکانت ندارد.", 403);
    if ($status >= 400 && $status < 500) fail("پنل مادر ({$pName}) ساخت اکانت را رد کرد. گروه، حجم و مدت را بررسی کنید.");
    fail("ساخت اکانت در «{$pName}» تأیید نشد. قبل از تلاش دوباره، فهرست اکانت‌ها یا وضعیت نام را بررسی کنید.", 502);
}

function require_finite_account(array $u): void {
    if ((int)($u['data_limit'] ?? 0) <= 0 || exp_ts($u['expire'] ?? null) === null) {
        fail('این اکانت حجم یا مدت نامحدود دارد. ابتدا مدیر باید هر دو را محدود کند.');
    }
}
