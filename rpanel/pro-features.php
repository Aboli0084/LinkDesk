<?php
declare(strict_types=1);

function install_pro(PDO $p): void {
    $p->exec("CREATE TABLE IF NOT EXISTS stock_readings(
        panel_id TEXT PRIMARY KEY, ts INTEGER NOT NULL, counters TEXT NOT NULL,
        bytes INTEGER NOT NULL, gaps INTEGER NOT NULL, error TEXT NOT NULL)");
    col_add($p, 'resellers', 'daily_trial_limit', 'INTEGER NOT NULL DEFAULT 3');
    col_add($p, 'resellers', 'api_key', "TEXT NOT NULL DEFAULT ''");
    col_add($p, 'accounts', 'is_trial', 'INTEGER NOT NULL DEFAULT 0');
    $p->exec("CREATE TABLE IF NOT EXISTS tickets(
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        reseller_id INTEGER NOT NULL,
        panel_id TEXT NOT NULL DEFAULT '',
        username TEXT NOT NULL DEFAULT '',
        subject TEXT NOT NULL,
        message TEXT NOT NULL,
        reply TEXT NOT NULL DEFAULT '',
        status TEXT NOT NULL DEFAULT 'open',
        created INTEGER NOT NULL,
        updated INTEGER NOT NULL)");
    $p->exec('CREATE INDEX IF NOT EXISTS tickets_reseller_idx ON tickets(reseller_id, status)');
    $p->exec("CREATE TABLE IF NOT EXISTS owner_stock_entries(
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        ts INTEGER NOT NULL,
        panel_id TEXT NOT NULL DEFAULT 'all',
        gb REAL NOT NULL,
        kind TEXT NOT NULL DEFAULT 'purchase',
        note TEXT NOT NULL DEFAULT '')");
    $p->exec('CREATE INDEX IF NOT EXISTS stock_panel_idx ON owner_stock_entries(panel_id, ts)');
    $p->exec("CREATE TABLE IF NOT EXISTS owner_alerts(
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        ts INTEGER NOT NULL,
        panel_id TEXT NOT NULL DEFAULT 'all',
        kind TEXT NOT NULL DEFAULT 'stock',
        title TEXT NOT NULL,
        body TEXT NOT NULL,
        seen INTEGER NOT NULL DEFAULT 0)");
    $p->exec('CREATE INDEX IF NOT EXISTS alerts_seen_idx ON owner_alerts(seen, id)');
    $p->exec("CREATE TABLE IF NOT EXISTS customer_contacts(
        panel_id TEXT NOT NULL,
        username TEXT NOT NULL,
        full_name TEXT NOT NULL DEFAULT '',
        phone TEXT NOT NULL DEFAULT '',
        telegram TEXT NOT NULL DEFAULT '',
        updated INTEGER NOT NULL DEFAULT 0,
        PRIMARY KEY (panel_id, username))");
}

function normalize_phone_digits(string $s): string {
    $fa = ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹','٠','١','٢','٣','٤','٥','٦','٧','٨','٩'];
    $en = ['0','1','2','3','4','5','6','7','8','9','0','1','2','3','4','5','6','7','8','9'];
    $s = str_replace($fa, $en, trim($s));
    return mb_substr(preg_replace('/[^0-9+ \-]/', '', $s) ?? '', 0, 24);
}

function save_customer_contact(string $pid, string $username, mixed $fullName, mixed $phone, mixed $telegram = ''): void {
    $pid = valid_panel_id($pid);
    $username = trim($username);
    if ($username === '') return;
    $name = mb_substr(trim((string)($fullName ?? '')), 0, 80);
    $ph = normalize_phone_digits((string)($phone ?? ''));
    $tg = mb_substr(trim((string)($telegram ?? '')), 0, 64);
    if ($name === '' && $ph === '' && $tg === '') {
        db()->prepare('DELETE FROM customer_contacts WHERE panel_id=? AND username=?')->execute([$pid, $username]);
        return;
    }
    db()->prepare('INSERT OR REPLACE INTO customer_contacts(panel_id,username,full_name,phone,telegram,updated) VALUES(?,?,?,?,?,?)')
        ->execute([$pid, $username, $name, $ph, $tg, time()]);
}

function customer_contacts_map(?string $fp = null): array {
    $where = ($fp !== null && $fp !== '' && $fp !== 'all') ? (' WHERE panel_id=' . db()->quote(valid_panel_id($fp))) : '';
    $map = [];
    foreach (db()->query('SELECT panel_id, username, full_name, phone, telegram FROM customer_contacts' . $where)->fetchAll() as $r) {
        $map[acct_key((string)$r['panel_id'], (string)$r['username'])] = [
            'customer_name' => (string)$r['full_name'],
            'customer_phone' => (string)$r['phone'],
            'customer_telegram' => (string)$r['telegram'],
        ];
    }
    return $map;
}

