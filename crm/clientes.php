<?php
require_once 'database.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $tel = trim((string)($_POST['telefono'] ?? ''));
    $nota = trim((string)($_POST['nota'] ?? ''));
    $nota = function_exists('mb_substr') ? mb_substr($nota, 0, 1000, 'UTF-8') : substr($nota, 0, 1000);
    if ($tel !== '') {
        $cafe->prepare('INSERT INTO clientes_notas (telefono, nota) VALUES (?, ?) ON DUPLICATE KEY UPDATE nota = VALUES(nota)')->execute([$tel, $nota]);
    }
    header('Location: clientes.php?t=' . urlencode($tel));
    exit;
}

$q = trim((string)(isset($_GET['q']) ? $_GET['q'] : ''));
$sel = trim((string)(isset($_GET['t']) ? $_GET['t'] : ''));

$params = [];
$where = "cliente_telefono IS NOT NULL AND cliente_telefono <> ''";
if ($q !== '') { $where .= ' AND (cliente_nombre LIKE ? OR cliente_telefono LIKE ?)'; $params[] = '%' . $q . '%'; $params[] = '%' . $q . '%'; }
$st = $cafe->prepare("SELECT p.cliente_telefono AS tel, MAX(p.cliente_nombre) AS nombre, COUNT(*) AS pedidos,
        SUM(CASE WHEN p.estado <> 'cancelado' THEN p.subtotal ELSE 0 END) AS total, MAX(p.created_at) AS ultima
    FROM pedidos p WHERE $where GROUP BY p.cliente_telefono ORDER BY ultima DESC LIMIT 200");
$st->execute($params);
$clientes = $st->fetchAll(PDO::FETCH_ASSOC);

$detalle = null; $pedidosCli = []; $preferencias = []; $notaCli = '';
if ($sel !== '') {
    $s2 = $cafe->prepare('SELECT id, estado, subtotal, items, created_at, origen FROM pedidos WHERE cliente_telefono = ? ORDER BY id DESC LIMIT 100');
    $s2->execute([$sel]);
    $pedidosCli = $s2->fetchAll(PDO::FETCH_ASSOC);
    foreach ($pedidosCli as $p) {
        if (pedido_estado_normalizar($p['estado']) === 'cancelado') continue;
        foreach ((json_decode($p['items'], true) ?: []) as $it) {
            $n = (string)(isset($it['nombre']) ? $it['nombre'] : '');
            if ($n === '') continue;
            $preferencias[$n] = (isset($preferencias[$n]) ? $preferencias[$n] : 0) + (int)(isset($it['qty']) ? $it['qty'] : 1);
        }
    }
    arsort($preferencias);
    $preferencias = array_slice($preferencias, 0, 5, true);
    $s3 = $cafe->prepare('SELECT nota FROM clientes_notas WHERE telefono = ?');
    $s3->execute([$sel]);
    $notaCli = (string)$s3->fetchColumn();
    $detalle = true;
}
?>
<!DOCTYPE html>
<html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>CRM Mokka Café - Clientes</title>
<link rel="stylesheet" href="style.css?v=20261028-crm2"><link rel="stylesheet" href="unified-theme.css?v=20261101-unified1">
</head>
<body>
<h1>CRM Mokka Café</h1>
<?php crm_nav('clientes.php'); ?>
<h2>Clientes</h2>
<p>Se agrupan por teléfono a partir de los pedidos. La cédula no se muestra aquí.</p>
<form method="get" style="margin:8px 0 14px"><input type="search" name="q" value="<?= e($q) ?>" placeholder="Buscar por nombre o teléfono"> <button type="submit">Buscar</button></form>

<?php if ($detalle): ?>
<div class="mensaje">
    <h3>Historial de <?= e($sel) ?></h3>
    <?php if ($preferencias): ?><p><strong>Lo que más pide:</strong>
        <?php $partes = []; foreach ($preferencias as $n => $c) $partes[] = e($n) . ' (' . (int)$c . ')'; echo implode(', ', $partes); ?></p><?php endif; ?>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="telefono" value="<?= e($sel) ?>">
        <label>Observaciones administrativas</label>
        <textarea name="nota" rows="3" maxlength="1000" style="width:100%"><?= e($notaCli) ?></textarea>
        <button type="submit">Guardar nota</button>
    </form>
    <ul class="items">
    <?php foreach ($pedidosCli as $p): ?>
        <li>#<?= (int)$p['id'] ?> · <?= e($p['created_at']) ?> · <?= e(pedido_estado_etiqueta($p['estado'])) ?> · $<?= number_format((float)$p['subtotal'], 2) ?> · <?= e($p['origen']) ?></li>
    <?php endforeach; ?>
    </ul>
    <p><a href="clientes.php">← Volver a la lista</a></p>
</div>
<?php endif; ?>

<?php if (!$clientes): ?><p>Aún no hay clientes con teléfono registrado.</p><?php endif; ?>
<?php foreach ($clientes as $c): ?>
<div class="mensaje">
    <strong><?= e($c['nombre']) ?></strong><?= (int)$c['pedidos'] >= 3 ? ' · ⭐ recurrente' : '' ?><br>
    📞 <?= e($c['tel']) ?> · <?= (int)$c['pedidos'] ?> pedido(s) · $<?= number_format((float)$c['total'], 2) ?> · última compra <?= e($c['ultima']) ?><br>
    <a href="clientes.php?t=<?= urlencode($c['tel']) ?>">Ver historial y notas</a>
</div>
<?php endforeach; ?>
</body></html>
