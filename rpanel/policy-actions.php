<?php
declare(strict_types=1);

switch ($act) {
    case 'control_settings': {
        need_owner();
        $rid=valid_int($in['reseller_id']??0,1,PHP_INT_MAX,'همکار');
        $r=reseller_row($rid);
        $q=db()->prepare('SELECT id,ts,actor,action,target,before_values,after_values,state,detail,panel_id FROM control_audit WHERE reseller_id=? ORDER BY id DESC LIMIT 60');
        $q->execute([$rid]);
        $audit=[];
        foreach($q->fetchAll() as $row) {
            $row['before_values']=json_decode($row['before_values'],true)??[];
            $row['after_values']=json_decode($row['after_values'],true)??[];
            $pid = (string)($row['panel_id'] ?? default_panel_id());
            $row['panel_name'] = panels_map()[$pid]['name'] ?? $pid;
            $audit[]=$row;
        }
        $q=db()->prepare('SELECT panel_id,remote_id,username,state FROM held_accounts WHERE reseller_id=? ORDER BY ts DESC');
        $q->execute([$rid]);
        $holds = [];
        foreach ($q->fetchAll() as $h) {
            $pid = (string)($h['panel_id'] ?? default_panel_id());
            $h['panel_name'] = panels_map()[$pid]['name'] ?? $pid;
            $holds[] = $h;
        }
        ok(['policy'=>control_settings($r),'audit'=>$audit,'holds'=>$holds]);
    }
    case 'control_save': {
        need_owner();
        $rid=valid_int($in['reseller_id']??0,1,PHP_INT_MAX,'همکار');
        $r=reseller_row($rid);
        if ($r['archived']) fail('ابتدا این همکار را از بایگانی خارج کن.',409);
        $order=valid_gb($in['order_gb_cap']??0);
        $raw=$in['debt_cap']??null;
        $debt=$raw===null||$raw===''?null:valid_int($raw,0,1000000000000,'سقف بدهی');
        $plans=empty($in['published_plans_only'])?0:1;
        $perm=encode_permissions($in['permissions']??[]);
        $names=reseller_permissions(['permissions'=>$perm]);
        $before=control_settings($r);
        $after=array_replace($before,['permissions'=>$names,'order_gb_cap'=>$order,'debt_cap'=>$debt,'published_plans_only'=>$plans]);
        audit_start($A,$rid,$act,$r['username'],$before,$after);
        db()->prepare('UPDATE resellers SET order_gb_cap=?,debt_cap=?,published_plans_only=?,permissions=? WHERE id=?')
            ->execute([$order,$debt,$plans,$perm,$rid]);
        ok();
    }
    case 'control_switch': {
        need_owner();
        $rid=valid_int($in['reseller_id']??0,1,PHP_INT_MAX,'همکار');
        $r=reseller_row($rid);
        if ($r['archived']) fail('همکار در بایگانی است.',409);
        $switch=$in['switch']??'';
        if (!in_array($switch,['sales_hold','active'],true) || !is_bool($in['enabled']??null)) fail('کنترل درخواستی نامعتبر است.');
        $v=$in['enabled']?1:0;
        audit_start($A,$rid,$act,$r['username'],[$switch=>(int)$r[$switch]],[$switch=>$v]);
        if ($switch==='active') db()->prepare('UPDATE resellers SET active=?,session_version=session_version+1 WHERE id=?')->execute([$v,$rid]);
        else db()->prepare('UPDATE resellers SET sales_hold=? WHERE id=?')->execute([$v,$rid]);
        ok();
    }
    case 'approval_list': {
        $params=[];
        $conds=[];
        if ($m['role']==='reseller') {$conds[]='s.reseller_id=?';$params[]=$m['id'];}
        $fp = valid_panel_id($in['panel_id'] ?? 'all', true);
        if ($fp !== 'all') { $conds[] = 's.panel_id=?'; $params[] = $fp; }
        $where = $conds ? (' WHERE ' . implode(' AND ', $conds)) : '';
        $offset=valid_int($in['offset']??0,0,10000000,'صفحه');
        $q=db()->prepare("SELECT s.id,s.reseller_id,s.action,s.username,s.quote,s.status,s.ts,s.reviewed,s.note,s.panel_id,r.name,r.username reseller
          FROM sale_requests s JOIN resellers r ON r.id=s.reseller_id".$where."
          ORDER BY CASE s.status WHEN 'pending' THEN 0 WHEN 'review' THEN 1 WHEN 'running' THEN 1 WHEN 'approved' THEN 2 ELSE 3 END,s.id DESC LIMIT 51 OFFSET ".$offset);
        $q->execute($params);
        $rows=$q->fetchAll();
        foreach ($rows as &$row) {
            $pid = (string)($row['panel_id'] ?? default_panel_id());
            $row['panel_name'] = panels_map()[$pid]['name'] ?? $pid;
            $row['quote']=public_quote($m,json_decode($row['quote'],true)??[]);
            if ($row['status']==='approved' && (int)$row['reviewed']<time()-86400) $row['status']='expired';
        }
        unset($row);
        ok(['rows'=>array_slice($rows,0,50),'more'=>count($rows)>50]);
    }
    case 'approval_review': {
        need_owner();
        $id=valid_int($in['id']??0,1,PHP_INT_MAX,'درخواست');
        $state=$in['decision']??'';
        if (!in_array($state,['approved','rejected','closed'],true)) fail('تصمیم نامعتبر است.');
        $q=db()->prepare('SELECT * FROM sale_requests WHERE id=?');$q->execute([$id]);$r=$q->fetch();
        $allowed=match($state){
            'approved'=>['pending'],
            'rejected'=>['pending','approved'],
            'closed'=>['review','running'],
        };
        if (!$r || !in_array($r['status'],$allowed,true)) {
            fail('این درخواست قبلاً بررسی شده یا در وضعیت دیگری است.',409);
        }
        $note=mb_substr(trim((string)($in['note']??'')),0,240);
        if ($state!=='approved'&&$note==='') fail('توضیح تصمیم را وارد کن.');
        $pid = (string)($r['panel_id'] ?? default_panel_id());
        audit_start($A,(int)$r['reseller_id'],$act,$r['username'],['status'=>$r['status']],['status'=>$state,'request_id'=>$id],$pid);
        db()->prepare('UPDATE sale_requests SET status=?,reviewed=?,note=? WHERE id=?')->execute([$state,time(),$note,$id]);
        ok();
    }
    case 'control_accounts': {
        need_owner();
        $rid=valid_int($in['reseller_id']??0,1,PHP_INT_MAX,'همکار');reseller_row($rid);
        $own=owned_rows($rid);$rows=[];
        $matched=[];
        foreach (fetch_all_users(true) as $u) {
            $pid = (string)($u['panel_id'] ?? default_panel_id());
            $name=$u['username'];
            $key = acct_key($pid, $name);
            if (!isset($own[$key]) || !account_identity_matches($own[$key],$u)) continue;
            $rows[]=['panel_id'=>$pid,'panel_name'=>panels_map()[$pid]['name']??$pid,'username'=>$name,'remote_id'=>(int)$u['id'],'status'=>$u['status']??''];
            $matched[$key] = true;
        }
        $q=db()->prepare("SELECT panel_id,remote_id,state FROM held_accounts WHERE reseller_id=? AND state IN ('held','review')");
        $q->execute([$rid]);
        $held=[];
        foreach ($q->fetchAll() as $hr) $held[$hr['panel_id'].':'.$hr['remote_id']] = $hr['state'];
        foreach($rows as &$u){
            $hk = $u['panel_id'].':'.$u['remote_id'];
            $u['hold_state']=$held[$hk]??null;
            $u['held']=$u['hold_state']!==null;
        }
        unset($u);
        $unverified=[];
        foreach (array_diff_key($own,$matched) as $row) {
            $unverified[] = (panels_map()[$row['panel_id']]['name'] ?? $row['panel_id']) . ': ' . $row['username'];
        }
        ok(['accounts'=>$rows,'unverified'=>$unverified]);
    }
    case 'control_customer_batch': {
        need_owner();
        $rid=valid_int($in['reseller_id']??0,1,PHP_INT_MAX,'همکار');reseller_row($rid);
        $command=$in['command']??'';
        $targets=$in['targets']??null;
        if (!in_array($command,['pause','resume','clear_review'],true)||!is_array($targets)||!$targets||count($targets)>10) fail('۱ تا ۱۰ اکانت را برای این عملیات انتخاب کن.');
        $normalizedTargets = [];
        foreach ($targets as $key => $val) {
            if (is_array($val)) {
                $pid = valid_panel_id($val['panel_id'] ?? null);
                $uname = (string)($val['username'] ?? '');
                $id = valid_int($val['remote_id'] ?? 0, 1, PHP_INT_MAX, 'شناسه اکانت');
            } else {
                $rawKey = (string)$key;
                if (str_contains($rawKey, ':')) [$rawPid, $uname] = explode(':', $rawKey, 2);
                else { $rawPid = default_panel_id(); $uname = $rawKey; }
                $pid = valid_panel_id($rawPid);
                $id = valid_int($val, 1, PHP_INT_MAX, 'شناسه اکانت');
            }
            $normalizedTargets[] = [$pid, $uname, $id];
        }
        $own=owned_rows($rid);
        $remote=[];
        foreach (fetch_all_users(true) as $u) {
            $remote[acct_key((string)($u['panel_id'] ?? default_panel_id()), $u['username'])] = $u;
        }
        $p=db();$results=[];
        foreach($normalizedTargets as [$pid, $name, $id]) {
            $k = acct_key($pid, $name);
            $u=$remote[$k]??null;
            $pLabel = panels_map()[$pid]['name'] ?? $pid;
            if (!$u || !isset($own[$k]) || (int)$u['id']!==$id || !account_identity_matches($own[$k],$u)) {
                $results[]=['panel_id'=>$pid,'panel_name'=>$pLabel,'username'=>$name,'ok'=>false,'detail'=>'مالکیت یا شناسه این اکانت تغییر کرده است'];
                continue;
            }
            $pending=$p->prepare("SELECT 1 FROM renew_jobs WHERE panel_id=? AND username=? AND state IN ('prepared','updated','review')");
            $pending->execute([$pid, $name]);
            if ($pending->fetchColumn()) {$results[]=['panel_id'=>$pid,'panel_name'=>$pLabel,'username'=>$name,'ok'=>false,'detail'=>'تمدید در انتظار بررسی'];continue;}
            $q=$p->prepare('SELECT * FROM held_accounts WHERE panel_id=? AND remote_id=?');$q->execute([$pid, $id]);$old=$q->fetch();
            $status=$u['status']??'';
            if ($command==='clear_review') {
                if (!$old || (int)$old['reseller_id']!==$rid || $old['state']!=='review' || $status!=='active') {
                    $results[]=['panel_id'=>$pid,'panel_name'=>$pLabel,'username'=>$name,'ok'=>false,'detail'=>'اکانت فعال با تعلیق نامشخص پیدا نشد'];continue;
                }
                audit_start($A,$rid,'service_release',$name,['status'=>$status,'id'=>$id],['status'=>$status,'id'=>$id],$pid);
                $p->prepare('DELETE FROM held_accounts WHERE panel_id=? AND remote_id=?')->execute([$pid, $id]);
                policy_output(['ok'=>true],200);
                $results[]=['panel_id'=>$pid,'panel_name'=>$pLabel,'username'=>$name,'ok'=>true,'detail'=>'وضعیت فعال تأیید و بررسی بسته شد'];
                continue;
            }
            if ($command==='pause' && ($status!=='active'||$old)) {
                $results[]=['panel_id'=>$pid,'panel_name'=>$pLabel,'username'=>$name,'ok'=>false,'detail'=>'فقط اکانت فعال می‌تواند تعلیق شود'];continue;
            }
            if ($command==='resume' && (!$old || (int)$old['reseller_id']!==$rid || $status!=='disabled')) {
                $results[]=['panel_id'=>$pid,'panel_name'=>$pLabel,'username'=>$name,'ok'=>false,'detail'=>'اکانت از این مرکز تعلیق نشده یا وضعیت آن تغییر کرده است'];continue;
            }
            if ($command==='resume' && ((int)($u['data_limit']??0)>0 && (int)($u['used_traffic']??0)>=(int)$u['data_limit']
            || (($t=exp_ts($u['expire']??null))!==null && $t<=time()))) {
               $results[]=['panel_id'=>$pid,'panel_name'=>$pLabel,'username'=>$name,'ok'=>false,'detail'=>'ابتدا حجم یا اعتبار اکانت را تمدید کن'];continue;
            }
            $dest=$command==='pause'?'disabled':'active';
            audit_start($A,$rid,$command==='pause'?'service_hold':'service_release',$name,['status'=>$status,'id'=>$id],['status'=>$dest,'id'=>$id],$pid);
            if ($command==='pause') $p->prepare("INSERT INTO held_accounts(panel_id,remote_id,username,reseller_id,previous_status,state,ts) VALUES(?,?,?,?,?,?,?)")
                ->execute([$pid,$id,$name,$rid,$status,'review',time()]);
            [$code,$answer]=pg('PUT','/api/user/by-id/'.$id,['status'=>$dest],$pid);
            $success=$code>=200&&$code<300&&($answer['status']??'')===$dest;
            if ($success&&$command==='pause') $p->prepare("UPDATE held_accounts SET state='held' WHERE panel_id=? AND remote_id=?")->execute([$pid, $id]);
            elseif ($success||($command==='pause'&&in_array($code,[400,401,403,404,422],true))) $p->prepare('DELETE FROM held_accounts WHERE panel_id=? AND remote_id=?')->execute([$pid, $id]);
            $message=$success?'تأیید شد':'نتیجه از پنل مادر تأیید نشد';
            policy_output(['ok'=>$success,'error'=>$message],$success?200:502);
            $results[]=['panel_id'=>$pid,'panel_name'=>$pLabel,'username'=>$name,'ok'=>$success,'detail'=>$message];
            invalidate_users_cache($pid);
        }
        ok(['results'=>$results]);
    }
}
