<?php
/**
 * includes/tables.php — ONE guest (or group) per table, and no double bookings.
 *
 * TABLE SESSION: the first guest who scans a table QR / picks a table "claims" it. The table is then
 *   held for them (15 minutes while they only look at the menu, and for as long as they have an open order).
 *   Another guest who tries the same table is told it is in use. They can join the SAME group by typing the
 *   4-digit table PIN that the first guest (or the waiter) can see. The table is freed automatically
 *   when all its orders are finished, or by the waiter ("Free table").
 * RESERVATIONS: the system picks a table that is really free at that time (no overlap within 90 minutes).
 */
const TABLE_HOLD_MINUTES = 15;
const RESERVATION_SLOT_MINUTES = 90;

function tbl_me(): array {
    return ['key' => substr(md5(session_id()), 0, 12), 'cid' => !empty($_SESSION['customer_id']) ? (int) $_SESSION['customer_id'] : 0];
}

/** close sessions nobody uses any more */
function tbl_cleanup(PDO $pdo): void {
    static $done = false; if ($done) return; $done = true;
    try {
        $open = "NOT EXISTS (SELECT 1 FROM orders o WHERE o.table_no = s.table_no AND o.order_type = 'dine_in' AND o.created_at >= s.created_at AND o.status NOT IN ('completed','cancelled'))";
        $any  = "EXISTS (SELECT 1 FROM orders o WHERE o.table_no = s.table_no AND o.order_type = 'dine_in' AND o.created_at >= s.created_at)";
        // 1) only looked at the menu and went away
        $pdo->exec("UPDATE table_sessions s SET s.status='closed', s.closed_at=NOW(), s.closed_by='auto (idle)' WHERE s.status='active' AND s.owner_key <> 'staff' AND s.last_seen < (NOW() - INTERVAL " . TABLE_HOLD_MINUTES . " MINUTE) AND $open");
        // 2) staff-seated table nobody ordered at for 3 hours
        $pdo->exec("UPDATE table_sessions s SET s.status='closed', s.closed_at=NOW(), s.closed_by='auto (idle)' WHERE s.status='active' AND s.owner_key = 'staff' AND s.last_seen < (NOW() - INTERVAL 3 HOUR) AND $open");
        // 3) the meal is finished: every order of the table is completed or cancelled
        $pdo->exec("UPDATE table_sessions s SET s.status='closed', s.closed_at=NOW(), s.closed_by='auto (meal finished)' WHERE s.status='active' AND $any AND $open");
        $pdo->exec("UPDATE restaurant_tables t SET t.status='free' WHERE t.status='occupied' AND NOT EXISTS (SELECT 1 FROM table_sessions s WHERE s.table_no = t.table_no AND s.status='active')");
    } catch (Throwable $e) { error_log('tbl_cleanup: ' . $e->getMessage()); }
}

function tbl_session(PDO $pdo, int $tableNo): ?array {
    $s = $pdo->prepare("SELECT * FROM table_sessions WHERE table_no = ? AND status = 'active' ORDER BY id DESC LIMIT 1"); $s->execute([$tableNo]);
    return $s->fetch() ?: null;
}
function tbl_is_member(PDO $pdo, array $s): bool {
    $me = tbl_me();
    if ($s['owner_key'] === $me['key'] || ($me['cid'] && (int) $s['owner_customer_id'] === $me['cid'])) return true;
    $m = $pdo->prepare("SELECT 1 FROM table_members WHERE session_id = ? AND (member_key = ? OR (customer_id IS NOT NULL AND customer_id = ?))"); $m->execute([$s['id'], $me['key'], $me['cid'] ?: -1]);
    return (bool) $m->fetchColumn();
}

/** a confirmed reservation for this table starting soon (or just started)? returns the reservation row */
function tbl_reserved_soon(PDO $pdo, int $tableNo): ?array {
    $r = $pdo->prepare("SELECT * FROM reservations WHERE table_no = ? AND status = 'confirmed' AND res_date = CURDATE() AND res_time BETWEEN (CURTIME() - INTERVAL 15 MINUTE) AND (CURTIME() + INTERVAL 60 MINUTE) ORDER BY res_time LIMIT 1");
    $r->execute([$tableNo]); return $r->fetch() ?: null;
}

/**
 * Try to take / keep a table for this guest.
 * @return array{ok:bool,msg:string,reason:string,pin:string,owner:bool}
 */
