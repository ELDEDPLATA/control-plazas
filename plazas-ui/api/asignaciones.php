<?php
// Asigna una plaza libre a una persona (usa el procedimiento sp_asignar_plaza).
require __DIR__ . '/db.php';
require __DIR__ . '/validar.php';
requiere(['Recursos Humanos', 'Administrador del sistema']);
$d = entrada();
try {
    // Validaciones antes de llamar al procedimiento
    if ((int)($d['id_personal'] ?? 0) < 1) salida(['error' => 'Selecciona a la persona.'], 422);
    $inicio = v_fecha($d['fecha_inicio'] ?? '', 'La fecha de inicio');
    $fin = ($d['fecha_fin'] ?? '') !== '' ? v_fecha($d['fecha_fin'], 'La fecha de fin') : null;
    if (($d['tipo'] ?? '') === 'TEMPORAL' && !$fin) salida(['error' => 'La asignación temporal requiere fecha de fin.'], 422);
    if ($fin && $fin < $inicio) salida(['error' => 'La fecha de fin no puede ser anterior a la de inicio.'], 422);
    if ($inicio < date('Y-m-d')) salida(['error' => 'La fecha de inicio no puede ser una fecha pasada.'], 422);
    if ($inicio > date('Y-m-d', strtotime('+2 years'))) salida(['error' => 'La fecha de inicio no puede ser mayor a 2 años a partir de hoy.'], 422);
    if ($fin && $fin > date('Y-m-d', strtotime('+7 years'))) salida(['error' => 'La fecha de fin es demasiado lejana (máximo 7 años a partir de hoy).'], 422);
    $s = $pdo->prepare("EXEC dbo.sp_asignar_plaza @clave_categoria = ?, @horas = ?, @codigo = ?, @id_personal = ?, @tipo = ?, @fecha_inicio = ?, @fecha_fin = ?, @id_usuario = ?");
    $s->execute([$d['clave_categoria'] ?? '', (int)($d['horas'] ?? 0), $d['cod'] ?? '', (int)($d['id_personal'] ?? 0), $d['tipo'] ?? '', $inicio, $fin, $_SESSION['uid']]);
    $r = $s->fetch(PDO::FETCH_ASSOC);
    salida(['ok' => true, 'clave' => $r['clave_presupuestal'] ?? ''], 201);
} catch (PDOException $e) {
    $m = $e->getMessage();
    if (preg_match('/\[SQL Server\](.*)$/s', $m, $x)) $m = trim($x[1]);
    salida(['error' => $m], 422);
}
