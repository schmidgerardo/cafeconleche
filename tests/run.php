<?php
// tests/run.php · Pruebas de la lógica de órdenes, totales, conversión a Bs, pagos, privacidad y seguridad.
// Uso (consola, p. ej. XAMPP/Laragon):   php tests/run.php
// Usa SQLite en memoria: no toca ninguna base de datos real. Requiere la extensión pdo_sqlite (viene en XAMPP/Laragon).
error_reporting(E_ALL);
ini_set('display_errors', '1');
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require_once __DIR__ . '/../lib/dinero.php';
require_once __DIR__ . '/../lib/validacion.php';
require_once __DIR__ . '/../lib/cfg.php';
require_once __DIR__ . '/../lib/seguridad.php';
require_once __DIR__ . '/../lib/pedidos.php';
require_once __DIR__ . '/../lib/estados.php';
require_once __DIR__ . '/../lib/inventario.php';
require_once __DIR__ . '/../lib/chat_basico.php';

$GLOBALS['fallos'] = 0;
$GLOBALS['total'] = 0;
function ok($cond, $msg) {
    $GLOBALS['total']++;
    if ($cond) { echo "  ✓ $msg\n"; } else { $GLOBALS['fallos']++; echo "  ✗ $msg\n"; }
}
function igual($obtenido, $esperado, $msg) {
    $bien = ($obtenido === $esperado);
    ok($bien, $msg . ($bien ? '' : ' | obtenido: ' . var_export($obtenido, true) . ' | esperado: ' . var_export($esperado, true)));
}
function seccion($t) { echo "\n== $t ==\n"; }

// ---------------------------------------------------------------- vectores de dinero y validación
$V = json_decode(file_get_contents(__DIR__ . '/vectores_dinero.json'), true);
seccion('Dinero: centavos y tasa');
foreach ($V['centavos_de_decimal'] as $c) igual(centavos_de_decimal($c[0]), $c[1], 'centavos_de_decimal(' . var_export($c[0], true) . ')');
foreach ($V['tasa_a_e8'] as $c) igual(tasa_a_e8($c[0]), $c[1], 'tasa_a_e8(' . var_export($c[0], true) . ')');
seccion('Conversión a bolívares (USD × tasa BCV, 2 decimales, mitad hacia arriba)');
foreach ($V['bs_centimos'] as $c) igual(bs_centimos($c[0], tasa_a_e8($c[1])), $c[2], 'bs_centimos(' . $c[0] . ' centavos × ' . $c[1] . ')');
seccion('Formatos');
foreach ($V['formato_miles_ve'] as $c) igual(formato_miles_ve($c[0]), $c[1], 'formato_miles_ve(' . $c[0] . ')');
foreach ($V['formato_monto'] as $c) igual(formato_monto($c[0], $c[1]), $c[2], 'formato_monto(' . $c[0] . ', ' . $c[1] . ')');
foreach ($V['enmascarar_cedula'] as $c) igual(enmascarar_cedula($c[0]), $c[1], 'enmascarar_cedula(' . var_export($c[0], true) . ')');
igual(centavos_a_decimal(1250), '12.50', 'centavos_a_decimal(1250)');
igual(tasa_e8_a_decimal(3670230000), '36.70230000', 'tasa_e8_a_decimal');
$desborde = false;
try { bs_centimos(PHP_INT_MAX, 3670230000); } catch (RangeException $e) { $desborde = true; }
ok($desborde, 'bs_centimos rechaza montos que desbordarían el entero');
seccion('Validación de cédula, teléfono y referencia');
foreach ($V['cedula'] as $c) igual(normalizarCedula($c[0]), $c[1], 'cédula ' . var_export($c[0], true));
foreach ($V['telefono'] as $c) igual(normalizarTelefono($c[0]), $c[1], 'teléfono ' . var_export($c[0], true));
foreach ($V['referencia'] as $c) igual(normalizar_referencia($c[0]), $c[1], 'referencia ' . var_export(substr($c[0], 0, 12), true));
igual(etiqueta_en_frase('Nº de referencia'), 'nº de referencia', 'etiqueta: baja la inicial');
igual(etiqueta_en_frase('ID de la transacción'), 'ID de la transacción', 'etiqueta: respeta ID');

