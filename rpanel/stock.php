<?php
declare(strict_types=1);

function stock_read_counters(string $pid): array {
    $users = [];
    $total = null;
    do {
        $offset = count($users);
        [$code,$page] = pg_try('GET', "/api/users?offset=$offset&limit=200", null, $pid);
        if ($code !== 200 || !is_array($page['users'] ?? null)) throw new RuntimeException('offline');
        $batch = $page['users'];
        $count = filter_var($page['total'] ?? null, FILTER_VALIDATE_INT);
        if ($count === false || $count < 0 || ($total !== null && $count !== $total)) {
            throw new RuntimeException('incomplete');
        }
        $total = $count;
        foreach ($batch as $user) {
            $id = filter_var($user['id'] ?? null, FILTER_VALIDATE_INT);
            $bytes = filter_var($user['lifetime_used_traffic'] ?? null, FILTER_VALIDATE_INT);
            if (!$id || $id < 0 || $bytes === false || $bytes < 0 || isset($users[$id])) {
                throw new RuntimeException('counter');
            }
            $users[$id] = $bytes;
        }
        if (count($users) > $total || (!$batch && count($users) < $total)) throw new RuntimeException('incomplete');
    } while (count($users) < $total);
    return $users;
}

function stock_record(string $pid, array $users, int $now): void {
    $p = db();
    $p->beginTransaction();
    try {
        $read = $p->prepare('SELECT * FROM stock_readings WHERE panel_id=?');
        $read->execute([$pid]);
        $prev = $read->fetch();
        if (empty($prev['ts'])) $prev = false;
        $old = $prev ? json_decode($prev['counters'], true, 512, JSON_THROW_ON_ERROR) : [];
        $bytes = 0;
        $gaps = count(array_diff_key($old,$users));
        if ($prev) {
            foreach ($users as $id=>$value) {
                if (isset($old[$id]) && $value < $old[$id]) {
                    $gaps++;
                    continue;
                }
                $bytes += $value - ($old[$id] ?? 0);
            }
        }
        $scope = owner_stock_has_pool($pid);
        if ($scope !== '' && $bytes > 0) {
            stock_charge_usage($scope, $bytes / 1073741824, 'مصرف واقعی · '.panels_map()[$pid]['name']);
        }
        $p->prepare('INSERT OR REPLACE INTO stock_readings(panel_id,ts,counters,bytes,gaps,error) VALUES(?,?,?,?,?,?)')
          ->execute([$pid,$now,json_encode($users,JSON_THROW_ON_ERROR),$bytes,$gaps,'']);
        $p->commit();
    } catch (Throwable $e) {
        if ($p->inTransaction()) $p->rollBack();
        throw $e;
    }
}

function stock_sync(bool $force=false): int {
    $lock = fopen(data_dir().'/stock.lock','c');
    if (!$lock || !flock($lock,LOCK_EX|LOCK_NB)) return 1;
    $errors = 0;
    try {
        foreach (array_keys(panels_map()) as $pid) {
            $q = db()->prepare('SELECT ts FROM stock_readings WHERE panel_id=?');
            $q->execute([$pid]);
            if (!$force && time()-(int)$q->fetchColumn()<86400) continue;
            try {
                stock_record($pid,stock_read_counters($pid),time());
            } catch (Throwable $e) {
                $errors++;
                db()->prepare("INSERT INTO stock_readings(panel_id,ts,counters,bytes,gaps,error) VALUES(?,0,'[]',0,0,'error')
                    ON CONFLICT(panel_id) DO UPDATE SET error='error'")->execute([$pid]);
            }
        }
    } finally {
        flock($lock,LOCK_UN);
        fclose($lock);
    }
    return $errors;
}
