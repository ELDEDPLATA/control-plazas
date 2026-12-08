<?php
// "Mi usuario": cada persona solo ve y edita SU cuenta (usuario, nombre, correo, contraseña) o la elimina.
require __DIR__ . '/db.php';
require __DIR__ . '/validar.php';
require __DIR__ . '/lib.php';
requiere();
$yo = $_SESSION['uid'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $d = entrada();
    $accion = $d['accion'] ?? 'password';

    // ---- Datos de la cuenta ----
    if ($accion === 'datos') {
        try {
            $usuario = v_usuario($d['usuario'] ?? '');
            $nombre  = v_nombre($d['nombre'] ?? '', 'El nombre completo');
            $dominio = escalar($pdo, "SELECT valor FROM dbo.configuracion WHERE clave = 'dominio_correo_institucional'") ?: null;
            $correo  = v_correo($d['correo'] ?? '', $dominio);
        } catch (Exception $e) { salida(['error' => $e->getMessage()], 422); }
        if (escalar($pdo, "SELECT COUNT(*) FROM dbo.usuarios WHERE (nombre_usuario = ? OR correo = ?) AND id_usuario <> ?", [$usuario, $correo, $yo]))
            salida(['error' => 'Ese nombre de usuario o correo ya lo usa otra cuenta.'], 409);
        consulta($pdo, "UPDATE dbo.usuarios SET nombre_usuario = ?, nombre_completo = ?, correo = ? WHERE id_usuario = ?", [$usuario, $nombre, $correo, $yo]);
        $_SESSION['nombre'] = $nombre;
        bitacora($pdo, 'CAMBIO_DATOS', 'usuarios', $yo);
        salida(['ok' => true, 'nombre' => $nombre]);
    }

    // Las acciones siguientes piden la contraseña actual
    $hash = escalar($pdo, "SELECT contrasena_hash FROM dbo.usuarios WHERE id_usuario = ?", [$yo]);
    if (!password_verify($d['actual'] ?? '', $hash)) salida(['error' => 'La contraseña actual no es correcta.'], 422);

    // ---- Cambiar contraseña ----
    if ($accion === 'password') {
        try { v_password($d['nueva'] ?? ''); } catch (Exception $e) { salida(['error' => $e->getMessage()], 422); }
        consulta($pdo, "UPDATE dbo.usuarios SET contrasena_hash = ? WHERE id_usuario = ?", [password_hash($d['nueva'], PASSWORD_DEFAULT), $yo]);
        bitacora($pdo, 'CAMBIO_PASSWORD', 'usuarios', $yo);
        salida(['ok' => true]);
    }

    // ---- Eliminar mi cuenta ----
    if ($accion === 'eliminar') {
        if (es_ultimo_admin($pdo, $yo)) salida(['error' => 'Eres el único administrador activo: crea otro administrador antes de eliminar tu cuenta.'], 422);
        bitacora($pdo, 'ELIMINACION_PROPIA', 'usuarios', $yo);
        $borrada = eliminar_usuario($pdo, $yo);
        if (!$borrada) consulta($pdo, "UPDATE dbo.usuarios SET estatus_cuenta = 'INACTIVA' WHERE id_usuario = ?", [$yo]);   // con historial: queda dada de baja
        $_SESSION = []; setcookie(session_name(), '', time() - 3600, '/'); session_destroy();
        salida(['ok' => true, 'eliminada' => $borrada]);
    }
    salida(['error' => 'Acción desconocida.'], 422);
}

$u = consulta($pdo, "SELECT nombre_completo AS nombre, nombre_usuario AS usuario, correo, CONVERT(VARCHAR(16), ultimo_acceso, 120) AS ultimo_acceso FROM dbo.usuarios WHERE id_usuario = ?", [$yo])->fetch(PDO::FETCH_ASSOC);
$u['roles'] = implode(', ', $_SESSION['roles']);
salida($u);