// ---------------------------------------------------------------- base de datos de prueba
$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$db->exec('CREATE TABLE config (clave TEXT PRIMARY KEY, valor TEXT)');
$db->exec('CREATE TABLE productos (id INTEGER PRIMARY KEY AUTOINCREMENT, nombre TEXT, precio TEXT, activo INTEGER DEFAULT 1, consultar_precio INTEGER DEFAULT 0)');
$db->exec('CREATE TABLE promos (id INTEGER PRIMARY KEY AUTOINCREMENT, nombre TEXT, precio TEXT, activo INTEGER DEFAULT 1)');
$db->exec('CREATE TABLE producto_grupos (id INTEGER PRIMARY KEY AUTOINCREMENT, producto_id INTEGER, nombre TEXT, tipo TEXT, obligatorio INTEGER, orden INTEGER DEFAULT 0, activo INTEGER DEFAULT 1)');
$db->exec('CREATE TABLE producto_opciones (id INTEGER PRIMARY KEY AUTOINCREMENT, grupo_id INTEGER, nombre TEXT, extra_centavos INTEGER DEFAULT 0, orden INTEGER DEFAULT 0, activo INTEGER DEFAULT 1)');
$db->exec('CREATE TABLE intentos (id INTEGER PRIMARY KEY AUTOINCREMENT, tipo TEXT, clave TEXT, creado_en INTEGER)');
$db->exec("CREATE TABLE pedidos (id INTEGER PRIMARY KEY AUTOINCREMENT, cliente_nombre TEXT, cliente_telefono TEXT, cedula TEXT, direccion TEXT,
    metodo_pago TEXT, referencia_pago TEXT, items TEXT, subtotal TEXT, tasa_bcv TEXT, total_bs TEXT, tipo_pedido TEXT, nota TEXT, estado TEXT, origen TEXT,
    total_usd_centavos INTEGER, total_bs_centavos INTEGER, monto_pagar_centavos INTEGER, moneda_pago TEXT, cotizacion_vence TEXT,
    pago_estado TEXT DEFAULT 'por_pagar', pago_reportado_en TEXT, codigo TEXT, idem TEXT UNIQUE, recotizaciones INTEGER DEFAULT 0,
    anonimizado_en TEXT, created_at TEXT)");

$db->exec("INSERT INTO productos (id, nombre, precio) VALUES (1, 'Cappuccino', '3.50'), (2, 'Latte', '4.00')");
$db->exec("INSERT INTO productos (id, nombre, precio, consultar_precio) VALUES (3, 'Panettone', '0', 1)");
$db->exec("INSERT INTO productos (id, nombre, precio, activo) VALUES (4, 'Descontinuado', '1.00', 0)");
$db->exec("INSERT INTO productos (id, nombre, precio) VALUES (5, 'Caro', '3000.00')");
$db->exec("INSERT INTO promos (id, nombre, precio) VALUES (1, '2 Cafés + 1 Torta', '6.00')");
$db->exec("INSERT INTO producto_grupos (id, producto_id, nombre, tipo, obligatorio) VALUES (1, 2, 'Tamaño', 'una', 1), (2, 2, 'Extras', 'varias', 0)");
$db->exec("INSERT INTO producto_opciones (id, grupo_id, nombre, extra_centavos) VALUES (1, 1, 'Pequeño', 0), (2, 1, 'Grande', 100), (3, 2, 'Shot extra', 100), (4, 2, 'Crema', 50)");

$AHORA = strtotime('2026-10-30 10:00:00');
$base = [
    'tipo' => 'Local', 'cedula' => '12.873.464', 'nombre' => 'Ana Pérez', 'telefono' => '+58 424 8280347',
    'metodo_pago' => 'Pago móvil',
    'items' => [['id' => 1, 'qty' => 2], ['id' => 2, 'qty' => 1, 'opciones' => [2, 3]]],
];
function con($base, $cambios) { return array_merge($base, $cambios); }

