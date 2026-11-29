<?php
// lib/chat_asistente.php · Un solo hilo conversacional: Gemini (o modo básico) + acciones de carrito validadas en MySQL.
require_once __DIR__ . '/chat_basico.php';
require_once __DIR__ . '/pedidos.php';
require_once __DIR__ . '/cfg.php';

function chat_session_id($raw) {
    $s = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$raw);
    if ($s === '') $s = bin2hex(random_bytes(16));
    return substr($s, 0, 80);
}

function chat_asegurar_conversacion($db, $sessionId) {
    $st = $db->prepare("INSERT INTO chatbot_conversaciones (session_id, canal) VALUES (?, 'web')
        ON DUPLICATE KEY UPDATE ultima_actividad = CURRENT_TIMESTAMP");
    $st->execute(array($sessionId));
}

function chat_estado($db, $sessionId) {
    $st = $db->prepare('SELECT estado FROM chatbot_conversaciones WHERE session_id = ?');
    $st->execute(array($sessionId));
    $e = (string)$st->fetchColumn();
    return $e !== '' ? $e : 'ia';
}

function chat_guardar_mensaje($db, $sessionId, $rol, $texto) {
    $db->prepare('INSERT INTO chatbot_mensajes (session_id, rol, contenido) VALUES (?, ?, ?)')->execute(array($sessionId, $rol, $texto));
    $id = (int)$db->lastInsertId();
    $db->prepare('UPDATE chatbot_conversaciones SET ultima_actividad = CURRENT_TIMESTAMP WHERE session_id = ?')->execute(array($sessionId));
    return $id;
}

function chat_indexar_catalogo($productos) {
    $porId = array();
    foreach ($productos as $p) $porId[(int)$p['id']] = $p;
    return $porId;
}

function chat_carrito_contexto($carrito, $porId) {
    if (!is_array($carrito) || !$carrito) return 'CARRITO DEL CLIENTE: vacío.';
    $lineas = array();
    foreach ($carrito as $it) {
        if (!is_array($it)) continue;
        $id = (int)(isset($it['id']) ? $it['id'] : 0);
        if ($id <= 0 || !isset($porId[$id])) continue;
        $qty = (int)(isset($it['qty']) ? $it['qty'] : 1);
        if ($qty < 1) $qty = 1;
        if ($qty > 50) $qty = 50;
        $lineas[] = '- id ' . $id . ' · ' . $porId[$id]['nombre'] . ' ×' . $qty;
    }
    if (!$lineas) return 'CARRITO DEL CLIENTE: vacío (los ids enviados no coinciden con el catálogo).';
    return "CARRITO DEL CLIENTE (solo contexto; no inventes ids ni precios):\n" . implode("\n", $lineas);
}

function chat_contexto_catalogo($productos, $promos, $carritoTexto) {
    $tasa = function_exists('getTasaBCV') ? (float)getTasaBCV() : 0.0;
    $ctx = "CATÁLOGO ACTUAL DE MOKKA CAFÉ (fuente: MySQL en tiempo real). Usa SOLO estos ids:\n";
    foreach ($productos as $p) {
        $precio = !empty($p['consultar_precio']) ? 'Precio por consultar' : '$' . number_format((float)$p['precio'], 2, '.', '');
        $disp = chat_disponible($p) ? 'disponible' : 'agotado';
        $opc = chat_requiere_opciones($p) ? ' | requiere_opciones=sí' : '';
        $ctx .= '- id:' . (int)$p['id'] . ' | ' . $p['nombre'] . ' | Cat: ' . $p['categoria'] . ' | ' . $precio . ' | ' . $disp . $opc
            . ' | Desc: ' . strip_tags((string)$p['descripcion']) . ' | Ing: ' . strip_tags((string)$p['ingredientes']) . "\n";
    }
    $ctx .= "PROMOCIONES ACTIVAS:\n";
    foreach ($promos as $p) {
        $ctx .= '- promo-' . $p['id'] . ' | ' . $p['nombre'] . ' | $' . number_format((float)$p['precio'], 2) . ' | ' . strip_tags((string)$p['descripcion']) . "\n";
    }
    $abierto = function_exists('getConfig') ? getConfig('abierto', '1') : '1';
    $horario = function_exists('mokka_horario_texto') ? mokka_horario_texto() : (function_exists('getConfig') ? getConfig('horario', 'No especificado') : '');
    $dir = function_exists('getConfig') ? getConfig('direccion', 'No especificada') : '';
    $ctx .= 'Estado del local: ' . ($abierto === '1' ? 'abierto' : 'cerrado') . '. Horario: ' . $horario . '. Dirección: ' . $dir . '. Tasa BCV: ' . number_format($tasa, 2) . " Bs/USD.\n";
    $ctx .= $carritoTexto . "\n";
    $ctx .= "REGLAS: nunca inventes ids, precios ni disponibilidad. No confirmes que el pedido quedó registrado ni que el pago se recibió. "
        . "Eso solo ocurre cuando el servidor crea la orden. Si el cliente solo pregunta, no agregues al carrito. "
        . "Si pide comprar, indícale que confirmará datos (cédula, teléfono, pago) en esta misma ventana.\n"
        . "Al FINAL, en una sola línea que el cliente no necesita leer, escribe exactamente un marcador con ids reales del catálogo:\n"
        . "[[MOKKA|intent=info|add=|checkout=0|human=0]]\n"
        . "intent: info, recomendar, agregar, checkout u operador. "
        . "add: id:cantidad separados por coma (ej 12:1,15:2) SOLO si el cliente pidió agregar y el producto está disponible, tiene precio y NO requiere opciones. "
        . "checkout=1 solo si el cliente quiere cerrar la compra. human=1 si pide un operador.";
    return $ctx;
}

function chat_publicar_productos($lista) {
    $out = array();
    foreach ($lista as $p) $out[] = chat_producto_publico($p);
    return $out;
}

function chat_acciones_desde($intent, $marcador, $coincidencias, $destacados, $porId) {
    $acciones = array();
    if (!empty($marcador['human']) || $intent === 'operador') {
        $acciones[] = array('tipo' => 'derivar_operador');
        return $acciones;
    }
    $adds = array();
    $quiereAgregar = ($intent === 'agregar' || (isset($marcador['intent']) && $marcador['intent'] === 'agregar'));
    if ($quiereAgregar && !empty($marcador['add'])) {
        foreach ($marcador['add'] as $a) {
            $id = (int)$a['id'];
            if (!isset($porId[$id])) continue;
            $p = $porId[$id];
            if (!chat_disponible($p) || !empty($p['consultar_precio']) || chat_requiere_opciones($p)) {
                $acciones[] = array('tipo' => 'sugerir_productos', 'productos' => array(chat_producto_publico($p)));
                continue;
            }
            $adds[] = array('tipo' => 'agregar_carrito', 'producto' => chat_producto_publico($p), 'qty' => (int)$a['qty']);
        }
    }
    if ($intent === 'agregar' && !$adds && $coincidencias) {
        if (count($coincidencias) === 1) {
            $p = $coincidencias[0];
            if (chat_disponible($p) && empty($p['consultar_precio']) && !chat_requiere_opciones($p)) {
                $adds[] = array('tipo' => 'agregar_carrito', 'producto' => chat_producto_publico($p), 'qty' => 1);
            } else {
                $acciones[] = array('tipo' => 'sugerir_productos', 'productos' => chat_publicar_productos(array($p)));
            }
        } else {
            $acciones[] = array('tipo' => 'sugerir_productos', 'productos' => chat_publicar_productos($coincidencias));
        }
    }
    foreach ($adds as $a) $acciones[] = $a;
    if ($intent === 'recomendar' || ($intent === 'info' && $coincidencias)) {
        $lista = $coincidencias ? $coincidencias : $destacados;
        if ($lista) $acciones[] = array('tipo' => 'sugerir_productos', 'productos' => chat_publicar_productos($lista));
    }
    if (!empty($marcador['checkout']) || $intent === 'checkout') {
        $acciones[] = array('tipo' => 'iniciar_checkout');
    }
    return $acciones;
}

function chat_asistente_manejar($db, $input) {
    $mensaje = trim((string)(isset($input['mensaje']) ? $input['mensaje'] : ''));
    $sessionId = chat_session_id(isset($input['session_id']) ? $input['session_id'] : '');
    if ($mensaje === '' || (function_exists('mb_strlen') ? mb_strlen($mensaje) : strlen($mensaje)) > 1200) {
        return array('http' => 422, 'body' => array('ok' => false, 'error' => 'Escribe una consulta de hasta 1.200 caracteres.'));
    }
    chat_asegurar_conversacion($db, $sessionId);
    $estadoConv = chat_estado($db, $sessionId);

    $productos = chat_cargar_catalogo($db);
    $porId = chat_indexar_catalogo($productos);
    $promos = $db->query('SELECT id, nombre, descripcion, precio FROM promos WHERE activo=1')->fetchAll(PDO::FETCH_ASSOC);
    $carritoTexto = chat_carrito_contexto(isset($input['carrito']) ? $input['carrito'] : array(), $porId);

    if ($estadoConv === 'operador' || $estadoConv === 'pendiente_operador' || chat_pide_humano($mensaje)) {
        if ($estadoConv !== 'operador') {
            $db->prepare("UPDATE chatbot_conversaciones SET estado = 'pendiente_operador' WHERE session_id = ?")->execute(array($sessionId));
            $estadoConv = 'pendiente_operador';
        }
        $textoHumano = $estadoConv === 'operador'
            ? 'Un miembro del equipo ya está atendiendo esta conversación. En cuanto responda, verás el mensaje aquí.'
            : chat_texto_humano();
        $idCli = chat_guardar_mensaje($db, $sessionId, 'cliente', $mensaje);
        $idAsis = chat_guardar_mensaje($db, $sessionId, 'asistente', $textoHumano);
        return array('http' => 200, 'body' => array(
            'ok' => true,
            'session_id' => $sessionId,
            'respuesta' => $textoHumano,
            'modo' => 'operador',
            'estado' => $estadoConv,
            'last_id' => max($idCli, $idAsis),
            'acciones' => array(array('tipo' => 'derivar_operador')),
        ));
    }

    $intent = chat_detectar_intencion($mensaje);
    $coinc = chat_coincidencias($productos, $mensaje);
    $destacados = chat_destacados($productos, 4);

    $respuesta = '';
    $modo = 'basico';
    $usarIA = false;
    if (function_exists('curl_init')) {
        require_once dirname(__DIR__) . '/crm/gemini.php';
        $destinoIA = gemini_destino();
        $usarIA = ($destinoIA['falta'] === '' && !chat_ia_pausada($db));
    }
    $marcador = array('intent' => $intent, 'add' => array(), 'checkout' => ($intent === 'checkout'), 'human' => false);

    if ($usarIA) {
        $hist = $db->prepare('SELECT rol, contenido FROM chatbot_mensajes WHERE session_id=? ORDER BY id DESC LIMIT 8');
        $hist->execute(array($sessionId));
        $history = array_reverse($hist->fetchAll(PDO::FETCH_ASSOC));
        $historialIA = array();
        foreach ($history as $h) {
            $historialIA[] = array('rol' => $h['rol'] === 'cliente' ? 'cliente' : 'asistente', 'texto' => $h['contenido']);
        }
        $system = 'Eres el único asistente oficial de Mokka Café en Barinas. Responde en español, cálido, breve y profesional. '
            . "Usa SOLO el catálogo. Nunca inventes precios, ids, stock, ingredientes ni horarios.\n\n"
            . chat_contexto_catalogo($productos, $promos, $carritoTexto);
        $ia = gemini_generar($mensaje, array('sistema' => $system, 'historial' => $historialIA, 'max_tokens' => 700, 'presupuesto' => 12));
        if (empty($ia['ok'])) {
            error_log('Mokka Gemini: ' . $ia['error']);
            try {
                cfg_set($db, 'gemini_ultimo_error', date('Y-m-d H:i:s') . ' · ' . $ia['error']);
                chat_ia_pausar($db, 300);
            } catch (Throwable $e) {}
        } else {
            list($respuesta, $marcadorIA) = chat_parsear_marcador($ia['texto']);
            $modo = 'ia';
            if ($marcadorIA['intent'] !== '') $marcador['intent'] = $marcadorIA['intent'];
            $marcador['add'] = $marcadorIA['add'];
            $marcador['checkout'] = $marcador['checkout'] || $marcadorIA['checkout'];
            $marcador['human'] = $marcadorIA['human'];
            if ($marcador['intent'] !== '') $intent = $marcador['intent'];
        }
    }
    if ($respuesta === '') {
        $respuesta = chat_basico_responder($db, $mensaje);
        $modo = 'basico';
        $marcador['add'] = array();
        $marcador['checkout'] = ($intent === 'checkout');
    }

    $acciones = chat_acciones_desde($intent, $marcador, $coinc, $destacados, $porId);
    foreach ($acciones as $ac) {
        if ($ac['tipo'] === 'derivar_operador') {
            $db->prepare("UPDATE chatbot_conversaciones SET estado = 'pendiente_operador' WHERE session_id = ?")->execute(array($sessionId));
            $estadoConv = 'pendiente_operador';
            if (strpos(chat_norm($respuesta), 'operador') === false && strpos(chat_norm($respuesta), 'equipo') === false) {
                $respuesta .= "\n\n" . chat_texto_humano();
            }
        }
    }

    $idCli = chat_guardar_mensaje($db, $sessionId, 'cliente', $mensaje);
    $idAsis = chat_guardar_mensaje($db, $sessionId, 'asistente', $respuesta);
    return array('http' => 200, 'body' => array(
        'ok' => true,
        'session_id' => $sessionId,
        'respuesta' => $respuesta,
        'modo' => $modo,
        'estado' => $estadoConv,
        'last_id' => max($idCli, $idAsis),
        'acciones' => $acciones,
    ));
}

function chat_novedades_manejar($db, $input) {
    $sessionId = chat_session_id(isset($input['session_id']) ? $input['session_id'] : '');
    $after = (int)(isset($input['after_id']) ? $input['after_id'] : 0);
    if ($sessionId === '') {
        return array('http' => 422, 'body' => array('ok' => false, 'error' => 'Falta la sesión.'));
    }
    $st = $db->prepare("SELECT id, rol, contenido, creado_en FROM chatbot_mensajes WHERE session_id = ? AND id > ? AND rol = 'operador' ORDER BY id ASC LIMIT 50");
    $st->execute(array($sessionId, $after));
    $mensajes = $st->fetchAll(PDO::FETCH_ASSOC);
    $last = $after;
    foreach ($mensajes as $m) {
        if ((int)$m['id'] > $last) $last = (int)$m['id'];
    }
    return array('http' => 200, 'body' => array(
        'ok' => true,
        'session_id' => $sessionId,
        'estado' => chat_estado($db, $sessionId),
        'mensajes' => $mensajes,
        'last_id' => $last,
    ));
}