function table_claim(PDO $pdo, int $tableNo, string $pin = ''): array {
    $res = ['ok' => false, 'msg' => '', 'reason' => '', 'pin' => '', 'owner' => false];
    try {
        tbl_cleanup($pdo);
        $me = tbl_me();
        $pdo->beginTransaction();
        $t = $pdo->prepare("SELECT table_no, label, status FROM restaurant_tables WHERE table_no = ? FOR UPDATE"); $t->execute([$tableNo]); $t = $t->fetch();
        if (!$t) { $pdo->rollBack(); $res['msg'] = 'That table does not exist.'; $res['reason'] = 'missing'; return $res; }
        $label = $t['label'] ?: "Table $tableNo";
        $s = tbl_session($pdo, $tableNo);
        if ($s) {
            if (tbl_is_member($pdo, $s)) {
                $pdo->prepare("UPDATE table_sessions SET last_seen = NOW() WHERE id = ?")->execute([$s['id']]); $pdo->commit();
                return ['ok' => true, 'msg' => '', 'reason' => '', 'pin' => $s['pin'], 'owner' => $s['owner_key'] === $me['key'] || ($me['cid'] && (int) $s['owner_customer_id'] === $me['cid'])];
            }
            if ($pin !== '' && hash_equals($s['pin'], $pin)) {
                $pdo->prepare("INSERT IGNORE INTO table_members (session_id, member_key, customer_id) VALUES (?,?,?)")->execute([$s['id'], $me['key'], $me['cid'] ?: null]);
                $pdo->prepare("UPDATE table_sessions SET last_seen = NOW() WHERE id = ?")->execute([$s['id']]); $pdo->commit();
                log_activity($pdo, 'table_joined', "Joined $label with the table PIN");
                return ['ok' => true, 'msg' => '', 'reason' => '', 'pin' => $s['pin'], 'owner' => false];
            }
            $pdo->rollBack();
            return ['ok' => false, 'reason' => 'busy', 'pin' => '', 'owner' => false,
                    'msg' => "$label is already being used by another guest. Please choose a free table" . ($pin !== '' ? ' (that PIN is not correct).' : ', or enter the table PIN to join your group.')];
        }
        if ($t['status'] === 'cleaning') { $pdo->rollBack(); return ['ok' => false, 'reason' => 'cleaning', 'pin' => '', 'owner' => false, 'msg' => "$label is being cleaned right now. Please choose another table or try again in a few minutes."]; }
        $rv = tbl_reserved_soon($pdo, $tableNo);
        if ($rv && !($me['cid'] && (int) $rv['customer_id'] === $me['cid'])) {
            $pdo->rollBack();
            return ['ok' => false, 'reason' => 'reserved', 'pin' => '', 'owner' => false, 'msg' => "$label is reserved for " . substr($rv['res_time'], 0, 5) . '. Please choose another table.'];
        }
        $newPin = (string) random_int(1000, 9999);
        $pdo->prepare("INSERT INTO table_sessions (table_no, owner_key, owner_customer_id, owner_name, pin, last_seen) VALUES (?,?,?,?,?,NOW())")
            ->execute([$tableNo, $me['key'], $me['cid'] ?: null, $_SESSION['user_name'] ?? null, $newPin]);
        $pdo->prepare("UPDATE restaurant_tables SET status = 'occupied' WHERE table_no = ?")->execute([$tableNo]);
        if ($rv) $pdo->prepare("UPDATE reservations SET status = 'seated' WHERE id = ?")->execute([$rv['id']]);
        $pdo->commit();
        log_activity($pdo, 'table_claimed', "Took $label");
        return ['ok' => true, 'msg' => '', 'reason' => '', 'pin' => $newPin, 'owner' => true];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('table_claim: ' . $e->getMessage());
        return ['ok' => true, 'msg' => '', 'reason' => 'error', 'pin' => '', 'owner' => false];   // never block ordering because of a bug
    }
}

/** staff action: free the table now (guests left) — optionally mark it for cleaning */
function table_release(PDO $pdo, int $tableNo, string $by, bool $cleaning = false): void {
    $pdo->prepare("UPDATE table_sessions SET status='closed', closed_at=NOW(), closed_by=? WHERE table_no=? AND status='active'")->execute([mb_substr($by, 0, 60), $tableNo]);
    $pdo->prepare("UPDATE restaurant_tables SET status = ? WHERE table_no = ?")->execute([$cleaning ? 'cleaning' : 'free', $tableNo]);
}