function get_customer_contact(string $pid, string $username): array {
    $q = db()->prepare('SELECT full_name, phone, telegram FROM customer_contacts WHERE panel_id=? AND username=?');
    $q->execute([valid_panel_id($pid), $username]);
    $r = $q->fetch();
    return [
        'customer_name' => (string)($r['full_name'] ?? ''),
        'customer_phone' => (string)($r['phone'] ?? ''),
        'customer_telegram' => (string)($r['telegram'] ?? ''),
    ];
}

function stock_config(): array {
    $step = (float)(setting('stock_step_gb') ?? 50);
    $warn = (float)(setting('stock_warn_gb') ?? 70);
    if (!is_finite($step) || $step < 1 || $step > 100000) $step = 50.0;
    if (!is_finite($warn) || $warn < 1 || $warn > 100000) $warn = 70.0;
    return ['step_gb' => round($step, 2), 'warn_gb' => round($warn, 2)];
}

function owner_stock_remaining(string $scope = 'all'): float {
    if ($scope === 'all') {
        $v = db()->query('SELECT COALESCE(SUM(gb),0) FROM owner_stock_entries')->fetchColumn();
        return round((float)$v, 2);
    }
    $q = db()->prepare('SELECT COALESCE(SUM(gb),0) FROM owner_stock_entries WHERE panel_id=?');
    $q->execute([$scope]);
    return round((float)$q->fetchColumn(), 2);
}

function owner_stock_has_pool(?string $pid = null): string {
    // If owner tracks per-panel stock for $pid, use $pid; else if owner has global 'all' stock, use 'all'; else ''
    if ($pid !== null && $pid !== '' && $pid !== 'all') {
        $q = db()->prepare("SELECT 1 FROM owner_stock_entries WHERE panel_id=? AND kind='purchase' LIMIT 1");
        $q->execute([$pid]);
        if ($q->fetchColumn()) return $pid;
    }
    $hasAll = db()->query("SELECT 1 FROM owner_stock_entries WHERE panel_id='all' AND kind='purchase' LIMIT 1")->fetchColumn();
    return $hasAll ? 'all' : '';
}

function owner_push_alert(string $pid, string $kind, string $title, string $body): void {
    db()->prepare('INSERT INTO owner_alerts(ts,panel_id,kind,title,body,seen) VALUES(?,?,?,?,?,0)')
        ->execute([time(), $pid, $kind, $title, $body]);
    queue_notice("⚠️ {$title}\n{$body}");
}

function stock_charge_usage(string $pid, float $gb, string $note = ''): void {
    if ($gb <= 0) return;
    $scope = $pid;
    if ($scope === '') return;
    $before = owner_stock_remaining($scope);
    db()->prepare('INSERT INTO owner_stock_entries(ts,panel_id,gb,kind,note) VALUES(?,?,?,?,?)')
        ->execute([time(), $scope, -$gb, 'usage', mb_substr($note, 0, 140)]);
    $after = round($before - $gb, 2);
    $cfg = stock_config();
    $step = $cfg['step_gb'];
    $warn = $cfg['warn_gb'];
    $scopeName = $scope === 'all' ? 'کل موجودی حجم' : ('موجودی حجم ' . (panels_map()[$scope]['name'] ?? $scope));

    // 1. Check critical low-stock threshold (e.g. <= 70 GB)
    $warnKey = 'stock_warned_' . $scope;
    if ($after <= $warn && setting($warnKey) !== '1') {
        setting($warnKey, '1');
        $remTxt = max(0, round($after, 1)) . ' GB';
        owner_push_alert(
            $scope,
            'stock_low',
            "هشدار کمبود {$scopeName}",
            "موجودی حجم شما به {$remTxt} رسید (کمتر از آستانه {$warn} GB). لطفاً برای خرید حجم جدید اقدام کنید."
        );
    }

    // 2. Check periodic milestone steps (e.g. every 50 GB downward: 450, 400, 350, ..., 100, 50)
    $bucketKey = 'stock_bucket_' . $scope;
    $prevBucket = setting($bucketKey);
    $curBucket = (int)floor(max(0, $after) / $step);
    $beforeBucket = (int)floor(max(0, $before) / $step);
    $refBucket = $prevBucket !== null ? (int)$prevBucket : $beforeBucket;
    if ($curBucket < $refBucket) {
        setting($bucketKey, (string)$curBucket);
        $remTxt = max(0, round($after, 1)) . ' GB';
        owner_push_alert(
            $scope,
            'stock_step',
            "گزارش پله‌ای {$scopeName}",
            "موجودی حجم شما از پله " . (($curBucket + 1) * $step) . " GB عبور کرد و اکنون {$remTxt} باقی مانده است."
        );
    }
}

