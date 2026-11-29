<?php
// admin_pagos.php · Datos de cobro, métodos de pago activos, cotización y retención de datos personales.
require_once 'config.php';
$csrf = admin_inicio();
$db = getDB();
$msg = ''; $tipo = 'ok';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'guardar_pagos') {
    // Datos de cobro (texto libre; se muestran al cliente solo DESPUÉS de crear la orden)
    foreach (['datos_pago', 'datos_transferencia', 'datos_zelle', 'datos_binance', 'datos_okx', 'datos_bybit'] as $k) {
        cfg_set($db, $k, limpiar_texto(str_replace("\r", '', (string)($_POST[$k] ?? '')), 600));
    }
    // Métodos activos (Apple Pay / Google Pay no se pueden activar sin procesador)
    foreach (metodos_pago_base() as $m) {
        if (in_array($m['id'], ['apple-pay', 'google-pay'], true)) continue;
        cfg_set($db, 'metodo_' . $m['id'] . '_activo', isset($_POST['activo'][$m['id']]) ? '1' : '0');
    }
    $min = (int)($_POST['cotizacion_minutos'] ?? 30);
    cfg_set($db, 'cotizacion_minutos', (string)max(5, min(120, $min)));
    $dias = (int)($_POST['retencion_dias'] ?? 90);
    cfg_set($db, 'retencion_dias', (string)max(7, min(365, $dias)));
    $alc = ($_POST['retencion_alcance'] ?? '') === 'cedula' ? 'cedula' : 'cedula_dir_tel';
    cfg_set($db, 'retencion_alcance', $alc);

    // QR de pago móvil (imagen)
    if (!empty($_FILES['qr_file']['name'])) {
        $ext = strtolower(pathinfo($_FILES['qr_file']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true) && $_FILES['qr_file']['size'] < 3 * 1024 * 1024
            && @getimagesize($_FILES['qr_file']['tmp_name']) !== false) {
            $dir = __DIR__ . '/uploads/';
            if (!is_dir($dir)) mkdir($dir, 0755, true);
            $nombre = 'qr_pago_movil_' . substr(bin2hex(random_bytes(4)), 0, 8) . '.' . $ext;
            if (move_uploaded_file($_FILES['qr_file']['tmp_name'], $dir . $nombre)) cfg_set($db, 'pago_movil_qr', 'uploads/' . $nombre);
        } else { $msg = 'El QR debe ser una imagen PNG, JPG o WebP de menos de 3 MB.'; $tipo = 'error'; }
    }
    if (!empty($_POST['quitar_qr'])) cfg_set($db, 'pago_movil_qr', '');
    if ($msg === '') $msg = 'Configuración de pagos guardada.';
}

