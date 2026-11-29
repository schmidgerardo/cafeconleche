<?php
// Prueba de la integración con Gemini. Solo accesible con sesión de admin.
require_once dirname(__DIR__) . '/lib/seguridad.php';
iniciar_sesion_segura();
if (empty($_SESSION['admin'])) { header('Location: ../admin.php'); exit; }
header('Cache-Control: no-store');
require_once __DIR__ . '/gemini.php';

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));

$mensajeCliente = '';
$resultado = null;
$modelos = null;
$diag = null;
$ultimo = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        die('Sesión expirada o petición no válida. Recarga la página.');
    }
    if (isset($_POST['ultimo'])) {
        define('MOKKA_API_MODE', true);
        try {
            require_once dirname(__DIR__) . '/config.php';
            $ultimo = (string)getConfig('gemini_ultimo_error', '');
            if ($ultimo === '') $ultimo = 'Ningún error registrado todavía (o el último intento fue exitoso).';
        } catch (Throwable $e) {
            $ultimo = 'No se pudo leer: ' . $e->getMessage();
        }
    } elseif (isset($_POST['diagnostico'])) {
        $diag = gemini_diagnostico();
    } elseif (isset($_POST['listar'])) {
        $modelos = gemini_listar_modelos();
    } elseif (trim((string)($_POST['mensaje'] ?? '')) !== '') {
        $mensajeCliente = trim((string)$_POST['mensaje']);
        $resultado = gemini_generar($mensajeCliente, [
            'sistema' => 'Eres el asistente de atención al cliente de Mokka Café & Panadería. '
                . 'Ofrecemos café de especialidad con extracciones de espresso calibradas, latte art y repostería artesanal '
                . '(cheesecakes, tortas tres leches, carrot cakes). Responde de forma amable, natural y concisa.',
        ]);
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Test API Gemini - Mokka Café</title>
<style>
body{font-family:Arial,sans-serif;max-width:640px;margin:40px auto;padding:20px;background:#f4f4f9}
.box{background:#fff;padding:20px;border-radius:8px;box-shadow:0 2px 10px rgba(0,0,0,.1);margin-bottom:20px}
.msg{margin-bottom:15px;padding:10px;border-radius:5px;white-space:pre-wrap}
.cliente{background:#e3f2fd;border-left:4px solid #2196f3}
.bot{background:#f1f8e9;border-left:4px solid #8bc34a}
.err{background:#ffebee;border-left:4px solid #e53935}
textarea{width:100%;padding:10px;border:1px solid #ccc;border-radius:4px;resize:vertical;box-sizing:border-box}
button{background:#ff9800;color:#fff;border:none;padding:10px 20px;cursor:pointer;border-radius:4px;font-weight:bold;margin-top:10px}
button.sec{background:#607d8b}
small{color:#666}
</style>
</head>
<body>
<h2>Simulador de Chat - Mokka Café</h2>
<div class="box"><small>
Clave: <?= h(gemini_clave_enmascarada()) ?> ·
cURL: <?= function_exists('curl_init') ? 'activo' : 'NO disponible' ?> ·
PHP <?= h(PHP_VERSION) ?>
</small></div>

<?php if ($resultado !== null): ?>
<div class="box">
  <div class="msg cliente"><strong>Tú (Cliente):</strong><br><?= h($mensajeCliente) ?></div>
  <?php if ($resultado['ok']): ?>
    <div class="msg bot"><strong>Gemini (<?= h($resultado['modelo']) ?>):</strong><br><?= h($resultado['texto']) ?></div>
  <?php else: ?>
    <div class="msg err"><strong>Error<?= $resultado['http'] ? ' (HTTP ' . (int)$resultado['http'] . ')' : '' ?>:</strong><br><?= h($resultado['error']) ?></div>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($ultimo !== null): ?>
<div class="box"><strong>Último error del asistente de la página principal</strong>
  <div class="msg err"><?= h($ultimo) ?></div></div>
<?php endif; ?>

<?php if ($diag !== null): ?>
<div class="box">
  <strong>Diagnóstico de conexión</strong> <small>(tiempos en segundos; si «google.com» falla, el hosting bloquea las conexiones salientes)</small>
  <?php foreach ($diag as $nombre => $d): ?>
    <div class="msg <?= ($d['errno'] || $d['http'] >= 400) ? 'err' : 'bot' ?>">
      <strong><?= h($nombre) ?></strong><br>
      <?php if ($d['errno']): ?>Fallo cURL (<?= (int)$d['errno'] ?>): <?= h($d['error']) ?><br><?php endif; ?>
      HTTP <?= (int)$d['http'] ?> · IP <?= h($d['ip'] ?: '—') ?><br>
      DNS <?= $d['dns'] ?> · TCP <?= $d['tcp'] ?> · TLS <?= $d['tls'] ?> · primer byte <?= $d['byte1'] ?> · total <?= $d['total'] ?>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($modelos !== null): ?>
<div class="box">
  <?php if ($modelos['ok']): ?>
    <strong>Modelos disponibles para tu clave (generateContent):</strong>
    <div class="msg bot"><?= h(implode("\n", $modelos['modelos'])) ?></div>
  <?php else: ?>
    <div class="msg err"><strong>No se pudo listar:</strong><br><?= h($modelos['error']) ?></div>
  <?php endif; ?>
</div>
<?php endif; ?>

<form method="POST" class="box">
  <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
  <label for="mensaje"><strong>Escribe un mensaje de prueba:</strong></label><br><br>
  <textarea name="mensaje" id="mensaje" rows="4" placeholder="Ej: Hola, ¿qué postres tienen disponibles hoy?"></textarea>
  <button type="submit">Enviar a Gemini</button>
  <button type="submit" name="diagnostico" value="1" class="sec" formnovalidate>Diagnóstico de conexión</button>
  <button type="submit" name="ultimo" value="1" class="sec" formnovalidate>Ver último error del asistente web</button>
  <button type="submit" name="listar" value="1" class="sec" formnovalidate>Listar modelos disponibles</button>
</form>
</body>
</html>