function owner_stock_summary(): array {
    $pm = panels_map();
    $cfg = stock_config();
    $totalRem = owner_stock_remaining('all');
    $purchased = (float)db()->query("SELECT COALESCE(SUM(CASE WHEN kind='purchase' THEN gb ELSE 0 END),0) FROM owner_stock_entries")->fetchColumn();
    $consumed = (float)db()->query("SELECT COALESCE(SUM(CASE WHEN kind='usage' THEN -gb ELSE 0 END),0) FROM owner_stock_entries")->fetchColumn();
    $byPanel = [];
    foreach (db()->query("SELECT panel_id, COALESCE(SUM(gb),0) rem, COALESCE(SUM(CASE WHEN kind='purchase' THEN gb ELSE 0 END),0) added, COALESCE(SUM(CASE WHEN kind='usage' THEN -gb ELSE 0 END),0) used FROM owner_stock_entries GROUP BY panel_id")->fetchAll() as $row) {
        $pid = (string)$row['panel_id'];
        $byPanel[] = [
            'panel_id' => $pid,
            'name' => $pid === 'all' ? 'موجودی تجمیعی کل سرورها' : ($pm[$pid]['name'] ?? $pid),
            'remaining' => round((float)$row['rem'], 2),
            'added' => round((float)$row['added'], 2),
            'used' => round((float)$row['used'], 2),
            'low' => (float)$row['rem'] <= $cfg['warn_gb'],
        ];
    }
    $readings = [];
    foreach (db()->query('SELECT panel_id,ts,bytes,gaps,error FROM stock_readings') as $row) {
        $readings[$row['panel_id']] = $row;
    }
    $usage = [];
    foreach ($pm as $pid=>$config) {
        $usage[] = ['name'=>$config['name'], 'panel_id'=>$pid, 'scope'=>owner_stock_has_pool($pid)]
          + ($readings[$pid] ?? ['ts'=>0,'bytes'=>0,'gaps'=>0,'error'=>'']);
    }
    $recent = db()->query('SELECT id, ts, panel_id, gb, kind, note FROM owner_stock_entries ORDER BY id DESC LIMIT 25')->fetchAll();
    foreach ($recent as &$e) {
        $pid = (string)$e['panel_id'];
        $e['panel_name'] = $pid === 'all' ? 'همه سرورها' : ($pm[$pid]['name'] ?? $pid);
    }
    unset($e);
    $unseen = (int)db()->query('SELECT COUNT(*) FROM owner_alerts WHERE seen=0')->fetchColumn();
    return [
        'has_stock' => $purchased > 0,
        'remaining' => round($totalRem, 2),
        'purchased' => round($purchased, 2),
        'consumed' => round($consumed, 2),
        'low' => $purchased > 0 && $totalRem <= $cfg['warn_gb'],
        'by_panel' => $byPanel,
        'usage' => $usage,
        'recent' => $recent,
        'config' => $cfg,
        'unseen_alerts' => $unseen,
    ];
}

function trial_config(): array {
    $gb = (float)(setting('trial_gb') ?? 1);
    $hours = (int)(setting('trial_hours') ?? 24);
    if (!is_finite($gb) || $gb <= 0 || $gb > 50) $gb = 1.0;
    if ($hours < 1 || $hours > 168) $hours = 24;
    return ['gb' => round($gb, 2), 'hours' => $hours];
}

function reseller_trials_today(int $rid): int {
    if ($rid <= 0) return 0;
    $zone = new DateTimeZone('Asia/Tehran');
    $start = (new DateTimeImmutable('today', $zone))->getTimestamp();
    $q = db()->prepare("SELECT COUNT(*) FROM events WHERE reseller_id=? AND type='trial' AND ts>=?");
    $q->execute([$rid, $start]);
    return (int)$q->fetchColumn();
}

function broadcast_info(): array {
    $text = trim((string)(setting('broadcast_text') ?? ''));
    $type = (string)(setting('broadcast_type') ?? 'info');
    if (!in_array($type, ['info', 'ok', 'warn'], true)) $type = 'info';
    return ['text' => $text, 'type' => $type];
}

