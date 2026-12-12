-- Finance Tracker: schema MySQL (alternativa a install.php, da importare con phpMyAdmin)

CREATE TABLE IF NOT EXISTS ft_categories (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(60) NOT NULL,
            type ENUM('expense','income') NOT NULL,
            color CHAR(7) NOT NULL DEFAULT '#888888',
            icon VARCHAR(16) NOT NULL DEFAULT '',
            sort_order INT NOT NULL DEFAULT 0,
            archived TINYINT(1) NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ft_transactions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            tx_date DATE NOT NULL,
            amount_cents INT UNSIGNED NOT NULL,
            type ENUM('expense','income') NOT NULL,
            category_id INT UNSIGNED NOT NULL,
            note VARCHAR(255) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            KEY ft_tx_date_idx (tx_date),
            CONSTRAINT ft_tx_cat_fk FOREIGN KEY (category_id) REFERENCES ft_categories(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ft_tokens (
            token_hash CHAR(64) NOT NULL PRIMARY KEY,
            created_at DATETIME NOT NULL,
            expires_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ft_login_attempts (
            ip VARCHAR(45) NOT NULL,
            attempted_at DATETIME NOT NULL,
            KEY ft_attempts_idx (ip, attempted_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO ft_categories (name, type, color, icon, sort_order) VALUES
  ('Spesa alimentare', 'expense', '#2E7D32', '🛒', 0),
  ('Ristoranti/bar', 'expense', '#EF6C00', '🍽️', 1),
  ('Trasporti/carburante', 'expense', '#1565C0', '⛽', 2),
  ('Casa/bollette', 'expense', '#6D4C41', '🏠', 3),
  ('Salute', 'expense', '#C62828', '💊', 4),
  ('Abbigliamento', 'expense', '#8E24AA', '👕', 5),
  ('Svago', 'expense', '#00897B', '🎉', 6),
  ('Abbonamenti', 'expense', '#3949AB', '📺', 7),
  ('Regali', 'expense', '#D81B60', '🎁', 8),
  ('Altro', 'expense', '#757575', '📦', 9),
  ('Stipendio', 'income', '#2E7D32', '💼', 10),
  ('Altro', 'income', '#00838F', '➕', 11);
