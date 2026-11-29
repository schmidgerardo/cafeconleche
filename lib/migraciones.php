<?php
// lib/migraciones.php · Migración v2 (solo MySQL de producción). Es ADITIVA: no borra ni renombra nada.
// Se ejecuta una sola vez: después queda guardada schema_version en la tabla `config`.
require_once __DIR__ . '/cfg.php';

const MOKKA_SCHEMA_VERSION = 2;
// Versión del arranque de esquema: al subirla, getDB() vuelve a ejecutar migraciones UNA vez (no en cada petición).
const MOKKA_BOOTSTRAP_VER = 8;
// Solo sirve para DETECTAR la clave inicial heredada y obligar a cambiarla en el primer acceso.
const MOKKA_CLAVE_INICIAL = 'mokka2024';

function mokkaVersionEsquema($db) {
    try {
        $st = $db->query("SELECT valor FROM config WHERE clave = 'schema_version'");
        $v = $st ? $st->fetchColumn() : false;
        return $v === false ? 0 : (int)$v;
    } catch (Throwable $e) {
        return 0;
    }
}

function mokkaIndiceExiste($db, $tabla, $indice) {
    $st = $db->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?');
    $st->execute([$tabla, $indice]);
    return (int)$st->fetchColumn() > 0;
}

function migrar_v2($db) {
    $esNuevoPago = !mokkaColumnaExiste($db, 'pedidos', 'pago_estado');
    $esNuevoAdmin = !mokkaColumnaExiste($db, 'admin', 'debe_cambiar');

    $columnas = [
        'pedidos' => [
            'total_usd_centavos'   => 'INT UNSIGNED NULL',
            'total_bs_centavos'    => 'BIGINT UNSIGNED NULL',
            'monto_pagar_centavos' => 'BIGINT UNSIGNED NULL',
            'moneda_pago'          => 'VARCHAR(8) NULL',
            'cotizacion_vence'     => 'DATETIME NULL',
            'pago_estado'          => "VARCHAR(20) NOT NULL DEFAULT 'por_pagar'",
            'pago_reportado_en'    => 'DATETIME NULL',
            'codigo'               => 'VARCHAR(32) NULL',
            'idem'                 => 'VARCHAR(64) NULL',
            'recotizaciones'       => 'TINYINT UNSIGNED NOT NULL DEFAULT 0',
            'anonimizado_en'       => 'DATETIME NULL',
        ],
        'admin' => ['debe_cambiar' => 'TINYINT(1) NOT NULL DEFAULT 0'],
    ];
    foreach ($columnas as $tabla => $campos) {
        foreach ($campos as $col => $def) mokkaAgregarColumna($db, $tabla, $col, $def);
    }

    // Órdenes anteriores: se marcan según lo que ya se sabía de su pago.
    if ($esNuevoPago) {
        $db->exec("UPDATE pedidos SET pago_estado = CASE WHEN referencia_pago IS NOT NULL AND referencia_pago <> '' THEN 'reportado' ELSE 'sin_dato' END");
    }
    if (!mokkaIndiceExiste($db, 'pedidos', 'uq_pedidos_idem'))   $db->exec('CREATE UNIQUE INDEX uq_pedidos_idem ON pedidos (idem)');
    if (!mokkaIndiceExiste($db, 'pedidos', 'idx_pedidos_pago'))  $db->exec('CREATE INDEX idx_pedidos_pago ON pedidos (pago_estado)');

    $db->exec("CREATE TABLE IF NOT EXISTS producto_grupos (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        producto_id INT UNSIGNED NOT NULL,
        nombre VARCHAR(80) NOT NULL,
        tipo VARCHAR(10) NOT NULL DEFAULT 'una',
        obligatorio TINYINT(1) NOT NULL DEFAULT 0,
        orden INT NOT NULL DEFAULT 0,
        activo TINYINT(1) NOT NULL DEFAULT 1,
        PRIMARY KEY (id), KEY idx_pg_producto (producto_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS producto_opciones (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        grupo_id INT UNSIGNED NOT NULL,
        nombre VARCHAR(80) NOT NULL,
        extra_centavos INT NOT NULL DEFAULT 0,
        orden INT NOT NULL DEFAULT 0,
        activo TINYINT(1) NOT NULL DEFAULT 1,
        PRIMARY KEY (id), KEY idx_po_grupo (grupo_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS intentos (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        tipo VARCHAR(20) NOT NULL,
        clave VARCHAR(64) NOT NULL,
        creado_en INT UNSIGNED NOT NULL,
        PRIMARY KEY (id), KEY idx_intentos (tipo, clave, creado_en)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Valores por defecto (los datos de cobro se completan desde el admin; aquí NO va ningún dato real).
    $ins = $db->prepare('INSERT IGNORE INTO config (clave, valor) VALUES (?, ?)');
    $defaults = [
        'app_secret' => bin2hex(random_bytes(32)),
        'cron_key' => bin2hex(random_bytes(12)),
        'cotizacion_minutos' => '30',
        'retencion_dias' => '90',
        'retencion_alcance' => 'cedula_dir_tel',
        'datos_pago' => '', 'datos_transferencia' => '', 'datos_zelle' => '',
        'datos_binance' => '', 'datos_okx' => '', 'datos_bybit' => '',
        'pago_movil_qr' => '',
    ];
    foreach ($defaults as $k => $v) $ins->execute([$k, $v]);

    // La clave inicial conocida obliga a cambiarla en el primer acceso al admin.
    if ($esNuevoAdmin) {
        foreach ($db->query('SELECT id, password FROM admin')->fetchAll(PDO::FETCH_ASSOC) as $a) {
            if (password_verify(MOKKA_CLAVE_INICIAL, $a['password'])) {
                $db->prepare('UPDATE admin SET debe_cambiar = 1 WHERE id = ?')->execute([(int)$a['id']]);
            }
        }
    }

    sembrar_opciones_menu($db);
}

/** Opciones que ya figuran en la carta del local. Tamaño, leche y extras se agregan desde el admin. */
function sembrar_opciones_menu($db) {
    if ((int)$db->query('SELECT COUNT(*) FROM producto_grupos')->fetchColumn() > 0) return;
    $reglas = [
        ['Presentación', 'una', 1, ['Caliente' => 0, 'Frío' => 0, 'Frappé' => 0],
            ['Expresso', 'Americano', 'Café con leche', 'Café Mocca', 'Cappuccino', 'Latte Nutella', 'Latte Caramelo', 'Café Bombón', 'Latte Vainilla']],
        ['Proteína', 'una', 1, ['Carne' => 0, 'Pollo' => 0], ['Hamburguesa clásica']],
        ['Bebida', 'una', 1, ['Refresco' => 0, 'Nestea' => 0], ['Pasticho con bebida']],
        ['Tipo de pollo', 'una', 1, ['A la plancha' => 0, 'Crispy (+$2)' => 200], ['Suprema de pollo']],
    ];
    $buscar = $db->prepare('SELECT id FROM productos WHERE nombre = ?');
    $g = $db->prepare('INSERT INTO producto_grupos (producto_id, nombre, tipo, obligatorio, orden) VALUES (?, ?, ?, ?, 0)');
    $o = $db->prepare('INSERT INTO producto_opciones (grupo_id, nombre, extra_centavos, orden) VALUES (?, ?, ?, ?)');
    foreach ($reglas as $r) {
        foreach ($r[4] as $nombreProd) {
            $buscar->execute([$nombreProd]);
            $pid = $buscar->fetchColumn();
            if (!$pid) continue;
            $g->execute([(int)$pid, $r[0], $r[1], $r[2]]);
            $gid = (int)$db->lastInsertId();
            $i = 0;
            foreach ($r[3] as $nombreOpc => $extra) $o->execute([$gid, $nombreOpc, $extra, $i++]);
        }
    }
}


/** Migración v3 (aditiva): estados de pedido con historial, inventario, FAQ del chatbot, notas de clientes y roles. */
function migrar_v3($db) {
    $db->exec("CREATE TABLE IF NOT EXISTS pedido_estados_historial (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        pedido_id BIGINT UNSIGNED NOT NULL,
        estado_anterior VARCHAR(30) NULL,
        estado_nuevo VARCHAR(30) NOT NULL,
        motivo VARCHAR(255) NOT NULL DEFAULT '',
        por_usuario VARCHAR(80) NOT NULL DEFAULT '',
        creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id), KEY idx_peh_pedido (pedido_id, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS clientes_notas (
        telefono VARCHAR(40) NOT NULL,
        nota TEXT NULL,
        actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (telefono)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS chatbot_faq (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        pregunta VARCHAR(200) NOT NULL,
        palabras VARCHAR(255) NOT NULL DEFAULT '',
        respuesta TEXT NOT NULL,
        activo TINYINT(1) NOT NULL DEFAULT 1,
        orden INT NOT NULL DEFAULT 0,
        PRIMARY KEY (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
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

    $columnas = array(
        'pedidos' => array('motivo_cancelacion' => 'VARCHAR(255) NULL'),
        'productos' => array(
            'controla_stock' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'stock' => 'INT NOT NULL DEFAULT 0',
            'stock_minimo' => 'INT NOT NULL DEFAULT 0',
        ),
        'admin' => array('rol' => "VARCHAR(20) NOT NULL DEFAULT 'admin'"),
        'chatbot_conversaciones' => array(
            'estado' => "VARCHAR(20) NOT NULL DEFAULT 'ia'",
            'operador' => 'VARCHAR(80) NULL',
        ),
    );
    foreach ($columnas as $tabla => $campos) {
        foreach ($campos as $col => $def) mokkaAgregarColumna($db, $tabla, $col, $def);
    }

    // 'completado' (estado antiguo) pasa a 'entregado'.
    $db->exec("UPDATE pedidos SET estado = 'entregado' WHERE estado = 'completado'");

    // Cuentas que aún tengan la clave inicial heredada deben cambiarla en el siguiente acceso.
    foreach ($db->query('SELECT id, password FROM admin')->fetchAll(PDO::FETCH_ASSOC) as $a) {
        if (password_verify(MOKKA_CLAVE_INICIAL, $a['password'])) {
            $db->prepare('UPDATE admin SET debe_cambiar = 1 WHERE id = ?')->execute(array((int)$a['id']));
        }
    }
}

/** Migración v4 (aditiva): el operador del CRM puede responder en el mismo hilo del chat web. */
function migrar_v4($db) {
    try {
        $db->exec("ALTER TABLE chatbot_mensajes MODIFY rol VARCHAR(24) NOT NULL");
    } catch (Throwable $e) {
        // SQLite u homólogos: el ENUM no existe; el INSERT con rol=operador basta.
    }
}

function mokka_clave_nombre($nombre) {
    $s = trim((string)$nombre);
    if (function_exists('mb_strtolower')) $s = mb_strtolower($s, 'UTF-8');
    else $s = strtolower($s);
    return preg_replace('/\s+/', ' ', $s);
}

/** Copia descripción e ingredientes del catálogo editorial. No cambia precios, fotos, stock ni categorías. */
function mokka_aplicar_textos_menu($db) {
    require_once __DIR__ . '/textos_menu.php';
    $lista = mokka_textos_menu_editorial();
    if (!$lista) return false;
    $porNombre = array();
    foreach ($db->query('SELECT id, nombre FROM productos')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $porNombre[mokka_clave_nombre($r['nombre'])] = (int)$r['id'];
    }
    $upd = $db->prepare('UPDATE productos SET descripcion = ?, ingredientes = ? WHERE id = ?');
    $fallos = 0;
    $hechos = 0;
    foreach ($lista as $pr) {
        if (!is_array($pr)) continue;
        $clave = mokka_clave_nombre(isset($pr['nombre']) ? $pr['nombre'] : '');
        if ($clave === '' || !isset($porNombre[$clave])) continue;
        $desc = isset($pr['descripcion']) ? trim((string)$pr['descripcion']) : '';
        $ing = isset($pr['ingredientes']) ? trim((string)$pr['ingredientes']) : '';
        if ($desc === '' && $ing === '') continue;
        try {
            $upd->execute(array($desc, $ing, $porNombre[$clave]));
            $hechos++;
        } catch (Throwable $e) {
            $fallos++;
            error_log('Mokka Café texto ' . $clave . ': ' . $e->getMessage());
        }
    }
    return $fallos === 0 && $hechos > 0;
}

/** Copia los textos una vez por versión del catálogo, al abrir el sitio. */
function mokka_textos_menu_al_dia($db) {
    require_once __DIR__ . '/textos_menu.php';
    $lista = mokka_textos_menu_editorial();
    if (!$lista) return;
    $hash = md5(json_encode($lista));
    $actual = '';
    try {
        $st = $db->query("SELECT valor FROM config WHERE clave = 'menu_textos_hash'");
        if ($st) $actual = (string)$st->fetchColumn();
    } catch (Throwable $e) {
        $actual = '';
    }
    if ($actual === $hash) return;
    if (!mokka_aplicar_textos_menu($db)) return;
    $up = $db->prepare("INSERT INTO config (clave, valor) VALUES ('menu_textos_hash', ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)");
    $up->execute(array($hash));
}

function migrar_v5($db) {
    mokka_aplicar_textos_menu($db);
}

/** Vuelve a copiar los textos completos, incluidos los postres que faltaban en el archivo anterior. */
function migrar_v6($db) {
    mokka_aplicar_textos_menu($db);
}

/** Perfil del cliente: guarda nombre, teléfono, cédula y dirección para no pedirlos en cada orden. */
/** Captura del pago enviada por el cliente (ruta relativa dentro de uploads/). */
function migrar_v8($db) {
    mokkaAgregarColumna($db, 'pedidos', 'comprobante', 'VARCHAR(180) NULL');
}

function migrar_v7($db) {
    $db->exec("CREATE TABLE IF NOT EXISTS perfiles (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        nombre VARCHAR(80) NOT NULL,
        telefono VARCHAR(20) NOT NULL,
        cedula VARCHAR(16) NOT NULL,
        direccion VARCHAR(200) NOT NULL DEFAULT '',
        clave_hash VARCHAR(255) NOT NULL,
        creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY perfiles_telefono (telefono)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
