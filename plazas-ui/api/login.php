<?php
// Inicio de sesión (con bloqueo tras 5 intentos fallidos) y solicitud de registro.
require __DIR__ . '/db.php';
require __DIR__ . '/validar.php';
require __DIR__ . '/correo.php';
$d = entrada();

// ---- Solicitud de registro: queda PENDIENTE hasta que un administrador la active ----
if (($d['accion'] ?? '') === 'registro') {
    try {
        $usuario = v_usuario($d['usuario'] ?? '');                 // se normaliza: minúsculas y sin espacios
        $dominio = escalar($pdo, "SELECT valor FROM dbo.configuracion WHERE clave = 'dominio_correo_institucional'") ?: null;
        $correo  = v_correo($d['correo'] ?? '', $dominio);
        $clave   = v_password($d['password'] ?? '');
    } catch (Exception $e) { salida(['error' => $e->getMessage()], 422); }
    if (escalar($pdo, "SELECT COUNT(*) FROM dbo.usuarios WHERE correo = ? OR nombre_usuario = ?", [$correo, $usuario])) salida(['error' => 'Ese usuario o correo ya tiene una solicitud.'], 409);
    // El nombre completo se captura después, en «Mi usuario»; mientras tanto se usa el nombre de usuario
    consulta($pdo, "INSERT INTO dbo.usuarios (nombre_usuario, nombre_completo, correo, contrasena_hash) VALUES (?,?,?,?)", [$usuario, $usuario, $correo, password_hash($clave, PASSWORD_DEFAULT)]);
    salida(['ok' => true]);
}