function payment_card_info(): array {
    return [
        'number' => trim((string)(setting('card_number') ?? '')),
        'holder' => trim((string)(setting('card_holder') ?? '')),
        'bank'   => trim((string)(setting('card_bank') ?? '')),
    ];
}

function panel_load_hint(string $pid): array {
    $sys = read_cache("sys-v8-$pid.json", 300);
    if (!is_array($sys)) return ['label' => '', 'tone' => ''];
    $cpu = isset($sys['cpu_usage']) ? (float)$sys['cpu_usage'] : null;
    if ($cpu === null) return ['label' => 'آماده و آنلاین', 'tone' => 'ok'];
    if ($cpu < 45) return ['label' => 'سبک و پرسرعت', 'tone' => 'ok'];
    if ($cpu < 78) return ['label' => 'بار متعادل', 'tone' => 'warn'];
    return ['label' => 'پرمصرف', 'tone' => 'bad'];
}

function open_tickets_count(?array $m = null): int {
    if (!$m) return 0;
    if (($m['role'] ?? '') === 'owner') {
        return (int)db()->query("SELECT COUNT(*) FROM tickets WHERE status='open'")->fetchColumn();
    }
    $q = db()->prepare("SELECT COUNT(*) FROM tickets WHERE reseller_id=? AND status='open'");
    $q->execute([(int)$m['id']]);
    return (int)$q->fetchColumn();
}

function renewal_forecast(array $users, ?string $fp = null): array {
    $now = time();
    $own = own_ids(null, $fp);
    $resellers = [];
    foreach (db()->query('SELECT id, price_gb, panel_prices FROM resellers')->fetchAll() as $r) {
        $resellers[(int)$r['id']] = $r;
    }
    $c7 = 0; $rev7 = 0; $c30 = 0; $rev30 = 0;
    foreach ($users as $u) {
        $st = (string)($u['status'] ?? '');
        if ($st !== 'active' && $st !== 'limited') continue;
        $exp = exp_ts($u['expire'] ?? null);
        if (!$exp || $exp <= $now) continue;
        $diff = $exp - $now;
        if ($diff > 30 * 86400) continue;
        $pid = (string)($u['panel_id'] ?? default_panel_id());
        $k = acct_key($pid, (string)$u['username']);
        $rid = $own[$k] ?? 0;
        $limGb = ((int)($u['data_limit'] ?? 0)) / 1073741824;
        if ($limGb <= 0) $limGb = 30.0;
        $unitPrice = ($rid && isset($resellers[$rid])) ? reseller_price_gb($resellers[$rid], $pid) : 0;
        $est = (int)round($limGb * $unitPrice);
        $c30++;
        $rev30 += $est;
        if ($diff <= 7 * 86400) {
            $c7++;
            $rev7 += $est;
        }
    }
    return ['d7_count' => $c7, 'd7_amount' => $rev7, 'd30_count' => $c30, 'd30_amount' => $rev30];
}

