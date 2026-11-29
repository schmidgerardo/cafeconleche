<?php
require_once 'database.php';

$error = '';
$exito = '';

// Productos y promos para elegir (los precios los pone el servidor)
$opciones = [];
foreach ($cafe->query("SELECT id, nombre, precio FROM productos WHERE activo = 1 AND consultar_precio = 0 AND precio > 0 ORDER BY categoria_id, id")->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $opciones[] = ['id' => (string)$r['id'], 'nombre' => $r['nombre'], 'precio' => $r['precio']];
}
foreach ($cafe->query("SELECT id, nombre, precio FROM promos WHERE activo = 1")->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $opciones[] = ['id' => 'promo-' . $r['id'], 'nombre' => '🔥 ' . $r['nombre'], 'precio' => $r['precio']];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $items = [];
    $ids = $_POST['item_id'] ?? [];
    foreach ($ids as $i => $id) {
        $items[] = [
            'id'   => $id,
            'qty'  => $_POST['item_qty'][$i] ?? 0,
            'nota' => $_POST['item_nota'][$i] ?? '',
        ];
    }
    $input = [
        'tipo'            => $_POST['tipo'] ?? 'Delivery',
        'cedula'          => $_POST['cedula'] ?? '',
        'nombre'          => $_POST['nombre'] ?? '',
        'telefono'        => $_POST['telefono'] ?? '',
        'direccion'       => $_POST['direccion'] ?? '',
        'metodo_pago'     => $_POST['metodo_pago'] ?? '',
        'referencia_pago' => $_POST['referencia_pago'] ?? '',
        'nota'            => $_POST['nota'] ?? '',
        'items'           => $items,
    ];
    $r = guardarPedido($input, 'crm');
    if ($r['ok']) {
        $exito = 'Orden #' . $r['pedido_id'] . ' guardada · Total $' . number_format($r['subtotal'], 2);
        $_POST = [];
    } else {
        $error = $r['error'];
    }
}

$v = function ($k, $d = '') { return e(isset($_POST[$k]) ? $_POST[$k] : $d); };
$usuario = $_GET['usuario'] ?? '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta http-equiv="Cache-Control" content="no-store">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Nueva orden - CRM Mokka Café</title>
<link rel="stylesheet" href="style.css?v=20261028-crm2">
<link rel="stylesheet" href="unified-theme.css?v=20261101-unified1">
</head>
<body>
<h1>CRM Mokka Café</h1>
<?php crm_nav('order.php'); ?>
<h2>Crear una orden</h2>
<p>Los productos de precio por consultar deben confirmarse con el cliente por WhatsApp antes de registrar la venta. Los pedidos guardados aquí comparten la misma base de datos del chatbot y del sitio web.</p>

<?php if ($error): ?><div class="error"><?= e($error) ?></div><?php endif; ?>
<?php if ($exito): ?><div class="success"><?= e($exito) ?> · <a href="pedidos.php">Ver pedidos</a></div><?php endif; ?>

<form method="POST" class="orden-form">
  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

  <label>Tipo de orden
    <select name="tipo" id="tipo">
      <?php foreach (['Delivery', 'Para llevar', 'Local'] as $t): ?>
        <option value="<?= $t ?>" <?= ($_POST['tipo'] ?? 'Delivery') === $t ? 'selected' : '' ?>><?= $t ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>Cédula <input type="text" name="cedula" required placeholder="V-12345678" value="<?= $v('cedula') ?>"></label>
  <label>Nombre <input type="text" name="nombre" required value="<?= $v('nombre', $usuario) ?>"></label>
  <label>Teléfono <input type="tel" name="telefono" required placeholder="0412-1234567" value="<?= $v('telefono') ?>"></label>
  <label id="fila-direccion">Dirección (solo delivery)
    <input type="text" name="direccion" value="<?= $v('direccion') ?>">
  </label>

  <label>Método de pago
    <select name="metodo_pago" id="metodo_pago" required>
      <?php foreach (metodosPago() as $m): ?>
        <option value="<?= e($m['nombre']) ?>" data-ref="<?= $m['ref'] ? '1' : '0' ?>"
            <?= ($_POST['metodo_pago'] ?? '') === $m['nombre'] ? 'selected' : '' ?>><?= e($m['nombre']) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label id="fila-ref">Referencia de pago
    <input type="text" name="referencia_pago" value="<?= $v('referencia_pago') ?>">
  </label>

  <label>Productos y características</label>
  <p class="tip">Los artículos sin precio definido no aparecen en esta lista. Confirma su importe con el cliente antes de registrarlos como venta.</p>
  <div id="items-container">
    <div class="item-row">
      <select name="item_id[]" required>
        <?php foreach ($opciones as $o): ?>
          <option value="<?= e($o['id']) ?>"><?= e($o['nombre']) ?> — $<?= number_format($o['precio'], 2) ?></option>
        <?php endforeach; ?>
      </select>
      <input type="number" name="item_qty[]" min="1" max="50" value="1" required>
      <input type="text" name="item_nota[]" placeholder="Características (sin cebolla, grande…)">
      <button type="button" class="remove-item">✖</button>
    </div>
  </div>
  <button type="button" id="add-item">Agregar producto</button>

  <label>Nota general (opcional)
    <input type="text" name="nota" value="<?= $v('nota') ?>">
  </label>

  <button type="submit">Guardar orden</button>
</form>

<script src="script.js?v=20261028-crm2"></script>
</body>
</html>
