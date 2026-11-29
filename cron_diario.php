<?php
// cron_diario.php · Tarea diaria: actualiza la tasa BCV, borra datos personales vencidos y limpia intentos antiguos.
//   Por URL (cron-job.org):  https://TU-DOMINIO/cron_diario.php?key=CLAVE      (la clave está en admin → Tasa BCV)
//   Por consola:             php cron_diario.php
define('MOKKA_API_MODE', true);
require_once __DIR__ . '/config.php';
$cli = (PHP_SAPI === 'cli');
if (!$cli) {
    $k = isset($_GET['key']) ? $_GET['key'] : '';
    if (!is_string($k) || $k === '' || !hash_equals(getConfig('cron_key'), $k)) {
        http_response_code(403);
        exit('Clave inválida');
    }
    header('Content-Type: text/plain; charset=utf-8');
}
$db = getDB();
$partes = [];

$tasa = refrescarTasaSiHaceFalta(true);
$partes[] = $tasa > 0 ? 'tasa OK ' . number_format($tasa, 4, ',', '.') . ' (' . getConfig('tasa_fuente') . ', valor ' . getConfig('tasa_fecha') . ')' : 'tasa ERROR';

$borradas = purgar_datos_personales($db, (int)cfg_get($db, 'retencion_dias', '90'), cfg_get($db, 'retencion_alcance', 'cedula_dir_tel'));
$partes[] = 'datos personales borrados en ' . $borradas . ' orden(es)';

$partes[] = 'intentos antiguos limpiados: ' . intentos_limpiar($db, time() - 86400);

echo implode(' · ', $partes) . "\n";
if (getConfig('tasa_aviso')) echo 'AVISO: ' . getConfig('tasa_aviso') . "\n";