// ---------------------------------------------------------------- generación de la orden y totales
seccion('Generación de la orden: totales calculados en el servidor');
$r = crear_pedido($db, $base, 'chatbot', ['tasa' => '36.7023', 'ahora' => $AHORA]);
ok(!empty($r['ok']), 'crea la orden');
// 2 × 3.50 + (4.00 + 1.00 grande + 1.00 shot) = 13.00 USD
igual($r['subtotal'], 13.0, 'subtotal USD = 13.00');
igual($r['total_usd_texto'], '$13.00', 'texto USD');
igual($r['total_bs_texto'], 'Bs. 477,13', '13.00 USD × 36.7023 = Bs. 477,13');
igual($r['cedula'], 'V-12873464', 'cédula normalizada');
igual($r['telefono'], '0424-8280347', 'teléfono normalizado');
igual($r['pago']['monto_centavos'], 47713, 'pago móvil: monto exacto en céntimos de Bs');
igual($r['pago']['monto_texto'], 'Bs. 477,13', 'pago móvil: texto del monto');
igual($r['pago']['estado'], 'por_pagar', 'pago móvil: estado inicial por_pagar');
igual($r['pago']['segundos_restantes'], 1800, 'cotización congelada 30 minutos');
igual(strlen($r['codigo']), 16, 'código de seguimiento de 16 caracteres');
igual($r['items'][1]['nota'], 'Tamaño: Grande; Extras: Shot extra', 'opciones anexadas a la nota (compatibilidad con el CRM)');
igual($r['items'][1]['precio_centavos'], 600, 'precio unitario con opciones = 6.00');
$fila = pedido_por_id($db, $r['pedido_id']);
igual($fila['estado'], 'pendiente', 'estado inicial de la orden = pendiente');
igual($fila['origen'], 'chatbot', 'origen = chatbot');
igual($fila['subtotal'], '13.00', 'subtotal guardado como decimal exacto');
igual($fila['total_bs'], '477.13', 'total_bs guardado');

seccion('El navegador no puede cambiar los precios');
$r2 = crear_pedido($db, con($base, ['items' => [['id' => 1, 'qty' => 1, 'precio' => 0.01, 'precio_centavos' => 1, 'subtotal' => 0]], 'subtotal' => 0, 'total_bs' => 1]), 'chatbot', ['tasa' => 36.7023, 'ahora' => $AHORA]);
igual($r2['total_usd_texto'], '$3.50', 'precios enviados por el cliente se ignoran');

seccion('Moneda y monto por método de pago');
$z = crear_pedido($db, con($base, ['metodo_pago' => 'Zelle']), 'chatbot', ['tasa' => 36.7023, 'ahora' => $AHORA]);
igual($z['pago']['monto_texto'], '$13.00 USD', 'Zelle: USD exactos');
igual($z['pago']['segundos_restantes'], null, 'Zelle: sin vencimiento de tasa');
$b = crear_pedido($db, con($base, ['metodo_pago' => 'Binance Pay']), 'chatbot', ['tasa' => 36.7023, 'ahora' => $AHORA]);
igual($b['pago']['monto_texto'], '13.00 USDT', 'Binance: 1 USDT = 1 USD');
$e = crear_pedido($db, con($base, ['metodo_pago' => 'Efectivo USD']), 'chatbot', ['tasa' => 36.7023, 'ahora' => $AHORA]);
igual($e['pago']['estado'], 'en_local', 'efectivo: se paga en el local');
$s0 = crear_pedido($db, con($base, ['metodo_pago' => 'Zelle']), 'chatbot', ['tasa' => 0, 'ahora' => $AHORA]);
ok(!empty($s0['ok']), 'sin tasa BCV se puede pagar en divisas');
$s1 = crear_pedido($db, $base, 'chatbot', ['tasa' => 0, 'ahora' => $AHORA]);
igual($s1['campo'] ?? null, 'metodo', 'sin tasa BCV no se acepta un pago en Bs');

