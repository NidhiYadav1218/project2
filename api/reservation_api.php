<?php
/** api/reservation_api.php — book a table (login required). create | cancel. Staff confirm it from Admin > Reservations. */
require_once "../config/database.php";
header('Content-Type: application/json');
function out(bool $ok, string $m, array $x = []) { echo json_encode(['success' => $ok, 'message' => $m] + $x); exit; }
if (empty($_SESSION['customer_id'])) out(false, 'Please log in to book a table.', ['login' => true]);
$cid = (int) $_SESSION['customer_id'];
$b = json_decode(file_get_contents('php://input'), true) ?: [];
$action = $b['action'] ?? 'create';

if ($action === 'cancel') {
    $u = $pdo->prepare("UPDATE reservations SET status = 'cancelled' WHERE id = ? AND customer_id = ? AND status IN ('pending','confirmed')");
    $u->execute([(int) ($b['id'] ?? 0), $cid]);
    out($u->rowCount() === 1, $u->rowCount() === 1 ? 'Reservation cancelled.' : 'Could not cancel this reservation.');
}
if ($action !== 'create') out(false, 'Unknown action');

$name = trim((string) ($b['name'] ?? '')); $mobile = norm_mobile(trim((string) ($b['mobile'] ?? '')));
$party = (int) ($b['party_size'] ?? 0); $date = (string) ($b['date'] ?? ''); $time = (string) ($b['time'] ?? '');
$note = mb_substr(trim(strip_tags((string) ($b['note'] ?? ''))), 0, 200);
if (!valid_name($name)) out(false, 'Please enter your name.');
if (!valid_mobile($mobile)) out(false, 'Please enter a valid 10-digit mobile number.');
$max = max(1, (int) setting($pdo, 'reservation_max_party', 12));
if ($party < 1 || $party > $max) out(false, "Party size must be between 1 and $max. For bigger groups please call us.");
$d = DateTime::createFromFormat('Y-m-d', $date); if (!$d || $d->format('Y-m-d') !== $date) out(false, 'Please choose a valid date.');
$t = DateTime::createFromFormat('H:i', $time); if (!$t) out(false, 'Please choose a valid time.');
$when = new DateTime("$date $time:00");
if ($when < new DateTime('+30 minutes')) out(false, 'Please book at least 30 minutes ahead.');
if ($when > new DateTime('+30 days')) out(false, 'You can book up to 30 days ahead.');
$open = setting($pdo, 'open_time', '10:00'); $close = setting($pdo, 'close_time', '23:00');
$hm = $t->format('H:i');
$inside = $open <= $close ? ($hm >= $open && $hm <= $close) : ($hm >= $open || $hm <= $close);
if (!$inside) out(false, "We are open $open – $close. Please pick a time inside our opening hours.");
if (!rate_allow($pdo, 'reserve', 10, 3600)) out(false, 'Too many bookings from this device. Please call us.');
$dup = $pdo->prepare("SELECT id FROM reservations WHERE customer_id = ? AND res_date = ? AND res_time = ? AND status IN ('pending','confirmed')"); $dup->execute([$cid, $date, $hm . ':00']);
if ($dup->fetchColumn()) out(false, 'You already have a booking for that date and time.');
// the system picks a table that is REALLY free at that time (nobody else can get the same table within 90 minutes)
$pdo->beginTransaction();
try {
    $tbl = reservation_pick_table($pdo, $date, $hm, $party);
    if ($tbl === null) {
        $pdo->rollBack();
        $alt = reservation_free_times($pdo, $date, $hm, $party);
        out(false, 'Sorry, no table for ' . $party . ' is free at ' . $hm . '.' . ($alt ? ' Free times near it: ' . implode(', ', $alt) . '.' : ' Please try another day.'), ['alternatives' => $alt]);
    }
    $pdo->prepare("INSERT INTO reservations (customer_id, name, mobile, party_size, res_date, res_time, note, table_no) VALUES (?,?,?,?,?,?,?,?)")->execute([$cid, $name, $mobile, $party, $date, $hm . ':00', $note ?: null, $tbl]);
    $pdo->commit();
} catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); error_log('reservation: ' . $e->getMessage()); out(false, 'Could not book right now. Please try again.'); }
log_activity($pdo, 'reservation', 'Requested Table ' . $tbl . ' for ' . $party . ' on ' . $date . ' at ' . $hm);
out(true, 'Request received! Table ' . $tbl . ' is held for you. We will confirm shortly — check "Book a table" for the status.');
