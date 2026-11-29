<?php
// actualizar_menu.php - Reemplaza categorías, productos y promos por el menú real (menu_real.json)
// Úsalo UNA vez si ya tenías una base de datos con el menú de ejemplo.
// Los pedidos ya guardados NO se tocan. Solo accesible con la sesión del admin.
require_once __DIR__ . '/lib/seguridad.php';
iniciar_sesion_segura();
require_once __DIR__ . '/config.php';
if (empty($_SESSION['admin'])) { header('Location: admin.php'); exit; }

$hecho = false; $error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_menu'] ?? '', $_POST['csrf'] ?? '')) { http_response_code(403); exit('Petición no válida'); }
    try { cargarMenuReal(getDB(), true); $hecho = true; }
    catch (Throwable $e) { $error = $e->getMessage(); }
}
$_SESSION['csrf_menu'] = bin2hex(random_bytes(16));
?>
<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Actualizar menú</title>
<style>body{font-family:Arial,sans-serif;max-width:560px;margin:40px auto;padding:0 16px;color:#222}button{background:#0d5a54;color:#fff;border:0;padding:12px 20px;border-radius:8px;font-size:15px;cursor:pointer}.ok{background:#d4f5df;padding:12px;border-radius:8px}.err{background:#fde0dd;padding:12px;border-radius:8px}</style></head><body>
<h2>Cargar el menú real de Mokka Café</h2>
<?php if ($hecho): ?><p class="ok">✅ Menú actualizado. <a href="index.php">Ver la página</a> · <a href="admin.php">Volver al admin</a></p>
<?php else: ?>
<?php if ($error): ?><p class="err"><?= htmlspecialchars($error) ?></p><?php endif; ?>
<p>Esto <strong>reemplaza</strong> las categorías, productos y promos actuales por los de <code>menu_real.json</code> (44 productos y la promo 2 cafés + 1 torta; el panettone consulta su precio por WhatsApp), y actualiza dirección, horario, WhatsApp e Instagram. Tus pedidos y usuarios admin no se tocan.</p>
<form method="post"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf_menu']) ?>"><button type="submit">Reemplazar menú</button></form>
<?php endif; ?></body></html>