$v = function ($k) use ($db) { return htmlspecialchars(cfg_get($db, $k, '')); };
admin_cabecera('Métodos de pago y cobro', $csrf);
admin_msg($msg, $tipo);
?>
<p class="hint">Los datos de cobro <strong>no aparecen en el HTML de la página</strong>: el cliente los ve solo después de crear su orden.</p>
<form method="post" enctype="multipart/form-data">
    <input type="hidden" name="action" value="guardar_pagos">

    <h2>Métodos disponibles para el cliente</h2>
    <div class="card">
    <?php foreach (metodos_pago($db) as $m): $bloq = in_array($m['id'], ['apple-pay', 'google-pay'], true); ?>
        <label style="display:flex;align-items:center;gap:10px;margin:6px 0;color:#f5f0ea;font-size:14px">
            <input type="checkbox" name="activo[<?= htmlspecialchars($m['id']) ?>]" <?= $m['activo'] ? 'checked' : '' ?> <?= $bloq ? 'disabled' : '' ?>>
            <img src="<?= htmlspecialchars($m['logo']) ?>" alt="" width="40" height="25" style="border-radius:4px">
            <?= htmlspecialchars($m['nombre']) ?> <span class="tag"><?= htmlspecialchars($m['moneda']) ?></span>
            <?php if ($bloq): ?><span class="hint">Requiere un procesador de pagos: no se puede activar todavía.</span><?php endif; ?>
        </label>
    <?php endforeach; ?>
    </div>

    <h2>Datos de cobro</h2>
    <div class="card">
        <label>Pago móvil (banco, código del banco, cédula/RIF y teléfono)</label>
        <textarea name="datos_pago" placeholder="Ej: Banco Mercantil (0105)&#10;C.I./RIF: ...&#10;Teléfono: ..."><?= $v('datos_pago') ?></textarea>
        <label>Código QR de pago móvil (opcional)</label>
        <?php $qr = cfg_get($db, 'pago_movil_qr', ''); if ($qr): ?>
            <p><img src="<?= htmlspecialchars($qr) ?>" alt="QR actual" width="120" style="background:#fff;padding:6px;border-radius:8px"></p>
            <label style="display:flex;gap:8px;align-items:center;color:#f5f0ea"><input type="checkbox" name="quitar_qr" value="1"> Quitar el QR actual</label>
        <?php endif; ?>
        <input type="file" name="qr_file" accept="image/png,image/jpeg,image/webp">
        <label>Transferencia (banco, número de cuenta, titular, cédula/RIF)</label>
        <textarea name="datos_transferencia"><?= $v('datos_transferencia') ?></textarea>
        <label>Zelle (correo o teléfono y titular)</label>
        <textarea name="datos_zelle"><?= $v('datos_zelle') ?></textarea>
        <label>Binance Pay (Pay ID / UID y red, ej. USDT TRC20)</label>
        <textarea name="datos_binance"><?= $v('datos_binance') ?></textarea>
        <label>OKX (UID o dirección y red)</label>
        <textarea name="datos_okx"><?= $v('datos_okx') ?></textarea>
        <label>Bybit (UID o dirección y red)</label>
        <textarea name="datos_bybit"><?= $v('datos_bybit') ?></textarea>
        <p class="hint">Si dejas un método vacío, el cliente verá: «Mokka Café te confirma por WhatsApp los datos para pagar».</p>
    </div>

    <h2>Cotización y privacidad</h2>
    <div class="card">
        <div class="row">
            <div><label>Minutos que se mantiene congelada la tasa BCV (5 a 120)</label>
                <input type="number" name="cotizacion_minutos" min="5" max="120" value="<?= $v('cotizacion_minutos') ?>"></div>
            <div><label>Días que se conservan los datos personales (7 a 365)</label>
                <input type="number" name="retencion_dias" min="7" max="365" value="<?= $v('retencion_dias') ?>"></div>
            <div><label>Qué se borra al vencer</label>
                <select name="retencion_alcance">
                    <option value="cedula_dir_tel" <?= cfg_get($db, 'retencion_alcance', 'cedula_dir_tel') === 'cedula_dir_tel' ? 'selected' : '' ?>>Cédula, dirección y teléfono</option>
                    <option value="cedula" <?= cfg_get($db, 'retencion_alcance', 'cedula_dir_tel') === 'cedula' ? 'selected' : '' ?>>Solo la cédula</option>
                </select></div>
        </div>
        <p class="hint">El borrado, la actualización de la tasa BCV y la limpieza se ejecutan con la tarea diaria. Programa esta dirección en cron-job.org (o similar) una vez al día; por ejemplo a las 6:00 p. m., cuando el BCV ya publicó la tasa:</p>
        <p><code style="word-break:break-all;font-size:12px"><?= htmlspecialchars((es_https() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'TU-DOMINIO') . '/cron_diario.php?key=' . getConfig('cron_key')) ?></code></p>
        <p class="hint">Es una clave secreta: no la compartas. Si se filtra, pídeme cambiarla.</p>
    </div>
    <button type="submit">Guardar</button>
</form>
<?php admin_pie();
