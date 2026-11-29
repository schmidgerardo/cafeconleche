<?php
require_once 'database.php';

$estados = pedido_estados();
$filtro = (isset($_GET['estado']) && isset($estados[$_GET['estado']])) ? $_GET['estado'] : '';
$q = trim((string)(isset($_GET['q']) ? $_GET['q'] : ''));

// Cambiar estado (con validación de transición, motivo de cancelación e historial)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if ((string)(isset($_POST['accion']) ? $_POST['accion'] : '') === 'pago_verificar') {
        $idp = (int)(isset($_POST['id']) ? $_POST['id'] : 0);
        $up = $cafe->prepare("UPDATE pedidos SET pago_estado = 'verificado' WHERE id = ? AND pago_estado IN ('por_pagar','reportado','en_local','sin_dato')");
        $up->execute([$idp]);
        if ($up->rowCount() > 0) {
            $cafe->prepare('INSERT INTO pedido_estados_historial (pedido_id, estado_anterior, estado_nuevo, motivo, por_usuario) SELECT id, estado, estado, ?, ? FROM pedidos WHERE id = ?')
                 ->execute(['Pago verificado', (string)($_SESSION['admin'] ?? ''), $idp]);
            $_SESSION['crm_flash'] = 'Pago marcado como verificado.';
        } else {
            $_SESSION['crm_flash'] = 'No se pudo marcar el pago.';
        }
        header('Location: pedidos.php' . ($filtro ? '?estado=' . urlencode($filtro) : ''));
        exit;
    }
    $r = pedido_cambiar_estado($cafe, (int)($_POST['id'] ?? 0), (string)($_POST['estado'] ?? ''), (string)($_POST['motivo'] ?? ''), (string)($_SESSION['admin'] ?? ''));
    $_SESSION['crm_flash'] = $r['ok'] ? 'Estado actualizado.' : $r['error'];
    header('Location: pedidos.php' . ($filtro ? '?estado=' . urlencode($filtro) : ''));
    exit;
}
$flash = isset($_SESSION['crm_flash']) ? $_SESSION['crm_flash'] : '';
unset($_SESSION['crm_flash']);

