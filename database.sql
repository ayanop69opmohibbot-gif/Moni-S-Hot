-- ============================================================
--  MONI'S HOT  -  MySQL database schema
--  Recommended: open install.php in the browser once.
--  Manual way: create a database named monis_hot, then import
--  this file in phpMyAdmin. After that run install.php once
--  so the default admin account is created.
-- ============================================================

CREATE TABLE IF NOT EXISTS admins (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username      VARCHAR(60) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_admins_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name          VARCHAR(80) NOT NULL,
    email         VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    joined        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_login    DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS categories (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name       VARCHAR(80) NOT NULL,
    image      VARCHAR(300) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_categories_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS products (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    title       VARCHAR(120) NOT NULL,
    description VARCHAR(500) NOT NULL,
    category    VARCHAR(80) NOT NULL,
    price       INT UNSIGNED NOT NULL,
    image       VARCHAR(300) NOT NULL,
    best_seller TINYINT(1) NOT NULL DEFAULT 0,
    available   TINYINT(1) NOT NULL DEFAULT 1,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_products_title (title),
    KEY idx_products_category (category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS orders (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_code VARCHAR(80) NOT NULL,
    user_id    INT UNSIGNED NULL DEFAULT NULL,
    customer   VARCHAR(80) NOT NULL,
    email      VARCHAR(190) NOT NULL,
    phone      VARCHAR(30) NOT NULL,
    address    VARCHAR(300) NOT NULL,
    city       VARCHAR(80) NOT NULL,
    payment    VARCHAR(30) NOT NULL,
    total      INT UNSIGNED NOT NULL,
    status     VARCHAR(40) NOT NULL DEFAULT 'Order Placed',
    start_time BIGINT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_orders_code (order_code),
    KEY idx_orders_status (status),
    KEY idx_orders_user (user_id),
    CONSTRAINT fk_orders_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_items (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id   INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NULL DEFAULT NULL,
    title      VARCHAR(120) NOT NULL,
    price      INT UNSIGNED NOT NULL,
    qty        INT UNSIGNED NOT NULL,
    image      VARCHAR(300) NOT NULL,
    PRIMARY KEY (id),
    KEY idx_order_items_order (order_id),
    CONSTRAINT fk_order_items_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS messages (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name       VARCHAR(80) NOT NULL,
    email      VARCHAR(190) NOT NULL,
    subject    VARCHAR(120) NOT NULL DEFAULT '',
    message    TEXT NOT NULL,
    is_read    TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Default categories
INSERT IGNORE INTO categories (name, image) VALUES ('beef', 'beef c  image 2.jpeg');
INSERT IGNORE INTO categories (name, image) VALUES ('Chicken', 'for c 1.jpeg');
INSERT IGNORE INTO categories (name, image) VALUES ('kabab', 'kabab c image 3.jpeg');

-- Default products
INSERT IGNORE INTO products (title, description, category, price, image, best_seller, available) VALUES
('Beef Behari Boti', 'Melt in mouth pieces of beef marinated in spices and barbecued to perfection on charcoal grill.', 'beef', 899, 'beef b boti.jpeg', 1, 1),
('Chicken Behari Boti', 'Melt in mouth pieces of chicken marinated in spices and barbecued to perfection on charcoal grill.', 'Chicken', 899, 'chicken b boti.jpeg', 1, 1),
('Chicken Malai Boti', 'Boneless Chicken piece marinated in a creamy based marination, cooked to perfection.', 'Chicken', 799, 'malai boti.jpeg', 1, 1),
('Chicken Cheese Kabab', 'Minced chicken kabab with tinch of spices along with oozing cheese, cooked over live charcoals.', 'kabab', 699, 'kabab 1.jpeg', 0, 1),
('Seekh Kabab (Beef)', 'Minced Beef kebabs marinated in green chilies, onion and coriander, cooked over live charcoals.', 'kabab', 699, 'kabab 2.jpeg', 0, 1);
