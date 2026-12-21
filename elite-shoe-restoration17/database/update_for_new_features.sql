-- Elite Shoe Restoration: database update for the new features.
-- phpMyAdmin: select your database (elite_shoe_restoration) > SQL tab > paste > Go.
-- Safe to run more than once. (The website also does this automatically, so this is optional.)

-- 1) New columns
ALTER TABLE shoe_bookings    ADD COLUMN IF NOT EXISTS extra_services TEXT NULL AFTER service_type;
ALTER TABLE shoe_bookings    ADD COLUMN IF NOT EXISTS materials_deducted TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE staff_availability ADD COLUMN IF NOT EXISTS last_seen DATETIME NULL;
ALTER TABLE gallery_media    ADD COLUMN IF NOT EXISTS collage_id VARCHAR(32) NULL;
ALTER TABLE service_types    ADD COLUMN IF NOT EXISTS category VARCHAR(100) NOT NULL DEFAULT 'Other';
ALTER TABLE service_types    ADD COLUMN IF NOT EXISTS sort_order INT NOT NULL DEFAULT 500;
ALTER TABLE materials        ADD COLUMN IF NOT EXISTS stock_qty DECIMAL(12,2) NOT NULL DEFAULT 0;
ALTER TABLE materials        ADD COLUMN IF NOT EXISTS low_stock_level DECIMAL(12,2) NOT NULL DEFAULT 0;
CREATE INDEX IF NOT EXISTS idx_collage ON gallery_media (collage_id);

-- 2) New tables
CREATE TABLE IF NOT EXISTS site_settings (
  k VARCHAR(60) PRIMARY KEY,
  v TEXT
);

CREATE TABLE IF NOT EXISTS email_outbox (
  id INT AUTO_INCREMENT PRIMARY KEY,
  to_email VARCHAR(190) NOT NULL,
  subject VARCHAR(255) NOT NULL,
  html MEDIUMTEXT NOT NULL,
  attempts INT NOT NULL DEFAULT 0,
  last_error VARCHAR(255) NULL,
  sent_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_pending (sent_at, attempts)
);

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

CREATE TABLE IF NOT EXISTS service_materials (
  id INT AUTO_INCREMENT PRIMARY KEY,
  service_id INT NOT NULL,
  material_id INT NOT NULL,
  qty_per_pair DECIMAL(10,2) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_service_material (service_id, material_id)
);

-- 3) Service categories (old services are hidden, not deleted). Prices are placeholders: edit them in Service Types.
UPDATE service_types SET is_active = 0, category = 'Old services (hidden)', sort_order = 900
WHERE name NOT IN ('Standard Cleaning','Deep Cleaning','Bag Cleaning','Sole Unyellowing','Single Sole','Multi Sole','Sole Stitching',
  'Change Partly Leather','Sole Replacement','Bag/Zipper Replacement','Sole Repaint','Body Paint','Logo Repaint','Change Color','Bag Repaint');

INSERT INTO service_types (name, description, price, category, sort_order, is_active) VALUES
  ('Standard Cleaning', 'Regular cleaning of the shoe', 400.00, 'Cleaning Service', 101, 1),
  ('Deep Cleaning', 'Thorough deep clean inside and out', 700.00, 'Cleaning Service', 102, 1),
  ('Bag Cleaning', 'Cleaning for bags', 500.00, 'Cleaning Service', 103, 1),
  ('Sole Unyellowing', 'Restores yellowed soles', 600.00, 'Cleaning Service', 104, 1),
  ('Single Sole', 'Regluing of a single sole', 500.00, 'Regluing and Stitching', 201, 1),
  ('Multi Sole', 'Regluing of multiple soles', 800.00, 'Regluing and Stitching', 202, 1),
  ('Sole Stitching', 'Hand-stitched sole repair', 600.00, 'Regluing and Stitching', 203, 1),
  ('Change Partly Leather', 'Starting price - replacement of worn leather parts', 1200.00, 'Replacement Starting Price', 301, 1),
  ('Sole Replacement', 'Starting price - complete sole renewal', 1500.00, 'Replacement Starting Price', 302, 1),
  ('Bag/Zipper Replacement', 'Starting price - bag or zipper replacement', 800.00, 'Replacement Starting Price', 303, 1),
  ('Sole Repaint', 'Repainting of the sole', 500.00, 'Repaint/Customize Service', 401, 1),
  ('Body Paint', 'Repaint of the shoe body', 1500.00, 'Repaint/Customize Service', 402, 1),
  ('Logo Repaint', 'Repaint of the logo', 400.00, 'Repaint/Customize Service', 403, 1),
  ('Change Color', 'Change the color of the shoe', 1500.00, 'Repaint/Customize Service', 404, 1),
  ('Bag Repaint', 'Repaint for bags', 1500.00, 'Repaint/Customize Service', 405, 1)
ON DUPLICATE KEY UPDATE category = VALUES(category), sort_order = VALUES(sort_order), is_active = 1;

INSERT IGNORE INTO site_settings (k, v) VALUES ('services_categorized_v1', '1');
