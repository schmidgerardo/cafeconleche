<?php
// lib/chat_basico.php · Asistente en modo básico: preguntas frecuentes + consultas reales al catálogo MySQL.
// No usa ninguna API externa. Nunca inventa precios ni disponibilidad: todo sale de las tablas.
require_once __DIR__ . '/cfg.php';

function chat_norm($s) {
    $s = (string)$s;
    $s = function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
    $s = strtr($s, array('á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n'));
    $s = preg_replace('/[^a-z0-9]+/', ' ', $s);
    return trim($s);
}

function chat_vacias() {
    return array('con', 'del', 'las', 'los', 'una', 'por', 'para', 'sin', 'cafe', 'pedido', 'que', 'tiene');
}

function chat_tokens($norm) {
    $out = array();
    foreach (explode(' ', $norm) as $t) {
        if (strlen($t) >= 3 && !in_array($t, chat_vacias(), true)) $out[$t] = true;
    }
    return array_keys($out);
}

function chat_contiene($norm, $lista) {
    foreach ($lista as $w) {
        if (strpos($norm, $w) !== false) return true;
    }
    return false;
}

function chat_pide_humano($mensaje) {
    $n = chat_norm($mensaje);
    return chat_contiene($n, array('operador', 'humano', 'asesor', 'encargado', 'hablar con una persona', 'hablar con alguien',
        'atencion al cliente', 'queja', 'reclamo'));
}

function chat_texto_humano() {
    $wa = defined('WHATSAPP_NUMBER') ? WHATSAPP_NUMBER : '';
    return 'Con gusto te comunico con el equipo de Mokka Café.' . ($wa !== '' ? ' Para atención directa escríbenos por WhatsApp: https://wa.me/' . $wa : '')
        . ' Tu consulta quedó registrada para que el equipo la revise.';
}

function chat_ia_pausada($db) {
    return (int)cfg_get($db, 'gemini_pausa_hasta', '0') > time();
}

function chat_ia_pausar($db, $segundos) {
    cfg_set($db, 'gemini_pausa_hasta', (string)(time() + (int)$segundos));
}

function chat_precio_texto($p, $tasa) {
    if (!empty($p['consultar_precio']) || (float)$p['precio'] <= 0) return 'precio por consultar';
    $t = '$' . number_format((float)$p['precio'], 2, '.', '');
    if ($tasa > 0) $t .= ' (≈ Bs. ' . number_format((float)$p['precio'] * $tasa, 2, ',', '.') . ')';
    return $t;
}

function chat_disponible($p) {
    return !(!empty($p['controla_stock']) && (int)$p['stock'] <= 0);
}

function chat_corto($s, $max) {
    $s = trim(preg_replace('/\s+/', ' ', strip_tags((string)$s)));
    if (function_exists('mb_strlen') && mb_strlen($s, 'UTF-8') > $max) return mb_substr($s, 0, $max, 'UTF-8') . '…';
    return $s;
}

