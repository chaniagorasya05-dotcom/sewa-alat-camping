CREATE DATABASE IF NOT EXISTS sewa_camping
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE sewa_camping;

CREATE TABLE IF NOT EXISTS employees (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    username VARCHAR(60) NOT NULL,
    full_name VARCHAR(120) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_employees_username (username)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS equipment (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    type VARCHAR(80) NOT NULL,
    stock INT UNSIGNED NOT NULL DEFAULT 0,
    capacity VARCHAR(100) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_equipment_type_name (type, name),
    CONSTRAINT chk_equipment_stock_nonnegative CHECK (stock >= 0)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS renters (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name VARCHAR(120) NOT NULL,
    phone VARCHAR(16) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_renters_phone (phone)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rentals (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    renter_id BIGINT UNSIGNED NOT NULL,
    start_date DATE NOT NULL,
    due_date DATE NOT NULL,
    status ENUM('ordered', 'taken', 'returned', 'cancelled') NOT NULL DEFAULT 'ordered',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    taken_at DATETIME NULL,
    returned_at DATETIME NULL,
    cancelled_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_rentals_period_status (status, start_date, due_date),
    KEY idx_rentals_renter_created (renter_id, created_at),
    CONSTRAINT fk_rentals_renter FOREIGN KEY (renter_id)
        REFERENCES renters (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_rentals_date_order CHECK (due_date >= start_date)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rental_items (
    rental_id BIGINT UNSIGNED NOT NULL,
    equipment_id BIGINT UNSIGNED NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    PRIMARY KEY (rental_id, equipment_id),
    KEY idx_rental_items_equipment (equipment_id, rental_id),
    CONSTRAINT fk_rental_items_rental FOREIGN KEY (rental_id)
        REFERENCES rentals (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_rental_items_equipment FOREIGN KEY (equipment_id)
        REFERENCES equipment (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_rental_items_quantity_positive CHECK (quantity > 0)
) ENGINE=InnoDB;

INSERT INTO equipment (name, type, stock, capacity)
SELECT 'Tenda Camping', 'Tenda', 5, '4 orang'
WHERE NOT EXISTS (
    SELECT 1 FROM equipment WHERE name = 'Tenda Camping' AND type = 'Tenda'
);

INSERT INTO equipment (name, type, stock, capacity)
SELECT 'Sleeping Bag', 'Perlengkapan tidur', 8, '1 orang'
WHERE NOT EXISTS (
    SELECT 1 FROM equipment WHERE name = 'Sleeping Bag' AND type = 'Perlengkapan tidur'
);

INSERT INTO equipment (name, type, stock, capacity)
SELECT 'Matras Camping', 'Perlengkapan tidur', 8, '1 orang'
WHERE NOT EXISTS (
    SELECT 1 FROM equipment WHERE name = 'Matras Camping' AND type = 'Perlengkapan tidur'
);

INSERT INTO equipment (name, type, stock, capacity)
SELECT 'Kompor Portable', 'Alat masak', 4, NULL
WHERE NOT EXISTS (
    SELECT 1 FROM equipment WHERE name = 'Kompor Portable' AND type = 'Alat masak'
);

INSERT INTO equipment (name, type, stock, capacity)
SELECT 'Nesting Camping', 'Alat masak', 4, '1 set'
WHERE NOT EXISTS (
    SELECT 1 FROM equipment WHERE name = 'Nesting Camping' AND type = 'Alat masak'
);

INSERT INTO equipment (name, type, stock, capacity)
SELECT 'Headlamp', 'Penerangan', 6, NULL
WHERE NOT EXISTS (
    SELECT 1 FROM equipment WHERE name = 'Headlamp' AND type = 'Penerangan'
);

INSERT INTO equipment (name, type, stock, capacity)
SELECT 'Lampu Tenda', 'Penerangan', 5, NULL
WHERE NOT EXISTS (
    SELECT 1 FROM equipment WHERE name = 'Lampu Tenda' AND type = 'Penerangan'
);

INSERT INTO equipment (name, type, stock, capacity)
SELECT 'Jas Hujan', 'Perlengkapan hujan', 8, NULL
WHERE NOT EXISTS (
    SELECT 1 FROM equipment WHERE name = 'Jas Hujan' AND type = 'Perlengkapan hujan'
);

INSERT INTO equipment (name, type, stock, capacity)
SELECT 'Trekking Pole', 'Perlengkapan hiking', 4, NULL
WHERE NOT EXISTS (
    SELECT 1 FROM equipment WHERE name = 'Trekking Pole' AND type = 'Perlengkapan hiking'
);

INSERT INTO equipment (name, type, stock, capacity)
SELECT 'Carrier', 'Tas camping', 5, '60 liter'
WHERE NOT EXISTS (
    SELECT 1 FROM equipment WHERE name = 'Carrier' AND type = 'Tas camping'
);

INSERT INTO equipment (name, type, stock, capacity)
SELECT 'Daypack', 'Tas camping', 5, '25 liter'
WHERE NOT EXISTS (
    SELECT 1 FROM equipment WHERE name = 'Daypack' AND type = 'Tas camping'
);

INSERT INTO equipment (name, type, stock, capacity)
SELECT 'Kursi Lipat', 'Perlengkapan camping', 4, NULL
WHERE NOT EXISTS (
    SELECT 1 FROM equipment WHERE name = 'Kursi Lipat' AND type = 'Perlengkapan camping'
);

INSERT INTO equipment (name, type, stock, capacity)
SELECT 'Meja Lipat', 'Perlengkapan camping', 2, NULL
WHERE NOT EXISTS (
    SELECT 1 FROM equipment WHERE name = 'Meja Lipat' AND type = 'Perlengkapan camping'
);

INSERT INTO equipment (name, type, stock, capacity)
SELECT 'Flysheet', 'Perlengkapan camping', 4, NULL
WHERE NOT EXISTS (
    SELECT 1 FROM equipment WHERE name = 'Flysheet' AND type = 'Perlengkapan camping'
);

INSERT INTO equipment (name, type, stock, capacity)
SELECT 'P3K', 'Perlengkapan keselamatan', 3, '1 set'
WHERE NOT EXISTS (
    SELECT 1 FROM equipment WHERE name = 'P3K' AND type = 'Perlengkapan keselamatan'
);
