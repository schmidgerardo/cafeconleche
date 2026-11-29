<?php
// lib/cfg.php · Lectura/escritura de la tabla `config` (clave/valor). Compatible con MySQL y SQLite.

function cfg_all($db, $reiniciar = false) {
    static $cache = array();
    if ($reiniciar) { $cache = array(); return array(); }
    $k = spl_object_hash($db);
    if (!isset($cache[$k])) {
        $cache[$k] = array();
        foreach ($db->query('SELECT clave, valor FROM config')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $cache[$k][$r['clave']] = $r['valor'];
        }
    }
    return $cache[$k];
}

function cfg_get($db, $clave, $default = '') {
    $a = cfg_all($db);
    return (array_key_exists($clave, $a) && $a[$clave] !== null) ? (string)$a[$clave] : $default;
}

function cfg_set($db, $clave, $valor) {
    $st = $db->prepare('SELECT COUNT(*) FROM config WHERE clave = ?');
    $st->execute(array($clave));
    if ((int)$st->fetchColumn() > 0) {
        $db->prepare('UPDATE config SET valor = ? WHERE clave = ?')->execute(array((string)$valor, $clave));
    } else {
        $db->prepare('INSERT INTO config (clave, valor) VALUES (?, ?)')->execute(array($clave, (string)$valor));
    }
    cfg_all($db, true);
}

/** Horario publicado del local. Domingo aparte; lunes a sábado comparten franja. */
function mokka_horario_semana() {
    $entreSemana = '8:00 AM – 8:00 PM';
    return array(
        array('dia' => 'Domingo', 'horas' => '2:00 PM – 8:00 PM'),
        array('dia' => 'Lunes', 'horas' => $entreSemana),
        array('dia' => 'Martes', 'horas' => $entreSemana),
        array('dia' => 'Miércoles', 'horas' => $entreSemana),
        array('dia' => 'Jueves', 'horas' => $entreSemana),
        array('dia' => 'Viernes', 'horas' => $entreSemana),
        array('dia' => 'Sábado', 'horas' => $entreSemana),
    );
}

function mokka_horario_hoy() {
    $semana = mokka_horario_semana();
    $n = (int)date('w');
    return isset($semana[$n]) ? $semana[$n]['horas'] : $semana[1]['horas'];
}

function mokka_horario_texto() {
    $lineas = array();
    foreach (mokka_horario_semana() as $fila) {
        $lineas[] = $fila['dia'] . ' ' . $fila['horas'];
    }
    return implode('; ', $lineas);
}