function handle_reseller_api(): void {
    header('Cache-Control: no-store');
    $act = trim((string)($_GET['rapi'] ?? ''));
    $key = trim((string)($_SERVER['HTTP_X_API_KEY'] ?? ($_GET['key'] ?? '')));
    if ($key === '' || strlen($key) < 16) fail('کلید API معتبر ارسال نشده است (هدر X-API-Key).', 401);
    $q = db()->prepare('SELECT * FROM resellers WHERE api_key=? AND active=1 AND archived=0 LIMIT 1');
    $q->execute([$key]);
    $r = $q->fetch();
    if (!$r) fail('کلید API نامعتبر یا غیرفعال است.', 401);
    if (!empty($r['sales_hold'])) fail('فروش این همکار موقتاً متوقف است.', 423);

    $m = ['role' => 'reseller', 'username' => $r['username'], 'id' => (int)$r['id'], 'version' => (int)$r['session_version']];
    $A = 'API همکار ' . $r['username'];
    $in = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $raw = json_decode((string)file_get_contents('php://input'), true);
        if (is_array($raw)) $in = $raw;
    }

    switch ($act) {
    case 'me': {
        $rid = (int)$r['id'];
        $panels = public_panels($m);
        ok([
            'username' => $r['username'],
            'name' => $r['name'],
            'balance' => net_debt($rid),
            'panel_prices' => reseller_panel_prices($r),
            'panel_groups' => reseller_panel_groups($r),
            'panels' => $panels,
            'trials_today' => reseller_trials_today($rid),
            'daily_trial_limit' => (int)($r['daily_trial_limit'] ?? 3),
        ]);
    }
    case 'info': {
        $name = trim((string)($in['username'] ?? $_GET['username'] ?? ''));
        if ($name === '') fail('username الزامی است.');
        $pid = resolve_account_panel($name, $in['panel_id'] ?? $_GET['panel_id'] ?? null, $m);
        assert_access($m, $name, $pid);
        $u = pg_ok('GET', scoped_user_path($m, $name, $pid), null, $pid);
        $sub = sub_url($u, $pid);
        ok(['account' => norm_user($u, [], $pid), 'subscription_url' => $sub, 'token' => sub_token($sub)]);
    }
    case 'create': {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail('از متد POST استفاده کنید.', 405);
        lock_changes();
        require_permission($m, 'accounts');
        require_permission($m, 'create');
        $pid = valid_panel_id($in['panel_id'] ?? default_panel_id());
        $allowed = reseller_allowed_groups($r, $pid);
        if (!$allowed) fail('گروه مجاز در این سرور برای حساب شما فعال نیست.', 403);
        $name = new_account_name($m, $in['username'] ?? '');
        $gb = valid_gb($in['gb'] ?? 0);
        if ($gb <= 0) fail('حجم باید بیشتر از صفر باشد.');
        $days = 30;
        $gids = isset($in['group_ids']) && is_array($in['group_ids'])
            ? array_values(array_intersect(array_map('intval', $in['group_ids']), $allowed))
            : [$allowed[0]];
        if (!$gids) $gids = [$allowed[0]];
        if ($r['max_gb'] > 0) {
            $c = db()->prepare('SELECT COALESCE(SUM(gb),0) FROM accounts WHERE reseller_id=?');
            $c->execute([(int)$r['id']]);
            if ((float)$c->fetchColumn() + $gb > (float)$r['max_gb']) fail('سقف حجم فروش شما پر شده است.', 409);
        }
        $price = reseller_price_gb($r, $pid);
        $amount = (int)round($gb * $price);
        $debit = volume_debit($r, gb2b($gb));
        $body = [
            'username' => $name,
            'status' => 'active',
            'data_limit' => gb2b($gb),
            'expire' => gmdate('Y-m-d\TH:i:s\Z', time() + $days * 86400),
            'group_ids' => $gids,
            'note' => mb_substr(trim((string)($in['note'] ?? '')), 0, 200),
            'data_limit_reset_strategy' => 'no_reset',
        ];
        $deviceLimit = default_device_limit();
        if ($deviceLimit !== null) $body['hwid_limit'] = $deviceLimit;
        audit_start(actor($m),(int)$r['id'],'user_create',$name,[],audit_state($body),$pid,$amount);
        $d = create_upstream_account($body, $pid);
        $d=verify_sale_state($pid,$name,$body,(int)($d['id']??0));
        invalidate_users_cache($pid);
        db()->beginTransaction();
        db()->prepare('INSERT OR REPLACE INTO accounts(panel_id,username,reseller_id,gb,created,remote_id,is_trial) VALUES(?,?,?,?,?,?,0)')
            ->execute([$pid, $name, (int)$r['id'], $gb, time(), (int)($d['id'] ?? 0)]);
        add_event((int)$r['id'], $name, 'create', $gb, $days, $amount, $pid);
        volume_record((int)$r['id'], -$debit, 'API ساخت ' . $name);
        db()->commit();
        if (!empty($in['customer_name']) || !empty($in['customer_phone']) || !empty($in['customer_telegram'])) {
            save_customer_contact($pid, $name, $in['customer_name'] ?? '', $in['customer_phone'] ?? '', $in['customer_telegram'] ?? '');
        }

        logAct($A, 'ساخت اکانت', panel_cfg($pid)['name'] . " · $name · {$gb}GB · {$days} روز");
        $sub = sub_url($d, $pid);
        ok(['account' => norm_user($d, [], $pid), 'subscription_url' => $sub, 'token' => sub_token($sub), 'amount' => $amount]);
    }
    case 'trial': {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail('از متد POST استفاده کنید.', 405);
        lock_changes();
        require_permission($m, 'accounts');
        require_permission($m, 'create');
        $limit = max(0, (int)($r['daily_trial_limit'] ?? 3));
        if ($limit === 0) fail('ساخت اکانت تست برای حساب شما غیرفعال است.', 403);
        if (reseller_trials_today((int)$r['id']) >= $limit) fail("سهمیه تست امروز شما ($limit عدد) تکمیل شده است.", 429);
        $pid = valid_panel_id($in['panel_id'] ?? default_panel_id());
        $allowed = reseller_allowed_groups($r, $pid);
        if (!$allowed) fail('گروه مجاز در این سرور برای حساب شما فعال نیست.', 403);
        $tCfg = trial_config();
        $gb = $tCfg['gb'];
        $hours = $tCfg['hours'];
        $rawName = trim((string)($in['username'] ?? ''));
        if ($rawName === '') $rawName = 'test-' . strtolower(bin2hex(random_bytes(3)));
        $name = new_account_name($m, $rawName);
        $body = [
            'username' => $name,
            'status' => 'active',
            'data_limit' => gb2b($gb),
            'expire' => gmdate('Y-m-d\TH:i:s\Z', time() + $hours * 3600),
            'group_ids' => [$allowed[0]],
            'note' => mb_substr(trim((string)($in['note'] ?? 'تست API')), 0, 200),
            'data_limit_reset_strategy' => 'no_reset',
        ];
        $deviceLimit = default_device_limit();
        if ($deviceLimit !== null) $body['hwid_limit'] = $deviceLimit;
        audit_start(actor($m),(int)$r['id'],'user_trial_create',$name,[],audit_state($body),$pid,0);
        $d = create_upstream_account($body, $pid);
        $d=verify_sale_state($pid,$name,$body,(int)($d['id']??0));
        invalidate_users_cache($pid);
        db()->beginTransaction();
        db()->prepare('INSERT OR REPLACE INTO accounts(panel_id,username,reseller_id,gb,created,remote_id,is_trial) VALUES(?,?,?,?,?,?,1)')
            ->execute([$pid, $name, (int)$r['id'], $gb, time(), (int)($d['id'] ?? 0)]);
        add_event((int)$r['id'], $name, 'trial', $gb, 1, 0, $pid);
        db()->commit();
        if (!empty($in['customer_name']) || !empty($in['customer_phone']) || !empty($in['customer_telegram'])) {
            save_customer_contact($pid, $name, $in['customer_name'] ?? '', $in['customer_phone'] ?? '', $in['customer_telegram'] ?? '');
        }

        logAct($A, 'ساخت اکانت تست', panel_cfg($pid)['name'] . " · $name · {$gb}GB · {$hours} ساعت");
        $sub = sub_url($d, $pid);
        ok(['account' => norm_user($d, [], $pid), 'subscription_url' => $sub, 'token' => sub_token($sub), 'gb' => $gb, 'hours' => $hours]);
    }
    case 'add_gb': {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail('از متد POST استفاده کنید.', 405);
        lock_changes();
        require_permission($m, 'accounts');
        require_permission($m, 'volume');
        $name = trim((string)($in['username'] ?? ''));
        if ($name === '') fail('username الزامی است.');
        $pid = resolve_account_panel($name, $in['panel_id'] ?? null, $m);
        assert_access($m, $name, $pid);
        check_pending_renewal($name, $pid);
        $addGb = valid_gb($in['gb'] ?? $in['add_gb'] ?? 0);
        if ($addGb <= 0) fail('حجم اضافه‌شونده باید بیشتر از صفر باشد.');
        $cur = checked_remote($name, $pid);
        $newLimit = max(0, (int)($cur['data_limit'] ?? 0)) + gb2b($addGb);
        $curExp = exp_ts($cur['expire'] ?? null);
        $body = ['data_limit' => $newLimit];
        $setDays = 0;
        if (!$curExp || $curExp <= time()) {
            $body['expire'] = gmdate('Y-m-d\TH:i:s\Z', time() + 30 * 86400);
            $setDays = 30;
        }
        if (($cur['status'] ?? '') === 'limited' || ($cur['status'] ?? '') === 'expired') $body['status'] = 'active';
        $price = reseller_price_gb($r, $pid);
        $amount = (int)round($addGb * $price);
        $debit = volume_debit($r, gb2b($addGb));
        audit_start(actor($m),(int)$r['id'],'user_edit',$name,audit_state($cur),audit_state($body+array_intersect_key($cur,array_flip(['expire']))),$pid,$amount);
        $updated = pg_ok('PUT', scoped_user_path($m, $name, $pid), $body, $pid);
        $updated=verify_sale_state($pid,$name,$body,(int)($cur['id']??0));
        invalidate_users_cache($pid);
        db()->beginTransaction();
        db()->prepare('UPDATE accounts SET gb=gb+? WHERE panel_id=? AND username=?')->execute([$addGb, $pid, $name]);
        add_event((int)$r['id'], $name, 'add_gb', $addGb, $setDays, $amount, $pid);
        volume_record((int)$r['id'], -$debit, 'API افزایش حجم ' . $name);
        db()->commit();

        logAct($A, 'ویرایش اکانت', panel_cfg($pid)['name'] . " · $name · +{$addGb}GB");
        ok(['account' => norm_user($updated, [], $pid), 'amount' => $amount]);
    }
    case 'revoke': {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail('از متد POST استفاده کنید.', 405);
        lock_changes();
        require_permission($m, 'accounts');
        require_permission($m, 'revoke');
        $name = trim((string)($in['username'] ?? ''));
        if ($name === '') fail('username الزامی است.');
        $pid = resolve_account_panel($name, $in['panel_id'] ?? null, $m);
        assert_access($m, $name, $pid);
        $d = pg_ok('POST', scoped_user_path($m, $name, $pid) . '/revoke_sub', null, $pid);
        invalidate_users_cache($pid);
        logAct($A, 'تعویض لینک', panel_cfg($pid)['name'] . " · $name");
        $sub = sub_url($d, $pid);
        ok(['account' => norm_user($d, [], $pid), 'subscription_url' => $sub, 'token' => sub_token($sub)]);
    }
    case 'renew': {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail('از متد POST استفاده کنید.', 405);
        lock_changes();
        if (empty($in['request_id'])) $in['request_id'] = bin2hex(random_bytes(16));
        $res = renew_account($m, $in, $A);
        ok($res);
    }
    default:
        fail('متد API پشتیبانی نمی‌شود. متدهای مجاز: me, info, create, trial, renew, add_gb, revoke', 404);
    }
}


