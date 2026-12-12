<?php
// =====================================================================
//  API JSON di Finance Tracker.  Uso: api.php?action=NOME
// =====================================================================
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

set_exception_handler(function (Throwable $e) {
    error_log('[finance-tracker] ' . $e->getMessage());
    ft_error('Errore del server', 500);
});

$action = (string) ($_GET['action'] ?? '');
$method = $_SERVER['REQUEST_METHOD'];

// Le richieste che modificano dati devono essere POST con l'header X-FT
// (un header personalizzato non puo' essere inviato da altri siti senza CORS).
$writeActions = ['login', 'logout', 'category_save', 'category_delete', 'transaction_save', 'transaction_delete'];
if (in_array($action, $writeActions, true)) {
    if ($method !== 'POST' || ($_SERVER['HTTP_X_FT'] ?? '') !== '1') {
        ft_error('Richiesta non valida', 400);
    }
}

switch ($action) {
    case 'status':
        ft_json(['authenticated' => ft_is_authenticated(), 'today' => date('Y-m-d')]);

    case 'login':
        ft_login((string) (ft_body()['password'] ?? ''));
        ft_json(['ok' => true]);

    case 'logout':
        ft_logout();
        ft_json(['ok' => true]);
}

ft_require_auth();
$db = ft_db();

