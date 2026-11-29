<?php
// lib/inventario.php · Control de existencias opcional por producto (productos.controla_stock / stock / stock_minimo).

function inventario_lineas($items) {
    $out = array();
    foreach ((array)$items as $it) {
        if (!is_array($it) || !isset($it['id']) || !is_int($it['id'])) continue; // las promos ('promo-N') no llevan stock
        $qty = (int)(isset($it['qty']) ? $it['qty'] : 0);
        if ($qty < 1) continue;
        $out[$it['id']] = (isset($out[$it['id']]) ? $out[$it['id']] : 0) + $qty;
    }
    return $out;
}

/** Devuelve null si hay existencia suficiente, o un mensaje para el cliente. */
function inventario_verificar($db, $items) {
    foreach (inventario_lineas($items) as $id => $qty) {
        $st = $db->prepare('SELECT nombre, controla_stock, stock FROM productos WHERE id = ?');
        $st->execute(array($id));
        $p = $st->fetch(PDO::FETCH_ASSOC);
        if (!$p || (int)$p['controla_stock'] !== 1) continue;
        if ((int)$p['stock'] < $qty) {
            return 'No hay existencia suficiente de "' . $p['nombre'] . '" (disponibles: ' . max(0, (int)$p['stock']) . ').';
        }
    }
    return null;
}

/** Descuenta existencias dentro de la transacción del pedido. Devuelve null o un mensaje de error. */
function inventario_descontar($db, $items) {
    foreach (inventario_lineas($items) as $id => $qty) {
        $st = $db->prepare('UPDATE productos SET stock = stock - ? WHERE id = ? AND controla_stock = 1 AND stock >= ?');
        $st->execute(array($qty, $id, $qty));
        if ($st->rowCount() === 0) {
            $c = $db->prepare('SELECT nombre, controla_stock FROM productos WHERE id = ?');
            $c->execute(array($id));
            $p = $c->fetch(PDO::FETCH_ASSOC);
            if ($p && (int)$p['controla_stock'] === 1) return 'No hay existencia suficiente de "' . $p['nombre'] . '".';
        }
    }
    return null;
}

function inventario_reponer($db, $items) {
    foreach (inventario_lineas($items) as $id => $qty) {
        $db->prepare('UPDATE productos SET stock = stock + ? WHERE id = ? AND controla_stock = 1')->execute(array($qty, $id));
    }
}