seccion('Apple Pay y Google Pay: sin procesador no se activan');
foreach (['Apple Pay', 'Google Pay'] as $m) {
    $x = crear_pedido($db, con($base, ['metodo_pago' => $m]), 'chatbot', ['tasa' => 36.7023, 'ahora' => $AHORA]);
    ok(empty($x['ok']) && ($x['campo'] ?? '') === 'metodo', "$m es rechazado por el servidor");
}
cfg_set($db, 'metodo_apple-pay_activo', '1');
$x = crear_pedido($db, con($base, ['metodo_pago' => 'Apple Pay']), 'chatbot', ['tasa' => 36.7023, 'ahora' => $AHORA]);
ok(empty($x['ok']), 'ni siquiera activándolo por configuración');
$publicos = json_encode(metodos_pago_publicos($db));
ok(strpos($publicos, '"datos"') === false, 'la lista pública de métodos no incluye datos de cobro');

seccion('Opciones por producto');
$o = crear_pedido($db, con($base, ['items' => [['id' => 2, 'qty' => 1]]]), 'chatbot', ['tasa' => 36.7023, 'ahora' => $AHORA]);
igual($o['campo'] ?? null, 'items', 'falta el grupo obligatorio "Tamaño"');
$o = crear_pedido($db, con($base, ['items' => [['id' => 2, 'qty' => 1, 'opciones' => [1, 2]]]]), 'chatbot', ['tasa' => 36.7023, 'ahora' => $AHORA]);
igual($o['campo'] ?? null, 'items', 'dos opciones en un grupo de "una opción"');
$o = crear_pedido($db, con($base, ['items' => [['id' => 2, 'qty' => 1, 'opciones' => [99]]]]), 'chatbot', ['tasa' => 36.7023, 'ahora' => $AHORA]);
igual($o['campo'] ?? null, 'items', 'opción inexistente');
$o = crear_pedido($db, con($base, ['items' => [['id' => 1, 'qty' => 1, 'opciones' => [3]]]]), 'chatbot', ['tasa' => 36.7023, 'ahora' => $AHORA]);
igual($o['campo'] ?? null, 'items', 'opción de otro producto');
$o = crear_pedido($db, con($base, ['items' => [['id' => 2, 'qty' => 1]]]), 'crm', ['tasa' => 36.7023, 'ahora' => $AHORA]);
ok(!empty($o['ok']), 'el CRM puede cargar órdenes sin elegir opciones obligatorias');
$o = crear_pedido($db, con($base, ['items' => [['id' => 2, 'qty' => 1, 'opciones' => [1, 3, 4]]]]), 'chatbot', ['tasa' => 36.7023, 'ahora' => $AHORA]);
igual($o['total_usd_texto'], '$5.50', 'extras múltiples: 4.00 + 0 + 1.00 + 0.50');

seccion('Productos no permitidos y topes');
foreach ([[3, 'por consultar'], [4, 'inactivo'], [999, 'inexistente']] as $c) {
    $x = crear_pedido($db, con($base, ['items' => [['id' => $c[0], 'qty' => 1]]]), 'chatbot', ['tasa' => 36.7023, 'ahora' => $AHORA]);
    ok(empty($x['ok']) && ($x['campo'] ?? '') === 'items', 'producto ' . $c[1] . ' rechazado');
}
$x = crear_pedido($db, con($base, ['items' => [['id' => 5, 'qty' => 1]]]), 'chatbot', ['tasa' => 36.7023, 'ahora' => $AHORA]);
igual($x['campo'] ?? null, 'items', 'pedido mayor al tope de $2.000 rechazado');
$x = crear_pedido($db, con($base, ['items' => [['id' => 1, 'qty' => 0], ['id' => 1, 'qty' => 51]]]), 'chatbot', ['tasa' => 36.7023, 'ahora' => $AHORA]);
igual($x['campo'] ?? null, 'items', 'cantidades fuera de rango = pedido vacío');
$x = crear_pedido($db, con($base, ['items' => [['id' => 'promo-1', 'qty' => 1]]]), 'chatbot', ['tasa' => 36.7023, 'ahora' => $AHORA]);
igual($x['total_usd_texto'], '$6.00', 'promociones con precio del servidor');

