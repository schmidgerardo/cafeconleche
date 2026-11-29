<?php
/**
 * Cliente mínimo de Gemini (API nativa generateContent) para Mokka Café.
 *
 * - Lo usan: api.php (asistente de la página principal), crm/enviar_respuesta.php y crm/test_gemini.php.
 * - NO exige sesión de admin, para poder usarse desde el chat público.
 * - Claves nuevas "AQ." y antiguas "AIza" (se envían por cabecera x-goog-api-key).
 * - Dos modos:
 *     1) DIRECTO: el servidor llama a generativelanguage.googleapis.com (necesita 'gemini_api_key').
 *     2) RELÉ: si hay 'gemini_proxy_url', llama a tu Cloudflare Worker (relay/worker.js), que guarda la
 *        clave y habla con Google. Úsalo si el hosting bloquea las conexiones salientes.
 * - Compatible con PHP 7.2+.
 */

const GEMINI_BASE = 'https://generativelanguage.googleapis.com/v1beta';
// Modelo principal y respaldos (se prueban en orden si uno devuelve 404 / 5xx).
const GEMINI_MODELOS = ['gemini-3.8-flash', 'gemini-3.7-flash', 'gemini-flash-latest', 'gemini-pro-latest'];

/**
 * Lee la configuración de Gemini. Orden de prioridad por cada clave:
 *   1) crm/credenciales.php   2) config.local.php (raíz del sitio)   3) variable de entorno GEMINI_API_KEY
 * Claves: gemini_api_key, gemini_model, gemini_timeout, gemini_ssl_verify, gemini_proxy_url, gemini_proxy_secret.
 */
function gemini_config(): array {
    $claves = ['gemini_api_key', 'gemini_model', 'gemini_timeout', 'gemini_ssl_verify', 'gemini_proxy_url', 'gemini_proxy_secret'];
    $fuentes = [];
    foreach ([__DIR__ . '/credenciales.php', dirname(__DIR__) . '/config.local.php'] as $f) {
        $c = is_file($f) ? include $f : [];
        $fuentes[] = is_array($c) ? $c : [];
    }
    $cfg = [];
    foreach ($claves as $k) {
        foreach ($fuentes as $c) {
            if (!isset($c[$k])) continue;
            $v = $c[$k];
            if (is_string($v) && (trim($v) === '' || strpos($v, 'REEMPLAZA_') === 0)) continue; // vacío o plantilla
            $cfg[$k] = $v;
            break;
        }
    }
    $env = getenv('GEMINI_API_KEY');
    if (empty($cfg['gemini_api_key']) && $env) $cfg['gemini_api_key'] = $env;
    return $cfg;
}

function gemini_fallo(string $error, int $http = 0, ?string $modelo = null): array {
    return ['ok' => false, 'texto' => '', 'error' => $error, 'modelo' => $modelo, 'http' => $http];
}

/**
 * Datos de conexión según el modo: ['base','headers','modo','verificar','timeout','falta'].
 * 'falta' trae un mensaje si no hay con qué autenticarse.
 */
function gemini_destino(): array {
    $cfg = gemini_config();
    $proxy = rtrim(trim((string)($cfg['gemini_proxy_url'] ?? '')), '/');
    $clave = trim((string)($cfg['gemini_api_key'] ?? ''));
    $d = [
        'verificar' => ($cfg['gemini_ssl_verify'] ?? true) !== false,
        'timeout'   => max(5, min(60, (int)($cfg['gemini_timeout'] ?? 20))),
        'cfg'       => $cfg,
        'falta'     => '',
    ];
    if ($proxy !== '') {
        $secreto = trim((string)($cfg['gemini_proxy_secret'] ?? ''));
        $d['modo'] = 'relé';
        $d['base'] = $proxy . '/v1beta';
        $d['headers'] = ['Content-Type: application/json', 'x-relay-secret: ' . $secreto];
        if ($secreto === '') $d['falta'] = "Falta 'gemini_proxy_secret' en crm/credenciales.php.";
    } else {
        $d['modo'] = 'directo';
        $d['base'] = GEMINI_BASE;
        $d['headers'] = ['Content-Type: application/json', 'x-goog-api-key: ' . $clave];
        if ($clave === '') $d['falta'] = "Falta 'gemini_api_key' en crm/credenciales.php.";
    }
    return $d;
}