// ---- Recuperar contraseña, paso 1: el sistema envía el enlace al correo de la cuenta (nadie más lo ve) ----
if (($d['accion'] ?? '') === 'recuperar') {
    if (empty(config_correo()['activo'])) salida(['error' => 'El envío de correo aún no está configurado en el sistema. Avisa al responsable técnico.'], 503);
    $dato = strtolower(trim($d['dato'] ?? ''));
    $u = $dato === '' ? false : consulta($pdo, "SELECT id_usuario, nombre_usuario, correo FROM dbo.usuarios WHERE (nombre_usuario = ? OR correo = ?) AND estatus_cuenta = 'ACTIVA'", [$dato, $dato])->fetch(PDO::FETCH_ASSOC);
    // Máximo 3 solicitudes por hora y cuenta (evita llenar el correo de alguien con mensajes)
    if ($u && escalar($pdo, "SELECT COUNT(*) FROM dbo.tokens_recuperacion WHERE id_usuario = ? AND creado_en > DATEADD(HOUR, -1, SYSDATETIME())", [$u['id_usuario']]) < 3) {
        $token = bin2hex(random_bytes(32));                      // el token viaja en el enlace; en la base solo se guarda su hash
        consulta($pdo, "INSERT INTO dbo.tokens_recuperacion (id_usuario, token_hash, expira_en) VALUES (?, ?, DATEADD(MINUTE, 30, SYSDATETIME()))", [$u['id_usuario'], hash('sha256', $token)]);
        $base = (!empty($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/');
        try {
            enviar_correo($u['correo'], 'Recuperación de contraseña', "Hola {$u['nombre_usuario']},\n\nPara crear una contraseña nueva abre este enlace (válido 30 minutos y de un solo uso):\n$base/index.php?restablecer=$token\n\nSi tú no lo pediste, ignora este mensaje: tu contraseña no cambiará.");
            bitacora($pdo, 'RECUPERACION_SOLICITADA', 'usuarios', $u['id_usuario']);
        } catch (Exception $e) { bitacora($pdo, 'RECUPERACION_ERROR_CORREO', 'usuarios', $u['id_usuario'], substr($e->getMessage(), 0, 300)); }
    }
    // Siempre se responde lo mismo, exista o no la cuenta
    salida(['ok' => true, 'mensaje' => 'Si la cuenta existe, te enviamos un enlace a su correo (válido 30 minutos). Revisa también la carpeta de spam.']);
}

// ---- Recuperar contraseña, paso 2: con el enlace se crea la contraseña nueva ----
if (($d['accion'] ?? '') === 'restablecer') {
    try { $nueva = v_password($d['password'] ?? ''); } catch (Exception $e) { salida(['error' => $e->getMessage()], 422); }
    $fila = consulta($pdo, "SELECT id_token, id_usuario FROM dbo.tokens_recuperacion WHERE token_hash = ? AND usado_en IS NULL AND expira_en > SYSDATETIME()", [hash('sha256', (string)($d['token'] ?? ''))])->fetch(PDO::FETCH_ASSOC);
    if (!$fila) salida(['error' => 'El enlace no es válido o ya venció. Solicita uno nuevo.'], 422);
    consulta($pdo, "UPDATE dbo.usuarios SET contrasena_hash = ?, intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id_usuario = ?", [password_hash($nueva, PASSWORD_DEFAULT), $fila['id_usuario']]);
    consulta($pdo, "UPDATE dbo.tokens_recuperacion SET usado_en = SYSDATETIME() WHERE id_usuario = ? AND usado_en IS NULL", [$fila['id_usuario']]);
    bitacora($pdo, 'PASSWORD_RESTABLECIDA', 'usuarios', $fila['id_usuario']);
    salida(['ok' => true]);
}

// ---- Inicio de sesión ----
$usuario = strtolower(trim($d['usuario'] ?? ''));
$u = consulta($pdo, "SELECT id_usuario, nombre_completo, contrasena_hash, estatus_cuenta, CASE WHEN bloqueado_hasta > SYSDATETIME() THEN 1 ELSE 0 END AS bloqueada FROM dbo.usuarios WHERE nombre_usuario = ?", [$usuario])->fetch(PDO::FETCH_ASSOC);
if ($u && $u['bloqueada']) salida(['error' => 'Cuenta bloqueada por intentos fallidos. Intenta en 15 minutos.'], 429);
if (!$u || !password_verify($d['password'] ?? '', $u['contrasena_hash'])) {
    if ($u) consulta($pdo, "UPDATE dbo.usuarios SET intentos_fallidos = intentos_fallidos + 1, bloqueado_hasta = CASE WHEN intentos_fallidos + 1 >= 5 THEN DATEADD(MINUTE, 15, SYSDATETIME()) ELSE NULL END WHERE id_usuario = ?", [$u['id_usuario']]);
    bitacora($pdo, 'LOGIN_FALLIDO', 'usuarios', $u['id_usuario'] ?? 0, substr($usuario, 0, 50));
    salida(['error' => 'Usuario o contraseña incorrectos'], 401);
}
if ($u['estatus_cuenta'] !== 'ACTIVA') salida(['error' => $u['estatus_cuenta'] === 'PENDIENTE' ? 'Tu solicitud sigue pendiente: un administrador debe validar tus permisos.' : 'Tu cuenta está ' . strtolower($u['estatus_cuenta']) . '.'], 403);
$roles = consulta($pdo, "SELECT r.nombre FROM dbo.usuario_roles ur JOIN dbo.roles r ON r.id_rol = ur.id_rol WHERE ur.id_usuario = ?", [$u['id_usuario']])->fetchAll(PDO::FETCH_COLUMN);
if (!$roles) salida(['error' => 'Tu cuenta aún no tiene un rol asignado'], 403);
session_regenerate_id(true);
$_SESSION = ['uid' => $u['id_usuario'], 'roles' => $roles, 'nombre' => $u['nombre_completo'], 't' => time()];
consulta($pdo, "UPDATE dbo.usuarios SET ultimo_acceso = SYSDATETIME(), intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id_usuario = ?", [$u['id_usuario']]);
bitacora($pdo, 'LOGIN', 'usuarios', $u['id_usuario']);
salida(['nombre' => $u['nombre_completo'], 'rol' => $roles[0]]);