seccion('Validación de datos del cliente');
foreach ([
    ['tipo', ['tipo' => 'Marte']], ['cedula', ['cedula' => '123']], ['nombre', ['nombre' => ' ']],
    ['telefono', ['telefono' => '555']], ['direccion', ['tipo' => 'Delivery', 'direccion' => 'corta']],
    ['metodo', ['metodo_pago' => 'Trueque']],
] as $c) {
    $x = crear_pedido($db, con($base, $c[1]), 'chatbot', ['tasa' => 36.7023, 'ahora' => $AHORA]);
    ok(empty($x['ok']) && ($x['campo'] ?? '') === $c[0], 'campo inválido: ' . $c[0]);
}
$x = crear_pedido($db, con($base, ['nombre' => "  Luis\x07   Gómez  "]), 'chatbot', ['tasa' => 36.7023, 'ahora' => $AHORA]);
$f = pedido_por_id($db, $x['pedido_id']);
igual($f['cliente_nombre'], 'Luis Gómez', 'nombre saneado (controles y espacios)');
$x = crear_pedido($db, con($base, ['tipo' => 'Local', 'direccion' => 'Av. Principal 123 casa 5']), 'chatbot', ['tasa' => 36.7023, 'ahora' => $AHORA]);
igual(pedido_por_id($db, $x['pedido_id'])['direccion'], '', 'la dirección solo se guarda en Delivery');

seccion('Envío doble (idempotencia)');
$n0 = (int)$db->query('SELECT COUNT(*) FROM pedidos')->fetchColumn();
$k = 'abcdefghijklmnop1234';
$a1 = crear_pedido($db, $base, 'chatbot', ['tasa' => 36.7023, 'ahora' => $AHORA, 'idem' => $k]);
$a2 = crear_pedido($db, $base, 'chatbot', ['tasa' => 36.7023, 'ahora' => $AHORA + 5, 'idem' => $k]);
igual($a2['pedido_id'], $a1['pedido_id'], 'misma clave = misma orden');
igual((int)$db->query('SELECT COUNT(*) FROM pedidos')->fetchColumn(), $n0 + 1, 'solo se crea una fila');

// ---------------------------------------------------------------- cotización congelada y recotización
seccion('Tasa congelada 30 minutos y recotización');
$q = crear_pedido($db, $base, 'chatbot', ['tasa' => '36.7023', 'ahora' => $AHORA]);
$tarde = $AHORA + 31 * 60;
$mal = recotizar_pedido($db, $q['pedido_id'], 'codigo-incorrecto', 40, $tarde);
ok(empty($mal['ok']), 'con código incorrecto no se puede recotizar');
$rq = recotizar_pedido($db, $q['pedido_id'], $q['codigo'], '40', $tarde);
ok(!empty($rq['ok']), 'recotiza con la tasa nueva');
igual($rq['pago']['monto_centavos'], 52000, '13.00 USD × 40 = Bs. 520,00');
igual($rq['pago']['segundos_restantes'], 1800, 'otros 30 minutos');
igual((int)pedido_por_id($db, $q['pedido_id'])['recotizaciones'], 1, 'se cuenta la recotización');
ok(empty(recotizar_pedido($db, $z['pedido_id'], $z['codigo'], 40, $tarde)['ok']), 'una orden en divisas no se recotiza');
for ($i = 0; $i < 4; $i++) recotizar_pedido($db, $q['pedido_id'], $q['codigo'], 41 + $i, $tarde);
ok(empty(recotizar_pedido($db, $q['pedido_id'], $q['codigo'], 50, $tarde)['ok']), 'máximo 5 recotizaciones');
ok(empty(recotizar_pedido($db, $q['pedido_id'], $q['codigo'], 0, $tarde)['ok']), 'sin tasa válida no se recotiza');

