<?php
// Sirve el mapa del vidrio líquido. InfinityFree responde 403 si el filtro lo pide como .png.
header('Content-Type: image/png');
header('Cache-Control: public, max-age=2592000');
header('X-Content-Type-Options: nosniff');
header('Access-Control-Allow-Origin: *');
$ruta = __DIR__ . '/img/liquid-map.png';
if (!is_file($ruta)) {
    http_response_code(404);
    exit;
}
readfile($ruta);
