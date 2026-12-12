<?php
// Schema del database e categorie predefinite. Usato da install.php.
declare(strict_types=1);

function ft_schema_sql(string $driver): array
{
    if ($driver === 'sqlite') {
        return [
            'CREATE TABLE IF NOT EXISTS ' . t('categories') . ' (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name VARCHAR(60) NOT NULL,
                type VARCHAR(10) NOT NULL CHECK (type IN (\'expense\',\'income\')),
                color CHAR(7) NOT NULL DEFAULT \'#888888\',
                icon VARCHAR(16) NOT NULL DEFAULT \'\',
                sort_order INTEGER NOT NULL DEFAULT 0,
                archived INTEGER NOT NULL DEFAULT 0
            )',
            'CREATE TABLE IF NOT EXISTS ' . t('transactions') . ' (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                tx_date DATE NOT NULL,
                amount_cents INTEGER NOT NULL CHECK (amount_cents > 0),
                type VARCHAR(10) NOT NULL CHECK (type IN (\'expense\',\'income\')),
                category_id INTEGER NOT NULL REFERENCES ' . t('categories') . '(id),
                note VARCHAR(255) NOT NULL DEFAULT \'\',
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL
            )',
            'CREATE INDEX IF NOT EXISTS ' . t('tx_date_idx') . ' ON ' . t('transactions') . ' (tx_date)',
            'CREATE TABLE IF NOT EXISTS ' . t('tokens') . ' (
                token_hash CHAR(64) PRIMARY KEY,
                created_at DATETIME NOT NULL,
                expires_at DATETIME NOT NULL
            )',
            'CREATE TABLE IF NOT EXISTS ' . t('login_attempts') . ' (
                ip VARCHAR(45) NOT NULL,
                attempted_at DATETIME NOT NULL
            )',
        ];
    }

    // MySQL / MariaDB (Aruba)
    return [
        'CREATE TABLE IF NOT EXISTS ' . t('categories') . ' (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(60) NOT NULL,
            type ENUM(\'expense\',\'income\') NOT NULL,
            color CHAR(7) NOT NULL DEFAULT \'#888888\',
            icon VARCHAR(16) NOT NULL DEFAULT \'\',
            sort_order INT NOT NULL DEFAULT 0,
            archived TINYINT(1) NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS ' . t('transactions') . ' (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            tx_date DATE NOT NULL,
            amount_cents INT UNSIGNED NOT NULL,
            type ENUM(\'expense\',\'income\') NOT NULL,
            category_id INT UNSIGNED NOT NULL,
            note VARCHAR(255) NOT NULL DEFAULT \'\',
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            KEY ' . t('tx_date_idx') . ' (tx_date),
            CONSTRAINT ' . t('tx_cat_fk') . ' FOREIGN KEY (category_id) REFERENCES ' . t('categories') . '(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS ' . t('tokens') . ' (
            token_hash CHAR(64) NOT NULL PRIMARY KEY,
            created_at DATETIME NOT NULL,
            expires_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
        'CREATE TABLE IF NOT EXISTS ' . t('login_attempts') . ' (
            ip VARCHAR(45) NOT NULL,
            attempted_at DATETIME NOT NULL,
            KEY ' . t('attempts_idx') . ' (ip, attempted_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
    ];
}

function ft_default_categories(): array
{
    // [nome, tipo, colore, icona]
    return [
        ['Spesa alimentare',     'expense', '#2E7D32', '🛒'],
        ['Ristoranti/bar',       'expense', '#EF6C00', '🍽️'],
        ['Trasporti/carburante', 'expense', '#1565C0', '⛽'],
        ['Casa/bollette',        'expense', '#6D4C41', '🏠'],
        ['Salute',               'expense', '#C62828', '💊'],
        ['Abbigliamento',        'expense', '#8E24AA', '👕'],
        ['Svago',                'expense', '#00897B', '🎉'],
        ['Abbonamenti',          'expense', '#3949AB', '📺'],
        ['Regali',               'expense', '#D81B60', '🎁'],
        ['Altro',                'expense', '#757575', '📦'],
        ['Stipendio',            'income',  '#2E7D32', '💼'],
        ['Altro',                'income',  '#00838F', '➕'],
    ];
}
