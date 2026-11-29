<?php
// Mokka Café - configuración para alojamiento compartido (InfinityFree/MySQL)
// El archivo config.local.php contiene las credenciales y está bloqueado por .htaccess.
date_default_timezone_set('America/Caracas');

require_once __DIR__ . '/lib/migraciones.php';
require_once __DIR__ . '/lib/inventario.php';
require_once __DIR__ . '/lib/validacion.php'; // normalizarCedula/normalizarTelefono (única definición)

define('WHATSAPP_NUMBER', '584228899641');
define('CAFE_NAME', 'Mokka Café');


function mokkaAbort(int $status, string $message): void {
    http_response_code($status);
    if (defined('MOKKA_API_MODE') && MOKKA_API_MODE) {
        if (!headers_sent()) header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
    } else {
        echo $message;
    }
    exit;
}

// Compatibilidad adicional: si el hosting no activa mbstring, se conservan operaciones UTF-8 básicas.
if (!function_exists('mb_strlen')) {
    function mb_strlen($value, $encoding = null) {
        $value = (string)$value;
        $n = @preg_match_all('/./us', $value, $matches);
        return $n === false ? strlen($value) : $n;
    }
}
if (!function_exists('mb_substr')) {
    function mb_substr($value, $start, $length = null, $encoding = null) {
        $value = (string)$value;
        $chars = @preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY);
        if ($chars === false) return $length === null ? substr($value, $start) : substr($value, $start, $length);
        return implode('', array_slice($chars, (int)$start, $length === null ? null : (int)$length));
    }
}
if (!function_exists('mb_strtolower')) {
    function mb_strtolower($value, $encoding = null) {
        $value = strtr((string)$value, ['Á'=>'á','É'=>'é','Í'=>'í','Ó'=>'ó','Ú'=>'ú','Ü'=>'ü','Ñ'=>'ñ']);
        return strtolower($value);
    }
}

function mokkaLocalConfig() {
    static $cfg = null;
    if ($cfg !== null) return $cfg;

    $file = __DIR__ . '/config.local.php';
    if (!is_file($file)) {
        mokkaAbort(503, 'Mokka Café aún no está configurado. Copia config.local.sample.php como config.local.php y completa los datos de MySQL que aparecen en InfinityFree → MySQL Databases.');
    }
    $loaded = require $file;
    if (!is_array($loaded)) {
        mokkaAbort(503, 'La configuración local de Mokka Café no es válida. Revisa config.local.php.');
    }
    foreach (['db_host', 'db_name', 'db_user', 'db_pass'] as $key) {
        if (!isset($loaded[$key]) || trim((string)$loaded[$key]) === '' || strpos((string)$loaded[$key], 'REEMPLAZA_') === 0) {
            mokkaAbort(503, 'Faltan credenciales de MySQL en config.local.php. Copia los valores exactos de InfinityFree → MySQL Databases.');
        }
    }
    $cfg = $loaded;
    return $cfg;
}

/** El arranque de esquema solo se repite si sube MOKKA_BOOTSTRAP_VER (no en cada petición). */
function mokkaBootstrapAlDia($db) {
    try {
        $st = $db->query("SELECT valor FROM config WHERE clave = 'bootstrap_ver'");
        $v = $st ? $st->fetchColumn() : false;
        return $v !== false && (int)$v >= MOKKA_BOOTSTRAP_VER;
    } catch (Throwable $e) {
        return false;
    }
}

function mokkaMarcarBootstrap($db) {
    $st = $db->prepare("INSERT INTO config (clave, valor) VALUES ('bootstrap_ver', ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)");
    $st->execute(array((string)MOKKA_BOOTSTRAP_VER));
}