// ---------------------------------------------------------------- reportar pago
seccion('Reporte del pago');
$p = crear_pedido($db, $base, 'chatbot', ['tasa' => 36.7023, 'ahora' => $AHORA]);
ok(empty(reportar_pago($db, $p['pedido_id'], $p['codigo'], 'ab', $AHORA)['ok']), 'referencia demasiado corta');
ok(empty(reportar_pago($db, $p['pedido_id'], 'otro-codigo', '00123456', $AHORA)['ok']), 'código de seguimiento incorrecto');
$rp = reportar_pago($db, $p['pedido_id'], $p['codigo'], '00 123 456', $AHORA + 120);
ok(!empty($rp['ok']), 'reporta el pago');
igual($rp['pago']['estado'], 'reportado', 'estado reportado');
igual($rp['pago']['referencia'], '00123456', 'referencia normalizada');
ok(!empty(reportar_pago($db, $p['pedido_id'], $p['codigo'], 'XYZ-998877', $AHORA + 240)['ok']), 'puede corregir la referencia mientras no esté verificada');
$db->exec("UPDATE pedidos SET pago_estado = 'verificado' WHERE id = " . (int)$p['pedido_id']);
ok(empty(reportar_pago($db, $p['pedido_id'], $p['codigo'], 'QWERTY123', $AHORA + 300)['ok']), 'una orden verificada ya no admite cambios');
ok(empty(reportar_pago($db, $e['pedido_id'], $e['codigo'], '12345678', $AHORA)['ok']), 'el efectivo no necesita reporte');

// ---------------------------------------------------------------- instrucciones de pago
seccion('Instrucciones de pago (datos editables en el admin)');
cfg_set($db, 'datos_pago', "Banco de prueba\nTeléfono 0412-0000000");
$i = crear_pedido($db, $base, 'chatbot', ['tasa' => 36.7023, 'ahora' => $AHORA]);
ok(strpos($i['pago']['datos'], 'Banco de prueba') !== false, 'los datos de cobro llegan en la respuesta de la orden');
ok($i['pago']['ref_requerida'] === true && strpos($i['pago']['como_reportar'], 'Reportar pago') !== false, 'indica cómo reportar el pago');
$t = crear_pedido($db, con($base, ['metodo_pago' => 'Transferencia']), 'chatbot', ['tasa' => 36.7023, 'ahora' => $AHORA]);
ok(strpos($t['pago']['datos'], 'Banco de prueba') !== false, 'transferencia usa los datos de pago móvil si no hay propios');
cfg_set($db, 'datos_transferencia', 'Cuenta de transferencia');
$t = crear_pedido($db, con($base, ['metodo_pago' => 'Transferencia']), 'chatbot', ['tasa' => 36.7023, 'ahora' => $AHORA]);
igual($t['pago']['datos'], 'Cuenta de transferencia', 'transferencia con datos propios');

// ---------------------------------------------------------------- privacidad
seccion('Privacidad: borrado de datos personales a los 90 días');
$vieja = crear_pedido($db, $base, 'chatbot', ['tasa' => 36.7023, 'ahora' => $AHORA - 100 * 86400]);
$reciente = crear_pedido($db, $base, 'chatbot', ['tasa' => 36.7023, 'ahora' => $AHORA - 10 * 86400]);
igual(purgar_datos_personales($db, 5, 'cedula', $AHORA), 0, 'nunca borra con menos de 7 días');
$n = purgar_datos_personales($db, 90, 'cedula_dir_tel', $AHORA);
ok($n >= 1, 'se anonimizan las órdenes vencidas (' . $n . ')');
$fv = pedido_por_id($db, $vieja['pedido_id']);
ok($fv['cedula'] === null && $fv['cliente_telefono'] === '' && $fv['direccion'] === '', 'cédula, teléfono y dirección borrados');
ok(pedido_por_id($db, $reciente['pedido_id'])['cedula'] === 'V-12873464', 'la orden reciente no se toca');
igual(purgar_datos_personales($db, 90, 'cedula_dir_tel', $AHORA), 0, 'segunda ejecución: nada más que borrar');