switch ($action) {

    // ---------------------------------------------------------------- categorie
    case 'categories':
        $rows = $db->query('SELECT id, name, type, color, icon, sort_order, archived FROM ' . t('categories')
            . ' ORDER BY type, archived, sort_order, name')->fetchAll();
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['sort_order'] = (int) $r['sort_order'];
            $r['archived'] = (bool) $r['archived'];
        }
        ft_json(['categories' => $rows]);

    case 'category_save':
        $b = ft_body();
        $name = trim((string) ($b['name'] ?? ''));
        $type = $b['type'] ?? '';
        $color = (string) ($b['color'] ?? '#888888');
        $icon = mb_substr(trim((string) ($b['icon'] ?? '')), 0, 4);
        $archived = !empty($b['archived']) ? 1 : 0;
        if ($name === '' || mb_strlen($name) > 60) ft_error('Nome categoria non valido');
        if (!in_array($type, ['expense', 'income'], true)) ft_error('Tipo non valido');
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) ft_error('Colore non valido');
        $id = (int) ($b['id'] ?? 0);
        if ($id > 0) {
            // Il tipo non si cambia se la categoria ha gia' movimenti
            $st = $db->prepare('SELECT COUNT(*) FROM ' . t('transactions') . ' WHERE category_id = ? AND type <> ?');
            $st->execute([$id, $type]);
            if ((int) $st->fetchColumn() > 0) ft_error('La categoria ha movimenti di un altro tipo: non puoi cambiarne il tipo');
            $db->prepare('UPDATE ' . t('categories') . ' SET name=?, type=?, color=?, icon=?, archived=? WHERE id=?')
               ->execute([$name, $type, $color, $icon, $archived, $id]);
        } else {
            $max = (int) $db->query('SELECT COALESCE(MAX(sort_order),0) FROM ' . t('categories'))->fetchColumn();
            $db->prepare('INSERT INTO ' . t('categories') . ' (name, type, color, icon, sort_order, archived) VALUES (?,?,?,?,?,0)')
               ->execute([$name, $type, $color, $icon, $max + 1]);
            $id = (int) $db->lastInsertId();
        }
        ft_json(['ok' => true, 'id' => $id]);

    case 'category_delete':
        $id = (int) (ft_body()['id'] ?? 0);
        $st = $db->prepare('SELECT COUNT(*) FROM ' . t('transactions') . ' WHERE category_id = ?');
        $st->execute([$id]);
        if ((int) $st->fetchColumn() > 0) {
            // Usata da movimenti: la archiviamo (resta nei report, sparisce dall'inserimento)
            $db->prepare('UPDATE ' . t('categories') . ' SET archived = 1 WHERE id = ?')->execute([$id]);
            ft_json(['ok' => true, 'archived' => true]);
        }
        $db->prepare('DELETE FROM ' . t('categories') . ' WHERE id = ?')->execute([$id]);
        ft_json(['ok' => true, 'archived' => false]);

    // ---------------------------------------------------------------- movimenti
    case 'transactions':
        [$where, $params] = ft_filters();
        $limit = max(1, min(5000, (int) ($_GET['limit'] ?? 200)));
        $offset = max(0, (int) ($_GET['offset'] ?? 0));
        $sql = 'SELECT tr.id, tr.tx_date, tr.amount_cents, tr.type, tr.category_id, tr.note
                FROM ' . t('transactions') . ' tr JOIN ' . t('categories') . ' c ON c.id = tr.category_id'
             . $where . " ORDER BY tr.tx_date DESC, tr.id DESC LIMIT $limit OFFSET $offset";
        $st = $db->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll();
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['amount_cents'] = (int) $r['amount_cents'];
            $r['category_id'] = (int) $r['category_id'];
        }
        ft_json(['transactions' => $rows]);

    case 'transaction_save':
        $b = ft_body();
        $date = (string) ($b['date'] ?? '');
        $amount = (int) ($b['amount_cents'] ?? 0);
        $type = $b['type'] ?? '';
        $cat = (int) ($b['category_id'] ?? 0);
        $note = mb_substr(trim((string) ($b['note'] ?? '')), 0, 255);
        $d = DateTime::createFromFormat('!Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date) ft_error('Data non valida');
        if ($amount <= 0 || $amount > 100000000) ft_error('Importo non valido');
        if (!in_array($type, ['expense', 'income'], true)) ft_error('Tipo non valido');
        $st = $db->prepare('SELECT type FROM ' . t('categories') . ' WHERE id = ?');
        $st->execute([$cat]);
        $catType = $st->fetchColumn();
        if ($catType === false) ft_error('Categoria inesistente');
        if ($catType !== $type) ft_error('La categoria non corrisponde al tipo (spesa/entrata)');
        $now = date('Y-m-d H:i:s');
        $id = (int) ($b['id'] ?? 0);
        if ($id > 0) {
            $st = $db->prepare('UPDATE ' . t('transactions') . ' SET tx_date=?, amount_cents=?, type=?, category_id=?, note=?, updated_at=? WHERE id=?');
            $st->execute([$date, $amount, $type, $cat, $note, $now, $id]);
        } else {
            $db->prepare('INSERT INTO ' . t('transactions') . ' (tx_date, amount_cents, type, category_id, note, created_at, updated_at) VALUES (?,?,?,?,?,?,?)')
               ->execute([$date, $amount, $type, $cat, $note, $now, $now]);
            $id = (int) $db->lastInsertId();
        }
        ft_json(['ok' => true, 'id' => $id]);

    case 'transaction_delete':
        $id = (int) (ft_body()['id'] ?? 0);
        $db->prepare('DELETE FROM ' . t('transactions') . ' WHERE id = ?')->execute([$id]);
        ft_json(['ok' => true]);

    // ---------------------------------------------------------------- report
    case 'stats':
        [$where, $params] = ft_filters();
        $from = ' FROM ' . t('transactions') . ' tr JOIN ' . t('categories') . ' c ON c.id = tr.category_id' . $where;

        $st = $db->prepare('SELECT tr.type, SUM(tr.amount_cents) AS total, COUNT(*) AS n' . $from . ' GROUP BY tr.type');
        $st->execute($params);
        $totals = ['income' => 0, 'expense' => 0, 'count' => 0];
        foreach ($st->fetchAll() as $r) {
            $totals[$r['type']] = (int) $r['total'];
            $totals['count'] += (int) $r['n'];
        }

        $st = $db->prepare('SELECT tr.category_id, tr.type, SUM(tr.amount_cents) AS total, COUNT(*) AS n'
            . $from . ' GROUP BY tr.category_id, tr.type ORDER BY total DESC');
        $st->execute($params);
        $byCat = array_map(fn($r) => [
            'category_id' => (int) $r['category_id'], 'type' => $r['type'],
            'total' => (int) $r['total'], 'count' => (int) $r['n'],
        ], $st->fetchAll());

        $st = $db->prepare('SELECT SUBSTR(tr.tx_date, 1, 7) AS month, tr.type, SUM(tr.amount_cents) AS total'
            . $from . ' GROUP BY SUBSTR(tr.tx_date, 1, 7), tr.type ORDER BY month');
        $st->execute($params);
        $monthly = [];
        foreach ($st->fetchAll() as $r) {
            $m = $r['month'];
            $monthly[$m] ??= ['month' => $m, 'income' => 0, 'expense' => 0];
            $monthly[$m][$r['type']] = (int) $r['total'];
        }
        ft_json(['totals' => $totals, 'by_category' => $byCat, 'monthly' => array_values($monthly)]);

    case 'export':
        [$where, $params] = ft_filters();
        $st = $db->prepare('SELECT tr.tx_date, tr.type, c.name AS category, tr.amount_cents, tr.note
            FROM ' . t('transactions') . ' tr JOIN ' . t('categories') . ' c ON c.id = tr.category_id'
            . $where . ' ORDER BY tr.tx_date, tr.id');
        $st->execute($params);
        $fname = 'movimenti_' . ($_GET['from'] ?? 'inizio') . '_' . ($_GET['to'] ?? date('Y-m-d')) . '.csv';
        $fname = preg_replace('/[^a-zA-Z0-9_.-]/', '', $fname);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $fname . '"');
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // BOM per Excel
        fputcsv($out, ['Data', 'Tipo', 'Categoria', 'Importo', 'Nota'], ';');
        while ($r = $st->fetch()) {
            $sign = $r['type'] === 'expense' ? -1 : 1;
            fputcsv($out, [
                date('d/m/Y', strtotime($r['tx_date'])),
                $r['type'] === 'expense' ? 'Spesa' : 'Entrata',
                $r['category'],
                number_format($sign * $r['amount_cents'] / 100, 2, ',', ''),
                ft_csv_safe($r['note']),
            ], ';');
        }
        fclose($out);
        exit;

    default:
        ft_error('Azione sconosciuta', 404);
}

