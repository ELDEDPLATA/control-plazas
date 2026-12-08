<?php
// Avisos del usuario (por ejemplo, plazas libres).
require __DIR__ . '/db.php';
requiere();
if ($_SERVER['REQUEST_METHOD'] === 'POST') { consulta($pdo, "UPDATE dbo.notificaciones SET leida = 1 WHERE id_usuario = ?", [$_SESSION['uid']]); salida(['ok' => true]); }
salida(['pendientes' => (int)escalar($pdo, "SELECT COUNT(*) FROM dbo.notificaciones WHERE id_usuario = ? AND leida = 0", [$_SESSION['uid']]),
        'ultimas' => consulta($pdo, "SELECT TOP 5 titulo, mensaje FROM dbo.notificaciones WHERE id_usuario = ? AND leida = 0 ORDER BY id_notificacion DESC", [$_SESSION['uid']])->fetchAll(PDO::FETCH_ASSOC)]);
