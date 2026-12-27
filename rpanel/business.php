<?php
declare(strict_types=1);

function install_business(PDO $p): void {
    col_add($p, 'resellers', 'volume_mode', "TEXT NOT NULL DEFAULT 'flex'");
    col_add($p, 'resellers', 'due_at', 'INTEGER NOT NULL DEFAULT 0');
    col_add($p, 'payments', 'ref', "TEXT NOT NULL DEFAULT ''");
    $p->exec("CREATE TABLE IF NOT EXISTS volume_entries(
      id INTEGER PRIMARY KEY, reseller_id INTEGER NOT NULL, ts INTEGER NOT NULL, bytes INTEGER NOT NULL, note TEXT NOT NULL)");
    $p->exec("CREATE INDEX IF NOT EXISTS vol_rid ON volume_entries(reseller_id)");
    $p->exec("CREATE TABLE IF NOT EXISTS receipts(
      id INTEGER PRIMARY KEY, reseller_id INTEGER NOT NULL, ts INTEGER NOT NULL, amount INTEGER NOT NULL,
      ref TEXT NOT NULL COLLATE NOCASE UNIQUE, note TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'pending',
      reviewed INTEGER NOT NULL DEFAULT 0, payment_id INTEGER, review_note TEXT NOT NULL DEFAULT '')");
    col_add($p,'receipts','image_mime',"TEXT NOT NULL DEFAULT ''");
    col_add($p,'receipts','image','BLOB');
    $p->exec("CREATE TABLE IF NOT EXISTS offer_plans(
      id INTEGER PRIMARY KEY, name TEXT NOT NULL, gb REAL NOT NULL, days INTEGER NOT NULL,
      group_id INTEGER NOT NULL, published INTEGER NOT NULL DEFAULT 0)");
    $p->exec("CREATE TABLE IF NOT EXISTS renew_jobs(
      id TEXT PRIMARY KEY, reseller_id INTEGER NOT NULL, actor TEXT NOT NULL, username TEXT NOT NULL, ts INTEGER NOT NULL,
      target_limit INTEGER, target_expire INTEGER, days INTEGER NOT NULL, amount INTEGER NOT NULL,
      debit INTEGER NOT NULL, state TEXT NOT NULL, reason TEXT NOT NULL DEFAULT '')");
    $p->exec("CREATE INDEX IF NOT EXISTS renew_check ON renew_jobs(username,state,reseller_id)");
}

function due_date(mixed $input): int {
    if ($input === '' || $input === null) return 0;
    if (!is_string($input)) fail('موعد تسویه نامعتبر است.');
    $zone = new DateTimeZone('Asia/Tehran');
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $input, $zone);
    if (!$date || $date->format('Y-m-d') !== $input) fail('موعد تسویه را با یک تاریخ معتبر وارد کنید.');
    return $date->setTime(23, 59, 59)->getTimestamp();
}

function volume_record(int $rid, int $bytes, string $reason): void {
    if (!$rid || !$bytes) return;
    db()->prepare('INSERT INTO volume_entries(reseller_id,ts,bytes,note) VALUES(?,?,?,?)')
        ->execute([$rid,time(),$bytes,mb_substr($reason,0,160)]);
}