function migration_plan(array $m,string $from,string $to,string $name,string $new): array {
    require_permission($m,'accounts');
    require_permission($m,'create');
    actor_sale_check($m,'user_create');
    if ($from===$to) fail('سرور مقصد باید متفاوت باشد.');
    validate_account_name($name);
    validate_account_name($new);
    assert_access($m,$name,$from);
    check_pending_renewal($name,$from);
    $cur=checked_remote($name,$from);
    $id=(int)($cur['id']??0);
    $rid=acct_rid($name,$from);
    $r=$rid?reseller_row($rid):null;
    if ($id<=0 || ($cur['username']??'')!==$name) fail('شناسهٔ حساب مبدأ تأیید نشد.',409);
    if ($rid) {
        $row=owned_rows($rid,$from)[acct_key($from,$name)]??null;
        if (!$row || !account_identity_matches($row,$cur)) fail('ابتدا تخصیص مبدأ را تأیید کنید.',409);
    }
    require_unheld($id,$from);
    if (($cur['status']??'')!=='active' || !empty($cur['next_plan'])) fail('فقط اشتراک فعال و بدون پلن بعدی قابل انتقال است.',409);
    $limit=(int)($cur['data_limit']??0);
    $remaining=$limit-(int)($cur['used_traffic']??0);
    $expiry=exp_ts($cur['expire']??null);
    if ($remaining<=0 || !$expiry || $expiry<=time()) fail('حجم و زمان باقی‌مانده باید مثبت و محدود باشند.',409);
    if (acct_rid($new,$to)) fail('این نام در مقصد به همکاری تخصیص دارد.',409);
    [$code,$existing]=pg_try('GET',ubase($new),null,$to);
    if ($code!==404) fail($code===200?'این نام در مقصد وجود دارد.':'آزاد بودن نام مقصد تأیید نشد.',409);
    $groups=pg_ok('GET','/api/groups/simple',null,$to);
    $ids=array_map('intval',array_column($groups['groups']??$groups,'id'));
    if ($m['role']==='reseller') $ids=array_values(array_intersect(reseller_allowed_groups($r,$to),$ids));
    if (empty($ids[0])) fail('گروه مجاز در سرور مقصد موجود نیست.',403);
    $gb=$remaining/1073741824;
    if ($r && $m['role']==='reseller' && (float)$r['max_gb']>0) {
        $q=db()->prepare('SELECT COALESCE(SUM(gb),0) FROM accounts WHERE reseller_id=? AND NOT (panel_id=? AND username=?)');
        $q->execute([$rid,$from,$name]);
        if ((float)$q->fetchColumn()+$gb>(float)$r['max_gb']) fail('سقف حجم همکار برای انتقال کافی نیست.',409);
    }
    $diff=$r?(int)round($gb*max(0,reseller_price_gb($r,$to)-reseller_price_gb($r,$from))):0;
    if ($m['role']==='reseller' && $r['debt_cap']!==null && $diff>0 && net_debt($rid)+$diff>(int)$r['debt_cap']) fail('مانده از سقف بدهی عبور می‌کند.',409);
    [$sysCode,$system]=pg_try('GET','/api/system',null,$to);
    $load=$sysCode===200 && isset($system['cpu_usage']) ? 'پردازندهٔ مقصد '.round((float)$system['cpu_usage']).'٪' : 'بار سرور نامشخص';
    $plan=['from'=>$from,'to'=>$to,'name'=>$name,'new'=>$new,'id'=>$id,'rid'=>$rid,'group'=>$ids[0],
        'remaining'=>$remaining,'expire'=>$expiry,'diff'=>$diff];
    $plan['version']=hash('sha256',json_encode($plan));
    $plan['status']=$load;
    return $plan;
}

