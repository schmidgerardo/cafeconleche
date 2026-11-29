<?php
// lib/pedidos.php · Núcleo de las órdenes de Mokka Café.
// Funciona con cualquier PDO (MySQL en producción, SQLite en las pruebas): usa SQL estándar y
// calcula fechas en PHP. Todo el dinero se maneja en centavos enteros (lib/dinero.php).
require_once __DIR__ . '/dinero.php';
require_once __DIR__ . '/validacion.php';
require_once __DIR__ . '/cfg.php';
require_once __DIR__ . '/inventario.php';

const TIPOS_PEDIDO = ['Delivery', 'Para llevar', 'Local'];

function pedido_error($campo, $mensaje) {
    $r = ['ok' => false, 'error' => $mensaje];
    if ($campo) $r['campo'] = $campo;
    return $r;
}

function mk_lower($s) { return function_exists('mb_strtolower') ? mb_strtolower((string)$s, 'UTF-8') : strtolower((string)$s); }

// ============================================================
// MÉTODOS DE PAGO
//  moneda: 'Bs' | 'USD' | 'USDT'     ref: ¿hay que reportar una referencia?
//  datos : clave en `config` con los datos de cobro (se editan en admin_pagos.php)
//  Apple Pay y Google Pay NO están activos: requieren un procesador de pagos.
// ============================================================
function metodos_pago_base() {
    $L = 'assets/img/pay/';
    return [
        ['id' => 'pago-movil',    'nombre' => 'Pago móvil',     'grupo' => 'Bolívares', 'logo' => $L . 'pago-movil.svg',
         'moneda' => 'Bs', 'ref' => true, 'ref_label' => 'Nº de referencia', 'datos' => 'datos_pago', 'activo' => '1',
         'desc' => 'Paga desde la app de tu banco por el monto exacto en bolívares y reporta el número de referencia.'],
        ['id' => 'transferencia', 'nombre' => 'Transferencia',  'grupo' => 'Bolívares', 'logo' => $L . 'transferencia.svg',
         'moneda' => 'Bs', 'ref' => true, 'ref_label' => 'Nº de referencia', 'datos' => 'datos_transferencia', 'activo' => '1',
         'desc' => 'Transfiere el monto exacto en bolívares y reporta el número de referencia.'],
        ['id' => 'efectivo-bs',   'nombre' => 'Efectivo Bs',    'grupo' => 'Bolívares', 'logo' => $L . 'efectivo-bs.svg',
         'moneda' => 'Bs', 'ref' => false, 'ref_label' => '', 'datos' => '', 'activo' => '1',
         'desc' => 'Pagas en bolívares en efectivo al recibir o retirar tu orden.'],
        ['id' => 'punto-venta',   'nombre' => 'Punto de venta', 'grupo' => 'Bolívares', 'logo' => $L . 'punto-venta.svg',
         'moneda' => 'Bs', 'ref' => false, 'ref_label' => '', 'datos' => '', 'activo' => '1',
         'desc' => 'Pagas con tarjeta en el punto de venta al recibir o retirar tu orden.'],
        ['id' => 'zelle',         'nombre' => 'Zelle',          'grupo' => 'Divisas', 'logo' => $L . 'zelle.svg',
         'moneda' => 'USD', 'ref' => true, 'ref_label' => 'Nº de confirmación', 'datos' => 'datos_zelle', 'activo' => '1',
         'desc' => 'Envía el monto exacto en dólares por Zelle y reporta el número de confirmación.'],
        ['id' => 'efectivo-usd',  'nombre' => 'Efectivo USD',   'grupo' => 'Divisas', 'logo' => $L . 'efectivo-usd.svg',
         'moneda' => 'USD', 'ref' => false, 'ref_label' => '', 'datos' => '', 'activo' => '1',
         'desc' => 'Pagas en dólares en efectivo al recibir o retirar tu orden.'],
        ['id' => 'binance',       'nombre' => 'Binance Pay',    'grupo' => 'Criptomonedas', 'logo' => $L . 'binance.svg',
         'moneda' => 'USDT', 'ref' => true, 'ref_label' => 'ID de la transacción', 'datos' => 'datos_binance', 'activo' => '1',
         'desc' => 'Envía el monto exacto en USDT (1 USDT = 1 USD) y reporta el ID de la transacción.'],
        ['id' => 'okx',           'nombre' => 'OKX Pay',        'grupo' => 'Criptomonedas', 'logo' => $L . 'okx.svg',
         'moneda' => 'USDT', 'ref' => true, 'ref_label' => 'ID de la transacción', 'datos' => 'datos_okx', 'activo' => '1',
         'desc' => 'Envía el monto exacto en USDT (1 USDT = 1 USD) y reporta el ID de la transacción.'],
        ['id' => 'bybit',         'nombre' => 'Bybit Pay',      'grupo' => 'Criptomonedas', 'logo' => $L . 'bybit.svg',
         'moneda' => 'USDT', 'ref' => true, 'ref_label' => 'ID de la transacción', 'datos' => 'datos_bybit', 'activo' => '1',
         'desc' => 'Envía el monto exacto en USDT (1 USDT = 1 USD) y reporta el ID de la transacción.'],
        ['id' => 'apple-pay',     'nombre' => 'Apple Pay',      'grupo' => 'Billeteras digitales', 'logo' => $L . 'apple-pay.svg',
         'moneda' => 'USD', 'ref' => false, 'ref_label' => '', 'datos' => '', 'activo' => '0',
         'desc' => 'Próximamente: requiere un procesador de pagos.'],
        ['id' => 'google-pay',    'nombre' => 'Google Pay',     'grupo' => 'Billeteras digitales', 'logo' => $L . 'google-pay.svg',
         'moneda' => 'USD', 'ref' => false, 'ref_label' => '', 'datos' => '', 'activo' => '0',
         'desc' => 'Próximamente: requiere un procesador de pagos.'],
    ];
}

