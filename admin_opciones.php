<?php
// admin_opciones.php · Opciones por producto (tamaño, leche, extras, presentación...).
// Cada producto tiene "grupos" (ej. Tamaño) y cada grupo tiene "opciones" con un extra en USD (puede ser 0).
require_once 'config.php';
$csrf = admin_inicio();
$db = getDB();

$productos = $db->query("SELECT p.id, p.nombre, c.nombre AS cat FROM productos p JOIN categorias c ON c.id = p.categoria_id ORDER BY c.orden, p.id")->fetchAll();
$pid = isset($_GET['p']) ? (int)$_GET['p'] : 0;
if (!$pid && $productos) $pid = (int)$productos[0]['id'];

function op_extra($v) {
    $c = centavos_de_decimal($v);
    return max(-100000, min(100000, $c));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = (string)($_POST['action'] ?? '');
    $msg = ''; $tipo = 'ok';
    $pid = (int)($_POST['producto_id'] ?? $pid);

    if ($a === 'add_grupo') {
        $n = limpiar_texto($_POST['nombre'] ?? '', 80);
        if ($n === '') { $msg = 'Escribe el nombre del grupo (ej. Tamaño).'; $tipo = 'error'; }
        else {
            $t = ($_POST['tipo'] ?? '') === 'varias' ? 'varias' : 'una';
            $db->prepare('INSERT INTO producto_grupos (producto_id, nombre, tipo, obligatorio, orden) VALUES (?,?,?,?,?)')
               ->execute([$pid, $n, $t, isset($_POST['obligatorio']) ? 1 : 0, (int)($_POST['orden'] ?? 0)]);
            $msg = 'Grupo agregado.';
        }
    } elseif ($a === 'edit_grupo') {
        $n = limpiar_texto($_POST['nombre'] ?? '', 80);
        if ($n === '') { $msg = 'El nombre no puede quedar vacío.'; $tipo = 'error'; }
        else {
            $db->prepare('UPDATE producto_grupos SET nombre=?, tipo=?, obligatorio=?, orden=?, activo=? WHERE id=? AND producto_id=?')
               ->execute([$n, ($_POST['tipo'] ?? '') === 'varias' ? 'varias' : 'una', isset($_POST['obligatorio']) ? 1 : 0,
                          (int)($_POST['orden'] ?? 0), isset($_POST['activo']) ? 1 : 0, (int)$_POST['id'], $pid]);
            $msg = 'Grupo actualizado.';
        }
    } elseif ($a === 'del_grupo') {
        $gid = (int)($_POST['id'] ?? 0);
        $ok = $db->prepare('SELECT COUNT(*) FROM producto_grupos WHERE id = ? AND producto_id = ?');
        $ok->execute([$gid, $pid]);
        if ((int)$ok->fetchColumn() > 0) {
            $db->prepare('DELETE FROM producto_opciones WHERE grupo_id = ?')->execute([$gid]);
            $db->prepare('DELETE FROM producto_grupos WHERE id = ?')->execute([$gid]);
            $msg = 'Grupo eliminado.';
        }
    } elseif ($a === 'add_opcion') {
        $n = limpiar_texto($_POST['nombre'] ?? '', 80);
        $gid = (int)($_POST['grupo_id'] ?? 0);
        $ok = $db->prepare('SELECT COUNT(*) FROM producto_grupos WHERE id = ? AND producto_id = ?');
        $ok->execute([$gid, $pid]);
        if ($n === '' || (int)$ok->fetchColumn() === 0) { $msg = 'Escribe el nombre de la opción.'; $tipo = 'error'; }
        else {
            $db->prepare('INSERT INTO producto_opciones (grupo_id, nombre, extra_centavos, orden) VALUES (?,?,?,?)')
               ->execute([$gid, $n, op_extra($_POST['extra'] ?? '0'), (int)($_POST['orden'] ?? 0)]);
            $msg = 'Opción agregada.';
        }
    } elseif ($a === 'edit_opcion') {
        $n = limpiar_texto($_POST['nombre'] ?? '', 80);
        if ($n === '') { $msg = 'El nombre no puede quedar vacío.'; $tipo = 'error'; }
        else {
            $db->prepare('UPDATE producto_opciones o JOIN producto_grupos g ON g.id = o.grupo_id
                          SET o.nombre=?, o.extra_centavos=?, o.orden=?, o.activo=? WHERE o.id=? AND g.producto_id=?')
               ->execute([$n, op_extra($_POST['extra'] ?? '0'), (int)($_POST['orden'] ?? 0), isset($_POST['activo']) ? 1 : 0, (int)$_POST['id'], $pid]);
            $msg = 'Opción actualizada.';
        }
    } elseif ($a === 'del_opcion') {
        $db->prepare('DELETE o FROM producto_opciones o JOIN producto_grupos g ON g.id = o.grupo_id WHERE o.id = ? AND g.producto_id = ?')
           ->execute([(int)($_POST['id'] ?? 0), $pid]);
        $msg = 'Opción eliminada.';
    }
    $_SESSION['op_msg'] = $msg; $_SESSION['op_tipo'] = $tipo;
    header('Location: admin_opciones.php?p=' . $pid);
    exit;
}

$msg = isset($_SESSION['op_msg']) ? $_SESSION['op_msg'] : ''; $tipo = isset($_SESSION['op_tipo']) ? $_SESSION['op_tipo'] : 'ok';
unset($_SESSION['op_msg'], $_SESSION['op_tipo']);

$st = $db->prepare('SELECT * FROM producto_grupos WHERE producto_id = ? ORDER BY orden, id');
$st->execute([$pid]);
$grupos = $st->fetchAll();

admin_cabecera('Opciones de productos', $csrf);
admin_msg($msg, $tipo);
?>
<p class="hint">Ejemplos: <em>Tamaño</em> (Pequeño +0, Grande +1.00), <em>Leche</em> (Entera, Deslactosada +0.50), <em>Extras</em> (varias: Shot extra +1.00). El precio final siempre lo calcula el servidor.</p>
<form method="get" class="card">
    <label>Producto</label>
    <select name="p" onchange="this.form.submit()">
        <?php foreach ($productos as $p): ?>
            <option value="<?= (int)$p['id'] ?>" <?= (int)$p['id'] === $pid ? 'selected' : '' ?>><?= htmlspecialchars($p['cat'] . ' · ' . $p['nombre']) ?></option>
        <?php endforeach; ?>
    </select>
</form>

<?php foreach ($grupos as $g): ?>
<div class="card">
    <form method="post" class="row">
        <input type="hidden" name="producto_id" value="<?= $pid ?>"><input type="hidden" name="id" value="<?= (int)$g['id'] ?>">
        <div><label>Grupo</label><input name="nombre" value="<?= htmlspecialchars($g['nombre']) ?>" maxlength="80" required></div>
        <div><label>Elección</label><select name="tipo"><option value="una" <?= $g['tipo'] === 'una' ? 'selected' : '' ?>>Una opción</option><option value="varias" <?= $g['tipo'] === 'varias' ? 'selected' : '' ?>>Varias opciones</option></select></div>
        <div class="fit"><label>Orden</label><input type="number" name="orden" value="<?= (int)$g['orden'] ?>" style="width:70px"></div>
        <label class="fit" style="color:#f5f0ea"><input type="checkbox" name="obligatorio" <?= $g['obligatorio'] ? 'checked' : '' ?>> Obligatorio</label>
        <label class="fit" style="color:#f5f0ea"><input type="checkbox" name="activo" <?= $g['activo'] ? 'checked' : '' ?>> Activo</label>
        <div class="fit"><button type="submit" name="action" value="edit_grupo">Guardar grupo</button></div>
        <div class="fit"><button type="submit" name="action" value="del_grupo" class="del" onclick="return confirm('¿Eliminar este grupo y todas sus opciones?')">Eliminar</button></div>
    </form>
    <?php
        $so = $db->prepare('SELECT * FROM producto_opciones WHERE grupo_id = ? ORDER BY orden, id');
        $so->execute([(int)$g['id']]);
        foreach ($so->fetchAll() as $o): ?>
        <form method="post" class="row" style="margin-top:6px">
            <input type="hidden" name="producto_id" value="<?= $pid ?>"><input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
            <div><input name="nombre" value="<?= htmlspecialchars($o['nombre']) ?>" maxlength="80" required></div>
            <div class="fit"><input name="extra" value="<?= htmlspecialchars(centavos_a_decimal($o['extra_centavos'])) ?>" style="width:90px" title="Extra en USD"></div>
            <div class="fit"><input type="number" name="orden" value="<?= (int)$o['orden'] ?>" style="width:64px"></div>
            <label class="fit" style="color:#f5f0ea"><input type="checkbox" name="activo" <?= $o['activo'] ? 'checked' : '' ?>> Activa</label>
            <div class="fit"><button type="submit" name="action" value="edit_opcion" class="sec">Guardar</button></div>
            <div class="fit"><button type="submit" name="action" value="del_opcion" class="del" onclick="return confirm('¿Eliminar esta opción?')">✕</button></div>
        </form>
    <?php endforeach; ?>
    <form method="post" class="row" style="margin-top:10px">
        <input type="hidden" name="producto_id" value="<?= $pid ?>"><input type="hidden" name="grupo_id" value="<?= (int)$g['id'] ?>"><input type="hidden" name="action" value="add_opcion">
        <div><label>Nueva opción</label><input name="nombre" placeholder="Ej: Grande" maxlength="80" required></div>
        <div class="fit"><label>Extra USD</label><input name="extra" value="0.00" style="width:90px"></div>
        <div class="fit"><button type="submit">+ Agregar</button></div>
    </form>
</div>
<?php endforeach; ?>

<h2>Nuevo grupo de opciones</h2>
<form method="post" class="card row">
    <input type="hidden" name="producto_id" value="<?= $pid ?>"><input type="hidden" name="action" value="add_grupo">
    <div><label>Nombre (Tamaño, Leche, Extras...)</label><input name="nombre" maxlength="80" required></div>
    <div><label>Elección</label><select name="tipo"><option value="una">Una opción</option><option value="varias">Varias opciones</option></select></div>
    <label class="fit" style="color:#f5f0ea"><input type="checkbox" name="obligatorio"> Obligatorio</label>
    <div class="fit"><button type="submit">Crear grupo</button></div>
</form>
<?php admin_pie();
