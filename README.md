# Finanze – tracker personale di spese ed entrate

Web app (PWA) per registrare spese ed entrate dal telefono e vedere i report dal computer.
Backend in PHP + MySQL, nessuna libreria esterna: si carica via FTP su Aruba Hosting Linux.

## Cosa fa

- **Inserisci** (pensata per iPhone): importo con tastierino → Spesa/Entrata → categoria → Salva.
  La data è oggi per default, la nota è facoltativa. Sotto ci sono gli ultimi inserimenti:
  toccandone uno lo modifichi o lo elimini.
- **Movimenti**: elenco completo, raggruppato per giorno, con ricerca.
- **Report**: filtri rapidi (questo mese, ultimi 2 o 3 mesi, quest'anno, ultimi 12 mesi,
  intervallo personalizzato) e filtro per categoria; totali entrate/spese/saldo,
  ciambella per categoria (spese o entrate), barre mensili entrate vs spese,
  tabella dettagliata con ricerca ed **esporta CSV** (apribile con Excel/Numbers).
- **Categorie**: aggiungi, rinomina, cambia colore/icona. Una categoria già usata
  non si cancella: viene archiviata (resta nei report, sparisce dall'inserimento).

## File

| File | A cosa serve |
|---|---|
| `index.html`, `app.js`, `app.css` | L'interfaccia |
| `api.php` | Le API JSON usate dall'interfaccia |
| `config.php` | **Da modificare**: dati del database e hash della password |
| `install.php` | Crea le tabelle e genera l'hash della password. **Da cancellare dopo l'installazione** |
| `schema.sql` | Alternativa a install.php: stesso schema da importare con phpMyAdmin |
| `lib/` | Codice PHP condiviso (non accessibile dal browser) |
| `manifest.webmanifest`, `sw.js`, `icons/` | Per installare l'app sulla schermata Home |
| `.htaccess` | Forza HTTPS e blocca l'accesso a config.php |

## Installazione su Aruba (Hosting Linux Basic)

1. **Versione PHP**: nel pannello Aruba (Hosting Linux → Strumenti e impostazioni → Versione PHP)
   assicurati di usare PHP **8.0 o superiore**.
2. **Database**: dal pannello Aruba, sezione *Database MySQL*, prendi host, nome database,
   utente e password. Va bene anche lo stesso database di Nextcloud: le tabelle dell'app
   hanno il prefisso `ft_` e non toccano quelle esistenti (ma un database dedicato è più pulito,
   se il piano lo consente).
3. **config.php**: apri il file con un editor di testo e sostituisci i valori `INSERISCI_...`.
   Lascia per ora vuoto `password_hash`.
4. **Caricamento FTP**: carica tutta la cartella in una sottocartella del sito, ad esempio
   `/finanze/`, così l'app sarà su `https://tuodominio.it/finanze/`.
   Ricordati di caricare anche il file nascosto `.htaccess` (in FileZilla: Server → Forza
   visualizzazione file nascosti) e quello dentro `lib/`.
5. **Installer**: apri `https://tuodominio.it/finanze/install.php`.
   - Se la connessione al database è *OK*, premi **Crea tabelle e categorie**.
   - Nella sezione 2 scegli la password dell'app (minimo 10 caratteri) e premi **Genera hash**.
     Copia la riga che appare dentro `config.php` al posto di `'password_hash' => '',`
     e ricarica `config.php` via FTP.
6. **Cancella `install.php`** dal server.
7. Apri `https://tuodominio.it/finanze/` ed entra con la password.

### Installarla sull'iPhone

Apri l'indirizzo in **Safari** → pulsante Condividi → **Aggiungi alla schermata Home**.
L'app si apre a schermo intero come un'app normale. Il login resta valido per un anno
(configurabile con `remember_days` in `config.php`); il pulsante **Esci** lo annulla.

## Sicurezza (in breve)

- La password non è salvata in chiaro: in `config.php` c'è solo il suo hash.
- Il login usa un cookie `HttpOnly`/`Secure`; nel database è salvato solo l'hash del token.
- Dopo 8 password sbagliate in 15 minuti dallo stesso indirizzo il login si blocca per un po'.
- `.htaccess` forza HTTPS e impedisce di scaricare `config.php`, `lib/` e `schema.sql`.

## Note tecniche

- Gli importi sono salvati in centesimi (numeri interi), quindi niente errori di arrotondamento.
- Per provarla in locale senza MySQL: in `config.php` usa
  `'db_dsn' => 'sqlite:' . __DIR__ . '/test.db'` e avvia `php -S localhost:8000`.
- Dopo una modifica a `app.js` o `app.css`, aumenta il numero `?v=1` in `index.html`
  e `CACHE` in `sw.js`, così il telefono scarica subito la nuova versione.
