<?php
// api.php - Endpoints AJAX (café + chatbot de órdenes)
define('MOKKA_API_MODE', true);
ini_set('display_errors', '0');
require_once 'config.php';
require_once __DIR__ . '/lib/seguridad.php';
require_once __DIR__ . '/lib/pedidos.php';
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

/** Exige POST, mismo origen, cabecera propia y token firmado vigente. */
function exigir_post_seguro($db) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') responder(['ok' => false, 'error' => 'Método no permitido.'], 405);
    if (!origen_valido()) responder(['ok' => false, 'error' => 'Origen no permitido.'], 403);
    if ((isset($_SERVER['HTTP_X_REQUESTED_WITH']) ? $_SERVER['HTTP_X_REQUESTED_WITH'] : '') !== 'mokka') {
        responder(['ok' => false, 'error' => 'Solicitud no válida.'], 403);
    }
    $t = isset($_SERVER['HTTP_X_MOKKA_TOKEN']) ? $_SERVER['HTTP_X_MOKKA_TOKEN'] : '';
    if (!validar_token($db, $t)) {
        responder(['ok' => false, 'error' => 'La sesión de pedido venció. Inténtalo de nuevo.', 'token_vencido' => true], 401);
    }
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
        $idsMenu = array();
        foreach ($categorias as &$c) {
            $st = $db->prepare("SELECT id, nombre, descripcion, precio, consultar_precio FROM productos WHERE categoria_id = ? AND activo = 1 ORDER BY destacado DESC, id");
            $st->execute([$c['id']]);
            $c['productos'] = $st->fetchAll();
            foreach ($c['productos'] as $prod) $idsMenu[] = (int)$prod['id'];
        }
        unset($c);
        $gruposMenu = mokka_grupos_por_producto($db, $idsMenu);
        foreach ($categorias as &$c) {
            foreach ($c['productos'] as &$prod) {
                $prod['grupos'] = isset($gruposMenu[(int)$prod['id']]) ? $gruposMenu[(int)$prod['id']] : array();
            }
            unset($prod);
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
            // Solo métodos activos y SIN datos de cobro: esos se entregan después de crear la orden.
            'metodos' => array_values(array_filter(metodos_pago_publicos($db), function ($m) { return !empty($m['activo']); })),
            'tasa' => getTasaBCV(),
            'abierto' => getConfig('abierto', '1') === '1',
            'horario' => getConfig('horario', ''),
        ]);

    // Un solo asistente: Gemini o modo básico, con acciones de carrito validadas contra MySQL.
    case 'chat_asistente':
    case 'chat_novedades':
        if (!is_array($input)) responder(['ok' => false, 'error' => 'Solicitud inválida.'], 400);
        require_once __DIR__ . '/lib/chat_asistente.php';
        $db = getDB();
        $claveChat = hash_clave($db, ip_cliente());
        if ($action === 'chat_novedades') {
            if (!permitir_intento($db, 'chat_poll', $claveChat, 180, 600)) {
                responder(['ok' => false, 'error' => 'Demasiadas consultas seguidas. Espera unos minutos e inténtalo de nuevo.'], 429);
            }
        } elseif (!permitir_intento($db, 'chat', $claveChat, 40, 600)) {
            responder(['ok' => false, 'error' => 'Demasiadas consultas seguidas. Espera unos minutos e inténtalo de nuevo.'], 429);
        }
        $rChat = ($action === 'chat_novedades') ? chat_novedades_manejar($db, $input) : chat_asistente_manejar($db, $input);
        responder($rChat['body'], $rChat['http']);

    case 'guardar_pedido':
        if (!is_array($input)) responder(['ok' => false, 'error' => 'Solicitud inválida'], 400);
        $origen = ($input['origen'] ?? '') === 'chatbot' ? 'chatbot' : 'web';
        responder(guardarPedido($input, $origen));

    case 'token':
        responder(['ok' => true, 'token' => emitir_token(getDB())]);

    case 'subir_comprobante':
        $db = getDB();
        exigir_post_seguro($db);
        $claveCap = hash_clave($db, ip_cliente());
        if (!permitir_intento($db, 'pago', $claveCap, 30, 600)) {
            responder(['ok' => false, 'error' => 'Demasiados intentos seguidos. Espera unos minutos.'], 429);
        }
        responder(guardar_comprobante($db, $_POST, $_FILES));

    case 'crear_pedido':
    case 'recotizar':
    case 'reportar_pago':
        $db = getDB();
        exigir_post_seguro($db);
        if (!is_array($input)) responder(['ok' => false, 'error' => 'Solicitud inválida.'], 400);
        $claveIp = hash_clave($db, ip_cliente());
        $tasaActual = getTasaBCV();
        if ($tasaActual <= 0) $tasaActual = refrescarTasaSiHaceFalta();

        if ($action === 'crear_pedido') {
            if (!permitir_intento($db, 'pedido', $claveIp, 12, 600)) {
                responder(['ok' => false, 'error' => 'Demasiados intentos seguidos. Espera unos minutos o escríbenos por WhatsApp.'], 429);
            }
            $origenPedido = (isset($input['origen']) && $input['origen'] === 'chatbot') ? 'chatbot' : 'web';
            responder(crear_pedido($db, $input, $origenPedido, [
                'tasa' => $tasaActual,
                'idem' => isset($input['idem']) ? (string)$input['idem'] : '',
                'extras' => true,               // existencias, transacción e historial
                'opciones_flexibles' => false,  // el frontend pide opciones obligatorias
            ]));
        }

        if (!permitir_intento($db, 'pago', $claveIp, 30, 600)) {
            responder(['ok' => false, 'error' => 'Demasiados intentos seguidos. Espera unos minutos.'], 429);
        }
        $pedidoId = (int)(isset($input['pedido_id']) ? $input['pedido_id'] : 0);
        $codigoPedido = (string)(isset($input['codigo']) ? $input['codigo'] : '');
        if ($action === 'recotizar') {
            responder(recotizar_pedido($db, $pedidoId, $codigoPedido, $tasaActual));
        }
        responder(reportar_pago($db, $pedidoId, $codigoPedido, (string)(isset($input['referencia']) ? $input['referencia'] : '')));

    case 'perfil_actual':
    case 'perfil_registro':
    case 'perfil_entrar':
    case 'perfil_guardar':
    case 'perfil_salir':
        require_once __DIR__ . '/lib/perfiles.php';
        $db = getDB();
        exigir_post_seguro($db);
        if (!is_array($input)) $input = array();
        $claveIp = hash_clave($db, ip_cliente());
        if ($action === 'perfil_actual') {
            responder(array('ok' => true, 'perfil' => perfil_actual($db)));
        }
        if ($action === 'perfil_salir') {
            perfil_cerrar_sesion();
            responder(array('ok' => true, 'perfil' => null));
        }
        if ($action === 'perfil_entrar' || $action === 'perfil_registro') {
            if (intentos_contar($db, 'perfil', $claveIp, 900) >= 8) {
                responder(array('ok' => false, 'error' => 'Demasiados intentos. Espera unos minutos e inténtalo de nuevo.'), 429);
            }
        }
        if ($action === 'perfil_registro') {
            $rPerfil = perfil_registrar($db, $input);
        } elseif ($action === 'perfil_entrar') {
            $rPerfil = perfil_entrar($db, $input);
        } else {
            $rPerfil = perfil_guardar($db, $input);
        }
        if (!$rPerfil['ok'] && ($action === 'perfil_entrar' || $action === 'perfil_registro')) {
            intentos_registrar($db, 'perfil', $claveIp);
        }
        responder($rPerfil, !empty($rPerfil['ok']) ? 200 : 400);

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
