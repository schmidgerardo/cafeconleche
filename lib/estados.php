<?php
// lib/estados.php · Estados de pedido, transiciones permitidas e historial. Compatible con PHP 7.2+.

function pedido_estados() {
    return array(
        'pendiente'      => 'Pendiente',
        'aceptado'       => 'Aceptado',
        'en_preparacion' => 'En preparación',
        'listo'          => 'Listo',
        'entregado'      => 'Entregado',
        'cancelado'      => 'Cancelado',
    );
}

/** Convierte valores heredados ('completado') a los estados vigentes. */
function pedido_estado_normalizar($e) {
    $e = strtolower(trim((string)$e));
    if ($e === 'completado') return 'entregado';
    if ($e === 'preparando') return 'en_preparacion';
    return $e;
}

function pedido_estado_etiqueta($e) {
    $e = pedido_estado_normalizar($e);
    $t = pedido_estados();
    return isset($t[$e]) ? $t[$e] : $e;
}

function pedido_siguientes($actual) {
    $actual = pedido_estado_normalizar($actual);
    $mapa = array(
        'pendiente'      => array('aceptado', 'cancelado'),
        'aceptado'       => array('en_preparacion', 'cancelado'),
        'en_preparacion' => array('listo', 'cancelado'),
        'listo'          => array('entregado', 'cancelado'),
        'entregado'      => array(),
        'cancelado'      => array(),
    );
    return isset($mapa[$actual]) ? $mapa[$actual] : array();
}

/** Cambia el estado, valida la transición y deja registro en el historial. Devuelve ['ok'=>bool,'error'=>string]. */
function pedido_cambiar_estado($db, $id, $nuevo, $motivo = '', $por = '') {
    $nuevo = pedido_estado_normalizar($nuevo);
    $etiquetas = pedido_estados();
    if (!isset($etiquetas[$nuevo])) return array('ok' => false, 'error' => 'Estado no válido.');

    $st = $db->prepare('SELECT estado, items FROM pedidos WHERE id = ?');
    $st->execute(array((int)$id));
    $fila = $st->fetch(PDO::FETCH_ASSOC);
    if (!$fila) return array('ok' => false, 'error' => 'Pedido no encontrado.');

    $actual = pedido_estado_normalizar($fila['estado']);
    if (!in_array($nuevo, pedido_siguientes($actual), true)) {
        return array('ok' => false, 'error' => 'Transición no permitida: ' . pedido_estado_etiqueta($actual) . ' → ' . $etiquetas[$nuevo] . '.');
    }
    $motivo = trim((string)$motivo);
    if (function_exists('mb_substr')) $motivo = mb_substr($motivo, 0, 240, 'UTF-8'); else $motivo = substr($motivo, 0, 240);
    if ($nuevo === 'cancelado' && $motivo === '') return array('ok' => false, 'error' => 'Indica el motivo de la cancelación.');

    try {
        $db->beginTransaction();
        if ($nuevo === 'cancelado') {
            $db->prepare('UPDATE pedidos SET estado = ?, motivo_cancelacion = ? WHERE id = ?')->execute(array($nuevo, $motivo, (int)$id));
        } else {
            $db->prepare('UPDATE pedidos SET estado = ? WHERE id = ?')->execute(array($nuevo, (int)$id));
        }
        $db->prepare('INSERT INTO pedido_estados_historial (pedido_id, estado_anterior, estado_nuevo, motivo, por_usuario) VALUES (?, ?, ?, ?, ?)')
           ->execute(array((int)$id, $actual, $nuevo, $motivo, (string)$por));
        if ($nuevo === 'cancelado') {
            require_once __DIR__ . '/inventario.php';
            inventario_reponer($db, json_decode((string)$fila['items'], true));
        }
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('[Mokka] cambio de estado (' . get_class($e) . ' código ' . $e->getCode() . ')');
        return array('ok' => false, 'error' => 'No se pudo actualizar el estado. Inténtalo de nuevo.');
    }
    return array('ok' => true, 'error' => '');
}

function pedido_historial($db, $ids) {
    $ids = array_values(array_filter(array_map('intval', (array)$ids)));
    if (!$ids) return array();
    $marcas = implode(',', array_fill(0, count($ids), '?'));
    $st = $db->prepare("SELECT pedido_id, estado_anterior, estado_nuevo, motivo, por_usuario, creado_en
        FROM pedido_estados_historial WHERE pedido_id IN ($marcas) ORDER BY id ASC");
    $st->execute($ids);
    $out = array();
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $out[(int)$r['pedido_id']][] = $r;
    return $out;
}

/** Inicio del día actual en Caracas, expresado en la hora de la sesión de MySQL (para filtrar "hoy" sin depender de la zona del servidor). */
function mokka_inicio_dia_db($db) {
    $dbAhora = strtotime((string)$db->query('SELECT NOW()')->fetchColumn() . ' UTC');
    $desfase = $dbAhora - time();
    $ini = new DateTime('today', new DateTimeZone('America/Caracas'));
    return gmdate('Y-m-d H:i:s', $ini->getTimestamp() + $desfase);
}
