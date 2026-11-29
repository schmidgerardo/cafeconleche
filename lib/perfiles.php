<?php
// lib/perfiles.php · Perfil del cliente en la web. La clave solo se guarda como hash.
require_once __DIR__ . '/validacion.php';
require_once __DIR__ . '/seguridad.php';

function perfil_de_fila($row) {
    return array(
        'nombre' => (string)$row['nombre'],
        'telefono' => (string)$row['telefono'],
        'cedula' => (string)$row['cedula'],
        'direccion' => (string)$row['direccion'],
    );
}

function perfil_leer_datos($input) {
    $nombre = limpiar_texto(isset($input['nombre']) ? $input['nombre'] : '', 80);
    $cedula = normalizarCedula(isset($input['cedula']) ? $input['cedula'] : '');
    $telefono = normalizarTelefono(isset($input['telefono']) ? $input['telefono'] : '');
    $direccion = limpiar_texto(isset($input['direccion']) ? $input['direccion'] : '', 200);
    if (mk_len($nombre) < 2) return array('ok' => false, 'error' => 'Escribe tu nombre y apellido.');
    if (!$cedula) return array('ok' => false, 'error' => 'La cédula no es válida. Ejemplo: V-12345678.');
    if (!$telefono) return array('ok' => false, 'error' => 'El teléfono no es válido. Ejemplo: 0412-1234567.');
    if ($direccion !== '' && mk_len($direccion) < 8) {
        return array('ok' => false, 'error' => 'Si indicas dirección, escríbela con zona y referencia.');
    }
    return array(
        'ok' => true,
        'nombre' => $nombre,
        'cedula' => $cedula,
        'telefono' => $telefono,
        'direccion' => $direccion,
    );
}

function perfil_clave_valida($clave) {
    $clave = (string)$clave;
    $n = strlen($clave);
    return $n >= 6 && $n <= 72;
}

function perfil_abrir_sesion($id) {
    iniciar_sesion_segura();
    session_regenerate_id(true);
    $_SESSION['perfil_id'] = (int)$id;
}

function perfil_id_sesion() {
    iniciar_sesion_segura();
    return isset($_SESSION['perfil_id']) ? (int)$_SESSION['perfil_id'] : 0;
}

function perfil_cerrar_sesion() {
    iniciar_sesion_segura();
    unset($_SESSION['perfil_id']);
}

function perfil_actual($db) {
    $id = perfil_id_sesion();
    if ($id < 1) return null;
    $st = $db->prepare('SELECT nombre, telefono, cedula, direccion FROM perfiles WHERE id = ?');
    $st->execute(array($id));
    $row = $st->fetch();
    if (!$row) {
        perfil_cerrar_sesion();
        return null;
    }
    return perfil_de_fila($row);
}

function perfil_registrar($db, $input) {
    $datos = perfil_leer_datos($input);
    if (!$datos['ok']) return $datos;
    $clave = isset($input['clave']) ? (string)$input['clave'] : '';
    if (!perfil_clave_valida($clave)) {
        return array('ok' => false, 'error' => 'La clave debe tener entre 6 y 72 caracteres.');
    }
    $ya = $db->prepare('SELECT id FROM perfiles WHERE telefono = ?');
    $ya->execute(array($datos['telefono']));
    if ($ya->fetch()) {
        return array('ok' => false, 'error' => 'Ya hay un perfil con ese teléfono. Entra con tu clave.');
    }
    $ins = $db->prepare('INSERT INTO perfiles (nombre, telefono, cedula, direccion, clave_hash) VALUES (?, ?, ?, ?, ?)');
    $ins->execute(array($datos['nombre'], $datos['telefono'], $datos['cedula'], $datos['direccion'], password_hash($clave, PASSWORD_DEFAULT)));
    perfil_abrir_sesion((int)$db->lastInsertId());
    return array('ok' => true, 'perfil' => perfil_de_fila($datos));
}

function perfil_entrar($db, $input) {
    $telefono = normalizarTelefono(isset($input['telefono']) ? $input['telefono'] : '');
    $clave = isset($input['clave']) ? (string)$input['clave'] : '';
    if (!$telefono || $clave === '') {
        return array('ok' => false, 'error' => 'Teléfono o clave incorrectos.');
    }
    $st = $db->prepare('SELECT id, nombre, telefono, cedula, direccion, clave_hash FROM perfiles WHERE telefono = ?');
    $st->execute(array($telefono));
    $row = $st->fetch();
    if (!$row || !password_verify($clave, $row['clave_hash'])) {
        return array('ok' => false, 'error' => 'Teléfono o clave incorrectos.');
    }
    perfil_abrir_sesion((int)$row['id']);
    return array('ok' => true, 'perfil' => perfil_de_fila($row));
}

function perfil_guardar($db, $input) {
    $id = perfil_id_sesion();
    if ($id < 1) return array('ok' => false, 'error' => 'Entra a tu perfil para guardar los cambios.');
    $datos = perfil_leer_datos($input);
    if (!$datos['ok']) return $datos;
    $otro = $db->prepare('SELECT id FROM perfiles WHERE telefono = ? AND id <> ?');
    $otro->execute(array($datos['telefono'], $id));
    if ($otro->fetch()) {
        return array('ok' => false, 'error' => 'Ese teléfono ya pertenece a otro perfil.');
    }
    $clave = isset($input['clave']) ? (string)$input['clave'] : '';
    if ($clave !== '') {
        if (!perfil_clave_valida($clave)) {
            return array('ok' => false, 'error' => 'La clave nueva debe tener entre 6 y 72 caracteres.');
        }
        $up = $db->prepare('UPDATE perfiles SET nombre = ?, telefono = ?, cedula = ?, direccion = ?, clave_hash = ? WHERE id = ?');
        $up->execute(array($datos['nombre'], $datos['telefono'], $datos['cedula'], $datos['direccion'], password_hash($clave, PASSWORD_DEFAULT), $id));
    } else {
        $up = $db->prepare('UPDATE perfiles SET nombre = ?, telefono = ?, cedula = ?, direccion = ? WHERE id = ?');
        $up->execute(array($datos['nombre'], $datos['telefono'], $datos['cedula'], $datos['direccion'], $id));
    }
    return array('ok' => true, 'perfil' => perfil_de_fila($datos));
}
