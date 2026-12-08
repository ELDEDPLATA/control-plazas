<?php
// Crea el PRIMER administrador (solo si no existe ninguno y solo desde localhost).
// Uso: http://localhost/plazas-ui/api/crear_admin.php?usuario=admin&nombre=Tu%20Nombre&password=UnaClaveSegura1
require __DIR__ . '/db.php';
if (!in_array($_SERVER['REMOTE_ADDR'], ['127.0.0.1', '::1'])) salida(['error' => 'Solo desde localhost'], 403);
if (escalar($pdo, "SELECT COUNT(*) FROM dbo.usuario_roles ur JOIN dbo.roles r ON r.id_rol = ur.id_rol WHERE r.nombre = N'Administrador del sistema'")) salida(['error' => 'Ya existe un administrador. Usa la pantalla Usuarios.'], 409);
$u = strtolower(trim($_GET['usuario'] ?? '')); $n = trim($_GET['nombre'] ?? ''); $p = $_GET['password'] ?? '';
if ($u === '' || $n === '' || strlen($p) < 8) salida(['error' => 'Indica usuario, nombre y contraseña de 8+ caracteres.'], 422);
$id = consulta($pdo, "INSERT INTO dbo.usuarios (nombre_usuario, nombre_completo, correo, contrasena_hash, estatus_cuenta) OUTPUT INSERTED.id_usuario VALUES (?,?,?,?,'ACTIVA')", [$u, $n, "$u@local", password_hash($p, PASSWORD_DEFAULT)])->fetchColumn();
consulta($pdo, "INSERT INTO dbo.usuario_roles (id_usuario, id_rol) SELECT ?, id_rol FROM dbo.roles WHERE nombre = N'Administrador del sistema'", [$id]);
salida(['ok' => true, 'nota' => 'Administrador creado. Cambia la contraseña de esta URL del historial del navegador y borra este archivo.']);
