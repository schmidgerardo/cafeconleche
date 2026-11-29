<?php
require_once 'database.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) {
        $controla = !empty($_POST['controla_stock']) ? 1 : 0;
        $stock = max(0, min(100000, (int)($_POST['stock'] ?? 0)));
        $minimo = max(0, min(100000, (int)($_POST['stock_minimo'] ?? 0)));
        $cafe->prepare('UPDATE productos SET controla_stock = ?, stock = ?, stock_minimo = ? WHERE id = ?')->execute([$controla, $stock, $minimo, $id]);
    }
    header('Location: inventario.php');
    exit;
}

$productos = $cafe->query('SELECT p.id, p.nombre, p.activo, p.controla_stock, p.stock, p.stock_minimo, c.nombre AS categoria
    FROM productos p JOIN categorias c ON c.id = p.categoria_id ORDER BY c.orden, p.nombre')->fetchAll(PDO::FETCH_ASSOC);
$bajos = 0;
foreach ($productos as $p) { if ((int)$p['controla_stock'] === 1 && (int)$p['activo'] === 1 && (int)$p['stock'] <= (int)$p['stock_minimo']) $bajos++; }
?>
<!DOCTYPE html>
<html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>CRM Mokka Café - Inventario</title>
<link rel="stylesheet" href="style.css?v=20261028-crm2"><link rel="stylesheet" href="unified-theme.css?v=20261101-unified1">
</head>
<body>
<h1>CRM Mokka Café</h1>
<?php crm_nav('inventario.php'); ?>
<h2>Inventario</h2>
<p>Activa «Controlar» solo en los productos que quieras limitar por existencia. Si no hay existencia suficiente, el pedido se rechaza y al cancelar un pedido el stock se repone.</p>
<?php if ($bajos > 0): ?><div class="mensaje">⚠️ <strong><?= (int)$bajos ?></strong> producto(s) con existencia igual o menor al mínimo.</div><?php endif; ?>
<?php foreach ($productos as $p): $bajo = ((int)$p['controla_stock'] === 1 && (int)$p['stock'] <= (int)$p['stock_minimo']); ?>
<form method="post" class="mensaje" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center<?= $bajo ? ';border:2px solid #c0392b' : '' ?>">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
    <strong style="flex:1 1 200px"><?= e($p['nombre']) ?> <small>(<?= e($p['categoria']) ?><?= (int)$p['activo'] ? '' : ' · inactivo' ?>)</small></strong>
    <label><input type="checkbox" name="controla_stock" value="1" <?= (int)$p['controla_stock'] ? 'checked' : '' ?>> Controlar</label>
    <label>Stock <input type="number" name="stock" min="0" max="100000" value="<?= (int)$p['stock'] ?>" style="width:90px"></label>
    <label>Mínimo <input type="number" name="stock_minimo" min="0" max="100000" value="<?= (int)$p['stock_minimo'] ?>" style="width:90px"></label>
    <button type="submit">Guardar</button>
    <?php if ($bajo): ?><span>⚠️ <?= (int)$p['stock'] <= 0 ? 'Agotado' : 'Bajo' ?></span><?php endif; ?>
</form>
<?php endforeach; ?>
</body></html>