/** Catálogo con el estado activo/inactivo configurado en el admin (clave metodo_<id>_activo). */
function metodos_pago($db) {
    $out = [];
    foreach (metodos_pago_base() as $m) {
        $m['activo'] = (cfg_get($db, 'metodo_' . $m['id'] . '_activo', $m['activo']) === '1');
        // Apple Pay / Google Pay: no se activan por configuración; exigen integrar un procesador de pagos (MOKKA_PROCESADOR_PAGOS).
        if (in_array($m['id'], ['apple-pay', 'google-pay'], true) && !defined('MOKKA_PROCESADOR_PAGOS')) $m['activo'] = false;
        $out[] = $m;
    }
    return $out;
}

/** Lista pública para el navegador (SIN datos de cobro). */
function metodos_pago_publicos($db) {
    $out = [];
    foreach (metodos_pago($db) as $m) {
        unset($m['datos']);
        $out[] = $m;
    }
    return $out;
}

function buscar_metodo($db, $nombre) {
    $n = mk_lower(trim((string)$nombre));
    foreach (metodos_pago($db) as $m) {
        if (mk_lower($m['nombre']) === $n) return $m;
    }
    return null;
}

// ============================================================
// OPCIONES POR PRODUCTO (tamaño, leche, extras...). Se editan en admin_opciones.php
// ============================================================
function resolver_opciones($db, $productoId, $ids, $estricto, $nombreProducto) {
    $st = $db->prepare('SELECT id, nombre, tipo, obligatorio FROM producto_grupos WHERE producto_id = ? AND activo = 1 ORDER BY orden, id');
    $st->execute([(int)$productoId]);
    $grupos = $st->fetchAll(PDO::FETCH_ASSOC);

    if (!$grupos) {
        if ($ids) return [[], 0, 'Las opciones de "' . $nombreProducto . '" cambiaron. Actualiza la página e inténtalo de nuevo.'];
        return [[], 0, null];
    }

    $mapa = [];
    $porGrupo = [];
    foreach ($grupos as $g) {
        $porGrupo[(int)$g['id']] = 0;
        $sv = $db->prepare('SELECT id, nombre, extra_centavos FROM producto_opciones WHERE grupo_id = ? AND activo = 1');
        $sv->execute([(int)$g['id']]);
        foreach ($sv->fetchAll(PDO::FETCH_ASSOC) as $v) {
            $mapa[(int)$v['id']] = ['grupo' => $g, 'nombre' => $v['nombre'], 'extra' => (int)$v['extra_centavos']];
        }
    }

    $opciones = [];
    $extra = 0;
    foreach ($ids as $vid) {
        if (!isset($mapa[$vid])) {
            return [[], 0, 'Una opción elegida para "' . $nombreProducto . '" ya no está disponible. Actualiza la página.'];
        }
        $info = $mapa[$vid];
        $gid = (int)$info['grupo']['id'];
        $porGrupo[$gid]++;
        if ($info['grupo']['tipo'] === 'una' && $porGrupo[$gid] > 1) {
            return [[], 0, 'En "' . $nombreProducto . '" solo puedes elegir una opción de "' . $info['grupo']['nombre'] . '".'];
        }
        $extra += $info['extra'];
        $opciones[] = ['grupo' => $info['grupo']['nombre'], 'valor' => $info['nombre'], 'extra_centavos' => $info['extra']];
    }

    if ($estricto) {
        foreach ($grupos as $g) {
            if ((int)$g['obligatorio'] === 1 && $porGrupo[(int)$g['id']] === 0) {
                return [[], 0, 'Falta elegir "' . $g['nombre'] . '" en "' . $nombreProducto . '".'];
            }
        }
    }
    return [$opciones, $extra, null];
}

