<?php
// Diagnóstico protegido para confirmar que Mokka Café funciona en InfinityFree.
require_once __DIR__ . '/lib/seguridad.php';
iniciar_sesion_segura();
if (empty($_SESSION['admin'])) { header('Location: admin.php'); exit; }
require_once __DIR__ . '/config.php';
$db = getDB();

$checks = [];
$checks[] = ['PHP en ejecución', PHP_VERSION, version_compare(PHP_VERSION, '7.2.0', '>=')];
$checks[] = ['PDO MySQL', in_array('mysql', PDO::getAvailableDrivers(), true) ? 'Disponible' : 'No disponible', in_array('mysql', PDO::getAvailableDrivers(), true)];
$mysqlVersion = (string)$db->query('SELECT VERSION()')->fetchColumn();
$checks[] = ['Conexión MySQL', $mysqlVersion, true];
foreach (['categorias', 'productos', 'promos', 'pedidos', 'config', 'admin', 'tasas', 'mensajes'] as $table) {
    $count = (int)$db->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
    $checks[] = ['Tabla ' . $table, $count . ' registro(s)', true];
}
$productCount = (int)$db->query('SELECT COUNT(*) FROM productos')->fetchColumn();
$checks[] = ['Menú de productos', $productCount . ' producto(s); esperado inicial: 44', $productCount >= 44];
$panettone = $db->query("SELECT nombre, precio, consultar_precio, imagen FROM productos WHERE nombre LIKE '%Panettone%' LIMIT 1")->fetch();
$panettoneOk = $panettone && (int)$panettone['consultar_precio'] === 1 && (float)$panettone['precio'] <= 0 && is_file(__DIR__ . '/' . $panettone['imagen']);
$checks[] = ['Panettone', $panettone ? ($panettone['nombre'] . ' · ' . ((int)$panettone['consultar_precio'] ? 'precio por consultar' : 'precio fijo') . ' · imagen ' . (is_file(__DIR__ . '/' . $panettone['imagen']) ? 'encontrada' : 'no encontrada')) : 'No encontrado', (bool)$panettoneOk];
$menuJson = json_decode((string)file_get_contents(__DIR__ . '/menu_real.json'), true);
$checks[] = ['menu_real.json', is_array($menuJson) ? 'JSON válido' : 'JSON inválido', is_array($menuJson)];
$checks[] = ['Favicon transparente', is_file(__DIR__ . '/assets/img/favicon.png') ? 'Archivo presente' : 'No encontrado', is_file(__DIR__ . '/assets/img/favicon.png')];
$okCount = count(array_filter($checks, function ($c) { return $c[2]; }));
?><!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Verificación InfinityFree · Mokka Café</title>
<style>body{font:15px/1.5 Arial,sans-serif;max-width:850px;margin:32px auto;padding:0 16px;color:#29231b;background:#fffdf8}h1{color:#a47b26}table{width:100%;border-collapse:collapse;background:white}td,th{text-align:left;padding:10px;border-bottom:1px solid #eee5d3}th{background:#f7f0df}.ok{color:#176b44;font-weight:bold}.bad{color:#a13b32;font-weight:bold}.note{background:#fbf4e2;padding:14px;border-radius:8px}a{color:#8b671b}</style></head><body>
<h1>Verificación de Mokka Café</h1>
<p>Diagnóstico tras iniciar sesión en el panel de administración. No modifica pedidos ni precios.</p>
<p class="note"><strong>Resultado:</strong> <?= $okCount ?> de <?= count($checks) ?> comprobaciones correctas.</p>
<table><thead><tr><th>Comprobación</th><th>Resultado</th><th>Estado</th></tr></thead><tbody>
<?php foreach ($checks as $c): ?><tr><td><?= htmlspecialchars($c[0], ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars((string)$c[1], ENT_QUOTES, 'UTF-8') ?></td><td class="<?= $c[2] ? 'ok' : 'bad' ?>"><?= $c[2] ? 'OK' : 'REVISAR' ?></td></tr><?php endforeach; ?>
</tbody></table><p><a href="admin.php">Volver al panel</a> · <a href="index.php">Ver la web</a></p></body></html>
