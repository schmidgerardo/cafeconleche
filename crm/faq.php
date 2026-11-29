<?php
require_once 'database.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $acc = (string)($_POST['accion'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    if ($acc === 'add') {
        $preg = trim((string)($_POST['pregunta'] ?? ''));
        $pal = trim((string)($_POST['palabras'] ?? ''));
        $resp = trim((string)($_POST['respuesta'] ?? ''));
        if ($preg !== '' && $resp !== '' && $pal !== '') {
            $cafe->prepare('INSERT INTO chatbot_faq (pregunta, palabras, respuesta) VALUES (?, ?, ?)')
                 ->execute([substr($preg, 0, 200), substr($pal, 0, 255), substr($resp, 0, 2000)]);
        }
    } elseif ($acc === 'toggle' && $id > 0) {
        $cafe->prepare('UPDATE chatbot_faq SET activo = 1 - activo WHERE id = ?')->execute([$id]);
    } elseif ($acc === 'del' && $id > 0) {
        $cafe->prepare('DELETE FROM chatbot_faq WHERE id = ?')->execute([$id]);
    }
    header('Location: faq.php');
    exit;
}
$faqs = $cafe->query('SELECT * FROM chatbot_faq ORDER BY orden, id')->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>CRM Mokka Café - Preguntas frecuentes</title>
<link rel="stylesheet" href="style.css?v=20261028-crm2"><link rel="stylesheet" href="unified-theme.css?v=20261101-unified1">
</head>
<body>
<h1>CRM Mokka Café</h1>
<?php crm_nav('faq.php'); ?>
<h2>Respuestas predefinidas del asistente</h2>
<p>El asistente las usa en modo básico (sin IA) y cuando Gemini no responde. Si el mensaje del cliente contiene alguna de las palabras clave, se envía la respuesta.</p>
<form method="post" class="mensaje">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="accion" value="add">
    <label>Pregunta (referencia interna)</label><input type="text" name="pregunta" maxlength="200" required style="width:100%">
    <label>Palabras clave separadas por coma</label><input type="text" name="palabras" maxlength="255" required placeholder="wifi, internet, clave" style="width:100%">
    <label>Respuesta</label><textarea name="respuesta" rows="3" maxlength="2000" required style="width:100%"></textarea>
    <button type="submit">Agregar</button>
</form>
<?php foreach ($faqs as $f): ?>
<div class="mensaje">
    <strong><?= e($f['pregunta']) ?></strong> <?= (int)$f['activo'] ? '' : '(inactiva)' ?><br>
    <em>Palabras: <?= e($f['palabras']) ?></em>
    <p><?= nl2br(e($f['respuesta'])) ?></p>
    <form method="post" style="display:inline"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="accion" value="toggle"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><button type="submit"><?= (int)$f['activo'] ? 'Desactivar' : 'Activar' ?></button></form>
    <form method="post" style="display:inline" onsubmit="return confirm('¿Eliminar esta respuesta?')"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="accion" value="del"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><button type="submit">Eliminar</button></form>
</div>
<?php endforeach; ?>
</body></html>
