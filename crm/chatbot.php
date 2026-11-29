<?php
require_once 'database.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $sidPost = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_POST['s'] ?? ''));
    $accPost = (string)($_POST['accion'] ?? '');
    if ($sidPost !== '' && $accPost === 'tomar') {
        $cafe->prepare("UPDATE chatbot_conversaciones SET estado = 'operador', operador = ? WHERE session_id = ?")->execute([substr((string)($_SESSION['admin'] ?? ''), 0, 80), $sidPost]);
    } elseif ($sidPost !== '' && $accPost === 'cerrar') {
        $cafe->prepare("UPDATE chatbot_conversaciones SET estado = 'ia', operador = NULL WHERE session_id = ?")->execute([$sidPost]);
    } elseif ($sidPost !== '' && $accPost === 'responder') {
        $textoOp = trim((string)($_POST['mensaje'] ?? ''));
        if ($textoOp !== '' && (function_exists('mb_strlen') ? mb_strlen($textoOp, 'UTF-8') : strlen($textoOp)) <= 2000) {
            $cafe->prepare("UPDATE chatbot_conversaciones SET estado = 'operador', operador = ?, ultima_actividad = CURRENT_TIMESTAMP WHERE session_id = ?")->execute([substr((string)($_SESSION['admin'] ?? ''), 0, 80), $sidPost]);
            $cafe->prepare('INSERT INTO chatbot_mensajes (session_id, rol, contenido) VALUES (?, ?, ?)')->execute([$sidPost, 'operador', $textoOp]);
        }
    }
    header('Location: conversaciones.php?s=' . urlencode($sidPost));
    exit;
}
$existe = (int)$cafe->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='chatbot_conversaciones'")->fetchColumn() > 0;
$conversaciones = [];
$seleccion = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_GET['s'] ?? ''));
$mensajes = [];
$pendientes = [];
$estadoSel = 'ia';
if ($existe) {
    $pendientes = $cafe->query("SELECT session_id, ultima_actividad FROM chatbot_conversaciones WHERE estado = 'pendiente_operador' ORDER BY ultima_actividad DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC);
    if ($seleccion !== '') {
        $stE = $cafe->prepare('SELECT estado FROM chatbot_conversaciones WHERE session_id = ?');
        $stE->execute([$seleccion]);
        $estadoSel = (string)$stE->fetchColumn();
    }
    $conversaciones = $cafe->query("SELECT c.session_id,c.canal,c.primera_consulta,c.ultima_actividad,
        (SELECT contenido FROM chatbot_mensajes m WHERE m.session_id=c.session_id ORDER BY id DESC LIMIT 1) AS ultimo_mensaje,
        (SELECT COUNT(*) FROM chatbot_mensajes m WHERE m.session_id=c.session_id) AS cantidad
        FROM chatbot_conversaciones c ORDER BY c.ultima_actividad DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
    if ($seleccion !== '') {
        $st=$cafe->prepare("SELECT rol,contenido,creado_en FROM chatbot_mensajes WHERE session_id=? ORDER BY id ASC");
        $st->execute([$seleccion]); $mensajes=$st->fetchAll(PDO::FETCH_ASSOC);
    }
}
?>
<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Conversaciones IA · Mokka Café</title><link rel="stylesheet" href="style.css?v=20261101-ai"><link rel="stylesheet" href="unified-theme.css?v=20261101-unified1">
</head>
<body><h1>CRM Mokka Café</h1><?php crm_nav('conversaciones.php'); ?><h2>Conversaciones del asistente</h2>
<?php if ($pendientes): ?><div class="mensaje">🔔 <strong>Pendientes de atención humana (<?= count($pendientes) ?>):</strong>
<?php foreach ($pendientes as $pd): ?><a href="conversaciones.php?s=<?= urlencode($pd['session_id']) ?>"><?= e(substr($pd['session_id'], 0, 8)) ?>… (<?= e($pd['ultima_actividad']) ?>)</a> · <?php endforeach; ?></div><?php endif; ?>
<p>Historial de consultas realizadas al asistente web. Las órdenes confirmadas se gestionan por separado en Pedidos web/chatbot y comparten los productos del catálogo.</p>
<?php if (!$existe): ?><div class="mensaje">Todavía no hay conversaciones registradas. La tabla se crea automáticamente cuando un cliente utiliza el asistente conversacional.</div><?php elseif (!$conversaciones): ?><div class="mensaje">Aún no hay consultas registradas.</div><?php else: ?>
<div class="crm-layout" style="display:grid;grid-template-columns:minmax(230px,.8fr) minmax(280px,1.4fr);gap:16px;align-items:start">
<section><?php foreach($conversaciones as $c): ?><a href="conversaciones.php?s=<?= urlencode($c['session_id']) ?>" class="mensaje" style="display:block;text-decoration:none;color:inherit;margin-bottom:10px;<?= $seleccion===$c['session_id']?'border:2px solid #b28a48;':'' ?>"><strong><?= e(substr($c['session_id'],0,12)) ?>…</strong><p><?= e(mb_substr((string)$c['ultimo_mensaje'],0,100)) ?></p><small><?= (int)$c['cantidad'] ?> mensajes · <?= e($c['ultima_actividad']) ?></small></a><?php endforeach; ?></section>
<section><?php if($seleccion && $mensajes): ?><h3>Detalle de conversación</h3><p>Estado de atención: <strong><?= e($estadoSel === 'operador' ? 'Atendida por el equipo' : ($estadoSel === 'pendiente_operador' ? 'Pendiente de operador' : 'Asistente')) ?></strong></p>
<form method="post" style="margin-bottom:10px"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="s" value="<?= e($seleccion) ?>">
<?php if ($estadoSel !== 'operador'): ?><button type="submit" name="accion" value="tomar">Tomar conversación</button><?php else: ?><button type="submit" name="accion" value="cerrar">Devolver al asistente</button><?php endif; ?></form>
<?php foreach($mensajes as $m): $rolEtiqueta = $m['rol']==='cliente' ? 'Cliente' : ($m['rol']==='operador' ? 'Operador' : 'Mokka Café · Asistente'); ?>
<div class="mensaje" style="margin-bottom:10px"><strong><?= e($rolEtiqueta) ?></strong><p><?= nl2br(e($m['contenido'])) ?></p><small><?= e($m['creado_en']) ?></small></div>
<?php endforeach; ?>
<form method="post" style="margin-top:14px">
<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
<input type="hidden" name="s" value="<?= e($seleccion) ?>">
<label for="crmChatRespuesta">Responder al cliente (aparece en el chat web)</label>
<textarea id="crmChatRespuesta" name="mensaje" rows="3" maxlength="2000" required placeholder="Escribe la respuesta…" style="width:100%;margin:8px 0"></textarea>
<button type="submit" name="accion" value="responder">Enviar al chat web</button>
</form>
<?php else: ?><div class="mensaje">Selecciona una conversación para revisar el historial.</div><?php endif; ?></section>
</div><?php endif; ?>
<style>@media(max-width:650px){.crm-layout{grid-template-columns:1fr!important}}</style></body></html>
