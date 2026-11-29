<?php
require_once 'config.php';
require_once __DIR__ . '/lib/seguridad.php';
require_once __DIR__ . '/lib/csrf.php';
require_once __DIR__ . '/lib/estados.php';
iniciar_sesion_segura();
admin_csrf_inyectar();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !admin_csrf_ok()) {
    http_response_code(403);
    die('Sesión expirada o petición no válida. Recarga la página e inténtalo de nuevo.');
}

// Alta del primer administrador (solo si la tabla está vacía y existe setup_key en config.local.php)
$sinAdmin = false;
try {
    $sinAdmin = ((int)getDB()->query('SELECT COUNT(*) FROM admin')->fetchColumn() === 0);
} catch (Throwable $e) {
    $sinAdmin = false;
}
if ($sinAdmin && isset($_POST['crear_admin'])) {
    $cfgLocal = mokkaLocalConfig();
    $claveSetup = (string)($cfgLocal['setup_key'] ?? '');
    $usuarioNuevo = trim((string)($_POST['usuario'] ?? ''));
    $claveNueva = (string)($_POST['password'] ?? '');
    if ($claveSetup === '' || strpos($claveSetup, 'REEMPLAZA_') === 0) {
        $error = 'Define "setup_key" en config.local.php (una frase larga y privada) y vuelve a intentarlo.';
    } elseif (!hash_equals($claveSetup, (string)($_POST['clave_instalacion'] ?? ''))) {
        $error = 'La clave de instalación no es correcta.';
    } elseif (!preg_match('/^[A-Za-z0-9_.-]{3,40}$/', $usuarioNuevo)) {
        $error = 'El usuario debe tener entre 3 y 40 caracteres (letras, números, punto, guion).';
    } elseif (strlen($claveNueva) < 12 || $claveNueva !== (string)($_POST['password2'] ?? '')) {
        $error = 'La contraseña debe tener al menos 12 caracteres y coincidir con la confirmación.';
    } else {
        getDB()->prepare('INSERT INTO admin (usuario, password, debe_cambiar) VALUES (?, ?, 0)')
            ->execute([$usuarioNuevo, password_hash($claveNueva, PASSWORD_DEFAULT)]);
        $sinAdmin = false;
        $aviso = 'Administrador creado. Ya puedes iniciar sesión.';
    }
}

// Login (con límite de intentos por IP y por usuario)
if (isset($_POST['login']) && !$sinAdmin) {
    $db = getDB();
    $usuarioIntento = (string)($_POST['usuario'] ?? '');
    if (!permitir_intento($db, 'login', hash_clave($db, ip_cliente()), 8, 900)
        || !permitir_intento($db, 'loginu', hash_clave($db, strtolower($usuarioIntento)), 10, 900)) {
        $error = 'Demasiados intentos. Espera unos 15 minutos e inténtalo de nuevo.';
    } else {
        $stmt = $db->prepare("SELECT * FROM admin WHERE usuario = ?");
        $stmt->execute([$usuarioIntento]);
        $a = $stmt->fetch();
        if ($a && password_verify((string)($_POST['password'] ?? ''), $a['password'])) {
            session_regenerate_id(true);
            $_SESSION['admin'] = $a['usuario'];
            $_SESSION['debe_cambiar'] = !empty($a['debe_cambiar']) ? 1 : 0;
            if (!empty($a['debe_cambiar'])) {
                $_SESSION['admin_msg'] = 'Debes cambiar tu contraseña ahora: hasta entonces el resto de acciones está bloqueado.';
                $_SESSION['admin_msg_tipo'] = 'error';
            }
        } else {
            $error = 'Credenciales incorrectas';
        }
    }
}
if (isset($_GET['logout'])) { session_destroy(); header('Location: admin.php'); exit; }
$logged = $_SESSION['admin'] ?? false;

