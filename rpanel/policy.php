<?php
declare(strict_types=1);

const SALES_ACTIONS = ['user_create','user_edit','user_renew'];

function install_policy(PDO $p): void {
    col_add($p,'resellers','sales_hold','INTEGER NOT NULL DEFAULT 0');
    col_add($p,'resellers','order_gb_cap','REAL NOT NULL DEFAULT 0');
    col_add($p,'resellers','debt_cap','INTEGER');
    col_add($p,'resellers','published_plans_only','INTEGER NOT NULL DEFAULT 0');
    col_add($p,'accounts','remote_id','INTEGER NOT NULL DEFAULT 0');
    $p->exec("CREATE TABLE IF NOT EXISTS sale_requests(
        id INTEGER PRIMARY KEY, reseller_id INTEGER NOT NULL, action TEXT NOT NULL, username TEXT NOT NULL,
        payload TEXT NOT NULL, fingerprint TEXT NOT NULL, quote TEXT NOT NULL, status TEXT NOT NULL,
        ts INTEGER NOT NULL, reviewed INTEGER NOT NULL DEFAULT 0, note TEXT NOT NULL DEFAULT '', resolved INTEGER NOT NULL DEFAULT 0)");
    $p->exec('CREATE INDEX IF NOT EXISTS sale_reseller ON sale_requests(reseller_id,status)');
    $p->exec("CREATE TABLE IF NOT EXISTS control_audit(
        id INTEGER PRIMARY KEY, ts INTEGER NOT NULL, actor TEXT NOT NULL, reseller_id INTEGER NOT NULL,
        action TEXT NOT NULL, target TEXT NOT NULL, before_values TEXT NOT NULL, after_values TEXT NOT NULL,
        state TEXT NOT NULL DEFAULT 'started', detail TEXT NOT NULL DEFAULT '')");
    $p->exec('CREATE INDEX IF NOT EXISTS audit_reseller ON control_audit(reseller_id,id)');
    $p->exec("CREATE TABLE IF NOT EXISTS held_accounts(
        remote_id INTEGER PRIMARY KEY, username TEXT NOT NULL, reseller_id INTEGER NOT NULL,
        previous_status TEXT NOT NULL, state TEXT NOT NULL, ts INTEGER NOT NULL)");
}

