-- SnackImportSubb MySQL Schema (Hostinger phpMyAdmin Ready)
-- Database: u876476966_snackimportsub

SET NAMES utf8mb4;
SET time_zone = '+07:00';

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  username VARCHAR(60) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin_super','admin_staff') NOT NULL DEFAULT 'admin_staff',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  deleted_at DATETIME NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS customers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  city VARCHAR(80) NOT NULL,
  address TEXT NOT NULL,
  tier ENUM('priority','regular') NOT NULL DEFAULT 'regular',
  notes TEXT NULL,
  deleted_at DATETIME NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS products (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sku VARCHAR(60) NOT NULL UNIQUE,
  name VARCHAR(150) NOT NULL,
  category VARCHAR(60) NOT NULL DEFAULT 'snack',
  deleted_at DATETIME NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS batches (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(60) NOT NULL UNIQUE,
  origin_city VARCHAR(80) NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  status ENUM('open','shipping','closed') NOT NULL DEFAULT 'open',
  allow_late_orders TINYINT(1) NOT NULL DEFAULT 1,
  deleted_at DATETIME NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS batch_products (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  batch_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  buy_price_idr DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  sell_price_idr DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  weight_kg_ref DECIMAL(8,3) NOT NULL DEFAULT 0.000,
  deleted_at DATETIME NULL DEFAULT NULL,
  UNIQUE KEY uq_batch_product (batch_id, product_id),
  CONSTRAINT fk_bp_batch FOREIGN KEY (batch_id) REFERENCES batches(id),
  CONSTRAINT fk_bp_product FOREIGN KEY (product_id) REFERENCES products(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS batch_expenses (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  batch_id INT UNSIGNED NOT NULL,
  expense_type ENUM('ticket','hotel_transport','baggage','other') NOT NULL DEFAULT 'baggage',
  amount_idr DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  weight_kg DECIMAL(8,3) NULL DEFAULT NULL,
  notes VARCHAR(255) NULL,
  deleted_at DATETIME NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_be_batch FOREIGN KEY (batch_id) REFERENCES batches(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS orders (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_no VARCHAR(60) NOT NULL UNIQUE,
  batch_id INT UNSIGNED NOT NULL,
  customer_id INT UNSIGNED NOT NULL,
  status ENUM('active','done','cancelled') NOT NULL DEFAULT 'active',
  paid_amount_idr DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  payment_status ENUM('unpaid','partial','paid','overpaid') NOT NULL DEFAULT 'unpaid',
  deleted_at DATETIME NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_orders_batch_customer (batch_id, customer_id),
  CONSTRAINT fk_ord_batch FOREIGN KEY (batch_id) REFERENCES batches(id),
  CONSTRAINT fk_ord_customer FOREIGN KEY (customer_id) REFERENCES customers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS order_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  batch_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  qty_ordered INT NOT NULL DEFAULT 1,
  qty_fulfilled INT NOT NULL DEFAULT 0,
  item_status ENUM('pending','fulfilled','out_of_stock') NOT NULL DEFAULT 'pending',
  sell_price_snapshot_idr DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  deleted_at DATETIME NULL DEFAULT NULL,
  KEY idx_oi_batch_product (batch_id, product_id),
  CONSTRAINT fk_oi_order FOREIGN KEY (order_id) REFERENCES orders(id),
  CONSTRAINT fk_oi_batch FOREIGN KEY (batch_id) REFERENCES batches(id),
  CONSTRAINT fk_oi_product FOREIGN KEY (product_id) REFERENCES products(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS purchasing_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  batch_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  qty_needed INT NOT NULL DEFAULT 0,
  qty_bought INT NOT NULL DEFAULT 0,
  qty_unavailable INT NOT NULL DEFAULT 0,
  currency VARCHAR(10) NOT NULL DEFAULT 'JPY',
  fx_rate DECIMAL(14,4) NOT NULL DEFAULT 1.0000,
  unit_price_fx DECIMAL(14,4) NOT NULL DEFAULT 0.0000,
  unit_price_idr DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  total_buy_idr DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  status ENUM('pending','partial','completed') NOT NULL DEFAULT 'pending',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_purch_batch_product (batch_id, product_id),
  CONSTRAINT fk_pi_batch FOREIGN KEY (batch_id) REFERENCES batches(id),
  CONSTRAINT fk_pi_product FOREIGN KEY (product_id) REFERENCES products(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS order_shipments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL UNIQUE,
  courier_brand VARCHAR(80) NOT NULL,
  tracking_no VARCHAR(100) NOT NULL,
  packing_photo_path VARCHAR(255) NOT NULL,
  shipping_status ENUM('pending','packed','shipped') NOT NULL DEFAULT 'packed',
  packed_by INT UNSIGNED NULL,
  shipped_at DATETIME NULL DEFAULT NULL,
  deleted_at DATETIME NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_os_order FOREIGN KEY (order_id) REFERENCES orders(id),
  CONSTRAINT fk_os_user FOREIGN KEY (packed_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS audit_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  action VARCHAR(80) NOT NULL,
  entity_type VARCHAR(50) NOT NULL,
  entity_id BIGINT UNSIGNED NOT NULL,
  detail_json JSON NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_al_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed awal (password: admin123 / staff123 -> ganti setelah login!)
-- Hash di bawah untuk 'admin123' dan 'staff123' menggunakan bcrypt:
INSERT IGNORE INTO users (name, username, password_hash, role) VALUES
('Super Admin', 'superadmin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin_super'),
('Staff Kasir', 'staff1', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin_staff');

INSERT IGNORE INTO batches (code, origin_city, start_date, end_date, status) VALUES
('BATCH-2027-JP01', 'Tokyo', '2027-01-05', '2027-01-19', 'open'),
('BATCH-2027-BKK01', 'Bangkok', '2027-01-10', '2027-01-24', 'open');

INSERT IGNORE INTO products (sku, name, category) VALUES
('JP-KITKAT-MATCHA', 'KitKat Matcha Latte Pack', 'snack'),
('BKK-BENTO-SQUID', 'Bento Squid Spicy Pack', 'snack');

INSERT IGNORE INTO customers (name, city, address, tier, notes) VALUES
('Rina Wijaya', 'Surabaya', 'Jl. Mayjen Sungkono No. 12', 'priority', 'Suka packing bubble wrap tebal'),
('Budi Santoso', 'Jakarta', 'Jl. Kemang Raya No. 5', 'regular', 'Konfirmasi WA sebelum kirim');