$where = [];
$params = [];
if ($filtro !== '') { $where[] = 'estado = ?'; $params[] = $filtro; }
if ($q !== '') {
    $where[] = '(cliente_nombre LIKE ? OR cliente_telefono LIKE ? OR codigo LIKE ? OR id = ?)';
    $like = '%' . $q . '%';
    $params[] = $like; $params[] = $like; $params[] = $like; $params[] = (int)$q;
}
$sql = 'SELECT * FROM pedidos' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY id DESC LIMIT 200';
$st = $cafe->prepare($sql);
$st->execute($params);
$pedidos = $st->fetchAll(PDO::FETCH_ASSOC);
$ids = [];
foreach ($pedidos as $p) $ids[] = (int)$p['id'];
try {
    $historial = pedido_historial($cafe, $ids);
} catch (Throwable $e) {
    $historial = [];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta http-equiv="Cache-Control" content="no-store">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>CRM Mokka Café - Pedidos</title>
<link rel="stylesheet" href="style.css?v=20261028-crm2">
<link rel="stylesheet" href="unified-theme.css?v=20261101-unified1">
</head>
<body>
<h1>CRM Mokka Café</h1>
<?php crm_nav('pedidos.php'); ?>
<h2>Pedidos</h2>
<?php if ($flash !== ''): ?><div class="mensaje"><?= e($flash) ?></div><?php endif; ?>

<p class="filtros">
    <a href="pedidos.php" class="<?= $filtro === '' ? 'on' : '' ?>">Todos</a>
    <?php foreach ($estados as $clave => $etq): ?>
        <a href="pedidos.php?estado=<?= e($clave) ?>" class="<?= $filtro === $clave ? 'on' : '' ?>"><?= e($etq) ?></a>
    <?php endforeach; ?>
</p>
<form method="get" style="margin:8px 0 14px">
    <?php if ($filtro !== ''): ?><input type="hidden" name="estado" value="<?= e($filtro) ?>"><?php endif; ?>
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Buscar por nombre, teléfono, código o número">
    <button type="submit">Buscar</button>
</form>

<?php if (empty($pedidos)): ?>
    <p>No hay pedidos<?= $filtro ? ' en estado «' . e($estados[$filtro]) . '»' : '' ?>.</p>
<?php endif; ?>

<?php foreach ($pedidos as $p): $items = json_decode($p['items'], true) ?: []; $est = pedido_estado_normalizar($p['estado']); ?>
<div class="mensaje pedido">
    <div class="pedido-head">
        <strong>#<?= (int)$p['id'] ?> · <?= e($p['cliente_nombre']) ?></strong>
        <span class="estado <?= e($est) ?>"><?= e(pedido_estado_etiqueta($est)) ?></span>
    </div>
    <p>🪪 <?= e($p['cedula'] ?: '—') ?> &nbsp; 📞 <?= e($p['cliente_telefono'] ?: '—') ?></p>
    <p>🧾 <?= e($p['tipo_pedido']) ?><?= $p['direccion'] ? ' · 📍 ' . e($p['direccion']) : '' ?></p>
    <p>💳 <?= e($p['metodo_pago'] ?: 'Sin definir') ?><?= $p['referencia_pago'] ? ' · ref. ' . e($p['referencia_pago']) : '' ?></p>
    <?php if (!empty($p['comprobante']) && preg_match('#^uploads/pago_[a-f0-9]+\.(jpg|jpeg|png|webp)$#', $p['comprobante']) && is_file(__DIR__ . '/../' . $p['comprobante'])): ?>
        <p><a href="../<?= e($p['comprobante']) ?>" target="_blank" rel="noopener">Captura del pago</a><br><img src="../<?= e($p['comprobante']) ?>" alt="Captura del pago de la orden #<?= (int)$p['id'] ?>" style="max-width:220px;border-radius:12px;margin-top:6px"></p>
    <?php endif; ?>
    <?php
        $etqPago = ['por_pagar' => 'Por pagar', 'reportado' => 'Pago reportado', 'verificado' => 'Pago verificado', 'en_local' => 'Paga en el local', 'sin_dato' => 'Sin dato'];
        $pe = isset($p['pago_estado']) ? (string)$p['pago_estado'] : '';
    ?>
    <p>💰 <strong><?= e(isset($etqPago[$pe]) ? $etqPago[$pe] : '—') ?></strong>
        <?php if (!empty($p['monto_pagar_centavos'])): ?> · A pagar: <?= e($p['moneda_pago'] === 'Bs' ? 'Bs. ' : ($p['moneda_pago'] === 'USDT' ? '' : '$')) ?><?= number_format((int)$p['monto_pagar_centavos'] / 100, 2, ',', '.') ?><?= $p['moneda_pago'] === 'USDT' ? ' USDT' : '' ?><?php endif; ?>
        <?php if (in_array($pe, ['por_pagar', 'reportado', 'en_local', 'sin_dato'], true) && pedido_estado_normalizar($p['estado']) !== 'cancelado'): ?>
        <form method="POST" action="pedidos.php<?= $filtro ? '?estado=' . e($filtro) : '' ?>" style="display:inline">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="accion" value="pago_verificar">
            <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
            <button type="submit">Marcar pago verificado</button>
        </form>
        <?php endif; ?>
    </p>
    <ul class="items">
    <?php foreach ($items as $it): ?>
        <li><?= (int)(isset($it['qty']) ? $it['qty'] : 1) ?>x <?= e(isset($it['nombre']) ? $it['nombre'] : '') ?>
            <?php if (!empty($it['nota'])): ?><br><em>↳ <?= e($it['nota']) ?></em><?php endif; ?></li>
    <?php endforeach; ?>
    </ul>
    <?php if (!empty($p['nota'])): ?><p>📝 <?= e($p['nota']) ?></p><?php endif; ?>
    <?php if ($est === 'cancelado' && !empty($p['motivo_cancelacion'])): ?><p>🚫 Motivo: <?= e($p['motivo_cancelacion']) ?></p><?php endif; ?>
    <p><strong>Total: $<?= number_format((float)$p['subtotal'], 2) ?></strong>
       <?= (float)$p['total_bs'] > 0 ? ' · Bs. ' . number_format((float)$p['total_bs'], 2, ',', '.') : '' ?></p>
    <p class="meta"><?= e(isset($p['origen']) ? $p['origen'] : 'web') ?> · <?= e($p['created_at']) ?></p>

    <?php $sigs = pedido_siguientes($est); if ($sigs): ?>
    <div class="estado-form">
        <?php foreach ($sigs as $sig): $esCanc = ($sig === 'cancelado'); ?>
        <form method="POST" action="pedidos.php<?= $filtro ? '?estado=' . e($filtro) : '' ?>" style="display:inline"<?= $esCanc ? ' onsubmit="var m=prompt(\'Motivo de la cancelación:\');if(!m){return false;}this.motivo.value=m;return true;"' : '' ?>>
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
            <input type="hidden" name="estado" value="<?= e($sig) ?>">
            <input type="hidden" name="motivo" value="">
            <button type="submit"><?= e(pedido_estado_etiqueta($sig)) ?></button>
        </form>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if (!empty($historial[(int)$p['id']])): ?>
    <details style="margin-top:8px"><summary>Historial de estados</summary>
        <ul class="items">
        <?php foreach ($historial[(int)$p['id']] as $h): ?>
            <li><?= e($h['creado_en']) ?> · <?= e(pedido_estado_etiqueta($h['estado_nuevo'])) ?><?= $h['por_usuario'] !== '' ? ' · ' . e($h['por_usuario']) : '' ?><?= $h['motivo'] !== '' ? ' — ' . e($h['motivo']) : '' ?></li>
        <?php endforeach; ?>
        </ul>
    </details>
    <?php endif; ?>
</div>
<?php endforeach; ?>

</body>
</html>
