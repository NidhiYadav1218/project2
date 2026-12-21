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
