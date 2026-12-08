<?php
// Dictámenes SFP: listar, registrar y cambiar estatus.
require __DIR__ . '/db.php';
require __DIR__ . '/validar.php';
requiere(['Recursos Humanos', 'Administrador del sistema']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $d = entrada(); $a = $d['accion'] ?? '';
    if ($a === 'estatus') {
        $n = consulta($pdo, "UPDATE dbo.dictamenes_sfp SET id_estatus_dictamen_sfp = (SELECT id_estatus_dictamen_sfp FROM dbo.estatus_dictamen_sfp WHERE nombre = ?) WHERE id_dictamen_sfp = ?", [$d['estatus'] ?? '', (int)($d['id'] ?? 0)])->rowCount();
        if (!$n) salida(['error' => 'Dictamen o estatus inválido.'], 422);
        bitacora($pdo, 'ESTATUS_SFP', 'dictamenes_sfp', (int)$d['id'], $d['estatus']); salida(['ok' => true]);
    }
    // Validaciones: número alfanumérico (con guion o diagonal), folio alfanumérico y fecha que ya haya ocurrido
    $num = strtoupper(trim($d['numero'] ?? '')); $folio = strtoupper(trim($d['folio'] ?? ''));
    if (!preg_match('/^[A-Z0-9][A-Z0-9\/-]{2,29}$/', $num)) salida(['error' => 'Número de dictamen inválido (3 a 30 caracteres: letras, números, guion o diagonal).'], 422);
    if ($folio !== '' && !preg_match('/^[A-Z0-9-]{1,20}$/', $folio)) salida(['error' => 'Folio inválido (letras, números y guion, máximo 20).'], 422);
    try { $fecha = v_fecha($d['fecha'] ?? '', 'La fecha de emisión'); } catch (Exception $e) { salida(['error' => $e->getMessage()], 422); }
    if ($fecha > date('Y-m-d')) salida(['error' => 'La fecha de emisión no puede ser futura.'], 422);
    $minimo = (date('Y') - 1) . '-01-01';
    if ($fecha < $minimo) salida(['error' => "La fecha de emisión no puede ser anterior al $minimo."], 422);
    // Plazas afectadas: al menos una, que existan y que no estén dadas de baja
    $elegidas = array_values(array_unique(array_map('strtoupper', array_map('trim', $d['plazas'] ?? []))));
    if (!$elegidas) salida(['error' => 'Elige al menos una plaza afectada.'], 422);
    foreach ($elegidas as $c) {
        $estado = escalar($pdo, "SELECT e.nombre FROM dbo.plazas p JOIN dbo.estados_plaza e ON e.id_estado_plaza = p.id_estado_plaza WHERE p.clave_presupuestal = ?", [$c]);
        if (!$estado) salida(['error' => "La plaza $c no existe."], 422);
        if ($estado === 'Cancelada') salida(['error' => "La plaza $c está dada de baja y no puede incluirse en un dictamen."], 422);
    }
    if (escalar($pdo, "SELECT COUNT(*) FROM dbo.dictamenes_sfp WHERE numero_dictamen = ?", [$num])) salida(['error' => 'Ese número de dictamen ya está registrado.'], 409);
    try {
        $pdo->beginTransaction();
        $id = consulta($pdo, "INSERT INTO dbo.dictamenes_sfp (numero_dictamen, folio, fecha_emision, id_tipo_dictamen_sfp, id_estatus_dictamen_sfp, registrado_por)
            OUTPUT INSERTED.id_dictamen_sfp SELECT ?, ?, ?, t.id_tipo_dictamen_sfp, e.id_estatus_dictamen_sfp, ? FROM dbo.tipos_dictamen_sfp t, dbo.estatus_dictamen_sfp e WHERE t.nombre = ? AND e.nombre = ?",
            [$num, $folio ?: null, $fecha, $_SESSION['uid'], $d['tipo'] ?? '', $d['estatus'] ?? ''])->fetchColumn();
        if (!$id) { $pdo->rollBack(); salida(['error' => 'Tipo o estatus inválido.'], 422); }
        foreach ($elegidas as $c)
            consulta($pdo, "INSERT INTO dbo.dictamen_sfp_plazas (id_dictamen_sfp, id_plaza) SELECT ?, id_plaza FROM dbo.plazas WHERE clave_presupuestal = ?", [$id, $c]);
        bitacora($pdo, 'ALTA', 'dictamenes_sfp', $id, $num);
        $pdo->commit(); salida(['ok' => true], 201);
    } catch (Exception $e) { if ($pdo->inTransaction()) $pdo->rollBack(); salida(['error' => 'No se pudo guardar: ' . $e->getMessage()], 500); }
}
salida(['tipos' => consulta($pdo, "SELECT nombre FROM dbo.tipos_dictamen_sfp ORDER BY id_tipo_dictamen_sfp")->fetchAll(PDO::FETCH_COLUMN),
  'estatus' => consulta($pdo, "SELECT nombre FROM dbo.estatus_dictamen_sfp ORDER BY id_estatus_dictamen_sfp")->fetchAll(PDO::FETCH_COLUMN),
  'dictamenes' => consulta($pdo, "SELECT d.id_dictamen_sfp AS id, d.numero_dictamen AS numero, COALESCE(d.folio, N'') AS folio, CONVERT(VARCHAR(10), d.fecha_emision, 103) AS fecha, t.nombre AS tipo, e.nombre AS estatus,
      (SELECT COUNT(*) FROM dbo.dictamen_sfp_plazas x WHERE x.id_dictamen_sfp = d.id_dictamen_sfp) AS plazas_n,
      COALESCE(STUFF((SELECT ', ' + p.clave_presupuestal FROM dbo.dictamen_sfp_plazas x JOIN dbo.plazas p ON p.id_plaza = x.id_plaza WHERE x.id_dictamen_sfp = d.id_dictamen_sfp FOR XML PATH(''), TYPE).value('.', 'NVARCHAR(MAX)'), 1, 2, ''), N'') AS plazas
      FROM dbo.dictamenes_sfp d JOIN dbo.tipos_dictamen_sfp t ON t.id_tipo_dictamen_sfp = d.id_tipo_dictamen_sfp JOIN dbo.estatus_dictamen_sfp e ON e.id_estatus_dictamen_sfp = d.id_estatus_dictamen_sfp
      ORDER BY d.fecha_emision DESC")->fetchAll(PDO::FETCH_ASSOC)]);