function policy_output(array $d, int $http): void {
    $audit = $GLOBALS['control_audit_id'] ?? 0;
    $approval = $GLOBALS['control_approval_running'] ?? 0;
    if (!$audit && !$approval) return;
    unset($GLOBALS['control_audit_id'],$GLOBALS['control_approval_running']);
    try {
        $p=db();
        if ($p->inTransaction()) $p->rollBack();
        $success = !empty($d['ok']) && $http < 300;
        $msg = $success ? '' : mb_substr((string)($d['error'] ?? 'خطا'),0,240);
        if ($audit) {
            $after = json_encode($GLOBALS['control_audit_after'] ?? [],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
            $p->prepare('UPDATE control_audit SET state=?,detail=?,after_values=? WHERE id=?')
                ->execute([$success?'done':'review',$msg,$after,$audit]);
        }
        if ($approval) $p->prepare("UPDATE sale_requests SET status=?,resolved=? WHERE id=? AND status='running'")
            ->execute([$success?'done':'review',time(),$approval]);
    } catch(Throwable $e) { error_log('rpanel: operation outcome needs reconciliation'); }
}

function audit_start(string $actor, int $rid, string $action, string $name, array $before, array $intended=[], ?string $pid=null, ?int $amount=null): void {
    $p=db();
    $panel = ($pid !== null && $pid !== '' && $pid !== 'all') ? valid_panel_id($pid) : default_panel_id();
    $enc=fn($v)=>json_encode($v,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    $p->prepare('INSERT INTO control_audit(ts,actor,reseller_id,action,target,before_values,after_values,panel_id,requested_values,expected_amount) VALUES(?,?,?,?,?,?,?,?,?,?)')
        ->execute([time(),$actor,$rid,$action,$name,$enc($before),'{}',$panel,$enc($intended),$amount]);
    $GLOBALS['control_audit_id']=(int)$p->lastInsertId();
    $GLOBALS['control_audit_after']=[];
}

function audit_state(array $u): array {
    $state=array_intersect_key($u,array_flip(['status','data_limit','expire','group_ids','hwid_limit','data_limit_reset_strategy','id','used_traffic']));
    if (array_key_exists('note',$u)) $state['note_set']=trim((string)$u['note'])!=='';
    return $state;
}

function control_settings(array $r): array {
    return array_intersect_key($r,array_flip(['active','archived','sales_hold','order_gb_cap','debt_cap','published_plans_only','max_gb','price_gb','group_ids','volume_mode','due_at']))
        + ['permissions'=>reseller_permissions($r), 'panel_groups'=>reseller_panel_groups($r), 'panel_prices'=>reseller_panel_prices($r)];
}

function owned_rows(?int $rid, ?string $filterPanel = null): array {
    $where = $rid===null ? ' WHERE reseller_id>0' : ' WHERE reseller_id=?';
    $args = $rid===null ? [] : [$rid];
    if ($filterPanel !== null && $filterPanel !== '' && $filterPanel !== 'all') {
        $where .= ' AND panel_id=?';
        $args[] = valid_panel_id($filterPanel);
    }
    $q=db()->prepare('SELECT panel_id,username,remote_id,created FROM accounts' . $where);
    $q->execute($args);
    $out = [];
    foreach ($q->fetchAll() as $row) {
        $out[acct_key((string)$row['panel_id'], (string)$row['username'])] = $row;
    }
    return $out;
}

function account_identity_matches(array $local,array $remote): bool {
    $id=(int)($remote['id']??0);
    if ($id<=0) return false;
    $recorded=(int)$local['remote_id'];
    if ($recorded) return $recorded===$id;
    $created=exp_ts($remote['created_at']??null);
    return $created!==null && $created<=(int)$local['created'];
}

function account_identity_status(array $local,array $remote): string {
    if ((int)($remote['id']??0)<=0) return 'missing_id';
    if (account_identity_matches($local,$remote)) return 'verified';
    return (int)$local['remote_id'] ? 'changed_id' : 'unverified';
}

function listed_account_status(array $local,array &$remote): string {
    $status=account_identity_status($local,$remote);
    if (!in_array($status,['missing_id','unverified'],true)) return $status;
    $pid=(string)$local['panel_id'];
    $name=(string)$local['username'];
    $key=acct_key($pid,$name);
    static $lookups=[];
    if (!array_key_exists($key,$lookups)) {
        [$code,$detail]=pg_try('GET',ubase($name),null,$pid);
        $lookups[$key]=$code===200 && ($detail['username']??'')===$name ? $detail : null;
    }
    $detail=$lookups[$key];
    if (!$detail) return $status;
    $status=account_identity_status($local,$detail);
    if ($status==='verified') {
        $remote['id']=$detail['id'];
        $remote['created_at']=$detail['created_at']??$remote['created_at']??null;
    }
    return $status;
}

function checked_remote(string $name, ?string $pid = null): array {
    static $rows=[];
    $panel = valid_panel_id($pid);
    $key = acct_key($panel, $name);
    return $rows[$key] ??= pg_ok('GET', ubase($name), null, $panel);
}

function scoped_user_path(array $m, string $name, ?string $pid = null): string {
    $panel = valid_panel_id($pid);
    if ($m['role']==='owner') return ubase($name);
    assert_access($m, $name, $panel);
    return '/api/user/by-id/'.(int)checked_remote($name, $panel)['id'];
}

function actor_sale_check(array $m,string $action): void {
    if ($m['role']!=='reseller') return;
    $r=reseller_row((int)$m['id']);
    if ($r['sales_hold']) fail('فروش جدید این حساب موقتاً متوقف است. برای ادامه، با مدیر هماهنگ کن.',423);
}

function net_debt(int $rid): int {
    if (!$rid) return 0;
    $q=db()->prepare('SELECT COALESCE((SELECT SUM(amount) FROM events WHERE reseller_id=?),0)-COALESCE((SELECT SUM(amount) FROM payments WHERE reseller_id=?),0)');
    $q->execute([$rid,$rid]);
    return (int)$q->fetchColumn();
}

function sale_payload(string $action,array $in): array {
    $keys=match($action){
        'user_create'=>['panel_id','username','gb','days','plan_id','group_ids','note','request_id','hwid_limit','customer_price','customer_paid'],
        'user_edit'=>['panel_id','username','add_gb','add_days','extend_until','note','request_id','customer_price','customer_paid'],
        'user_renew'=>['panel_id','username','mode','gb','days','request_id','customer_price','customer_paid'],
    };
    $p=array_intersect_key($in,array_flip($keys));
    ksort($p);
    return $p;
}

function exact_sale_gate(array $m,?array $r,string $act,array $in,string $name,float $gb,int $amount,int $debit,?int $expire,?int $expectedAccountId=null,array $intent=[],?string $pid=null): void {
    actor_sale_check($m,$act);
    $panel = valid_panel_id($pid);
    $rid=(int)($r['id']??0);
    $debt=net_debt($rid);
    $reasons=[];
    if ($m['role']==='reseller') {
        if ((float)$r['order_gb_cap']>0 && $gb>(float)$r['order_gb_cap']) $reasons[]='حجم این سفارش از سقف هر سفارش بیشتر است';
        if ($r['debt_cap']!==null && $amount>0 && $debt+$amount>(int)$r['debt_cap']) $reasons[]='مانده بعد از خرید از سقف بدهی بیشتر است';
    }
    $request=$GLOBALS['sale_approved']??null;
    $unitPrice = $r ? reseller_price_gb($r, $panel) : 0;
    if ($act!=='user_create' && ($customerSale=customer_sale_input($in))) {
        require_permission($m,'finance');
        if (!$expectedAccountId) fail('شناسهٔ اکانت برای ثبت پرداخت دریافت نشد.',409);
        $intent['customer_sale']=$customerSale;
    }
    $quote=['panel_id'=>$panel,'panel_name'=>panel_cfg($panel)['name'],'username'=>$name,'gb'=>$gb,'unit_price'=>$unitPrice,'amount'=>$amount,'balance_after'=>$debt+$amount,
        'credit_after'=>($r['volume_mode']??'')==='prepaid'?max(0,volume_available($rid)-$debit):null,
        'expire'=>$expire,'requires_approval'=>!empty($reasons),'reasons'=>$reasons,'remote_id'=>$expectedAccountId,
        'intent'=>$intent];
    if ($m['role']==='owner' && $act==='user_edit') {
        $quote['reseller_name'] = $r ? ($r['name'] ?: $r['username']) : null;
    }
    if (array_key_exists('hwid_limit',$intent)) $quote['hwid_limit']=$intent['hwid_limit'];
    $version=hash('sha256',json_encode([$panel,$act,$rid,$name,$gb,$amount,$quote['balance_after'],$quote['credit_after'],$reasons,$expectedAccountId,$intent],JSON_UNESCAPED_UNICODE));
    if (!empty($GLOBALS['sale_quote_mode'])) ok(['quote'=>public_quote($m,$quote)+['version'=>$version]]);
    if (isset($in['quote_version']) && (!is_string($in['quote_version']) || !hash_equals($version,$in['quote_version']))) {
        fail('شرایط یا مبلغ سفارش تغییر کرد. برآورد جدید بگیر.',409);
    }
    if ($request) {
        $prior=json_decode($request['quote'],true);
        $priorPanel = $prior['panel_id'] ?? ($request['panel_id'] ?? default_panel_id());
        if (!$prior || $priorPanel!==$panel || $prior['username']!==$quote['username'] || (int)$prior['amount']!==$amount
            || (float)$prior['gb']!==$gb || ($prior['remote_id']??null)!==$expectedAccountId
            || ($prior['intent']??[])!==$intent
            || (int)$quote['balance_after']>(int)$prior['balance_after']
            || array_diff($reasons,$prior['reasons']??[])) {
            fail('مبلغ، شرایط فروش یا مشخصات اکانت عوض شده است. درخواست تازه ثبت کن.',409);
        }
        $q=db()->prepare("UPDATE sale_requests SET status='running' WHERE id=? AND status='approved'");
        $q->execute([$request['id']]);
        if ($q->rowCount()!==1) fail('این درخواست قبلاً در حال اجرا بوده است.',409);
        $GLOBALS['control_approval_running']=(int)$request['id'];
        return;
    }
    if (!$reasons) return;
    $payload=sale_payload($act,$in);
    $payload['panel_id']=$panel;
    $identity=$payload;unset($identity['request_id']);
    $fingerprint=hash('sha256',json_encode([$panel,$act,$identity,$name,$gb,$amount,$expectedAccountId,$intent],JSON_UNESCAPED_UNICODE));
    $p=db();
    $q=$p->prepare("SELECT id FROM sale_requests WHERE reseller_id=? AND fingerprint=? AND status IN ('pending','approved','running','review') AND (status<>'approved' OR reviewed>=?) ORDER BY id DESC LIMIT 1");
    $q->execute([$rid,$fingerprint,time()-86400]);$id=(int)$q->fetchColumn();
    if (!$id) {
        $p->prepare("INSERT INTO sale_requests(reseller_id,action,username,payload,fingerprint,quote,status,ts,panel_id) VALUES(?,?,?,?,?,?,'pending',?,?)")
          ->execute([$rid,$act,$name,json_encode($payload,JSON_UNESCAPED_UNICODE),$fingerprint,json_encode($quote,JSON_UNESCAPED_UNICODE),time(),$panel]);
        $id=(int)$p->lastInsertId();
        logAct(actor($m),'درخواست تأیید فروش',panel_cfg($panel)['name'].' · '.$name.' · #'.$id);
    }
    ok(['pending'=>true,'approval_id'=>$id,'quote'=>public_quote($m,$quote)]);
}

function require_unheld(int $id, ?string $pid = null): void {
    if (!$id) return;
    $panel = valid_panel_id($pid);
    $q=db()->prepare("SELECT 1 FROM held_accounts WHERE panel_id=? AND remote_id=? AND state IN ('held','review')");
    $q->execute([$panel, $id]);
    if ($q->fetchColumn()) fail('سرویس از مرکز کنترل تعلیق شده است. رفع تعلیق از همان‌جا انجام می‌شود.',423);
}

function public_quote(array $m,array $quote): array {
    if (!has_permission($m,'finance')) unset($quote['balance_after'],$quote['credit_after'],$quote['unit_price']);
    return $quote;
}

function customer_sale_input(array $in): ?array {
    if (!isset($in['customer_price']) && !isset($in['customer_paid'])) return null;
    return [
        'price'=>valid_int($in['customer_price']??null,0,1000000000000,'مبلغ فروش به مشتری'),
        'paid'=>valid_int($in['customer_paid']??null,0,1,'وضعیت پرداخت مشتری'),
    ];
}

function customer_sales_for(array $viewer,string $panel,?int $id=null): array {
    if (!has_permission($viewer,'finance')) return [];
    $where=[]; $args=[];
    if ($viewer['role']!=='owner') {
        $where[]='seller_id=?'; $args[]=(int)$viewer['id'];
    }
    if ($panel!=='all') {
        $where[]='panel_id=?'; $args[]=$panel;
    }
    if ($id!==null) {
        $where[]='remote_id=?'; $args[]=$id;
    }
    $sql='SELECT id,panel_id,remote_id,username,seller_id,price,paid,kind,created FROM customer_invoices';
    $q=db()->prepare($sql.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY id DESC');
    $q->execute($args);
    $rows=[];
    foreach ($q as $row) {
        $key=acct_key($row['panel_id'],(string)$row['remote_id']);
        $rows[$key]??=['username'=>$row['username'],'due'=>0,'received'=>0,'owner_due'=>0,'invoices'=>[]];
        if ($row['paid']) $rows[$key]['received']+=(int)$row['price'];
        else {
            $rows[$key]['due']+=(int)$row['price'];
            if (!(int)$row['seller_id']) $rows[$key]['owner_due']+=(int)$row['price'];
        }
        $rows[$key]['invoices'][]=$row;
    }
    return $rows;
}

function customer_sale_for(array $viewer,string $pid,int $id): ?array {
    return customer_sales_for($viewer,$pid,$id)[acct_key($pid,(string)$id)]??null;
}

function record_customer_invoice(string $pid,int $id,string $name,int $seller,array $sale,string $kind,?string $request=null): void {
    $q=db()->prepare('INSERT INTO customer_invoices(panel_id,remote_id,username,seller_id,price,paid,created,updated,kind,request_id)
        VALUES(?,?,?,?,?,?,?,?,?,?)');
    $q->execute([$pid,$id,$name,$seller,$sale['price'],$sale['paid'],time(),time(),$kind,$request]);
}
