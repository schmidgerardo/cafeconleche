<?php
// PLANTILLA para InfinityFree. Guarda una copia como config.local.php y completa
// los valores EXACTOS que aparecen en el panel → MySQL Databases.
// No pongas las credenciales en index.php ni compartas config.local.php.
return [
    'db_host' => 'REEMPLAZA_HOST_MYSQL',
    'db_name' => 'REEMPLAZA_NOMBRE_BASE_DATOS',
    'db_user' => 'REEMPLAZA_USUARIO_MYSQL',
    'db_pass' => 'REEMPLAZA_CONTRASENA_MYSQL',
    // InfinityFree normalmente usa 3306; cambia este valor solo si el panel indica otro puerto.
    'db_port' => 3306,
    // Clave privada (frase larga) para crear el PRIMER administrador desde admin.php. Bórrala o cámbiala después.
    'setup_key' => 'REEMPLAZA_FRASE_LARGA_PRIVADA',
    // API de Gemini (opcional, para consultas conversacionales sobre el catálogo).
    'gemini_api_key' => 'REEMPLAZA_API_KEY_GEMINI',
    'gemini_model' => 'gemini-3.8-flash',
    // Opcional: relé en Cloudflare si el hosting no logra conectar con Google (ver NO-SUBIR_relay-cloudflare/LEEME.txt).
    // 'gemini_proxy_url' => 'https://TU-WORKER.TU-USUARIO.workers.dev',
    // 'gemini_proxy_secret' => 'MISMO_VALOR_QUE_RELAY_SECRET',
];