// Guardar cambios
if ($logged && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $db = getDB();
    $a = $_POST['action'];
    if (!empty($_SESSION['debe_cambiar']) && $a !== 'change_password') {
        $_SESSION['admin_msg'] = 'Primero cambia tu contraseña.';
        $_SESSION['admin_msg_tipo'] = 'error';
        header('Location: admin.php');
        exit;
    }
    $msg = '';
    $msgTipo = 'ok';

    if ($a === 'config') {
        if (!isset($_POST['cfg']) || !is_array($_POST['cfg'])) $_POST['cfg'] = array();
        $_POST['cfg']['horario'] = mokka_horario_texto();
        foreach ($_POST['cfg'] as $k => $v) setConfig($k, $v);
        $msg = 'Configuración guardada';
    }

    if ($a === 'change_password') {
        $usuarioSesion = is_string($_SESSION['admin']) ? $_SESSION['admin'] : 'admin';
        $stAdmin = $db->prepare('SELECT id, password FROM admin WHERE usuario = ? LIMIT 1');
        $stAdmin->execute([$usuarioSesion]);
        $adminActual = $stAdmin->fetch();
        $claveActual = (string)($_POST['clave_actual'] ?? '');
        $claveNueva = (string)($_POST['clave_nueva'] ?? '');
        $claveConfirmar = (string)($_POST['clave_confirmar'] ?? '');
        if (!$adminActual || !password_verify($claveActual, $adminActual['password'])) {
            $msg = 'La contraseña actual no es correcta.';
            $msgTipo = 'error';
        } elseif (strlen($claveNueva) < 12) {
            $msg = 'La nueva contraseña debe tener al menos 12 caracteres.';
            $msgTipo = 'error';
        } elseif ($claveNueva !== $claveConfirmar) {
            $msg = 'La confirmación no coincide con la nueva contraseña.';
            $msgTipo = 'error';
        } else {
            $hashNuevo = password_hash($claveNueva, PASSWORD_DEFAULT);
            $db->prepare('UPDATE admin SET password = ? WHERE id = ?')->execute([$hashNuevo, $adminActual['id']]);
            $db->prepare('UPDATE admin SET debe_cambiar = 0 WHERE id = ?')->execute([$adminActual['id']]);
            unset($_SESSION['debe_cambiar']);
            $msg = 'Contraseña actualizada correctamente.';
        }
    }

    if ($a === 'add_producto' || $a === 'edit_producto') {
        // Procesar imagen subida
        $imagenUrl = $_POST['imagen'] ?? '';
        if (!empty($_FILES['imagen_file']['name'])) {
            $uploadDir = __DIR__ . '/uploads/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
            $ext = strtolower(pathinfo($_FILES['imagen_file']['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg','jpeg','png','gif','webp'];
            if (in_array($ext, $allowed) && $_FILES['imagen_file']['size'] < 5*1024*1024) {
                $filename = uniqid('img_') . '.' . $ext;
                if (move_uploaded_file($_FILES['imagen_file']['tmp_name'], $uploadDir . $filename)) {
                    $imagenUrl = 'uploads/' . $filename;
                }
            } else {
                $msg = 'Imagen inválida (usa JPG, PNG, GIF o WebP, max 5MB)';
                $msgTipo = 'error';
            }
        }

        if ($a === 'add_producto') {
            $stmt = $db->prepare("INSERT INTO productos (categoria_id, nombre, descripcion, ingredientes, precio, imagen, destacado, consultar_precio, activo) VALUES (?,?,?,?,?,?,?,?,?)");
            $stmt->execute([
                $_POST['categoria_id'], $_POST['nombre'], $_POST['descripcion'],
                $_POST['ingredientes'], $_POST['precio'], $imagenUrl,
                isset($_POST['destacado']) ? 1 : 0,
                isset($_POST['consultar_precio']) ? 1 : 0,
                isset($_POST['activo']) ? 1 : 0
            ]);
            $msg = 'Producto añadido';
        } else {
            $stmt = $db->prepare("UPDATE productos SET nombre=?, descripcion=?, ingredientes=?, precio=?, imagen=?, destacado=?, activo=?, consultar_precio=? WHERE id=?");
            $stmt->execute([
                $_POST['nombre'], $_POST['descripcion'], $_POST['ingredientes'],
                $_POST['precio'], $imagenUrl,
                isset($_POST['destacado']) ? 1 : 0,
                isset($_POST['activo']) ? 1 : 0,
                isset($_POST['consultar_precio']) ? 1 : 0,
                $_POST['id']
            ]);
            $msg = 'Producto actualizado';
        }
    }

    if ($a === 'del_producto') {
        $db->prepare("DELETE FROM productos WHERE id=?")->execute([$_POST['id']]);
        $msg = 'Producto eliminado';
    }

    if ($a === 'add_promo') {
        $imagenUrl = $_POST['imagen'] ?? '';
        if (!empty($_FILES['imagen_file']['name'])) {
            $uploadDir = __DIR__ . '/uploads/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
            $ext = strtolower(pathinfo($_FILES['imagen_file']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg','jpeg','png','gif','webp']) && $_FILES['imagen_file']['size'] < 5*1024*1024) {
                $filename = uniqid('promo_') . '.' . $ext;
                if (move_uploaded_file($_FILES['imagen_file']['tmp_name'], $uploadDir . $filename)) {
                    $imagenUrl = 'uploads/' . $filename;
                }
            } else {
                $msg = 'Imagen inválida';
                $msgTipo = 'error';
            }
        }
        $stmt = $db->prepare("INSERT INTO promos (nombre, descripcion, precio, precio_original, imagen) VALUES (?,?,?,?,?)");
        $stmt->execute([$_POST['nombre'], $_POST['descripcion'], $_POST['precio'], $_POST['precio_original'] ?: null, $imagenUrl]);
        if (!$msg) $msg = 'Promo añadida';
    }

    if ($a === 'del_promo') {
        $db->prepare("DELETE FROM promos WHERE id=?")->execute([$_POST['id']]);
        $msg = 'Promo eliminada';
    }

    if ($a === 'portada_subir' || $a === 'portada_borrar') {
        $slides = json_decode((string)getConfig('hero_slides', '[]'), true);
        if (!is_array($slides)) $slides = array();
        if ($a === 'portada_borrar') {
            $idx = isset($_POST['idx']) ? (int)$_POST['idx'] : -1;
            if (isset($slides[$idx])) {
                $img = isset($slides[$idx]['imagen']) ? (string)$slides[$idx]['imagen'] : '';
                $base = basename(str_replace('\\', '/', $img));
                if (preg_match('/^portada_[A-Za-z0-9]+\.(jpg|jpeg|png|webp)$/', $base)) {
                    $path = __DIR__ . '/uploads/' . $base;
                    if (is_file($path)) @unlink($path);
                }
                array_splice($slides, $idx, 1);
                setConfig('hero_slides', json_encode(array_values($slides)));
                $msg = 'Foto de la portada eliminada';
            }
        } else {
            $files = isset($_FILES['portada']) ? $_FILES['portada'] : null;
            $uploadDir = __DIR__ . '/uploads/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
            require_once __DIR__ . '/lib/imagenes.php';
            $added = 0;
            if ($files && !empty($files['name']) && is_array($files['name'])) {
                $n = count($files['name']);
                for ($i = 0; $i < $n; $i++) {
                    if (count($slides) >= 5) break;
                    if (!isset($files['error'][$i]) || $files['error'][$i] !== UPLOAD_ERR_OK) continue;
                    $ext = strtolower(pathinfo((string)$files['name'][$i], PATHINFO_EXTENSION));
                    if (!in_array($ext, array('jpg', 'jpeg', 'png', 'webp'), true)) continue;
                    if (!isset($files['size'][$i]) || $files['size'][$i] > 5 * 1024 * 1024) continue;
                    $filename = uniqid('portada_') . '.' . $ext;
                    if (move_uploaded_file($files['tmp_name'][$i], $uploadDir . $filename)) {
                        optimizar_imagen($uploadDir . $filename, 1800);
                        $slides[] = array('imagen' => 'uploads/' . $filename);
                        $added++;
                    }
                }
            }
            if ($added > 0) {
                setConfig('hero_slides', json_encode(array_values($slides)));
                $msg = 'Portada actualizada';
            } else {
                $msg = 'No se pudo subir la foto. Usa JPG, PNG o WebP de hasta 5 MB, máximo 5 fotos.';
                $msgTipo = 'error';
            }
        }
    }

    if ($a === 'update_tasa') {
        $tasa = refrescarTasaSiHaceFalta(true);   // fuerza la consulta a las fuentes
        $aviso = getConfig('tasa_aviso');
        if ($tasa > 0 && $aviso === '') {
            $msg = 'Tasa BCV actualizada: ' . number_format($tasa, 2, ',', '.') . ' Bs/$ (' . getConfig('tasa_fuente') . ')';
        } else {
            $msg = $aviso ?: 'No se pudo obtener la tasa BCV. Intenta más tarde o escríbela manualmente.';
            $msgTipo = 'error';
        }
    }

    if ($a === 'tasa_manual') {
        $t = (float)str_replace(',', '.', str_replace('.', '', trim($_POST['tasa'] ?? '')));
        if ($t > 0 && $t < 100000) {
            setConfig('tasa_bcv', (string)$t);
            setConfig('tasa_actualizada', (string)time());
            setConfig('tasa_fecha', date('Y-m-d'));
            setConfig('tasa_fuente', 'manual');
            setConfig('tasa_aviso', '');
            $db->prepare("INSERT INTO tasas (fecha, tasa, fuente, obtenida_en) VALUES (?,?,?,?)")
               ->execute([date('Y-m-d'), $t, 'manual', time()]);
            $msg = 'Tasa guardada manualmente: ' . number_format($t, 2, ',', '.') . ' Bs/$';
        } else {
            $msg = 'Escribe una tasa válida (ej: 36,50)';
            $msgTipo = 'error';
        }
    }

    if ($a === 'estado_pedido') {
        $r = pedido_cambiar_estado($db, (int)($_POST['id'] ?? 0), (string)($_POST['estado'] ?? ''), (string)($_POST['motivo'] ?? ''), (string)$_SESSION['admin']);
        $msg = $r['ok'] ? 'Estado actualizado' : $r['error'];
        if (!$r['ok']) $msgTipo = 'error';
    }

    if ($a === 'del_pedido') {
        // Los pedidos con historial no se borran: solo los cancelados pueden eliminarse.
        $stDel = $db->prepare("DELETE FROM pedidos WHERE id=? AND estado='cancelado'");
        $stDel->execute([(int)($_POST['id'] ?? 0)]);
        if ($stDel->rowCount() > 0) { $msg = 'Pedido eliminado'; } else { $msg = 'Solo se pueden eliminar pedidos cancelados.'; $msgTipo = 'error'; }
    }

    $_SESSION['admin_msg'] = $msg;
    $_SESSION['admin_msg_tipo'] = $msgTipo;
    $destino = 'productos';
    if (in_array($a, array('config', 'update_tasa', 'tasa_manual', 'portada_subir', 'portada_borrar'), true)) $destino = 'config';
    if (in_array($a, array('estado_pedido', 'del_pedido'), true)) $destino = 'pedidos';
    if (in_array($a, array('add_promo', 'del_promo'), true)) $destino = 'promos';
    if ($a === 'change_password') $destino = 'seguridad';
    header('Location: admin.php#' . $destino);
    exit;
}

$msg = $_SESSION['admin_msg'] ?? '';
$msgTipo = $_SESSION['admin_msg_tipo'] ?? 'ok';
unset($_SESSION['admin_msg'], $_SESSION['admin_msg_tipo']);

$db = getDB();
$categorias = $db->query("SELECT * FROM categorias ORDER BY orden")->fetchAll();
$productos = $db->query("SELECT p.*, c.nombre AS cat FROM productos p JOIN categorias c ON c.id=p.categoria_id ORDER BY c.orden, p.id")->fetchAll();
$promos = $db->query("SELECT * FROM promos ORDER BY id DESC")->fetchAll();
$pedidos = $db->query("SELECT * FROM pedidos ORDER BY id DESC LIMIT 100")->fetchAll();
$tasaActual = getTasaBCV();
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Admin - Mokka Café</title>
<style>
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:system-ui,-apple-system,BlinkMacSystemFont,"SF Pro Text","SF Pro Display","Segoe UI",sans-serif;background:#0f0a08;color:#f5f0ea;padding:16px;line-height:1.5}
.container{max-width:1000px;margin:0 auto}
h1{font-size:22px;margin-bottom:20px;color:#d4a373}
h2{font-size:16px;margin:24px 0 12px;color:#e8b98a;border-bottom:1px solid rgba(212,163,115,.2);padding-bottom:8px}
.card{background:#1e1614;border:1px solid rgba(212,163,115,.15);border-radius:12px;padding:16px;margin-bottom:12px}
input,textarea,select{width:100%;padding:10px 12px;background:#2a1f1a;border:1px solid rgba(212,163,115,.2);border-radius:8px;color:#f5f0ea;font-family:inherit;font-size:14px;margin-bottom:8px}
input[type=file]{padding:8px}
textarea{resize:vertical;min-height:60px}
label{font-size:12px;color:#a89587;display:block;margin-bottom:4px;text-transform:uppercase;letter-spacing:.5px}
button{background:linear-gradient(135deg,#d4a373,#e0b872);color:#1a0f0a;border:none;padding:10px 20px;border-radius:8px;font-weight:600;cursor:pointer;font-size:14px;font-family:inherit}
button.danger{background:#e74c3c;color:#fff}
button.ghost{background:transparent;border:1px solid rgba(212,163,115,.3);color:#f5f0ea}
button.small{padding:6px 12px;font-size:12px}
.row{display:grid;grid-template-columns:1fr 1fr;gap:8px}
@media(max-width:600px){.row{grid-template-columns:1fr}}
.item-row{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:10px;background:#2a1f1a;border-radius:8px;margin-bottom:6px}
.item-row img{width:50px;height:50px;border-radius:8px;object-fit:cover;background:#333}
.item-row .info{flex:1;min-width:0}
.item-row h4{font-size:14px;margin-bottom:2px}
.item-row small{color:#a89587;font-size:12px}
.badge-on{display:inline-block;background:rgba(37,211,102,.2);color:#25d366;padding:2px 8px;border-radius:10px;font-size:11px;margin-left:6px}
.badge-off{display:inline-block;background:rgba(231,76,60,.2);color:#e74c3c;padding:2px 8px;border-radius:10px;font-size:11px;margin-left:6px}
.actions{display:flex;gap:6px;margin-bottom:16px;flex-wrap:wrap}
.actions a{flex:1;min-width:100px;text-align:center;padding:10px;background:#1e1614;border:1px solid rgba(212,163,115,.15);border-radius:8px;color:#f5f0ea;text-decoration:none;font-size:13px;font-weight:500}
.actions a.active{background:linear-gradient(135deg,#d4a373,#e0b872);color:#1a0f0a}
.login-box{max-width:400px;margin:80px auto;background:#1e1614;padding:30px;border-radius:16px;border:1px solid rgba(212,163,115,.2)}
.login-box h1{text-align:center;margin-bottom:20px}
.error{color:#e74c3c;font-size:13px;text-align:center;margin-bottom:10px}
.tip{font-size:12px;color:#a89587;text-align:center;margin-top:12px}
.checkbox-row{display:flex;align-items:center;gap:8px;margin-bottom:12px}
.checkbox-row input{width:auto;margin:0}
.checkbox-row label{margin:0;text-transform:none}
.toast-admin{position:fixed;top:20px;right:20px;padding:14px 22px;border-radius:12px;font-weight:600;font-size:14px;z-index:9999;opacity:0;transform:translateX(100px);transition:.4s;box-shadow:0 10px 30px rgba(0,0,0,.4)}
.toast-admin.show{opacity:1;transform:translateX(0)}
.toast-admin.ok{background:linear-gradient(135deg,#25d366,#128C7E);color:#fff}
.toast-admin.error{background:linear-gradient(135deg,#e74c3c,#c0392b);color:#fff}
.pedido-card{background:#2a1f1a;border-radius:10px;padding:12px;margin-bottom:8px;font-size:13px}
.pedido-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;flex-wrap:wrap;gap:6px}
.pedido-head strong{color:#e0b872}
.pedido-items{font-size:12px;color:#a89587;line-height:1.6}
.pedido-total{text-align:right;font-weight:700;color:#d4a373;margin-top:6px}
.estado{padding:2px 8px;border-radius:10px;font-size:11px;font-weight:600}
.estado.pendiente{background:rgba(255,193,7,.2);color:#ffc107}
.estado.completado,.estado.entregado{background:rgba(37,211,102,.2);color:#25d366}
.estado.aceptado{background:rgba(52,152,219,.2);color:#3498db}
.estado.en_preparacion{background:rgba(230,126,34,.2);color:#e67e22}
.estado.listo{background:rgba(155,89,182,.2);color:#9b59b6}
.estado.cancelado{background:rgba(231,76,60,.2);color:#e74c3c}
.estado-actions{display:flex;gap:6px;margin-top:8px;flex-wrap:wrap}
.tasa-box{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px}
</style>
<link rel="stylesheet" href="assets/css/mokka-unified.css?v=20261105-v15">
<link rel="stylesheet" href="assets/css/admin-panel.css?v=20261111-panel1">
</head>
<body class="adm-app">

<?php if (!$logged): ?>
    <div class="login-box">
        <h1>☕ Admin Mokka</h1>
        <?php if (!empty($error)): ?><p class="error"><?= $error ?></p><?php endif; ?>
        <?php if (!empty($aviso)): ?><p class="tip"><?= $aviso ?></p><?php endif; ?>
        <?php if ($sinAdmin): ?>
        <form method="post" autocomplete="off">
            <p class="tip">Primera instalación: crea el administrador con la clave <code>setup_key</code> de config.local.php.</p>
            <label>Clave de instalación</label>
            <input type="password" name="clave_instalacion" required>
            <label>Usuario</label>
            <input type="text" name="usuario" required autocomplete="username">
            <label>Contraseña (mínimo 12 caracteres)</label>
            <input type="password" name="password" minlength="12" required autocomplete="new-password">
            <label>Repetir contraseña</label>
            <input type="password" name="password2" minlength="12" required autocomplete="new-password">
            <button type="submit" name="crear_admin" style="width:100%;margin-top:10px">Crear administrador</button>
        </form>
        <?php else: ?>
        <form method="post">
            <label>Usuario</label>
            <input type="text" name="usuario" required autocomplete="username">
            <label>Contraseña</label>
            <input type="password" name="password" required autocomplete="current-password">
            <button type="submit" name="login" style="width:100%;margin-top:10px">Entrar</button>
        </form>
        <?php endif; ?>
    </div>
<?php else: ?>
<div class="adm-shell">
    <aside class="adm-side">
        <a class="adm-brand" href="admin.php#productos">
            <span class="adm-logo" aria-hidden="true"></span>
            <span>Mokka <small>ADMIN</small></span>
        </a>
        <nav class="adm-nav" aria-label="Secciones">
            <a href="#productos" data-view="productos"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 7h8l1 3H7l1-3z"/><path d="M6 10h12l-1 9H7l-1-9z"/></svg>Productos</a>
            <a href="#promos" data-view="promos"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>Promos</a>
            <a href="#pedidos" data-view="pedidos"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 7h12v12H6z"/><path d="M9 7V5h6v2"/></svg>Pedidos</a>
            <a href="#horarios" data-view="horarios"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="7"/><path d="M12 9v4l2 2"/></svg>Horarios</a>
            <a href="#config" data-view="config"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M12 4v2M12 18v2M4 12h2M18 12h2M6.4 6.4l1.4 1.4M16.2 16.2l1.4 1.4M17.6 6.4l-1.4 1.4M7.8 16.2l-1.4 1.4"/></svg>Configuración</a>
            <a href="#seguridad" data-view="seguridad"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 11V8a4 4 0 0 1 8 0v3"/><path d="M7 11h10v8H7z"/></svg>Seguridad</a>
        </nav>
        <div class="adm-side-foot">
            <p>Sesión: <?= htmlspecialchars((string)$_SESSION['admin']) ?></p>
            <a class="adm-logout" href="?logout=1">Cerrar sesión</a>
        </div>
    </aside>
    <div class="adm-main">
        <header class="adm-top">
            <h1 id="admTitle">Productos</h1>
            <div class="adm-top-actions">
                <a class="adm-ghost" href="index.php" target="_blank" rel="noopener">Ver sitio</a>
                <a class="adm-ghost" href="crm/pedidos.php">Pedidos CRM</a>
            </div>
        </header>

    <div class="adm-view" id="horarios">
        <div class="card">
            <h2>Horario del local</h2>
            <p class="adm-hint">Así se publica en la página: lunes a sábado de 8:00 AM a 8:00 PM, y domingo de 2:00 PM a 8:00 PM.</p>
            <ul class="adm-horas">
                <?php foreach (mokka_horario_semana() as $fila): ?>
                <li><span><?= htmlspecialchars($fila['dia']) ?></span><strong><?= htmlspecialchars($fila['horas']) ?></strong></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>

    <!-- SEGURIDAD -->
    <div class="adm-view" id="seguridad">
        <h2>🔐 Seguridad de la cuenta</h2>
        <form method="post" class="card" autocomplete="off">
            <input type="hidden" name="action" value="change_password">
            <label>Contraseña actual</label>
            <input type="password" name="clave_actual" required autocomplete="current-password">
            <label>Nueva contraseña (mínimo 12 caracteres)</label>
            <input type="password" name="clave_nueva" required minlength="12" autocomplete="new-password">
            <label>Confirmar nueva contraseña</label>
            <input type="password" name="clave_confirmar" required minlength="12" autocomplete="new-password">
            <button type="submit">Actualizar contraseña</button>
        </form>
    </div>

    <!-- CONFIG -->
    <div class="adm-view" id="config">
        <h2>⚙️ Configuración general</h2>
        <form method="post" class="card">
            <input type="hidden" name="action" value="config">
            <label>Estado del local</label>
            <select name="cfg[abierto]">
                <option value="1" <?= getConfig('abierto')==='1'?'selected':'' ?>>🟢 Abierto</option>
                <option value="0" <?= getConfig('abierto')==='0'?'selected':'' ?>>🔴 Cerrado</option>
            </select>
            <label>Dirección</label>
            <input type="text" name="cfg[direccion]" value="<?= htmlspecialchars(getConfig('direccion')) ?>">
            <div class="row">
                <div>
                    <label>WhatsApp (solo números, con código país)</label>
                    <input type="text" name="cfg[whatsapp]" value="<?= htmlspecialchars(getConfig('whatsapp')) ?>">
                </div>
                <div>
                    <label>Instagram</label>
                    <input type="text" name="cfg[instagram]" value="<?= htmlspecialchars(getConfig('instagram')) ?>">
                </div>
            </div>
            <label>URL de Google Maps</label>
            <input type="text" name="cfg[mapa_url]" value="<?= htmlspecialchars(getConfig('mapa_url')) ?>">
            <label>Datos para pagar (el chatbot los muestra cuando el cliente elige pago móvil, transferencia o Zelle)</label>
            <textarea name="cfg[datos_pago]" rows="3" placeholder="Ej: Banco X · Tel 0414-0000000 · C.I. V-12345678"><?= htmlspecialchars(getConfig('datos_pago')) ?></textarea>
            <button type="submit" style="margin-top:8px">💾 Guardar configuración</button>
        </form>

        <div class="card">
            <h3 style="font-size:14px;margin-bottom:8px">Portada · carrusel de fotos</h3>
            <p style="font-size:12px;color:#a89587;margin-bottom:12px">Hasta 5 fotos. Si no subes ninguna, el sitio usa la fachada. Se ven en la entrada, una detrás de otra.</p>
            <?php
            $portadaAdmin = json_decode((string)getConfig('hero_slides', '[]'), true);
            if (!is_array($portadaAdmin)) $portadaAdmin = array();
            ?>
            <?php if ($portadaAdmin): ?>
            <div style="display:flex;flex-wrap:wrap;gap:10px;margin-bottom:12px">
                <?php foreach ($portadaAdmin as $pi => $ps):
                    $pimg = isset($ps['imagen']) ? (string)$ps['imagen'] : '';
                    if (!preg_match('#^uploads/[A-Za-z0-9._-]+$#', $pimg)) continue;
                ?>
                <form method="post" style="margin:0">
                    <input type="hidden" name="action" value="portada_borrar">
                    <input type="hidden" name="idx" value="<?= (int)$pi ?>">
                    <div style="width:140px">
                        <img src="<?= htmlspecialchars($pimg) ?>" alt="" style="width:140px;height:88px;object-fit:cover;border-radius:10px;display:block;background:#2a1f1a">
                        <button type="submit" class="small" style="margin-top:6px;width:100%">Quitar</button>
                    </div>
                </form>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <?php if (count($portadaAdmin) < 5): ?>
            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="action" value="portada_subir">
                <label>Añadir fotos (puedes elegir varias)</label>
                <input type="file" name="portada[]" accept="image/jpeg,image/png,image/webp" multiple required>
                <button type="submit" style="margin-top:8px">Subir a la portada</button>
            </form>
            <?php else: ?>
            <p style="font-size:12px;color:#a89587">Ya hay 5 fotos. Quita una para subir otra.</p>
            <?php endif; ?>
        </div>

        <div class="card">
            <h3 style="font-size:14px;margin-bottom:10px">🇻🇪 Tasa BCV</h3>
            <?php $ti = getTasaInfo(); $aviso = getConfig('tasa_aviso'); $hist = $db->query("SELECT fecha, tasa, fuente FROM tasas ORDER BY id DESC LIMIT 7")->fetchAll(); ?>
            <div class="tasa-box">
                <p style="font-size:13px;color:#a89587">
                    Actual: <strong style="color:#e0b872"><?= $tasaActual > 0 ? number_format($tasaActual, 2, ',', '.') : 'No disponible' ?> Bs/$</strong><br>
                    <?php if ($ti['fecha_fmt']): ?>Valor al <?= $ti['fecha_fmt'] ?> · fuente: <?= htmlspecialchars($ti['fuente']) ?><br><?php endif; ?>
                    <?php if ($ti['actualizada']): ?>Última consulta: <?= date('d/m/Y H:i', $ti['actualizada']) ?><?php endif; ?>
                </p>
                <form method="post">
                    <input type="hidden" name="action" value="update_tasa">
                    <button type="submit" class="small">🔄 Actualizar tasa BCV</button>
                </form>
            </div>
            <?php if ($aviso): ?><p style="font-size:12px;color:#e74c3c;margin-top:8px">⚠️ <?= htmlspecialchars($aviso) ?></p><?php endif; ?>
            <p style="font-size:12px;color:#a89587;margin-top:10px">La tasa se actualiza sola cuando alguien abre la página (si tiene más de 2 horas). Para asegurar la actualización diaria aunque no haya visitas, programa una tarea (cron) cada día, por ejemplo a las 6:00 a. m. y 6:00 p. m.:</p>
            <code style="display:block;font-size:11px;background:#2a1f1a;padding:8px;border-radius:6px;margin:6px 0;word-break:break-all">php <?= htmlspecialchars(__DIR__) ?>/cron_tasa.php<br>o  https://TU-DOMINIO/cron_tasa.php?key=<?= htmlspecialchars(getConfig('cron_key')) ?></code>
            <form method="post" style="display:flex;gap:8px;margin-top:8px">
                <input type="hidden" name="action" value="tasa_manual">
                <input type="text" name="tasa" placeholder="Tasa manual (solo si falla la automática)" style="margin:0">
                <button type="submit" class="small">Guardar</button>
            </form>
            <?php if ($hist): ?>
                <details style="margin-top:10px"><summary style="cursor:pointer;font-size:12px;color:#a89587">Historial reciente</summary>
                <?php foreach ($hist as $h): ?><p style="font-size:12px;color:#a89587;margin:3px 0"><?= date('d/m/Y', strtotime($h['fecha'])) ?> · <?= number_format($h['tasa'], 2, ',', '.') ?> Bs/$ · <?= htmlspecialchars($h['fuente']) ?></p><?php endforeach; ?>
                </details>
            <?php endif; ?>
        </div>
    </div>

    <!-- PRODUCTOS -->
    <div class="adm-view is-on" id="productos">
        <div class="card adm-card">
            <h2>Nuevo producto</h2>
            <form method="post" enctype="multipart/form-data" class="adm-form">
                <input type="hidden" name="action" value="add_producto">
                <div class="adm-grid-2">
                    <label>Nombre<input type="text" name="nombre" required></label>
                    <label>Categoría
                        <select name="categoria_id" required>
                            <option value="">Selecciona</option>
                            <?php foreach ($categorias as $c): ?>
                                <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>
                <div class="adm-grid-2">
                    <label>Precio USD<input type="number" step="0.01" min="0" name="precio" value="0" required></label>
                    <label>Imagen (JPG/PNG/WEBP, máx 5MB)<input type="file" name="imagen_file" accept="image/jpeg,image/png,image/webp"></label>
                </div>
                <label>Descripción<textarea name="descripcion" rows="3" placeholder="Cómo se sirve y a qué sabe."></textarea></label>
                <label>Ingredientes<textarea name="ingredientes" rows="2" placeholder="Separados por coma. Ej: café, leche, cacao"></textarea></label>
                <label class="adm-url">O pegar URL de imagen<input type="text" name="imagen" placeholder="https://"></label>
                <div class="adm-checks">
                    <label><input type="checkbox" name="activo" id="activo_nuevo" checked> Disponible</label>
                    <label><input type="checkbox" name="destacado" id="dest1"> Destacado</label>
                    <label><input type="checkbox" name="consultar_precio" id="consultar_nuevo"> Consultar precio</label>
                </div>
                <div class="adm-variants">
                    <h3>Variantes (opcional)</h3>
                    <p>Ej. grupo «Proteína» con opciones «Carne» (+$0) y «Pollo» (+$0.50). El comensal las verá en el modal del producto. Primero crea el producto y luego añade sus variantes.</p>
                    <a class="adm-dash" href="admin_opciones.php">+ Añadir variante</a>
                </div>
                <div class="adm-form-end"><button type="submit">+ Crear producto</button></div>
            </form>
        </div>

        <div class="card adm-card">
            <div class="adm-list-head">
                <h2>Productos (<?= count($productos) ?>)</h2>
            </div>
            <div class="adm-table-wrap">
            <table class="adm-table">
                <thead>
                    <tr><th>Producto</th><th>Categoría</th><th>Precio</th><th>Estado</th><th>Acciones</th></tr>
                </thead>
                <?php foreach ($productos as $p): ?>
                <tbody>
                    <tr>
                        <td class="adm-prod">
                            <?php if (!empty($p['imagen'])): ?><img src="<?= htmlspecialchars($p['imagen']) ?>" alt=""><?php endif; ?>
                            <span><?= htmlspecialchars($p['nombre']) ?><?php if ($p['destacado']): ?> <em>Destacado</em><?php endif; ?></span>
                        </td>
                        <td><?= htmlspecialchars($p['cat']) ?></td>
                        <td><?= !empty($p['consultar_precio']) ? 'Consultar' : '$' . number_format($p['precio'], 2) ?></td>
                        <td><?= $p['activo'] ? '<span class="adm-pill on">Disponible</span>' : '<span class="adm-pill off">Oculto</span>' ?></td>
                        <td class="adm-actions">
                            <button type="button" class="adm-icon" aria-label="Editar" onclick="admEditar(this)">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 16.5V20h3.5L18 9.5 14.5 6 4 16.5z"/><path d="M13.5 7.5l3 3"/></svg>
                            </button>
                            <form method="post" onsubmit="return confirm('¿Eliminar este producto?')">
                                <input type="hidden" name="action" value="del_producto">
                                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                <button type="submit" class="adm-icon danger" aria-label="Eliminar">
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 7h14"/><path d="M9 7V5h6v2"/><path d="M8 7l1 12h6l1-12"/></svg>
                                </button>
                            </form>
                        </td>
                    </tr>
                    <tr class="adm-edit">
                        <td colspan="5">
                            <form method="post" enctype="multipart/form-data" class="adm-form">
                                <input type="hidden" name="action" value="edit_producto">
                                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                <div class="adm-grid-2">
                                    <label>Nombre<input type="text" name="nombre" value="<?= htmlspecialchars($p['nombre']) ?>" required></label>
                                    <label>Precio USD<input type="number" step="0.01" min="0" name="precio" value="<?= htmlspecialchars($p['precio']) ?>" required></label>
                                </div>
                                <label>Descripción<textarea name="descripcion" rows="3"><?= htmlspecialchars($p['descripcion']) ?></textarea></label>
                                <label>Ingredientes<textarea name="ingredientes" rows="2"><?= htmlspecialchars($p['ingredientes']) ?></textarea></label>
                                <div class="adm-grid-2">
                                    <label>Cambiar imagen<input type="file" name="imagen_file" accept="image/jpeg,image/png,image/webp,image/gif"></label>
                                    <label>O URL de imagen<input type="text" name="imagen" value="<?= htmlspecialchars($p['imagen']) ?>"></label>
                                </div>
                                <div class="adm-checks">
                                    <label><input type="checkbox" name="activo" id="a<?= (int)$p['id'] ?>" <?= $p['activo'] ? 'checked' : '' ?>> Disponible</label>
                                    <label><input type="checkbox" name="destacado" id="d<?= (int)$p['id'] ?>" <?= $p['destacado'] ? 'checked' : '' ?>> Destacado</label>
                                    <label><input type="checkbox" name="consultar_precio" id="cp<?= (int)$p['id'] ?>" <?= !empty($p['consultar_precio']) ? 'checked' : '' ?>> Consultar precio</label>
                                </div>
                                <div class="adm-form-end">
                                    <a class="adm-dash" href="admin_opciones.php?p=<?= (int)$p['id'] ?>">+ Añadir variante</a>
                                    <button type="submit">Guardar</button>
                                </div>
                            </form>
                        </td>
                    </tr>
                </tbody>
                <?php endforeach; ?>
            </table>
            </div>
        </div>
    </div>

    <!-- PROMOS -->
    <div class="adm-view" id="promos">
        <h2>🔥 Promociones</h2>
        <details class="card">
            <summary style="cursor:pointer;font-weight:600">➕ Añadir promo</summary>
            <form method="post" enctype="multipart/form-data" style="margin-top:12px">
                <input type="hidden" name="action" value="add_promo">
                <label>Nombre</label>
                <input type="text" name="nombre" required>
                <label>Descripción</label>
                <input type="text" name="descripcion">
                <div class="row">
                    <div>
                        <label>Precio oferta ($)</label>
                        <input type="number" step="0.01" name="precio" required>
                    </div>
                    <div>
                        <label>Precio original ($) - opcional</label>
                        <input type="number" step="0.01" name="precio_original">
                    </div>
                </div>
                <label>Subir imagen</label>
                <input type="file" name="imagen_file" accept="image/*">
                <label>O URL imagen</label>
                <input type="text" name="imagen">
                <button type="submit">Añadir</button>
            </form>
        </details>

        <?php foreach ($promos as $p): ?>
            <div class="card">
                <div class="item-row">
                    <img src="<?= htmlspecialchars($p['imagen']) ?>" alt="">
                    <div class="info">
                        <h4><?= htmlspecialchars($p['nombre']) ?></h4>
                        <small>$<?= number_format($p['precio'],2) ?> 
                            <?= $p['precio_original'] ? '(antes $'.number_format($p['precio_original'],2).')' : '' ?>
                        </small>
                    </div>
                    <form method="post" onsubmit="return confirm('¿Eliminar?')">
                        <input type="hidden" name="action" value="del_promo">
                        <input type="hidden" name="id" value="<?= $p['id'] ?>">
                        <button type="submit" class="danger small">🗑️</button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- PEDIDOS -->
    <div class="adm-view" id="pedidos">
        <h2>📋 Historial de pedidos</h2>
        <?php if (empty($pedidos)): ?>
            <div class="card"><p style="color:#a89587;text-align:center">Aún no hay pedidos</p></div>
        <?php else: ?>
            <?php foreach ($pedidos as $ped): 
                $items = json_decode($ped['items'], true) ?: [];
            ?>
                <div class="pedido-card">
                    <div class="pedido-head">
                        <div>
                            <strong>#<?= $ped['id'] ?></strong> · <?= htmlspecialchars($ped['cliente_nombre'] ?: 'Cliente') ?>
                            <?php if ($ped['cliente_telefono']): ?> · <?= htmlspecialchars($ped['cliente_telefono']) ?><?php endif; ?>
                            <?php if (!empty($ped['cedula'])): ?> · C.I. <?= htmlspecialchars($ped['cedula']) ?><?php endif; ?>
                        </div>
                        <span class="estado <?= htmlspecialchars(pedido_estado_normalizar($ped['estado'])) ?>"><?= htmlspecialchars(pedido_estado_etiqueta($ped['estado'])) ?></span>
                    </div>
                    <div class="pedido-items">
                        <?php foreach ($items as $it): ?>
                            • <?= (int)$it['qty'] ?>x <?= htmlspecialchars($it['nombre']) ?><br>
                            <?php if (!empty($it['nota'])): ?><span style="color:#e0b872;margin-left:14px">↳ <?= htmlspecialchars($it['nota']) ?></span><br><?php endif; ?>
                        <?php endforeach; ?>
                        <?php if (!empty($ped['direccion'])): ?>
                            <span style="color:#a89587">📍 <?= htmlspecialchars($ped['direccion']) ?></span><br>
                        <?php endif; ?>
                        <?php if (!empty($ped['metodo_pago'])): ?>
                            <span style="color:#a89587">💳 <?= htmlspecialchars($ped['metodo_pago']) ?><?= !empty($ped['referencia_pago']) ? ' · ref. ' . htmlspecialchars($ped['referencia_pago']) : '' ?></span><br>
                        <?php endif; ?>
                        <?php if ($ped['nota']): ?>
                            <em style="color:#e0b872">📝 <?= htmlspecialchars($ped['nota']) ?></em>
                        <?php endif; ?>
                    </div>
                    <div style="font-size:11px;color:#a89587;margin-top:6px">
                        <?= htmlspecialchars($ped['tipo_pedido']) ?> · <?= htmlspecialchars($ped['origen'] ?? 'web') ?> · <?= $ped['created_at'] ?>
                    </div>
                    <div class="pedido-total">
                        $<?= number_format($ped['subtotal'], 2) ?>
                        <?php if ($ped['total_bs']): ?>
                            · Bs. <?= number_format($ped['total_bs'], 2) ?>
                        <?php endif; ?>
                    </div>
                    <div class="estado-actions">
                        <?php foreach (pedido_siguientes($ped['estado']) as $sig): $esCanc = ($sig === 'cancelado'); ?>
                        <form method="post" style="display:inline"<?= $esCanc ? ' onsubmit="var m=prompt(\'Motivo de la cancelación:\');if(!m){return false;}this.motivo.value=m;return true;"' : '' ?>>
                            <input type="hidden" name="action" value="estado_pedido">
                            <input type="hidden" name="id" value="<?= (int)$ped['id'] ?>">
                            <input type="hidden" name="estado" value="<?= $sig ?>">
                            <input type="hidden" name="motivo" value="">
                            <button type="submit" class="small<?= $esCanc ? ' ghost' : '' ?>"><?= $esCanc ? '❌ ' : '' ?><?= htmlspecialchars(pedido_estado_etiqueta($sig)) ?></button>
                        </form>
                        <?php endforeach; ?>
                        <form method="post" style="display:inline" onsubmit="return confirm('¿Eliminar pedido?')">
                            <input type="hidden" name="action" value="del_pedido">
                            <input type="hidden" name="id" value="<?= $ped['id'] ?>">
                            <button type="submit" class="danger small">🗑️</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    </div>
</div>
<?php endif; ?>

<!-- Toast admin -->
<div class="toast-admin" id="toastAdmin"></div>

<script>
    <?php if ($msg): ?>
        window.addEventListener('DOMContentLoaded', () => {
            const t = document.getElementById('toastAdmin');
            t.textContent = '<?= addslashes($msg) ?>';
            t.classList.add('show', '<?= $msgTipo ?>');
            setTimeout(() => t.classList.remove('show'), 3000);
        });
    <?php endif; ?>

    var admTitulos = {productos:'Productos', promos:'Promociones', pedidos:'Pedidos', horarios:'Horarios', config:'Configuración', seguridad:'Seguridad'};
    function admMostrar(id) {
        if (!admTitulos[id]) id = 'productos';
        var vistas = document.querySelectorAll('.adm-view');
        for (var i = 0; i < vistas.length; i++) vistas[i].classList.toggle('is-on', vistas[i].id === id);
        var links = document.querySelectorAll('.adm-nav a[data-view]');
        for (var j = 0; j < links.length; j++) links[j].classList.toggle('is-on', links[j].getAttribute('data-view') === id);
        var titulo = document.getElementById('admTitle');
        if (titulo) titulo.textContent = admTitulos[id];
    }
    function admEditar(btn) {
        var fila = btn.closest('tbody').querySelector('.adm-edit');
        if (fila) fila.classList.toggle('is-open');
    }
    var nav = document.querySelectorAll('.adm-nav a[data-view]');
    for (var k = 0; k < nav.length; k++) {
        nav[k].addEventListener('click', function (e) {
            e.preventDefault();
            var id = this.getAttribute('data-view');
            admMostrar(id);
            if (window.history.replaceState) window.history.replaceState({}, '', window.location.pathname + '#' + id);
        });
    }
    if (document.querySelector('.adm-shell')) admMostrar((location.hash || '#productos').replace('#', ''));
</script>
</body>
</html>