function chat_basico_responder($db, $mensaje) {
    $n = chat_norm($mensaje);
    if ($n === '') return 'Escribe tu consulta y con gusto te ayudo.';

    // 1) Preguntas frecuentes configuradas en el CRM.
    try {
        $faqs = $db->query('SELECT palabras, respuesta FROM chatbot_faq WHERE activo = 1 ORDER BY orden, id')->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $faqs = array();
    }
    $mejor = null;
    $mejorN = 0;
    foreach ($faqs as $f) {
        $c = 0;
        foreach (explode(',', (string)$f['palabras']) as $w) {
            $w = chat_norm($w);
            if ($w !== '' && strpos($n, $w) !== false) $c++;
        }
        if ($c > $mejorN) { $mejorN = $c; $mejor = $f; }
    }
    if ($mejor) return (string)$mejor['respuesta'];

    // 2) Catálogo real.
    $productos = $db->query('SELECT p.id, p.nombre, p.descripcion, p.ingredientes, p.precio, p.consultar_precio, p.destacado,
            p.controla_stock, p.stock, c.nombre AS categoria
        FROM productos p JOIN categorias c ON c.id = p.categoria_id
        WHERE p.activo = 1 AND c.activo = 1 ORDER BY c.orden, p.destacado DESC, p.id')->fetchAll(PDO::FETCH_ASSOC);
    $tasa = function_exists('getTasaBCV') ? (float)getTasaBCV() : 0.0;

    $tokens = chat_tokens($n);
    if (count($tokens) === 0 && preg_match('/^(hola|buenas|buenos|hey|saludos)/', $n)) {
        return 'Hola, soy el asistente de Mokka Café. Puedo ayudarte con el menú, precios, ingredientes, disponibilidad y recomendaciones. ¿Qué te provoca hoy?';
    }

    $quiereIng = chat_contiene($n, array('ingrediente', 'lleva', 'contiene', 'trae', 'hecho con', 'alergen'));
    $quierePrecio = chat_contiene($n, array('precio', 'cuesta', 'cuanto', 'vale', 'costo', 'valor'));
    $quiereDisp = chat_contiene($n, array('disponib', 'tienen', 'queda', 'hay '));

    // 3) ¿Menciona uno o varios productos?
    $coinc = array();
    $mejorRatio = 0.0;
    foreach ($productos as $p) {
        $nt = chat_tokens(chat_norm($p['nombre']));
        if (!$nt) continue;
        $hit = 0;
        foreach ($nt as $t) {
            if (strpos($n, $t) !== false) $hit++;
        }
        if ($hit === 0) continue;
        $ratio = $hit / count($nt);
        if ($ratio < 0.5) continue;
        if ($ratio > $mejorRatio) { $mejorRatio = $ratio; $coinc = array(); }
        if ($ratio === $mejorRatio) $coinc[] = $p;
    }
    if ($coinc) {
        $coinc = array_slice($coinc, 0, 4);
        $lineas = array();
        foreach ($coinc as $p) {
            $disp = chat_disponible($p) ? 'disponible' : 'agotado por ahora';
            if ($quiereIng) {
                $ing = chat_corto($p['ingredientes'], 220);
                if ($ing === '') $ing = chat_corto($p['descripcion'], 160);
                $lineas[] = '• ' . $p['nombre'] . ': ' . ($ing !== '' ? $ing : 'aún no tengo sus ingredientes registrados.');
            } elseif ($quierePrecio) {
                $lineas[] = '• ' . $p['nombre'] . ': ' . chat_precio_texto($p, $tasa) . ' (' . $disp . ')';
            } elseif ($quiereDisp) {
                $lineas[] = '• ' . $p['nombre'] . ': ' . $disp;
            } else {
                $d = chat_corto($p['descripcion'], 140);
                $lineas[] = '• ' . $p['nombre'] . ' — ' . chat_precio_texto($p, $tasa) . ($d !== '' ? '. ' . $d : '') . ' (' . $disp . ')';
            }
        }
        return implode("\n", $lineas) . "\n\nPuedes añadirlo al pedido desde el menú con «Ver detalles».";
    }

    // 4) Categoría completa.
    $porCat = array();
    foreach ($productos as $p) $porCat[$p['categoria']][] = $p;
    foreach ($porCat as $cat => $lista) {
        $ct = chat_tokens(chat_norm($cat));
        if (!$ct) continue;
        $todas = true;
        foreach ($ct as $t) { if (strpos($n, $t) === false) { $todas = false; break; } }
        if ($todas) {
            $lineas = array();
            foreach (array_slice($lista, 0, 8) as $p) $lineas[] = '• ' . $p['nombre'] . ' — ' . chat_precio_texto($p, $tasa);
            return 'En ' . $cat . ' tenemos:' . "\n" . implode("\n", $lineas);
        }
    }

    // 5) Recomendaciones.
    if (chat_contiene($n, array('recomiend', 'sugier', 'que pido', 'que me', 'popular', 'mejor', 'destacad'))) {
        $rec = array();
        foreach ($productos as $p) { if (!empty($p['destacado']) && chat_disponible($p)) $rec[] = $p; }
        if (!$rec) { foreach ($productos as $p) { if (chat_disponible($p)) $rec[] = $p; } }
        $rec = array_slice($rec, 0, 4);
        if ($rec) {
            $lineas = array();
            foreach ($rec as $p) $lineas[] = '• ' . $p['nombre'] . ' — ' . chat_precio_texto($p, $tasa);
            return "Te recomiendo:\n" . implode("\n", $lineas);
        }
    }

    // 6) Menú / categorías.
    if (chat_contiene($n, array('menu', 'carta', 'categoria', 'que tienen', 'que venden', 'que hay'))) {
        if ($porCat) {
            $lineas = array();
            foreach ($porCat as $cat => $lista) $lineas[] = '• ' . $cat . ' (' . count($lista) . ' productos)';
            return "Estas son nuestras categorías:\n" . implode("\n", $lineas) . "\n\nEscribe el nombre de una categoría o de un producto para ver más.";
        }
    }

    // 7) Horario / ubicación.
    if (chat_contiene($n, array('horario', 'abierto', 'abren', 'cierran', 'ubicacion', 'direccion', 'donde estan'))) {
        $partes = array();
        $partes[] = cfg_get($db, 'abierto', '1') === '1' ? 'Estamos recibiendo pedidos.' : 'En este momento el local figura como cerrado.';
        $h = function_exists('mokka_horario_texto') ? mokka_horario_texto() : trim(cfg_get($db, 'horario', ''));
        $d = trim(cfg_get($db, 'direccion', ''));
        if ($h !== '') $partes[] = 'Horario: ' . $h . '.';
        if ($d !== '') $partes[] = 'Dirección: ' . $d . '.';
        return implode(' ', $partes);
    }

    // 8) Cómo pedir / pagar.
    if (chat_contiene($n, array('pedido', 'ordenar', 'pedir', 'comprar', 'pagar', 'delivery', 'pago'))) {
        return 'Puedo recomendarte productos y añadirlos a tu carrito desde esta misma conversación. '
             . 'Cuando quieras comprar, dime «confirmar pedido»: el servidor validará precios, stock y opciones antes de registrar la orden. '
             . 'No confirmo pagos ni compras solo con un mensaje.';
    }

    return 'No encontré eso en el menú. Puedo ayudarte con productos, precios, ingredientes, disponibilidad, recomendaciones y horario. '
         . 'Si prefieres hablar con el equipo, escribe «operador».';
}

function chat_detectar_intencion($mensaje) {
    $n = chat_norm($mensaje);
    if (chat_pide_humano($mensaje)) return 'operador';
    if (chat_contiene($n, array(
        'confirmar pedido', 'confirmar el pedido', 'cerrar el pedido', 'finalizar pedido', 'terminar pedido',
        'hacer el pedido', 'completar la compra', 'ir a pagar', 'pagar ahora', 'checkout',
    ))) return 'checkout';
    if (chat_contiene($n, array('precio', 'cuesta', 'cuanto', 'ingrediente', 'lleva', 'contiene', 'horario', 'ubicacion', 'direccion', 'alergen'))) {
        return 'info';
    }
    if (chat_contiene($n, array('recomiend', 'sugier', 'que pido', 'que me aconsejas', 'popular', 'destacad'))) return 'recomendar';
    if (chat_contiene($n, array('agrega', 'agregar', 'anade', 'añade', 'ponme', 'sumalo', 'al carrito', 'me das', 'me pones', 'quiero un', 'quiero una', 'dame un', 'dame una'))) {
        return 'agregar';
    }
    if (preg_match('/\b(quiero|dame|pedire|vamos a pedir|me gustaria)\b/', $n)) return 'agregar';
    return 'info';
}

function chat_requiere_opciones($p) {
    if (empty($p['grupos']) || !is_array($p['grupos'])) return false;
    foreach ($p['grupos'] as $g) {
        if (!empty($g['obligatorio'])) return true;
    }
    return false;
}

function chat_producto_publico($p) {
    return array(
        'id' => (int)$p['id'],
        'nombre' => $p['nombre'],
        'precio' => (float)$p['precio'],
        'consultar_precio' => !empty($p['consultar_precio']),
        'disponible' => chat_disponible($p),
        'requiere_opciones' => chat_requiere_opciones($p),
        'grupos' => isset($p['grupos']) && is_array($p['grupos']) ? $p['grupos'] : array(),
        'descripcion' => chat_corto(isset($p['descripcion']) ? $p['descripcion'] : '', 160),
    );
}

function chat_cargar_catalogo($db) {
    $productos = $db->query('SELECT p.id, p.nombre, p.descripcion, p.ingredientes, p.precio, p.consultar_precio, p.destacado,
            p.controla_stock, p.stock, c.nombre AS categoria
        FROM productos p JOIN categorias c ON c.id = p.categoria_id
        WHERE p.activo = 1 AND c.activo = 1 ORDER BY c.orden, p.destacado DESC, p.id')->fetchAll(PDO::FETCH_ASSOC);
    $ids = array();
    foreach ($productos as $p) $ids[] = (int)$p['id'];
    $grupos = function_exists('mokka_grupos_por_producto') ? mokka_grupos_por_producto($db, $ids) : array();
    foreach ($productos as $i => $p) {
        $productos[$i]['grupos'] = isset($grupos[(int)$p['id']]) ? $grupos[(int)$p['id']] : array();
    }
    return $productos;
}

function chat_coincidencias($productos, $mensaje) {
    $n = chat_norm($mensaje);
    $coinc = array();
    $mejorRatio = 0.0;
    foreach ($productos as $p) {
        $nt = chat_tokens(chat_norm($p['nombre']));
        if (!$nt) continue;
        $hit = 0;
        foreach ($nt as $t) {
            if (strpos($n, $t) !== false) $hit++;
        }
        if ($hit === 0) continue;
        $ratio = $hit / count($nt);
        if ($ratio < 0.5) continue;
        if ($ratio > $mejorRatio) { $mejorRatio = $ratio; $coinc = array(); }
        if ($ratio === $mejorRatio) $coinc[] = $p;
    }
    return array_slice($coinc, 0, 5);
}

function chat_destacados($productos, $max) {
    $rec = array();
    foreach ($productos as $p) {
        if (!empty($p['destacado']) && chat_disponible($p) && empty($p['consultar_precio'])) $rec[] = $p;
    }
    if (!$rec) {
        foreach ($productos as $p) {
            if (chat_disponible($p) && empty($p['consultar_precio'])) $rec[] = $p;
        }
    }
    return array_slice($rec, 0, $max);
}

/**
 * Extrae el marcador de control que Gemini (o el modo básico) puede añadir al final.
 * Formato: [[MOKKA|intent=agregar|add=12:1,15:2|checkout=0|human=0]]
 * Devuelve [texto_limpio, datos].
 */
function chat_parsear_marcador($texto) {
    $datos = array('intent' => '', 'add' => array(), 'checkout' => false, 'human' => false);
    $texto = (string)$texto;
    if (!preg_match('/\[\[MOKKA\|([^\]]*)\]\]/u', $texto, $m)) {
        return array(trim($texto), $datos);
    }
    $limpio = trim(preg_replace('/\[\[MOKKA\|[^\]]*\]\]/u', '', $texto));
    $partes = explode('|', $m[1]);
    foreach ($partes as $parte) {
        $parte = trim($parte);
        if ($parte === '') continue;
        $eq = strpos($parte, '=');
        if ($eq === false) continue;
        $k = strtolower(trim(substr($parte, 0, $eq)));
        $v = trim(substr($parte, $eq + 1));
        if ($k === 'intent') $datos['intent'] = preg_replace('/[^a-z]/', '', strtolower($v));
        if ($k === 'checkout') $datos['checkout'] = ($v === '1' || strtolower($v) === 'true');
        if ($k === 'human') $datos['human'] = ($v === '1' || strtolower($v) === 'true');
        if ($k === 'add' && $v !== '') {
            foreach (explode(',', $v) as $par) {
                $par = trim($par);
                if ($par === '') continue;
                $bits = preg_split('/[:x]/i', $par);
                $id = isset($bits[0]) ? (int)$bits[0] : 0;
                $qty = isset($bits[1]) ? (int)$bits[1] : 1;
                if ($id > 0) {
                    if ($qty < 1) $qty = 1;
                    if ($qty > 50) $qty = 50;
                    $datos['add'][] = array('id' => $id, 'qty' => $qty);
                }
            }
        }
    }
    return array($limpio, $datos);
}