/** Clave enmascarada y modo, para mostrarlos en diagnósticos (nunca la clave completa). */
function gemini_clave_enmascarada(): string {
    $d = gemini_destino();
    if ($d['modo'] === 'relé') return 'modo RELÉ → ' . $d['base'];
    $k = trim((string)($d['cfg']['gemini_api_key'] ?? ''));
    if ($k === '') return '(vacía)';
    return 'modo DIRECTO · ' . substr($k, 0, 3) . '…' . substr($k, -4) . ' (' . strlen($k) . ' caracteres)';
}

/** Petición HTTP. $body null = GET. */
function gemini_http(string $url, array $headers, ?array $body, bool $verificarSsl, int $timeout): array {
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_CONNECTTIMEOUT => min(10, max(2, $timeout)),
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,      // evita cuelgues por IPv6 en algunos hostings
        CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1,  // evita cuelgues con HTTP/2 tras proxies
        CURLOPT_SSL_VERIFYPEER => $verificarSsl,
        CURLOPT_SSL_VERIFYHOST => $verificarSsl ? 2 : 0,
    ];
    if ($body !== null) {
        $opts[CURLOPT_POST] = true;
        $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE);
    }
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $r = [
        'raw'   => (string)$raw,
        'http'  => (int)curl_getinfo($ch, CURLINFO_HTTP_CODE),
        'errno' => curl_errno($ch),
        'error' => curl_error($ch),
        'dns'   => round((float)curl_getinfo($ch, CURLINFO_NAMELOOKUP_TIME), 2),
        'tcp'   => round((float)curl_getinfo($ch, CURLINFO_CONNECT_TIME), 2),
        'tls'   => round((float)curl_getinfo($ch, CURLINFO_APPCONNECT_TIME), 2),
        'byte1' => round((float)curl_getinfo($ch, CURLINFO_STARTTRANSFER_TIME), 2),
        'total' => round((float)curl_getinfo($ch, CURLINFO_TOTAL_TIME), 2),
        'ip'    => (string)curl_getinfo($ch, CURLINFO_PRIMARY_IP),
    ];
    if (PHP_VERSION_ID < 80000) curl_close($ch);
    return $r;
}

/** ¿Puede este servidor abrir conexiones HTTPS a internet en general? (prueba rápida) */
function gemini_internet_ok(): bool {
    $r = gemini_http('https://www.google.com/generate_204', ['Accept: */*'], null, true, 6);
    if ($r['errno'] === 60 || $r['errno'] === 77) { // problema de certificados: la red sí responde
        return true;
    }
    return $r['errno'] === 0 && $r['http'] > 0;
}

/** Mensaje claro para un fallo de red (timeout, DNS, certificados). */
function gemini_explicar_red(array $r, string $modo): string {
    $msg = 'Error de conexión cURL (' . $r['errno'] . '): ' . $r['error'];
    if (in_array($r['errno'], [60, 77], true)) {
        return $msg . " — el alojamiento no tiene certificados CA actualizados. Pon 'gemini_ssl_verify' => false en credenciales.php.";
    }
    if (in_array($r['errno'], [28, 7, 6, 35, 52, 56], true)) {
        if ($modo === 'relé') {
            return $msg . ' — el servidor no logra hablar con tu relé (Worker). Revisa gemini_proxy_url. '
                 . 'Si tampoco llega a google.com, el hosting bloquea TODAS las conexiones salientes.';
        }
        if (!gemini_internet_ok()) {
            return $msg . ' — DIAGNÓSTICO: este hosting NO puede conectarse a internet (ni a google.com). '
                 . 'Bloquea las conexiones salientes, por eso Gemini nunca responde. No se arregla con código: '
                 . 'usa el relé (relay/worker.js) desde un hosting que sí lo permita, o cambia de hosting.';
        }
        return $msg . ' — DIAGNÓSTICO: el hosting sí llega a internet pero NO a la API de Gemini '
             . '(posible bloqueo de generativelanguage.googleapis.com). Usa el relé (relay/worker.js).';
    }
    return $msg;
}