function volume_available(int $id): int {
    $q = db()->prepare("SELECT COALESCE((SELECT SUM(bytes) FROM volume_entries WHERE reseller_id=?),0) -
        COALESCE((SELECT SUM(debit) FROM renew_jobs WHERE reseller_id=? AND state IN ('prepared','updated','review')),0)");
    $q->execute([$id,$id]);
    return (int)$q->fetchColumn();
}

function volume_debit(?array $r, int $bytes): int {
    if (($r['volume_mode'] ?? '') !== 'prepaid' || $bytes <= 0) return 0;
    if (volume_available((int)$r['id']) < $bytes) fail('حجم خریداری‌شده کافی نیست. برای شارژ با مدیر هماهنگ کنید.', 409);
    return $bytes;
}

function add_payment(int $rid, int $amount, string $ref, string $note): int {
    $p = db();
    $p->prepare('INSERT INTO payments(ts,reseller_id,amount,ref,note) VALUES(?,?,?,?,?)')
        ->execute([time(),$rid,$amount,mb_substr(trim($ref),0,80),mb_substr(trim($note),0,120)]);
    return (int)$p->lastInsertId();
}

function missing_topups(string $pid,string $name,int $remoteId,int $rid): array {
    if ($remoteId <= 0) return [];
    $q=db()->prepare("SELECT id,ts,reseller_id,before_values,after_values FROM control_audit
        WHERE panel_id=? AND target=? AND action='user_edit' AND reseller_id IN (0,?)
        AND state='done' AND detail='' ORDER BY id DESC LIMIT 50");
    $q->execute([$pid,$name,$rid]);
    $booked=db()->prepare("SELECT 1 FROM events WHERE panel_id=? AND username=? AND reseller_id=? AND type='add_gb' AND (audit_id=? OR (audit_id IS NULL AND ts BETWEEN ? AND ?)) LIMIT 1");
    $rows=[];
    foreach ($q as $row) {
        $before=json_decode($row['before_values'],true);
        $after=json_decode($row['after_values'],true);
        if ((int)($before['id']??0)!==$remoteId || (int)($after['id']??0)!==$remoteId) continue;
        $delta=(int)($after['data_limit']??0)-(int)($before['data_limit']??0);
        if ($delta>0 && isset($before['data_limit'])) {
            $ts=(int)$row['ts'];
            $booked->execute([$pid,$name,$rid,(int)$row['id'],$ts-60,$ts+60]);
            if ($booked->fetchColumn()) continue;
            $rows[]=['id'=>(int)$row['id'],'ts'=>$ts,'gb'=>$delta/1073741824];
        }
    }
    return $rows;
}

function verify_sale_state(string $pid,string $name,array $expected,int $id): array {
    invalidate_users_cache($pid);
    $remote=pg_ok('GET',ubase($name),null,$pid);
    $GLOBALS['control_audit_after']=audit_state($remote);
    if (($remote['username']??'')!==$name || ($id>0 && (int)($remote['id']??0)!==$id)
        || (isset($expected['data_limit']) && (int)($remote['data_limit']??-1)!==(int)$expected['data_limit'])
        || (array_key_exists('expire',$expected) && exp_ts($expected['expire'])!==exp_ts($remote['expire']??null))) {
        fail('حجم، شناسه یا تاریخ سرور تأیید نشد. عملیات را تکرار نکنید و بخش مغایرت‌ها را بررسی کنید.',409);
    }
    return $remote;
}

function partner_statement(int $rid): array {
    $q=db()->prepare("SELECT * FROM (
        SELECT e.ts,e.id,'sale' src,e.type,e.username,e.panel_id,e.gb,e.days,e.amount,'' ref,'' note,
            e.unit_price,d.note dispute,d.reply
        FROM events e LEFT JOIN sale_disputes d ON d.event_id=e.id AND d.reseller_id=e.reseller_id
        WHERE e.reseller_id=? AND e.type IN ('create','renew','add_gb','replace_volume')
        UNION ALL
        SELECT ts,id,'payment','payment','','',0,0,-amount,ref,note,NULL,NULL,NULL
        FROM payments WHERE reseller_id=?
    ) ORDER BY ts DESC,src,id DESC LIMIT 250");
    $q->execute([$rid,$rid]);
    $rows=$q->fetchAll();
    $balance=net_debt($rid);
    foreach ($rows as &$row) {
        $row['balance_after']=$balance;
        $balance-=(int)$row['amount'];
        $row['balance_before']=$balance;
    }
    unset($row);
    $pm = panels_map();
    foreach ($rows as &$r) {
        $pid = (string)($r['panel_id'] ?? '');
        $r['panel_name'] = $pid !== '' ? ($pm[$pid]['name'] ?? $pid) : '';
    }
    unset($r);
    return $rows;
}

function followup_queue(?string $filterPanel = null): array {
    $names = own_map(); $contacts = function_exists('customer_contacts_map') ? customer_contacts_map($filterPanel) : []; $rows = []; $now = time();
    foreach (fetch_all_users(false, $filterPanel) as $u) {
        $t = exp_ts($u['expire'] ?? null);
        $status = $u['status'] ?? '';
        $keys = [];
        if ($status === 'expired' || ($t && $t <= $now && $status !== 'disabled')) $keys[] = 'expired';
        elseif ($t && $t > $now && $status !== 'disabled') {
            if ($t - $now <= 3 * 86400) $keys[] = 'exp3';
            elseif ($t - $now <= 7 * 86400) $keys[] = 'exp7';
        }
        $limit = (int)($u['data_limit'] ?? 0);
        if ($status === 'limited') $keys[] = 'limited';
        elseif ($status === 'active' && $limit > 0 && (int)($u['used_traffic'] ?? 0) / $limit >= .9) $keys[] = 'near';
        $pid = (string)($u['panel_id'] ?? default_panel_id());
        $ct = $contacts[acct_key($pid, (string)$u['username'])] ?? ['customer_name' => '', 'customer_phone' => '', 'customer_telegram' => ''];
        foreach ($keys as $key) $rows[$key][] = norm_user($u,$names,$pid) + $ct;
    }
    $due = db()->query("SELECT r.id,r.username,r.name,r.due_at,
       COALESCE((SELECT SUM(amount) FROM events WHERE reseller_id=r.id),0) -
       COALESCE((SELECT SUM(amount) FROM payments WHERE reseller_id=r.id),0) balance
       FROM resellers r WHERE r.due_at>0 AND r.due_at<=" . ($now+7*86400) . " ORDER BY r.due_at")->fetchAll();
    return ['accounts'=>$rows,'due'=>array_values(array_filter($due,fn($d)=>(int)$d['balance']>0)),'panel_warnings'=>$GLOBALS['PANEL_ERRORS']??[]];
}

function check_pending_renewal(string $name, ?string $pid = null): void {
    if ($name === '') return;
    $panel = valid_panel_id($pid);
    $q = db()->prepare("SELECT 1 FROM renew_jobs WHERE panel_id=? AND username=? AND state IN ('prepared','updated','review')");
    $q->execute([$panel, $name]);
    if ($q->fetchColumn()) fail('یک تمدید این اکانت منتظر بررسی مدیر است.', 409);
}

function finish_renewal(array $job, string $actor): void {
    $pid = valid_panel_id($job['panel_id'] ?? null);
    $p = db(); $p->beginTransaction();
    $p->prepare("UPDATE renew_jobs SET state='done',reason='' WHERE id=?")->execute([$job['id']]);
    $rid = (int)$job['reseller_id']; $gb = ($job['target_limit'] ?? 0) / 1073741824;
    if ($job['target_limit'] !== null) {
        $p->prepare('UPDATE accounts SET gb=?, is_trial=0 WHERE panel_id=? AND username=?')->execute([$gb,$pid,$job['username']]);
        volume_record($rid,-(int)$job['debit'],'تمدید ' . $job['username']);
    }
    $type = (int)$job['days'] > 0 ? 'renew' : 'replace_volume';
    add_event($rid,$job['username'],$type,(float)$gb,(int)$job['days'],(int)$job['amount'],$pid);
    $p->commit();
    if ($gb > 0 && function_exists('owner_stock_deduct')) owner_stock_deduct($pid, (float)$gb, 'تمدید ' . $job['username']);
    invalidate_users_cache($pid);
    logAct($actor,'ثبت تمدید جدید',panel_cfg($pid)['name'] . ' · ' . $job['username'] . ' · ' . $job['id']);
}

function renew_account(array $m, array $in, string $actor): array {
    $name = (string)($in['username'] ?? '');
    $pid = resolve_account_panel($name, $in['panel_id'] ?? null, $m);
    assert_access($m,$name,$pid);
    $id = $in['request_id'] ?? '';
    if (!is_string($id) || !preg_match('/^[a-f0-9]{32}$/D',$id)) fail('شناسه عملیات تمدید نامعتبر است.');
    $rid = acct_rid($name,$pid);
    $q = db()->prepare('SELECT * FROM renew_jobs WHERE id=?');
    $q->execute([$id]);
    if ($old = $q->fetch()) {
        if ($old['username'] !== $name || (string)($old['panel_id'] ?? default_panel_id()) !== $pid || (int)$old['reseller_id'] !== $rid) fail('شناسه عملیات معتبر نیست.',409);
        if ($old['state'] === 'done') return ['request_id'=>$id,'already_executed'=>true];
        if ($old['state'] === 'failed') fail('این درخواست رد شده است. برای درخواست تازه فرم را دوباره باز کنید.',409);
        fail('این تمدید در انتظار بررسی مدیر است.',409);
    }
    check_pending_renewal($name,$pid);
    $owner = $m['role'] === 'owner';
    if (!$owner && !has_permission($m,'renew_volume') && !has_permission($m,'renew_time')) {
        fail('دسترسی تمدید اشتراک برای شما فعال نیست.', 403);
    }
    actor_sale_check($m,'user_renew');
    $r = $rid ? reseller_row($rid) : null;
    // Fixed 30-day renewal for resellers (and default 30-day for owner); only volume goes up/down
    $mode = 'both';
    $gb = valid_gb($in['gb'] ?? 0);
    if ($gb <= 0) fail('حجم تمدید باید بیشتر از صفر باشد.');
    $days = $owner ? valid_int($in['days'] ?? 30, 1, 3650, 'مدت جدید') : 30;
    $cur=checked_remote($name,$pid);
    if (!empty($cur['next_plan'])) fail('این اکانت در پنل مادر پلن بعدی دارد. ابتدا مدیر پلن بعدی را بررسی کند.',409);
    if ($r && !$owner && $gb > 0 && $r['max_gb'] > 0) {
        $q = db()->prepare('SELECT COALESCE(SUM(gb),0) FROM accounts WHERE reseller_id=? AND NOT (panel_id=? AND username=?)');
        $q->execute([$rid,$pid,$name]);
        if ((float)$q->fetchColumn() + $gb > (float)$r['max_gb']) fail('سقف حجم فروش شما پر شده.');
    }
    $limit = gb2b($gb);
    $expire = time() + $days * 86400; // Automatically converts unlimited-time accounts to 30 days as well
    $debit = volume_debit($r,(int)$limit);
    $unitPrice = reseller_price_gb($r, $pid);
    $amount = (int)round($gb * $unitPrice);
    $in['panel_id'] = $pid;
    $in['mode'] = 'both';
    $in['days'] = $days;
    exact_sale_gate($m,$r,'user_renew',$in,$name,$gb,$amount,$debit,$expire,(int)($cur['id']??0),
        ['mode'=>$mode,'days'=>$days,'prior_volume'=>(int)($cur['data_limit']??0),'prior_expire'=>exp_ts($cur['expire']??null)],$pid);
    $target=scoped_user_path($m,$name,$pid);
    audit_start($actor,$rid,'user_renew',$name,audit_state($cur),
        ['data_limit'=>$limit??($cur['data_limit']??null),'expire'=>$expire??($cur['expire']??null),'used_traffic'=>$limit===null?($cur['used_traffic']??null):0],$pid);
    $job = ['id'=>$id,'reseller_id'=>$rid,'actor'=>$actor,'username'=>$name,'ts'=>time(),
        'target_limit'=>$limit,'target_expire'=>$expire,'days'=>$days,
        'amount'=>$amount,'debit'=>$debit,'state'=>'prepared','panel_id'=>$pid];
    $q = db()->prepare('INSERT INTO renew_jobs(id,reseller_id,actor,username,ts,target_limit,target_expire,days,amount,debit,state,panel_id) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');
    $q->execute(array_values($job));
    $body = [];
    if ($limit !== null) $body['data_limit'] = $limit;
    if ($expire !== null) $body['expire'] = gmdate('Y-m-d\TH:i:s\Z',$expire);
    if (($cur['status'] ?? '') !== 'disabled' && ($mode !== 'time' || ($cur['status'] ?? '') === 'expired')) $body['status'] = 'active';
    [$c,$changed] = pg('PUT',$target,$body,$pid);
    if ($c < 200 || $c >= 300) {
        $definite = in_array($c,[400,401,403,404,422],true);
        db()->prepare('UPDATE renew_jobs SET state=?,reason=? WHERE id=?')
          ->execute([$definite?'failed':'review',"PUT HTTP $c",$id]);
        fail($definite?'پنل مادر تغییر حجم یا مدت را رد کرد.':'وضعیت تمدید مشخص نیست و برای بررسی مدیر ثبت شد.',502);
    }
    if (($changed['username'] ?? null) !== $name
        || ($limit !== null && (int)($changed['data_limit'] ?? -1) !== $limit)
        || ($expire !== null && exp_ts($changed['expire'] ?? null) !== $expire)) {
        db()->prepare("UPDATE renew_jobs SET state='review',reason='Unverified change response' WHERE id=?")->execute([$id]);
        invalidate_users_cache($pid);
        fail('پاسخ تغییر اشتراک از پنل مادر قطعی نیست. تمدید برای بررسی مدیر ثبت شد.',502);
    }
    if ($limit !== null) {
        db()->prepare("UPDATE renew_jobs SET state='updated' WHERE id=?")->execute([$id]);
        [$c,$reset] = pg('POST',$target.'/reset',null,$pid);
        if ($c < 200 || $c >= 300 || ($reset['username'] ?? null) !== $name || !array_key_exists('used_traffic',$reset)) {
            invalidate_users_cache($pid);
            db()->prepare("UPDATE renew_jobs SET state='review',reason=? WHERE id=?")->execute(["RESET HTTP $c",$id]);
            fail('حجم جدید ثبت شد و تأیید ریست مصرف در دسترس نیست. مدیر باید این تمدید را بررسی کند.',502);
        }
    }
    $GLOBALS['control_audit_after']=audit_state($limit!==null?$reset:$changed);
    db()->prepare("UPDATE renew_jobs SET state='review',reason='تأیید نهایی سرور' WHERE id=?")->execute([$id]);
    $verified=verify_sale_state($pid,$name,['data_limit'=>$limit,'expire'=>$expire],(int)($cur['id']??0));
    if ((int)($verified['used_traffic']??-1)!==0) fail('ریست مصرف تأیید نشد. تمدید را تکرار نکنید.',409);
    finish_renewal($job,$actor);
    return ['request_id'=>$id];
}

function sync_issues(?string $filterPanel = null): array {
    $fp = valid_panel_id($filterPanel ?? 'all', true);
    $remote = [];
    foreach (fetch_all_users(true, $fp) as $u) {
        $remote[acct_key((string)($u['panel_id'] ?? default_panel_id()), $u['username'])] = $u;
    }
    $pm = panels_map();
    $bad = [];
    $where = $fp !== 'all' ? ' WHERE a.panel_id=' . db()->quote($fp) : '';
    foreach (db()->query('SELECT a.panel_id,a.username,a.gb,a.reseller_id,a.created,a.remote_id,r.username reseller FROM accounts a JOIN resellers r ON r.id=a.reseller_id' . $where)->fetchAll() as $a) {
        $pid = (string)($a['panel_id'] ?? default_panel_id());
        if (!empty($GLOBALS['PANEL_ERRORS'][$pid])) continue; // skip reporting missing if panel itself was unreachable
        $u = $remote[acct_key($pid, $a['username'])] ?? null;
        $kind=match(true) {
            !$u=>'missing',
            listed_account_status($a,$u)!=='verified'=>'identity',
            abs(gb2b($a['gb'])-(int)($u['data_limit']??0))>1=>'volume',
            default=>null,
        };
        if ($kind) $bad[]=$a+['panel_name'=>$pm[$pid]['name']??$pid,'remote_gb'=>$kind==='volume'?(int)$u['data_limit']/1073741824:null,'kind'=>$kind];
    }
    $jWhere = $fp !== 'all' ? ' AND panel_id=' . db()->quote($fp) : '';
    $jobs = db()->query("SELECT id,panel_id,username,ts,target_limit,target_expire,days,amount,state,reason FROM renew_jobs
        WHERE state IN ('prepared','updated','review'){$jWhere} ORDER BY ts DESC")->fetchAll();
    foreach ($jobs as &$j) {
        $pid = (string)($j['panel_id'] ?? default_panel_id());
        $j['panel_name'] = $pm[$pid]['name'] ?? $pid;
        $u = $remote[acct_key($pid, $j['username'])] ?? null;
        $j['remote_limit'] = $u['data_limit'] ?? null;
        $j['remote_expire'] = exp_ts($u['expire'] ?? null);
        $j['remote_used'] = $u['used_traffic'] ?? null;
    }
    unset($j);
    $q=db()->query("SELECT id,ts,action,target,panel_id,detail FROM control_audit WHERE state='review'
        AND action IN ('user_create','user_edit','user_migrate','user_renew'){$jWhere} ORDER BY id DESC LIMIT 50");
    return ['issues'=>$bad,'renewals'=>$jobs,'reviews'=>$q->fetchAll(),'panel_warnings'=>$GLOBALS['PANEL_ERRORS']??[]];
}

function payment_reference(mixed $input): string {
    if (!is_string($input)) fail('شماره پیگیری نامعتبر است.');
    $ref = trim(strtr($input,array_combine(preg_split('//u','۰۱۲۳۴۵۶۷۸۹',-1,PREG_SPLIT_NO_EMPTY),range(0,9))));
    if ($ref !== '' && !preg_match('/^[A-Za-z0-9-]{4,80}$/D',$ref)) fail('شماره پیگیری باید ۴ تا ۸۰ حرف انگلیسی، رقم یا خط تیره باشد.');
    return $ref;
}

function require_unused_paid_ref(string $ref): void {
    $q = db()->prepare('SELECT 1 FROM payments WHERE ref=? COLLATE NOCASE');
    $q->execute([$ref]);
    if ($q->fetchColumn()) fail('این شماره پیگیری قبلاً به‌عنوان پرداخت ثبت شده است.',409);
}

function validate_receipt_image(mixed $input): array {
    if ($input === null || $input === '') return ['',null];
    if (!is_string($input) || strlen($input) > 1400000) fail('حجم تصویر رسید حداکثر ۱ مگابایت است.');
    $bytes = base64_decode($input,true);
    if ($bytes === false || strlen($bytes) > 1048576) fail('تصویر رسید نامعتبر یا بیش از ۱ مگابایت است.');
    $meta = @getimagesizefromstring($bytes);
    $mime = $meta['mime'] ?? '';
    if (!in_array($mime,['image/png','image/jpeg','image/webp'],true) || $meta[0] > 4096 || $meta[1] > 4096) {
        fail('تصویر رسید را با فرمت JPG، PNG یا WebP و ابعاد حداکثر ۴۰۹۶ پیکسل ارسال کنید.');
    }
    return [$mime,$bytes];
}
