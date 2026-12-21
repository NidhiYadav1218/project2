<?php
/**
 * includes/suggest.php — "Goes well with…" suggestions for EVERY dish (no setup needed).
 * Each dish is given a role (main / starter / drink / dessert) from its sub-category. A dish is then paired with
 * the roles that complete a meal (pizza -> cold drink + garlic-bread style starter + dessert), preferring the same cuisine,
 * cooling drinks for spicy food, and dishes that real customers ordered together before.
 */
require_once __DIR__ . '/_dish_name.php';

function dish_role(array $m): string {
    $s = strtolower(($m['subcategory'] ?? '') . ' ' . ($m['name'] ?? ''));
    if (strpos($s, 'beverage') !== false) return 'drink';
    if (strpos($s, 'dessert') !== false) return 'dessert';
    foreach (['starter', 'snack', 'street food', 'salad', 'soup', 'tostada', 'taco'] as $k) if (strpos($s, $k) !== false) return 'starter';
    return 'main';
}
function suggest_catalog(PDO $pdo): array {
    static $cat = null; if ($cat !== null) return $cat;
    $cat = [];
    foreach ($pdo->query("SELECT m.id, m.name, m.english_name, m.price, m.category_id, m.subcategory, m.spice_level, m.food_type, m.popularity, m.prep_time
                          FROM menu_items m JOIN categories c ON c.id = m.category_id
                          WHERE c.status = 'active' AND m.stock_status = 'in_stock' AND m.stock_qty > 0")->fetchAll() as $m) {
        $m['id'] = (int) $m['id']; $m['role'] = dish_role($m);
        $m['en'] = split_dish_name($m['name'], $m['english_name'] ?? null, null)['english'];
        $cat[$m['id']] = $m;
    }
    return $cat;
}
function suggest_for(PDO $pdo, array $cartIds, int $limit = 4, int $lastId = 0): array {
    $cat = suggest_catalog($pdo); $cartIds = array_values(array_unique(array_map('intval', $cartIds)));
    $src = array_values(array_filter(array_map(fn($i) => $cat[$i] ?? null, $cartIds)));
    if (!$src) return [];
    $have = []; foreach ($src as $s) $have[$s['role']] = true;
    $W = ['main' => ['drink' => 5, 'starter' => 3.5, 'dessert' => 3, 'main' => 0.3], 'starter' => ['drink' => 5, 'main' => 3, 'dessert' => 1.5, 'starter' => 0.3],
          'drink' => ['starter' => 4, 'main' => 2.5, 'dessert' => 2, 'drink' => 0.2], 'dessert' => ['drink' => 4, 'starter' => 1, 'main' => 0.5, 'dessert' => 0.2]];
    $cold = '/cola|soda|lemon|iced|cold|shake|smoothie|juice|mojito|cooler|lassi|chaas|buttermilk|mocktail|ramune|frappe|horchata|jamaica/i';
    $together = [];
    foreach ($src as $s) {      // what real customers ordered together with this dish
        try { $q = $pdo->prepare("SELECT o2.menu_item_id AS id, COUNT(*) n FROM order_items o1 JOIN order_items o2 ON o2.order_id = o1.order_id AND o2.menu_item_id <> o1.menu_item_id WHERE o1.menu_item_id = ? AND o2.menu_item_id IS NOT NULL GROUP BY o2.menu_item_id ORDER BY n DESC LIMIT 25");
              $q->execute([$s['id']]); foreach ($q->fetchAll() as $r) $together[$s['id']][(int) $r['id']] = (int) $r['n']; } catch (Throwable $e) { }
    }
    $score = []; $why = [];
    foreach ($cat as $id => $c) {
        if (in_array($id, $cartIds, true)) continue;
        foreach ($src as $s) {
            $w = $W[$s['role']][$c['role']] ?? 0; if ($w <= 0) continue;
            $pt = $w * ($s['id'] === $lastId ? 1.5 : 1);
            if ($c['category_id'] === $s['category_id']) $pt += 2;
            $hot = in_array($s['spice_level'], ['hot', 'medium'], true);
            if ($c['role'] === 'drink' && preg_match($cold, $c['en'])) { $pt += 1; if ($hot) $pt += 1.5; if (preg_match('/pizza|pasta|burger|taco|nacho|fries|sandwich|roll/i', $s['en'])) $pt += 1.5; }
            if ($c['role'] === 'drink' && preg_match('/biryani|pulao|curry|dal|thali|paratha/i', $s['en']) && preg_match('/lassi|chaas|buttermilk|raita/i', $c['en'])) $pt += 2.5;
            if ($c['role'] === 'drink' && preg_match('/sushi|ramen|noodle|rice|bibimbap|kimchi/i', $s['en']) && preg_match('/tea|ramune|soda|lemon|sikhye/i', $c['en'])) $pt += 1.5;
            if ($c['role'] === 'dessert' && $hot) $pt += 0.8;
            $pt += min(4, 0.8 * ($together[$s['id']][$id] ?? 0)); $pt += ($c['popularity'] ?? 0) / 200;
            if ($pt > ($score[$id] ?? 0)) { $score[$id] = $pt; $why[$id] = $s; }
        }
    }
    foreach ($score as $id => $pt) if (isset($have[$cat[$id]['role']]) && $cat[$id]['role'] !== 'main') $score[$id] = $pt * 0.55;   // already has a drink / starter / dessert in the cart
    arsort($score);
    $picked = []; $perRole = [];
    foreach ($score as $id => $pt) {
        $r = $cat[$id]['role']; if (($perRole[$r] ?? 0) >= 2 || ($perRole[$r] ?? 0) >= ($limit > 3 ? 2 : 1) && count($perRole) < 3 && $limit <= 3) continue;
        $perRole[$r] = ($perRole[$r] ?? 0) + 1; $picked[] = $id; if (count($picked) >= $limit) break;
    }
    $lab = ['drink' => 'Refreshing drink', 'starter' => 'Tasty side', 'dessert' => 'Sweet finish', 'main' => 'Make it a full meal'];
    $out = [];
    foreach ($picked as $id) { $c = $cat[$id]; $out[] = ['type' => 'item', 'id' => $id, 'name' => $c['en'], 'price' => (float) $c['price'], 'role' => $c['role'], 'icon' => ['drink' => '🥤', 'dessert' => '🍰', 'starter' => '🥗', 'main' => '🍽️'][$c['role']], 'reason' => $lab[$c['role']] . ' with ' . $why[$id]['en']]; }
    return $out;
}
