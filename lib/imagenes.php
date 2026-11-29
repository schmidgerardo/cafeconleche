<?php
// lib/imagenes.php · Optimización de imágenes (GD). Todo es opcional: si GD no está, se deja el archivo igual.

/**
 * Reduce la imagen a $max px de lado mayor, la recomprime y crea una copia .webp al lado.
 * Devuelve true si el archivo quedó válido.
 */
function optimizar_imagen($ruta, $max = 1200) {
    if (!is_file($ruta)) return false;
    $info = @getimagesize($ruta);
    if (!$info) { @unlink($ruta); return false; }
    if (!function_exists('imagecreatetruecolor')) return true;

    $tipo = $info[2];
    $img = null;
    if ($tipo === IMAGETYPE_JPEG && function_exists('imagecreatefromjpeg')) $img = @imagecreatefromjpeg($ruta);
    elseif ($tipo === IMAGETYPE_PNG && function_exists('imagecreatefrompng')) $img = @imagecreatefrompng($ruta);
    elseif ($tipo === IMAGETYPE_WEBP && function_exists('imagecreatefromwebp')) $img = @imagecreatefromwebp($ruta);
    if (!$img) return true;                     // GIF u otros: se dejan como están

    $w = imagesx($img); $h = imagesy($img);
    $mayor = max($w, $h);
    if ($mayor > $max) {
        $nw = (int)round($w * $max / $mayor); $nh = (int)round($h * $max / $mayor);
        $nuevo = imagecreatetruecolor($nw, $nh);
        if ($tipo === IMAGETYPE_PNG || $tipo === IMAGETYPE_WEBP) { imagealphablending($nuevo, false); imagesavealpha($nuevo, true); }
        imagecopyresampled($nuevo, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($img);
        $img = $nuevo;
    }
    if ($tipo === IMAGETYPE_JPEG) @imagejpeg($img, $ruta, 82);
    elseif ($tipo === IMAGETYPE_PNG) { imagesavealpha($img, true); @imagepng($img, $ruta, 9); }

    if (function_exists('imagewebp') && $tipo !== IMAGETYPE_WEBP) {
        $web = preg_replace('/\.(png|jpe?g)$/i', '.webp', $ruta);
        if ($web !== $ruta) { imagesavealpha($img, true); @imagewebp($img, $web, 78); }
    }
    imagedestroy($img);
    return true;
}

/** Devuelve la versión .webp de una imagen local si existe (carga más rápida en el móvil). */
function img_url($ruta) {
    $ruta = (string)$ruta;
    if ($ruta === '' || preg_match('#^https?://#i', $ruta)) return $ruta;
    $web = preg_replace('/\.(png|jpe?g)$/i', '.webp', $ruta);
    if ($web !== $ruta && is_file(dirname(__DIR__) . '/' . $web)) return $web;
    return $ruta;
}
