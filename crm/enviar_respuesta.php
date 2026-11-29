<?php
require_once 'database.php';
require_once __DIR__ . '/gemini.php';

if (!function_exists('curl_init')) {
    http_response_code(503);
    exit('La extensión cURL no está habilitada en este alojamiento; el módulo de mensajes de Instagram no puede consultar la API.');
}

// 1. Cargar credenciales
$cred = credenciales();
$accessToken = $cred['access_token'] ?? '';
$geminiApiKey = $cred['gemini_api_key'] ?? '';

if ($accessToken === '' || $geminiApiKey === '') {
    die('Faltan credenciales de Instagram o Gemini. Completa crm/credenciales.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $mensajeId = (int)($_POST['mensaje_id'] ?? 0);

    // 2. Obtener el ID de conversación y el texto del cliente
    // Nota: Asegúrate de que 'mensaje' sea el nombre de la columna donde guardas lo que escribió el cliente.
    $stmt = $db->prepare("SELECT conversation_id, mensaje FROM mensajes WHERE id = ?");
    $stmt->execute([$mensajeId]);
    $msg = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$msg) {
        die("Mensaje no encontrado.");
    }
    
    $conversationId = $msg['conversation_id'];
    $textoCliente = $msg['mensaje'] ?? '';

    if ($textoCliente === '') {
        die("El cliente no envió texto válido.");
    }

    // 3. Consultar a Gemini (cliente compartido en gemini.php)
    $ia = gemini_generar($textoCliente, [
        'sistema' => 'Eres el asistente de atención al cliente de Mokka Café & Panadería. '
                   . 'Responde de forma amable, artesanal y muy concisa al mensaje del cliente. '
                   . 'No inventes precios ni horarios; si no los sabes, invita a confirmarlos por WhatsApp.',
        'max_tokens' => 512,
    ]);
    if (!$ia['ok']) {
        die('Error Gemini: ' . e($ia['error']));
    }
    $respuesta = $ia['texto'];

    // 4. Enviar la respuesta generada a Instagram
    $url = "https://graph.facebook.com/v17.0/{$conversationId}/messages?access_token=" . urlencode($accessToken);
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query(['message' => $respuesta]));
    $result = curl_exec($ch);
    
    if (curl_errno($ch)) {
        die('Error CURL (Instagram): ' . curl_error($ch));
    }
    curl_close($ch);

    $resultData = json_decode($result, true);
    if (isset($resultData['error'])) {
        die('Error API (Instagram): ' . $resultData['error']['message']);
    }

    // 5. Actualizar la base de datos con la respuesta de la IA
    $stmt = $db->prepare("UPDATE mensajes SET respuesta = ? WHERE id = ?");
    $stmt->execute([$respuesta, $mensajeId]);

    header("Location: index.php");
    exit;
}