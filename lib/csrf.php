<?php
// lib/csrf.php · CSRF para el panel de administración. Usa la misma clave de sesión ('csrf') que el CRM.

function admin_csrf_token() {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}

function admin_csrf_ok() {
    $t = isset($_POST['csrf']) ? $_POST['csrf'] : '';
    return is_string($t) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $t);
}

/** Añade automáticamente el campo csrf a todos los <form method="post"> que genere la página. */
function admin_csrf_inyectar() {
    ob_start(function ($html) {
        $tok = htmlspecialchars(admin_csrf_token(), ENT_QUOTES, 'UTF-8');
        return preg_replace('/(<form\b[^>]*\bmethod\s*=\s*["\']?post["\']?[^>]*>)/i', '$1<input type="hidden" name="csrf" value="' . $tok . '">', $html);
    });
}