// ---------------------------------------------------------------- seguridad
seccion('Token anti-abuso');
$tk = emitir_token($db, $AHORA);
ok(validar_token($db, $tk, $AHORA + 60), 'token válido');
ok(!validar_token($db, $tk, $AHORA + 4 * 3600), 'token vencido (más de 3 horas)');
ok(!validar_token($db, $tk . 'x', $AHORA + 60), 'token alterado');
ok(!validar_token($db, 'v1.1.abc.def', $AHORA), 'token inventado');
ok(!validar_token($db, null, $AHORA), 'sin token');
ok(!validar_token($db, emitir_token($db, $AHORA + 3600), $AHORA), 'token con fecha futura');
seccion('Límite de intentos');
$clave = hash_clave($db, '203.0.113.9');
ok(strpos($clave, '203.0.113.9') === false, 'la IP no se guarda en claro');
igual(hash_clave($db, '203.0.113.9'), $clave, 'la huella es estable');
$res = [];
for ($i = 0; $i < 4; $i++) $res[] = permitir_intento($db, 'prueba', $clave, 3, 600, $AHORA + $i);
igual($res, [true, true, true, false], 'permite 3 y bloquea el 4.º');
ok(permitir_intento($db, 'prueba', $clave, 3, 600, $AHORA + 601 + 3), 'pasada la ventana vuelve a permitir');
ok(intentos_limpiar($db, $AHORA + 10000) >= 3, 'limpieza de intentos antiguos');

seccion('Estados de pedido (6 estados, transiciones e histórico heredado)');
igual(array_keys(pedido_estados()), ['pendiente', 'aceptado', 'en_preparacion', 'listo', 'entregado', 'cancelado'], 'los 6 estados en orden');
igual(pedido_estado_normalizar('completado'), 'entregado', "'completado' heredado pasa a 'entregado'");
igual(pedido_siguientes('pendiente'), ['aceptado', 'cancelado'], 'pendiente → aceptado o cancelado');
igual(pedido_siguientes('listo'), ['entregado', 'cancelado'], 'listo → entregado o cancelado');
igual(pedido_siguientes('entregado'), [], 'entregado es final');
igual(pedido_siguientes('cancelado'), [], 'cancelado es final');
ok(!in_array('listo', pedido_siguientes('pendiente'), true), 'no se puede saltar de pendiente a listo');

seccion('Inventario: líneas descontables');
igual(inventario_lineas([['id' => 5, 'qty' => 2], ['id' => 5, 'qty' => 1], ['id' => 'promo-1', 'qty' => 3], ['id' => 7, 'qty' => 0]]), [5 => 3], 'agrupa por producto e ignora promos y cantidades 0');

seccion('Asistente en modo básico');
igual(chat_norm('¿Cuánto cuesta el Café Bombón?'), 'cuanto cuesta el cafe bombon', 'normaliza acentos y signos');
ok(chat_pide_humano('quiero hablar con un operador'), 'detecta la solicitud de operador');
ok(!chat_pide_humano('quiero un latte'), 'no deriva consultas normales');
igual(chat_precio_texto(['precio' => '2.50', 'consultar_precio' => 0], 0.0), '$2.50', 'precio sin tasa');
igual(chat_precio_texto(['precio' => '0.00', 'consultar_precio' => 1], 40.0), 'precio por consultar', 'precio por consultar no se inventa');
igual(chat_precio_texto(['precio' => '2.00', 'consultar_precio' => 0], 40.0), '$2.00 (≈ Bs. 80,00)', 'precio con conversión a Bs');
igual(chat_detectar_intencion('¿Cuánto cuesta el latte?'), 'info', 'pregunta de precio es información');
igual(chat_detectar_intencion('agrega un cappuccino al carrito'), 'agregar', 'detecta agregar al carrito');
igual(chat_detectar_intencion('quiero confirmar el pedido'), 'checkout', 'detecta checkout');
list($limpio, $marc) = chat_parsear_marcador("Te recomiendo el latte.\n[[MOKKA|intent=agregar|add=12:2,99:1|checkout=0|human=0]]");
igual($limpio, 'Te recomiendo el latte.', 'el marcador no se muestra al cliente');
igual($marc['intent'], 'agregar', 'lee intent del marcador');
igual($marc['add'][0]['id'], 12, 'lee id real del marcador');
igual($marc['add'][0]['qty'], 2, 'lee cantidad del marcador');
ok(empty($marc['checkout']) && empty($marc['human']), 'checkout y human quedan en falso');

echo "\n" . ($GLOBALS['fallos'] === 0 ? '' : '') . ' ' . ($GLOBALS['total'] - $GLOBALS['fallos']) . ' de ' . $GLOBALS['total'] . " comprobaciones correctas.\n";
exit($GLOBALS['fallos'] === 0 ? 0 : 1);
