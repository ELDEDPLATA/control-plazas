<?php
// Envía un correo de prueba a la cuenta del administrador para comprobar la configuración de config_correo.php.
require __DIR__ . '/db.php';
require __DIR__ . '/correo.php';
requiere(['Administrador del sistema']);
$correo = escalar($pdo, "SELECT correo FROM dbo.usuarios WHERE id_usuario = ?", [$_SESSION['uid']]);
if (preg_match('/\.local$/i', (string)$correo)) salida(['error' => "El correo de tu cuenta ($correo) es de ejemplo y nunca recibiría el mensaje. Cámbialo por uno real en «Mi usuario» y vuelve a probar."], 422);
try {
    enviar_correo($correo, 'Prueba del correo del sistema', "Si lees este mensaje, el correo del Sistema de Control de Plazas está bien configurado.\nLa recuperación de contraseña ya puede enviar enlaces a los usuarios.");
    salida(['ok' => true, 'mensaje' => "Correo de prueba enviado a $correo."]);
} catch (Exception $e) { salida(['error' => $e->getMessage()], 422); }
