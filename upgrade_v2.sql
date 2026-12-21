-- ============================================================
-- Smart Menu v2 upgrade (safe to run more than once, keeps your data)
-- admin + QR tables + settings + payments + order workflow + feedback + inventory
-- ============================================================
USE smart_menu;

CREATE TABLE IF NOT EXISTS admin (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL,
    username    VARCHAR(50)  NOT NULL UNIQUE,
    email       VARCHAR(100) NULL UNIQUE,
    password    VARCHAR(255) NOT NULL,
    role        ENUM('owner','manager') NOT NULL DEFAULT 'manager',
    last_login  DATETIME NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
ALTER TABLE admin ADD COLUMN IF NOT EXISTS last_login DATETIME NULL;

-- default admin login:  username admin  /  password admin123   (change it in Admin > Settings)
INSERT IGNORE INTO admin (name, username, email, password, role) VALUES
('Restaurant Admin', 'admin', 'admin@smartmenu.local', '$2y$10$0h1S2ZuyP8B44fWsXOD.e.4VF01zaJMwSfrrzvDHpDwN3keEyH9W6', 'owner');

CREATE TABLE IF NOT EXISTS restaurant_tables (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    table_no    INT NOT NULL UNIQUE,
    label       VARCHAR(40) NOT NULL,
    seats       INT NOT NULL DEFAULT 4,
    qr_token    VARCHAR(40) NOT NULL UNIQUE,
    status      ENUM('free','occupied') NOT NULL DEFAULT 'free'
) ENGINE=InnoDB;

INSERT IGNORE INTO restaurant_tables (table_no, label, seats, qr_token) VALUES
(1,'Table 1',2,'tbl-a1f3c9'),(2,'Table 2',2,'tbl-b27d41'),(3,'Table 3',4,'tbl-c93e8a'),
(4,'Table 4',4,'tbl-d4410b'),(5,'Table 5',4,'tbl-e5a7f2'),(6,'Table 6',4,'tbl-f6c1d8'),
(7,'Table 7',6,'tbl-g7b920'),(8,'Table 8',6,'tbl-h8d3e5'),(9,'Table 9',8,'tbl-i9f046'),
(10,'Table 10',8,'tbl-j10a7c'),(11,'Table 11',4,'tbl-k11b3d'),(12,'Table 12',4,'tbl-l12e9f');

CREATE TABLE IF NOT EXISTS settings (
    k  VARCHAR(60) PRIMARY KEY,
    v  TEXT NULL
) ENGINE=InnoDB;

INSERT IGNORE INTO settings (k, v) VALUES
('restaurant_name','Smart Menu'),
('tagline','Scan. Order. Enjoy.'),
('phone','+91 98765 43210'),
('address','Anand, Gujarat'),
('open_time','10:00'),
('close_time','23:00'),
('accepting_orders','1'),
('upi_id','smartmenu@upi'),
('upi_name','Smart Menu Restaurant'),
('tax_percent','5'),
('service_charge_percent','0'),
('demo_mode','1'),
('public_base_url','');

ALTER TABLE orders
    ADD COLUMN IF NOT EXISTS table_no INT NULL,
    ADD COLUMN IF NOT EXISTS order_type ENUM('dine_in','takeaway') NOT NULL DEFAULT 'dine_in',
    ADD COLUMN IF NOT EXISTS subtotal DECIMAL(10,2) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS tax_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS service_charge DECIMAL(10,2) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS coupon_code VARCHAR(50) NULL,
    ADD COLUMN IF NOT EXISTS customer_note VARCHAR(255) NULL,
    ADD COLUMN IF NOT EXISTS payment_method VARCHAR(20) NOT NULL DEFAULT 'cash',
    ADD COLUMN IF NOT EXISTS payment_status ENUM('unpaid','verifying','paid','refunded') NOT NULL DEFAULT 'unpaid',
    ADD COLUMN IF NOT EXISTS eta_minutes INT NOT NULL DEFAULT 20,
    ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP NULL DEFAULT NULL;

CREATE TABLE IF NOT EXISTS order_status_log (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    order_id    INT NOT NULL,
    status      VARCHAR(30) NOT NULL,
    note        VARCHAR(160) NULL,
    changed_by  VARCHAR(40) NOT NULL DEFAULT 'system',
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_log_order (order_id),
    CONSTRAINT fk_log_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payments (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    order_id    INT NOT NULL,
    method      VARCHAR(20) NOT NULL DEFAULT 'upi',
    amount      DECIMAL(10,2) NOT NULL DEFAULT 0,
    status      ENUM('pending','verifying','paid','failed','refunded') NOT NULL DEFAULT 'pending',
    txn_ref     VARCHAR(40) NULL,
    paid_at     DATETIME NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_pay_order (order_id),
    CONSTRAINT fk_pay_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS feedback (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    customer_id  INT NULL,
    order_id     INT NULL UNIQUE,
    rating       TINYINT NOT NULL DEFAULT 5,
    comment      VARCHAR(500) NULL,
    status       ENUM('new','approved','hidden') NOT NULL DEFAULT 'new',
    admin_reply  VARCHAR(500) NULL,
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_fb_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
    CONSTRAINT fk_fb_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS admin_log (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    admin_id    INT NULL,
    action      VARCHAR(60) NOT NULL,
    detail      VARCHAR(255) NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

ALTER TABLE menu_items
    ADD COLUMN IF NOT EXISTS stock_qty INT NOT NULL DEFAULT 50,
    ADD COLUMN IF NOT EXISTS low_stock_alert INT NOT NULL DEFAULT 10,
    ADD COLUMN IF NOT EXISTS prep_time INT NOT NULL DEFAULT 15;
