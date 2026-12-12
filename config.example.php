<?php
// =====================================================================
//  Configurazione di Finance Tracker
//  Modifica i valori qui sotto con i dati del database Aruba.
//  Questo file NON e' leggibile dal browser (bloccato da .htaccess).
// =====================================================================

return [
    // --- Database MySQL (dati dal pannello Aruba > Database MySQL) ---
    'db_dsn'  => '',
    'db_user' => '',
    'db_pass' => '',

    // Prefisso delle tabelle (utile se il DB e' condiviso con altro, es. Nextcloud)
    'table_prefix' => 'ft_',

    // --- Password di accesso all'app ---
    // Genera l'hash aprendo install.php nel browser e incolla qui il risultato.
    // Esempio: 'password_hash' => '$2y$10$....',
    'password_hash' => '',

    // Durata del login sul dispositivo (giorni)
    'remember_days' => 365,

    // Fuso orario usato per "oggi" e per i filtri
    'timezone' => 'Europe/Rome',
];