/** staff action: seat walk-in guests. Gives a PIN the waiter can read out so the group can order from their phones */
function table_seat_by_staff(PDO $pdo, int $tableNo, string $by): array {
    tbl_cleanup($pdo);
    if (tbl_session($pdo, $tableNo)) return [false, 'Table is already in use.', ''];
    $pin = (string) random_int(1000, 9999);
    $pdo->prepare("INSERT INTO table_sessions (table_no, owner_key, owner_name, pin, last_seen) VALUES (?, 'staff', ?, ?, NOW())")->execute([$tableNo, mb_substr($by, 0, 80), $pin]);
    $pdo->prepare("UPDATE restaurant_tables SET status = 'occupied' WHERE table_no = ?")->execute([$tableNo]);
    return [true, 'Seated', $pin];
}

/** every table with its live state for the guest-facing pickers */
function table_board(PDO $pdo): array {
    tbl_cleanup($pdo);
    $out = [];
    foreach ($pdo->query("SELECT table_no, label, seats, status FROM restaurant_tables ORDER BY table_no")->fetchAll() as $t) {
        $s = tbl_session($pdo, (int) $t['table_no']); $mine = $s ? tbl_is_member($pdo, $s) : false;
        $state = $s ? 'busy' : ($t['status'] === 'cleaning' ? 'cleaning' : (tbl_reserved_soon($pdo, (int) $t['table_no']) ? 'reserved' : 'free'));
        $out[(int) $t['table_no']] = ['table_no' => (int) $t['table_no'], 'label' => $t['label'], 'seats' => (int) $t['seats'], 'state' => $state, 'mine' => $mine];
    }
    return $out;
}

/** keep my hold alive (called on page loads, at most once a minute) and drop the table from my session if someone else owns it now */
function table_keepalive(PDO $pdo): void {
    if (empty($_SESSION['table_no'])) return;
    if (!empty($_SESSION['__tbl_chk']) && time() - $_SESSION['__tbl_chk'] < 60) return;
    $_SESSION['__tbl_chk'] = time();
    $c = table_claim($pdo, (int) $_SESSION['table_no']);
    if (!$c['ok']) { unset($_SESSION['table_no'], $_SESSION['table_label']); setcookie('sm_table', '', time() - 3600, '/'); $_SESSION['table_flash'] = $c['msg']; }
}

/* ---------------- reservations: pick a table that is really free ---------------- */
function reservation_pick_table(PDO $pdo, string $date, string $hm, int $party): ?int {
    $q = $pdo->prepare("SELECT t.table_no FROM restaurant_tables t WHERE t.seats >= ? AND t.status <> 'cleaning' AND NOT EXISTS (
            SELECT 1 FROM reservations r WHERE r.table_no = t.table_no AND r.res_date = ? AND r.status IN ('pending','confirmed','seated')
              AND ABS(TIME_TO_SEC(TIMEDIFF(r.res_time, ?))) < " . (RESERVATION_SLOT_MINUTES * 60) . ") ORDER BY t.seats, t.table_no LIMIT 1 FOR UPDATE");
    $q->execute([$party, $date, $hm . ':00']);
    $n = $q->fetchColumn(); return $n === false ? null : (int) $n;
}
function reservation_free_times(PDO $pdo, string $date, string $hm, int $party): array {
    $times = [];
    foreach ([-180, -150, -120, -90, -60, -30, 30, 60, 90, 120, 150, 180] as $d) {
        $t = date('H:i', strtotime("$date $hm") + $d * 60);
        if (strtotime("$date $t") < time() + 1800) continue;
        $q = $pdo->prepare("SELECT 1 FROM restaurant_tables t WHERE t.seats >= ? AND NOT EXISTS (SELECT 1 FROM reservations r WHERE r.table_no = t.table_no AND r.res_date = ? AND r.status IN ('pending','confirmed','seated') AND ABS(TIME_TO_SEC(TIMEDIFF(r.res_time, ?))) < " . (RESERVATION_SLOT_MINUTES * 60) . ") LIMIT 1");
        $q->execute([$party, $date, $t . ':00']); if ($q->fetchColumn()) $times[] = $t;
        if (count($times) >= 4) break;
    }
    return $times;
}

/** guest taps "Leave table": free it if they were the owner and nothing is still being served */
function table_leave(PDO $pdo, int $tableNo): void {
    $s = tbl_session($pdo, $tableNo); if (!$s || !tbl_is_member($pdo, $s)) return;
    $open = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE table_no = ? AND order_type = 'dine_in' AND created_at >= ? AND status NOT IN ('completed','cancelled')");
    $open->execute([$tableNo, $s['created_at']]);
    if ((int) $open->fetchColumn() === 0 && $s['owner_key'] !== 'staff') table_release($pdo, $tableNo, 'guest left');
}
