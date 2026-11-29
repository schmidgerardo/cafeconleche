<?php
require_once 'database.php';

if (!function_exists('curl_init')) {
    http_response_code(503);
    exit('La extensión cURL no está habilitada en este alojamiento; el módulo de mensajes de Instagram no puede consultar la API. La web y los pedidos continúan funcionando.');
}

$cred = credenciales();
$igUserId    = $cred['ig_user_id']   ?? '';
$accessToken = $cred['access_token'] ?? '';
if ($igUserId === '' || $accessToken === '') {
    die('Faltan las credenciales de Instagram. Completa crm/credenciales.php');
}

// Llamadas GET/POST a la Graph API
function callGraph($url, $postFields = null) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    if ($postFields) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postFields);
    }
    $response = curl_exec($ch);
    if (curl_errno($ch)) {
        die('Error en CURL: ' . curl_error($ch));
    }
    curl_close($ch);
    return json_decode($response, true);
}

// Guardar mensaje sin duplicados
function saveMessage($db, $conversationId, $messageId, $plataforma, $usuario, $mensaje, $fecha) {
    $stmtCheck = $db->prepare("SELECT id FROM mensajes WHERE message_id = ?");
    $stmtCheck->execute([$messageId]);
    if ($stmtCheck->fetch()) {
        return; // ya guardado
    }
    $stmt = $db->prepare("INSERT INTO mensajes (conversation_id, message_id, plataforma, usuario, mensaje, fecha) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->execute([$conversationId, $messageId, $plataforma, $usuario, $mensaje, $fecha]);
}

$convsUrl = "https://graph.facebook.com/v17.0/{$igUserId}/conversations?access_token=" . urlencode($accessToken);
$convs = callGraph($convsUrl);

if (!isset($convs['data'])) {
    die("Error al obtener conversaciones: " . json_encode($convs));
}

foreach ($convs['data'] as $conv) {
    $convId = $conv['id'];
    $messagesUrl = "https://graph.facebook.com/v17.0/{$convId}/messages?access_token=" . urlencode($accessToken);
    $messages = callGraph($messagesUrl);
    if (!isset($messages['data'])) continue;

    foreach ($messages['data'] as $msg) {
        $msgText = $msg['message'] ?? '';
        $msgId = $msg['id'] ?? uniqid('msg_');
        $fromUser = $msg['from']['id'] ?? 'desconocido';
        $timestamp = $msg['created_time'] ?? date('Y-m-d H:i:s');
        $fecha = date('Y-m-d H:i:s', strtotime($timestamp));

        saveMessage($db, $convId, $msgId, 'Instagram', $fromUser, $msgText, $fecha);
    }
}

echo "Mensajes importados correctamente. <a href=\"index.php\">Volver</a>";