/** Extrae el texto (ignorando "pensamientos") y el motivo de fin. */
function gemini_extraer_texto(array $d): array {
    $texto = '';
    foreach (($d['candidates'][0]['content']['parts'] ?? []) as $p) {
        if (!empty($p['thought'])) continue;
        if (isset($p['text'])) $texto .= $p['text'];
    }
    $motivo = $d['candidates'][0]['finishReason'] ?? ($d['promptFeedback']['blockReason'] ?? '');
    return [trim($texto), (string)$motivo];
}

/**
 * Genera una respuesta.
 * $opts: 'sistema' (instrucciones), 'historial' (lista de ['rol'=>'cliente'|'asistente','texto'=>...]),
 *        'max_tokens' (por defecto 1024).
 * Devuelve ['ok','texto','error','modelo','http'].
 */
function gemini_generar(string $prompt, array $opts = []): array {
    if (!function_exists('curl_init')) {
        return gemini_fallo('La extensión cURL no está habilitada en este alojamiento.');
    }
    $dest = gemini_destino();
    if ($dest['falta'] !== '') return gemini_fallo($dest['falta']);
    $cfg = $dest['cfg'];

    $modelos = [];
    // Los modelos 1.5 / 2.0 / 2.5 ya fueron retirados (devuelven 404): se ignoran si quedaron en la configuración.
    if (!empty($cfg['gemini_model']) && !preg_match('/^gemini-(1\.5|2\.0|2\.5)/', (string)$cfg['gemini_model'])) {
        $modelos[] = (string)$cfg['gemini_model'];
    }
    foreach (GEMINI_MODELOS as $m) if (!in_array($m, $modelos, true)) $modelos[] = $m;

    // Conversación: historial + mensaje actual (se fusionan turnos consecutivos del mismo rol).
    $contents = [];
    $agregar = function (string $rol, string $texto) use (&$contents) {
        $texto = trim($texto);
        if ($texto === '') return;
        $n = count($contents);
        if ($n && $contents[$n - 1]['role'] === $rol) {
            $contents[$n - 1]['parts'][0]['text'] .= "\n" . $texto;
        } else {
            $contents[] = ['role' => $rol, 'parts' => [['text' => $texto]]];
        }
    };
    foreach (($opts['historial'] ?? []) as $h) {
        $agregar(($h['rol'] ?? '') === 'asistente' ? 'model' : 'user', (string)($h['texto'] ?? ''));
    }
    $agregar('user', $prompt);
    while ($contents && $contents[0]['role'] !== 'user') array_shift($contents); // debe empezar con el usuario

    $base = [
        'contents'         => $contents,
        'generationConfig' => ['maxOutputTokens' => (int)($opts['max_tokens'] ?? 1024)],
    ];
    if (!empty($opts['sistema'])) {
        $base['systemInstruction'] = ['parts' => [['text' => (string)$opts['sistema']]]];
    }
    // Variante 1: razonamiento bajo (rápido). Variante 2: sin ese ajuste, por si el modelo no lo admite.
    $variantes = [$base, $base];
    $variantes[0]['generationConfig']['thinkingConfig'] = ['thinkingLevel' => 'low'];

    $ultimo = gemini_fallo('No se pudo contactar con Gemini.');
    $inicio = microtime(true);
    $presupuesto = (int)($opts['presupuesto'] ?? 0); // segundos máximos en total (0 = sin límite)
    foreach ($modelos as $modelo) {
        $url = $dest['base'] . '/models/' . rawurlencode($modelo) . ':generateContent';
        foreach ($variantes as $i => $body) {
            $timeout = $dest['timeout'];
            if ($presupuesto > 0) {
                $resta = $presupuesto - (microtime(true) - $inicio);
                if ($resta < 3) return gemini_fallo('Tiempo máximo de espera agotado.', 0, $modelo);
                $timeout = (int)max(3, min($timeout, floor($resta)));
            }
            $r = gemini_http($url, $dest['headers'], $body, $dest['verificar'], $timeout);

            if ($r['errno']) { // fallo de red: no tiene sentido probar otros modelos
                return gemini_fallo(gemini_explicar_red($r, $dest['modo']), 0, $modelo);
            }

            $d = json_decode($r['raw'], true);
            $d = is_array($d) ? $d : [];
            $apiMsg = (string)($d['error']['message'] ?? '');

            if ($r['http'] === 200) {
                list($texto, $motivo) = gemini_extraer_texto($d);
                if ($texto !== '') return ['ok' => true, 'texto' => $texto, 'error' => '', 'modelo' => $modelo, 'http' => 200];
                return gemini_fallo('Gemini respondió sin texto' . ($motivo !== '' ? " (motivo: $motivo)" : '') . '.', 200, $modelo);
            }
            if ($r['http'] === 403 && $dest['modo'] === 'relé' && $apiMsg === '') {
                return gemini_fallo("El relé rechazó la petición: 'gemini_proxy_secret' no coincide con RELAY_SECRET del Worker.", 403, $modelo);
            }

            $ultimo = gemini_fallo('Error de la API (HTTP ' . $r['http'] . '): ' . ($apiMsg !== '' ? $apiMsg : substr($r['raw'], 0, 200)), $r['http'], $modelo);

            if ($r['http'] === 400 && $i === 0) continue;      // reintentar sin thinkingConfig
            if ($r['http'] === 404 || $r['http'] >= 500) break; // probar el siguiente modelo
            return $ultimo;                                     // 401/403 (clave), 429 (cuota), 400 real...
        }
    }
    return $ultimo;
}

