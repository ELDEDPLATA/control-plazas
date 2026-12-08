<?php
// Funciones compartidas por plazas.php, personal.php e importar.php.
// (Requiere que db.php ya se haya cargado: usa consulta() y escalar().)
require_once __DIR__ . '/validar.php';

// Convierte un error de la base de datos en un mensaje legible para el usuario.
function mensaje_error($e) {
    $m = $e->getMessage();
    if (preg_match('/uq_|duplicate|UNIQUE/i', $m)) return 'Ya existe un registro con ese RFC, CURP o expediente.';
    return preg_match('/\[SQL Server\](.*)$/s', $m, $x) ? trim($x[1]) : $m;   // quita el prefijo del driver
}

// Crea $cantidad plazas libres de una categoría del tabulador.
// La clave presupuestal se genera sola: E3519-001, E3519-002, ... Devuelve las claves creadas.
// El que la llama debe abrir/cerrar la transacción.
function crear_plazas($pdo, $categoria, $horas, $cantidad, $codigo, $grupo, $nota = 'Plaza registrada') {
    $base = strtoupper(trim(explode('-', $categoria)[0]));
    if ($base === '') throw new Exception('Indica la categoría.');

    $cat = consulta($pdo, "SELECT c.id_categoria, tj.horas_referencia AS fijas FROM dbo.categorias c LEFT JOIN dbo.tipos_jornada tj ON tj.id_tipo_jornada = c.id_tipo_jornada WHERE c.clave = ?", [$base])->fetch(PDO::FETCH_ASSOC);
    if (!$cat) throw new Exception("La categoría $base no existe en el tabulador.");
    $idCategoria = $cat['id_categoria'];
    // Si la jornada de la categoría fija las horas (medio tiempo, tres cuartos, tiempo completo) se usan esas horas, sin importar lo capturado
    if ($cat['fijas']) $horas = (int)$cat['fijas'];
    if (!$horas) throw new Exception('Indica las horas.');
    if ($horas < 1 || $horas > 40) throw new Exception('Las horas no pueden exceder 40 por plaza.');

    // Último consecutivo usado para esta categoría (la parte después del guion)
    $ultimo = (int)escalar($pdo, "SELECT COALESCE(MAX(TRY_CAST(SUBSTRING(clave_presupuestal, LEN(?) + 2, 10) AS INT)), 0)
                                  FROM dbo.plazas WHERE clave_presupuestal LIKE ?", [$base, $base . '-%']);
    // El grupo laboral debe ser del mismo tipo que la categoría (docente o no docente)
    $esDocente = escalar($pdo, "SELECT COUNT(*) FROM dbo.categorias c JOIN dbo.tipos_personal t ON t.id_tipo_personal = c.id_tipo_personal WHERE c.id_categoria = ? AND t.nombre = 'Docente'", [$idCategoria]);
    $grupo = $grupo ?: ($esDocente ? 'Docente' : 'Administrativo');
    $claves = [];
    for ($i = 1; $i <= max(1, min(50, $cantidad)); $i++) {
        $clave = sprintf('%s-%03d', $base, $ultimo + $i);
        $creada = consulta($pdo, "INSERT INTO dbo.plazas (clave_presupuestal, id_categoria, id_grupo_laboral, id_codigo_movimiento, id_estado_plaza, horas, creado_por)
                SELECT ?, ?, gl.id_grupo_laboral, cm.id_codigo_movimiento, ep.id_estado_plaza, ?, ?
                FROM dbo.codigos_movimiento cm, dbo.estados_plaza ep, dbo.grupos_laborales gl
                WHERE cm.codigo = ? AND ep.nombre = N'Libre' AND gl.nombre = ?
                  AND gl.id_tipo_personal = (SELECT id_tipo_personal FROM dbo.categorias WHERE id_categoria = ?)",
                [$clave, $idCategoria, $horas, $_SESSION['uid'], $codigo, $grupo, $idCategoria])->rowCount();
        if (!$creada) throw new Exception('Código de movimiento inválido (10, 95 o 20) o grupo laboral que no corresponde al tipo de la categoría.');

        $idPlaza = escalar($pdo, "SELECT id_plaza FROM dbo.plazas WHERE clave_presupuestal = ?", [$clave]);
        consulta($pdo, "INSERT INTO dbo.plazas_historial (id_plaza, id_usuario, tipo_cambio, comentario) VALUES (?, ?, 'ALTA', ?)", [$idPlaza, $_SESSION['uid'], $nota]);
        bitacora($pdo, 'ALTA', 'plazas', $idPlaza, $clave);
        $claves[] = $clave;
    }
    return $claves;
}

// Municipio de nacimiento según la entidad elegida. Si el catálogo de esa entidad ya está cargado, hay que elegir uno de él;
// si todavía no está cargado, se acepta el texto. Devuelve [id_municipio o null, nombre].
function resolver_municipio($pdo, $idEntidad, $f) {
    $hay = escalar($pdo, "SELECT COUNT(*) FROM dbo.municipios WHERE id_entidad = ?", [$idEntidad]);
    $texto = trim($f['municipio'] ?? '');
    if (!$hay) return [null, v_municipio($texto)];
    $id = (int)($f['id_municipio'] ?? 0);
    if ($id) $m = consulta($pdo, "SELECT id_municipio, nombre FROM dbo.municipios WHERE id_municipio = ? AND id_entidad = ?", [$id, $idEntidad])->fetch(PDO::FETCH_ASSOC);
    elseif ($texto !== '') $m = consulta($pdo, "SELECT id_municipio, nombre FROM dbo.municipios WHERE id_entidad = ? AND (nombre = ? OR clave = ?)", [$idEntidad, $texto, str_pad(preg_replace('/\D/', '', $texto), 3, '0', STR_PAD_LEFT)])->fetch(PDO::FETCH_ASSOC);
    else $m = false;
    if (!$m) throw new Exception('Elige el municipio de nacimiento del catálogo de la entidad.');
    return [$m['id_municipio'], $m['nombre']];
}

// Sexo elegido del catálogo (llega el id desde el formulario, o el nombre / la letra H, M, X desde el CSV)
function resolver_sexo($pdo, $f) {
    $id = (int)($f['id_sexo'] ?? 0);
    if ($id) $s = consulta($pdo, "SELECT id_sexo, clave_curp FROM dbo.sexos WHERE id_sexo = ? AND activo = 1", [$id])->fetch(PDO::FETCH_ASSOC);
    else {
        $t = trim($f['sexo'] ?? '');
        $s = $t === '' ? false : consulta($pdo, "SELECT TOP 1 id_sexo, clave_curp FROM dbo.sexos WHERE activo = 1 AND (nombre = ? OR clave_curp = ?) ORDER BY id_sexo", [$t, strtoupper($t)])->fetch(PDO::FETCH_ASSOC);
    }
    if (!$s) throw new Exception('Elige el sexo del catálogo.');
    return $s;
}

// Valida y normaliza todos los datos de una persona (ver validar.php). Devuelve el arreglo listo para guardar.
// Lugar de nacimiento: entidad del catálogo nacional (llega el id o la clave/nombre) + ciudad o municipio (texto).
function datos_persona($pdo, $f) {
    $nombres = v_nombre($f['nombres'] ?? '', 'El nombre');
    $paterno = v_nombre($f['apellido_paterno'] ?? '', 'El apellido paterno');
    $materno = v_nombre($f['apellido_materno'] ?? '', 'El apellido materno', false);
    $nacimiento = v_fecha_nacimiento($f['fecha_nacimiento'] ?? '');
    $sx = resolver_sexo($pdo, $f);
    $sexo = $sx['clave_curp'];                 // H, M, X o null (null = no se compara con la CURP)

    if (trim($f['id_entidad'] ?? '') !== '')
        $entidad = consulta($pdo, "SELECT id_entidad, clave FROM dbo.entidades_federativas WHERE id_entidad = ?", [(int)$f['id_entidad']])->fetch(PDO::FETCH_ASSOC);
    else
        $entidad = consulta($pdo, "SELECT id_entidad, clave FROM dbo.entidades_federativas WHERE clave = ? OR nombre = ?", [strtoupper(trim($f['entidad'] ?? '')), trim($f['entidad'] ?? '')])->fetch(PDO::FETCH_ASSOC);
    if (!$entidad) throw new Exception('Elige el lugar de nacimiento del catálogo nacional de entidades.');

    $ini = iniciales($nombres, $paterno, $materno);
    $tipo = trim($f['tipo'] ?? '') ?: 'Docente';
    if (!in_array($tipo, ['Docente', 'No Docente'])) throw new Exception('Tipo de personal inválido (Docente o No Docente).');

    $idDepto = trim($f['id_departamento'] ?? '') ?: null;
    $nombreDepto = trim($f['departamento'] ?? '');
    if (!$idDepto && $nombreDepto !== '') {
        $idDepto = escalar($pdo, "SELECT id_departamento FROM dbo.departamentos WHERE nombre = ?", [$nombreDepto]);
        if (!$idDepto) throw new Exception("El departamento «$nombreDepto» no existe en el catálogo.");
    }
    [$idMunicipio, $municipio] = resolver_municipio($pdo, $entidad['id_entidad'], $f);
    return ['titulo' => v_titulo($pdo, $f['titulo'] ?? ''), 'nombres' => $nombres, 'paterno' => $paterno, 'materno' => $materno,
            'nacimiento' => $nacimiento, 'sexo' => $sexo, 'id_sexo' => $sx['id_sexo'], 'id_entidad' => $entidad['id_entidad'],
            'municipio' => $municipio, 'id_municipio' => $idMunicipio, 'rfc' => v_rfc($f['rfc'] ?? '', $nacimiento, $ini),
            'curp' => v_curp($f['curp'] ?? '', $nacimiento, $entidad['clave'], $sexo, $ini),
            'expediente' => v_expediente($f['expediente'] ?? ''), 'tipo' => $tipo, 'id_depto' => $idDepto];
}

// Registra una persona y su relación laboral (personas + personal). Devuelve id_personal.
function crear_persona($pdo, $f) {
    $d = datos_persona($pdo, $f);
    $idPersona = consulta($pdo, "INSERT INTO dbo.personas (titulo_abrev, nombres, apellido_paterno, apellido_materno, rfc, curp, fecha_nacimiento, id_entidad_nacimiento, lugar_nacimiento, id_municipio_nacimiento, sexo, id_sexo)
            OUTPUT INSERTED.id_persona VALUES (?,?,?,?,?,?,?,?,?,?,?,?)",
            [$d['titulo'], $d['nombres'], $d['paterno'], $d['materno'], $d['rfc'], $d['curp'], $d['nacimiento'], $d['id_entidad'], $d['municipio'], $d['id_municipio'], $d['sexo'], $d['id_sexo']])->fetchColumn();
    $idPersonal = consulta($pdo, "INSERT INTO dbo.personal (id_persona, id_tipo_personal, id_departamento, numero_expediente)
            OUTPUT INSERTED.id_personal SELECT ?, t.id_tipo_personal, ?, ? FROM dbo.tipos_personal t WHERE t.nombre = ?",
            [$idPersona, $d['id_depto'], $d['expediente'], $d['tipo']])->fetchColumn();
    bitacora($pdo, 'ALTA', 'personas', $idPersona, $d['nombres'] . ' ' . $d['paterno']);
    return $idPersonal;
}

// Edita los datos de una persona ya registrada (mismas validaciones que al registrarla).
function editar_persona($pdo, $idPersonal, $f) {
    $actual = consulta($pdo, "SELECT pe.id_persona, t.nombre AS tipo FROM dbo.personal pe JOIN dbo.tipos_personal t ON t.id_tipo_personal = pe.id_tipo_personal WHERE pe.id_personal = ?", [$idPersonal])->fetch(PDO::FETCH_ASSOC);
    if (!$actual) throw new Exception('La persona no existe.');
    $d = datos_persona($pdo, $f);
    if ($d['tipo'] !== $actual['tipo'] && escalar($pdo, "SELECT COUNT(*) FROM dbo.asignaciones_plaza WHERE id_personal = ? AND estatus = 'VIGENTE'", [$idPersonal]))
        throw new Exception('No se puede cambiar el tipo de personal mientras tenga una plaza asignada.');
    consulta($pdo, "UPDATE dbo.personas SET titulo_abrev = ?, nombres = ?, apellido_paterno = ?, apellido_materno = ?, rfc = ?, curp = ?, fecha_nacimiento = ?, id_entidad_nacimiento = ?, lugar_nacimiento = ?, id_municipio_nacimiento = ?, sexo = ?, id_sexo = ? WHERE id_persona = ?",
        [$d['titulo'], $d['nombres'], $d['paterno'], $d['materno'], $d['rfc'], $d['curp'], $d['nacimiento'], $d['id_entidad'], $d['municipio'], $d['id_municipio'], $d['sexo'], $d['id_sexo'], $actual['id_persona']]);
    consulta($pdo, "UPDATE dbo.personal SET id_tipo_personal = (SELECT id_tipo_personal FROM dbo.tipos_personal WHERE nombre = ?), id_departamento = ?, numero_expediente = ? WHERE id_personal = ?",
        [$d['tipo'], $d['id_depto'], $d['expediente'], $idPersonal]);
    bitacora($pdo, 'EDICION', 'personas', $actual['id_persona'], $d['nombres'] . ' ' . $d['paterno']);
}

// Elimina un usuario con el procedimiento sp_eliminar_usuario. Devuelve false si tiene registros que impiden borrarlo.
function eliminar_usuario($pdo, $id) {
    try { consulta($pdo, "EXEC dbo.sp_eliminar_usuario ?", [$id]); return true; }
    catch (PDOException $e) {
        if (stripos($e->getMessage(), 'REFERENCE') !== false) return false;   // llave foránea: tiene historial obligatorio
        throw $e;
    }
}
// ¿Quedaría el sistema sin administradores activos si se quita a este usuario?
function es_ultimo_admin($pdo, $id) {
    $esAdmin = escalar($pdo, "SELECT COUNT(*) FROM dbo.usuario_roles ur JOIN dbo.roles r ON r.id_rol = ur.id_rol WHERE ur.id_usuario = ? AND r.nombre = N'Administrador del sistema'", [$id]);
    $otros = escalar($pdo, "SELECT COUNT(*) FROM dbo.usuario_roles ur JOIN dbo.roles r ON r.id_rol = ur.id_rol JOIN dbo.usuarios u ON u.id_usuario = ur.id_usuario
                            WHERE r.nombre = N'Administrador del sistema' AND u.estatus_cuenta = 'ACTIVA' AND u.id_usuario <> ?", [$id]);
    return $esAdmin && !$otros;
}

// ---------------------------------------------------------------------------------
// Plazas: dar de baja y eliminar (sirven para una sola plaza o para operaciones en masa)
// ---------------------------------------------------------------------------------

// Estado actual de una plaza ('Libre', 'Ocupada', 'Cancelada'...) o null si no existe.
function estado_plaza($pdo, $clave) {
    return escalar($pdo, "SELECT e.nombre FROM dbo.plazas p JOIN dbo.estados_plaza e ON e.id_estado_plaza = p.id_estado_plaza WHERE p.clave_presupuestal = ?", [$clave]) ?: null;
}

// Da de baja una plaza (libre u ocupada): si tiene titular se finaliza su asignación, la plaza queda como Cancelada y se registra el motivo.
function baja_plaza($pdo, $clave, $motivo) {
    $clave = strtoupper(trim($clave)); $motivo = trim($motivo);
    if ($motivo === '') throw new Exception('Indica el motivo de la baja.');
    $plaza = consulta($pdo, "SELECT p.id_plaza, e.nombre AS estado FROM dbo.plazas p JOIN dbo.estados_plaza e ON e.id_estado_plaza = p.id_estado_plaza WHERE p.clave_presupuestal = ?", [$clave])->fetch(PDO::FETCH_ASSOC);
    if (!$plaza) throw new Exception("La plaza $clave no existe.");
    if ($plaza['estado'] === 'Cancelada') throw new Exception("La plaza $clave ya está dada de baja.");
    try {
        $pdo->beginTransaction();
        $titulares = consulta($pdo, "SELECT id_personal FROM dbo.asignaciones_plaza WHERE id_plaza = ? AND estatus = 'VIGENTE'", [$plaza['id_plaza']])->fetchAll(PDO::FETCH_COLUMN);
        consulta($pdo, "UPDATE dbo.asignaciones_plaza SET estatus = 'FINALIZADA', motivo_fin = ?,
                        fecha_fin = CASE WHEN fecha_inicio > CAST(SYSDATETIME() AS DATE) THEN fecha_inicio ELSE CAST(SYSDATETIME() AS DATE) END
                        WHERE id_plaza = ? AND estatus = 'VIGENTE'", ['Baja de plaza: ' . $motivo, $plaza['id_plaza']]);
        foreach ($titulares as $persona)
            consulta($pdo, "UPDATE dbo.personal SET estatus_laboral = 'SIN_ASIGNAR' WHERE id_personal = ?
                            AND NOT EXISTS (SELECT 1 FROM dbo.asignaciones_plaza WHERE id_personal = ? AND estatus = 'VIGENTE')", [$persona, $persona]);
        consulta($pdo, "UPDATE dbo.plazas SET id_estado_plaza = (SELECT id_estado_plaza FROM dbo.estados_plaza WHERE nombre = N'Cancelada'),
                        actualizado_en = SYSDATETIME(), actualizado_por = ? WHERE id_plaza = ?", [$_SESSION['uid'], $plaza['id_plaza']]);
        consulta($pdo, "INSERT INTO dbo.plazas_historial (id_plaza, id_usuario, tipo_cambio, comentario) VALUES (?, ?, 'BAJA', ?)", [$plaza['id_plaza'], $_SESSION['uid'], $motivo]);
        bitacora($pdo, 'BAJA', 'plazas', $plaza['id_plaza'], $clave . ': ' . $motivo);
        $pdo->commit();
    } catch (Exception $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

// Restaura una plaza dada de baja: vuelve al inventario como Libre y se puede asignar de nuevo.
function restaurar_plaza($pdo, $clave) {
    $clave = strtoupper(trim($clave));
    $plaza = consulta($pdo, "SELECT p.id_plaza, e.nombre AS estado FROM dbo.plazas p JOIN dbo.estados_plaza e ON e.id_estado_plaza = p.id_estado_plaza WHERE p.clave_presupuestal = ?", [$clave])->fetch(PDO::FETCH_ASSOC);
    if (!$plaza) throw new Exception("La plaza $clave no existe.");
    if ($plaza['estado'] !== 'Cancelada') throw new Exception("La plaza $clave no está dada de baja.");
    try {
        $pdo->beginTransaction();
        consulta($pdo, "UPDATE dbo.plazas SET id_estado_plaza = (SELECT id_estado_plaza FROM dbo.estados_plaza WHERE nombre = N'Libre'),
                        actualizado_en = SYSDATETIME(), actualizado_por = ? WHERE id_plaza = ?", [$_SESSION['uid'], $plaza['id_plaza']]);
        consulta($pdo, "INSERT INTO dbo.plazas_historial (id_plaza, id_usuario, tipo_cambio, comentario) VALUES (?, ?, 'RESTAURACION', 'Plaza restaurada tras su baja')", [$plaza['id_plaza'], $_SESSION['uid']]);
        bitacora($pdo, 'RESTAURACION', 'plazas', $plaza['id_plaza'], $clave);
        $pdo->commit();
    } catch (Exception $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

// Elimina definitivamente una plaza que ya está dada de baja (borra también su historial).
function eliminar_plaza($pdo, $clave) {
    $clave = strtoupper(trim($clave));
    $id = escalar($pdo, "SELECT p.id_plaza FROM dbo.plazas p JOIN dbo.estados_plaza e ON e.id_estado_plaza = p.id_estado_plaza WHERE p.clave_presupuestal = ? AND e.nombre = N'Cancelada'", [$clave]);
    if (!$id) throw new Exception("La plaza $clave debe estar dada de baja antes de eliminarla.");
    try {
        $pdo->beginTransaction();
        $asig = "(SELECT id_asignacion FROM dbo.asignaciones_plaza WHERE id_plaza = ?)";
        consulta($pdo, "DELETE FROM dbo.horarios WHERE id_asignacion IN $asig", [$id]);
        consulta($pdo, "DELETE FROM dbo.licencias WHERE id_asignacion IN $asig", [$id]);
        consulta($pdo, "DELETE FROM dbo.compatibilidades_empleo WHERE id_asignacion IN $asig", [$id]);
        consulta($pdo, "DELETE FROM dbo.documentos_generados WHERE id_plaza = ? OR id_asignacion IN $asig", [$id, $id]);
        consulta($pdo, "DELETE FROM dbo.movimientos_plaza WHERE id_plaza_anterior = ? OR id_plaza_nueva = ? OR id_asignacion IN $asig", [$id, $id, $id]);
        consulta($pdo, "DELETE FROM dbo.dictamen_sfp_plazas WHERE id_plaza = ?", [$id]);
        consulta($pdo, "DELETE FROM dbo.asignaciones_plaza WHERE id_plaza = ?", [$id]);
        consulta($pdo, "DELETE FROM dbo.plazas_historial WHERE id_plaza = ?", [$id]);
        consulta($pdo, "DELETE FROM dbo.plazas WHERE id_plaza = ?", [$id]);
        bitacora($pdo, 'ELIMINACION', 'plazas', $id, $clave);
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if (stripos($e->getMessage(), 'REFERENCE') !== false) throw new Exception("La plaza $clave forma parte de una convocatoria y no puede eliminarse.");
        throw $e;
    }
}

// Aplica una operación a varias plazas. Cada plaza se procesa por separado: las que fallan se reportan y no detienen a las demás.
// $operacion: 'baja', 'eliminar' (solo las que ya están en baja) o 'baja_y_eliminar'.
function operacion_masiva_plazas($pdo, $claves, $operacion, $motivo) {
    $resultado = ['hechas' => 0, 'errores' => []];
    foreach ($claves as $clave) {
        try {
            $estado = estado_plaza($pdo, $clave);
            if (!$estado) throw new Exception("La plaza $clave no existe.");
            if ($operacion === 'restaurar') { restaurar_plaza($pdo, $clave); $resultado['hechas']++; continue; }
            if ($operacion !== 'eliminar' && $estado !== 'Cancelada') baja_plaza($pdo, $clave, $motivo);
            if ($operacion !== 'baja') eliminar_plaza($pdo, $clave);
            $resultado['hechas']++;
        } catch (Exception $e) { $resultado['errores'][] = mensaje_error($e); }
    }
    return $resultado;
}
