<?php
// ver_cedula.php · Devuelve la cédula completa de UNA orden, solo a un administrador con sesión y token CSRF.
// No escribe nada en logs. Lo usan admin.php y el CRM (botón "ver").
define('MOKKA_API_MODE', true);
require_once 'config.php';
iniciar_sesion_segura();
header('Content-Type: application/json; charset=utf-8');

function salir($d, $c = 200) { http_response_code($c); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }

if (empty($_SESSION['admin']) || !empty($_SESSION['debe_cambiar'])) salir(['ok' => false, 'error' => 'No autorizado.'], 401);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') salir(['ok' => false, 'error' => 'Método no permitido.'], 405);
$tok = isset($_SERVER['HTTP_X_CSRF_TOKEN']) ? (string)$_SERVER['HTTP_X_CSRF_TOKEN'] : '';
$sesTok = isset($_SESSION['csrf']) ? (string)$_SESSION['csrf'] : '';
if ($sesTok === '' || !hash_equals($sesTok, $tok)) salir(['ok' => false, 'error' => 'Sesión expirada. Recarga la página.'], 403);

$d = json_decode((string)file_get_contents('php://input', false, null, 0, 2048), true);
$id = is_array($d) && isset($d['id']) ? (int)$d['id'] : 0;
$st = getDB()->prepare('SELECT cedula FROM pedidos WHERE id = ?');
$st->execute([$id]);
$c = $st->fetchColumn();
salir(['ok' => true, 'cedula' => ($c === false || $c === null || $c === '') ? 'Borrada por privacidad' : (string)$c]);