/**
 * Grupos y opciones activas de uno o varios productos (para el menú público y el asistente).
 * Nunca incluye extras inventados: sale de producto_grupos / producto_opciones.
 */
function mokka_grupos_por_producto($db, $productoIds) {
    $out = array();
    $ids = array();
    foreach ((array)$productoIds as $id) {
        $id = (int)$id;
        if ($id > 0) $ids[$id] = $id;
    }
    if (!$ids) return $out;
    $lista = implode(',', array_map('intval', array_values($ids)));
    $grupos = $db->query('SELECT id, producto_id, nombre, tipo, obligatorio FROM producto_grupos WHERE activo = 1 AND producto_id IN (' . $lista . ') ORDER BY orden, id')->fetchAll(PDO::FETCH_ASSOC);
    if (!$grupos) return $out;
    $gids = array();
    foreach ($grupos as $g) $gids[] = (int)$g['id'];
    $opsPorGrupo = array();
    if ($gids) {
        $ops = $db->query('SELECT id, grupo_id, nombre, extra_centavos FROM producto_opciones WHERE activo = 1 AND grupo_id IN (' . implode(',', $gids) . ') ORDER BY orden, id')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($ops as $o) {
            $opsPorGrupo[(int)$o['grupo_id']][] = array(
                'id' => (int)$o['id'],
                'nombre' => $o['nombre'],
                'extra' => round(((int)$o['extra_centavos']) / 100, 2),
            );
        }
    }
    foreach ($grupos as $g) {
        $pid = (int)$g['producto_id'];
        $gid = (int)$g['id'];
        if (empty($opsPorGrupo[$gid])) continue;
        if (!isset($out[$pid])) $out[$pid] = array();
        $out[$pid][] = array(
            'id' => $gid,
            'nombre' => $g['nombre'],
            'tipo' => $g['tipo'] === 'varias' ? 'varias' : 'una',
            'obligatorio' => (int)$g['obligatorio'] === 1,
            'opciones' => $opsPorGrupo[$gid],
        );
    }
    return $out;
}

/**
 * Convierte [{id, qty, nota, opciones:[ids]}] en ítems con el precio REAL de la base de datos.
 * Devuelve [items, subtotalCentavos, error|null]. Nunca se confía en precios del navegador.
 */
