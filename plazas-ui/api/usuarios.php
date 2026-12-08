<?php
require __DIR__ . '/db.php';
require __DIR__ . '/validar.php';
require __DIR__ . '/lib.php';
// Control de usuarios: solo el administrador del sistema.
requiere(['Administrador del sistema']);
$esAdmin = in_array('Administrador del sistema', $_SESSION['roles']);
function temporal() { return substr(bin2hex(random_bytes(6)), 0, 10); }
function asigna($pdo, $id, $rol, $esAdmin) {
    if ($rol === 'Administrador del sistema' && !$esAdmin) salida(['error' => 'Solo un administrador puede asignar ese rol.'], 403);
    $r = escalar($pdo, "SELECT id_rol FROM dbo.roles WHERE nombre = ? AND activo = 1", [$rol]);
    if (!$r) salida(['error' => 'Rol inválido.'], 422);
    consulta($pdo, "DELETE FROM dbo.usuario_roles WHERE id_usuario = ?", [$id]);
    consulta($pdo, "INSERT INTO dbo.usuario_roles (id_usuario, id_rol, asignado_por) VALUES (?,?,?)", [$id, $r, $_SESSION['uid']]);
}
function protege($pdo, $id, $esAdmin) {
    if (!$esAdmin && escalar($pdo, "SELECT COUNT(*) FROM dbo.usuario_roles ur JOIN dbo.roles r ON r.id_rol = ur.id_rol WHERE ur.id_usuario = ? AND r.nombre = N'Administrador del sistema'", [$id]))
        salida(['error' => 'Solo un administrador puede modificar a otro administrador.'], 403);
}
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    salida(['roles' => consulta($pdo, "SELECT nombre FROM dbo.roles WHERE activo = 1 ORDER BY id_rol")->fetchAll(PDO::FETCH_COLUMN),
        'usuarios' => consulta($pdo, "SELECT u.id_usuario AS id, u.nombre_usuario AS usuario, u.nombre_completo AS nombre, u.correo, u.estatus_cuenta AS estatus,
            CONVERT(VARCHAR(16), u.ultimo_acceso, 120) AS ultimo_acceso,
            STUFF((SELECT ', ' + r.nombre FROM dbo.usuario_roles ur JOIN dbo.roles r ON r.id_rol = ur.id_rol WHERE ur.id_usuario = u.id_usuario FOR XML PATH(''), TYPE).value('.', 'NVARCHAR(MAX)'), 1, 2, '') AS roles
            FROM dbo.usuarios u ORDER BY CASE u.estatus_cuenta WHEN 'PENDIENTE' THEN 0 ELSE 1 END, u.id_usuario DESC")->fetchAll(PDO::FETCH_ASSOC)]);
}
$d = entrada(); $a = $d['accion'] ?? ''; $id = (int)($d['id'] ?? 0);
if ($a === 'crear') {
    try {
        $nombre = v_nombre($d['nombre'] ?? '', 'El nombre completo');
        $usr    = v_usuario($d['usuario'] ?? '');
        $correo = v_correo($d['correo'] ?? '');
        $pass   = ($d['password'] ?? '') !== '' ? v_password($d['password']) : temporal();
    } catch (Exception $e) { salida(['error' => $e->getMessage()], 422); }
    if (escalar($pdo, "SELECT COUNT(*) FROM dbo.usuarios WHERE nombre_usuario = ? OR correo = ?", [$usr, $correo])) salida(['error' => 'Ese usuario o correo ya existe.'], 409);
    $pdo->beginTransaction();
    $nid = consulta($pdo, "INSERT INTO dbo.usuarios (nombre_usuario, nombre_completo, correo, contrasena_hash, estatus_cuenta, validado_por, validado_en) OUTPUT INSERTED.id_usuario VALUES (?,?,?,?,'ACTIVA',?,SYSDATETIME())",
        [$usr, $nombre, $correo, password_hash($pass, PASSWORD_DEFAULT), $_SESSION['uid']])->fetchColumn();
    asigna($pdo, $nid, $d['rol'] ?? '', $esAdmin);
    bitacora($pdo, 'ALTA', 'usuarios', $nid, $usr);
    $pdo->commit();
    salida(['ok' => true, 'password' => $pass], 201);
}
if (!$id) salida(['error' => 'Usuario no indicado.'], 422);
protege($pdo, $id, $esAdmin);
if ($a === 'estatus') {
    $e = $d['estatus'] ?? '';
    if (!in_array($e, ['ACTIVA', 'RECHAZADA', 'INACTIVA'])) salida(['error' => 'Estatus inválido.'], 422);
    if ($id == $_SESSION['uid'] && $e !== 'ACTIVA') salida(['error' => 'No puedes darte de baja a ti mismo.'], 422);
    if ($e !== 'ACTIVA' && es_ultimo_admin($pdo, $id)) salida(['error' => 'No puedes dar de baja al único administrador activo.'], 422);
    if ($e === 'ACTIVA' && !empty($d['rol'])) asigna($pdo, $id, $d['rol'], $esAdmin);
    if ($e === 'ACTIVA' && !escalar($pdo, "SELECT COUNT(*) FROM dbo.usuario_roles WHERE id_usuario = ?", [$id])) salida(['error' => 'Asigna un rol antes de activar la cuenta.'], 422);
    consulta($pdo, "UPDATE dbo.usuarios SET estatus_cuenta = ?, intentos_fallidos = 0, bloqueado_hasta = NULL, validado_por = ?, validado_en = SYSDATETIME() WHERE id_usuario = ?", [$e, $_SESSION['uid'], $id]);
    bitacora($pdo, 'ESTATUS_' . $e, 'usuarios', $id);
    salida(['ok' => true]);
}
if ($a === 'eliminar') {                         // borrado definitivo (el historial conserva el nombre de usuario)
    if ($id == $_SESSION['uid']) salida(['error' => 'Para eliminar tu propia cuenta usa «Mi usuario».'], 422);
    if (es_ultimo_admin($pdo, $id)) salida(['error' => 'No puedes eliminar al único administrador activo.'], 422);
    if (!eliminar_usuario($pdo, $id)) salida(['error' => 'Este usuario tiene registros que dependen de él y no puede eliminarse. Dalo de baja para bloquear su acceso.'], 409);
    bitacora($pdo, 'ELIMINACION', 'usuarios', $id);
    salida(['ok' => true]);
}
if ($a === 'rol') { asigna($pdo, $id, $d['rol'] ?? '', $esAdmin); bitacora($pdo, 'CAMBIO_ROL', 'usuarios', $id, $d['rol'] ?? ''); salida(['ok' => true]); }
if ($a === 'password') {
    $p = temporal();
    consulta($pdo, "UPDATE dbo.usuarios SET contrasena_hash = ?, intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id_usuario = ?", [password_hash($p, PASSWORD_DEFAULT), $id]);
    bitacora($pdo, 'RESET_PASSWORD', 'usuarios', $id);
    salida(['ok' => true, 'password' => $p]);
}
salida(['error' => 'Acción desconocida.'], 422);
