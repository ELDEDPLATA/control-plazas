<?php
// Cierra la sesión y la registra en la bitácora.
require __DIR__ . '/db.php';
if (!empty($_SESSION['uid'])) bitacora($pdo, 'LOGOUT', 'usuarios', $_SESSION['uid']);
$_SESSION = []; setcookie(session_name(), '', time() - 3600, '/'); session_destroy();
salida(['ok' => true]);
