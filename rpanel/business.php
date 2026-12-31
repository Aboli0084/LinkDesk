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
    $q=db()->prepare("SELECT id,ts,reseller_id,before_values,after_values,expected_amount FROM control_audit
        WHERE panel_id=? AND target=? AND action='user_edit' AND reseller_id IN (0,?)
        AND state='done' AND detail='' AND checked_at=0 ORDER BY id DESC LIMIT 50");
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
            $rows[]=['id'=>(int)$row['id'],'ts'=>$ts,'gb'=>$delta/1073741824,'amount'=>(int)$row['expected_amount']>0?(int)$row['expected_amount']:null];
        }
    }
    return $rows;
}

function verify_sale_state(string $pid,string $name,array $expected,int $id): array {
    invalidate_users_cache($pid);
    $remote=pg_ok('GET',ubase($name),null,$pid);
    $GLOBALS['control_audit_after']=audit_state($remote);
    if (($remote['username']??'')!==$name || ($id>0 && (int)($remote['id']??0)!==$id)
        || (isset($expected['status']) && ($remote['status']??'')!==$expected['status'])
        || (isset($expected['used_traffic']) && (int)($remote['used_traffic']??-1)!==(int)$expected['used_traffic'])
        || (isset($expected['data_limit']) && (int)($remote['data_limit']??-1)!==(int)$expected['data_limit'])
        || (array_key_exists('expire',$expected) && exp_ts($expected['expire'])!==exp_ts($remote['expire']??null))) {
        fail('نتیجهٔ درخواست در سرور تأیید نشد. عملیات را تکرار نکنید و بخش مغایرت‌ها را بررسی کنید.',409);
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
    $finish=$p->prepare("UPDATE renew_jobs SET state='done',reason='' WHERE id=? AND state IN ('prepared','updated','review')");
    $finish->execute([$job['id']]);
    if (!$finish->rowCount()) { $p->rollBack(); return; }
    $rid = (int)$job['reseller_id']; $gb = ($job['target_limit'] ?? 0) / 1073741824;
    if ($job['target_limit'] !== null) {
        $p->prepare('UPDATE accounts SET gb=?, is_trial=0 WHERE panel_id=? AND username=?')->execute([$gb,$pid,$job['username']]);
        volume_record($rid,-(int)$job['debit'],'تمدید ' . $job['username']);
    }
    $type = (int)$job['days'] > 0 ? 'renew' : 'replace_volume';
    add_event($rid,$job['username'],$type,(float)$gb,(int)$job['days'],(int)$job['amount'],$pid);
    if (!empty($job['customer_invoice'])) {
        $invoice=json_decode($job['customer_invoice'],true,512,JSON_THROW_ON_ERROR);
        record_customer_invoice($pid,$invoice['remote_id'],$job['username'],$rid,$invoice['sale'],'renew','renew:'.$job['id']);
    }
    $p->commit();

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
        ['data_limit'=>$limit??($cur['data_limit']??null),'expire'=>$expire??($cur['expire']??null),'used_traffic'=>$limit===null?($cur['used_traffic']??null):0],$pid,$amount);
    $sale=customer_sale_input($in);
    $invoice=$sale?json_encode(['remote_id'=>(int)$cur['id'],'sale'=>$sale],JSON_THROW_ON_ERROR):'';
    $job = ['id'=>$id,'reseller_id'=>$rid,'actor'=>$actor,'username'=>$name,'ts'=>time(),
        'target_limit'=>$limit,'target_expire'=>$expire,'days'=>$days,
        'amount'=>$amount,'debit'=>$debit,'state'=>'prepared','panel_id'=>$pid,'customer_invoice'=>$invoice];
    $q = db()->prepare('INSERT INTO renew_jobs(id,reseller_id,actor,username,ts,target_limit,target_expire,days,amount,debit,state,panel_id,customer_invoice) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)');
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

function comparison_target(string $pid,string $name,array $remote,int $id): array {
    static $details=[];
    $key=acct_key($pid,$name);
    if (!isset(panels_map()[$pid]) || !empty($GLOBALS['PANEL_ERRORS'][$pid])) return [null,true];
    $user=$remote[$key]??null;
    if (!$user || ($id && empty($user['id']))) {
        if (!isset($details[$key])) $details[$key]=pg_try('GET',ubase($name),null,$pid);
        [$code,$data]=$details[$key];
        if ($code===404 && !$user) return [null,false];
        if ($code!==200 || ($data['username']??'')!==$name) return [null,true];
        $user=$data;
    }
    if ($id && (int)($user['id']??0)!==$id) return [null,true];
    return [$user,false];
}

function compare_requests(string $fp,array $remote): array {
    $sql="SELECT a.id,a.ts,a.action,a.target,a.panel_id,a.detail,a.state,a.reseller_id,a.before_values,
        a.requested_values,a.after_values,a.expected_amount,a.checked_at,
        (SELECT SUM(e.amount) FROM events e WHERE e.audit_id=a.id AND e.reseller_id=a.reseller_id) AS booked
        FROM control_audit a WHERE a.action IN ('user_create','user_trial_create','user_edit','user_renew',
        'user_reset','user_delete','user_migrate','service_hold','service_release')
        AND (a.requested_values IS NOT NULL OR a.state IN ('review','started'))";
    $params=[];
    if ($fp!=='all') {
        $sql.=" AND (a.panel_id=? OR (a.action='user_migrate' AND json_extract(a.requested_values,'$.destination')=?))";
        $params=[$fp,$fp];
    }
    $q=db()->prepare($sql.' ORDER BY a.id DESC');
    $q->execute($params);
    $rows=[];
    $seen=[];
    foreach ($q as $a) {
        $pid=$a['panel_id'];
        $key=acct_key($pid,$a['target']);
        $before=json_decode($a['before_values'],true)?:[];
        $want=json_decode($a['requested_values']??'',true)?:[];
        $after=json_decode($a['after_values'],true)?:[];
        $legacy=$a['requested_values']===null;
        $amount=$a['expected_amount']===null?null:(int)$a['expected_amount'];
        $booked=$a['booked']===null?null:(int)$a['booked'];
        $moneyIssue=$amount>0 && $amount!==$booked;
        $fields=[];
        $unknown=false;
        $different=0;
        $matched=0;
        $migration=$a['action']==='user_migrate';
        $destination=$want['destination']??null;
        $identity=(int)($before['id']??($migration?0:($after['id']??0)));
        $target=$dest=null;
        $offline=$destOffline=false;
        $destKey=$destination?acct_key($destination,(string)($want['username']??'')):'';
        $resolved=false;
        $superseded=false;
        foreach (['status','data_limit','expire','used_traffic'] as $field) {
            if (!array_key_exists($field,$want)) continue;
            $toDest=$migration && $field!=='status';
            $scope=$toDest?$destKey:$key;
            if (isset($seen[$scope][$field]) || isset($seen[$scope]['deleted'])) {
                $superseded=true;
                continue;
            }
            $seen[$scope][$field]=true;
            if ($field==='status' && $want[$field]==='deleted') $seen[$scope]['deleted']=true;
            if (!$resolved) {
                [$target,$offline]=comparison_target($pid,$a['target'],$remote,$identity);
                if ($migration && $destination) {
                    [$dest,$destOffline]=comparison_target($destination,$want['username'],$remote,(int)($after['id']??0));
                }
                $resolved=true;
            }
            $current=$toDest?$dest:$target;
            $unavailable=$toDest?$destOffline:$offline;
            $actual=$current[$field]??null;
            if (!$current && !$unavailable && $field==='status') $actual='deleted';
            if ($field==='expire') {
                $actual=exp_ts($actual);
                $want[$field]=exp_ts($want[$field]);
            }
            $old=$before[$field]??null;
            if ($field==='expire') $old=exp_ts($old);
            $known=!$unavailable && (!$current || array_key_exists($field,$current));
            $same=$known && ($field==='status'?$actual===$want[$field]:(int)$actual===(int)$want[$field] && ($current!==null));
            if (!$known) $unknown=true;
            elseif ($same && ($old!==$want[$field] || $toDest)) $matched++;
            elseif (!$same) $different++;
            $fields[]=['key'=>$field,'before'=>$old,'requested'=>$want[$field],'missing'=>!$current && $known,
                'actual'=>$known?$actual:null,'known'=>$known,'match'=>$same,'destination'=>$toDest];
        }
        if ($a['checked_at'] || (!$legacy && !$fields && !$moneyIssue && $a['state']==='done')) continue;
        if ($legacy) $result='legacy';
        elseif ($unknown||$offline||$destOffline) $result='unknown';
        elseif ($different) $result=$matched?'partial':'not_applied';
        elseif ($moneyIssue) $result='billing';
        elseif ($a['state']!=='done') $result='review';
        else continue;
        $rows[]=['id'=>(int)$a['id'],'ts'=>(int)$a['ts'],'action'=>$a['action'],'target'=>$a['target'],
            'panel_id'=>$pid,'destination'=>$destination,'new_name'=>$want['username']??null,
            'result'=>$result,'detail'=>$a['detail'],'fields'=>$fields,'amount'=>$amount,'booked'=>$booked,
            'reseller_id'=>(int)$a['reseller_id'],'superseded'=>$superseded,
            'can_book'=>$result==='billing' && $a['action']==='user_edit' && !$superseded && $target
                && $booked===null && (int)$a['reseller_id']>0 && $identity>0
                && (int)($want['data_limit']??0)>(int)($before['data_limit']??0),
            'can_retry'=>$result==='not_applied' && $a['action']==='user_edit' && !$superseded && (int)$a['reseller_id']>0
                && $booked===null && $amount>0 && $identity>0 && $target
                && (int)($before['data_limit']??0)===(int)($target['data_limit']??-1)
                && (int)($want['data_limit']??0)>(int)($before['data_limit']??0)
                && exp_ts($before['expire']??null)===exp_ts($want['expire']??null)
                && exp_ts($target['expire']??null)===exp_ts($before['expire']??null)
                && !isset($want['status']) && exp_ts($target['expire']??null)>time()];
    }
    return $rows;
}

function checked_topup(int $id,bool $retry): array {
    $q=db()->prepare("SELECT * FROM control_audit WHERE id=? AND action='user_edit' AND checked_at=0 AND expected_amount>0");
    $q->execute([$id]);
    $a=$q->fetch();
    if (!$a) fail('درخواست برای رسیدگی در دسترس نیست.',409);
    $pid=valid_panel_id($a['panel_id']);
    $name=$a['target'];
    $rid=(int)$a['reseller_id'];
    $before=json_decode($a['before_values'],true);
    $want=json_decode($a['requested_values'],true);
    $delta=(int)($want['data_limit']??0)-(int)($before['data_limit']??0);
    $cur=checked_remote($name,$pid);
    $q=db()->prepare("SELECT 1 FROM events WHERE audit_id=? UNION ALL
        SELECT 1 FROM control_audit WHERE panel_id=? AND target=? AND id>? AND action IN
        ('user_edit','user_create','user_trial_create','user_renew','user_migrate','user_delete','user_assign')");
    $q->execute([$id,$pid,$name,$id]);
    if ($q->fetchColumn() || $delta<=0 || !$rid || acct_rid($name,$pid)!==$rid
        || (int)($before['id']??0)<=0 || (int)($cur['id']??0)!==(int)$before['id']
        || ($cur['username']??'')!==$name || !isset($cur['data_limit'])
        || (int)$cur['data_limit']!==(int)($retry?$before['data_limit']:$want['data_limit'])
        || exp_ts($cur['expire']??null)!==exp_ts($want['expire']??null)
        || ($retry && (isset($want['status']) || exp_ts($before['expire']??null)!==exp_ts($want['expire']??null)
            || exp_ts($cur['expire']??null)<=time()))) {
        fail('شرایط حساب تغییر کرده است. ابتدا مغایرت‌ها را دوباره بررسی کنید.',409);
    }
    $local=owned_rows($rid,$pid)[acct_key($pid,$name)]??null;
    if (!$local || !account_identity_matches($local,$cur)) fail('تخصیص همکار باید تأیید شود.',409);
    return ['panel_id'=>$pid,'username'=>$name,'reseller_id'=>$rid,'add_gb'=>$delta/1073741824,
        'amount'=>(int)$a['expected_amount'],'audit_id'=>$id];
}

function sync_issues(?string $filterPanel = null): array {
    $fp = valid_panel_id($filterPanel ?? 'all', true);
    $remote = [];
    $servers=$fp==='all'?array_keys(panels_map()):[$fp];
    foreach ($servers as $pid) {
        foreach (fetch_panel_users($pid,true,false)??[] as $u) {
            $remote[acct_key($pid,$u['username'])]=$u;
        }
    }
    $pm = panels_map();
    $bad = [];
    $where = $fp !== 'all' ? ' WHERE a.panel_id=' . db()->quote($fp) : '';
    foreach (db()->query('SELECT a.panel_id,a.username,a.gb,a.reseller_id,a.created,a.remote_id,r.username reseller FROM accounts a JOIN resellers r ON r.id=a.reseller_id' . $where)->fetchAll() as $a) {
        $pid = (string)($a['panel_id'] ?? default_panel_id());
        if (!empty($GLOBALS['PANEL_ERRORS'][$pid])) continue; // skip reporting missing if panel itself was unreachable
        $u = $remote[acct_key($pid, $a['username'])] ?? null;
        $identity=$u?listed_account_status($a,$u):null;
        $kind=match(true) {
            !$u=>'missing',
            $identity!=='verified'=>'identity',
            abs(gb2b($a['gb'])-(int)($u['data_limit']??0))>1=>'volume',
            default=>null,
        };
        if ($kind) $bad[]=$a+['panel_name'=>$pm[$pid]['name']??$pid,'remote_gb'=>$kind==='volume'?(int)$u['data_limit']/1073741824:null,'kind'=>$kind,'assignment_status'=>$identity];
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
    $reviews=compare_requests($fp,$remote);
    return ['issues'=>$bad,'renewals'=>$jobs,'reviews'=>$reviews,'panel_warnings'=>$GLOBALS['PANEL_ERRORS']??[]];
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
