-- upgrade_v5.sql — one group per table (table sessions), safe reservations, waiter role (safe to run more than once)
-- (The site also does this automatically the first time any page loads.)
USE smart_menu;
CREATE TABLE IF NOT EXISTS table_sessions (
  id INT AUTO_INCREMENT PRIMARY KEY, table_no INT NOT NULL, owner_key VARCHAR(16) NOT NULL, owner_customer_id INT NULL, owner_name VARCHAR(80) NULL,
  pin CHAR(4) NOT NULL, status ENUM('active','closed') NOT NULL DEFAULT 'active', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  last_seen DATETIME NOT NULL, closed_at DATETIME NULL, closed_by VARCHAR(60) NULL, INDEX idx_ts_table (table_no, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS table_members (
  session_id INT NOT NULL, member_key VARCHAR(16) NOT NULL, customer_id INT NULL, joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (session_id, member_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
ALTER TABLE admin MODIFY role ENUM('owner','manager','staff','kitchen','waiter') NOT NULL DEFAULT 'manager';
-- demo waiter login: waiter1 / waiter123  (change it in Settings -> Staff accounts)
INSERT IGNORE INTO admin (name, username, password, role) VALUES ('Waiter 1', 'waiter1', '$2y$10$tZrB6zeuLEaaTVe6Rg4qy.x.Y75b7IJm/g/6PLkOGEveoSBLkKUE2', 'waiter');
INSERT INTO settings (k, v) VALUES ('schema_v5', '1') ON DUPLICATE KEY UPDATE v = '1';
