CREATE DATABASE IF NOT EXISTS smart_menu
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE smart_menu;

DROP TABLE IF EXISTS admin_log;
DROP TABLE IF EXISTS feedback;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS order_status_log;
DROP TABLE IF EXISTS settings;
DROP TABLE IF EXISTS restaurant_tables;
DROP TABLE IF EXISTS admin;
DROP TABLE IF EXISTS menu_item_media;
DROP TABLE IF EXISTS combo_items;
DROP TABLE IF EXISTS combo_media;
DROP TABLE IF EXISTS order_items;
DROP TABLE IF EXISTS orders;
DROP TABLE IF EXISTS password_resets;
DROP TABLE IF EXISTS combos;
DROP TABLE IF EXISTS offers;
DROP TABLE IF EXISTS favorites;
DROP TABLE IF EXISTS menu_items;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS customers;

CREATE TABLE customers (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(100) NOT NULL,
    username        VARCHAR(50)  NULL UNIQUE,
    mobile          VARCHAR(15)  NOT NULL UNIQUE,
    email           VARCHAR(100) NULL UNIQUE,
    password        VARCHAR(255) NOT NULL,
    loyalty_points  INT NOT NULL DEFAULT 0,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE categories (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL,
    icon        VARCHAR(50)  NULL,
    status      ENUM('active','inactive') NOT NULL DEFAULT 'active',
    sort_order  INT NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE menu_items (
    id                 INT AUTO_INCREMENT PRIMARY KEY,
    category_id        INT NOT NULL,
    name               VARCHAR(150) NOT NULL,
    description        TEXT NULL,
    price              DECIMAL(10,2) NOT NULL DEFAULT 0,
    image              VARCHAR(255) NULL,
    food_type          ENUM('veg','jain','vegan','nonveg') NOT NULL DEFAULT 'veg',
    spice_level        ENUM('none','mild','medium','hot') NOT NULL DEFAULT 'none',
    is_special         TINYINT(1) NOT NULL DEFAULT 0,
    is_chef_recommend  TINYINT(1) NOT NULL DEFAULT 0,
    popularity         INT NOT NULL DEFAULT 0,
    stock_status       ENUM('in_stock','out_of_stock') NOT NULL DEFAULT 'in_stock',
    created_at         TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_menu_category FOREIGN KEY (category_id) REFERENCES categories(id)
        ON DELETE CASCADE,
    UNIQUE KEY uniq_menu_item (category_id, name)
) ENGINE=InnoDB;

CREATE TABLE favorites (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    customer_id   INT NOT NULL,
    menu_item_id  INT NOT NULL,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_fav_customer FOREIGN KEY (customer_id) REFERENCES customers(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_fav_item FOREIGN KEY (menu_item_id) REFERENCES menu_items(id)
        ON DELETE CASCADE,
    UNIQUE KEY uniq_customer_item (customer_id, menu_item_id)
) ENGINE=InnoDB;

CREATE TABLE offers (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    title             VARCHAR(150) NOT NULL,
    description       TEXT NULL,
    discount_percent  DECIMAL(5,2) NOT NULL DEFAULT 0,
    offer_type        VARCHAR(50)  NOT NULL DEFAULT 'today',
    coupon_code       VARCHAR(50)  NULL,
    valid_from        DATE NULL,
    valid_to          DATE NULL,
    status            TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE combos (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    name         VARCHAR(150) NOT NULL,
    description  TEXT NULL,
    price        DECIMAL(10,2) NOT NULL DEFAULT 0,
    status       TINYINT(1) NOT NULL DEFAULT 1,
    UNIQUE KEY uniq_combo_name (name)
) ENGINE=InnoDB;

CREATE TABLE password_resets (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_type   VARCHAR(20)  NOT NULL DEFAULT 'customer',
    identifier  VARCHAR(100) NOT NULL,
    otp_hash    VARCHAR(255) NOT NULL,
    expires_at  DATETIME NOT NULL,
    is_used     TINYINT(1) NOT NULL DEFAULT 0,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE orders (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    customer_id    INT NULL,
    order_code     VARCHAR(30) NOT NULL,
    total_amount   DECIMAL(10,2) NOT NULL DEFAULT 0,
    status         VARCHAR(30) NOT NULL DEFAULT 'placed',
    created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_order_customer FOREIGN KEY (customer_id) REFERENCES customers(id)
        ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE order_items (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    order_id      INT NOT NULL,
    menu_item_id  INT NULL,
    item_name     VARCHAR(150) NOT NULL,
    quantity      INT NOT NULL DEFAULT 1,
    price         DECIMAL(10,2) NOT NULL DEFAULT 0,
    CONSTRAINT fk_orderitem_order FOREIGN KEY (order_id) REFERENCES orders(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_orderitem_menuitem FOREIGN KEY (menu_item_id) REFERENCES menu_items(id)
        ON DELETE SET NULL
) ENGINE=InnoDB;

INSERT INTO categories (name, icon, status, sort_order) VALUES
('Starters',   '🥗', 'active', 1),
('Main Course','🍛', 'active', 2),
('Beverages',  '🥤', 'active', 3),
('Desserts',   '🍰', 'active', 4);

INSERT INTO offers (title, description, discount_percent, offer_type, coupon_code, valid_from, valid_to, status) VALUES
('Today Special 20% Off', 'Flat 20% off on Main Course today', 20.00, 'today', 'TODAY20', CURDATE(), CURDATE(), 1),
('Weekend Combo Deal',    '15% off on combos this weekend',     15.00, 'weekend', 'WEEK15', CURDATE(), DATE_ADD(CURDATE(), INTERVAL 2 DAY), 1),
('Festive Offer',         '10% off storewide',                  10.00, 'festive', 'FEST10', CURDATE(), DATE_ADD(CURDATE(), INTERVAL 10 DAY), 1);


-- ===== Part 2: cuisines, 194 dishes, combos, image tables =====
-- ============================================================
-- SMART MENU — full setup (RUN THIS ONE FILE, ONCE)
-- 5 main categories, one per menu PDF: Indian, Italian, Japanese,
-- Korean, Mexican. Each category holds every dish from its PDF;
-- the PDF's own sections (Starters, Soups, Main Course, Street Food,
-- Indo-Chinese, Desserts...) are stored as each dish's 'subcategory'.
-- Requires MariaDB (XAMPP default).
-- ============================================================
USE smart_menu;

-- 1) extra columns + image (3D/360) tables
ALTER TABLE menu_items
    ADD COLUMN IF NOT EXISTS subcategory   VARCHAR(60)  DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS native_name   VARCHAR(150) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS origin_region VARCHAR(120) DEFAULT NULL;

CREATE TABLE IF NOT EXISTS menu_item_media (
    id INT AUTO_INCREMENT PRIMARY KEY, menu_item_id INT NOT NULL,
    image_path VARCHAR(255) NOT NULL, sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_menu_item (menu_item_id),
    FOREIGN KEY (menu_item_id) REFERENCES menu_items(id) ON DELETE CASCADE);
CREATE TABLE IF NOT EXISTS combo_items (
    id INT AUTO_INCREMENT PRIMARY KEY, combo_id INT NOT NULL, menu_item_id INT NOT NULL,
    quantity INT NOT NULL DEFAULT 1, INDEX idx_combo (combo_id),
    UNIQUE KEY uniq_combo_item (combo_id, menu_item_id),
    FOREIGN KEY (combo_id) REFERENCES combos(id) ON DELETE CASCADE,
    FOREIGN KEY (menu_item_id) REFERENCES menu_items(id) ON DELETE CASCADE);
CREATE TABLE IF NOT EXISTS combo_media (
    id INT AUTO_INCREMENT PRIMARY KEY, combo_id INT NOT NULL,
    image_path VARCHAR(255) NOT NULL, sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_combo (combo_id),
    FOREIGN KEY (combo_id) REFERENCES combos(id) ON DELETE CASCADE);
ALTER TABLE combos ADD COLUMN IF NOT EXISTS icon_key VARCHAR(30) DEFAULT 'combo';

-- 2) hide any old categories (Starters, Main Course, etc.) so ONLY the 5 cuisines show.
--    Nothing is deleted — set status back to 'active' any time to restore them.
UPDATE categories SET status = 'inactive'
WHERE name NOT IN ('Indian','Italian','Japanese','Korean','Mexican');

-- 3) the 5 main categories (added only if missing; reactivated if they exist)
INSERT INTO categories (name, icon, sort_order, status) SELECT 'Indian', '🇮🇳', 1, 'active' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM categories WHERE name = 'Indian');
INSERT INTO categories (name, icon, sort_order, status) SELECT 'Italian', '🍝', 2, 'active' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM categories WHERE name = 'Italian');
INSERT INTO categories (name, icon, sort_order, status) SELECT 'Japanese', '🍣', 3, 'active' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM categories WHERE name = 'Japanese');
INSERT INTO categories (name, icon, sort_order, status) SELECT 'Korean', '🥟', 4, 'active' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM categories WHERE name = 'Korean');
INSERT INTO categories (name, icon, sort_order, status) SELECT 'Mexican', '🌮', 5, 'active' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM categories WHERE name = 'Mexican');
UPDATE categories SET status = 'active' WHERE name IN ('Indian','Italian','Japanese','Korean','Mexican');