function migrate_subscription(array $m,array $plan,bool $deleteOld): array {
    $from=$plan['from']; $to=$plan['to']; $name=$plan['name']; $new=$plan['new'];
    $rid=$plan['rid']; $id=$plan['id']; $remaining=$plan['remaining'];
    $cur=checked_remote($name,$from);
    $deleteOld=$deleteOld && has_permission($m,'delete');
    $target=scoped_user_path($m,$name,$from);
    $body=['username'=>$new,'status'=>'active','data_limit'=>$remaining,
        'expire'=>gmdate('Y-m-d\\TH:i:s\\Z',$plan['expire']),'group_ids'=>[$plan['group']],
        'note'=>mb_substr((string)($cur['note']??''),0,500),'data_limit_reset_strategy'=>'no_reset'];
    if (isset($cur['hwid_limit'])) $body['hwid_limit']=(int)$cur['hwid_limit'];
    audit_start(actor($m),$rid,'user_migrate',$name,audit_state($cur),[
        'destination'=>$to,'username'=>$new,'data_limit'=>$remaining,'expire'=>$plan['expire'],
        'status'=>$deleteOld?'deleted':'disabled'
    ],$from,$plan['diff']);
    $created=create_upstream_account($body,$to);
    invalidate_users_cache($to);
    $dest=pg_ok('GET',ubase($new),null,$to);
    $newId=(int)($dest['id']??0);
    if ($newId<=0 || ($dest['username']??'')!==$new || (isset($created['id']) && (int)$created['id']!==$newId)
        || (int)($dest['data_limit']??0)!==$remaining || exp_ts($dest['expire']??null)!==$plan['expire']
        || ($dest['status']??'')!=='active') {
        fail('حساب مقصد ایجاد شد ولی مشخصات آن تأیید نشد. مبدأ را دست نزنید و مقصد را بررسی کنید.',409);
    }
    $GLOBALS['control_audit_after']=['destination'=>$to,'username'=>$new,'id'=>$newId,'data_limit'=>$remaining,'expire'=>$plan['expire']];
    [$code,$changed]=pg_try($deleteOld?'DELETE':'PUT',$target,$deleteOld?null:['status'=>'disabled'],$from);
    invalidate_users_cache($from);
    [$verify,$source]=pg_try('GET',ubase($name),null,$from);
    $closed=$deleteOld ? $verify===404 : $verify===200 && (int)($source['id']??0)===$id && ($source['status']??'')==='disabled';
    if ($code<200 || $code>=300 || !$closed) {
        fail('مقصد ایجاد شد اما بسته‌شدن مبدأ تأیید نشد. هر دو سرور را بررسی کنید. انتقال را تکرار نکنید.',409);
    }
    $contact=get_customer_contact($from,$name);
    $p=db();
    $p->beginTransaction();
    if ($deleteOld) $p->prepare('DELETE FROM accounts WHERE panel_id=? AND username=?')->execute([$from,$name]);
    if ($rid) {
        $p->prepare('INSERT INTO accounts(panel_id,username,reseller_id,gb,created,remote_id,is_trial) VALUES(?,?,?,?,?,?,0)')
            ->execute([$to,$new,$rid,$remaining/1073741824,time(),$newId]);
        if ($plan['diff']>0) add_event($rid,$new,'add_gb',0,0,$plan['diff'],$to);
    }
    save_customer_contact($to,$new,$contact['customer_name'],$contact['customer_phone'],$contact['customer_telegram']);
    logAct(actor($m),'انتقال سرور',$name.' · '.panel_cfg($from)['name'].' ← '.panel_cfg($to)['name']);
    $p->commit();
    return ['user'=>norm_user($dest,[],$to),'panel_id'=>$to,'diff_amount'=>$plan['diff']];
}
