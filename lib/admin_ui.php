<?php
// lib/admin_ui.php · Base común de las pantallas de administración (sesión, CSRF y estilo).
// Exige la sesión del admin que inicia admin.php. Las páginas que la usan llaman a admin_inicio().

function admin_inicio() {
    iniciar_sesion_segura();
    if (empty($_SESSION['admin'])) { header('Location: admin.php'); exit; }
    if (!empty($_SESSION['debe_cambiar'])) { header('Location: admin.php'); exit; }
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    $tok = $_SESSION['csrf'];
    // Inyecta el token CSRF en todos los formularios POST de la página
    ob_start(function ($html) use ($tok) {
        return preg_replace('/(<form\b[^>]*\bmethod=["\']post["\'][^>]*>)/i', '$1<input type="hidden" name="csrf" value="' . $tok . '">', $html);
    });
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $t = isset($_POST['csrf']) && is_string($_POST['csrf']) ? $_POST['csrf'] : '';
        if (!hash_equals($tok, $t)) {
            http_response_code(403);
            exit('Sesión expirada o solicitud no válida. Vuelve a cargar la página.');
        }
    }
    return $tok;
}

function admin_cabecera($titulo, $csrf) {
    echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<meta name="csrf" content="' . htmlspecialchars($csrf) . '"><title>' . htmlspecialchars($titulo) . ' · Admin Mokka</title>'
       . '<style>'
       . '*{box-sizing:border-box}body{font-family:system-ui,-apple-system,BlinkMacSystemFont,"SF Pro Text","SF Pro Display","Segoe UI",sans-serif;background:#0f0a08;color:#f5f0ea;margin:0;padding:16px;max-width:880px;margin:0 auto}'
       . 'a{color:#e0b872}h1{font-size:22px;margin:0 0 4px}h2{font-size:17px;margin:22px 0 8px}h3{font-size:15px;margin:0 0 6px}'
       . '.card{background:#1e1614;border:1px solid rgba(212,163,115,.2);border-radius:12px;padding:14px;margin-bottom:12px}'
       . 'label{display:block;font-size:12px;color:#a89587;margin:8px 0 3px}'
       . 'input,textarea,select{width:100%;padding:9px 11px;background:#2a1f1a;border:1px solid rgba(212,163,115,.25);border-radius:8px;color:#f5f0ea;font:inherit;font-size:14px}'
       . 'input[type=checkbox]{width:auto}textarea{min-height:64px;resize:vertical}'
       . 'button,.btn{background:linear-gradient(135deg,#d4a373,#e0b872);color:#1a0f0a;border:0;border-radius:8px;padding:9px 16px;font-weight:600;cursor:pointer;font:inherit;font-weight:600;text-decoration:none;display:inline-block}'
       . 'button.sec{background:transparent;border:1px solid #a89587;color:#f5f0ea}button.del{background:#e74c3c;color:#fff}'
       . '.row{display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end}.row>*{flex:1;min-width:120px}.row .fit{flex:0 0 auto;min-width:0}'
       . '.msg{padding:10px 12px;border-radius:8px;margin:10px 0}.msg.ok{background:#12351f;color:#8be0a8}.msg.error{background:#3d1612;color:#ff9a8d}'
       . '.hint{font-size:12px;color:#a89587;margin:4px 0}.tag{font-size:11px;background:#2a1f1a;border-radius:10px;padding:2px 8px;color:#e0b872}'
       . '</style><link rel="stylesheet" href="assets/css/admin-theme.css?v=' . (int)@filemtime(__DIR__ . '/../assets/css/admin-theme.css') . '">'
       . '<link rel="stylesheet" href="assets/css/admin-panel.css?v=20261111-panel1"></head><body class="adm-app"><div class="adm-main" style="max-width:880px;margin:0 auto"><div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">'
       . '<h1> ' . htmlspecialchars($titulo) . '</h1><a href="admin.php">← Volver al admin</a></div>';
}

function admin_msg($msg, $tipo = 'ok') {
    if ($msg !== '') echo '<div class="msg ' . ($tipo === 'error' ? 'error' : 'ok') . '">' . htmlspecialchars($msg) . '</div>';
}

function admin_pie() { echo '</div></body></html>'; }
