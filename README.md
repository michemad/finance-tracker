# Finance Tracker

PWA per registrare spese ed entrate dal telefono e consultare i report dal computer. PHP 8 + MySQL, nessuna dipendenza.

## Funzioni
- **Inserisci**: importo, tipo, categoria, nota.
- **Movimenti**: elenco per giorno con ricerca.
- **Report**: filtri per periodo e categoria, grafici, esportazione CSV.
- **Categorie**: colori e icone; quelle usate vengono archiviate, non cancellate.

## Installazione
1. Copia `config.example.php` in `config.php` e inserisci i dati del database.
2. Carica la cartella sul server (incluso `.htaccess`).
3. Apri `install.php`: crea le tabelle e genera l'hash della password da incollare in `config.php`.
4. Elimina `install.php` dal server.

Su iPhone: Safari → Condividi → Aggiungi alla schermata Home.

## Note
- Importi salvati in centesimi.
- Test in locale: `'db_dsn' => 'sqlite:' . __DIR__ . '/test.db'` e `php -S localhost:8000`.
- Dopo modifiche a `app.js`/`app.css`, incrementa `?v=` in `index.html` e `CACHE` in `sw.js`.
