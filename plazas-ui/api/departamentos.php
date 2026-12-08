<?php
// Departamentos: solo el administrador del sistema los consulta, agrega, edita y elimina (desde Ajustes).
require __DIR__ . '/db.php';
require __DIR__ . '/lib.php';
requiere(['Administrador del sistema']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $d = entrada();
    $accion = $d['accion'] ?? '';
    try {
        if ($accion === 'eliminar') {
            $id = (int)($d['id'] ?? 0);
            $nombreDep = escalar($pdo, "SELECT nombre FROM dbo.departamentos WHERE id_departamento = ?", [$id]);
            if (!$nombreDep) throw new Exception('El departamento no existe.');
            $personal = (int)escalar($pdo, "SELECT COUNT(*) FROM dbo.personal WHERE id_departamento = ?", [$id]);
            $plazas = (int)escalar($pdo, "SELECT COUNT(*) FROM dbo.plazas WHERE id_departamento = ?", [$id]);
            if ($personal || $plazas) throw new Exception("No se puede eliminar «$nombreDep»: tiene $personal persona(s) y $plazas plaza(s) asociadas. Desactívalo en lugar de eliminarlo.");
            try { consulta($pdo, "DELETE FROM dbo.departamentos WHERE id_departamento = ?", [$id]); }
            catch (PDOException $e) {
                if (stripos($e->getMessage(), 'REFERENCE') !== false) throw new Exception("«$nombreDep» está en uso en el sistema y no se puede eliminar. Desactívalo en su lugar.");
                throw $e;
            }
            bitacora($pdo, 'ELIMINACION', 'departamentos', $id, $nombreDep);
            salida(['ok' => true]);
        }
        $nombre = v_lugar($d['nombre'] ?? '', 'El nombre del departamento');
        $tipo = $d['tipo'] ?? '';
        if (!$nombre) throw new Exception('Escribe el nombre del departamento.');
        if (!in_array($tipo, ['ACADEMICO', 'ADMINISTRATIVO'])) throw new Exception('Elige el tipo de departamento (académico o administrativo).');
        $id = (int)($d['id'] ?? 0);
        if (escalar($pdo, "SELECT COUNT(*) FROM dbo.departamentos WHERE nombre = ? AND id_departamento <> ?", [$nombre, $id])) throw new Exception('Ya existe un departamento con ese nombre.');
        if ($accion === 'crear') {
            $nuevo = consulta($pdo, "INSERT INTO dbo.departamentos (nombre, tipo) OUTPUT INSERTED.id_departamento VALUES (?, ?)", [$nombre, $tipo])->fetchColumn();
            bitacora($pdo, 'ALTA', 'departamentos', $nuevo, $nombre);
            salida(['ok' => true], 201);
        }
        if ($accion === 'editar') {
            $activo = !empty($d['activo']) ? 1 : 0;
            if (!$activo && escalar($pdo, "SELECT COUNT(*) FROM dbo.personal WHERE id_departamento = ? AND activo = 1", [$id]))
                throw new Exception('No se puede desactivar: tiene personal activo asignado.');
            consulta($pdo, "UPDATE dbo.departamentos SET nombre = ?, tipo = ?, activo = ? WHERE id_departamento = ?", [$nombre, $tipo, $activo, $id]);
            bitacora($pdo, 'EDICION', 'departamentos', $id, $nombre);
            salida(['ok' => true]);
        }
        salida(['error' => 'Acción desconocida.'], 422);
    } catch (Exception $e) { salida(['error' => mensaje_error($e)], 422); }
}
salida(consulta($pdo, "SELECT d.id_departamento AS id, d.nombre, d.tipo, d.activo,
        (SELECT COUNT(*) FROM dbo.personal p WHERE p.id_departamento = d.id_departamento AND p.activo = 1) AS personal
        FROM dbo.departamentos d ORDER BY d.nombre")->fetchAll(PDO::FETCH_ASSOC));
