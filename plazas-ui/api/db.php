<?php
require __DIR__ . '/auth.php';
header('Content-Type: application/json; charset=utf-8');
function salida($d, $c = 200) { http_response_code($c); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }
function entrada() { return json_decode(file_get_contents('php://input'), true) ?: []; }
function requiere($roles = null) {
    if (empty($_SESSION['uid'])) salida(['error' => 'No autenticado'], 401);
    if ($roles && !array_intersect($roles, $_SESSION['roles'])) salida(['error' => 'Tu rol no tiene permiso para esta acción'], 403);
}
$cfg = require __DIR__ . '/config.php';
try {
    $pdo = new PDO("sqlsrv:Server={$cfg['server']};Database={$cfg['db']};TrustServerCertificate=1", $cfg['user'], $cfg['pass'],
                   [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (Exception $e) {
    salida(['error' => 'No se pudo conectar a SQL Server: ' . $e->getMessage()], 500);
}
function consulta($pdo, $sql, $p = []) { $s = $pdo->prepare($sql); $s->execute($p); return $s; }
function escalar($pdo, $sql, $p = []) { return consulta($pdo, $sql, $p)->fetchColumn(); }
function bitacora($pdo, $accion, $tabla, $id, $detalle = null) {
    consulta($pdo, "INSERT INTO dbo.bitacora (id_usuario, accion, tabla_afectada, id_registro, detalle, ip) VALUES (?,?,?,?,?,?)",
        [$_SESSION['uid'] ?? null, $accion, $tabla, (string)$id, $detalle, $_SERVER['REMOTE_ADDR'] ?? null]);
}
