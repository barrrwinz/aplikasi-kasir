CREATE DATABASE IF NOT EXISTS aplikasi_kasir_bu_rina
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE aplikasi_kasir_bu_rina;

CREATE TABLE IF NOT EXISTS products (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  category VARCHAR(80) NOT NULL DEFAULT 'Umum',
  price DECIMAL(12,2) NOT NULL DEFAULT 0,
  stock INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_products_name (name),
  INDEX idx_products_category (category)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS transactions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice VARCHAR(40) NOT NULL UNIQUE,
  total DECIMAL(12,2) NOT NULL,
  paid DECIMAL(12,2) NOT NULL,
  change_amount DECIMAL(12,2) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_transactions_created (created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS transaction_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  transaction_id BIGINT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NULL,
  product_name VARCHAR(120) NOT NULL,
  price DECIMAL(12,2) NOT NULL,
  quantity INT NOT NULL,
  subtotal DECIMAL(12,2) NOT NULL,
  CONSTRAINT fk_items_transaction FOREIGN KEY (transaction_id)
    REFERENCES transactions(id) ON DELETE CASCADE,
  CONSTRAINT fk_items_product FOREIGN KEY (product_id)
    REFERENCES products(id) ON DELETE SET NULL,
  INDEX idx_items_product (product_id)
) ENGINE=InnoDB;

-- Data contoh. Bagian ini hanya dijalankan jika tabel produk masih kosong.
INSERT INTO products (name, category, price, stock)
SELECT name, category, price, stock FROM (
  SELECT 'Air Mineral 600 ml' AS name, 'Minuman' AS category, 4000.00 AS price, 30 AS stock
  UNION ALL SELECT 'Teh Botol', 'Minuman', 5000.00, 25
  UNION ALL SELECT 'Kopi Sachet', 'Minuman', 2500.00, 40
  UNION ALL SELECT 'Roti Cokelat', 'Makanan', 6000.00, 20
  UNION ALL SELECT 'Mi Instan', 'Makanan', 3500.00, 35
  UNION ALL SELECT 'Keripik Pisang', 'Makanan', 10000.00, 15
  UNION ALL SELECT 'Gula 1 kg', 'Sembako', 17000.00, 12
  UNION ALL SELECT 'Telur 1 kg', 'Sembako', 29000.00, 10
) AS sample_products
WHERE NOT EXISTS (SELECT 1 FROM products LIMIT 1);
