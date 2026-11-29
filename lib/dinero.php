<?php
// lib/dinero.php · Aritmética de dinero con ENTEROS (centavos). Sin dependencias ni base de datos.
//  - Los USD se manejan en centavos (int).
//  - La tasa BCV se maneja escalada a 1e8 (int) para no perder decimales.
//  - La conversión a Bs redondea a 2 decimales, mitad hacia arriba.

const TASA_ESCALA = 100000000;           // 1e8
const MAX_PEDIDO_CENTAVOS = 200000;      // tope de seguridad: $2.000 por pedido

/** "3.5" | "3,50" | 3.5  ->  350 (centavos). Redondea mitad hacia arriba; inválido -> 0. */
function centavos_de_decimal($v) {
    $s = str_replace(',', '.', trim((string)$v));
    if ($s === '' || !preg_match('/^-?\d+(\.\d+)?$/', $s)) return 0;
    $neg = ($s[0] === '-');
    if ($neg) $s = substr($s, 1);
    $partes = explode('.', $s, 2);
    $ent = $partes[0];
    $dec = isset($partes[1]) ? $partes[1] : '';
    $dec = str_pad($dec, 3, '0');
    $c = ((int)$ent) * 100 + (int)substr($dec, 0, 2);
    if ((int)$dec[2] >= 5) $c++;
    return $neg ? -$c : $c;
}

/** 1234 -> "12.34" (para columnas DECIMAL) */
function centavos_a_decimal($c) {
    $c = (int)$c;
    $neg = $c < 0;
    $c = abs($c);
    return ($neg ? '-' : '') . intdiv($c, 100) . '.' . str_pad((string)($c % 100), 2, '0', STR_PAD_LEFT);
}

/** "36,7023" | "36.7023" | 36.7023  ->  tasa × 1e8 (int). Inválida -> 0. */
function tasa_a_e8($tasa) {
    $s = str_replace(',', '.', trim((string)$tasa));
    if (!preg_match('/^\d+(\.\d+)?$/', $s)) return 0;
    $partes = explode('.', $s, 2);
    $dec = isset($partes[1]) ? $partes[1] : '';
    $dec = str_pad($dec, 9, '0');
    $v = ((int)$partes[0]) * TASA_ESCALA + (int)substr($dec, 0, 8);
    if ((int)$dec[8] >= 5) $v++;
    return $v;
}

/** tasa × 1e8 -> "36.70230000" */
function tasa_e8_a_decimal($e8) {
    $e8 = (int)$e8;
    return intdiv($e8, TASA_ESCALA) . '.' . str_pad((string)($e8 % TASA_ESCALA), 8, '0', STR_PAD_LEFT);
}

/** USD (centavos) × tasa  ->  Bs (céntimos), redondeo mitad hacia arriba. */
function bs_centimos($usdCentavos, $tasaE8) {
    $usdCentavos = (int)$usdCentavos;
    $tasaE8 = (int)$tasaE8;
    if ($usdCentavos <= 0 || $tasaE8 <= 0) return 0;
    if ($usdCentavos > intdiv(PHP_INT_MAX - TASA_ESCALA, $tasaE8)) {
        throw new RangeException('Monto fuera de rango');
    }
    return intdiv($usdCentavos * $tasaE8 + intdiv(TASA_ESCALA, 2), TASA_ESCALA);
}

/** 123456 -> "1.234,56" */
function formato_miles_ve($centimos) {
    $c = (int)$centimos;
    $neg = $c < 0;
    $c = abs($c);
    return ($neg ? '-' : '') . number_format(intdiv($c, 100), 0, ',', '.') . ',' . str_pad((string)($c % 100), 2, '0', STR_PAD_LEFT);
}

function formato_bs($centimos)  { return 'Bs. ' . formato_miles_ve($centimos); }
function formato_usd($centavos) { return '$' . centavos_a_decimal($centavos); }
function formato_usdt($centavos){ return centavos_a_decimal($centavos) . ' USDT'; }

/** Texto del monto según la moneda del método de pago: 'Bs' | 'USD' | 'USDT' */
function formato_monto($centavos, $moneda) {
    if ($moneda === 'Bs') return formato_bs($centavos);
    if ($moneda === 'USDT') return formato_usdt($centavos);
    return formato_usd($centavos) . ' USD';
}
