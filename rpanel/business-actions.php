<?php
declare(strict_types=1);

switch ($act) {
    case 'book_missing_topup': {
        need_owner();
        $pid=valid_panel_id($in['panel_id']??null);
        $name=(string)($in['username']??'');
        $auditId=valid_int($in['audit_id']??0,1,PHP_INT_MAX,'شماره عملیات');
        $rid=acct_rid($name,$pid);
        if (!$rid || $rid!==(int)($in['reseller_id']??0)) fail('ابتدا تخصیص حساب به همکار را بررسی کنید.',409);
        $r=reseller_row($rid);
        $remote=checked_remote($name,$pid);
        $row=owned_rows($rid,$pid)[acct_key($pid,$name)]??null;
        if (!$row || !account_identity_matches($row,$remote)) fail('شناسه حساب تغییر کرده است.',409);
        $items=array_column(missing_topups($pid,$name,(int)$remote['id'],$rid),null,'id');
        if (!isset($items[$auditId])) fail('این عملیات قبلاً ثبت شده یا قابل بررسی نیست.',409);
        $gb=$items[$auditId]['gb'];
        $amount=$items[$auditId]['amount']??(int)round($gb*reseller_price_gb($r,$pid));
        if ($amount<=0 || $amount!==(int)($in['amount']??0)) fail('مبلغ تغییر کرده است. دوباره بررسی کنید.',409);
        $p=db();
        $p->beginTransaction();
        $claim=$p->prepare("UPDATE control_audit SET detail=? WHERE id=? AND detail='' AND reseller_id IN (0,?)");
        $claim->execute(['ثبت مالی برای همکار #'.$rid,$auditId,$rid]);
        if ($claim->rowCount()!==1) fail('این عملیات قبلاً ثبت شده است.',409);
        add_event($rid,$name,'add_gb',$gb,0,$amount,$pid);
        $p->prepare('UPDATE events SET audit_id=? WHERE id=?')->execute([$auditId,(int)$p->lastInsertId()]);
        logAct($A,'ثبت مبلغ جاافتاده',panel_cfg($pid)['name'].' · '.$name.' · #'.$auditId.' · '.$amount);
        $p->commit();
        ok(['balance_after'=>net_debt($rid)]);
    }

    case 'user_renew':
        ok(renew_account($m,$in,$A));

    case 'followup':
        need_owner();
        ok(followup_queue(valid_panel_id($in['panel_id'] ?? 'all', true)));

    case 'plan_list': {
        $fp = valid_panel_id($in['panel_id'] ?? 'all', true);
        $pm = panels_map();
        $decorate = function(array $rows) use ($pm): array {
            foreach ($rows as &$x) {
                $pid = (string)($x['panel_id'] ?? default_panel_id());
                $x['panel_id'] = $pid;
                $x['panel_name'] = $pm[$pid]['name'] ?? $pid;
            }
            unset($x);
            return $rows;
        };
        $where = $fp !== 'all' ? ' AND panel_id=' . db()->quote($fp) : '';
        if ($m['role'] === 'owner') {
            $sql = 'SELECT * FROM offer_plans' . ($fp !== 'all' ? ' WHERE panel_id=' . db()->quote($fp) : '') . ' ORDER BY id DESC';
            ok(['plans'=>$decorate(db()->query($sql)->fetchAll())]);
        }
        $r = reseller_row($m['id']);
        if (!in_array('create',reseller_permissions($r),true)) ok(['plans'=>[]]);
        $all = $decorate(db()->query('SELECT * FROM offer_plans WHERE published=1' . $where . ' ORDER BY id DESC')->fetchAll());
        ok(['plans'=>array_values(array_filter($all,function($x) use ($r) {
            return in_array((int)$x['group_id'], reseller_allowed_groups($r, (string)$x['panel_id']), true);
        }))]);
    }

    case 'plan_save': {
        need_owner();
        $id = (int)($in['id'] ?? 0);
        $pid = valid_panel_id($in['panel_id'] ?? null);
        $name = mb_substr(trim((string)($in['name'] ?? '')),0,80);
        $gb = valid_gb($in['gb'] ?? 0);
        $days = valid_int($in['days'] ?? 0,1,3650,'مدت');
        $gid = valid_int($in['group_id'] ?? 0,1,PHP_INT_MAX,'گروه');
        if ($name === '' || !$gb) fail('نام و حجم پلن را وارد کنید.');
        $published = empty($in['published']) ? 0 : 1;
        $p = db();
        if ($id > 0) $p->prepare('UPDATE offer_plans SET name=?,gb=?,days=?,group_id=?,published=?,panel_id=? WHERE id=?')->execute([$name,$gb,$days,$gid,$published,$pid,$id]);
        else $p->prepare('INSERT INTO offer_plans(name,gb,days,group_id,published,panel_id) VALUES(?,?,?,?,?,?)')->execute([$name,$gb,$days,$gid,$published,$pid]);
        logAct($A,'ذخیره پلن',panel_cfg($pid)['name'] . ' · ' . $name);
        ok();
    }

    case 'plan_delete': {
        need_owner();
        $id = valid_int($in['id'] ?? 0, 1, PHP_INT_MAX, 'شناسه پلن');
        db()->prepare('DELETE FROM offer_plans WHERE id=?')->execute([$id]);
        logAct($A, 'حذف پلن', '#' . $id);
        ok();
    }

    case 'sale_dispute': {
        require_permission($m,'finance');
        $id=valid_int($in['id']??0,1,PHP_INT_MAX,'سند');
        $note=mb_substr(trim((string)($in['note']??'')),0,400);
        if ($note==='') fail('توضیح را وارد کنید.');
        if ($m['role']==='owner') {
            $q=db()->prepare("UPDATE sale_disputes SET reply=? WHERE event_id=? AND reseller_id=? AND reply=''");
            $q->execute([$note,$id,(int)($in['reseller_id']??0)]);
        } else {
            $q=db()->prepare("INSERT OR IGNORE INTO sale_disputes(event_id,reseller_id,note,ts)
                SELECT id,reseller_id,?,? FROM events WHERE id=? AND reseller_id=? AND type IN ('create','renew','add_gb','replace_volume')");
            $q->execute([$note,time(),$id,(int)$m['id']]);
        }
        if ($q->rowCount()!==1) fail('سند یافت نشد یا قبلاً رسیدگی شده است.',409);
        ok();
    }
    case 'statement': {
        require_permission($m,'finance');
        $rid = $m['role'] === 'owner' ? (int)($in['reseller_id'] ?? 0) : (int)$m['id'];
        reseller_row($rid);
        $q = db()->prepare('SELECT 1 FROM payments WHERE reseller_id=? AND amount>0');
        $q->execute([$rid]);
        $enabled = (bool)$q->fetchColumn();
        $q = db()->prepare('SELECT id,ts,amount,ref,note,status,reviewed,payment_id,review_note,image IS NOT NULL has_image FROM receipts WHERE reseller_id=? ORDER BY id DESC LIMIT 100');
        $q->execute([$rid]);
        ok(['rows'=>partner_statement($rid),'receipts'=>$q->fetchAll(),'can_submit'=>$enabled&&has_permission($m,'receipt')]);
    }

    case 'receipt_submit': {
        require_permission($m,'finance');
        require_permission($m,'receipt');
        if ($m['role'] !== 'reseller') fail('ثبت رسید فقط از حساب همکار انجام می‌شود.',403);
        $rid = (int)$m['id'];
        $q = db()->prepare('SELECT 1 FROM payments WHERE reseller_id=? AND amount>0');
        $q->execute([$rid]);
        if (!$q->fetchColumn()) fail('پرداخت اول خارج از پنل انجام می‌شود و مدیر آن را ثبت می‌کند.',403);
        $amount = valid_int($in['amount'] ?? 0,1,1000000000000,'مبلغ');
        $ref = payment_reference($in['ref'] ?? '');
        if ($ref === '') fail('شماره پیگیری واریز را وارد کنید.');
        require_unused_paid_ref($ref);
        [$mime,$image] = validate_receipt_image($in['image'] ?? null);
        try {
            $q = db()->prepare('INSERT INTO receipts(reseller_id,ts,amount,ref,note,image_mime,image) VALUES(?,?,?,?,?,?,?)');
            foreach ([$rid,time(),$amount,$ref,mb_substr((string)($in['note'] ?? ''),0,120),$mime] as $i=>$v) {
                $q->bindValue($i+1,$v,is_int($v)?PDO::PARAM_INT:PDO::PARAM_STR);
            }
            $q->bindValue(7,$image,$image===null?PDO::PARAM_NULL:PDO::PARAM_LOB);
            $q->execute();
        } catch (PDOException $e) {
            if ((string)$e->getCode() !== '23000') throw $e;
            fail('این شماره پیگیری قبلاً برای بررسی ثبت شده است.',409);
        }
        logAct($A,'ارسال رسید','رسید در انتظار تأیید');
        ok();
    }

    case 'receipt_inbox':
        need_owner();
        ok(['rows'=>db()->query("SELECT x.id,x.ts,x.amount,x.ref,x.note,x.reseller_id,r.username,r.name,x.image IS NOT NULL has_image
            FROM receipts x JOIN resellers r ON x.reseller_id=r.id WHERE x.status='pending' ORDER BY x.id ASC LIMIT 200")->fetchAll()]);

    case 'receipt_image': {
        require_permission($m,'finance');
        $id = valid_int($in['id'] ?? 0,1,PHP_INT_MAX,'شناسه رسید');
        $q = db()->prepare('SELECT reseller_id,image_mime,image FROM receipts WHERE id=?');
        $q->execute([$id]); $img = $q->fetch();
        if (!$img || ($m['role'] !== 'owner' && (int)$img['reseller_id'] !== (int)$m['id'])) fail('تصویر رسید در دسترس نیست.',404);
        if (!$img['image'] || !in_array($img['image_mime'],['image/png','image/jpeg','image/webp'],true)) fail('تصویری برای رسید ثبت نشده.',404);
        ok(['mime'=>$img['image_mime'],'image'=>base64_encode($img['image'])]);
    }

    case 'receipt_review': {
        need_owner();
        $id = (int)($in['id'] ?? 0);
        $decision = $in['decision'] ?? '';
        if (!in_array($decision,['accepted','rejected'],true)) fail('نتیجه بررسی نامعتبر است.');
        $q = db()->prepare("SELECT * FROM receipts WHERE id=? AND status='pending'");
        $q->execute([$id]); $receipt = $q->fetch();
        if (!$receipt) fail('این رسید در انتظار بررسی نیست.',409);
        $note = mb_substr(trim((string)($in['note'] ?? '')),0,120);
        $gb = $decision === 'accepted' ? valid_gb($in['gb'] ?? 0) : 0.0;
        if ($decision === 'rejected' && $note === '') fail('علت رد رسید را بنویسید.');
        $p = db(); $rid = (int)$receipt['reseller_id'];
        if ($decision === 'accepted') require_unused_paid_ref($receipt['ref']);
        $p->beginTransaction();
        $payment = $decision === 'accepted' ? add_payment($rid,(int)$receipt['amount'],$receipt['ref'],'رسید تأییدشده #' . $id) : null;
        volume_record($rid,gb2b($gb),'شارژ رسید #' . $id);
        $p->prepare('UPDATE receipts SET status=?,reviewed=?,payment_id=?,review_note=? WHERE id=?')->execute([$decision,time(),$payment,$note,$id]);
        $p->commit();
        logAct($A,'بررسی رسید','رسید #' . $id);
        ok(['payment_id'=>$payment]);
    }

    case 'sync_issues':
        need_owner();
        ok(sync_issues($in['panel_id'] ?? 'all'));

    case 'audit_book': {
        need_owner();
        $id=valid_int($in['id']??0,1,PHP_INT_MAX,'شماره درخواست');
        $sale=checked_topup($id,false);
        if ($sale['amount']!==(int)($in['amount']??0)) fail('مبلغ درخواست تغییر کرده است.',409);
        $p=db();
        $p->beginTransaction();
        $q=$p->prepare('UPDATE control_audit SET checked_at=? WHERE id=? AND checked_at=0');
        $q->execute([time(),$id]);
        if ($q->rowCount()!==1) fail('این درخواست قبلاً رسیدگی شده است.',409);
        $rid=$sale['reseller_id'];
        $name=$sale['username'];
        $pid=$sale['panel_id'];
        add_event($rid,$name,'add_gb',$sale['add_gb'],0,$sale['amount'],$pid);
        $p->prepare('UPDATE events SET audit_id=? WHERE id=?')->execute([$id,(int)$p->lastInsertId()]);
        logAct($A,'ثبت مبلغ جاافتاده','#'.$id.' · '.$name.' · '.$sale['amount']);
        $p->commit();
        ok(['balance_after'=>net_debt($rid)]);
    }

    case 'audit_ack': {
        need_owner();
        $id=valid_int($in['id']??0,1,PHP_INT_MAX,'شماره درخواست');
        $q=db()->prepare("UPDATE control_audit SET checked_at=? WHERE id=? AND checked_at=0 AND action IN
            ('user_create','user_trial_create','user_edit','user_renew','user_reset','user_delete','user_migrate','service_hold','service_release')");
        $q->execute([time(),$id]);
        if ($q->rowCount()!==1) fail('درخواست برای بررسی پیدا نشد.',409);
        logAct($A,'بستن بررسی درخواست','#'.$id);
        ok();
    }

    case 'sync_resolve': {
        need_owner();
        $id = (string)($in['id'] ?? '');
        $resolution = $in['resolution'] ?? '';
        if (!in_array($resolution,['book','dismiss'],true)) fail('نتیجه بررسی نامعتبر است.');
        $q = db()->prepare("SELECT * FROM renew_jobs WHERE id=? AND state IN ('prepared','updated','review')");
        $q->execute([$id]); $job=$q->fetch();
        if (!$job) fail('تمدید در صف بررسی پیدا نشد.',404);
        $pid = valid_panel_id($job['panel_id'] ?? null);
        if ($resolution === 'book') {
            $cur = pg_ok('GET',ubase($job['username']),null,$pid);
            if ((int)$job['reseller_id']>0) {
                $local=owned_rows((int)$job['reseller_id'],$pid)[acct_key($pid,$job['username'])]??null;
                if (!$local || !account_identity_matches($local,$cur)) fail('شناسهٔ حساب برای ثبت تمدید تأیید نشد.',409);
            }
            if (!empty($job['customer_invoice']) && (int)($cur['id']??0)!==json_decode($job['customer_invoice'],true)['remote_id']) {
                fail('شناسهٔ حساب برای ثبت پرداخت مشتری تغییر کرده است.',409);
            }
            if ($job['target_limit'] !== null && (int)($cur['data_limit'] ?? 0) !== (int)$job['target_limit']) fail('حجم فعلی پنل مادر با تمدید مطابقت ندارد.',409);
            if ($job['target_expire'] !== null && exp_ts($cur['expire'] ?? null) !== (int)$job['target_expire']) fail('انقضای پنل مادر با تمدید مطابقت ندارد.',409);
            finish_renewal($job,$A);
        } else {
            db()->prepare("UPDATE renew_jobs SET state='failed',reason='dismissed' WHERE id=?")->execute([$id]);
            logAct($A,'بستن مغایرت بدون ثبت مالی',panel_cfg($pid)['name'] . ' · ' . $job['username']);
        }
        ok();
    }
}
