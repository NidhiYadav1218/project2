<?php
/**
 * includes/demo_seed.php — optional demo data for viva / screenshots.
 * Creates 5 demo customers (password Demo@1234), ~14 days of completed orders with payments,
 * a few live orders for the kitchen board, and some reviews. Orders are tagged "DM…" so they are easy to spot.
 */
function sm_demo_seed(PDO $pdo): string {
    if ($pdo->query("SELECT COUNT(*) FROM orders WHERE order_code LIKE 'DM%'")->fetchColumn() > 0) return 'Demo data is already installed.';
    mt_srand(42);
    $hash = password_hash('Demo@1234', PASSWORD_DEFAULT);
    $names = ['Aarav Shah', 'Diya Patel', 'Kabir Mehta', 'Isha Desai', 'Rohan Joshi'];
    $cust = [];
    foreach ($names as $i => $n) {
        $mob = '90000000' . str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT);
        $pdo->prepare("INSERT IGNORE INTO customers (name, mobile, email, password, loyalty_points) VALUES (?,?,?,?,0)")->execute([$n, $mob, 'demo' . ($i + 1) . '@example.com', $hash]);
        $s = $pdo->prepare("SELECT id FROM customers WHERE mobile = ?"); $s->execute([$mob]); $cust[] = (int) $s->fetchColumn();
    }
    $items = $pdo->query("SELECT m.id, m.name, m.price FROM menu_items m JOIN categories c ON c.id = m.category_id WHERE c.status='active' AND m.stock_status='in_stock'")->fetchAll();
    $tables = $pdo->query("SELECT table_no FROM restaurant_tables")->fetchAll(PDO::FETCH_COLUMN) ?: [1];
    $tax = (float) setting($pdo, 'tax_percent', 5);
    $insO = $pdo->prepare("INSERT INTO orders (customer_id, order_code, total_amount, status, created_at, table_no, order_type, subtotal, discount_amount, tax_amount, payment_method, payment_status, eta_minutes, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    $insI = $pdo->prepare("INSERT INTO order_items (order_id, menu_item_id, item_name, quantity, price) VALUES (?,?,?,?,?)");
    $insP = $pdo->prepare("INSERT INTO payments (order_id, method, amount, status, txn_ref, paid_at) VALUES (?,?,?,?,?,?)");
    $insL = $pdo->prepare("INSERT INTO order_status_log (order_id, status, note, changed_by, created_at) VALUES (?,?,?,?,?)");
    $insF = $pdo->prepare("INSERT INTO feedback (customer_id, order_id, rating, comment, status, admin_reply, created_at) VALUES (?,?,?,?,?,?,?)");
    $comments = ['Loved the food and the QR ordering was super smooth!', 'Tasty and arrived quickly. Will order again.', 'Great ambience, the paneer tikka was perfect.', 'Good food but the wait was a bit long.', 'Excellent variety — tried Japanese for the first time.', 'Pizza was fantastic and hot. Payment by UPI took seconds.', 'Average experience, portion size could be better.'];
    $count = 0; $seq = 0;
    for ($d = 13; $d >= 0; $d--) {
        $perDay = mt_rand(4, 9) + (in_array((int) date('N', strtotime("-$d day")), [5, 6, 7], true) ? 4 : 0);
        for ($k = 0; $k < $perDay; $k++) {
            $hour = [12, 13, 13, 14, 19, 19, 20, 20, 21, 22][mt_rand(0, 9)]; $ts = date('Y-m-d H:i:s', strtotime("-$d day") - (int) date('H') * 3600 + $hour * 3600 + mt_rand(0, 3000));
            if ($d === 0 && strtotime($ts) > time() - 600) $ts = date('Y-m-d H:i:s', time() - mt_rand(900, 7200));
            $lines = []; $sub = 0;
            foreach ((array) array_rand($items, mt_rand(1, 4)) as $ix) { $it = $items[$ix]; $q = mt_rand(1, 2); $lines[] = [$it, $q]; $sub += $it['price'] * $q; }
            $cancel = mt_rand(1, 100) <= 5; $status = $cancel ? 'cancelled' : 'completed';
            $disc = mt_rand(1, 100) <= 15 ? round($sub * .1, 2) : 0; $tx = round(($sub - $disc) * $tax / 100, 2); $total = round($sub - $disc + $tx, 2);
            $method = ['upi', 'upi', 'upi', 'cash', 'card'][mt_rand(0, 4)]; $type = mt_rand(1, 100) <= 80 ? 'dine_in' : 'takeaway'; $tbl = $type === 'dine_in' ? $tables[array_rand($tables)] : null;
            $code = 'DM' . date('ymd', strtotime($ts)) . str_pad((string) (++$seq), 3, '0', STR_PAD_LEFT);
            $insO->execute([$cust[array_rand($cust)], $code, $total, $status, $ts, $tbl, $type, $sub, $disc, $tx, $method, $cancel ? 'unpaid' : 'paid', 20, $ts]); $oid = (int) $pdo->lastInsertId();
            foreach ($lines as [$it, $q]) $insI->execute([$oid, $it['id'], $it['name'], $q, $it['price']]);
            $insP->execute([$oid, $method, $total, $cancel ? 'failed' : 'paid', $method === 'upi' && !$cancel ? 'DEMO' . strtoupper(bin2hex(random_bytes(4))) : null, $cancel ? null : $ts]);
            foreach (['placed', 'confirmed', 'preparing', 'ready', 'served', 'completed'] as $j => $st) { if ($cancel && $j > 0) break; $insL->execute([$oid, $st, null, $j ? 'admin:demo' : 'customer', date('Y-m-d H:i:s', strtotime($ts) + $j * 240)]); }
            if ($cancel) $insL->execute([$oid, 'cancelled', 'Customer changed mind', 'admin:demo', date('Y-m-d H:i:s', strtotime($ts) + 300)]);
            elseif (mt_rand(1, 100) <= 45) { $r = [5, 5, 5, 4, 4, 3][mt_rand(0, 5)]; $insF->execute([$cust[array_rand($cust)], $oid, $r, $comments[mt_rand(0, 6)], $r >= 4 ? 'approved' : 'new', $r === 5 && mt_rand(0, 2) === 0 ? 'Thank you so much — see you again soon! 💜' : null, $ts]); }
            $count++;
        }
    }
    // live orders for the kitchen board
    foreach ([['placed', 'unpaid', 'upi'], ['preparing', 'paid', 'upi'], ['preparing', 'unpaid', 'cash'], ['ready', 'paid', 'card']] as $n => [$st, $ps, $m]) {
        $ts = date('Y-m-d H:i:s', time() - mt_rand(2, 14) * 60); $it = $items[array_rand($items)]; $it2 = $items[array_rand($items)]; $sub = $it['price'] * 2 + $it2['price']; $tx = round($sub * $tax / 100, 2); $total = $sub + $tx;
        $insO->execute([$cust[$n % 5], 'DM' . date('ymd') . 'L0' . $n, $total, $st, $ts, $tables[$n % count($tables)], 'dine_in', $sub, 0, $tx, $m, $ps, 20, $ts]); $oid = (int) $pdo->lastInsertId();
        $insI->execute([$oid, $it['id'], $it['name'], 2, $it['price']]); $insI->execute([$oid, $it2['id'], $it2['name'], 1, $it2['price']]);
        $insP->execute([$oid, $m, $total, $ps === 'paid' ? 'paid' : 'pending', null, $ps === 'paid' ? $ts : null]); $insL->execute([$oid, 'placed', 'Table', 'customer', $ts]);
    }
    // DEMO ONLY: fill allergen labels with keyword SUGGESTIONS so the feature can be shown. A real restaurant must check them (Admin > Menu tools > Allergens).
    try {
        $up = $pdo->prepare("UPDATE menu_items SET allergens = ? WHERE id = ?");
        foreach ($pdo->query("SELECT id, name, english_name, description, subcategory FROM menu_items WHERE allergens IS NULL")->fetchAll() as $r) $up->execute([suggest_allergens($r['name'] . ' ' . $r['english_name'] . ' ' . $r['description'] . ' ' . $r['subcategory']), $r['id']]);
    } catch (PDOException $e) { error_log('demo allergens: ' . $e->getMessage()); }
    $pdo->exec("UPDATE customers SET referral_code = CONCAT('SM', UPPER(SUBSTRING(MD5(CONCAT(id, 'smartmenu')), 1, 6))) WHERE referral_code IS NULL");
    // v3 demo content: dish reviews from people who really ordered the dish, a few reservations, one waiter call
    try {
        $revC = ['Loved it, will order again!', 'Fresh and full of flavour.', 'Good portion, reasonable price.', 'Tasty but a bit salty for me.', 'Came out hot and fast.', 'My favourite dish here.', 'Nice, though I would like it spicier.'];
        $pairs = $pdo->query("SELECT DISTINCT o.customer_id, oi.menu_item_id FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE o.status = 'completed' AND o.order_code LIKE 'DM%' AND oi.menu_item_id IS NOT NULL ORDER BY RAND() LIMIT 70")->fetchAll();
        $insR = $pdo->prepare("INSERT IGNORE INTO item_reviews (menu_item_id, customer_id, rating, comment) VALUES (?,?,?,?)");
        foreach ($pairs as $pr) $insR->execute([$pr['menu_item_id'], $pr['customer_id'], [5, 5, 4, 4, 4, 3, 5][mt_rand(0, 6)], mt_rand(1, 100) <= 60 ? $revC[mt_rand(0, 6)] : null]);
        $insRes = $pdo->prepare("INSERT INTO reservations (customer_id, name, mobile, party_size, res_date, res_time, note, status, table_no) VALUES (?,?,?,?,?,?,?,?,?)");
        $cu = $pdo->query("SELECT id, name, mobile FROM customers WHERE mobile LIKE '90000000%' ORDER BY id LIMIT 3")->fetchAll();
        foreach ($cu as $i => $c) $insRes->execute([$c['id'], $c['name'], $c['mobile'], [2, 4, 6][$i], date('Y-m-d', strtotime('+' . ($i === 0 ? 0 : $i) . ' day')), ['20:00:00', '19:30:00', '21:00:00'][$i], $i === 1 ? 'Birthday dinner 🎂' : null, $i === 0 ? 'pending' : 'confirmed', $i === 0 ? null : [5, 8][$i - 1]]);
        $pdo->prepare("INSERT INTO service_requests (table_no, type, note) VALUES (?,?,?)")->execute([2, 'bill', null]);
    } catch (PDOException $e) { error_log('demo v3: ' . $e->getMessage()); }
    return "Demo data added: $count past orders, 4 live orders, dish reviews, reservations and 5 demo customers (password Demo@1234).";
}
