<?php
// CRM para InfinityFree: reutiliza la conexión MySQL del sitio Mokka Café.
// No necesita SQLite ni una segunda base de datos.
require_once dirname(__DIR__) . '/lib/seguridad.php';
iniciar_sesion_segura();
if (empty($_SESSION['admin'])) {
    header('Location: ../admin.php');
    exit;
}
$crmSoloLectura = !empty($_SESSION['debe_cambiar']);
if ($crmSoloLectura && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Location: ../admin.php#seguridad');
    exit;
}
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/lib/estados.php';
$cafe = getDB();
$db = $cafe; // Compatibilidad con las páginas CRM que usan la variable $db.

// ---------- Utilidades de las páginas del CRM ----------
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function csrf_token() {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_check() {
    $t = $_POST['csrf'] ?? '';
    if (!is_string($t) || !hash_equals($_SESSION['csrf'] ?? '', $t)) {
        http_response_code(403);
        die('Sesión expirada o petición no válida. Recarga la página.');
    }
}

function crm_nav($activa) {
    global $crmSoloLectura;
    $links = ['index.php' => '📊 Resumen CRM', 'pedidos.php' => '🧾 Pedidos', 'conversaciones.php' => '💬 Conversaciones', 'clientes.php' => '👥 Clientes', 'inventario.php' => '📦 Inventario', 'faq.php' => '❓ Respuestas IA', 'order.php' => '➕ Nueva orden', '../admin.php' => '⚙️ Admin café'];
    if (!empty($crmSoloLectura)) {
        echo '<div class="mensaje">Puedes ver los pedidos. Para modificarlos, primero cambia la contraseña en el admin.</div>';
    }
    echo '<nav class="nav">';
    foreach ($links as $href => $txt) {
        echo '<a href="' . $href . '"' . ($href === $activa ? ' class="on"' : '') . '>' . $txt . '</a>';
    }
    echo '</nav>';
}

// Credenciales de Meta/Instagram (archivo aparte, fuera del código)
function credenciales() {
    $f = __DIR__ . '/credenciales.php';
    $c = is_file($f) ? include $f : [];
    return is_array($c) ? $c : [];
}
