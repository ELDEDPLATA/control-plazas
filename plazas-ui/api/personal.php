<?php
// Personal (docentes y administrativos): listar, ver, registrar, editar, dar de baja y eliminar.
// Solo el administrador del sistema y Recursos Humanos.
require __DIR__ . '/db.php';
require __DIR__ . '/lib.php';
requiere(['Recursos Humanos', 'Administrador del sistema']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $d = entrada();
    $accion = $d['accion'] ?? 'crear';
    $id = (int)($d['id'] ?? 0);
    try {
        if ($accion === 'crear' || $accion === 'editar') {
            $pdo->beginTransaction();
            if ($accion === 'crear') { $id = crear_persona($pdo, $d); } else { editar_persona($pdo, $id, $d); }
            $pdo->commit();
            salida(['ok' => true, 'id_personal' => $id], $accion === 'crear' ? 201 : 200);
        }

        if ($accion === 'baja') {                           // la persona deja de estar activa y libera sus plazas
            $motivo = trim($d['motivo'] ?? '');
            if ($motivo === '') salida(['error' => 'Indica el motivo de la baja.'], 422);
            $pdo->beginTransaction();
            $plazas = consulta($pdo, "SELECT id_plaza FROM dbo.asignaciones_plaza WHERE id_personal = ? AND estatus = 'VIGENTE'", [$id])->fetchAll(PDO::FETCH_COLUMN);
            consulta($pdo, "UPDATE dbo.asignaciones_plaza SET estatus = 'FINALIZADA', motivo_fin = ?,
                            fecha_fin = CASE WHEN fecha_inicio > CAST(SYSDATETIME() AS DATE) THEN fecha_inicio ELSE CAST(SYSDATETIME() AS DATE) END
                            WHERE id_personal = ? AND estatus = 'VIGENTE'", ['Baja del personal: ' . $motivo, $id]);
            foreach ($plazas as $p) {
                consulta($pdo, "UPDATE dbo.plazas SET id_estado_plaza = (SELECT id_estado_plaza FROM dbo.estados_plaza WHERE nombre = N'Libre'), actualizado_en = SYSDATETIME(), actualizado_por = ?
                                WHERE id_plaza = ? AND id_estado_plaza <> (SELECT id_estado_plaza FROM dbo.estados_plaza WHERE nombre = N'Cancelada')", [$_SESSION['uid'], $p]);
                consulta($pdo, "INSERT INTO dbo.plazas_historial (id_plaza, id_usuario, tipo_cambio, comentario) VALUES (?, ?, 'LIBERACION', ?)", [$p, $_SESSION['uid'], 'Baja del titular: ' . $motivo]);
            }
            consulta($pdo, "UPDATE dbo.personal SET activo = 0, estatus_laboral = 'BAJA' WHERE id_personal = ?", [$id]);
            bitacora($pdo, 'BAJA', 'personal', $id, $motivo);
            $pdo->commit();
            if ($plazas) consulta($pdo, "EXEC dbo.sp_notificar_plazas_libres");
            salida(['ok' => true]);
        }

        if ($accion === 'eliminar') {                       // borrado definitivo: solo de personal dado de baja
            $p = consulta($pdo, "SELECT id_persona, activo FROM dbo.personal WHERE id_personal = ?", [$id])->fetch(PDO::FETCH_ASSOC);
            if (!$p) salida(['error' => 'La persona no existe.'], 404);
            if ($p['activo']) salida(['error' => 'Primero da de baja a la persona; después podrás eliminarla.'], 422);
            try {
                $pdo->beginTransaction();
                consulta($pdo, "UPDATE dbo.usuarios SET id_persona = NULL WHERE id_persona = ?", [$p['id_persona']]);
                consulta($pdo, "DELETE FROM dbo.escolaridad WHERE id_persona = ?", [$p['id_persona']]);
                consulta($pdo, "DELETE FROM dbo.personal WHERE id_personal = ?", [$id]);
                consulta($pdo, "DELETE FROM dbo.personas WHERE id_persona = ?", [$p['id_persona']]);
                bitacora($pdo, 'ELIMINACION', 'personal', $id);
                $pdo->commit();
                salida(['ok' => true]);
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                if (stripos($e->getMessage(), 'REFERENCE') !== false) salida(['error' => 'Esta persona tiene historial de asignaciones, licencias o postulaciones y no puede eliminarse; permanece como baja.'], 409);
                throw $e;
            }
        }
        salida(['error' => 'Acción desconocida.'], 422);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        salida(['error' => mensaje_error($e)], 422);
    }
}

// ---- Un registro completo (para editar) ----
if (isset($_GET['id'])) {
    $r = consulta($pdo, "SELECT per.titulo_abrev AS titulo, per.nombres, per.apellido_paterno AS paterno, per.apellido_materno AS materno, per.sexo, per.id_sexo,
            CONVERT(VARCHAR(10), per.fecha_nacimiento, 23) AS nacimiento, per.id_entidad_nacimiento AS id_entidad, per.lugar_nacimiento AS municipio, per.id_municipio_nacimiento AS id_municipio,
            per.rfc, per.curp, t.nombre AS tipo, pe.id_departamento, pe.numero_expediente AS expediente
            FROM dbo.personal pe JOIN dbo.personas per ON per.id_persona = pe.id_persona JOIN dbo.tipos_personal t ON t.id_tipo_personal = pe.id_tipo_personal
            WHERE pe.id_personal = ?", [(int)$_GET['id']])->fetch(PDO::FETCH_ASSOC);
    if (!$r) salida(['error' => 'La persona no existe.'], 404);
    salida($r);
}

// ---- Listado: personal activo, o las bajas con ?bajas=1 ----
salida(consulta($pdo, "SELECT pe.id_personal AS id,
        LTRIM(RTRIM(CONCAT(per.titulo_abrev, N' ', per.nombres, N' ', per.apellido_paterno, N' ', per.apellido_materno))) AS nombre,
        COALESCE(pe.numero_expediente, N'') AS expediente, COALESCE(per.rfc, N'') AS rfc, COALESCE(per.curp, N'') AS curp, COALESCE(d.nombre, N'') AS depto,
        COALESCE(pl.clave_presupuestal, N'Sin asignar') AS plaza, COALESCE(c.descripcion, N'') AS puesto, pe.estatus_laboral AS estatus
        FROM dbo.personal pe JOIN dbo.personas per ON per.id_persona = pe.id_persona
        LEFT JOIN dbo.departamentos d ON d.id_departamento = pe.id_departamento
        LEFT JOIN dbo.asignaciones_plaza ap ON ap.id_personal = pe.id_personal AND ap.estatus = 'VIGENTE'
        LEFT JOIN dbo.plazas pl ON pl.id_plaza = ap.id_plaza LEFT JOIN dbo.categorias c ON c.id_categoria = pl.id_categoria
        WHERE pe.activo = ? ORDER BY pe.id_personal DESC", [isset($_GET['bajas']) ? 0 : 1])->fetchAll(PDO::FETCH_ASSOC));
