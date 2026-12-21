-- ===== Fix duplicate items (safe to run any time, keeps accounts/orders/likes) =====
-- Keeps the LOWEST id of every dish (same cuisine + name) and every combo (same name),
-- moves anything that pointed at a removed copy (likes, orders, combo contents) to the kept
-- copy, then adds unique keys so it can never happen again.

-- 1) point everything at the kept copy of each dish
UPDATE combo_items ci
  JOIN menu_items m ON m.id = ci.menu_item_id
  JOIN (SELECT category_id, name, MIN(id) AS keep_id FROM menu_items GROUP BY category_id, name) k
    ON k.category_id = m.category_id AND k.name = m.name
  SET ci.menu_item_id = k.keep_id WHERE ci.menu_item_id <> k.keep_id;

UPDATE order_items oi
  JOIN menu_items m ON m.id = oi.menu_item_id
  JOIN (SELECT category_id, name, MIN(id) AS keep_id FROM menu_items GROUP BY category_id, name) k
    ON k.category_id = m.category_id AND k.name = m.name
  SET oi.menu_item_id = k.keep_id WHERE oi.menu_item_id <> k.keep_id;

UPDATE IGNORE favorites f
  JOIN menu_items m ON m.id = f.menu_item_id
  JOIN (SELECT category_id, name, MIN(id) AS keep_id FROM menu_items GROUP BY category_id, name) k
    ON k.category_id = m.category_id AND k.name = m.name
  SET f.menu_item_id = k.keep_id WHERE f.menu_item_id <> k.keep_id;

-- 2) same for combos (combo contents + photos move to the kept combo)
UPDATE combo_items ci
  JOIN combos c ON c.id = ci.combo_id
  JOIN (SELECT name, MIN(id) AS keep_id FROM combos GROUP BY name) k ON k.name = c.name
  SET ci.combo_id = k.keep_id WHERE ci.combo_id <> k.keep_id;

UPDATE combo_media cm
  JOIN combos c ON c.id = cm.combo_id
  JOIN (SELECT name, MIN(id) AS keep_id FROM combos GROUP BY name) k ON k.name = c.name
  SET cm.combo_id = k.keep_id WHERE cm.combo_id <> k.keep_id;

-- 3) drop repeated rows inside combos and photo lists
DELETE a FROM combo_items a INNER JOIN combo_items b
  ON a.combo_id = b.combo_id AND a.menu_item_id = b.menu_item_id AND a.id > b.id;
DELETE a FROM menu_item_media a INNER JOIN menu_item_media b
  ON a.menu_item_id = b.menu_item_id AND a.image_path = b.image_path AND a.id > b.id;
DELETE a FROM combo_media a INNER JOIN combo_media b
  ON a.combo_id = b.combo_id AND a.image_path = b.image_path AND a.id > b.id;

-- 4) remove the extra copies
DELETE m1 FROM menu_items m1
  INNER JOIN menu_items m2 ON m1.category_id = m2.category_id AND m1.name = m2.name AND m1.id > m2.id;
DELETE c1 FROM combos c1
  INNER JOIN combos c2 ON c1.name = c2.name AND c1.id > c2.id;

-- 5) old starter-kit leftovers that look like duplicates
DELETE FROM combos WHERE name IN ('Starter + Beverage Combo', 'Family Meal Combo');
DELETE m FROM menu_items m
  JOIN categories c ON c.id = m.category_id AND c.status = 'inactive'
  WHERE EXISTS (SELECT 1 FROM (SELECT x.name FROM menu_items x JOIN categories cc ON cc.id = x.category_id
                               WHERE cc.status = 'active') a WHERE a.name = m.name);

-- 6) never again (install.php ignores "already exists" for these)
ALTER TABLE menu_items ADD UNIQUE KEY uniq_menu_item (category_id, name);
ALTER TABLE combos ADD UNIQUE KEY uniq_combo_name (name);
ALTER TABLE combo_items ADD UNIQUE KEY uniq_combo_item (combo_id, menu_item_id);
