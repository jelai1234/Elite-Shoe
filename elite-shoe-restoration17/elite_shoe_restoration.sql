-- Elite Shoe Restoration database for XAMPP / phpMyAdmin
-- Import this complete file in phpMyAdmin. It creates the database if needed.
CREATE DATABASE IF NOT EXISTS elite_shoe_restoration
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE elite_shoe_restoration;
SET NAMES utf8mb4;

-- Elite Shoe Restoration - MySQL Database Schema (Updated 2026-11-26)
-- Import this file via phpMyAdmin (XAMPP) or MySQL CLI
-- Default admin login: username "Admin" / password: admin1234567
--
-- phpMyAdmin instructions:
-- 1. Open phpMyAdmin (http://localhost/phpmyadmin)
-- 2. Click "New" on the left sidebar to create a new database
-- 3. Name it "elite_shoe_restoration" and click Create
-- 4. Select that database on the left
-- 5. Click the "Import" tab at the top
-- 6. Choose this file and click "Go"
--
-- Or just visit http://localhost/elite-shoe-restoration/install.php to do it automatically.

-- Staff accounts (login system)
CREATE TABLE IF NOT EXISTS staff_accounts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(100) NOT NULL,
  username VARCHAR(50) NOT NULL UNIQUE,
  email VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','staff') NOT NULL DEFAULT 'staff',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Service types (admin-managed)
CREATE TABLE IF NOT EXISTS service_types (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE,
  description TEXT,
  price DECIMAL(10,2) NOT NULL DEFAULT 0,
  sale_price DECIMAL(10,2) DEFAULT NULL,
  category VARCHAR(100) NOT NULL DEFAULT 'Other',
  sort_order INT NOT NULL DEFAULT 500,
  is_active BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Shoe bookings (customer repair requests)
CREATE TABLE IF NOT EXISTS shoe_bookings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tracking_code VARCHAR(8) NOT NULL UNIQUE,
  customer_name VARCHAR(100) NOT NULL,
  customer_email VARCHAR(150) NOT NULL,
  customer_phone VARCHAR(30) NOT NULL,
  address TEXT NOT NULL,
  num_pairs INT NOT NULL DEFAULT 1,
  shoe_brand VARCHAR(100),
  service_type VARCHAR(100) NOT NULL,
  shoe_description TEXT NOT NULL,
  appointment_date DATE NOT NULL,
  appointment_time VARCHAR(10) NOT NULL,
  delivery_type ENUM('dropoff','walkin','courier') NOT NULL DEFAULT 'dropoff',
  total_cost DECIMAL(10,2),
  deposit_amount DECIMAL(10,2) DEFAULT NULL,
  shoe_photos JSON DEFAULT NULL,
  payment_screenshot_url VARCHAR(500) DEFAULT NULL,
  discount_id INT DEFAULT NULL,
  promo_code VARCHAR(50) DEFAULT NULL,
  discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  status VARCHAR(50) NOT NULL DEFAULT 'Request received',
  accepted BOOLEAN NOT NULL DEFAULT FALSE,
  accepted_by INT,
  accepted_at TIMESTAMP NULL,
  queue_position INT,
  payment_status ENUM('unpaid','partial','paid') NOT NULL DEFAULT 'unpaid',
  picked_up BOOLEAN NOT NULL DEFAULT FALSE,
  picked_up_at TIMESTAMP NULL,
  staff_notes TEXT,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_appointment_date (appointment_date),
  INDEX idx_tracking_code (tracking_code),
  INDEX idx_accepted (accepted),
  INDEX idx_status (status),
  INDEX idx_picked_up (picked_up)
);

-- Repair progress updates (timeline)
CREATE TABLE IF NOT EXISTS shoe_repair_updates (
  id INT AUTO_INCREMENT PRIMARY KEY,
  booking_id INT NOT NULL,
  status VARCHAR(50) NOT NULL,
  note TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (booking_id) REFERENCES shoe_bookings(id) ON DELETE CASCADE,
  INDEX idx_booking_id (booking_id)
);

-- Materials inventory
CREATE TABLE IF NOT EXISTS materials (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  unit VARCHAR(30) NOT NULL DEFAULT 'piece',
  cost_per_unit DECIMAL(10,2) NOT NULL DEFAULT 0,
  stock_qty DECIMAL(12,2) NOT NULL DEFAULT 0,
  low_stock_level DECIMAL(12,2) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Pantry log: purchases, usage, returns and stock corrections
CREATE TABLE IF NOT EXISTS material_stock_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  material_id INT NOT NULL,
  change_type VARCHAR(20) NOT NULL,
  quantity DECIMAL(12,2) NOT NULL,
  unit_cost DECIMAL(10,2) DEFAULT NULL,
  note VARCHAR(255) DEFAULT NULL,
  booking_id INT DEFAULT NULL,
  created_by INT DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_material (material_id),
  INDEX idx_booking (booking_id)
);

-- Materials needed by each service (per pair of shoes)
CREATE TABLE IF NOT EXISTS service_materials (
  id INT AUTO_INCREMENT PRIMARY KEY,
  service_id INT NOT NULL,
  material_id INT NOT NULL,
  qty_per_pair DECIMAL(10,2) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_service_material (service_id, material_id)
);

-- Materials used per repair
CREATE TABLE IF NOT EXISTS repair_materials (
  id INT AUTO_INCREMENT PRIMARY KEY,
  booking_id INT NOT NULL,
  material_id INT NOT NULL,
  quantity INT NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (booking_id) REFERENCES shoe_bookings(id) ON DELETE CASCADE,
  FOREIGN KEY (material_id) REFERENCES materials(id) ON DELETE CASCADE,
  INDEX idx_booking_id (booking_id)
);

-- Payments
CREATE TABLE IF NOT EXISTS payments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  booking_id INT NOT NULL,
  amount DECIMAL(10,2) NOT NULL,
  method ENUM('gcash','gotym','cash') NOT NULL DEFAULT 'cash',
  status ENUM('pending','paid','refunded') NOT NULL DEFAULT 'pending',
  recorded_by INT,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (booking_id) REFERENCES shoe_bookings(id) ON DELETE CASCADE,
  INDEX idx_booking_id (booking_id)
);

