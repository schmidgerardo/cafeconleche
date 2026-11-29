<?php
// lib/seguridad.php · Sesiones, cabeceras, tokens anti-abuso, límite de intentos y logs sin datos personales.
require_once __DIR__ . '/cfg.php';

function es_https() {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
}

/** Inicia la sesión con cookie HttpOnly + SameSite=Lax (+ Secure si hay HTTPS). */
function iniciar_sesion_segura() {
    if (session_status() !== PHP_SESSION_NONE) return;
    @ini_set('session.use_strict_mode', '1');
    @ini_set('session.use_only_cookies', '1');
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params(array('lifetime' => 0, 'path' => '/', 'secure' => es_https(), 'httponly' => true, 'samesite' => 'Lax'));
    } else {
        session_set_cookie_params(0, '/; samesite=Lax', '', es_https(), true);
    }
    session_start();
}

/** Cabeceras de seguridad. $tipo = 'html' | 'api' */
function enviar_cabeceras_seguridad($tipo = 'html') {
    if (headers_sent()) return;
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    if (es_https()) header('Strict-Transport-Security: max-age=15552000');
    if ($tipo === 'api') {
        header('Cache-Control: no-store');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
        return;
    }
    // Nota: 'unsafe-inline' sigue permitido porque las páginas usan manejadores onclick en línea.
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; "
         . "style-src 'self' 'unsafe-inline'; font-src 'self'; "
         . "img-src 'self' data: https:; connect-src 'self'; object-src 'none'; base-uri 'self'; "
         . "form-action 'self'; frame-ancestors 'self'");
}

function ip_cliente() {
    foreach (array('HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR') as $h) {
        if (!empty($_SERVER[$h])) {
            $partes = explode(',', (string)$_SERVER[$h]);
            $ip = trim($partes[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
        }
    }
    return '0.0.0.0';
}

/** Secreto de la aplicación (se genera una vez y vive en la base de datos, no en el código). */
function secreto_app($db) {
    $s = cfg_get($db, 'app_secret', '');
    if ($s === '') {
        $s = bin2hex(random_bytes(32));
        cfg_set($db, 'app_secret', $s);
    }
    return $s;
}

/** Huella no reversible (IP, teléfono...) para contar intentos sin guardar el dato real. */
function hash_clave($db, $valor) {
    return substr(hash_hmac('sha256', (string)$valor, secreto_app($db)), 0, 32);
}

// ---------- Token anti-abuso (firmado, con caducidad) ----------
function emitir_token($db, $ahora = null) {
    $ahora = $ahora ? (int)$ahora : time();
    $base = 'v1.' . $ahora . '.' . bin2hex(random_bytes(6));
    return $base . '.' . substr(hash_hmac('sha256', $base, secreto_app($db)), 0, 32);
}

function validar_token($db, $t, $ahora = null, $ttl = 10800) {
    if (!is_string($t)) return false;
    $p = explode('.', $t);
    if (count($p) !== 4 || $p[0] !== 'v1' || !ctype_digit($p[1])) return false;
    $esperado = substr(hash_hmac('sha256', $p[0] . '.' . $p[1] . '.' . $p[2], secreto_app($db)), 0, 32);
    if (!hash_equals($esperado, $p[3])) return false;
    $ahora = $ahora ? (int)$ahora : time();
    $ts = (int)$p[1];
    return $ts <= $ahora + 60 && ($ahora - $ts) <= $ttl;
}

/** Verifica que la petición venga de esta misma página (Origin / Sec-Fetch-Site). */
function origen_valido() {
    $host = isset($_SERVER['HTTP_HOST']) ? strtolower((string)$_SERVER['HTTP_HOST']) : '';
    if (!empty($_SERVER['HTTP_ORIGIN'])) {
        $o = strtolower((string)parse_url((string)$_SERVER['HTTP_ORIGIN'], PHP_URL_HOST));
        $port = parse_url((string)$_SERVER['HTTP_ORIGIN'], PHP_URL_PORT);
        $oh = $port ? $o . ':' . $port : $o;
        if ($oh !== $host && $o !== preg_replace('/:\d+$/', '', $host)) return false;
    }
    if (!empty($_SERVER['HTTP_SEC_FETCH_SITE']) && !in_array($_SERVER['HTTP_SEC_FETCH_SITE'], array('same-origin', 'none'), true)) {
        return false;
    }
    return true;
}

// ---------- Límite de intentos (en MySQL: el hosting no tiene Redis) ----------
function intentos_contar($db, $tipo, $clave, $ventana, $ahora = null) {
    $ahora = $ahora ? (int)$ahora : time();
    $st = $db->prepare('SELECT COUNT(*) FROM intentos WHERE tipo = ? AND clave = ? AND creado_en >= ?');
    $st->execute(array($tipo, $clave, $ahora - (int)$ventana));
    return (int)$st->fetchColumn();
}

function intentos_registrar($db, $tipo, $clave, $ahora = null) {
    $ahora = $ahora ? (int)$ahora : time();
    $db->prepare('INSERT INTO intentos (tipo, clave, creado_en) VALUES (?, ?, ?)')->execute(array($tipo, $clave, $ahora));
}

/** true = permitido (y lo cuenta); false = límite alcanzado */
function permitir_intento($db, $tipo, $clave, $max, $ventana, $ahora = null) {
    if (intentos_contar($db, $tipo, $clave, $ventana, $ahora) >= (int)$max) return false;
    intentos_registrar($db, $tipo, $clave, $ahora);
    return true;
}

function intentos_limpiar($db, $antesDe) {
    $st = $db->prepare('DELETE FROM intentos WHERE creado_en < ?');
    $st->execute(array((int)$antesDe));
    return $st->rowCount();
}

/** Registro de errores SIN datos personales: solo el contexto y la clase/código de la excepción. */
function log_seguro($contexto, $e = null) {
    $m = '[Mokka] ' . $contexto;
    if ($e instanceof Throwable) $m .= ' (' . get_class($e) . ' código ' . $e->getCode() . ')';
    error_log($m);
}
