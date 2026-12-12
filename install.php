<?php
// =====================================================================
//  Installer di Finance Tracker
//  1) Crea le tabelle nel database (se non esistono)
//  2) Inserisce le categorie predefinite (solo se non ce ne sono)
//  3) Genera l'hash della password da incollare in config.php
//  DOPO L'INSTALLAZIONE CANCELLA QUESTO FILE DAL SERVER.
// =====================================================================
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/schema.php';

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');

$cfg = ft_config();
$messages = [];
$errors = [];
$hashOut = '';
$locked = false;

// Se la password e' gia' configurata, l'installer funziona solo a chi e' loggato
if (($cfg['password_hash'] ?? '') !== '') {
    try {
        ft_db()->query('SELECT 1 FROM ' . t('tokens') . ' LIMIT 1'); // tabelle gia' create?
        if (!ft_is_authenticated()) {
            $locked = true;
            $errors[] = 'La password è già configurata. Per rieseguire l\'installer accedi prima all\'app. '
                      . 'Se l\'installazione è completa, cancella install.php dal server.';
        }
    } catch (Throwable $e) {
        // tabelle non ancora create: si prosegue con l'installazione
    }
}

if (!$locked && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'hash') {
        $pw = (string) ($_POST['password'] ?? '');
        if (mb_strlen($pw) < 10) {
            $errors[] = 'Usa una password di almeno 10 caratteri.';
        } elseif ($pw !== ($_POST['password2'] ?? '')) {
            $errors[] = 'Le due password non coincidono.';
        } else {
            $hashOut = password_hash($pw, PASSWORD_DEFAULT);
        }
    } elseif ($action === 'install') {
        try {
            $db = ft_db();
            foreach (ft_schema_sql(ft_driver()) as $sql) {
                $db->exec($sql);
            }
            $messages[] = 'Tabelle create (o già presenti).';
            $count = (int) $db->query('SELECT COUNT(*) FROM ' . t('categories'))->fetchColumn();
            if ($count === 0) {
                $st = $db->prepare('INSERT INTO ' . t('categories') . ' (name, type, color, icon, sort_order) VALUES (?,?,?,?,?)');
                foreach (ft_default_categories() as $i => [$n, $ty, $c, $ic]) {
                    $st->execute([$n, $ty, $c, $ic, $i]);
                }
                $messages[] = 'Categorie predefinite inserite.';
            } else {
                $messages[] = "Ci sono già $count categorie: non ne aggiungo altre.";
            }
        } catch (Throwable $e) {
            $errors[] = 'Errore database: ' . $e->getMessage();
        }
    }
}

// Test connessione per mostrare lo stato
$dbStatus = 'non verificato';
if (!$locked) {
    try {
        ft_db()->query('SELECT 1');
        $dbStatus = 'OK';
    } catch (Throwable $e) {
        $dbStatus = 'ERRORE: ' . $e->getMessage();
    }
}
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
?><!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Installazione Finance Tracker</title>
<style>
  body{font-family:-apple-system,system-ui,sans-serif;max-width:640px;margin:2rem auto;padding:0 1rem;color:#222;line-height:1.5}
  h1{font-size:1.4rem} section{border:1px solid #ddd;border-radius:10px;padding:1rem;margin:1rem 0}
  input{font-size:1rem;padding:.5rem;width:100%;box-sizing:border-box;margin:.25rem 0}
  button{font-size:1rem;padding:.6rem 1rem;border-radius:8px;border:0;background:#1f6feb;color:#fff;cursor:pointer}
  .ok{color:#1a7f37}.err{color:#cf222e} code{background:#f3f3f3;padding:.15rem .3rem;border-radius:4px;word-break:break-all}
</style>
</head>
<body>
<h1>Installazione Finance Tracker</h1>
<?php foreach ($errors as $e): ?><p class="err"><?= $h($e) ?></p><?php endforeach; ?>
<?php foreach ($messages as $m): ?><p class="ok"><?= $h($m) ?></p><?php endforeach; ?>

<?php if (!$locked): ?>
<section>
  <h2>1. Database</h2>
  <p>Connessione: <strong class="<?= $dbStatus === 'OK' ? 'ok' : 'err' ?>"><?= $h($dbStatus) ?></strong></p>
  <?php if ($dbStatus === 'OK'): ?>
  <form method="post"><input type="hidden" name="action" value="install">
    <button>Crea tabelle e categorie</button></form>
  <?php else: ?>
  <p>Controlla i dati del database in <code>config.php</code>.</p>
  <?php endif; ?>
</section>

<section>
  <h2>2. Password dell'app</h2>
  <?php if ($hashOut): ?>
    <p>Copia questa riga dentro <code>config.php</code> al posto di <code>'password_hash' =&gt; ''</code>:</p>
    <p><code>'password_hash' =&gt; '<?= $h($hashOut) ?>',</code></p>
    <p>Poi ricarica il file <code>config.php</code> sul server via FTP.</p>
  <?php else: ?>
  <form method="post"><input type="hidden" name="action" value="hash">
    <label>Nuova password (min. 10 caratteri)<input type="password" name="password" autocomplete="new-password" required></label>
    <label>Ripeti password<input type="password" name="password2" autocomplete="new-password" required></label>
    <button>Genera hash</button>
  </form>
  <?php endif; ?>
</section>

<section>
  <h2>3. Fine</h2>
  <p>Quando hai fatto i passi 1 e 2, <strong>cancella install.php dal server</strong> e apri l'app.</p>
</section>
<?php endif; ?>
</body>
</html>
