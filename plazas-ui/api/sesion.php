<?php
// Devuelve los datos de la sesión actual; sirve para validar el acceso desde el navegador.
require __DIR__ . '/auth.php';
header('Content-Type: application/json; charset=utf-8');
if (empty($_SESSION['uid'])) { http_response_code(401); echo json_encode(['error' => 'No autenticado']); exit; }
$n = $_SESSION['nombre']; $p = preg_split('/\s+/', trim($n));
echo json_encode(['nombre' => $n, 'rol' => $_SESSION['roles'][0], 'roles' => $_SESSION['roles'],
    'ini' => mb_strtoupper(mb_substr($p[0], 0, 1) . (count($p) > 1 ? mb_substr(end($p), 0, 1) : ''))], JSON_UNESCAPED_UNICODE);
