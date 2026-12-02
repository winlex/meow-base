CREATE TABLE IF NOT EXISTS cats (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    sex ENUM('male', 'female') NOT NULL,
    age TINYINT UNSIGNED NOT NULL,
    mother_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_cats_sex (sex),
    KEY idx_cats_age (age),
    KEY idx_cats_mother_id (mother_id),
    CONSTRAINT chk_cats_age CHECK (age <= 30),
    CONSTRAINT fk_cats_mother
        FOREIGN KEY (mother_id) REFERENCES cats (id)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cat_fathers (
    cat_id INT UNSIGNED NOT NULL,
    father INT UNSIGNED NOT NULL,
    PRIMARY KEY (cat_id, father),
    KEY idx_cat_fathers_father (father),
    CONSTRAINT fk_cat_fathers_cat
        FOREIGN KEY (cat_id) REFERENCES cats (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_cat_fathers_father
        FOREIGN KEY (father) REFERENCES cats (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