function getDB() {
    static $db = null;
    static $inicializada = false;
    if ($db === null) {
        $cfg = mokkaLocalConfig();
        if (!extension_loaded('pdo_mysql')) {
            error_log('Mokka Café: PDO MySQL no está habilitado en este servidor.');
            mokkaAbort(500, 'El servidor PHP no tiene habilitado PDO MySQL. En InfinityFree verifica el soporte MySQL/PDO del alojamiento.');
        }
        $host = (string)$cfg['db_host'];
        $port = !empty($cfg['db_port']) ? (int)$cfg['db_port'] : 3306;
        $dsn = 'mysql:host=' . $host . ';port=' . $port . ';dbname=' . (string)$cfg['db_name'] . ';charset=utf8mb4';
        try {
            $db = new PDO($dsn, (string)$cfg['db_user'], (string)$cfg['db_pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
            ]);
        } catch (Throwable $e) {
            error_log('Mokka Café DB connection: ' . $e->getMessage());
            mokkaAbort(503, 'No se pudo conectar con MySQL. Revisa host, nombre de base de datos, usuario y contraseña en config.local.php.');
        }
    }

    if (!$inicializada) {
        try {
            if (!mokkaBootstrapAlDia($db)) {
                crearEsquemaMySQL($db);
                migrarDB($db);
                migrar_v2($db);
                migrar_v3($db);
                migrar_v4($db);
                migrar_v7($db);
                migrar_v8($db);
                inicializarDatosMySQL($db);
                mokkaMarcarBootstrap($db);
            }
            $inicializada = true;
        } catch (Throwable $e) {
            error_log('Mokka Café DB bootstrap: ' . $e->getMessage());
            mokkaAbort(500, 'MySQL conectó, pero no se pudieron preparar las tablas de Mokka Café. Verifica los permisos de la base de datos en InfinityFree.');
        }
        try {
            mokka_textos_menu_al_dia($db);
        } catch (Throwable $e) {
            error_log('Mokka Café textos: ' . $e->getMessage());
        }
    }
    return $db;
}

