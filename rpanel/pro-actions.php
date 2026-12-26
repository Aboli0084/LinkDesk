<?php
declare(strict_types=1);

switch ($act) {
    case 'user_trial_create': {
        require_permission($m, 'accounts');
        require_permission($m, 'create');
        actor_sale_check($m, 'user_create');
        $owner = $m['role'] === 'owner';
        $pid = valid_panel_id($in['panel_id'] ?? default_panel_id());
        $tCfg = trial_config();
        $gb = $tCfg['gb'];
        $hours = $tCfg['hours'];
        $rid = 0;
        $gids = [];

        if ($owner) {
            $rid = (int)($in['reseller_id'] ?? 0);
            if ($rid > 0) {
                $r = reseller_row($rid);
                if ($r['archived']) fail('همکار بایگانی شده است.');
            }
            $gids = array_values(array_unique(array_filter(array_map('intval', (array)($in['group_ids'] ?? [])), fn($v) => $v > 0)));
            if (!$gids) {
                $gList = read_cache("groups-v8-$pid.json", 60);
                if ($gList === null) {
                    [$c, $d] = pg_try('GET', '/api/groups/simple', null, $pid);
                    $gList = ($c >= 200 && $c < 300 && is_array($d)) ? ($d['groups'] ?? (array_is_list($d) ? $d : [])) : [];
                }
                if (!empty($gList[0]['id'])) $gids = [(int)$gList[0]['id']];
            }
        } else {
            $r = reseller_row((int)$m['id']);
            $rid = (int)$r['id'];
            $limit = max(0, (int)($r['daily_trial_limit'] ?? 3));
            if ($limit === 0) fail('ساخت اکانت تست برای حساب شما غیرفعال است.', 403);
            $usedToday = reseller_trials_today($rid);
            if ($usedToday >= $limit) fail("سهمیه تست امروز شما ($limit عدد) تکمیل شده است. فردا دوباره تلاش کنید.", 429);
            $allowed = reseller_allowed_groups($r, $pid);
            if (!$allowed) fail('گروه مجاز در این سرور برای شما فعال نیست.', 403);
            $gids = [$allowed[0]];
        }
        if (!$gids) fail('گروه دسترسی در سرور انتخاب‌شده یافت نشد.');

        $rawName = trim((string)($in['username'] ?? ''));
        if ($rawName === '') $rawName = 'test-' . strtolower(bin2hex(random_bytes(3)));
        $name = new_account_name($m, $rawName);
        $note = mb_substr(trim((string)($in['note'] ?? 'اکانت تست سریع')), 0, 200);
        $body = [
            'username' => $name,
            'status' => 'active',
            'data_limit' => gb2b($gb),
            'expire' => gmdate('Y-m-d\TH:i:s\Z', time() + $hours * 3600),
            'group_ids' => $gids,
            'note' => $note,
            'data_limit_reset_strategy' => 'no_reset',
        ];
        $deviceLimit = default_device_limit();
        if ($deviceLimit !== null) $body['hwid_limit'] = $deviceLimit;
        $d = create_upstream_account($body, $pid);
        invalidate_users_cache($pid);
        if ($rid > 0) {
            db()->beginTransaction();
            db()->prepare('INSERT OR REPLACE INTO accounts(panel_id,username,reseller_id,gb,created,remote_id,is_trial) VALUES(?,?,?,?,?,?,1)')
                ->execute([$pid, $name, $rid, $gb, time(), (int)($d['id'] ?? 0)]);
            add_event($rid, $name, 'trial', $gb, 1, 0, $pid);
            db()->commit();
        }
        $pTitle = panel_cfg($pid)['name'];
        if (!empty($in['customer_name']) || !empty($in['customer_phone']) || !empty($in['customer_telegram'])) {
            save_customer_contact($pid, $name, $in['customer_name'] ?? '', $in['customer_phone'] ?? '', $in['customer_telegram'] ?? '');
        }
        owner_stock_deduct($pid, $gb, "تست $name");
        logAct($A, 'ساخت اکانت تست', "$pTitle · $name · {$gb}GB · {$hours} ساعت");
        ok(['user' => norm_user($d, [], $pid), 'panel_id' => $pid, 'sub' => sub_url($d, $pid), 'token' => sub_token(sub_url($d, $pid))]);
    }

    case 'user_migrate': {
        require_permission($m, 'accounts');
        require_permission($m, 'create');
        actor_sale_check($m, 'user_create');
        $owner = $m['role'] === 'owner';
        $name = trim((string)($in['username'] ?? ''));
        if ($name === '') fail('نام کاربری نامعتبر است.');
        $fromPid = valid_panel_id($in['from_panel_id'] ?? $in['panel_id'] ?? null);
        $toPid = valid_panel_id($in['to_panel_id'] ?? null);
        if ($fromPid === $toPid) fail('سرور مقصد باید با سرور فعلی متفاوت باشد.');
        assert_access($m, $name, $fromPid);
        check_pending_renewal($name, $fromPid);

        $cur = checked_remote($name, $fromPid);
        $rid = $owner ? acct_rid($name, $fromPid) : (int)$m['id'];
        $r = $rid > 0 ? reseller_row($rid) : null;

        if ($owner) {
            $gids = array_values(array_unique(array_filter(array_map('intval', (array)($in['group_ids'] ?? [])), fn($v) => $v > 0)));
            if (!$gids) {
                [$c, $gd] = pg_try('GET', '/api/groups/simple', null, $toPid);
                $gList = ($c >= 200 && $c < 300 && is_array($gd)) ? ($gd['groups'] ?? (array_is_list($gd) ? $gd : [])) : [];
                if (!empty($gList[0]['id'])) $gids = [(int)$gList[0]['id']];
            }
        } else {
            $allowed = reseller_allowed_groups($r, $toPid);
            if (!$allowed) fail('شما مجوز ساخت اکانت در سرور مقصد را ندارید.', 403);
            $gids = [$allowed[0]];
        }
        if (!$gids) fail('گروهی در سرور مقصد یافت نشد.');

        $used = (int)($cur['used_traffic'] ?? 0);
        $limit = (int)($cur['data_limit'] ?? 0);
        $remBytes = $limit > 0 ? max(gb2b(1), $limit - $used) : gb2b(30);
        $remGb = round($remBytes / 1073741824, 2);
        $curExp = exp_ts($cur['expire'] ?? null);
        $now = time();
        $newExp = ($curExp && $curExp > $now + 3600) ? $curExp : ($now + 30 * 86400);

        $newName = trim((string)($in['new_username'] ?? $name));
        if ($newName === '') $newName = $name;
        validate_account_name($newName);

        // Calculate price difference if migrating to a pricier server
        $diffAmount = 0;
        if ($r) {
            $oldP = reseller_price_gb($r, $fromPid);
            $newP = reseller_price_gb($r, $toPid);
            if ($newP > $oldP) {
                $diffAmount = (int)round($remGb * ($newP - $oldP));
            }
        }

        $body = [
            'username' => $newName,
            'status' => 'active',
            'data_limit' => $remBytes,
            'expire' => gmdate('Y-m-d\TH:i:s\Z', $newExp),
            'group_ids' => $gids,
            'note' => mb_substr((string)($cur['note'] ?? ''), 0, 500),
            'data_limit_reset_strategy' => 'no_reset',
        ];
        if (isset($cur['hwid_limit']) && $cur['hwid_limit'] !== null) $body['hwid_limit'] = (int)$cur['hwid_limit'];
        $created = create_upstream_account($body, $toPid);

        // Disable old account on source server so user cannot use both simultaneously
        $deleteOld = !empty($in['delete_old']) && ($owner || has_permission($m, 'delete'));
        if ($deleteOld) {
            pg_try('DELETE', scoped_user_path($m, $name, $fromPid), null, $fromPid);
        } else {
            pg_try('PUT', scoped_user_path($m, $name, $fromPid), ['status' => 'disabled'], $fromPid);
        }

        invalidate_users_cache($fromPid);
        invalidate_users_cache($toPid);

        db()->beginTransaction();
        if ($deleteOld) {
            db()->prepare('DELETE FROM accounts WHERE panel_id=? AND username=?')->execute([$fromPid, $name]);
        }
        if ($rid > 0) {
            db()->prepare('INSERT OR REPLACE INTO accounts(panel_id,username,reseller_id,gb,created,remote_id,is_trial) VALUES(?,?,?,?,?,?,0)')
                ->execute([$toPid, $newName, $rid, $remGb, $now, (int)($created['id'] ?? 0)]);
            if ($diffAmount > 0) {
                add_event($rid, $newName, 'add_gb', 0, 0, $diffAmount, $toPid);
            }
        }
        db()->commit();
        $oldContact = get_customer_contact($fromPid, $name);
        if ($oldContact['customer_name'] !== '' || $oldContact['customer_phone'] !== '' || $oldContact['customer_telegram'] !== '') {
            save_customer_contact($toPid, $newName, $oldContact['customer_name'], $oldContact['customer_phone'], $oldContact['customer_telegram']);
        }
        $fromTitle = panel_cfg($fromPid)['name'];
        $toTitle = panel_cfg($toPid)['name'];
        logAct($A, 'انتقال سرور', "$name: $fromTitle ← $toTitle ({$remGb}GB)");
        ok(['user' => norm_user($created, [], $toPid), 'panel_id' => $toPid, 'diff_amount' => $diffAmount]);
    }

    case 'broadcast_save': {
        need_owner();
        $text = mb_substr(trim((string)($in['text'] ?? '')), 0, 300);
        $type = (string)($in['type'] ?? 'info');
        if (!in_array($type, ['info', 'ok', 'warn'], true)) $type = 'info';
        setting('broadcast_text', $text);
        setting('broadcast_type', $type);
        logAct($A, 'تغییر اطلاعیه سراسری', $text !== '' ? $text : 'حذف اطلاعیه');
        ok(['broadcast' => broadcast_info()]);
    }

    case 'payment_card_save': {
        need_owner();
        $num = mb_substr(trim((string)($in['number'] ?? '')), 0, 32);
        $holder = mb_substr(trim((string)($in['holder'] ?? '')), 0, 80);
        $bank = mb_substr(trim((string)($in['bank'] ?? '')), 0, 60);
        setting('card_number', $num);
        setting('card_holder', $holder);
        setting('card_bank', $bank);
        if (array_key_exists('trial_gb', $in)) {
            $tgb = valid_gb($in['trial_gb']);
            if ($tgb > 0 && $tgb <= 50) setting('trial_gb', (string)$tgb);
        }
        if (array_key_exists('trial_hours', $in)) {
            $th = valid_int($in['trial_hours'], 1, 168, 'مدت تست');
            setting('trial_hours', (string)$th);
        }
        logAct($A, 'تنظیمات کارت و تست', $num !== '' ? "$bank · $holder" : 'بروزرسانی تنظیمات');
        ok(['payment_card' => payment_card_info(), 'trial_cfg' => trial_config()]);
    }

    case 'ticket_list': {
        $owner = $m['role'] === 'owner';
        $pm = panels_map();
        if ($owner) {
            $rows = db()->query("SELECT t.*, r.username AS reseller, r.name AS reseller_name
                FROM tickets t JOIN resellers r ON r.id=t.reseller_id
                ORDER BY CASE WHEN t.status='open' THEN 0 ELSE 1 END, t.updated DESC LIMIT 150")->fetchAll();
        } else {
            $q = db()->prepare("SELECT t.* FROM tickets t WHERE t.reseller_id=? ORDER BY t.updated DESC LIMIT 100");
            $q->execute([(int)$m['id']]);
            $rows = $q->fetchAll();
        }
        foreach ($rows as &$row) {
            $pid = (string)($row['panel_id'] ?? '');
            $row['panel_name'] = $pid !== '' ? ($pm[$pid]['name'] ?? $pid) : '';
        }
        unset($row);
        ok(['tickets' => $rows]);
    }

    case 'ticket_create': {
        if ($m['role'] !== 'reseller') fail('ثبت تیکت از حساب همکار انجام می‌شود.', 403);
        $subject = mb_substr(trim((string)($in['subject'] ?? '')), 0, 100);
        $message = mb_substr(trim((string)($in['message'] ?? '')), 0, 1000);
        if ($subject === '' || $message === '') fail('عنوان و متن تیکت را وارد کنید.');
        $pid = trim((string)($in['panel_id'] ?? ''));
        if ($pid !== '' && !isset(panels_map()[$pid])) $pid = '';
        $uname = mb_substr(trim((string)($in['username'] ?? '')), 0, 128);
        $now = time();
        db()->prepare('INSERT INTO tickets(reseller_id,panel_id,username,subject,message,status,created,updated) VALUES(?,?,?,?,?,?,?,?)')
            ->execute([(int)$m['id'], $pid, $uname, $subject, $message, 'open', $now, $now]);
        logAct($A, 'ثبت تیکت پشتیبانی', ($uname !== '' ? "$uname · " : '') . $subject);
        ok(['id' => (int)db()->lastInsertId()]);
    }

    case 'ticket_reply': {
        need_owner();
        $id = valid_int($in['id'] ?? 0, 1, PHP_INT_MAX, 'شناسه تیکت');
        $reply = mb_substr(trim((string)($in['reply'] ?? '')), 0, 1000);
        $close = !empty($in['close']);
        if ($reply === '' && !$close) fail('پاسخ را وارد کنید.');
        $q = db()->prepare('SELECT * FROM tickets WHERE id=?');
        $q->execute([$id]);
        $t = $q->fetch();
        if (!$t) fail('تیکت پیدا نشد.', 404);
        $status = $close ? 'closed' : 'answered';
        db()->prepare('UPDATE tickets SET reply=?, status=?, updated=? WHERE id=?')
            ->execute([$reply !== '' ? $reply : $t['reply'], $status, time(), $id]);
        logAct($A, 'پاسخ به تیکت', '#' . $id . ' · ' . $t['subject']);
        ok();
    }

    case 'reseller_api_key': {
        need_owner();
        $rid = valid_int($in['id'] ?? 0, 1, PHP_INT_MAX, 'همکار');
        reseller_row($rid);
        $revoke = !empty($in['revoke']);
        $newKey = $revoke ? '' : ('rp_live_' . bin2hex(random_bytes(16)));
        db()->prepare('UPDATE resellers SET api_key=? WHERE id=?')->execute([$newKey, $rid]);
        logAct($A, $revoke ? 'لغو کلید API همکار' : 'ساخت کلید API همکار', 'همکار #' . $rid);
        ok(['api_key' => $newKey]);
    }

    case 'panel_test_draft': {
        need_owner();
        $url = normalize_panel_url((string)($in['url'] ?? ''));
        $u = trim((string)($in['user'] ?? ''));
        $pw = (string)($in['pass'] ?? '');
        $editId = trim((string)($in['id'] ?? ''));
        if ($pw === '' && $editId !== '' && isset(panels_map()[$editId])) {
            $pw = panels_map()[$editId]['pass'];
        }
        if ($url === '' || !preg_match('#^https?://#i', $url)) fail('آدرس پنل باید با https:// یا http:// شروع شود.');
        if ($u === '' || $pw === '') fail('نام کاربری و رمز ادمین پنل را وارد کنید.');
        $ch = curl_init($url . '/api/admin/token');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERAGENT => 'rpanel/8.2',
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_POSTFIELDS => http_build_query(['username' => $u, 'password' => $pw, 'grant_type' => 'password']),
        ]);
        $res = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($res === false) fail('خطا در اتصال به سرور: ' . $err, 502);
        $d = json_decode((string)$res, true);
        if ($code !== 200 || empty($d['access_token'])) {
            fail('احراز هویت ناموفق (HTTP ' . $code . '): ' . (is_string($d['detail'] ?? null) ? $d['detail'] : 'نام کاربری یا رمز اشتباه است'), 502);
        }
        $ch2 = curl_init($url . '/api/system');
        curl_setopt_array($ch2, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERAGENT => 'rpanel/8.2',
            CURLOPT_TIMEOUT => 6,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Authorization: Bearer ' . $d['access_token']],
        ]);
        $sRes = curl_exec($ch2);
        $sCode = (int)curl_getinfo($ch2, CURLINFO_HTTP_CODE);
        curl_close($ch2);
        $sys = ($sCode === 200 && is_string($sRes)) ? json_decode($sRes, true) : null;
        ok(['connected' => true, 'url' => $url, 'system' => is_array($sys) ? $sys : null]);
    }

    case 'panel_save': {
        need_owner();
        $all = panels_map();
        $rawId = trim((string)($in['id'] ?? ''));
        $name = mb_substr(trim((string)($in['name'] ?? '')), 0, 40);
        $url = normalize_panel_url((string)($in['url'] ?? ''));
        $u = trim((string)($in['user'] ?? ''));
        $pw = (string)($in['pass'] ?? '');
        if ($name === '') fail('نام نمایشی سرور (مثلاً تانل ۲ یا آلمان) را وارد کنید.');
        if ($url === '' || !preg_match('#^https?://#i', $url)) fail('آدرس پنل باید با https:// یا http:// شروع شود.');
        if ($u === '') fail('نام کاربری ادمین پنل را وارد کنید.');

        if ($rawId === '') {
            $n = count($all) + 1;
            while (isset($all['p' . $n])) $n++;
            $id = 'p' . $n;
            if ($pw === '') fail('رمز عبور ادمین پنل را وارد کنید.');
        } else {
            if (!preg_match('/^[A-Za-z0-9_-]{1,24}$/', $rawId)) fail('شناسه سرور نامعتبر است.');
            $id = $rawId;
            if ($pw === '' && !isset($all[$id])) fail('رمز عبور ادمین پنل را وارد کنید.');
        }

        $rawDyn = setting('dynamic_panels');
        $dyn = (is_string($rawDyn) && $rawDyn !== '') ? (json_decode($rawDyn, true) ?: []) : [];
        $prevPass = $dyn[$id]['pass'] ?? ($all[$id]['pass'] ?? '');
        $dyn[$id] = [
            'name' => $name,
            'url'  => $url,
            'user' => $u,
            'pass' => $pw !== '' ? $pw : $prevPass,
        ];
        setting('dynamic_panels', json_encode($dyn, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        panels_map(true);
        @unlink(data_dir() . '/' . pg_token_file($id));
        @unlink(data_dir() . "/groups-v8-$id.json");
        invalidate_users_cache($id);
        logAct($A, isset($all[$id]) ? 'ویرایش سرور' : 'افزودن سرور جدید', "$name ($id) · $url");
        ok(['id' => $id, 'panels' => public_panels($m)]);
    }

    case 'panel_delete': {
        need_owner();
        $id = trim((string)($in['id'] ?? ''));
        $all = panels_map();
        if (!isset($all[$id])) fail('سرور پیدا نشد.', 404);
        if (count($all) <= 1) fail('حداقل یک سرور فعال باید در پنل باقی بماند.', 409);
        $rawDyn = setting('dynamic_panels');
        $dyn = (is_string($rawDyn) && $rawDyn !== '') ? (json_decode($rawDyn, true) ?: []) : [];
        if (($all[$id]['source'] ?? 'config') === 'config') {
            $dyn[$id] = ['deleted' => true];
        } else {
            unset($dyn[$id]);
        }
        setting('dynamic_panels', json_encode($dyn, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        panels_map(true);
        @unlink(data_dir() . '/' . pg_token_file($id));
        @unlink(data_dir() . "/groups-v8-$id.json");
        invalidate_users_cache($id);
        logAct($A, 'حذف سرور', ($all[$id]['name'] ?? $id) . " ($id)");
        ok(['panels' => public_panels($m)]);
    }

    case 'user_contact_save': {
        require_permission($m, 'accounts');
        $name = trim((string)($in['username'] ?? ''));
        if ($name === '') fail('نام کاربری نامعتبر است.');
        $pid = resolve_account_panel($name, $in['panel_id'] ?? null, $m);
        assert_access($m, $name, $pid);
        save_customer_contact($pid, $name, $in['customer_name'] ?? '', $in['customer_phone'] ?? '', $in['customer_telegram'] ?? '');
        logAct($A, 'ویرایش اطلاعات تماس مشتری', panel_cfg($pid)['name'] . " · $name");
        ok(get_customer_contact($pid, $name));
    }

    case 'stock_add': {
        need_owner();
        $gb = valid_gb($in['gb'] ?? 0, true);
        if ($gb == 0.0) fail('مقدار حجم را وارد کنید.');
        $scope = valid_panel_id($in['panel_id'] ?? 'all', true);
        $note = mb_substr(trim((string)($in['note'] ?? '')), 0, 140);
        $kind = $gb > 0 ? 'purchase' : 'adjust';
        db()->prepare('INSERT INTO owner_stock_entries(ts,panel_id,gb,kind,note) VALUES(?,?,?,?,?)')
            ->execute([time(), $scope, round($gb, 2), $kind, $note !== '' ? $note : ($gb > 0 ? 'خرید حجم جدید' : 'تعدیل دستی موجودی')]);
        $rem = owner_stock_remaining($scope);
        $cfg = stock_config();
        if ($rem > $cfg['warn_gb']) setting('stock_warned_' . $scope, '0');
        setting('stock_bucket_' . $scope, (string)(int)floor(max(0, $rem) / $cfg['step_gb']));
        $scopeName = $scope === 'all' ? 'کل سرورها' : (panels_map()[$scope]['name'] ?? $scope);
        logAct($A, $gb > 0 ? 'شارژ موجودی حجم' : 'تعدیل موجودی حجم', "$scopeName · " . ($gb > 0 ? '+' : '') . round($gb, 2) . "GB · مانده: {$rem}GB");
        ok(['stock' => owner_stock_summary()]);
    }

    case 'stock_settings': {
        need_owner();
        $step = valid_gb($in['step_gb'] ?? 50);
        $warn = valid_gb($in['warn_gb'] ?? 70);
        if ($step < 1 || $step > 100000) fail('پله هشدار باید حداقل ۱ گیگ باشد.');
        if ($warn < 1 || $warn > 100000) fail('آستانه هشدار کمبود باید حداقل ۱ گیگ باشد.');
        setting('stock_step_gb', (string)round($step, 2));
        setting('stock_warn_gb', (string)round($warn, 2));
        // Recalculate current bucket for active pools
        foreach (array_merge(['all'], array_keys(panels_map())) as $sc) {
            $rem = owner_stock_remaining($sc);
            setting('stock_bucket_' . $sc, (string)(int)floor(max(0, $rem) / $step));
            if ($rem > $warn) setting('stock_warned_' . $sc, '0');
        }
        logAct($A, 'تنظیم هشدار موجودی حجم', "پله هر {$step}GB · آستانه کمبود {$warn}GB");
        ok(['stock' => owner_stock_summary()]);
    }

    case 'alerts_poll': {
        need_owner();
        $rows = db()->query('SELECT id, ts, panel_id, kind, title, body FROM owner_alerts WHERE seen=0 ORDER BY id ASC LIMIT 20')->fetchAll();
        ok(['alerts' => $rows, 'stock' => owner_stock_summary()]);
    }

    case 'alerts_ack': {
        need_owner();
        $ids = array_values(array_filter(array_map('intval', (array)($in['ids'] ?? [])), fn($v) => $v > 0));
        if ($ids) {
            $qs = implode(',', array_fill(0, count($ids), '?'));
            db()->prepare("UPDATE owner_alerts SET seen=1 WHERE id IN ($qs)")->execute($ids);
        } else {
            db()->exec('UPDATE owner_alerts SET seen=1 WHERE seen=0');
        }
        ok();
    }

    case 'backup_restore': {
        need_owner();
        $b64 = (string)($in['data'] ?? '');
        if ($b64 === '') fail('فایل پشتیبان ارسال نشده است.');
        $bin = base64_decode($b64, true);
        if (!is_string($bin) || strlen($bin) < 4096 || strlen($bin) > 25 * 1024 * 1024) {
            fail('حجم یا ساختار فایل پشتیبان نامعتبر است (حداکثر ۲۵ مگابایت).');
        }
        if (substr($bin, 0, 16) !== "SQLite format 3\0") {
            fail('فایل انتخاب‌شده یک دیتابیس معتبر SQLite نیست.');
        }
        $dir = data_dir();
        $tmp = $dir . '/.restore-' . bin2hex(random_bytes(6)) . '.sqlite';
        if (@file_put_contents($tmp, $bin) === false) fail('نوشتن فایل موقت روی هاست ممکن نشد.', 500);
        try {
            $testPdo = new PDO('sqlite:' . $tmp);
            $testPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            if ($testPdo->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') {
                fail('فایل دیتابیس آسیب دیده است (integrity_check ناموفق).');
            }
            $tables = $testPdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('resellers', $tables, true) || !in_array('accounts', $tables, true)) {
                fail('این فایل SQLite متعلق به این پنل نیست.');
            }
            $testPdo = null;
            // Save safety backup of current DB first
            $safe = backup_dir() . '/pre-restore-' . gmdate('Y-m-d-His') . '.sqlite';
            try { backup_copy($safe); } catch (Throwable) {}
            $target = $dir . '/panel_db.sqlite';
            if (!@rename($tmp, $target)) {
                if (!@copy($tmp, $target)) fail('جایگزینی فایل دیتابیس ممکن نشد.', 500);
            }
            invalidate_users_cache();
            ok(['restored' => true]);
        } finally {
            if (is_file($tmp)) @unlink($tmp);
        }
    }
}