/** Lista los modelos que admiten generateContent (diagnóstico). */
function gemini_listar_modelos(): array {
    if (!function_exists('curl_init')) return gemini_fallo('cURL no está habilitado.');
    $dest = gemini_destino();
    if ($dest['falta'] !== '') return gemini_fallo($dest['falta']);
    $r = gemini_http($dest['base'] . '/models?pageSize=200', $dest['headers'], null, $dest['verificar'], $dest['timeout']);
    if ($r['errno']) return gemini_fallo(gemini_explicar_red($r, $dest['modo']));
    $d = json_decode($r['raw'], true);
    if ($r['http'] !== 200 || !is_array($d)) {
        return gemini_fallo('HTTP ' . $r['http'] . ': ' . (string)($d['error']['message'] ?? substr($r['raw'], 0, 200)), $r['http']);
    }
    $lista = [];
    foreach (($d['models'] ?? []) as $m) {
        if (in_array('generateContent', $m['supportedGenerationMethods'] ?? [], true)) {
            $lista[] = preg_replace('#^models/#', '', (string)$m['name']);
        }
    }
    sort($lista);
    return ['ok' => true, 'modelos' => $lista, 'error' => '', 'http' => 200];
}

/** Mide DNS / TCP / TLS / primer byte hacia internet, hacia Gemini y hacia el relé (si existe). */
function gemini_diagnostico(): array {
    if (!function_exists('curl_init')) return [];
    $dest = gemini_destino();
    $cfg = $dest['cfg'];
    $clave = trim((string)($cfg['gemini_api_key'] ?? ''));
    $v = $dest['verificar'];

    $pruebas = [
        'Internet general (google.com)' => ['https://www.google.com/generate_204', ['Accept: */*']],
        'API de Gemini, directo (necesita clave)' => [GEMINI_BASE . '/models?pageSize=1', ['x-goog-api-key: ' . $clave]],
    ];
    if (!empty($cfg['gemini_proxy_url'])) {
        $pruebas['Relé / Worker'] = [$dest['base'] . '/models?pageSize=1', $dest['headers']];
    }
    $out = [];
    foreach ($pruebas as $nombre => $p) {
        $r = gemini_http($p[0], $p[1], null, $v, 15);
        unset($r['raw']);
        $out[$nombre] = $r;
    }
    return $out;
}
