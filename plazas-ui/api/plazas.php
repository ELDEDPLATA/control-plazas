<?php
// Inventario de plazas: listar (GET), registrar, dar de baja, eliminar y operaciones en masa (POST).
require __DIR__ . '/db.php';
require __DIR__ . '/lib.php';
requiere();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requiere(['Recursos Humanos', 'Administrador del sistema']);
    $d = entrada();
    $accion = $d['accion'] ?? 'crear';
    $operaciones = ['baja', 'restaurar', 'eliminar', 'baja_y_eliminar'];
    try {
        // ---- Una plaza ----
        if ($accion === 'baja')     { baja_plaza($pdo, $d['clave'] ?? '', $d['motivo'] ?? ''); salida(['ok' => true]); }
        if ($accion === 'eliminar') { eliminar_plaza($pdo, $d['clave'] ?? ''); salida(['ok' => true]); }
        if ($accion === 'restaurar') { restaurar_plaza($pdo, $d['clave'] ?? ''); salida(['ok' => true]); }

        // ---- Varias plazas elegidas en la lista ----
        if ($accion === 'masiva') {
            $claves = array_values(array_unique(array_map('strtoupper', array_map('trim', $d['claves'] ?? []))));
            $op = $d['operacion'] ?? '';
            if (!$claves || count($claves) > 500) salida(['error' => 'Selecciona entre 1 y 500 plazas.'], 422);
            if (!in_array($op, $operaciones)) salida(['error' => 'Operación inválida.'], 422);
            if (!in_array($op, ['eliminar', 'restaurar']) && trim($d['motivo'] ?? '') === '') salida(['error' => 'Indica el motivo de la baja.'], 422);
            salida(operacion_masiva_plazas($pdo, $claves, $op, $d['motivo'] ?? ''));
        }

        // ---- Quitar N plazas LIBRES de un grupo (clave + horas + código) desde el inventario general ----
        if ($accion === 'baja_grupo') {
            $op = $d['operacion'] ?? 'baja';
            if (!in_array($op, ['baja', 'baja_y_eliminar'])) salida(['error' => 'Operación inválida.'], 422);
            if (trim($d['motivo'] ?? '') === '') salida(['error' => 'Indica el motivo de la baja.'], 422);
            $cantidad = max(1, min(500, (int)($d['cantidad'] ?? 0)));
            $claves = consulta($pdo, "SELECT TOP ($cantidad) p.clave_presupuestal FROM dbo.plazas p
                    JOIN dbo.categorias c ON c.id_categoria = p.id_categoria JOIN dbo.codigos_movimiento cm ON cm.id_codigo_movimiento = p.id_codigo_movimiento
                    JOIN dbo.estados_plaza e ON e.id_estado_plaza = p.id_estado_plaza
                    WHERE c.clave = ? AND p.horas = ? AND cm.codigo = ? AND e.nombre = N'Libre' AND p.activo = 1 ORDER BY p.id_plaza DESC",
                    [strtoupper($d['clave_categoria'] ?? ''), (int)($d['horas'] ?? 0), $d['codigo'] ?? ''])->fetchAll(PDO::FETCH_COLUMN);
            if (!$claves) salida(['error' => 'No hay plazas libres con esa clave, horas y código.'], 422);
            salida(operacion_masiva_plazas($pdo, $claves, $op, $d['motivo']));
        }

        // ---- Registrar plazas nuevas (la categoría sale del tabulador) ----
        $pdo->beginTransaction();
        $claves = crear_plazas($pdo, $d['categoria'] ?? '', (int)($d['horas'] ?? 0), (int)($d['cantidad'] ?? 1), $d['cod'] ?? '', $d['grupo_laboral'] ?? 'Docente');
        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        salida(['error' => mensaje_error($e)], 422);
    }
    consulta($pdo, "EXEC dbo.sp_notificar_plazas_libres");   // avisa a RH y Dirección de las plazas libres
    salida(['ok' => true, 'claves' => $claves], 201);
}

// ---- Listar inventario (con sueldo mensual del tabulador) ----
salida(consulta($pdo, "SELECT v.clave_presupuestal AS clave, v.grupo, v.horas, v.titular_actual AS titular, v.departamento AS depto,
        v.codigo_movimiento AS cod, v.estatus, s.sueldo_mensual_concepto_07 AS sueldo
        FROM dbo.vw_inventario_plazas v LEFT JOIN dbo.vw_sueldo_plaza s ON s.id_plaza = v.id_plaza
        ORDER BY v.id_plaza DESC")->fetchAll(PDO::FETCH_ASSOC));
