<?php
// Credenciales privadas del CRM (Meta/Instagram y ajustes de Gemini). NO se versiona ni se sube a repositorios.
// La clave de Gemini puede ir aquí o en config.local.php (raíz): se usa el primer valor no vacío.
return [
    'ig_user_id'          => '',
    'access_token'        => '',
    'gemini_api_key'      => '',   // pega aquí la clave NUEVA (la anterior debe rotarse)
    'gemini_model'        => '',   // vacío = modelo por defecto del código
    'gemini_timeout'      => 20,
    'gemini_proxy_url'    => '',
    'gemini_proxy_secret' => '',
    'gemini_ssl_verify'   => true,
];
