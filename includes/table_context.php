<?php
/**
 * includes/table_context.php — QR TABLE DETECTION
 * A table QR code opens   .../person1/?table=5   (or ?t=<qr_token>).
 * This file reads it, checks it against restaurant_tables, remembers it in the
 * session + a cookie, and exposes $tableNo / $tableLabel to every page.
 * Called from config/database.php (so it runs before the splash redirect).
 */
function sm_detect_table(PDO $pdo): void
{
    $found = null;
    try {
        if (isset($_GET['t']) && preg_match('/^[A-Za-z0-9\-]{4,40}$/', $_GET['t'])) {
            $st = $pdo->prepare("SELECT table_no, label FROM restaurant_tables WHERE qr_token = ?");
            $st->execute([$_GET['t']]);
            $found = $st->fetch() ?: null;
        } elseif (isset($_GET['table']) && ctype_digit((string) $_GET['table'])) {
            $st = $pdo->prepare("SELECT table_no, label FROM restaurant_tables WHERE table_no = ?");
            $st->execute([(int) $_GET['table']]);
            $found = $st->fetch() ?: null;
        } elseif (isset($_GET['clear_table'])) {
            if (!empty($_SESSION['table_no'])) table_leave($pdo, (int) $_SESSION['table_no']);
            unset($_SESSION['table_no'], $_SESSION['table_label']);
            setcookie('sm_table', '', time() - 3600, '/');
            return;
        }
        if (!$found && empty($_SESSION['table_no']) && !empty($_COOKIE['sm_table']) && ctype_digit($_COOKIE['sm_table'])) {
            $st = $pdo->prepare("SELECT table_no, label FROM restaurant_tables WHERE table_no = ?");
            $st->execute([(int) $_COOKIE['sm_table']]);
            $found = $st->fetch() ?: null;
        }
    } catch (PDOException $e) { return; }   // table not installed yet: ignore silently

    if ($found) {
        $pin = isset($_GET['pin']) && preg_match('/^\d{4}$/', (string) $_GET['pin']) ? (string) $_GET['pin'] : '';
        $c = table_claim($pdo, (int) $found['table_no'], $pin);
        if ($c['ok']) {
            $_SESSION['table_no']    = (int) $found['table_no'];
            $_SESSION['table_label'] = $found['label'];
            setcookie('sm_table', (string) $found['table_no'], time() + 60 * 60 * 6, '/');   // 6 hours
            unset($_SESSION['table_flash']);
        } else {
            $_SESSION['table_flash'] = $c['msg'];                       // shown on the table page and the cart
            $_SESSION['table_busy']  = (int) $found['table_no'];
            if ((int) ($_SESSION['table_no'] ?? 0) === (int) $found['table_no']) { unset($_SESSION['table_no'], $_SESSION['table_label']); }
            setcookie('sm_table', '', time() - 3600, '/');
        }
    } else {
        table_keepalive($pdo);
    }
}
sm_detect_table($pdo);