-- Shop calendar (per-day overrides)
CREATE TABLE IF NOT EXISTS shop_calendar (
  date DATE PRIMARY KEY,
  is_closed BOOLEAN NOT NULL DEFAULT FALSE,
  max_bookings INT NOT NULL DEFAULT 8,
  note TEXT,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Gallery media (photos/videos)
CREATE TABLE IF NOT EXISTS gallery_media (
  id INT AUTO_INCREMENT PRIMARY KEY,
  media_url VARCHAR(500) NOT NULL,
  media_type ENUM('image','video') NOT NULL DEFAULT 'image',
  title VARCHAR(200),
  description TEXT,
  uploaded_by INT,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Customer reviews
CREATE TABLE IF NOT EXISTS reviews (
  id INT AUTO_INCREMENT PRIMARY KEY,
  reviewer_name VARCHAR(100) NOT NULL,
  rating INT NOT NULL DEFAULT 5,
  comment TEXT NOT NULL,
  is_approved BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Discounts / promos
CREATE TABLE IF NOT EXISTS discounts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(200) NOT NULL,
  description TEXT,
  discount_type ENUM('percent','fixed') NOT NULL DEFAULT 'percent',
  value DECIMAL(10,2) NOT NULL DEFAULT 0,
  service_type_id INT DEFAULT NULL,
  code VARCHAR(20) DEFAULT NULL,
  starts_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  ends_at DATETIME DEFAULT NULL,
  is_active BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (service_type_id) REFERENCES service_types(id) ON DELETE SET NULL,
  UNIQUE KEY uq_discount_title (title),
  INDEX idx_discounts_active (is_active),
  INDEX idx_discounts_ends_at (ends_at)
);

-- Chat conversations
CREATE TABLE IF NOT EXISTS chat_conversations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  customer_name VARCHAR(100) NOT NULL DEFAULT 'Guest',
  customer_email VARCHAR(150) DEFAULT NULL,
  tracking_id VARCHAR(20) DEFAULT NULL,
  status ENUM('open','closed') NOT NULL DEFAULT 'open',
  is_bot_active BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_chat_conv_status (status),
  INDEX idx_chat_conv_updated (updated_at)
);

-- Chat messages
CREATE TABLE IF NOT EXISTS chat_messages (
  id INT AUTO_INCREMENT PRIMARY KEY,
  conversation_id INT NOT NULL,
  sender ENUM('customer','staff','bot') NOT NULL,
  sender_id INT DEFAULT NULL,
  body TEXT NOT NULL,
  is_read BOOLEAN NOT NULL DEFAULT FALSE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (conversation_id) REFERENCES chat_conversations(id) ON DELETE CASCADE,
  INDEX idx_chat_msg_conv (conversation_id),
  INDEX idx_chat_msg_created (created_at)
);

-- Staff availability for chat
CREATE TABLE IF NOT EXISTS staff_availability (
  id INT AUTO_INCREMENT PRIMARY KEY,
  staff_id INT NOT NULL UNIQUE,
  is_available BOOLEAN NOT NULL DEFAULT TRUE,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (staff_id) REFERENCES staff_accounts(id) ON DELETE CASCADE,
  INDEX idx_staff_avail (is_available)
);

-- Seed service types
INSERT INTO service_types (name, description, price) VALUES
  ('Standard Cleaning', 'Regular cleaning of the shoe', 400.00),
  ('Deep Cleaning', 'Thorough deep clean inside and out', 700.00),
  ('Bag Cleaning', 'Cleaning for bags', 500.00),
  ('Sole Unyellowing', 'Restores yellowed soles', 600.00),
  ('Single Sole', 'Regluing of a single sole', 500.00),
  ('Multi Sole', 'Regluing of multiple soles', 800.00),
  ('Sole Stitching', 'Hand-stitched sole repair', 600.00),
  ('Change Partly Leather', 'Starting price - replacement of worn leather parts', 1200.00),
  ('Sole Replacement', 'Starting price - complete sole renewal', 1500.00),
  ('Bag/Zipper Replacement', 'Starting price - bag or zipper replacement', 800.00),
  ('Sole Repaint', 'Repainting of the sole', 500.00),
  ('Body Paint', 'Repaint of the shoe body', 1500.00),
  ('Logo Repaint', 'Repaint of the logo', 400.00),
  ('Change Color', 'Change the color of the shoe', 1500.00),
  ('Bag Repaint', 'Repaint for bags', 1500.00)
ON DUPLICATE KEY UPDATE
  description=VALUES(description);

-- Seed default admin account
-- Username: Admin  Password: admin1234567
INSERT INTO staff_accounts (full_name, username, email, password_hash, role) VALUES
  ('Administrator', 'Admin', 'admin@eliteshoe.com', '$2y$12$YegRESYeGX8E0vd5s2aeruNxGQ1uqUnaO4w9bzMjStcSRPiXeT09G', 'admin')
ON DUPLICATE KEY UPDATE username=username;

-- Seed a welcome discount
INSERT INTO discounts (title, description, discount_type, value, code, starts_at, ends_at, is_active) VALUES
  ('Grand Opening Promo', '10% off all repairs for our grand opening celebration!', 'percent', 10, 'WELCOME10', NOW(), NULL, TRUE)
ON DUPLICATE KEY UPDATE
  description=VALUES(description),
  discount_type=VALUES(discount_type),
  value=VALUES(value),
  code=VALUES(code);
