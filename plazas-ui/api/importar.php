<?php
// Carga masiva desde CSV: plazas, personal o usuarios. Cada fila se procesa por separado.
require __DIR__ . '/db.php';
require __DIR__ . '/lib.php';
requiere(['Recursos Humanos', 'Administrador del sistema']);

$d = entrada();
$tipo  = $d['tipo'] ?? '';
$filas = $d['filas'] ?? [];
if (!in_array($tipo, ['plazas', 'personal', 'usuarios', 'municipios'])) salida(['error' => 'Tipo de importación inválido.'], 422);
if (in_array($tipo, ['usuarios', 'municipios'])) requiere(['Administrador del sistema']);   // solo el administrador      // solo el administrador crea usuarios
if (!$filas || count($filas) > 500) salida(['error' => 'El archivo debe traer entre 1 y 500 filas.'], 422);

$resultado = ['creados' => 0, 'errores' => [], 'claves' => []];
// Excel guarda las fechas como dd/mm/aaaa al exportar a CSV: se convierten a aaaa-mm-dd
function fecha_csv($f) { $f = trim((string)$f); return preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $f, $m) ? sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]) : $f; }

foreach ($filas as $i => $f) {
    $numero = $i + 2;                                  // fila en el archivo (la 1 son los encabezados)
    try {
        $pdo->beginTransaction();

        if ($tipo === 'plazas') {
            $claves = crear_plazas($pdo, $f['categoria'] ?? '', (int)($f['horas'] ?? 0), (int)($f['cantidad'] ?: 1), $f['codigo'] ?? '', $f['grupo_laboral'] ?? '', 'Importación CSV');
            $resultado['claves'] = array_merge($resultado['claves'], $claves);
            $resultado['creados'] += count($claves);

        } elseif ($tipo === 'personal') {
            $f['fecha_nacimiento'] = fecha_csv($f['fecha_nacimiento'] ?? '');
            $idPersonal = crear_persona($pdo, $f);
            if (trim($f['plaza_categoria'] ?? '') !== '') {   // opcional: le asigna una plaza libre ya registrada
                consulta($pdo, "EXEC dbo.sp_asignar_plaza @clave_categoria = ?, @horas = ?, @codigo = ?, @id_personal = ?, @tipo = 'DEFINITIVA', @fecha_inicio = ?, @fecha_fin = NULL, @id_usuario = ?",
                    [strtoupper(trim($f['plaza_categoria'])), (int)$f['plaza_horas'], $f['plaza_codigo'] ?? '', $idPersonal, date('Y-m-d'), $_SESSION['uid']]);
            }
            $resultado['creados']++;

        } elseif ($tipo === 'municipios') {                       // catálogo del INEGI: entidad, clave del municipio y nombre
            $e = trim($f['entidad'] ?? '');
            $idEntidad = escalar($pdo, "SELECT id_entidad FROM dbo.entidades_federativas WHERE clave_inegi = ? OR clave = ? OR nombre = ?", [str_pad($e, 2, '0', STR_PAD_LEFT), strtoupper($e), $e]);
            if (!$idEntidad) throw new Exception("La entidad «$e» no existe (usa la clave del INEGI de 2 dígitos, la clave de la CURP o el nombre).");
            $cm = str_pad(preg_replace('/\D/', '', $f['clave_municipio'] ?? ''), 3, '0', STR_PAD_LEFT);
            $nombre = preg_replace('/\s+/u', ' ', trim($f['nombre'] ?? ''));
            if ($cm === '000' || !preg_match('/^\p{L}[\p{L}\' .,()\/-]{1,79}$/u', $nombre)) throw new Exception('Revisa la clave del municipio (1 a 3 dígitos) y el nombre (solo letras).');
            if (escalar($pdo, "SELECT COUNT(*) FROM dbo.municipios WHERE id_entidad = ? AND clave = ?", [$idEntidad, $cm])) consulta($pdo, "UPDATE dbo.municipios SET nombre = ? WHERE id_entidad = ? AND clave = ?", [$nombre, $idEntidad, $cm]);
            else consulta($pdo, "INSERT INTO dbo.municipios (id_entidad, clave, nombre) VALUES (?, ?, ?)", [$idEntidad, $cm, $nombre]);
            $resultado['creados']++;

        } else {                                           // usuarios
            $usuario = v_usuario($f['usuario'] ?? '');
            $correo  = v_correo($f['correo'] ?? '');
            if ($usuario === '' || trim($f['nombre'] ?? '') === '' || !filter_var($correo, FILTER_VALIDATE_EMAIL)) throw new Exception('Nombre, usuario y correo válido son obligatorios.');
            $idRol = escalar($pdo, "SELECT id_rol FROM dbo.roles WHERE nombre = ? AND activo = 1", [trim($f['rol'] ?? '')]);
            if (!$idRol) throw new Exception('Rol inválido.');
            if (escalar($pdo, "SELECT COUNT(*) FROM dbo.usuarios WHERE nombre_usuario = ? OR correo = ?", [$usuario, $correo])) throw new Exception('El usuario o correo ya existe.');
            $clave = substr(bin2hex(random_bytes(6)), 0, 10);  // contraseña temporal
            $idUsuario = consulta($pdo, "INSERT INTO dbo.usuarios (nombre_usuario, nombre_completo, correo, contrasena_hash, estatus_cuenta, validado_por, validado_en)
                    OUTPUT INSERTED.id_usuario VALUES (?,?,?,?,'ACTIVA',?,SYSDATETIME())", [$usuario, v_nombre($f['nombre'], 'El nombre completo'), $correo, password_hash($clave, PASSWORD_DEFAULT), $_SESSION['uid']])->fetchColumn();
            consulta($pdo, "INSERT INTO dbo.usuario_roles (id_usuario, id_rol, asignado_por) VALUES (?, ?, ?)", [$idUsuario, $idRol, $_SESSION['uid']]);
            $resultado['claves'][] = "$usuario → $clave";
            $resultado['creados']++;
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $resultado['errores'][] = "Fila $numero: " . mensaje_error($e);
    }
}

bitacora($pdo, 'IMPORTAR_' . strtoupper($tipo), $tipo, 0, $resultado['creados'] . ' creados, ' . count($resultado['errores']) . ' errores');
if ($tipo === 'plazas' && $resultado['creados']) consulta($pdo, "EXEC dbo.sp_notificar_plazas_libres");
salida($resultado);
