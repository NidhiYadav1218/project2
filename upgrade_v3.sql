USE smart_menu;

CREATE TABLE IF NOT EXISTS rate_limits (
    id INT AUTO_INCREMENT PRIMARY KEY,
    bucket VARCHAR(80) NOT NULL,
    ip VARCHAR(45) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_rl (bucket, ip, created_at)
) ENGINE=InnoDB;

ALTER TABLE order_items ADD COLUMN IF NOT EXISTS combo_id INT NULL;

ALTER TABLE admin MODIFY role ENUM('owner','manager','staff','kitchen') NOT NULL DEFAULT 'manager';

ALTER TABLE orders
    ADD COLUMN IF NOT EXISTS tip_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS points_used INT NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS points_discount DECIMAL(10,2) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS cancel_reason VARCHAR(120) NULL,
    ADD COLUMN IF NOT EXISTS cancelled_by VARCHAR(20) NULL;

ALTER TABLE customers
    ADD COLUMN IF NOT EXISTS referral_code VARCHAR(12) NULL,
    ADD COLUMN IF NOT EXISTS referred_by INT NULL,
    ADD COLUMN IF NOT EXISTS lang VARCHAR(3) NULL;

UPDATE customers SET referral_code = CONCAT('SM', UPPER(SUBSTRING(MD5(CONCAT(id, 'smartmenu')), 1, 6))) WHERE referral_code IS NULL;
CREATE UNIQUE INDEX uq_customers_referral ON customers (referral_code);

ALTER TABLE menu_items ADD COLUMN IF NOT EXISTS allergens VARCHAR(120) NULL;
ALTER TABLE password_resets ADD COLUMN IF NOT EXISTS attempts INT NOT NULL DEFAULT 0;
ALTER TABLE restaurant_tables MODIFY status ENUM('free','occupied','reserved','cleaning') NOT NULL DEFAULT 'free';

CREATE TABLE IF NOT EXISTS item_reviews (
    id INT AUTO_INCREMENT PRIMARY KEY,
    menu_item_id INT NOT NULL,
    customer_id INT NOT NULL,
    rating TINYINT NOT NULL,
    comment VARCHAR(300) NULL,
    status ENUM('visible','hidden') NOT NULL DEFAULT 'visible',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_review (menu_item_id, customer_id),
    CONSTRAINT fk_rev_item FOREIGN KEY (menu_item_id) REFERENCES menu_items(id) ON DELETE CASCADE,
    CONSTRAINT fk_rev_cust FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS service_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    table_no INT NOT NULL,
    customer_id INT NULL,
    type ENUM('waiter','bill','water','cleaning','other') NOT NULL DEFAULT 'waiter',
    note VARCHAR(120) NULL,
    status ENUM('open','done') NOT NULL DEFAULT 'open',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    done_at DATETIME NULL,
    done_by VARCHAR(60) NULL,
    KEY idx_sr_status (status, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reservations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NULL,
    name VARCHAR(80) NOT NULL,
    mobile VARCHAR(15) NOT NULL,
    party_size INT NOT NULL DEFAULT 2,
    res_date DATE NOT NULL,
    res_time TIME NOT NULL,
    note VARCHAR(200) NULL,
    status ENUM('pending','confirmed','declined','seated','cancelled','no_show') NOT NULL DEFAULT 'pending',
    table_no INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_res_date (res_date, status)
) ENGINE=InnoDB;

INSERT IGNORE INTO settings (k, v) VALUES
    ('announcement', ''),
    ('maintenance_mode', '0'),
    ('tip_options', '0,5,10'),
    ('point_value', '0.25'),
    ('max_redeem_percent', '20'),
    ('referral_bonus', '50'),
    ('cancel_window_min', '2'),
    ('reservation_max_party', '12');
