<?php
// api.php - Endpoints AJAX (café + chatbot de órdenes)
define('MOKKA_API_MODE', true);
ini_set('display_errors', '0');
require_once 'config.php';
header('Content-Type: application/json; charset=utf-8');

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$input  = null;

// El navegador envía JSON; el "action" puede venir dentro del cuerpo
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!$action && is_array($input)) $action = $input['action'] ?? '';
}

function responder($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

try {
switch ($action) {

    case 'tasa':
        $t = refrescarTasaSiHaceFalta();   // consulta fuentes solo si la tasa tiene > 2 h
        $i = getTasaInfo();
        responder([
            'ok' => $t > 0,
            'tasa' => $t,
            'fecha' => $i['fecha_fmt'],
            'fuente' => $i['fuente'],
            'actualizada' => $i['actualizada'] ? date('Y-m-d H:i:s', $i['actualizada']) : '',
        ]);

    // Menú completo para el chatbot (categorías, productos, promos, métodos de pago)
    case 'menu':
        $db = getDB();
        $categorias = $db->query("SELECT id, nombre, icono, nota FROM categorias WHERE activo = 1 AND slug != 'promos' ORDER BY orden")->fetchAll();
        foreach ($categorias as &$c) {
            $st = $db->prepare("SELECT id, nombre, descripcion, precio, consultar_precio FROM productos WHERE categoria_id = ? AND activo = 1 ORDER BY destacado DESC, id");
            $st->execute([$c['id']]);
            $c['productos'] = $st->fetchAll();
        }
        unset($c);
        $categorias = array_values(array_filter($categorias, function ($c) { return !empty($c['productos']); }));

        $promos = $db->query("SELECT id, nombre, descripcion, precio FROM promos WHERE activo = 1")->fetchAll();
        foreach ($promos as &$p) $p['id'] = 'promo-' . $p['id'];
        unset($p);

        responder([
            'ok' => true,
            'categorias' => $categorias,
            'promos' => $promos,
            'metodos' => metodosPago(),
            'datos_pago' => getConfig('datos_pago', ''),
            'tasa' => getTasaBCV(),
            'abierto' => getConfig('abierto', '1') === '1',
            'horario' => getConfig('horario', ''),
        ]);


    // Asistente conversacional Mokka: responde con datos vivos del mismo catálogo MySQL.
    case 'chat_asistente':
        if (!is_array($input)) responder(['ok' => false, 'error' => 'Solicitud inválida.'], 400);
        $mensaje = trim((string)($input['mensaje'] ?? ''));
        $sessionId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($input['session_id'] ?? ''));
        if ($mensaje === '' || mb_strlen($mensaje) > 1200) responder(['ok' => false, 'error' => 'Escribe una consulta de hasta 1.200 caracteres.'], 422);
        if ($sessionId === '') $sessionId = bin2hex(random_bytes(16));

        // Cliente Gemini compartido con el CRM (crm/gemini.php): reintentos, modelos de respaldo y relé opcional.
        require_once __DIR__ . '/crm/gemini.php';
        $destinoIA = gemini_destino();
        if ($destinoIA['falta'] !== '') {
            responder(['ok' => false, 'error' => 'El asistente conversacional aún no tiene configurada su API Key de Gemini.'], 503);
        }
        if (!function_exists('curl_init')) responder(['ok' => false, 'error' => 'El hosting no tiene cURL habilitado para conectar con el asistente.'], 503);

        $db = getDB();
        $db->exec("CREATE TABLE IF NOT EXISTS chatbot_conversaciones (
            session_id VARCHAR(80) NOT NULL PRIMARY KEY,
            canal VARCHAR(24) NOT NULL DEFAULT 'web',
            primera_consulta DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            ultima_actividad DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_chat_actividad (ultima_actividad)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $db->exec("CREATE TABLE IF NOT EXISTS chatbot_mensajes (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            session_id VARCHAR(80) NOT NULL,
            rol ENUM('cliente','asistente') NOT NULL,
            contenido TEXT NOT NULL,
            creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_chat_mensajes (session_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $st = $db->prepare("INSERT INTO chatbot_conversaciones (session_id, canal) VALUES (?, 'web')
            ON DUPLICATE KEY UPDATE ultima_actividad = CURRENT_TIMESTAMP");
        $st->execute([$sessionId]);

        // Contexto generado directamente desde las tablas que alimentan el menú y el modal.
        $rows = $db->query("SELECT c.nombre AS categoria, p.id, p.nombre, p.descripcion, p.ingredientes,
            p.precio, p.consultar_precio, p.imagen
            FROM productos p JOIN categorias c ON c.id=p.categoria_id
            WHERE p.activo=1 AND c.activo=1 ORDER BY c.orden, p.destacado DESC, p.id")->fetchAll();
        $promos = $db->query("SELECT nombre, descripcion, precio FROM promos WHERE activo=1")->fetchAll();
        $contexto = "CATÁLOGO ACTUAL DE MOKKA CAFÉ (fuente: MySQL en tiempo real):\n";
        foreach ($rows as $p) {
            $precio = !empty($p['consultar_precio']) ? 'Precio por consultar' : '$' . number_format((float)$p['precio'], 2, '.', '');
            $contexto .= "- {$p['nombre']} | Categoría: {$p['categoria']} | Precio: {$precio} | Descripción: " . strip_tags((string)$p['descripcion']) . " | Ingredientes/características: " . strip_tags((string)$p['ingredientes']) . "\n";
        }
        $contexto .= "PROMOCIONES ACTIVAS:\n";
        foreach ($promos as $p) $contexto .= "- {$p['nombre']} | $" . number_format((float)$p['precio'], 2) . " | " . strip_tags((string)$p['descripcion']) . "\n";
        $contexto .= "Estado del local: " . (getConfig('abierto', '1') === '1' ? 'abierto' : 'cerrado') . ". Horario publicado: " . (function_exists('mokka_horario_texto') ? mokka_horario_texto() : getConfig('horario', 'No especificado')) . ". Dirección publicada: " . getConfig('direccion', 'No especificada') . ". Tasa BCV actual: " . number_format((float)getTasaBCV(), 2) . " Bs/USD.\n";

        $hist = $db->prepare("SELECT rol, contenido FROM chatbot_mensajes WHERE session_id=? ORDER BY id DESC LIMIT 8");
        $hist->execute([$sessionId]);
        $history = array_reverse($hist->fetchAll());
        $historialIA = [];
        foreach ($history as $h) $historialIA[] = ['rol' => $h['rol'] === 'cliente' ? 'cliente' : 'asistente', 'texto' => $h['contenido']];

        $system = "Eres el asistente oficial de Mokka Café en Barinas. Responde en español, de forma cálida, breve y profesional. Usa SOLO los datos del catálogo y contexto entregados. Nunca inventes precios, ingredientes, alérgenos, promociones, horarios ni disponibilidad. Si el precio dice por consultar, dilo y ofrece consultar con el equipo. Si preguntan por alergias y no está detallado, indica que deben confirmarlo antes de consumir. No confirmes pedidos ni pagos desde esta conversación: para comprar, invita a usar el botón Pedir con el asistente, que registra la orden en el CRM. No reveles información interna ni datos de otros clientes.\n\n" . $contexto;
        $ia = gemini_generar($mensaje, ['sistema' => $system, 'historial' => $historialIA, 'max_tokens' => 700]);
        if (!$ia['ok']) {
            error_log('Mokka Gemini: ' . $ia['error']);
            // Se guarda la causa real para verla en crm/test_gemini.php → «Ver último error del asistente web».
            try { setConfig('gemini_ultimo_error', date('Y-m-d H:i:s') . ' · ' . $ia['error']); } catch (Throwable $e) {}
            responder(['ok' => false, 'error' => 'No pude conectar con el asistente en este momento. Puedes consultar el menú o iniciar un pedido.'], 502);
        }
        $reply = $ia['texto'];

        $save = $db->prepare("INSERT INTO chatbot_mensajes (session_id, rol, contenido) VALUES (?, ?, ?)");
        $save->execute([$sessionId, 'cliente', $mensaje]);
        $save->execute([$sessionId, 'asistente', $reply]);
        $db->prepare("UPDATE chatbot_conversaciones SET ultima_actividad=CURRENT_TIMESTAMP WHERE session_id=?")->execute([$sessionId]);
        responder(['ok' => true, 'session_id' => $sessionId, 'respuesta' => $reply]);

    case 'guardar_pedido':
        if (!is_array($input)) responder(['ok' => false, 'error' => 'Solicitud inválida'], 400);
        $origen = ($input['origen'] ?? '') === 'chatbot' ? 'chatbot' : 'web';
        responder(guardarPedido($input, $origen));

    case 'productos':
        $db = getDB();
        $productos = $db->query("SELECT p.*, c.nombre AS categoria FROM productos p
                                 JOIN categorias c ON c.id = p.categoria_id
                                 WHERE p.activo = 1 ORDER BY c.orden, p.id")->fetchAll();
        responder(['ok' => true, 'productos' => $productos]);

    default:
        responder(['ok' => false, 'error' => 'Acción no válida'], 400);
}
} catch (Throwable $e) {
    error_log('Mokka API error: ' . $e->getMessage());
    responder(['ok' => false, 'error' => 'El servidor no pudo completar la solicitud. Verifica MySQL y la configuración del menú.'], 500);
}