-- 4) all dishes (category looked up by NAME, so ids never conflict)
INSERT INTO menu_items
(category_id, name, native_name, origin_region, subcategory, description, price, food_type, spice_level, is_special, is_chef_recommend, popularity, stock_status)
VALUES
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Samosa', 'समोसा', 'North India', 'Starters & Snacks', 'A crisp, deep-fried pastry stuffed with spiced potatoes and peas. Perhaps India''s most exported snack, crunchy and universally loved.', 99, 'veg', 'medium', 0, 0, 88, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Paneer Tikka', 'पनीर टिक्का', 'Punjab, North India', 'Starters & Snacks', 'Cubes of cottage cheese marinated in yogurt and spices, chargrilled in a tandoor. Smoky, tangy, full of char-grilled flavor.', 219, 'veg', 'medium', 1, 1, 92, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Dhokla', 'ઢોકળા', 'Gujarat', 'Starters & Snacks', 'Steamed, spongy cakes made from fermented gram flour batter, tempered with mustard seeds. Fluffy, tangy and light.', 129, 'veg', 'none', 0, 0, 78, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Medu Vada', 'மெதுவடை', 'Tamil Nadu', 'Starters & Snacks', 'A crisp, doughnut-shaped lentil fritter with a soft, fluffy center, served with sambar and chutney.', 119, 'veg', 'mild', 0, 0, 75, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Rasam', 'ரசம்', 'Tamil Nadu', 'Soups & Stews', 'A thin, peppery tamarind broth infused with tomato and curry leaves. Tangy, peppery and deeply comforting.', 99, 'veg', 'mild', 0, 0, 74, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Shukto', 'শুক্তো', 'West Bengal', 'Soups & Stews', 'A gently bitter mixed-vegetable stew flavored with mustard and a hint of milk. Light and refined.', 139, 'veg', 'none', 0, 0, 58, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Dalma', 'ଡାଲମା', 'Odisha', 'Soups & Stews', 'A wholesome lentil and vegetable stew tempered with panch phutana, Odisha''s five-spice blend. Earthy and nourishing.', 129, 'veg', 'mild', 0, 0, 63, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Cholar Dal', 'ছোলার ডাল', 'West Bengal', 'Soups & Stews', 'Bengal gram lentils cooked with coconut slivers, bay leaf and a touch of jaggery. Mildly sweet and aromatic.', 139, 'veg', 'none', 0, 0, 65, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Kachumber Salad', 'कचूंबर', 'North India', 'Salads', 'A simple, crunchy relish of finely chopped cucumber, tomato and onion with lemon juice. Crisp and palate-cleansing.', 79, 'veg', 'none', 0, 0, 70, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Kosambari', 'ಕೋಸಂಬರಿ', 'Karnataka', 'Salads', 'A light salad of soaked lentils, grated coconut and cucumber, tempered with mustard seeds. Crunchy and fresh.', 89, 'veg', 'none', 0, 0, 60, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Gongura Pachadi', 'గోంగూర పచ్చడి', 'Andhra Pradesh & Telangana', 'Salads', 'A tangy relish made from sorrel leaves, ground with garlic and chili. Tangy, spicy and intensely flavorful.', 99, 'veg', 'hot', 0, 0, 61, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Dal Makhani', 'दाल मखनी', 'Punjab', 'Main Course', 'Black lentils and kidney beans simmered overnight with butter and cream until velvety. Rich and soul-warming.', 239, 'veg', 'mild', 1, 1, 95, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Chole Bhature', 'छोले भटूरे', 'Delhi & Punjab', 'Main Course', 'Spicy chickpea curry served alongside a fluffy, deep-fried bread. Hearty, tangy and indulgent.', 199, 'veg', 'medium', 0, 0, 90, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Amritsari Kulcha', 'ਅੰਮ੍ਰਿਤਸਰੀ ਕੁਲਚਾ', 'Amritsar, Punjab', 'Main Course', 'A stuffed leavened bread baked in a tandoor, filled with spiced potato or paneer. Crisp and buttery.', 189, 'veg', 'mild', 0, 0, 82, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Masala Dosa', 'மசாலா தோசை', 'Tamil Nadu & Karnataka', 'Main Course', 'A crisp fermented rice-and-lentil crepe folded around a spiced potato filling. Crispy, savory, comforting.', 149, 'veg', 'mild', 1, 0, 89, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Bisi Bele Bath', 'ಬಿಸಿ ಬೇಳೆ ಬಾತ್', 'Karnataka', 'Main Course', 'A hot, tangy rice dish cooked with lentils, vegetables and a fragrant spice powder. Spicy and comforting.', 179, 'veg', 'medium', 0, 0, 76, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Appam with Stew', 'അപ്പം', 'Kerala', 'Main Course', 'A lacy, bowl-shaped rice pancake with a soft center, paired with coconut milk stew. Soft and coconutty.', 169, 'veg', 'none', 0, 0, 71, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Undhiyu', 'ઊંધિયું', 'Gujarat', 'Main Course', 'A hearty mixed-vegetable dish slow-cooked upside down in earthen pots. Hearty, layered and richly spiced.', 209, 'veg', 'mild', 0, 1, 79, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Dal Baati Churma', 'दाल बाटी चूरमा', 'Rajasthan', 'Main Course', 'Baked wheat rounds served with spiced lentils and a sweet crumbled wheat dessert. Rustic and royally satisfying.', 229, 'veg', 'mild', 1, 0, 85, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Khar', 'খাৰ', 'Assam', 'Main Course', 'A traditional Assamese dish made with raw papaya and alkaline extract from sun-dried banana peels. Earthy and unique.', 149, 'veg', 'none', 0, 0, 52, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Vada Pav', 'वड़ा पाव', 'Famous in Mumbai', 'Street Food', 'A spiced potato fritter sandwiched in a soft bread bun with chutneys. Spicy, filling, unmistakably Mumbai.', 69, 'veg', 'medium', 1, 0, 91, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Pav Bhaji', 'पाव भाजी', 'Famous in Mumbai', 'Street Food', 'A buttery mashed-vegetable curry served with toasted bread rolls. Buttery, spicy and deeply satisfying.', 149, 'veg', 'medium', 0, 0, 87, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Golgappe (Pani Puri)', 'गोलगप्पे', 'Famous in Delhi', 'Street Food', 'Crisp hollow puris filled with spicy tangy water, potato and chickpeas. Crunchy and bursting with flavor.', 89, 'veg', 'medium', 0, 0, 90, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Kolkata Kathi Roll', 'ক্যাটি রোল', 'Famous in Kolkata', 'Street Food', 'Paratha bread rolled around spiced vegetables or paneer. Smoky, spiced and perfect street-side food.', 139, 'veg', 'mild', 0, 0, 83, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Sundal', 'பருப்பு சுண்டல்', 'Famous in Chennai', 'Street Food', 'Steamed lentils tossed with mustard seeds, curry leaves and grated coconut. Light and nutty.', 79, 'veg', 'none', 0, 0, 55, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Dabeli', 'દાબેલી', 'Famous in Kutch, Gujarat', 'Street Food', 'A tangy-sweet mashed potato filling packed inside a soft bun, topped with peanuts and pomegranate.', 99, 'veg', 'mild', 0, 0, 74, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Gujarati Thali', 'ગુજરાતી થાળી', 'Gujarat', 'Famous Thalis', 'A wholesome platter balancing sweet, salty and tangy flavors across dal, kadhi, sabzi and rotli.', 349, 'veg', 'mild', 1, 1, 93, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Rajasthani Thali', 'राजस्थानी थाली', 'Rajasthan', 'Famous Thalis', 'A royal spread featuring dal baati churma, gatte ki sabzi and ker sangri from the desert region.', 359, 'veg', 'medium', 0, 1, 84, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Punjabi Thali', 'ਪੰਜਾਬੀ ਥਾਲੀ', 'Punjab', 'Famous Thalis', 'A generous platter of makki roti, sarson da saag, dal makhani and a dollop of white butter.', 339, 'veg', 'mild', 0, 0, 86, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Kerala Sadhya', 'സദ്യ', 'Kerala', 'Famous Thalis', 'An elaborate banana-leaf feast of rice, sambar, avial and payasam, served during Onam.', 349, 'veg', 'none', 0, 0, 78, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Bengali Thali', 'বাঙালি থালি', 'West Bengal', 'Famous Thalis', 'A course-by-course meal moving from bitter shukto to rice, dal, vegetables and a sweet finish.', 329, 'veg', 'mild', 0, 0, 72, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Maharashtrian Thali', 'महाराष्ट्रीयन थाळी', 'Maharashtra', 'Famous Thalis', 'A flavorful spread featuring varan bhaat, bhakri, pithla and a side of puran poli.', 319, 'veg', 'mild', 0, 0, 70, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Masala Chai', 'मसाला चाय', 'Pan-India', 'Beverages', 'Black tea simmered with milk, ginger and a warming blend of spices. Spiced, milky and quintessentially Indian.', 49, 'veg', 'none', 0, 0, 89, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Filter Kaapi', 'பில்டர் காபி', 'Tamil Nadu', 'Beverages', 'Strong decoction coffee blended with frothy hot milk, brewed in a traditional metal filter. Bold and aromatic.', 69, 'veg', 'none', 0, 0, 80, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Solkadhi', 'सोलकढी', 'Maharashtra (Konkan Coast)', 'Beverages', 'A chilled, pale pink drink made from coconut milk and kokum fruit. Tangy, cooling and refreshingly light.', 89, 'veg', 'none', 0, 0, 58, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Thandai', 'ठंडाई', 'North India', 'Beverages', 'A chilled milk drink blended with almonds, fennel, cardamom and rose petals. Creamy and festively rich.', 119, 'veg', 'none', 0, 0, 68, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Gulab Jamun', 'गुलाब जामुन', 'Pan-India', 'Desserts', 'Soft, deep-fried milk dumplings soaked in a fragrant rose and cardamom syrup. Syrupy, soft and irresistibly sweet.', 99, 'veg', 'none', 1, 0, 92, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Rasgulla', 'রসগোল্লা', 'West Bengal', 'Desserts', 'Spongy cottage cheese balls simmered in a light sugar syrup. Light, spongy and delicately sweet.', 99, 'veg', 'none', 0, 0, 82, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Mysore Pak', 'ಮೈಸೂರು ಪಾಕ್', 'Karnataka', 'Desserts', 'A rich, ghee-laden sweet made from gram flour, sugar and clarified butter. Dense and melt-in-the-mouth.', 109, 'veg', 'none', 0, 1, 77, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Puran Poli', 'पुरणपोळी', 'Maharashtra', 'Desserts', 'A sweet flatbread stuffed with a jaggery and lentil filling, rolled thin and cooked on a griddle.', 119, 'veg', 'none', 0, 0, 68, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Gobi Manchurian', 'गोभी मंचूरियन', 'Indo-Chinese Fusion', 'Indo-Chinese', 'Crispy fried cauliflower florets tossed in a tangy, garlicky soy-based sauce. Crunchy, tangy and addictively saucy.', 189, 'veg', 'medium', 1, 1, 90, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Chili Paneer', 'चिली पनीर', 'Indo-Chinese Fusion', 'Indo-Chinese', 'Golden-fried paneer cubes tossed with capsicum, onion and a fiery soy-chili glaze. Spicy and full of wok-charred flavor.', 209, 'veg', 'hot', 0, 1, 88, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Veg Hakka Noodles', 'वेज हक्का नूडल्स', 'Indo-Chinese Fusion', 'Indo-Chinese', 'Stir-fried noodles tossed with julienned vegetables, soy sauce and a touch of vinegar. Smoky and satisfyingly slurpy.', 169, 'veg', 'mild', 0, 0, 84, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Veg Fried Rice', 'वेज फ्राइड राइस', 'Indo-Chinese Fusion', 'Indo-Chinese', 'Wok-tossed rice with finely diced vegetables, soy sauce and a hint of pepper. Savory and endlessly comforting.', 169, 'veg', 'mild', 0, 0, 82, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Honey Chili Potatoes', 'हनी चिली पोटैटो', 'Indo-Chinese Fusion', 'Indo-Chinese', 'Crispy fried potato strips tossed in a sweet, spicy and tangy honey-chili glaze. Crunchy and sticky-sweet.', 179, 'veg', 'medium', 0, 0, 87, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Veg Spring Rolls', 'वेज स्प्रिंग रोल्स', 'Indo-Chinese Fusion', 'Indo-Chinese', 'Crisp fried rolls filled with a spiced, finely shredded vegetable stuffing. Crunchy outside, warm and savory within.', 159, 'veg', 'mild', 0, 0, 75, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Makhani Sauce Pasta', 'मखनी सॉस पास्ता', 'Indo-American Fusion', 'Indo-American', 'Italian pasta tossed in a rich, buttery North Indian makhani tomato sauce. Creamy, tangy and indulgently spiced.', 229, 'veg', 'mild', 1, 1, 89, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Tandoori Paneer Burger', 'तंदूरी पनीर बर्गर', 'Indo-American Fusion', 'Indo-American', 'A smoky tandoor-grilled paneer patty tucked into a soft bun with mint mayo. Smoky, spiced and hearty.', 199, 'veg', 'medium', 0, 1, 86, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Aloo Tikki Burger', 'आलू टिक्की बर्गर', 'Indo-American Fusion', 'Indo-American', 'A crisp, spiced potato patty layered in a bun with chutneys and fresh veggies. Crunchy and deeply nostalgic.', 149, 'veg', 'mild', 0, 0, 88, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Peri-Peri Masala Popcorn', 'पेरी-पेरी मसाला पॉपकॉर्न', 'Indo-American Fusion', 'Indo-American', 'Crunchy popcorn tossed in a fiery peri-peri seasoning with a touch of Indian masala. Spicy and addictively snackable.', 99, 'veg', 'medium', 0, 0, 73, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Bombay Masala Toast Sandwich', 'बॉम्बे मसाला टोस्ट सैंडविच', 'Indo-American Fusion', 'Indo-American', 'Grilled bread layered with spiced mashed potato, chutney and vegetables. Crispy, tangy and packed with masala punch.', 139, 'veg', 'mild', 0, 0, 78, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Paneer Tikka Sandwich', 'पनीर टिक्का सैंडविच', 'Indo-American Fusion', 'Indo-American', 'Grilled sandwich stuffed with smoky tandoori paneer tikka and fresh vegetables. Smoky, cheesy and filling.', 169, 'veg', 'mild', 0, 0, 79, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Tandoori Mayo Veg Sandwich', 'तंदूरी मेयो वेज सैंडविच', 'Indo-American Fusion', 'Indo-American', 'Toasted bread packed with mixed vegetables and a smoky tandoori-spiced mayo spread. Creamy and full of flavor.', 149, 'veg', 'mild', 0, 0, 71, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Aloo Matar Sandwich', 'आलू मटर सैंडविच', 'Indo-American Fusion', 'Indo-American', 'Grilled sandwich filled with a lightly spiced potato and green pea stuffing. Warm and comforting.', 139, 'veg', 'mild', 0, 0, 66, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Spiced Potato Croissant', 'स्पाइस्ड पोटैटो क्रोइसैंट', 'Indo-French Fusion', 'Indo-French', 'A flaky, buttery French croissant filled with a lightly spiced Indian potato stuffing. Flaky and warmly spiced.', 149, 'veg', 'mild', 0, 1, 76, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Crinkle Cut Fries', 'क्रिंकल कट फ्राइज़', 'Indo-French Fusion', 'Indo-French', 'Ridged, wavy-cut potato fries fried until golden and lightly salted. Crispy, ridged and fun to snack on.', 119, 'veg', 'none', 0, 0, 72, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Classic French Fries', 'क्लासिक फ्रेंच फ्राइज़', 'Indo-French Fusion', 'Indo-French', 'Golden, crisp potato fries served with a side of ketchup or mint mayo. Crispy, salty and simply satisfying.', 109, 'veg', 'none', 0, 0, 80, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Loaded Fries', 'लोडेड फ्राइज़', 'Indo-French Fusion', 'Indo-French', 'Crispy French fries piled high with melted cheese, salsa and Indian-spiced toppings. Cheesy and generously loaded.', 179, 'veg', 'medium', 1, 0, 85, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Cardamom & Saffron Macarons', 'इलायची केसर मैकरॉन', 'Indo-French Fusion', 'Indo-French', 'Delicate French almond meringue shells infused with cardamom and saffron. Light, fragrant and elegantly sweet.', 169, 'veg', 'none', 0, 1, 74, 'in_stock'),
((SELECT id FROM categories WHERE name='Indian' LIMIT 1), 'Ratatouille with Indian Masala Tadka', 'रैटाटुई मसाला तड़का', 'Indo-French Fusion', 'Indo-French', 'The classic French stewed vegetable medley finished with a sizzling Indian cumin-mustard tadka. Earthy and aromatic.', 199, 'veg', 'mild', 0, 0, 69, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Bruschetta al Pomodoro', 'Bruschetta al Pomodoro', 'Tuscany, Italy', 'Starters', 'Toasted rustic bread meets sun-ripened tomatoes, garlic and basil with a drizzle of olive oil. Simple and full of Italian sunshine.', 189, 'veg', 'none', 0, 0, 82, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Pane all''Aglio (Garlic Bread)', 'Pane all''Aglio', 'Italy', 'Starters', 'Crusty Italian bread baked with fragrant garlic butter and a hint of oregano. Warm, golden and aromatic.', 149, 'veg', 'none', 0, 0, 85, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Insalata Caprese (Caprese Salad)', 'Insalata Caprese', 'Capri, Italy', 'Starters', 'Creamy mozzarella, ripe tomatoes and fresh basil with olive oil and balsamic glaze. Light, elegant and timeless.', 219, 'veg', 'none', 0, 1, 80, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Funghi Ripieni (Stuffed Mushrooms)', 'Funghi Ripieni', 'Italy', 'Starters', 'Plump mushroom caps filled with a herbed cheese stuffing and baked until golden. Warm and savory.', 199, 'veg', 'none', 0, 0, 71, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Involtini di Verdure (Veg Spring Rolls)', 'Involtini di Verdure', 'Italy', 'Starters', 'Crisp rolls packed with lightly spiced mixed vegetables with an Italian herb twist. A playful fusion starter.', 179, 'veg', 'mild', 0, 0, 68, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Minestrone', 'Minestrone', 'Italy', 'Soups', 'A hearty countryside soup brimming with seasonal vegetables, beans and small pasta. Comfort in a bowl.', 169, 'veg', 'none', 0, 0, 78, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Zuppa di Pomodoro e Basilico', 'Zuppa di Pomodoro e Basilico', 'Italy', 'Soups', 'Velvety tomatoes slow-cooked with fresh basil and a touch of cream. Comforting and bright.', 159, 'veg', 'none', 0, 0, 75, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Crema di Funghi', 'Crema di Funghi', 'Italy', 'Soups', 'Earthy mushrooms sauteed with garlic, blended into a silky, creamy soup with a whisper of thyme.', 169, 'veg', 'none', 0, 0, 66, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Zuppa di Mais Dolce', 'Zuppa di Mais Dolce', 'Italy', 'Soups', 'A gently sweet soup made from tender corn kernels in a light, herb-touched broth. Mild and comforting.', 149, 'veg', 'none', 0, 0, 60, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Insalata Cesare (Caesar Salad)', 'Insalata Cesare', 'Italy', 'Salads', 'Crisp romaine lettuce tossed in creamy Caesar dressing with croutons and shaved parmesan.', 199, 'veg', 'none', 0, 0, 79, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Insalata Mediterranea', 'Insalata Mediterranea', 'Southern Italy', 'Salads', 'A vibrant medley of cucumber, olives, feta and tomatoes bathed in olive oil. Refreshing and sun-kissed.', 209, 'veg', 'none', 0, 0, 72, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Rucola e Parmigiano', 'Rucola e Parmigiano', 'Italy', 'Salads', 'Peppery arugula leaves paired with shavings of aged parmesan and a zesty lemon vinaigrette.', 209, 'veg', 'none', 0, 0, 69, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Insalata Greca all''Italiana', 'Insalata Greca all''Italiana', 'Italy', 'Salads', 'Chunky tomatoes, cucumber and onion with olives, feta, oregano and olive oil. Crisp and refreshingly rustic.', 199, 'veg', 'none', 0, 0, 67, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Pizza Margherita', 'Pizza Margherita', 'Naples, Italy', 'Pizza', 'The quintessential Neapolitan pizza with tomato sauce, fresh mozzarella and basil. Simple, iconic, endlessly loved.', 279, 'veg', 'none', 1, 1, 96, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Pizza alla Contadina (Farmhouse)', 'Pizza alla Contadina', 'Italy', 'Pizza', 'A rustic pizza loaded with capsicum, onion, tomato, mushroom and corn. Wholesome, colorful and full of texture.', 309, 'veg', 'none', 0, 0, 85, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Pizza Vegetariana Suprema', 'Pizza Vegetariana Suprema', 'Italy', 'Pizza', 'A generous medley of assorted vegetables over melted cheese and tomato base. Hearty and vibrant.', 319, 'veg', 'none', 0, 0, 80, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Pizza Quattro Formaggi', 'Pizza Quattro Formaggi', 'Italy', 'Pizza', 'A luxurious blend of four Italian cheeses melted together on a classic base. Rich, indulgent and traditional.', 339, 'veg', 'none', 0, 1, 87, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Pizza ai Funghi e Mais', 'Pizza ai Funghi e Mais', 'Italy', 'Pizza', 'Sauteed mushrooms and sweet corn on a cheesy tomato base. Simple, cheesy and full of flavor.', 299, 'veg', 'none', 0, 0, 76, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Spaghetti Aglio e Olio', 'Spaghetti Aglio e Olio', 'Rome, Italy', 'Pasta', 'Spaghetti tossed in golden garlic-infused olive oil with chili flakes and parsley. Minimal, maximum flavor.', 249, 'veg', 'medium', 1, 0, 90, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Penne all''Arrabbiata', 'Penne all''Arrabbiata', 'Rome, Italy', 'Pasta', 'Penne coated in a fiery tomato and garlic sauce, true to its ''angry'' name. Bold, robust, full of character.', 259, 'veg', 'hot', 0, 0, 84, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Fettuccine Alfredo', 'Fettuccine Alfredo', 'Rome, Italy', 'Pasta', 'Silky fettuccine ribbons tossed in a rich butter and parmesan sauce. Indulgent, smooth, irresistibly classic.', 269, 'veg', 'none', 0, 1, 91, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Lasagna alle Verdure', 'Lasagna alle Verdure', 'Emilia-Romagna, Italy', 'Pasta', 'Layers of pasta sheets, garden vegetables and cheese baked in tomato sauce. Hearty and full of homely warmth.', 289, 'veg', 'none', 0, 0, 88, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Pasta al Formaggio (Mac & Cheese)', 'Pasta al Formaggio', 'Italy', 'Pasta', 'Elbow macaroni baked in a rich, creamy blend of Italian-style cheeses. Cheesy, gooey, endlessly satisfying.', 239, 'veg', 'none', 0, 0, 83, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Cannelloni di Verdure', 'Cannelloni di Verdure', 'Northern Italy', 'Main Course', 'Pasta tubes generously stuffed with vegetables and cheese, baked in tomato sauce. Warm and comforting.', 279, 'veg', 'none', 0, 0, 75, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Verdure Grigliate', 'Verdure Grigliate', 'Italy', 'Main Course', 'An assortment of seasonal vegetables grilled with olive oil and Italian herbs. Smoky and wholesome.', 229, 'veg', 'none', 0, 0, 68, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Pasta al Paneer Speziato', 'Pasta al Paneer Speziato', 'Indo-Italian Fusion', 'Main Course', 'Spiced grilled paneer tossed with pasta in a creamy sauce, blending Indian spice with Italian technique.', 259, 'veg', 'mild', 0, 1, 81, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Ziti al Forno (Baked Ziti)', 'Ziti al Forno', 'Italian-American', 'Main Course', 'Tube pasta baked with marinara sauce and a generous layer of melted cheese. Hearty and perfect for sharing.', 269, 'veg', 'none', 0, 0, 77, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Espresso', 'Espresso', 'Italy', 'Beverages', 'A concentrated shot of pressure-brewed coffee, the heart of Italian coffee culture. Bold and intense.', 89, 'veg', 'none', 0, 0, 78, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Cappuccino', 'Cappuccino', 'Italy', 'Beverages', 'Espresso topped with steamed milk and a thick layer of velvety foam. Smooth, frothy and comforting.', 109, 'veg', 'none', 0, 0, 82, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Caffe Latte', 'Caffe Latte', 'Italy', 'Beverages', 'Espresso blended with a generous pour of steamed milk for a mellow taste. Creamy, mild and soothing.', 119, 'veg', 'none', 0, 0, 76, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Soda Italiana', 'Soda Italiana', 'Italy', 'Beverages', 'A fizzy, flavored soda made with fruit syrups and sparkling water. Light, refreshing and playful.', 99, 'veg', 'none', 0, 0, 65, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Mojito Analcolico (Virgin Mojito)', 'Mojito Analcolico', 'Italy', 'Beverages', 'Muddled mint, lime and soda served chilled over ice. Zesty, cooling and invigorating.', 149, 'veg', 'none', 0, 0, 74, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Succo di Frutta Fresca', 'Succo di Frutta Fresca', 'Italy', 'Beverages', 'Seasonal fruits freshly juiced and served chilled without additives. Natural, sweet and refreshing.', 109, 'veg', 'none', 0, 0, 62, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Tiramisu', 'Tiramisu', 'Italy', 'Desserts', 'Layers of coffee-soaked biscuits meet rich mascarpone cream, dusted with cocoa. Indulgent and iconic.', 229, 'veg', 'none', 1, 1, 94, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Panna Cotta', 'Panna Cotta', 'Piedmont, Italy', 'Desserts', 'A silky cream dessert set gently with gelatin, served with fruit compote or caramel drizzle. Delicate and elegant.', 189, 'veg', 'none', 0, 0, 79, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Gelato Artigianale', 'Gelato Artigianale', 'Italy', 'Desserts', 'Denser and richer than regular ice cream, churned slowly for a smooth texture in classic Italian flavors.', 149, 'veg', 'none', 0, 0, 83, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Cannoli Siciliani', 'Cannoli Siciliani', 'Sicily, Italy', 'Desserts', 'Crisp fried pastry tubes filled with sweetened ricotta cream, finished with chocolate chips or pistachio.', 199, 'veg', 'none', 0, 0, 77, 'in_stock'),
((SELECT id FROM categories WHERE name='Italian' LIMIT 1), 'Tortino al Cioccolato (Chocolate Lava Cake)', 'Tortino al Cioccolato', 'Italy', 'Desserts', 'A warm chocolate cake conceals a molten, gooey chocolate center, served fresh with a scoop of gelato.', 219, 'veg', 'none', 1, 0, 89, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Yasai Gyoza (Vegetable Gyoza)', '野菜餃子', 'Japan', 'Starters', 'Pan-fried dumplings filled with finely chopped vegetables and ginger. Crispy on the base, soft and savory within.', 199, 'veg', 'mild', 0, 0, 85, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Edamame', '枝豆', 'Japan', 'Starters', 'Steamed young soybeans lightly salted and served in their pods. Fresh, salty and satisfying to shell.', 129, 'veg', 'none', 0, 0, 80, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Yasai Tenpura (Vegetable Tempura)', '野菜天ぷら', 'Edo-period Japan', 'Starters', 'Assorted vegetables coated in a light batter and fried until delicately crisp. Crunchy and airy.', 219, 'veg', 'none', 1, 1, 88, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Agedashi Dofu (Agedashi Tofu)', '揚げ出し豆腐', 'Japan', 'Starters', 'Lightly fried tofu served in a delicate dashi-based broth with grated daikon. Silky inside, crisp outside.', 189, 'veg', 'none', 0, 0, 75, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Miso Shiru (Miso Soup)', '味噌汁', 'Japan', 'Soups', 'A warming soup made from fermented soybean paste, tofu and wakame seaweed. Savory and umami-rich.', 119, 'veg', 'none', 0, 1, 86, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Sumashi Jiru (Clear Vegetable Soup)', 'すまし汁', 'Japan', 'Soups', 'A delicate, clear dashi-based broth with tofu and seasonal vegetables. Light, clean and gently savory.', 129, 'veg', 'none', 0, 0, 66, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Kinoko Suimono (Mushroom Soup)', 'きのこ吸い物', 'Japan', 'Soups', 'A fragrant broth simmered with an assortment of Japanese mushrooms. Earthy, aromatic and soothing.', 139, 'veg', 'none', 0, 0, 63, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Toumorokoshi Potage (Corn Potage)', 'とうもろこしポタージュ', 'Japan', 'Soups', 'A smooth, creamy corn soup adapted into Japanese cafes. Sweet, creamy and mellow.', 139, 'veg', 'none', 0, 0, 61, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Wakame Sarada (Seaweed Salad)', 'わかめサラダ', 'Japan', 'Salads', 'Tender seaweed tossed in a light sesame and rice vinegar dressing. Cool, tangy and delicately briny.', 169, 'veg', 'none', 0, 0, 70, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Sunomono (Japanese Cucumber Salad)', '酢の物', 'Japan', 'Salads', 'Thinly sliced cucumber marinated in a sweet and tangy vinegar dressing. Crisp and refreshing.', 139, 'veg', 'none', 0, 0, 68, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Horenso Gomaae (Spinach with Sesame)', 'ほうれん草胡麻和え', 'Japan', 'Salads', 'Blanched spinach coated in a nutty, slightly sweet sesame dressing. Nutty, tender and delicately sweet.', 149, 'veg', 'none', 0, 0, 65, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Daikon Sarada (Daikon Salad)', '大根サラダ', 'Japan', 'Salads', 'Crisp julienned daikon radish tossed in a light citrus dressing. Crunchy, light and citrusy.', 139, 'veg', 'none', 0, 0, 60, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Yasai Maki (Vegetable Sushi Rolls)', '野菜巻き', 'Japan', 'Rice & Noodles', 'Vinegared rice rolled with fresh vegetables and wrapped in seaweed. Delicate, vinegary, beautifully presented.', 229, 'veg', 'none', 1, 0, 90, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Yasai Udon (Vegetable Udon)', '野菜うどん', 'Japan', 'Rice & Noodles', 'Thick, chewy wheat noodles served in a warm soy-dashi broth with vegetables. Chewy, savory and soothing.', 219, 'veg', 'none', 0, 0, 84, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Yasai Ramen (Vegetable Ramen)', '野菜ラーメン', 'Japan', 'Rice & Noodles', 'Springy wheat noodles in a rich vegetable broth, topped with seasonal greens. Warm and deeply satisfying.', 249, 'veg', 'mild', 1, 1, 93, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Kinoko Donburi (Mushroom Rice Bowl)', 'きのこ丼', 'Japan', 'Rice & Noodles', 'Steamed rice topped with sauteed mushrooms in a savory soy-based sauce. Comforting and hearty.', 209, 'veg', 'none', 0, 0, 78, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Yasai Teriyaki (Vegetable Teriyaki)', '野菜照り焼き', 'Japan', 'Main Course', 'Grilled vegetables glazed in a sweet and savory soy-based teriyaki sauce. Glossy, sweet and savory.', 229, 'veg', 'none', 0, 0, 80, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Tofu Suteki (Tofu Steak)', '豆腐ステーキ', 'Japan', 'Main Course', 'Thick slices of tofu pan-seared and topped with a savory soy-ginger sauce. Firm, savory and satisfying.', 219, 'veg', 'none', 0, 0, 76, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Yasai Katsu (Vegetable Katsu)', '野菜カツ', 'Japan', 'Main Course', 'Vegetables breaded in crispy panko and deep-fried until golden. Crunchy outside, tender within.', 209, 'veg', 'mild', 0, 0, 82, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Nasu Dengaku', '茄子田楽', 'Kyoto, Japan', 'Main Course', 'Grilled eggplant glazed with a sweet, savory miso topping and broiled. Silky, sweet and deeply savory.', 219, 'veg', 'none', 0, 1, 79, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Yasai Takoyaki (Vegetable Takoyaki)', '野菜たこ焼き', 'Osaka, Japan', 'Street Food', 'Ball-shaped snacks made from a savory batter, filled with vegetables and grilled. Crispy outside, soft inside.', 169, 'veg', 'none', 0, 0, 83, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Okonomiyaki', 'お好み焼き', 'Japan', 'Street Food', 'A savory pancake loaded with cabbage and vegetables, topped with tangy sauce. Hearty, saucy and satisfying.', 199, 'veg', 'mild', 0, 0, 81, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Onigiri', 'おにぎり', 'Japan', 'Street Food', 'Hand-pressed rice balls wrapped in seaweed, filled with pickled plum or vegetables. Simple and nostalgic.', 99, 'veg', 'none', 0, 0, 72, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Yasai Yakitori (Vegetable Yakitori)', '野菜焼き鳥', 'Japan', 'Street Food', 'Skewered vegetables grilled over charcoal and brushed with a savory glaze. Smoky, glazed and flavorful.', 159, 'veg', 'mild', 0, 0, 74, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Ryokucha (Green Tea)', '緑茶', 'Japan', 'Beverages', 'A traditional Japanese tea steeped from fresh green tea leaves. Light, grassy and calming.', 79, 'veg', 'none', 0, 0, 70, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Matcha Raate (Matcha Latte)', '抹茶ラテ', 'Japan', 'Beverages', 'Whisked matcha powder blended with steamed milk for a smooth, earthy drink. Creamy and gently sweet.', 169, 'veg', 'none', 1, 0, 84, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Ramune', 'ラムネ', 'Japan', 'Beverages', 'A fizzy, sweet Japanese soda known for its unique marble-sealed bottle. Fizzy, sweet and playful.', 99, 'veg', 'none', 0, 0, 68, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Yuzu Jusu (Yuzu Citrus Drink)', '柚子ジュース', 'Japan', 'Beverages', 'A refreshing citrus drink made from fragrant yuzu fruit and a touch of honey. Tangy and fragrant.', 129, 'veg', 'none', 0, 0, 62, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Mochi', '餅', 'Japan', 'Desserts', 'Soft, chewy rice cakes often filled with sweet red bean paste. Chewy, delicately sweet and comforting.', 139, 'veg', 'none', 0, 0, 81, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Dorayaki', 'どら焼き', 'Japan', 'Desserts', 'Two fluffy pancakes sandwiching a sweet red bean filling. Soft, sweet and nostalgic.', 129, 'veg', 'none', 0, 0, 75, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Matcha Aisu (Matcha Ice Cream)', '抹茶アイス', 'Japan', 'Desserts', 'Creamy ice cream infused with the earthy, slightly bitter flavor of matcha. Creamy and refreshing.', 149, 'veg', 'none', 1, 0, 85, 'in_stock'),
((SELECT id FROM categories WHERE name='Japanese' LIMIT 1), 'Dango', '団子', 'Japan', 'Desserts', 'Soft rice flour dumplings skewered and glazed with a sweet soy-based sauce. Chewy and delicately glazed.', 119, 'veg', 'none', 0, 0, 66, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Yachae Japchae Mari (Vegetable Japchae Rolls)', '야채 잡채 말이', 'Korea', 'Starters', 'Delicate rolls filled with glass noodles and stir-fried vegetables. Lightly sesame-scented with soy dip.', 189, 'veg', 'none', 0, 0, 76, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Kimchi Jeon (Kimchi Pancake)', '김치전', 'Korea', 'Starters', 'A savory pancake made from fermented kimchi and a light batter, pan-fried till crisp. Crispy and punchy.', 169, 'veg', 'medium', 1, 1, 90, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Yachae Mandu (Vegetable Mandu)', '야채 만두', 'Korea', 'Starters', 'Steamed or pan-fried dumplings stuffed with finely chopped vegetables and glass noodles. Soft and comforting.', 179, 'veg', 'none', 0, 0, 82, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Modum Banchan (Assorted Banchan Platter)', '모둠 반찬', 'Korea', 'Starters', 'A traditional spread of small seasoned side dishes such as spinach, bean sprouts and radish. Varied and balanced.', 199, 'veg', 'mild', 0, 0, 70, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Doenjang Jjigae (Soybean Paste Stew)', '된장찌개', 'Korea', 'Soups & Stews', 'A hearty stew built on fermented soybean paste, simmered with tofu, zucchini and mushrooms. Earthy and warming.', 209, 'veg', 'mild', 0, 0, 79, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Sundubu Jjigae (Soft Tofu Stew)', '순두부찌개', 'Korea', 'Soups & Stews', 'Silky soft tofu simmered in a mildly spicy broth with vegetables and gochugaru chili. Warm and comforting.', 219, 'veg', 'medium', 1, 1, 91, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Miyeok Guk (Seaweed Soup)', '미역국', 'Korea', 'Soups & Stews', 'A light, nourishing soup made from soft seaweed simmered in a savory broth. Mild and wholesome.', 159, 'veg', 'none', 0, 0, 64, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Beoseot Jeongol (Mushroom Hot Pot)', '버섯전골', 'Korea', 'Soups & Stews', 'An assortment of Korean mushrooms simmered together in a light, savory hot pot broth. Fragrant and hearty.', 229, 'veg', 'mild', 0, 0, 71, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Sigeumchi Namul (Spinach Salad)', '시금치나물', 'Korea', 'Salads', 'Blanched spinach seasoned with sesame oil, garlic and a touch of soy sauce. Light and refreshingly simple.', 129, 'veg', 'none', 0, 0, 62, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Oi Muchim (Cucumber Salad)', '오이무침', 'Korea', 'Salads', 'Crisp cucumbers tossed in a tangy, mildly spicy dressing with sesame and chili flakes. Crunchy and cooling.', 129, 'veg', 'mild', 0, 0, 66, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Kongnamul Muchim (Bean Sprout Salad)', '콩나물무침', 'Korea', 'Salads', 'Blanched bean sprouts seasoned with garlic, sesame oil and scallions. Light and delicately seasoned.', 119, 'veg', 'none', 0, 0, 58, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Japchae Salad (Korean Glass Noodle Salad)', '잡채 샐러드', 'Korea', 'Salads', 'Chewy glass noodles tossed with julienned vegetables and a subtly sweet soy dressing. Silky and colorful.', 179, 'veg', 'none', 0, 0, 73, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Yachae Bibimbap (Vegetable Bibimbap)', '야채 비빔밥', 'Korea', 'Rice & Noodles', 'A vibrant bowl of rice topped with seasoned vegetables, sesame oil and gochujang chili paste. Colorful and iconic.', 229, 'veg', 'mild', 1, 1, 94, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Kimchi Bokkeumbap (Kimchi Fried Rice)', '김치볶음밥', 'Korea', 'Rice & Noodles', 'Rice stir-fried with tangy kimchi, vegetables and a touch of sesame oil. Smoky, tangy and comforting.', 199, 'veg', 'medium', 0, 0, 86, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Bibim Naengmyeon (Cold Buckwheat Noodles)', '비빔냉면', 'Korea', 'Rice & Noodles', 'Chewy buckwheat noodles tossed in a sweet and spicy sauce, served chilled. Cool, tangy and invigorating.', 209, 'veg', 'medium', 0, 0, 77, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Japchae (Stir-Fried Glass Noodles)', '잡채', 'Korea', 'Rice & Noodles', 'Sweet potato glass noodles stir-fried with vegetables in a light soy-sesame sauce. Chewy and mildly sweet.', 209, 'veg', 'none', 0, 0, 83, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Dubu Jorim (Spicy Braised Tofu)', '두부조림', 'Korea', 'Main Course', 'Pan-fried tofu braised in a spicy-sweet soy and gochugaru sauce until flavorful. Firm and gently spiced.', 199, 'veg', 'medium', 0, 0, 78, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Yachae Bulgogi (Vegetable Bulgogi)', '야채 불고기', 'Korea', 'Main Course', 'Marinated mixed vegetables grilled in a sweet soy and sesame sauce. Smoky, sweet and satisfying.', 219, 'veg', 'mild', 1, 0, 87, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Yachae Gochujang Bokkeum', '야채 고추장볶음', 'Korea', 'Main Course', 'Assorted vegetables stir-fried in a bold gochujang chili paste sauce. Spicy, glossy and full of character.', 209, 'veg', 'hot', 0, 0, 74, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Beoseot Gui (Korean Style Grilled Mushrooms)', '버섯구이', 'Korea', 'Main Course', 'Thick mushroom slices marinated in soy and garlic, then grilled to smoky perfection. Smoky and deeply savory.', 219, 'veg', 'mild', 0, 1, 76, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Tteokbokki (Spicy Rice Cakes)', '떡볶이', 'Korea', 'Street Food', 'Chewy rice cakes simmered in a fiery-sweet gochujang sauce, a beloved street classic. Spicy and addictively good.', 189, 'veg', 'hot', 1, 1, 95, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Yachae Hotdog (Vegetable Corn Dogs)', '야채 핫도그', 'Korea', 'Street Food', 'A playful Korean street snack coating a savory filling in a crisp, golden batter. Crunchy outside, soft within.', 149, 'veg', 'mild', 0, 0, 73, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Goguma Twigim (Sweet Potato Fries)', '고구마튀김', 'Korea', 'Street Food', 'Sweet potato slices battered and deep-fried until crisp and golden, with a sweet chili dip. Crispy and sweet.', 139, 'veg', 'mild', 0, 0, 79, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Yachae Kkochi (Vegetable Skewers)', '야채 꼬치', 'Korea', 'Street Food', 'Grilled skewers of seasoned vegetables, brushed with a savory-sweet glaze while grilling. Smoky and fun to eat.', 159, 'veg', 'mild', 0, 0, 70, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Boricha (Korean Barley Tea)', '보리차', 'Korea', 'Beverages', 'A nutty, roasted barley tea traditionally served warm or chilled after meals. Earthy, soothing, caffeine-free.', 59, 'veg', 'none', 0, 0, 60, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Yuja-cha (Citron Tea)', '유자차', 'Korea', 'Beverages', 'A fragrant tea made from sweetened citron marmalade steeped in hot water. Sweet, tangy and comforting.', 99, 'veg', 'none', 0, 0, 65, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Sikhye (Sweet Rice Punch)', '식혜', 'Korea', 'Beverages', 'A traditionally sweet, malty rice punch enjoyed chilled as a dessert beverage. Mildly sweet and unique.', 109, 'veg', 'none', 0, 0, 58, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Aiseu Keopi (Korean Iced Coffee)', '아이스 커피', 'Korea', 'Beverages', 'Chilled Korean-style coffee served strong over ice. Bold, cold and energizing.', 119, 'veg', 'none', 0, 0, 74, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Tteok (Korean Rice Cake)', '떡', 'Korea', 'Desserts', 'Soft, chewy rice cakes in many forms, often filled with sweet red bean paste. Chewy and traditional.', 129, 'veg', 'none', 0, 0, 68, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Patbingsu (Sweet Red Bean Shaved Ice)', '팥빙수', 'Korea', 'Desserts', 'Fluffy shaved ice topped with sweet red beans, rice cakes and condensed milk. Cold, sweet and delightfully textured.', 189, 'veg', 'none', 1, 0, 88, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Hotteok (Honey Pancakes)', '호떡', 'Korea', 'Desserts', 'Sweet, syrup-filled pancakes pan-fried until the outside turns golden and crisp. Warm, gooey and sweet.', 129, 'veg', 'none', 0, 0, 80, 'in_stock'),
((SELECT id FROM categories WHERE name='Korean' LIMIT 1), 'Chapssaltteok (Sesame Rice Balls)', '찹쌀떡', 'Korea', 'Desserts', 'Soft, chewy rice cakes filled with a sweet paste, sometimes rolled in sesame. Soft, sweet and satisfying.', 119, 'veg', 'none', 0, 0, 67, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Guacamole con Totopos', 'Guacamole con Totopos', 'Mexico (Aztec tradition)', 'Starters', 'Freshly mashed avocado blended with lime, onion, cilantro and a touch of chili, served with tortilla chips.', 189, 'veg', 'mild', 1, 1, 92, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Quesadillas de Queso', 'Quesadillas de Queso', 'Mexico', 'Starters', 'Soft corn tortillas folded around melted cheese and griddled until golden. Warm, cheesy and simple.', 169, 'veg', 'none', 0, 0, 85, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Nachos Supremos', 'Nachos Supremos', 'Tex-Mex', 'Starters', 'Crispy tortilla chips layered with melted cheese, jalapenos, beans and salsa. Crunchy and full of fiesta spirit.', 209, 'veg', 'medium', 1, 0, 90, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Jalapenos Rellenos', 'Jalapenos Rellenos', 'Mexico', 'Starters', 'Jalapeno peppers filled with a creamy cheese mixture, breaded and fried till golden. Bold and delightfully spicy.', 189, 'veg', 'hot', 0, 0, 76, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Sopa de Tortilla', 'Sopa de Tortilla', 'Central Mexico', 'Soups & Stews', 'A rustic tomato-based broth topped with crispy tortilla strips, avocado and cheese. Smoky and tangy.', 169, 'veg', 'mild', 0, 0, 78, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Sopa de Frijol Negro', 'Sopa de Frijol Negro', 'Mexico', 'Soups & Stews', 'Creamy black beans simmered with garlic, cumin and epazote. Earthy, warm and deeply comforting.', 159, 'veg', 'mild', 0, 0, 70, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Sopa de Elote y Poblano', 'Sopa de Elote y Poblano', 'Mexico', 'Soups & Stews', 'Sweet corn and smoky roasted poblano peppers in a creamy broth. Velvety and mildly smoky.', 169, 'veg', 'mild', 0, 0, 68, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Frijoles Charros', 'Frijoles Charros', 'Northern Mexico', 'Soups & Stews', 'Pinto beans simmered with tomatoes, onions and spices in a rustic ranchero style. Hearty and smoky.', 159, 'veg', 'medium', 0, 0, 65, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Esquites (Mexican Street Corn Salad)', 'Esquites', 'Mexico', 'Salads', 'Charred corn kernels tossed with mayonnaise, chili powder, lime and cotija cheese. Tangy and zesty.', 149, 'veg', 'medium', 0, 0, 80, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Ensalada de Nopales (Cactus Salad)', 'Ensalada de Nopales', 'Mexico', 'Salads', 'Tender strips of cactus paddle tossed with tomato, onion and cilantro. Tangy, crisp and earthy.', 159, 'veg', 'mild', 0, 0, 58, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Ensalada de Aguacate y Jitomate', 'Ensalada de Aguacate y Jitomate', 'Mexico', 'Salads', 'Creamy avocado slices paired with juicy tomatoes and a zesty lime dressing. Light and refreshing.', 179, 'veg', 'none', 0, 0, 71, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Ensalada de Jicama', 'Ensalada de Jicama', 'Mexico', 'Salads', 'Crisp jicama sticks tossed with lime juice, chili powder and a touch of salt. Crunchy, tangy and spiced.', 149, 'veg', 'mild', 0, 0, 62, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Tacos de Frijol y Queso', 'Tacos de Frijol y Queso', 'Mexico', 'Tacos & Tostadas', 'Soft corn tortillas filled with refried beans and melted cheese, topped with salsa. Warm and satisfying.', 169, 'veg', 'mild', 0, 0, 83, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Tacos de Hongos (Mushroom Tacos)', 'Tacos de Hongos', 'Central Mexico', 'Tacos & Tostadas', 'Sauteed mushrooms with garlic and epazote, folded into warm corn tortillas. Earthy, savory and flavorful.', 179, 'veg', 'mild', 0, 1, 79, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Tostadas de Papa', 'Tostadas de Papa', 'Mexico', 'Tacos & Tostadas', 'Crispy fried tortillas topped with spiced mashed potato, lettuce and salsa. Crunchy, hearty and vibrant.', 169, 'veg', 'medium', 0, 0, 72, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Tacos de Verduras Asadas', 'Tacos de Verduras Asadas', 'Mexico', 'Tacos & Tostadas', 'Charred seasonal vegetables tucked into soft tortillas with a squeeze of lime. Smoky, tangy and satisfying.', 189, 'veg', 'mild', 1, 0, 86, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Enchiladas de Queso', 'Enchiladas de Queso', 'Mexico', 'Main Course', 'Corn tortillas rolled around cheese, smothered in red or green sauce and baked. Saucy and deeply traditional.', 229, 'veg', 'medium', 0, 1, 88, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Chile Relleno', 'Chile Relleno', 'Mexico', 'Main Course', 'A roasted poblano pepper stuffed with cheese, battered and lightly fried. Rich, smoky and indulgent.', 219, 'veg', 'medium', 0, 0, 82, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Fajitas de Verduras', 'Fajitas de Verduras', 'Tex-Mex', 'Main Course', 'Sizzling bell peppers and onions seasoned with Mexican spices, served with warm tortillas. Smoky and fun.', 219, 'veg', 'mild', 1, 0, 89, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Arroz y Frijoles', 'Arroz y Frijoles', 'Mexico', 'Main Course', 'Tomato-seasoned rice paired with slow-cooked beans, a staple combination. Comforting and hearty.', 169, 'veg', 'mild', 0, 0, 74, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Elote (Grilled Corn on the Cob)', 'Elote', 'Mexico', 'Street Food', 'Grilled corn coated in mayonnaise, chili powder, lime and crumbled cheese. Smoky, tangy and festive.', 129, 'veg', 'medium', 0, 0, 81, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Churros Mexicanos', 'Churros Mexicanos', 'Mexico', 'Street Food', 'Crisp fried dough sticks rolled in cinnamon sugar, served with chocolate sauce. Crunchy and warmly spiced.', 149, 'veg', 'none', 1, 0, 91, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Sopes Rellenos', 'Sopes Rellenos', 'Mexico (pre-Hispanic roots)', 'Street Food', 'Thick corn cakes topped with beans, lettuce, cheese and salsa. Crispy edges, soft center, full of flavor.', 179, 'veg', 'mild', 0, 0, 73, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Empanadas de Verduras', 'Empanadas de Verduras', 'Mexico', 'Street Food', 'Golden pastries filled with a spiced vegetable mixture, baked or fried till crisp. Flaky and satisfying.', 159, 'veg', 'mild', 0, 0, 70, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Agua de Limon', 'Agua de Limon', 'Mexico', 'Beverages', 'Refreshing water infused with fresh lime juice and a hint of sugar. Light, tangy and cooling.', 69, 'veg', 'none', 0, 0, 63, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Agua de Jamaica (Hibiscus Cooler)', 'Agua de Jamaica', 'Mexico', 'Beverages', 'A vibrant red drink brewed from dried hibiscus flowers, lightly sweetened and chilled. Fruity and tangy.', 89, 'veg', 'none', 0, 0, 72, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Chocolate Mexicano', 'Chocolate Mexicano', 'Mexico (Aztec/Mayan roots)', 'Beverages', 'Rich chocolate whisked with cinnamon and a touch of spice until frothy. Warm, spiced and comforting.', 129, 'veg', 'none', 0, 0, 68, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Horchata', 'Horchata', 'Mexico (Spanish colonial roots)', 'Beverages', 'A creamy, chilled drink made from rice, cinnamon and a touch of vanilla. Sweet, creamy and refreshing.', 119, 'veg', 'none', 0, 0, 75, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Sopapillas', 'Sopapillas', 'Mexico', 'Desserts', 'Puffy fried pastries drizzled with honey or dusted with cinnamon sugar. Crispy, sweet and light.', 129, 'veg', 'none', 0, 0, 69, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Flan Mexicano', 'Flan Mexicano', 'Mexico (Spanish colonial roots)', 'Desserts', 'A silky caramel custard dessert, chilled and topped with a rich caramel syrup. Smooth and elegantly simple.', 149, 'veg', 'none', 0, 1, 81, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Pastel de Tres Leches', 'Pastel de Tres Leches', 'Latin America', 'Desserts', 'A soft sponge cake soaked in three kinds of milk, topped with whipped cream. Moist, creamy and indulgent.', 179, 'veg', 'none', 1, 0, 90, 'in_stock'),
((SELECT id FROM categories WHERE name='Mexican' LIMIT 1), 'Arroz con Leche', 'Arroz con Leche', 'Mexico', 'Desserts', 'Creamy rice pudding simmered with cinnamon and a touch of vanilla. Warm, sweet and comforting.', 139, 'veg', 'none', 0, 0, 71, 'in_stock');

-- 5) combos (composed from the dishes above; priced at ~80% of the parts)
INSERT INTO combos (name, description, price, status, icon_key) VALUES
('Italian Date Night', 'Share a classic Margherita, creamy Fettuccine Alfredo, and finish with Tiramisu.', 0, 1, 'pasta'),
('Tokyo Ramen Set', 'Vegetable Ramen with crispy Vegetable Gyoza and a pot of Japanese green tea.', 0, 1, 'sushi'),
('Seoul Street Feast', 'Spicy Tteokbokki, a Kimchi Pancake, and Korean iced coffee.', 0, 1, 'dumpling'),
('Mexican Fiesta Platter', 'Loaded Nachos Supremos, two Grilled Vegetable Tacos and a glass of Horchata.', 0, 1, 'taco'),
('Gujarat on a Plate', 'Full Gujarati Thali with a Dhokla starter and chilled Thandai.', 0, 1, 'thali'),
('Mumbai Street Combo', 'Vada Pav and Pav Bhaji with a hot cup of Masala Chai.', 0, 1, 'combo'),
('Indo-Chinese Wok Combo', 'Gobi Manchurian, Veg Hakka Noodles and Veg Fried Rice.', 0, 1, 'noodles'),
('Tandoori Burger Meal', 'Tandoori Paneer Burger with Loaded Fries and Masala Chai.', 0, 1, 'sandwich'),
('Sushi & Udon Duo', 'Vegetable Sushi Rolls with a warm bowl of Vegetable Udon.', 0, 1, 'sushi'),
('Sweet Tooth Sampler', 'Tiramisu, Mochi and Patbingsu — desserts from three cuisines.', 0, 1, 'cake');
INSERT INTO combo_items (combo_id, menu_item_id, quantity) SELECT c.id, m.id, 1 FROM combos c, menu_items m WHERE c.name='Italian Date Night' AND m.name='Pizza Margherita' LIMIT 1;
INSERT INTO combo_items (combo_id, menu_item_id, quantity) SELECT c.id, m.id, 1 FROM combos c, menu_items m WHERE c.name='Italian Date Night' AND m.name='Fettuccine Alfredo' LIMIT 1;
INSERT INTO combo_items (combo_id, menu_item_id, quantity) SELECT c.id, m.id, 1 FROM combos c, menu_items m WHERE c.name='Italian Date Night' AND m.name='Tiramisu' LIMIT 1;
INSERT INTO combo_items (combo_id, menu_item_id, quantity) SELECT c.id, m.id, 1 FROM combos c, menu_items m WHERE c.name='Tokyo Ramen Set' AND m.name='Yasai Ramen (Vegetable Ramen)' LIMIT 1;
INSERT INTO combo_items (combo_id, menu_item_id, quantity) SELECT c.id, m.id, 1 FROM combos c, menu_items m WHERE c.name='Tokyo Ramen Set' AND m.name='Yasai Gyoza (Vegetable Gyoza)' LIMIT 1;
INSERT INTO combo_items (combo_id, menu_item_id, quantity) SELECT c.id, m.id, 1 FROM combos c, menu_items m WHERE c.name='Tokyo Ramen Set' AND m.name='Ryokucha (Green Tea)' LIMIT 1;
INSERT INTO combo_items (combo_id, menu_item_id, quantity) SELECT c.id, m.id, 1 FROM combos c, menu_items m WHERE c.name='Seoul Street Feast' AND m.name='Tteokbokki (Spicy Rice Cakes)' LIMIT 1;
INSERT INTO combo_items (combo_id, menu_item_id, quantity) SELECT c.id, m.id, 1 FROM combos c, menu_items m WHERE c.name='Seoul Street Feast' AND m.name='Kimchi Jeon (Kimchi Pancake)' LIMIT 1;
INSERT INTO combo_items (combo_id, menu_item_id, quantity) SELECT c.id, m.id, 1 FROM combos c, menu_items m WHERE c.name='Seoul Street Feast' AND m.name='Aiseu Keopi (Korean Iced Coffee)' LIMIT 1;
INSERT INTO combo_items (combo_id, menu_item_id, quantity) SELECT c.id, m.id, 1 FROM combos c, menu_items m WHERE c.name='Mexican Fiesta Platter' AND m.name='Nachos Supremos' LIMIT 1;
INSERT INTO combo_items (combo_id, menu_item_id, quantity) SELECT c.id, m.id, 2 FROM combos c, menu_items m WHERE c.name='Mexican Fiesta Platter' AND m.name='Tacos de Verduras Asadas' LIMIT 1;
INSERT INTO combo_items (combo_id, menu_item_id, quantity) SELECT c.id, m.id, 1 FROM combos c, menu_items m WHERE c.name='Mexican Fiesta Platter' AND m.name='Horchata' LIMIT 1;
INSERT INTO combo_items (combo_id, menu_item_id, quantity) SELECT c.id, m.id, 1 FROM combos c, menu_items m WHERE c.name='Gujarat on a Plate' AND m.name='Gujarati Thali' LIMIT 1;
INSERT INTO combo_items (combo_id, menu_item_id, quantity) SELECT c.id, m.id, 1 FROM combos c, menu_items m WHERE c.name='Gujarat on a Plate' AND m.name='Dhokla' LIMIT 1;
INSERT INTO combo_items (combo_id, menu_item_id, quantity) SELECT c.id, m.id, 1 FROM combos c, menu_items m WHERE c.name='Gujarat on a Plate' AND m.name='Thandai' LIMIT 1;
INSERT INTO combo_items (combo_id, menu_item_id, quantity) SELECT c.id, m.id, 1 FROM combos c, menu_items m WHERE c.name='Mumbai Street Combo' AND m.name='Vada Pav' LIMIT 1;
INSERT INTO combo_items (combo_id, menu_item_id, quantity) SELECT c.id, m.id, 1 FROM combos c, menu_items m WHERE c.name='Mumbai Street Combo' AND m.name='Pav Bhaji' LIMIT 1;
INSERT INTO combo_items (combo_id, menu_item_id, quantity) SELECT c.id, m.id, 1 FROM combos c, menu_items m WHERE c.name='Mumbai Street Combo' AND m.name='Masala Chai' LIMIT 1;
INSERT INTO combo_items (combo_id, menu_item_id, quantity) SELECT c.id, m.id, 1 FROM combos c, menu_items m WHERE c.name='Indo-Chinese Wok Combo' AND m.name='Gobi Manchurian' LIMIT 1;
INSERT INTO combo_items (combo_id, menu_item_id, quantity) SELECT c.id, m.id, 1 FROM combos c, menu_items m WHERE c.name='Indo-Chinese Wok Combo' AND m.name='Veg Hakka Noodles' LIMIT 1;
INSERT INTO combo_items (combo_id, menu_item_id, quantity) SELECT c.id, m.id, 1 FROM combos c, menu_items m WHERE c.name='Indo-Chinese Wok Combo' AND m.name='Veg Fried Rice' LIMIT 1;
INSERT INTO combo_items (combo_id, menu_item_id, quantity) SELECT c.id, m.id, 1 FROM combos c, menu_items m WHERE c.name='Tandoori Burger Meal' AND m.name='Tandoori Paneer Burger' LIMIT 1;
INSERT INTO combo_items (combo_id, menu_item_id, quantity) SELECT c.id, m.id, 1 FROM combos c, menu_items m WHERE c.name='Tandoori Burger Meal' AND m.name='Loaded Fries' LIMIT 1;
INSERT INTO combo_items (combo_id, menu_item_id, quantity) SELECT c.id, m.id, 1 FROM combos c, menu_items m WHERE c.name='Tandoori Burger Meal' AND m.name='Masala Chai' LIMIT 1;
INSERT INTO combo_items (combo_id, menu_item_id, quantity) SELECT c.id, m.id, 1 FROM combos c, menu_items m WHERE c.name='Sushi & Udon Duo' AND m.name='Yasai Maki (Vegetable Sushi Rolls)' LIMIT 1;
INSERT INTO combo_items (combo_id, menu_item_id, quantity) SELECT c.id, m.id, 1 FROM combos c, menu_items m WHERE c.name='Sushi & Udon Duo' AND m.name='Yasai Udon (Vegetable Udon)' LIMIT 1;
INSERT INTO combo_items (combo_id, menu_item_id, quantity) SELECT c.id, m.id, 1 FROM combos c, menu_items m WHERE c.name='Sweet Tooth Sampler' AND m.name='Tiramisu' LIMIT 1;
INSERT INTO combo_items (combo_id, menu_item_id, quantity) SELECT c.id, m.id, 1 FROM combos c, menu_items m WHERE c.name='Sweet Tooth Sampler' AND m.name='Mochi' LIMIT 1;
INSERT INTO combo_items (combo_id, menu_item_id, quantity) SELECT c.id, m.id, 1 FROM combos c, menu_items m WHERE c.name='Sweet Tooth Sampler' AND m.name='Patbingsu (Sweet Red Bean Shaved Ice)' LIMIT 1;
UPDATE combos c JOIN (SELECT ci.combo_id, SUM(m.price*ci.quantity) AS total FROM combo_items ci
  JOIN menu_items m ON m.id=ci.menu_item_id GROUP BY ci.combo_id) t ON t.combo_id=c.id
SET c.price = FLOOR((t.total*0.8)/10)*10+9 WHERE c.price = 0;

-- Check: SELECT c.name, COUNT(m.id) FROM categories c LEFT JOIN menu_items m ON m.category_id=c.id WHERE c.status='active' GROUP BY c.id;

-- ===== Part 3: dish photos (Korean + Mexican) =====
SET NAMES utf8mb4;
DELETE FROM menu_item_media WHERE image_path LIKE 'assets/uploads/menu/korean-%' OR image_path LIKE 'assets/uploads/menu/mexican-%';
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-01-yachae-japchae-mari.jpg', 0 FROM menu_items WHERE name = 'Yachae Japchae Mari (Vegetable Japchae Rolls)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-02-kimchi-jeon.jpg', 0 FROM menu_items WHERE name = 'Kimchi Jeon (Kimchi Pancake)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-03-yachae-mandu.jpg', 0 FROM menu_items WHERE name = 'Yachae Mandu (Vegetable Mandu)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-04-modum-banchan.jpg', 0 FROM menu_items WHERE name = 'Modum Banchan (Assorted Banchan Platter)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-05-doenjang-jjigae.jpg', 0 FROM menu_items WHERE name = 'Doenjang Jjigae (Soybean Paste Stew)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-06-sundubu-jjigae.jpg', 0 FROM menu_items WHERE name = 'Sundubu Jjigae (Soft Tofu Stew)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-07-miyeok-guk.jpg', 0 FROM menu_items WHERE name = 'Miyeok Guk (Seaweed Soup)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-08-beoseot-jeongol.jpg', 0 FROM menu_items WHERE name = 'Beoseot Jeongol (Mushroom Hot Pot)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-09-sigeumchi-namul.jpg', 0 FROM menu_items WHERE name = 'Sigeumchi Namul (Spinach Salad)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-10-oi-muchim.jpg', 0 FROM menu_items WHERE name = 'Oi Muchim (Cucumber Salad)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-11-kongnamul-muchim.jpg', 0 FROM menu_items WHERE name = 'Kongnamul Muchim (Bean Sprout Salad)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-12-japchae-salad.jpg', 0 FROM menu_items WHERE name = 'Japchae Salad (Korean Glass Noodle Salad)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-13-yachae-bibimbap.jpg', 0 FROM menu_items WHERE name = 'Yachae Bibimbap (Vegetable Bibimbap)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-14-kimchi-bokkeumbap.jpg', 0 FROM menu_items WHERE name = 'Kimchi Bokkeumbap (Kimchi Fried Rice)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-15-bibim-naengmyeon.jpg', 0 FROM menu_items WHERE name = 'Bibim Naengmyeon (Cold Buckwheat Noodles)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-16-japchae.jpg', 0 FROM menu_items WHERE name = 'Japchae (Stir-Fried Glass Noodles)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-17-dubu-jorim.jpg', 0 FROM menu_items WHERE name = 'Dubu Jorim (Spicy Braised Tofu)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-18-yachae-bulgogi.jpg', 0 FROM menu_items WHERE name = 'Yachae Bulgogi (Vegetable Bulgogi)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-19-yachae-gochujang-bokkeum.jpg', 0 FROM menu_items WHERE name = 'Yachae Gochujang Bokkeum' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-20-beoseot-gui.jpg', 0 FROM menu_items WHERE name = 'Beoseot Gui (Korean Style Grilled Mushrooms)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-21-tteokbokki.jpg', 0 FROM menu_items WHERE name = 'Tteokbokki (Spicy Rice Cakes)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-22-yachae-hotdog.jpg', 0 FROM menu_items WHERE name = 'Yachae Hotdog (Vegetable Corn Dogs)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-23-goguma-twigim.jpg', 0 FROM menu_items WHERE name = 'Goguma Twigim (Sweet Potato Fries)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-24-yachae-kkochi.jpg', 0 FROM menu_items WHERE name = 'Yachae Kkochi (Vegetable Skewers)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-25-boricha.jpg', 0 FROM menu_items WHERE name = 'Boricha (Korean Barley Tea)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-26-yuja-cha.jpg', 0 FROM menu_items WHERE name = 'Yuja-cha (Citron Tea)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-27-sikhye.jpg', 0 FROM menu_items WHERE name = 'Sikhye (Sweet Rice Punch)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-28-aiseu-keopi.jpg', 0 FROM menu_items WHERE name = 'Aiseu Keopi (Korean Iced Coffee)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-29-tteok.jpg', 0 FROM menu_items WHERE name = 'Tteok (Korean Rice Cake)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-30-patbingsu.jpg', 0 FROM menu_items WHERE name = 'Patbingsu (Sweet Red Bean Shaved Ice)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-31-hotteok.jpg', 0 FROM menu_items WHERE name = 'Hotteok (Honey Pancakes)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/korean-29-tteok.jpg', 0 FROM menu_items WHERE name = 'Chapssaltteok (Sesame Rice Balls)' AND category_id = (SELECT id FROM categories WHERE name = 'Korean' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-01-guacamole-con-totopos.jpg', 0 FROM menu_items WHERE name = 'Guacamole con Totopos' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-02-quesadillas-de-queso.jpg', 0 FROM menu_items WHERE name = 'Quesadillas de Queso' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-03-nachos-supremos.jpg', 0 FROM menu_items WHERE name = 'Nachos Supremos' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-04-jalapenos-rellenos.jpg', 0 FROM menu_items WHERE name = 'Jalapenos Rellenos' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-05-sopa-de-tortilla.jpg', 0 FROM menu_items WHERE name = 'Sopa de Tortilla' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-06-sopa-de-frijol-negro.jpg', 0 FROM menu_items WHERE name = 'Sopa de Frijol Negro' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-07-sopa-de-elote-y-poblano.jpg', 0 FROM menu_items WHERE name = 'Sopa de Elote y Poblano' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-08-frijoles-charros.jpg', 0 FROM menu_items WHERE name = 'Frijoles Charros' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-09-esquites.jpg', 0 FROM menu_items WHERE name = 'Esquites (Mexican Street Corn Salad)' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-10-ensalada-de-nopales.jpg', 0 FROM menu_items WHERE name = 'Ensalada de Nopales (Cactus Salad)' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-11-ensalada-de-aguacate-y-jitomate.jpg', 0 FROM menu_items WHERE name = 'Ensalada de Aguacate y Jitomate' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-12-ensalada-de-jicama.jpg', 0 FROM menu_items WHERE name = 'Ensalada de Jicama' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-13-tacos-de-frijol-y-queso.jpg', 0 FROM menu_items WHERE name = 'Tacos de Frijol y Queso' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-14-tacos-de-hongos.jpg', 0 FROM menu_items WHERE name = 'Tacos de Hongos (Mushroom Tacos)' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-15-tostadas-de-papa.jpg', 0 FROM menu_items WHERE name = 'Tostadas de Papa' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-16-tacos-de-verduras-asadas.jpg', 0 FROM menu_items WHERE name = 'Tacos de Verduras Asadas' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-17-enchiladas-de-queso.jpg', 0 FROM menu_items WHERE name = 'Enchiladas de Queso' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-18-chile-relleno.jpg', 0 FROM menu_items WHERE name = 'Chile Relleno' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-19-fajitas-de-verduras.jpg', 0 FROM menu_items WHERE name = 'Fajitas de Verduras' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-20-arroz-y-frijoles.jpg', 0 FROM menu_items WHERE name = 'Arroz y Frijoles' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-21-elote.jpg', 0 FROM menu_items WHERE name = 'Elote (Grilled Corn on the Cob)' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-22-churros-mexicanos.jpg', 0 FROM menu_items WHERE name = 'Churros Mexicanos' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-23-sopes-rellenos.jpg', 0 FROM menu_items WHERE name = 'Sopes Rellenos' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-24-empanadas-de-verduras.jpg', 0 FROM menu_items WHERE name = 'Empanadas de Verduras' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-25-agua-de-limon.jpg', 0 FROM menu_items WHERE name = 'Agua de Limon' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-26-agua-de-jamaica.jpg', 0 FROM menu_items WHERE name = 'Agua de Jamaica (Hibiscus Cooler)' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-27-chocolate-mexicano.jpg', 0 FROM menu_items WHERE name = 'Chocolate Mexicano' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-28-horchata.jpg', 0 FROM menu_items WHERE name = 'Horchata' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-29-sopapillas.jpg', 0 FROM menu_items WHERE name = 'Sopapillas' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-30-flan-mexicano.jpg', 0 FROM menu_items WHERE name = 'Flan Mexicano' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-31-pastel-de-tres-leches.jpg', 0 FROM menu_items WHERE name = 'Pastel de Tres Leches' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/mexican-32-arroz-con-leche.jpg', 0 FROM menu_items WHERE name = 'Arroz con Leche' AND category_id = (SELECT id FROM categories WHERE name = 'Mexican' LIMIT 1);

-- ===== Part 4: English dish names =====
-- Adds an `english_name` column (safe to re-run) and fills it in for every
-- dish whose original name has no obvious English translation (Mexican,
-- most Italian, a few Japanese/Korean). Where the original name already
-- reads fine in English (Samosa, Pizza Margherita, Tiramisu, ...) this is
-- left NULL and the page falls back to showing that name as the English
-- line automatically — no row is left blank or duplicated.
ALTER TABLE menu_items ADD COLUMN IF NOT EXISTS english_name VARCHAR(180) NULL AFTER name;
UPDATE menu_items SET english_name = 'Avocado Dip with Tortilla Chips' WHERE name = 'Guacamole con Totopos' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Cheese Quesadillas' WHERE name = 'Quesadillas de Queso' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Loaded Nachos' WHERE name = 'Nachos Supremos' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Stuffed Jalapenos' WHERE name = 'Jalapenos Rellenos' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Tortilla Soup' WHERE name = 'Sopa de Tortilla' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Black Bean Soup' WHERE name = 'Sopa de Frijol Negro' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Corn & Poblano Soup' WHERE name = 'Sopa de Elote y Poblano' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Charro-Style Beans' WHERE name = 'Frijoles Charros' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Avocado & Tomato Salad' WHERE name = 'Ensalada de Aguacate y Jitomate' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Jicama Salad' WHERE name = 'Ensalada de Jicama' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Bean & Cheese Tacos' WHERE name = 'Tacos de Frijol y Queso' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Crispy Potato Tostadas' WHERE name = 'Tostadas de Papa' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Grilled Vegetable Tacos' WHERE name = 'Tacos de Verduras Asadas' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Cheese Enchiladas' WHERE name = 'Enchiladas de Queso' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Stuffed Poblano Pepper' WHERE name = 'Chile Relleno' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Vegetable Fajitas' WHERE name = 'Fajitas de Verduras' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Rice & Beans' WHERE name = 'Arroz y Frijoles' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Mexican Churros' WHERE name = 'Churros Mexicanos' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Stuffed Corn Sopes' WHERE name = 'Sopes Rellenos' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Vegetable Empanadas' WHERE name = 'Empanadas de Verduras' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Fresh Lime Water' WHERE name = 'Agua de Limon' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Mexican Hot Chocolate' WHERE name = 'Chocolate Mexicano' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Sweet Rice & Cinnamon Drink' WHERE name = 'Horchata' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Fried Cinnamon Pastries' WHERE name = 'Sopapillas' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Mexican Caramel Custard' WHERE name = 'Flan Mexicano' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Three-Milk Sponge Cake' WHERE name = 'Pastel de Tres Leches' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Sweet Rice Pudding' WHERE name = 'Arroz con Leche' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Tomato Bruschetta' WHERE name = 'Bruschetta al Pomodoro' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Mixed Vegetable Soup' WHERE name = 'Minestrone' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Tomato Basil Soup' WHERE name = 'Zuppa di Pomodoro e Basilico' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Cream of Mushroom Soup' WHERE name = 'Crema di Funghi' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Sweet Corn Soup' WHERE name = 'Zuppa di Mais Dolce' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Mediterranean Salad' WHERE name = 'Insalata Mediterranea' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Arugula & Parmesan Salad' WHERE name = 'Rucola e Parmigiano' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Italian-Style Greek Salad' WHERE name = 'Insalata Greca all''''Italiana' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Classic Margherita Pizza' WHERE name = 'Pizza Margherita' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Supreme Vegetarian Pizza' WHERE name = 'Pizza Vegetariana Suprema' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Four Cheese Pizza' WHERE name = 'Pizza Quattro Formaggi' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Mushroom & Corn Pizza' WHERE name = 'Pizza ai Funghi e Mais' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Garlic & Olive Oil Spaghetti' WHERE name = 'Spaghetti Aglio e Olio' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Spicy Tomato Penne' WHERE name = 'Penne all''''Arrabbiata' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Creamy Fettuccine Alfredo' WHERE name = 'Fettuccine Alfredo' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Vegetable Lasagna' WHERE name = 'Lasagna alle Verdure' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Vegetable Cannelloni' WHERE name = 'Cannelloni di Verdure' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Grilled Vegetables' WHERE name = 'Verdure Grigliate' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Spiced Paneer Pasta' WHERE name = 'Pasta al Paneer Speziato' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Espresso Coffee' WHERE name = 'Espresso' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Cappuccino Coffee' WHERE name = 'Cappuccino' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Milk Coffee' WHERE name = 'Caffe Latte' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Italian Soda' WHERE name = 'Soda Italiana' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Fresh Fruit Juice' WHERE name = 'Succo di Frutta Fresca' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Coffee-Soaked Layered Dessert' WHERE name = 'Tiramisu' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Vanilla Cream Custard' WHERE name = 'Panna Cotta' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Artisanal Italian Ice Cream' WHERE name = 'Gelato Artigianale' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Sicilian Cream-Filled Pastries' WHERE name = 'Cannoli Siciliani' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Steamed Soybeans' WHERE name = 'Edamame' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Miso-Glazed Eggplant' WHERE name = 'Nasu Dengaku' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Savory Cabbage Pancake' WHERE name = 'Okonomiyaki' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Rice Balls' WHERE name = 'Onigiri' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Japanese Marble Soda' WHERE name = 'Ramune' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Sweet Rice Cake' WHERE name = 'Mochi' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Red Bean Pancake Sandwich' WHERE name = 'Dorayaki' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Sweet Rice Dumplings' WHERE name = 'Dango' AND english_name IS NULL;
UPDATE menu_items SET english_name = 'Spicy Vegetable Stir-Fry' WHERE name = 'Yachae Gochujang Bokkeum' AND english_name IS NULL;

-- ===== Part 6: Italian, Japanese, Indian dish photos =====
SET NAMES utf8mb4;
DELETE FROM menu_item_media WHERE image_path LIKE 'assets/uploads/menu/italian-%' OR image_path LIKE 'assets/uploads/menu/japanese-%' OR image_path LIKE 'assets/uploads/menu/indian-%';
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-01-bruschetta-al-pomodoro-0.jpg', 0 FROM menu_items WHERE name = 'Bruschetta al Pomodoro' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-02-pane-all-aglio-0.jpg', 0 FROM menu_items WHERE name = 'Pane all''Aglio (Garlic Bread)' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-03-insalata-caprese-0.jpg', 0 FROM menu_items WHERE name = 'Insalata Caprese (Caprese Salad)' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-04-funghi-ripieni-0.jpg', 0 FROM menu_items WHERE name = 'Funghi Ripieni (Stuffed Mushrooms)' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-05-involtini-di-verdure-0.jpg', 0 FROM menu_items WHERE name = 'Involtini di Verdure (Veg Spring Rolls)' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-06-minestrone-0.jpg', 0 FROM menu_items WHERE name = 'Minestrone' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-07-zuppa-di-pomodoro-e-basilico-0.jpg', 0 FROM menu_items WHERE name = 'Zuppa di Pomodoro e Basilico' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-08-crema-di-funghi-0.jpg', 0 FROM menu_items WHERE name = 'Crema di Funghi' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-09-zuppa-di-mais-dolce-0.jpg', 0 FROM menu_items WHERE name = 'Zuppa di Mais Dolce' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-10-insalata-cesare-0.jpg', 0 FROM menu_items WHERE name = 'Insalata Cesare (Caesar Salad)' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-11-insalata-mediterranea-0.jpg', 0 FROM menu_items WHERE name = 'Insalata Mediterranea' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-12-rucola-e-parmigiano-0.jpg', 0 FROM menu_items WHERE name = 'Rucola e Parmigiano' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-13-insalata-greca-all-italiana-0.jpg', 0 FROM menu_items WHERE name = 'Insalata Greca all''Italiana' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-14-pizza-margherita-0.jpg', 0 FROM menu_items WHERE name = 'Pizza Margherita' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-15-pizza-alla-contadina-0.jpg', 0 FROM menu_items WHERE name = 'Pizza alla Contadina (Farmhouse)' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-16-pizza-vegetariana-suprema-0.jpg', 0 FROM menu_items WHERE name = 'Pizza Vegetariana Suprema' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-17-pizza-quattro-formaggi-0.jpg', 0 FROM menu_items WHERE name = 'Pizza Quattro Formaggi' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-18-pizza-ai-funghi-e-mais-0.jpg', 0 FROM menu_items WHERE name = 'Pizza ai Funghi e Mais' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-19-spaghetti-aglio-e-olio-0.jpg', 0 FROM menu_items WHERE name = 'Spaghetti Aglio e Olio' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-20-penne-all-arrabbiata-0.jpg', 0 FROM menu_items WHERE name = 'Penne all''Arrabbiata' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-21-fettuccine-alfredo-0.jpg', 0 FROM menu_items WHERE name = 'Fettuccine Alfredo' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-22-lasagna-alle-verdure-0.jpg', 0 FROM menu_items WHERE name = 'Lasagna alle Verdure' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-23-pasta-al-formaggio-0.jpg', 0 FROM menu_items WHERE name = 'Pasta al Formaggio (Mac & Cheese)' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-24-cannelloni-di-verdure-0.jpg', 0 FROM menu_items WHERE name = 'Cannelloni di Verdure' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-25-verdure-grigliate-0.jpg', 0 FROM menu_items WHERE name = 'Verdure Grigliate' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-26-pasta-al-paneer-speziato-0.jpg', 0 FROM menu_items WHERE name = 'Pasta al Paneer Speziato' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-27-ziti-al-forno-0.jpg', 0 FROM menu_items WHERE name = 'Ziti al Forno (Baked Ziti)' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-28-espresso-0.jpg', 0 FROM menu_items WHERE name = 'Espresso' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-29-cappuccino-0.jpg', 0 FROM menu_items WHERE name = 'Cappuccino' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-30-caffe-latte-0.jpg', 0 FROM menu_items WHERE name = 'Caffe Latte' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-31-soda-italiana-0.jpg', 0 FROM menu_items WHERE name = 'Soda Italiana' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-32-mojito-analcolico-0.jpg', 0 FROM menu_items WHERE name = 'Mojito Analcolico (Virgin Mojito)' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-33-succo-di-frutta-fresca-0.jpg', 0 FROM menu_items WHERE name = 'Succo di Frutta Fresca' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-34-tiramisu-0.jpg', 0 FROM menu_items WHERE name = 'Tiramisu' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-35-panna-cotta-0.jpg', 0 FROM menu_items WHERE name = 'Panna Cotta' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-36-gelato-artigianale-0.jpg', 0 FROM menu_items WHERE name = 'Gelato Artigianale' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-37-cannoli-siciliani-0.jpg', 0 FROM menu_items WHERE name = 'Cannoli Siciliani' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/italian-38-tortino-al-cioccolato-0.jpg', 0 FROM menu_items WHERE name = 'Tortino al Cioccolato (Chocolate Lava Cake)' AND category_id = (SELECT id FROM categories WHERE name = 'Italian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-01-yasai-gyoza-0.jpg', 0 FROM menu_items WHERE name = 'Yasai Gyoza (Vegetable Gyoza)' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-02-edamame-0.jpg', 0 FROM menu_items WHERE name = 'Edamame' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-03-yasai-tenpura-0.jpg', 0 FROM menu_items WHERE name = 'Yasai Tenpura (Vegetable Tempura)' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-04-agedashi-dofu-0.jpg', 0 FROM menu_items WHERE name = 'Agedashi Dofu (Agedashi Tofu)' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-05-miso-shiru-0.jpg', 0 FROM menu_items WHERE name = 'Miso Shiru (Miso Soup)' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-06-sumashi-jiru-0.jpg', 0 FROM menu_items WHERE name = 'Sumashi Jiru (Clear Vegetable Soup)' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-07-kinoko-suimono-0.jpg', 0 FROM menu_items WHERE name = 'Kinoko Suimono (Mushroom Soup)' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-08-toumorokoshi-potage-0.jpg', 0 FROM menu_items WHERE name = 'Toumorokoshi Potage (Corn Potage)' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-09-wakame-sarada-0.jpg', 0 FROM menu_items WHERE name = 'Wakame Sarada (Seaweed Salad)' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-10-sunomono-0.jpg', 0 FROM menu_items WHERE name = 'Sunomono (Japanese Cucumber Salad)' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-11-horenso-gomaae-0.jpg', 0 FROM menu_items WHERE name = 'Horenso Gomaae (Spinach with Sesame)' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-12-daikon-sarada-0.jpg', 0 FROM menu_items WHERE name = 'Daikon Sarada (Daikon Salad)' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-13-yasai-maki-0.jpg', 0 FROM menu_items WHERE name = 'Yasai Maki (Vegetable Sushi Rolls)' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-14-yasai-udon-0.jpg', 0 FROM menu_items WHERE name = 'Yasai Udon (Vegetable Udon)' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-15-yasai-ramen-0.jpg', 0 FROM menu_items WHERE name = 'Yasai Ramen (Vegetable Ramen)' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-16-kinoko-donburi-0.jpg', 0 FROM menu_items WHERE name = 'Kinoko Donburi (Mushroom Rice Bowl)' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-17-yasai-teriyaki-0.jpg', 0 FROM menu_items WHERE name = 'Yasai Teriyaki (Vegetable Teriyaki)' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-18-tofu-suteki-0.jpg', 0 FROM menu_items WHERE name = 'Tofu Suteki (Tofu Steak)' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-19-yasai-katsu-0.jpg', 0 FROM menu_items WHERE name = 'Yasai Katsu (Vegetable Katsu)' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-20-nasu-dengaku-0.jpg', 0 FROM menu_items WHERE name = 'Nasu Dengaku' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-21-yasai-takoyaki-0.jpg', 0 FROM menu_items WHERE name = 'Yasai Takoyaki (Vegetable Takoyaki)' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-22-okonomiyaki-0.jpg', 0 FROM menu_items WHERE name = 'Okonomiyaki' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-23-onigiri-0.jpg', 0 FROM menu_items WHERE name = 'Onigiri' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-24-yasai-yakitori-0.jpg', 0 FROM menu_items WHERE name = 'Yasai Yakitori (Vegetable Yakitori)' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-25-ryokucha-0.jpg', 0 FROM menu_items WHERE name = 'Ryokucha (Green Tea)' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-26-matcha-raate-0.jpg', 0 FROM menu_items WHERE name = 'Matcha Raate (Matcha Latte)' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-27-ramune-0.jpg', 0 FROM menu_items WHERE name = 'Ramune' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-28-yuzu-jusu-0.jpg', 0 FROM menu_items WHERE name = 'Yuzu Jusu (Yuzu Citrus Drink)' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-29-mochi-0.jpg', 0 FROM menu_items WHERE name = 'Mochi' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-30-dorayaki-0.jpg', 0 FROM menu_items WHERE name = 'Dorayaki' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-31-matcha-aisu-0.jpg', 0 FROM menu_items WHERE name = 'Matcha Aisu (Matcha Ice Cream)' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/japanese-32-dango-0.jpg', 0 FROM menu_items WHERE name = 'Dango' AND category_id = (SELECT id FROM categories WHERE name = 'Japanese' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-27-gujarati-thali-0.jpg', 0 FROM menu_items WHERE name = 'Gujarati Thali' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-41-gobi-manchurian-0.jpg', 0 FROM menu_items WHERE name = 'Gobi Manchurian' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-24-kolkata-kathi-roll-0.jpg', 0 FROM menu_items WHERE name = 'Kolkata Kathi Roll' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-17-appam-with-stew-0.jpg', 0 FROM menu_items WHERE name = 'Appam with Stew' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-17-appam-with-stew-1.jpg', 1 FROM menu_items WHERE name = 'Appam with Stew' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-16-bisi-bele-bath-0.jpg', 0 FROM menu_items WHERE name = 'Bisi Bele Bath' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-36-thandai-0.jpg', 0 FROM menu_items WHERE name = 'Thandai' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-60-ratatouille-with-indian-masala-tadka-0.jpg', 0 FROM menu_items WHERE name = 'Ratatouille with Indian Masala Tadka' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-59-cardamom-saffron-macarons-0.jpg', 0 FROM menu_items WHERE name = 'Cardamom & Saffron Macarons' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-58-loaded-fries-0.jpg', 0 FROM menu_items WHERE name = 'Loaded Fries' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-57-classic-french-fries-0.jpg', 0 FROM menu_items WHERE name = 'Classic French Fries' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-56-crinkle-cut-fries-0.jpg', 0 FROM menu_items WHERE name = 'Crinkle Cut Fries' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-55-spiced-potato-croissant-0.jpg', 0 FROM menu_items WHERE name = 'Spiced Potato Croissant' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-54-aloo-matar-sandwich-0.jpg', 0 FROM menu_items WHERE name = 'Aloo Matar Sandwich' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-53-tandoori-mayo-veg-sandwich-0.jpg', 0 FROM menu_items WHERE name = 'Tandoori Mayo Veg Sandwich' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-52-paneer-tikka-sandwich-0.jpg', 0 FROM menu_items WHERE name = 'Paneer Tikka Sandwich' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-51-bombay-masala-toast-sandwich-0.jpg', 0 FROM menu_items WHERE name = 'Bombay Masala Toast Sandwich' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-50-peri-peri-masala-popcorn-0.jpg', 0 FROM menu_items WHERE name = 'Peri-Peri Masala Popcorn' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-49-aloo-tikki-burger-0.jpg', 0 FROM menu_items WHERE name = 'Aloo Tikki Burger' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-48-tandoori-paneer-burger-0.jpg', 0 FROM menu_items WHERE name = 'Tandoori Paneer Burger' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-47-makhani-sauce-pasta-0.jpg', 0 FROM menu_items WHERE name = 'Makhani Sauce Pasta' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-46-veg-spring-rolls-0.jpg', 0 FROM menu_items WHERE name = 'Veg Spring Rolls' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-45-honey-chili-potatoes-0.jpg', 0 FROM menu_items WHERE name = 'Honey Chili Potatoes' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-44-veg-fried-rice-0.jpg', 0 FROM menu_items WHERE name = 'Veg Fried Rice' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-43-veg-hakka-noodles-0.jpg', 0 FROM menu_items WHERE name = 'Veg Hakka Noodles' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-42-chili-paneer-0.jpg', 0 FROM menu_items WHERE name = 'Chili Paneer' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-14-amritsari-kulcha-0.jpg', 0 FROM menu_items WHERE name = 'Amritsari Kulcha' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-03-dhokla-0.jpg', 0 FROM menu_items WHERE name = 'Dhokla' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-03-dhokla-1.jpg', 1 FROM menu_items WHERE name = 'Dhokla' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-38-rasgulla-0.jpg', 0 FROM menu_items WHERE name = 'Rasgulla' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-15-masala-dosa-0.jpg', 0 FROM menu_items WHERE name = 'Masala Dosa' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-28-rajasthani-thali-0.jpg', 0 FROM menu_items WHERE name = 'Rajasthani Thali' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-29-punjabi-thali-0.jpg', 0 FROM menu_items WHERE name = 'Punjabi Thali' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-22-pav-bhaji-0.jpg', 0 FROM menu_items WHERE name = 'Pav Bhaji' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-13-chole-bhature-0.jpg', 0 FROM menu_items WHERE name = 'Chole Bhature' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-13-chole-bhature-1.jpg', 1 FROM menu_items WHERE name = 'Chole Bhature' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-10-kosambari-0.jpg', 0 FROM menu_items WHERE name = 'Kosambari' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-32-maharashtrian-thali-0.jpg', 0 FROM menu_items WHERE name = 'Maharashtrian Thali' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-35-solkadhi-0.jpg', 0 FROM menu_items WHERE name = 'Solkadhi' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-34-filter-kaapi-0.jpg', 0 FROM menu_items WHERE name = 'Filter Kaapi' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-33-masala-chai-0.jpg', 0 FROM menu_items WHERE name = 'Masala Chai' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-31-bengali-thali-0.jpg', 0 FROM menu_items WHERE name = 'Bengali Thali' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-26-dabeli-0.jpg', 0 FROM menu_items WHERE name = 'Dabeli' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-23-golgappe-0.jpg', 0 FROM menu_items WHERE name = 'Golgappe (Pani Puri)' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-21-vada-pav-0.jpg', 0 FROM menu_items WHERE name = 'Vada Pav' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-18-undhiyu-0.jpg', 0 FROM menu_items WHERE name = 'Undhiyu' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-19-dal-baati-churma-0.jpg', 0 FROM menu_items WHERE name = 'Dal Baati Churma' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-06-shukto-0.jpg', 0 FROM menu_items WHERE name = 'Shukto' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-12-dal-makhani-0.jpg', 0 FROM menu_items WHERE name = 'Dal Makhani' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-11-gongura-pachadi-0.jpg', 0 FROM menu_items WHERE name = 'Gongura Pachadi' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-25-sundal-0.jpg', 0 FROM menu_items WHERE name = 'Sundal' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-09-kachumber-salad-0.jpg', 0 FROM menu_items WHERE name = 'Kachumber Salad' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-08-cholar-dal-0.jpg', 0 FROM menu_items WHERE name = 'Cholar Dal' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-07-dalma-0.jpg', 0 FROM menu_items WHERE name = 'Dalma' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-05-rasam-0.jpg', 0 FROM menu_items WHERE name = 'Rasam' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-04-medu-vada-0.jpg', 0 FROM menu_items WHERE name = 'Medu Vada' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-02-paneer-tikka-0.jpg', 0 FROM menu_items WHERE name = 'Paneer Tikka' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-01-samosa-0.jpg', 0 FROM menu_items WHERE name = 'Samosa' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-37-gulab-jamun-0.jpg', 0 FROM menu_items WHERE name = 'Gulab Jamun' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);
INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) SELECT id, 'assets/uploads/menu/indian-30-kerala-sadhya-0.jpg', 0 FROM menu_items WHERE name = 'Kerala Sadhya' AND category_id = (SELECT id FROM categories WHERE name = 'Indian' LIMIT 1);

-- ##### SMART MENU V2 UPGRADE (admin, QR tables, settings, payments, workflow, feedback, inventory) #####
-- ============================================================
-- Smart Menu v2 upgrade (safe to run more than once, keeps your data)
-- admin + QR tables + settings + payments + order workflow + feedback + inventory
-- ============================================================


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


-- ===== v3 additions =====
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
