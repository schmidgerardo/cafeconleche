<?php
require_once 'database.php';

$mensajes = $db->query("SELECT * FROM mensajes ORDER BY fecha DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
$ultimosPedidos = $db->query("SELECT id, cliente_nombre, cliente_telefono, items, subtotal, total_bs, tipo_pedido, estado, origen, created_at FROM pedidos ORDER BY id DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
$stats = ['total' => 0, 'pendiente' => 0, 'aceptado' => 0, 'en_preparacion' => 0, 'listo' => 0, 'entregado' => 0, 'cancelado' => 0, 'chatbot' => 0];
foreach ($db->query("SELECT estado, origen, COUNT(*) AS cantidad FROM pedidos GROUP BY estado, origen")->fetchAll(PDO::FETCH_ASSOC) as $fila) {
    $n = (int)$fila['cantidad'];
    $stats['total'] += $n;
    if (isset($stats[$fila['estado']])) $stats[$fila['estado']] += $n;
    if ($fila['origen'] === 'chatbot') $stats['chatbot'] += $n;
}
$desdeHoy = mokka_inicio_dia_db($db);
$stV = $db->prepare("SELECT COALESCE(SUM(subtotal),0) FROM pedidos WHERE created_at >= ? AND estado <> 'cancelado'");
$stV->execute([$desdeHoy]);
$ventasHoy = (float)$stV->fetchColumn();
$stP = $db->prepare("SELECT COUNT(*) FROM pedidos WHERE created_at >= ?");
$stP->execute([$desdeHoy]);
$pedidosHoy = (int)$stP->fetchColumn();
$topProductos = [];
foreach ($db->query("SELECT items FROM pedidos WHERE created_at >= (NOW() - INTERVAL 30 DAY) AND estado <> 'cancelado'")->fetchAll(PDO::FETCH_ASSOC) as $f) {
    foreach ((json_decode($f['items'], true) ?: []) as $it) {
        $nom = (string)(isset($it['nombre']) ? $it['nombre'] : '');
        if ($nom === '') continue;
        $topProductos[$nom] = (isset($topProductos[$nom]) ? $topProductos[$nom] : 0) + (int)(isset($it['qty']) ? $it['qty'] : 1);
    }
}
arsort($topProductos);
$topProductos = array_slice($topProductos, 0, 5, true);
$stockBajo = (int)$db->query("SELECT COUNT(*) FROM productos WHERE controla_stock = 1 AND activo = 1 AND stock <= stock_minimo")->fetchColumn();
$credInstagram = credenciales();
$instagramListo = function_exists('curl_init') && !empty($credInstagram['ig_user_id']) && !empty($credInstagram['access_token']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta http-equiv="Cache-Control" content="no-store">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>CRM Mokka Café - Resumen</title>
<link rel="stylesheet" href="style.css?v=20261028-crm2">
<style>
.crm-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin:14px 0 22px}
.crm-stats>div{display:flex;flex-direction:column;gap:6px;padding:14px;background:#fffefa;border:1px solid #e5d6ab;border-radius:12px}
.crm-stats span{font-size:12px;color:#74684f}.crm-stats strong{font-size:26px;color:#8a671b}
.crm-section-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:20px 0 10px}.crm-section-head h2{margin:0}
.crm-empty,.crm-notice{display:flex;flex-direction:column;gap:5px;padding:16px;background:#fff8e7;border:1px solid #e7d5a0;border-radius:10px;color:#65542b;margin:10px 0 18px;font-size:14px}
.crm-empty span,.crm-notice span{font-size:13px;line-height:1.5}
@media(max-width:620px){.crm-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.crm-section-head{align-items:flex-start;flex-direction:column}}
</style>
<link rel="stylesheet" href="unified-theme.css?v=20261101-unified1">
</head>
<body>
<h1>CRM Mokka Café</h1>
<?php crm_nav('index.php'); ?>
<h2>Resumen de ventas y atención</h2>
<p>Los pedidos que los clientes completan en el chatbot de la web se guardan en <strong>Pedidos web/chatbot</strong>. No aparecen como mensajes de Instagram.</p>
<div class="crm-stats">
  <div><span>Ventas de hoy</span><strong>$<?= number_format($ventasHoy, 2) ?></strong></div>
  <div><span>Pedidos de hoy</span><strong><?= (int)$pedidosHoy ?></strong></div>
  <div><span>Pendientes</span><strong><?= (int)$stats['pendiente'] ?></strong></div>
  <div><span>En preparación</span><strong><?= (int)$stats['aceptado'] + (int)$stats['en_preparacion'] ?></strong></div>
  <div><span>Listos</span><strong><?= (int)$stats['listo'] ?></strong></div>
  <div><span>Entregados</span><strong><?= (int)$stats['entregado'] ?></strong></div>
  <div><span>Desde chatbot</span><strong><?= (int)$stats['chatbot'] ?></strong></div>
  <div><span>Stock bajo</span><strong><?= (int)$stockBajo ?></strong></div>
</div>
<?php if ($topProductos): ?>
<div class="crm-section-head"><h2>Más vendidos (30 días)</h2></div>
<ol><?php foreach ($topProductos as $nom => $cant): ?><li><?= e($nom) ?> — <?= (int)$cant ?></li><?php endforeach; ?></ol>
<?php endif; ?>
<div class="crm-section-head"><h2>Pedidos recientes</h2><a href="pedidos.php">Ver todos los pedidos →</a></div>
<?php if (empty($ultimosPedidos)): ?>
  <div class="crm-empty"><strong>Aún no hay pedidos.</strong><span>Cuando un cliente confirme una orden desde el chatbot, aparecerá aquí y en Pedidos web/chatbot.</span></div>
<?php else: ?>
  <?php foreach ($ultimosPedidos as $p): $itemsPedido = json_decode($p['items'], true) ?: []; ?>
    <div class="mensaje pedido">
      <div class="pedido-head"><strong>#<?= (int)$p['id'] ?> · <?= e($p['cliente_nombre'] ?: 'Cliente sin nombre') ?></strong><span class="estado <?= e($p['estado']) ?>"><?= e($p['estado']) ?></span></div>
      <p>📞 <?= e($p['cliente_telefono'] ?: 'Sin teléfono') ?> · <?= e($p['tipo_pedido']) ?></p>
      <p>🛍️ <?= e(implode(', ', array_map(function ($it) { return (int)($it['qty'] ?? 1) . '× ' . ($it['nombre'] ?? 'Producto'); }, $itemsPedido))) ?></p>
      <p><strong>Total: $<?= number_format((float)$p['subtotal'], 2) ?></strong><?= (float)$p['total_bs'] > 0 ? ' · Bs. ' . number_format((float)$p['total_bs'], 2, ',', '.') : '' ?></p>
      <p class="meta">Origen: <?= e($p['origen'] ?? 'web') ?> · <?= e($p['created_at']) ?></p>
    </div>
  <?php endforeach; ?>
<?php endif; ?>
<div class="crm-section-head"><h2>Bandeja de Instagram</h2><?php if ($instagramListo): ?><a href="fetch_instagram.php" class="link-ok">Actualizar mensajes</a><?php endif; ?></div>
<?php if (!$instagramListo): ?>
  <div class="crm-notice"><strong>Instagram aún no está conectado.</strong><span>Para importar y responder mensajes directos se requieren un Instagram profesional, permisos de Meta, un token válido y cURL. Esto es independiente del chatbot de pedidos.</span></div>
<?php endif; ?>

<?php if (empty($mensajes)): ?>
<p>No hay mensajes de Instagram cargados.</p>
<?php else: ?>
    <?php foreach ($mensajes as $msg): ?>
    <div class="mensaje">
        <p><strong>Usuario ID: </strong><?= e($msg['usuario']) ?></p>
        <p><strong>Fecha: </strong><?= e($msg['fecha']) ?></p>
        <p><strong>Mensaje:</strong><br><?= nl2br(e($msg['mensaje'])) ?></p>
        <p><strong>Respuesta:</strong><br><?= nl2br(e($msg['respuesta'] ?? '')) ?></p>

        <form action="enviar_respuesta.php" method="POST" class="respuesta-form">
            <textarea name="respuesta" required placeholder="Escribe tu respuesta aquí"><?= e($msg['respuesta'] ?? '') ?></textarea>
            <input type="hidden" name="mensaje_id" value="<?= (int)$msg['id'] ?>">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <button type="submit">Enviar respuesta</button>
            <a class="btn-link" href="order.php?usuario=<?= urlencode($msg['usuario']) ?>">➕ Crear orden para este usuario</a>
        </form>
    </div>
    <?php endforeach; ?>
<?php endif; ?>

</body>
</html>