/** Filtri comuni da querystring: from, to, type, category (id o lista "1,2"), q */
function ft_filters(): array
{
    $w = [];
    $p = [];
    foreach (['from' => '>=', 'to' => '<='] as $k => $op) {
        $v = (string) ($_GET[$k] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            $w[] = "tr.tx_date $op ?";
            $p[] = $v;
        }
    }
    $type = $_GET['type'] ?? '';
    if (in_array($type, ['expense', 'income'], true)) {
        $w[] = 'tr.type = ?';
        $p[] = $type;
    }
    $cats = array_filter(array_map('intval', explode(',', (string) ($_GET['category'] ?? ''))));
    if ($cats) {
        $w[] = 'tr.category_id IN (' . implode(',', array_fill(0, count($cats), '?')) . ')';
        array_push($p, ...$cats);
    }
    $q = trim((string) ($_GET['q'] ?? ''));
    if ($q !== '') {
        $w[] = "(tr.note LIKE ? ESCAPE '!' OR c.name LIKE ? ESCAPE '!')";
        $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
        $p[] = $like;
        $p[] = $like;
    }
    return [$w ? ' WHERE ' . implode(' AND ', $w) : '', $p];
}

/** Evita che Excel interpreti note come formule */
function ft_csv_safe(string $s): string
{
    return preg_match('/^[=+\-@\t\r]/', $s) ? "'" . $s : $s;
}
