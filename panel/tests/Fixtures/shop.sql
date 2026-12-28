CREATE TABLE countries (code CHAR(2) PRIMARY KEY, name VARCHAR(80) NOT NULL);
CREATE TABLE customers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  first_name VARCHAR(60) NOT NULL,
  last_name VARCHAR(60) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  phone VARCHAR(30) NULL,
  tax_code VARCHAR(16) NULL,
  country_code CHAR(2) NOT NULL,
  birth_date DATE NULL,
  status ENUM('active','blocked') NOT NULL DEFAULT 'active',
  newsletter TINYINT(1) NOT NULL DEFAULT 0,
  api_token VARCHAR(80) NULL,
  preferences LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL CHECK (json_valid(preferences)),
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT customers_country FOREIGN KEY (country_code) REFERENCES countries (code)
) COMMENT='People who bought something';
CREATE TABLE products (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sku VARCHAR(40) NOT NULL UNIQUE,
  name VARCHAR(190) NOT NULL,
  price DECIMAL(10,2) NOT NULL DEFAULT 0,
  price_with_vat DECIMAL(10,2) AS (price * 1.22) STORED,
  picture BLOB NULL,
  KEY products_name (name)
);
CREATE TABLE orders (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_id INT UNSIGNED NOT NULL,
  customer_email VARCHAR(190) NOT NULL,
  number VARCHAR(20) NOT NULL UNIQUE,
  total DECIMAL(10,2) NOT NULL DEFAULT 0,
  note TEXT NULL,
  placed_at DATETIME NOT NULL,
  CONSTRAINT orders_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE CASCADE,
  CONSTRAINT orders_email FOREIGN KEY (customer_email) REFERENCES customers (email) ON UPDATE CASCADE
);
CREATE TABLE order_lines (
  order_id BIGINT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  quantity INT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (order_id, product_id),
  CONSTRAINT lines_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
  CONSTRAINT lines_product FOREIGN KEY (product_id) REFERENCES products (id)
);
CREATE TABLE log (happened_at DATETIME NOT NULL, message VARCHAR(255) NOT NULL);
INSERT INTO countries VALUES ('IT','Italy'),('FR','France'),('DE','Germany');
INSERT INTO customers (first_name, last_name, email, phone, tax_code, country_code, birth_date, status, newsletter, api_token, preferences, created_at) VALUES
 ('Ada','Rossi','ada.rossi@posta.it','+39 333 123 4567','RSSDAA80A41H501U','IT','1980-01-01','active',1,'tok_live_ada','{"theme":"dark","contact":"ada.rossi@posta.it","size":42}','2026-01-10 10:00:00'),
 ('Luc','Dupont','luc@exemple.fr','+33 6 12 34 56 78',NULL,'FR','1975-07-14','active',0,NULL,NULL,'2026-02-01 08:30:00'),
 ('Eva','Müller-O''Hara','eva@beispiel.de',NULL,NULL,'DE',NULL,'blocked',0,'tok_live_eva','{}','2026-03-05 23:59:59');
INSERT INTO products (sku, name, price, picture) VALUES ('CAP-01','Cap; the \\ "red" one\n(second line)',12.50,0x89504E470D0A1A0A00FF),('MUG-02','Mug 🏺',8.00,NULL);
INSERT INTO orders (customer_id, customer_email, number, total, note, placed_at) VALUES
 (1,'ada.rossi@posta.it','2026-0001',20.50,'Call Ada before delivery, after 5 pm','2026-04-01 12:00:00'),
 (2,'luc@exemple.fr','2026-0002',8.00,NULL,'2026-04-02 09:15:00');
INSERT INTO order_lines VALUES (1,1,1),(1,2,1),(2,2,1);
INSERT INTO log VALUES ('2026-04-01 12:00:01','order 1'),('2026-04-02 09:15:01','order 2'),('2026-04-02 09:15:01','order 2');
CREATE VIEW best_customers AS SELECT c.id, c.first_name, c.email, SUM(o.total) AS total FROM customers c JOIN orders o ON o.customer_id = c.id GROUP BY c.id, c.first_name, c.email;
CREATE SEQUENCE invoice_numbers START WITH 1000;
DELIMITER ;;
CREATE TRIGGER orders_log AFTER INSERT ON orders FOR EACH ROW BEGIN INSERT INTO log VALUES (NOW(), CONCAT('order ', NEW.id)); END;;
CREATE PROCEDURE close_day(IN day DATE) BEGIN DELETE FROM log WHERE DATE(happened_at) = day; END;;
CREATE FUNCTION vat(amount DECIMAL(10,2)) RETURNS DECIMAL(10,2) DETERMINISTIC RETURN amount * 0.22;;
CREATE EVENT clean_log ON SCHEDULE EVERY 1 DAY DO BEGIN DELETE FROM log WHERE happened_at < NOW() - INTERVAL 1 YEAR; END;;
DELIMITER ;
