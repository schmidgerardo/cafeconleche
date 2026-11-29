<?php
// lib/validacion.php · Validación y saneamiento de datos de entrada. Sin base de datos.

function mk_len($s) { return function_exists('mb_strlen') ? mb_strlen((string)$s, 'UTF-8') : strlen((string)$s); }
function mk_sub($s, $ini, $len) { return function_exists('mb_substr') ? mb_substr((string)$s, $ini, $len, 'UTF-8') : substr((string)$s, $ini, $len); }

/** Quita caracteres de control, colapsa espacios y recorta a $max caracteres. */
function limpiar_texto($s, $max = 200) {
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string)$s);
    if ($s === null) $s = '';
    $s = preg_replace('/[ \t]+/u', ' ', $s);
    return mk_sub(trim((string)$s), 0, $max);
}

/** Cédula/RIF venezolano -> "V-12345678" | null */
function normalizarCedula($s) {
    $s = strtoupper(preg_replace('/[\s.\-]/', '', (string)$s));
    if (!preg_match('/^([VEJG])?(\d{6,9})$/', $s, $m)) return null;
    return ($m[1] !== '' ? $m[1] : 'V') . '-' . $m[2];
}

/** Teléfono venezolano -> "0412-1234567" | null (acepta +58 / 58 al inicio) */
function normalizarTelefono($s) {
    $d = preg_replace('/\D/', '', (string)$s);
    if (strlen($d) === 12 && substr($d, 0, 2) === '58') $d = '0' . substr($d, 2);
    if (!preg_match('/^0\d{10}$/', $d)) return null;
    return substr($d, 0, 4) . '-' . substr($d, 4);
}

/** Referencia de pago / ID de transacción: 4–64 caracteres alfanuméricos, guion, punto o guion bajo. */
function normalizar_referencia($s) {
    $s = trim(preg_replace('/\s+/', '', (string)$s));
    if (!preg_match('/^[A-Za-z0-9._\-]{4,64}$/', $s)) return null;
    return $s;
}

/** "V-12345678" -> "V-*****678" (solo para pantallas del CRM/admin) */
function enmascarar_cedula($c) {
    $c = (string)$c;
    if ($c === '') return '—';
    if (!preg_match('/^([A-Z])-(\d+)$/', $c, $m)) return '***';
    $n = strlen($m[2]);
    return $m[1] . '-' . str_repeat('*', max(0, $n - 3)) . substr($m[2], -3);
}

/** Clave de idempotencia generada por el navegador */
function idem_valida($s) { return is_string($s) && preg_match('/^[A-Za-z0-9_\-]{16,64}$/', $s) === 1; }

/** "Nº de referencia" -> "nº de referencia" ; "ID de la transacción" se queda igual */
function etiqueta_en_frase($t) {
    $t = (string)$t;
    if (mk_len($t) > 1 && mk_sub($t, 1, 1) === (function_exists('mb_strtolower') ? mb_strtolower(mk_sub($t, 1, 1), 'UTF-8') : strtolower(mk_sub($t, 1, 1)))) {
        return (function_exists('mb_strtolower') ? mb_strtolower(mk_sub($t, 0, 1), 'UTF-8') : strtolower(mk_sub($t, 0, 1))) . mk_sub($t, 1, 1000);
    }
    return $t;
}
