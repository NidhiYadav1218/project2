-- upgrade_v4.sql — customer activity log + full payment flow (safe to run more than once)
-- (The site also does this automatically the first time any page loads.)
USE smart_menu;
CREATE TABLE IF NOT EXISTS customer_activity (
  id BIGINT AUTO_INCREMENT PRIMARY KEY, customer_id INT NULL, customer_name VARCHAR(100) NULL, session_key VARCHAR(16) NULL,
  action VARCHAR(40) NOT NULL, detail VARCHAR(255) NULL, page VARCHAR(160) NULL, ref_code VARCHAR(40) NULL, ip VARCHAR(45) NULL, device VARCHAR(20) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_act_time (created_at), INDEX idx_act_cust (customer_id, created_at), INDEX idx_act_action (action), INDEX idx_act_ref (ref_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
ALTER TABLE payments ADD COLUMN IF NOT EXISTS card_last4 VARCHAR(4) NULL;
ALTER TABLE payments ADD COLUMN IF NOT EXISTS card_brand VARCHAR(20) NULL;
ALTER TABLE payments ADD COLUMN IF NOT EXISTS failure_reason VARCHAR(120) NULL;
ALTER TABLE payments ADD COLUMN IF NOT EXISTS attempts INT NOT NULL DEFAULT 0;
ALTER TABLE payments ADD COLUMN IF NOT EXISTS updated_at DATETIME NULL;
ALTER TABLE orders MODIFY payment_status ENUM('unpaid','verifying','paid','failed','refunded') NOT NULL DEFAULT 'unpaid';
INSERT INTO settings (k, v) VALUES ('schema_v4', '1') ON DUPLICATE KEY UPDATE v = '1';