function crearEsquemaMySQL($db) {
    $ddl = [];
    $ddl[] = "CREATE TABLE IF NOT EXISTS categorias (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        nombre VARCHAR(120) NOT NULL,
        slug VARCHAR(120) NOT NULL,
        icono VARCHAR(32) DEFAULT '☕',
        orden INT NOT NULL DEFAULT 0,
        activo TINYINT(1) NOT NULL DEFAULT 1,
        nota VARCHAR(255) NOT NULL DEFAULT '',
        PRIMARY KEY (id), UNIQUE KEY uq_categorias_slug (slug)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    $ddl[] = "CREATE TABLE IF NOT EXISTS productos (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        categoria_id INT UNSIGNED NOT NULL,
        nombre VARCHAR(180) NOT NULL,
        descripcion TEXT NULL,
        ingredientes TEXT NULL,
        precio DECIMAL(10,2) NOT NULL DEFAULT 0,
        imagen VARCHAR(500) NULL,
        destacado TINYINT(1) NOT NULL DEFAULT 0,
        activo TINYINT(1) NOT NULL DEFAULT 1,
        consultar_precio TINYINT(1) NOT NULL DEFAULT 0,
        PRIMARY KEY (id), KEY idx_productos_categoria (categoria_id), KEY idx_productos_activo (activo),
        CONSTRAINT fk_productos_categoria FOREIGN KEY (categoria_id) REFERENCES categorias(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    $ddl[] = "CREATE TABLE IF NOT EXISTS promos (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        nombre VARCHAR(180) NOT NULL,
        descripcion TEXT NULL,
        precio DECIMAL(10,2) NOT NULL DEFAULT 0,
        precio_original DECIMAL(10,2) NULL,
        imagen VARCHAR(500) NULL,
        activo TINYINT(1) NOT NULL DEFAULT 1,
        PRIMARY KEY (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    $ddl[] = "CREATE TABLE IF NOT EXISTS pedidos (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        cliente_nombre VARCHAR(120) NULL,
        cliente_telefono VARCHAR(40) NULL,
        cedula VARCHAR(24) NULL,
        metodo_pago VARCHAR(80) NULL,
        referencia_pago VARCHAR(160) NULL,
        direccion TEXT NULL,
        items LONGTEXT NOT NULL,
        subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,
        tasa_bcv DECIMAL(16,6) NULL,
        total_bs DECIMAL(16,2) NULL,
        tipo_pedido VARCHAR(40) NOT NULL DEFAULT 'Delivery',
        nota TEXT NULL,
        estado VARCHAR(30) NOT NULL DEFAULT 'pendiente',
        origen VARCHAR(24) NOT NULL DEFAULT 'web',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id), KEY idx_pedidos_estado (estado), KEY idx_pedidos_created_at (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    $ddl[] = "CREATE TABLE IF NOT EXISTS config (
        clave VARCHAR(100) NOT NULL,
        valor LONGTEXT NULL,
        PRIMARY KEY (clave)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    $ddl[] = "CREATE TABLE IF NOT EXISTS admin (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        usuario VARCHAR(80) NOT NULL,
        password VARCHAR(255) NOT NULL,
        PRIMARY KEY (id), UNIQUE KEY uq_admin_usuario (usuario)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    $ddl[] = "CREATE TABLE IF NOT EXISTS tasas (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        fecha DATE NULL,
        tasa DECIMAL(16,6) NOT NULL,
        fuente VARCHAR(120) NULL,
        obtenida_en BIGINT NULL,
        PRIMARY KEY (id), KEY idx_tasas_fecha (fecha)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    $ddl[] = "CREATE TABLE IF NOT EXISTS mensajes (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        conversation_id VARCHAR(191) NULL,
        message_id VARCHAR(191) NULL,
        plataforma VARCHAR(40) NULL,
        usuario VARCHAR(191) NULL,
        mensaje TEXT NULL,
        respuesta TEXT NULL,
        fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id), UNIQUE KEY uq_mensajes_message_id (message_id), KEY idx_mensajes_fecha (fecha)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    foreach ($ddl as $sql) $db->exec($sql);
}

function mokkaColumnaExiste($db, $tabla, $columna) {
    $st = $db->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
    $st->execute([$tabla, $columna]);
    return (int)$st->fetchColumn() > 0;
}

function mokkaAgregarColumna($db, $tabla, $columna, $definicion) {
    if (!mokkaColumnaExiste($db, $tabla, $columna)) {
        // Los nombres se pasan como literales internos de esta aplicación, no desde el usuario.
        $db->exec("ALTER TABLE `$tabla` ADD COLUMN `$columna` $definicion");
    }
}

function migrarDB($db) {
    $columnas = [
        'pedidos' => [
            'cedula' => 'VARCHAR(24) NULL',
            'metodo_pago' => 'VARCHAR(80) NULL',
            'referencia_pago' => 'VARCHAR(160) NULL',
            'direccion' => 'TEXT NULL',
            'origen' => "VARCHAR(24) NOT NULL DEFAULT 'web'",
            'created_at' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
        ],
        'productos' => ['consultar_precio' => 'TINYINT(1) NOT NULL DEFAULT 0'],
        'categorias' => ['nota' => "VARCHAR(255) NOT NULL DEFAULT ''"],
        'mensajes' => [
            'conversation_id' => 'VARCHAR(191) NULL',
            'message_id' => 'VARCHAR(191) NULL',
            'plataforma' => 'VARCHAR(40) NULL',
            'usuario' => 'VARCHAR(191) NULL',
            'mensaje' => 'TEXT NULL',
            'respuesta' => 'TEXT NULL',
            'fecha' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
        ],
    ];
    foreach ($columnas as $tabla => $campos) {
        foreach ($campos as $columna => $definicion) mokkaAgregarColumna($db, $tabla, $columna, $definicion);
    }
    $db->exec("INSERT IGNORE INTO config (clave, valor) VALUES ('datos_pago', '')");
    $st = $db->prepare("INSERT IGNORE INTO config (clave, valor) VALUES ('cron_key', ?)");
    $st->execute([bin2hex(random_bytes(16))]);
}

function inicializarDatosMySQL($db) {
    $totalCategorias = (int)$db->query('SELECT COUNT(*) FROM categorias')->fetchColumn();
    if ($totalCategorias === 0) {
        cargarMenuReal($db, false);
    }

    $m = json_decode(file_get_contents(__DIR__ . '/menu_real.json'), true);
    $cfg = (is_array($m['config'] ?? null) ? $m['config'] : []) + ['tasa_bcv' => '0', 'tasa_actualizada' => '0'];
    $ins = $db->prepare('INSERT IGNORE INTO config (clave, valor) VALUES (?, ?)');
    foreach ($cfg as $k => $v) $ins->execute([(string)$k, (string)$v]);

    // Ya no se crea ningún administrador con clave predeterminada: el primero se crea desde admin.php
    // con la clave de instalación (setup_key) definida en config.local.php.
}

// Carga el menú desde el JSON del proyecto. Solo reemplaza productos/categorías/promos cuando se solicita desde el admin.
function cargarMenuReal($db, $reemplazar = false) {
    $archivo = __DIR__ . '/menu_real.json';
    $m = is_file($archivo) ? json_decode(file_get_contents($archivo), true) : null;
    if (!$m || !isset($m['categorias'], $m['promos'])) throw new Exception('menu_real.json no es válido');
    $db->beginTransaction();
    try {
        if ($reemplazar) {
            $db->exec('DELETE FROM productos');
            $db->exec('DELETE FROM promos');
            $db->exec('DELETE FROM categorias');
        }
        $c = $db->prepare('INSERT INTO categorias (nombre, slug, icono, orden, nota) VALUES (?,?,?,?,?)');
        $p = $db->prepare('INSERT INTO productos (categoria_id, nombre, descripcion, ingredientes, precio, imagen, destacado, consultar_precio) VALUES (?,?,?,?,?,?,?,?)');
        foreach ($m['categorias'] as $i => $cat) {
            $c->execute([$cat['nombre'], $cat['slug'], $cat['icono'] ?? '☕', $i + 1, $cat['nota'] ?? '']);
            $cid = (int)$db->lastInsertId();
            foreach ($cat['productos'] as $pr) {
                $p->execute([$cid, $pr['nombre'], $pr['descripcion'] ?? '', $pr['ingredientes'] ?? '',
                    $pr['precio'], $pr['imagen'] ?? '', !empty($pr['destacado']) ? 1 : 0, !empty($pr['consultar_precio']) ? 1 : 0]);
            }
        }
        $pm = $db->prepare('INSERT INTO promos (nombre, descripcion, precio, precio_original, imagen) VALUES (?,?,?,?,?)');
        foreach ($m['promos'] as $pr) $pm->execute([$pr['nombre'], $pr['descripcion'] ?? '', $pr['precio'], $pr['precio_original'] ?? null, $pr['imagen'] ?? '']);
        if ($reemplazar) {
            $st = $db->prepare('INSERT INTO config (clave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)');
            foreach (($m['config'] ?? []) as $k => $v) $st->execute([(string)$k, (string)$v]);
        }
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

// ============================================================
// MÉTODOS DE PAGO (edítalos aquí). 'ref' = pedir número de referencia
// ============================================================
function metodosPago() {
    return [
        ['nombre' => 'Pago móvil',      'ref' => true],
        ['nombre' => 'Transferencia',   'ref' => true],
        ['nombre' => 'Zelle',           'ref' => true],
        ['nombre' => 'Efectivo USD',    'ref' => false],
        ['nombre' => 'Efectivo Bs',     'ref' => false],
        ['nombre' => 'Punto de venta',  'ref' => false],
    ];
}

function buscarMetodoPago($nombre) {
    foreach (metodosPago() as $m) {
        if (mb_strtolower($m['nombre']) === mb_strtolower(trim((string)$nombre))) return $m;
    }
    return null;
}

// ============================================================
// VALIDACIÓN / NORMALIZACIÓN (la usan el chatbot y el CRM)
// ============================================================


/**
 * Convierte [{id, qty, nota}] del cliente en items con precio REAL de la BD.
 * Nunca se confía en el precio que manda el navegador.
 */
function construirItems($db, $crudos) {
    $items = [];
    $subtotal = 0.0;
    foreach ((array)$crudos as $it) {
        $qty = (int)($it['qty'] ?? 0);
        if ($qty < 1 || $qty > 50) continue;
        $id = (string)($it['id'] ?? '');
        $nota = mb_substr(trim((string)($it['nota'] ?? '')), 0, 200);

        if (preg_match('/promo-(\d+)$/', $id, $m)) {
            $st = $db->prepare("SELECT id, nombre, precio FROM promos WHERE id = ? AND activo = 1");
            $st->execute([$m[1]]);
            $row = $st->fetch();
            $clave = 'promo-' . $m[1];
        } elseif (ctype_digit($id)) {
            $st = $db->prepare("SELECT id, nombre, precio, consultar_precio FROM productos WHERE id = ? AND activo = 1");
            $st->execute([$id]);
            $row = $st->fetch();
            $clave = (int)$id;
        } else {
            continue;
        }
        if (!$row) continue;

        // Los productos de precio por consultar no pueden entrar al pedido con precio cero
        // ni aunque el cliente manipule el cuerpo de la solicitud. Primero debe configurarse
        // un precio fijo o el equipo debe confirmar el importe por WhatsApp.
        if (!preg_match('/^promo-/', (string)$clave)
            && (!empty($row['consultar_precio']) || (float)$row['precio'] <= 0)) {
            return [[], 0.0, 'El precio de "' . $row['nombre'] . '" debe consultarse antes de incluirlo en un pedido.'];
        }

        $items[] = ['id' => $clave, 'nombre' => $row['nombre'], 'precio' => (float)$row['precio'], 'qty' => $qty, 'nota' => $nota];
        $subtotal += $row['precio'] * $qty;
    }
    return [$items, round($subtotal, 2), null];
}

function getConfig($clave, $default = '') {
    $db = getDB();
    $stmt = $db->prepare('SELECT valor FROM config WHERE clave = ?');
    $stmt->execute([$clave]);
    $r = $stmt->fetch();
    return $r ? $r['valor'] : $default;
}

function setConfig($clave, $valor) {
    $db = getDB();
    $stmt = $db->prepare('INSERT INTO config (clave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)');
    $stmt->execute([$clave, $valor]);
}

// ============================================================
// TASA BCV  (se actualiza sola, al menos una vez al día)
//  - getTasaBCV():              lee la tasa guardada (rápido, sin red)
//  - refrescarTasaSiHaceFalta(): consulta fuentes si la tasa tiene > TASA_TTL segundos
//  - cron_tasa.php:             actualización diaria programada (opcional)
// ============================================================
define('TASA_TTL', 2 * 3600);        // se revisa como máximo cada 2 horas
define('TASA_REINTENTO', 15 * 60);   // si todas las fuentes fallan, espera 15 min

function _descargar($url, $verificarSSL = true) {
    $ctx = stream_context_create([
        'http' => ['timeout' => 6, 'user_agent' => 'Mozilla/5.0 (compatible; MokkaCafe/1.0)', 'ignore_errors' => true],
        'ssl'  => ['verify_peer' => $verificarSSL, 'verify_peer_name' => $verificarSSL],
    ]);
    $r = @file_get_contents($url, false, $ctx);
    return $r === false ? '' : $r;
}

function _numeroVE($txt) {   // "36,70230000" o "1.234,56" -> float
    $txt = trim($txt);
    if (strpos($txt, ',') !== false) $txt = str_replace(',', '.', str_replace('.', '', $txt));
    return (float)$txt;
}

// Devuelve [tasa, fecha(YYYY-MM-DD), fuente] o [0, '', '']
function consultarFuentesTasa() {
    // 1) Página oficial del BCV. Su certificado suele llegar con la cadena incompleta,
    //    por eso aquí (solo lectura de un dato público) no se verifica el SSL.
    $html = _descargar('https://www.bcv.org.ve/', false);
    if ($html) {
        $tasa = 0;
        if (preg_match('/id="dolar"[\s\S]*?<strong[^>]*>\s*([\d.,]+)\s*<\/strong>/i', $html, $m)) $tasa = _numeroVE($m[1]);
        if ($tasa > 0) {
            $fecha = date('Y-m-d');
            if (preg_match('/Fecha\s*Valor[\s\S]{0,300}?content="(\d{4}-\d{2}-\d{2})/i', $html, $f)) $fecha = $f[1];
            return [$tasa, $fecha, 'bcv.org.ve'];
        }
    }
    // 2) DolarAPI (replica el dólar oficial del BCV en JSON)
    $j = json_decode(_descargar('https://ve.dolarapi.com/v1/dolares/oficial'), true);
    if (is_array($j)) {
        $t = (float)($j['promedio'] ?? $j['venta'] ?? 0);
        if ($t > 0) {
            $fecha = !empty($j['fechaActualizacion']) ? substr($j['fechaActualizacion'], 0, 10) : date('Y-m-d');
            return [$t, $fecha, 'dolarapi.com'];
        }
    }
    // 3) ExchangeDyn
    $j = json_decode(_descargar('https://api.exchangedyn.com/markets/quotes/ve/'), true);
    if (isset($j['sources']['bcv']['rate']) && (float)$j['sources']['bcv']['rate'] > 0) {
        return [(float)$j['sources']['bcv']['rate'], date('Y-m-d'), 'exchangedyn.com'];
    }
    return [0, '', ''];
}

function refrescarTasaSiHaceFalta($forzar = false) {
    $db = getDB();
    $actual   = (float)getConfig('tasa_bcv', '0');
    $ultima   = (int)getConfig('tasa_actualizada', '0');
    $intento  = (int)getConfig('tasa_intento', '0');

    if (!$forzar && $actual > 0) {
        if (time() - $ultima < TASA_TTL) return $actual;
        if (time() - $intento < TASA_REINTENTO) return $actual;
    }
    setConfig('tasa_intento', (string)time());

    [$tasa, $fecha, $fuente] = consultarFuentesTasa();
    if ($tasa <= 0) {
        setConfig('tasa_aviso', 'No se pudo consultar la tasa (' . date('d/m H:i') . '). Se mantiene la última conocida.');
        return $actual;
    }
    // Protección contra datos raros: no aceptar saltos de más de 40 % respecto a la tasa anterior
    if ($actual > 0 && abs($tasa - $actual) / $actual > 0.40) {
        setConfig('tasa_aviso', 'Se ignoró una tasa sospechosa (' . number_format($tasa, 2) . ' desde ' . $fuente . '). Si es correcta, actualízala desde el admin.');
        return $actual;
    }

    setConfig('tasa_bcv', (string)$tasa);
    setConfig('tasa_actualizada', (string)time());
    setConfig('tasa_fecha', $fecha);
    setConfig('tasa_fuente', $fuente);
    setConfig('tasa_aviso', '');

    $ult = $db->query("SELECT tasa, fecha FROM tasas ORDER BY id DESC LIMIT 1")->fetch();
    if (!$ult || abs((float)$ult['tasa'] - $tasa) > 0.0000001 || $ult['fecha'] !== $fecha) {
        $db->prepare("INSERT INTO tasas (fecha, tasa, fuente, obtenida_en) VALUES (?,?,?,?)")
           ->execute([$fecha, $tasa, $fuente, time()]);
    }
    return $tasa;
}

// Compatibilidad: el admin y otros archivos llaman a obtenerTasaBCV()
function obtenerTasaBCV() { return refrescarTasaSiHaceFalta(true); }

// Lectura rápida (sin red): no hace esperar al visitante. La actualiza api.php?action=tasa
// (la página la llama al cargar) y, si quieres, cron_tasa.php.
function getTasaBCV() {
    return (float)getConfig('tasa_bcv', '0');
}

// Fecha del valor vigente (para mostrar "Tasa BCV al 27/10")
function getTasaInfo() {
    $f = getConfig('tasa_fecha', '');
    return [
        'tasa'   => (float)getConfig('tasa_bcv', '0'),
        'fecha'  => $f,
        'fecha_fmt' => $f ? date('d/m/Y', strtotime($f)) : '',
        'fuente' => getConfig('tasa_fuente', ''),
        'actualizada' => (int)getConfig('tasa_actualizada', '0'),
    ];
}

// "Bs. 1.234,56" (formato venezolano)
function fmtBsPHP($usd, $tasa) {
    return 'Bs. ' . number_format($usd * $tasa, 2, ',', '.');
}


// ============================================================
// GUARDAR PEDIDO (una sola lógica para chatbot, web y CRM)
// $origen: 'web' | 'chatbot' | 'crm'
// Devuelve ['ok'=>true, ...] o ['ok'=>false, 'campo'=>..., 'error'=>...]
// ============================================================
function guardarPedido($input, $origen = 'web') {
    $db = getDB();
    if (!is_array($input)) return ['ok' => false, 'error' => 'Solicitud inválida'];

    $tipo = $input['tipo'] ?? 'Delivery';
    if (!in_array($tipo, ['Delivery', 'Para llevar', 'Local'], true)) {
        return ['ok' => false, 'campo' => 'tipo', 'error' => 'Tipo de orden no válido'];
    }

    $cedula = normalizarCedula($input['cedula'] ?? '');
    if (!$cedula) return ['ok' => false, 'campo' => 'cedula', 'error' => 'La cédula no es válida (ej: V-12345678)'];

    $nombre = trim((string)($input['nombre'] ?? ''));
    if (mb_strlen($nombre) < 2 || mb_strlen($nombre) > 80) {
        return ['ok' => false, 'campo' => 'nombre', 'error' => 'Escribe el nombre del cliente'];
    }

    $telefono = normalizarTelefono($input['telefono'] ?? '');
    if (!$telefono) return ['ok' => false, 'campo' => 'telefono', 'error' => 'El teléfono no es válido (ej: 0412-1234567)'];

    $direccion = trim((string)($input['direccion'] ?? ''));
    if ($tipo === 'Delivery' && mb_strlen($direccion) < 8) {
        return ['ok' => false, 'campo' => 'direccion', 'error' => 'Indica una dirección de entrega'];
    }
    if ($tipo !== 'Delivery') $direccion = '';

    $metodo = buscarMetodoPago($input['metodo_pago'] ?? '');
    if (!$metodo) return ['ok' => false, 'campo' => 'metodo', 'error' => 'Método de pago no válido'];

    $referencia = trim((string)($input['referencia_pago'] ?? ''));
    if ($metodo['ref'] && mb_strlen($referencia) < 4) {
        return ['ok' => false, 'campo' => 'referencia', 'error' => 'Falta el número de referencia del pago'];
    }
    if (!$metodo['ref']) $referencia = '';

    // Los precios se leen de la BD, nunca del navegador
    [$items, $subtotal, $errorItems] = construirItems($db, $input['items'] ?? []);
    if ($errorItems) return ['ok' => false, 'campo' => 'items', 'error' => $errorItems];
    if (!$items) return ['ok' => false, 'campo' => 'items', 'error' => 'El pedido está vacío'];

    $tasa    = getTasaBCV();
    if ($tasa <= 0) $tasa = refrescarTasaSiHaceFalta();
    $totalBs = $subtotal * $tasa;
    $nota    = mb_substr(trim((string)($input['nota'] ?? '')), 0, 300);
    if (!in_array($origen, ['web', 'chatbot', 'crm'], true)) $origen = 'web';

    $errStock = inventario_verificar($db, $items);
    if ($errStock) return ['ok' => false, 'campo' => 'items', 'error' => $errStock];

    $stmt = $db->prepare("INSERT INTO pedidos
        (cliente_nombre, cliente_telefono, cedula, direccion, metodo_pago, referencia_pago,
         items, subtotal, tasa_bcv, total_bs, tipo_pedido, nota, estado, origen)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?, 'pendiente', ?)");
    try {
        $db->beginTransaction();
        $stmt->execute([
            $nombre, $telefono, $cedula, $direccion, $metodo['nombre'], $referencia,
            json_encode($items, JSON_UNESCAPED_UNICODE), $subtotal, $tasa, $totalBs, $tipo, $nota, $origen
        ]);
        $pedidoId = (int)$db->lastInsertId();
        $errStock = inventario_descontar($db, $items);
        if ($errStock) {
            $db->rollBack();
            return ['ok' => false, 'campo' => 'items', 'error' => $errStock];
        }
        $db->prepare('INSERT INTO pedido_estados_historial (pedido_id, estado_anterior, estado_nuevo, motivo, por_usuario) VALUES (?, NULL, ?, ?, ?)')
           ->execute([$pedidoId, 'pendiente', 'Pedido creado', $origen]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('Mokka guardarPedido: ' . get_class($e) . ' código ' . $e->getCode());
        return ['ok' => false, 'error' => 'No se pudo registrar el pedido. Inténtalo de nuevo en unos minutos.'];
    }

    return [
        'ok' => true,
        'pedido_id' => $pedidoId,
        'items' => $items,
        'subtotal' => $subtotal,
        'tasa' => $tasa,
        'total_bs' => $totalBs,
        'cedula' => $cedula,
        'telefono' => $telefono,
    ];
}