function construir_items($db, $crudos, $estricto = true) {
    if (!is_array($crudos) || count($crudos) > 40) {
        return [[], 0, 'El pedido está vacío o es demasiado grande.'];
    }
    $items = [];
    $subtotal = 0;
    foreach ($crudos as $it) {
        if (!is_array($it)) continue;
        $qty = (int)(isset($it['qty']) ? $it['qty'] : 0);
        if ($qty < 1 || $qty > 50) continue;
        $id = (string)(isset($it['id']) ? $it['id'] : '');
        $notaCliente = limpiar_texto(isset($it['nota']) ? $it['nota'] : '', 200);
        $ids = [];
        if (isset($it['opciones']) && is_array($it['opciones'])) {
            foreach ($it['opciones'] as $o) { if (is_scalar($o)) $ids[(int)$o] = (int)$o; }
            $ids = array_values($ids);
        }

        $opciones = [];
        if (preg_match('/promo-(\d+)$/', $id, $m)) {
            $st = $db->prepare('SELECT id, nombre, precio FROM promos WHERE id = ? AND activo = 1');
            $st->execute([(int)$m[1]]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (!$row) return [[], 0, 'Una promoción de tu pedido ya no está disponible. Revisa tu carrito.'];
            $clave = 'promo-' . $m[1];
            $unit = centavos_de_decimal($row['precio']);
        } elseif (ctype_digit($id)) {
            $st = $db->prepare('SELECT id, nombre, precio, consultar_precio FROM productos WHERE id = ? AND activo = 1');
            $st->execute([(int)$id]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (!$row) return [[], 0, 'Un producto de tu pedido ya no está disponible. Revisa tu carrito.'];
            $clave = (int)$id;
            $unit = centavos_de_decimal($row['precio']);
            // Productos "por consultar" no entran al pedido con precio cero ni aunque se manipule la solicitud.
            if (!empty($row['consultar_precio']) || $unit <= 0) {
                return [[], 0, 'El precio de "' . $row['nombre'] . '" debe consultarse antes de incluirlo en un pedido.'];
            }
            list($opciones, $extra, $errOpc) = resolver_opciones($db, (int)$id, $ids, $estricto, $row['nombre']);
            if ($errOpc) return [[], 0, $errOpc];
            $unit += $extra;
        } else {
            continue;
        }

        $partes = [];
        foreach ($opciones as $o) $partes[] = $o['grupo'] . ': ' . $o['valor'];
        if ($notaCliente !== '') $partes[] = 'Nota: ' . $notaCliente;

        $items[] = [
            'id' => $clave,
            'nombre' => $row['nombre'],
            'precio' => (float)centavos_a_decimal($unit),
            'precio_centavos' => $unit,
            'qty' => $qty,
            'nota' => implode('; ', $partes),     // el CRM actual ya muestra este campo
            'nota_cliente' => $notaCliente,
            'opciones' => $opciones,
        ];
        $subtotal += $unit * $qty;
    }
    return [$items, $subtotal, null];
}

// ============================================================
// INSTRUCCIONES DE PAGO (se entregan DESPUÉS de crear la orden, nunca en el HTML de la página)
// ============================================================
function instrucciones_pago($db, $metodo, $row, $ahora = null) {
    $ahora = $ahora ? (int)$ahora : time();
    $moneda = $metodo['moneda'];
    $monto = (int)$row['monto_pagar_centavos'];

    $datos = '';
    if ($metodo['datos'] !== '') {
        $datos = trim(cfg_get($db, $metodo['datos'], ''));
        if ($datos === '' && $metodo['id'] === 'transferencia') $datos = trim(cfg_get($db, 'datos_pago', ''));
    }
    $qr = ($metodo['id'] === 'pago-movil') ? trim(cfg_get($db, 'pago_movil_qr', '')) : '';

    $vence = !empty($row['cotizacion_vence']) ? $row['cotizacion_vence'] : null;
    $venceTs = $vence ? strtotime($vence) : null;

    if ($metodo['ref']) {
        $como = 'Cuando hayas pagado, escribe el ' . etiqueta_en_frase($metodo['ref_label']) . ' y pulsa «Reportar pago». Mokka Café verificará tu pago.';
    } else {
        $como = 'No necesitas reportar nada: pagas al recibir o retirar tu orden.';
    }

    $nota = '';
    if ($moneda === 'USDT') $nota = 'Envía el monto exacto (1 USDT = 1 USD), sin descontar comisiones de red.';
    if ($moneda === 'Bs') $nota = 'Monto en bolívares a la tasa BCV congelada para esta orden.';

    return [
        'metodo' => $metodo['nombre'],
        'moneda' => $moneda,
        'monto_centavos' => $monto,
        'monto_texto' => formato_monto($monto, $moneda),
        'desc' => $metodo['desc'],
        'nota_monto' => $nota,
        'datos' => $datos,
        'qr' => $qr,
        'ref_requerida' => (bool)$metodo['ref'],
        'ref_label' => $metodo['ref_label'],
        'como_reportar' => $como,
        'vence_en' => $venceTs ? date('c', $venceTs) : null,
        'segundos_restantes' => $venceTs ? max(0, $venceTs - $ahora) : null,
        'estado' => isset($row['pago_estado']) ? $row['pago_estado'] : 'por_pagar',
        'referencia' => isset($row['referencia_pago']) ? (string)$row['referencia_pago'] : '',
    ];
}

function pedido_por_id($db, $id) {
    $st = $db->prepare('SELECT * FROM pedidos WHERE id = ?');
    $st->execute([(int)$id]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ? $r : null;
}

/** Respuesta pública de una orden (la que recibe el navegador). */
function pedido_publico($db, $row, $ahora = null) {
    $items = json_decode((string)$row['items'], true);
    if (!is_array($items)) $items = [];
    $totalUsd = (int)(isset($row['total_usd_centavos']) ? $row['total_usd_centavos'] : 0);
    if ($totalUsd <= 0) $totalUsd = centavos_de_decimal($row['subtotal']);
    $totalBs = (int)(isset($row['total_bs_centavos']) ? $row['total_bs_centavos'] : 0);
    $metodo = buscar_metodo($db, $row['metodo_pago']);

    $r = [
        'ok' => true,
        'pedido_id' => (int)$row['id'],
        'codigo' => (string)(isset($row['codigo']) ? $row['codigo'] : ''),
        'tipo' => $row['tipo_pedido'],
        'items' => $items,
        'subtotal' => (float)centavos_a_decimal($totalUsd),
        'total_usd_texto' => formato_usd($totalUsd),
        'tasa' => $row['tasa_bcv'] !== null ? (float)$row['tasa_bcv'] : 0.0,
        'total_bs' => $totalBs / 100,
        'total_bs_texto' => $totalBs > 0 ? formato_bs($totalBs) : '',
        'cedula' => $row['cedula'],
        'telefono' => $row['cliente_telefono'],
    ];
    if ($metodo) $r['pago'] = instrucciones_pago($db, $metodo, $row, $ahora);
    return $r;
}

// ============================================================
// CREAR ORDEN
//  $origen: 'web' | 'chatbot' | 'crm'      $ctx: ['tasa'=>float, 'ahora'=>int, 'idem'=>string]
//  Devuelve la respuesta pública (ok=true) o ['ok'=>false,'campo'=>..,'error'=>..]
// ============================================================
function crear_pedido($db, $input, $origen, $ctx = []) {
    if (!is_array($input)) return pedido_error('', 'Solicitud inválida.');
    $ahora = isset($ctx['ahora']) ? (int)$ctx['ahora'] : time();
    $tasa = isset($ctx['tasa']) ? $ctx['tasa'] : 0;
    $idem = isset($ctx['idem']) && idem_valida($ctx['idem']) ? $ctx['idem'] : null;

    // Envío doble: la misma clave devuelve la orden ya creada.
    if ($idem !== null) {
        $st = $db->prepare('SELECT * FROM pedidos WHERE idem = ?');
        $st->execute([$idem]);
        $previo = $st->fetch(PDO::FETCH_ASSOC);
        if ($previo) return pedido_publico($db, $previo, $ahora);
    }

    $tipo = isset($input['tipo']) ? $input['tipo'] : 'Delivery';
    if (!in_array($tipo, TIPOS_PEDIDO, true)) return pedido_error('tipo', 'Elige cómo quieres tu orden.');

    $cedula = normalizarCedula(isset($input['cedula']) ? $input['cedula'] : '');
    if (!$cedula) return pedido_error('cedula', 'La cédula no es válida (ej: V-12345678).');

    $nombre = limpiar_texto(isset($input['nombre']) ? $input['nombre'] : '', 80);
    if (mk_len($nombre) < 2) return pedido_error('nombre', 'Escribe tu nombre.');

    $telefono = normalizarTelefono(isset($input['telefono']) ? $input['telefono'] : '');
    if (!$telefono) return pedido_error('telefono', 'El teléfono no es válido (ej: 0412-1234567).');

    $direccion = limpiar_texto(isset($input['direccion']) ? $input['direccion'] : '', 200);
    if ($tipo === 'Delivery' && mk_len($direccion) < 8) return pedido_error('direccion', 'Indica una dirección de entrega.');
    if ($tipo !== 'Delivery') $direccion = '';

    $metodo = buscar_metodo($db, isset($input['metodo_pago']) ? $input['metodo_pago'] : '');
    if (!$metodo) return pedido_error('metodo', 'Elige un método de pago.');
    if (!$metodo['activo']) return pedido_error('metodo', $metodo['nombre'] . ' aún no está disponible. Elige otro método de pago.');

    // El CRM carga órdenes a mano: allí las opciones obligatorias no se exigen.
    list($items, $subtotal, $errItems) = construir_items($db, isset($input['items']) ? $input['items'] : [], $origen !== 'crm' && empty($ctx['opciones_flexibles']));
    if ($errItems) return pedido_error('items', $errItems);
    if (!$items || $subtotal <= 0) return pedido_error('items', 'El pedido está vacío.');
    if ($subtotal > MAX_PEDIDO_CENTAVOS) return pedido_error('items', 'El pedido es demasiado grande para hacerlo en línea. Escríbenos por WhatsApp.');

    $tasaE8 = tasa_a_e8($tasa);
    $moneda = $metodo['moneda'];
    if ($moneda === 'Bs' && $tasaE8 <= 0) {
        return pedido_error('metodo', 'La tasa BCV no está disponible en este momento. Elige un método en divisas o inténtalo en unos minutos.');
    }
    $totalBs = bs_centimos($subtotal, $tasaE8);
    $monto = ($moneda === 'Bs') ? $totalBs : $subtotal;

    $minutos = (int)cfg_get($db, 'cotizacion_minutos', '30');
    if ($minutos < 5 || $minutos > 120) $minutos = 30;
    $vence = ($moneda === 'Bs') ? date('Y-m-d H:i:s', $ahora + $minutos * 60) : null;

    // Referencia opcional al crear (el CRM puede cargarla); lo normal es reportarla después de pagar.
    $referencia = '';
    $pagoEstado = $metodo['ref'] ? 'por_pagar' : 'en_local';
    if ($metodo['ref'] && !empty($input['referencia_pago'])) {
        $ref = normalizar_referencia($input['referencia_pago']);
        if (!$ref) return pedido_error('referencia', 'La referencia no es válida.');
        $referencia = $ref;
        $pagoEstado = 'reportado';
    }

    $nota = limpiar_texto(isset($input['nota']) ? $input['nota'] : '', 300);
    if (!in_array($origen, ['web', 'chatbot', 'crm'], true)) $origen = 'web';
    $codigo = bin2hex(random_bytes(8));
    $fecha = date('Y-m-d H:i:s', $ahora);

    $itemsJson = json_encode($items, JSON_UNESCAPED_UNICODE);
    if ($itemsJson === false) return pedido_error('items', 'No se pudo registrar el pedido.');

    // 'extras' (producción): existencias, transacción e historial de estados. Las pruebas en SQLite no los usan.
    $extras = !empty($ctx['extras']);
    if ($extras) {
        $errStock = inventario_verificar($db, $items);
        if ($errStock) return pedido_error('items', $errStock);
    }

    $st = $db->prepare('INSERT INTO pedidos
        (cliente_nombre, cliente_telefono, cedula, direccion, metodo_pago, referencia_pago, items,
         subtotal, tasa_bcv, total_bs, tipo_pedido, nota, estado, origen,
         total_usd_centavos, total_bs_centavos, monto_pagar_centavos, moneda_pago, cotizacion_vence,
         pago_estado, pago_reportado_en, codigo, idem, recotizaciones, created_at)
        VALUES (?,?,?,?,?,?,?, ?,?,?,?,?,?,?, ?,?,?,?,?, ?,?,?,?,?,?)');
    try {
    if ($extras) $db->beginTransaction();
    $st->execute([
        $nombre, $telefono, $cedula, $direccion, $metodo['nombre'], $referencia, $itemsJson,
        centavos_a_decimal($subtotal), tasa_e8_a_decimal($tasaE8), centavos_a_decimal($totalBs), $tipo, $nota, 'pendiente', $origen,
        $subtotal, $totalBs, $monto, $moneda, $vence,
        $pagoEstado, $referencia !== '' ? $fecha : null, $codigo, $idem, 0, $fecha,
    ]);

    $nuevoId = (int)$db->lastInsertId();
    if ($extras) {
        $errStock = inventario_descontar($db, $items);
        if ($errStock) {
            $db->rollBack();
            return pedido_error('items', $errStock);
        }
        $db->prepare('INSERT INTO pedido_estados_historial (pedido_id, estado_anterior, estado_nuevo, motivo, por_usuario) VALUES (?, NULL, ?, ?, ?)')
           ->execute([$nuevoId, 'pendiente', 'Pedido creado', $origen]);
        $db->commit();
    }
    } catch (Throwable $e) {
        if ($extras && $db->inTransaction()) $db->rollBack();
        throw $e;
    }

    return pedido_publico($db, pedido_por_id($db, $nuevoId), $ahora);
}

// ============================================================
// RECOTIZAR (la cotización venció) y REPORTAR PAGO
// ============================================================
function _pedido_con_codigo($db, $id, $codigo) {
    $row = pedido_por_id($db, $id);
    if (!$row || !hash_equals((string)$row['codigo'], (string)$codigo)) return null;
    return $row;
}

function recotizar_pedido($db, $id, $codigo, $tasa, $ahora = null) {
    $ahora = $ahora ? (int)$ahora : time();
    $row = _pedido_con_codigo($db, $id, $codigo);
    if (!$row) return pedido_error('', 'No encontramos esa orden.');
    if ($row['pago_estado'] !== 'por_pagar' || $row['estado'] === 'cancelado' || $row['moneda_pago'] !== 'Bs') {
        return pedido_error('', 'Esta orden ya no se puede actualizar.');
    }
    if ((int)$row['recotizaciones'] >= 5) {
        return pedido_error('', 'Llegaste al máximo de actualizaciones. Escríbenos por WhatsApp para ayudarte.');
    }
    $tasaE8 = tasa_a_e8($tasa);
    if ($tasaE8 <= 0) return pedido_error('', 'La tasa BCV no está disponible en este momento. Inténtalo en unos minutos.');

    $totalUsd = (int)$row['total_usd_centavos'];
    if ($totalUsd <= 0) $totalUsd = centavos_de_decimal($row['subtotal']);
    $bs = bs_centimos($totalUsd, $tasaE8);

    $minutos = (int)cfg_get($db, 'cotizacion_minutos', '30');
    if ($minutos < 5 || $minutos > 120) $minutos = 30;
    $vence = date('Y-m-d H:i:s', $ahora + $minutos * 60);

    $db->prepare("UPDATE pedidos SET tasa_bcv = ?, total_bs = ?, total_bs_centavos = ?, monto_pagar_centavos = ?,
                  cotizacion_vence = ?, recotizaciones = recotizaciones + 1 WHERE id = ? AND pago_estado = 'por_pagar'")
       ->execute([tasa_e8_a_decimal($tasaE8), centavos_a_decimal($bs), $bs, $bs, $vence, (int)$row['id']]);

    return pedido_publico($db, pedido_por_id($db, $row['id']), $ahora);
}

function reportar_pago($db, $id, $codigo, $referencia, $ahora = null) {
    $ahora = $ahora ? (int)$ahora : time();
    $row = _pedido_con_codigo($db, $id, $codigo);
    if (!$row) return pedido_error('', 'No encontramos esa orden.');
    $metodo = buscar_metodo($db, $row['metodo_pago']);
    if (!$metodo || !$metodo['ref']) return pedido_error('', 'Este método de pago no necesita reporte.');
    if (!in_array($row['pago_estado'], ['por_pagar', 'reportado'], true) || $row['estado'] === 'cancelado') {
        return pedido_error('', 'Esta orden ya no admite reportar el pago.');
    }
    $ref = normalizar_referencia($referencia);
    if (!$ref) return pedido_error('referencia', 'Escribe la referencia completa (4 a 64 caracteres: letras, números o guion).');

    $db->prepare("UPDATE pedidos SET referencia_pago = ?, pago_estado = 'reportado', pago_reportado_en = ? WHERE id = ?")
       ->execute([$ref, date('Y-m-d H:i:s', $ahora), (int)$row['id']]);

    return pedido_publico($db, pedido_por_id($db, $row['id']), $ahora);
}

/** Guarda la captura del pago. La orden se identifica con el código secreto, no con la sesión. */
function guardar_comprobante($db, $post, $files) {
    $id = isset($post['pedido_id']) ? (int)$post['pedido_id'] : 0;
    $codigo = isset($post['codigo']) ? (string)$post['codigo'] : '';
    $row = _pedido_con_codigo($db, $id, $codigo);
    if (!$row) return pedido_error('', 'No encontramos esa orden.');
    if ($row['estado'] === 'cancelado' || !in_array($row['pago_estado'], array('por_pagar', 'reportado'), true)) {
        return pedido_error('', 'Esta orden ya no admite la captura.');
    }
    if (!isset($files['comprobante']) || !is_array($files['comprobante']) || (int)$files['comprobante']['error'] !== UPLOAD_ERR_OK) {
        return pedido_error('comprobante', 'No se recibió la captura.');
    }
    if ((int)$files['comprobante']['size'] > 4 * 1024 * 1024) {
        return pedido_error('comprobante', 'La captura debe pesar menos de 4 MB.');
    }
    $info = @getimagesize($files['comprobante']['tmp_name']);
    $map = array(IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp');
    if (!$info || !isset($map[$info[2]])) {
        return pedido_error('comprobante', 'Usa una foto JPG, PNG o WebP.');
    }
    $dir = dirname(__DIR__) . '/uploads';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $nombre = 'pago_' . bin2hex(random_bytes(8)) . '.' . $map[$info[2]];
    $dest = $dir . '/' . $nombre;
    if (!move_uploaded_file($files['comprobante']['tmp_name'], $dest)) {
        return pedido_error('comprobante', 'No se pudo guardar la captura.');
    }
    require_once __DIR__ . '/imagenes.php';
    optimizar_imagen($dest, 1600);
    $ahoraTxt = date('Y-m-d H:i:s');
    $db->prepare("UPDATE pedidos SET comprobante = ?, pago_estado = CASE WHEN pago_estado = 'por_pagar' THEN 'reportado' ELSE pago_estado END, pago_reportado_en = CASE WHEN pago_reportado_en IS NULL THEN ? ELSE pago_reportado_en END WHERE id = ?")
       ->execute(array('uploads/' . $nombre, $ahoraTxt, (int)$row['id']));
    return pedido_publico($db, pedido_por_id($db, $row['id']));
}

// ============================================================
// PRIVACIDAD: borra datos personales de órdenes antiguas
//  $alcance: 'cedula' | 'cedula_dir_tel'
// ============================================================
function purgar_datos_personales($db, $dias, $alcance, $ahora = null) {
    $ahora = $ahora ? (int)$ahora : time();
    $dias = (int)$dias;
    if ($dias < 7) return 0;                       // salvaguarda: nunca borrar datos recientes
    $corte = date('Y-m-d H:i:s', $ahora - $dias * 86400);
    $set = ($alcance === 'cedula') ? 'cedula = NULL' : "cedula = NULL, direccion = '', cliente_telefono = ''";
    $st = $db->prepare("UPDATE pedidos SET $set, anonimizado_en = ? WHERE anonimizado_en IS NULL AND created_at < ?");
    $st->execute([date('Y-m-d H:i:s', $ahora), $corte]);
    return $st->rowCount();
}
