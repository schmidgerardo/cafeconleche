<?php
// cron_tasa.php - Actualiza la tasa BCV (úsalo en una tarea programada diaria)
//   Línea de comandos:  php /ruta/cron_tasa.php
//   Por URL:            https://TU-DOMINIO/cron_tasa.php?key=CLAVE   (la clave está en el admin)
require_once __DIR__ . '/config.php';

$cli = (php_sapi_name() === 'cli');
if (!$cli) {
    $k = $_GET['key'] ?? '';
    if (!is_string($k) || $k === '' || !hash_equals(getConfig('cron_key'), $k)) {
        http_response_code(403);
        exit('Clave inválida');
    }
    header('Content-Type: text/plain; charset=utf-8');
}

$tasa = refrescarTasaSiHaceFalta(true);
$aviso = getConfig('tasa_aviso');
echo $tasa > 0
    ? 'OK ' . number_format($tasa, 4, ',', '.') . ' Bs/$ · fuente ' . getConfig('tasa_fuente') . ' · valor ' . getConfig('tasa_fecha')
    : 'ERROR: no se pudo obtener la tasa';
if ($aviso) echo "\nAVISO: $aviso";
echo "\n";
