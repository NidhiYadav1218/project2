<?php
/**
 * includes/_ensure_username.php
 * The register page has a Username field. Older databases don't have that column yet,
 * so add it once, silently. (full_setup.sql already creates it on a fresh install.)
 */
if (isset($pdo)) {
    try {
        if (!$pdo->query("SHOW COLUMNS FROM customers LIKE 'username'")->fetch()) {
            $pdo->exec("ALTER TABLE customers ADD COLUMN username VARCHAR(50) NULL UNIQUE AFTER name");
        }
    } catch (PDOException $e) { /* ignore: login/register still work without it */ }
}
