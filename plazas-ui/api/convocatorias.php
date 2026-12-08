<?php
// Convocatorias: una convocatoria = UNA plaza. Se elige el tipo de plaza del catálogo (clave + horas + código) y cuántas convocatorias se quieren.
// Flujo: Borrador -> En autorización -> Autorizada -> Publicada (se calculan las fechas) -> Cerrada. Se puede cancelar antes de cerrar.
require __DIR__ . '/db.php';
require __DIR__ . '/validar.php';
require __DIR__ . '/lib.php';
requiere();

const RH = 'Recursos Humanos', ADMIN = 'Administrador del sistema';
$roles    = $_SESSION['roles'];
$gestiona = (bool)array_intersect([RH, ADMIN], $roles);           // crea, edita, publica, cierra y elimina
$ve_todo  = (bool)array_intersect([RH, ADMIN], $roles);  // los demás roles solo ven convocatorias publicadas
$solo_publicas = $ve_todo ? '' : " AND e.nombre IN (N'Publicada', N'En dictaminación', N'Cerrada')";

// Estados a los que se puede pasar desde cada estado, y quién puede hacerlo
$transiciones = [
    'Borrador'         => ['En autorización' => [RH, ADMIN], 'Cancelada' => [RH, ADMIN]],
    'En autorización'  => ['Autorizada' => [ADMIN], 'Borrador' => [RH, ADMIN], 'Cancelada' => [RH, ADMIN]],
    'Autorizada'       => ['Publicada' => [RH, ADMIN], 'Cancelada' => [RH, ADMIN]],
    'Publicada'        => ['Cerrada' => [RH, ADMIN], 'Cancelada' => [RH, ADMIN]],
    'Cancelada'        => ['Borrador' => [RH, ADMIN]],                  // restaurar una convocatoria dada de baja
];

// Regresa las plazas de la convocatoria al inventario (quedan Libres otra vez)
function liberar_plazas($pdo, $idConvocatoria) {
    consulta($pdo, "UPDATE dbo.plazas SET id_estado_plaza = (SELECT id_estado_plaza FROM dbo.estados_plaza WHERE nombre = N'Libre'), actualizado_en = SYSDATETIME()
                    WHERE id_plaza IN (SELECT id_plaza FROM dbo.convocatoria_plazas WHERE id_convocatoria = ?)
                      AND id_estado_plaza = (SELECT id_estado_plaza FROM dbo.estados_plaza WHERE nombre = N'En convocatoria')", [$idConvocatoria]);
}

// Vuelve a apartar las plazas de una convocatoria restaurada; solo si siguen Libres
function apartar_plazas($pdo, $idConvocatoria) {
    $mal = consulta($pdo, "SELECT pl.clave_presupuestal, e.nombre AS estado FROM dbo.convocatoria_plazas cp JOIN dbo.plazas pl ON pl.id_plaza = cp.id_plaza
            JOIN dbo.estados_plaza e ON e.id_estado_plaza = pl.id_estado_plaza WHERE cp.id_convocatoria = ? AND e.nombre <> N'Libre'", [$idConvocatoria])->fetchAll(PDO::FETCH_ASSOC);
    if ($mal) throw new Exception('No se puede restaurar: la plaza ' . $mal[0]['clave_presupuestal'] . ' ya no está libre (' . $mal[0]['estado'] . ').');
    consulta($pdo, "UPDATE dbo.plazas SET id_estado_plaza = (SELECT id_estado_plaza FROM dbo.estados_plaza WHERE nombre = N'En convocatoria'), actualizado_en = SYSDATETIME()
                    WHERE id_plaza IN (SELECT id_plaza FROM dbo.convocatoria_plazas WHERE id_convocatoria = ?)", [$idConvocatoria]);
}

function poner_estado_convocatoria($pdo, $id, $estado) {
    consulta($pdo, "UPDATE dbo.convocatorias SET id_estado_convocatoria = (SELECT id_estado_convocatoria FROM dbo.estados_convocatoria WHERE nombre = ?) WHERE id_convocatoria = ?", [$estado, $id]);
}

// Da de baja (cancela) una convocatoria: sus plazas vuelven al inventario como Libres
function cancelar_convocatoria($pdo, $id, $folio, $estadoActual) {
    liberar_plazas($pdo, $id);
    poner_estado_convocatoria($pdo, $id, 'Cancelada');
    bitacora($pdo, 'ESTADO_CONVOCATORIA', 'convocatorias', $id, "$folio: $estadoActual -> Cancelada");
}

// Restaura una convocatoria cancelada: vuelve a Borrador (sin fechas ni autorización) y su plaza se aparta de nuevo
function restaurar_convocatoria($pdo, $id, $folio) {
    apartar_plazas($pdo, $id);                       // si la plaza ya no está libre, se detiene aquí con un mensaje claro
    consulta($pdo, "DELETE FROM dbo.convocatoria_periodos WHERE id_convocatoria = ? AND calculado = 1", [$id]);
    consulta($pdo, "UPDATE dbo.convocatorias SET fecha_publicacion = NULL, fecha_emision = NULL, autorizada_por = NULL, autorizada_en = NULL WHERE id_convocatoria = ?", [$id]);
    poner_estado_convocatoria($pdo, $id, 'Borrador');
    bitacora($pdo, 'ESTADO_CONVOCATORIA', 'convocatorias', $id, "$folio: Cancelada -> Borrador (restaurada)");
}

// Elimina definitivamente una convocatoria (Borrador, Cancelada o Cerrada)
function eliminar_convocatoria($pdo, $id, $folio, $estadoActual) {
    if (!in_array($estadoActual, ['Borrador', 'Cancelada', 'Cerrada'])) throw new Exception("$folio: para eliminarla, primero cancélala o ciérrala.");
    $propia = !$pdo->inTransaction();
    if ($propia) $pdo->beginTransaction();
    try {
        liberar_plazas($pdo, $id);
        consulta($pdo, "DELETE FROM dbo.convocatorias WHERE id_convocatoria = ?", [$id]);   // sus plazas y fechas se borran en cascada
        bitacora($pdo, 'ELIMINACION', 'convocatorias', $id, $folio);
        if ($propia) $pdo->commit();
    } catch (Exception $e) { if ($propia && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

// Datos mínimos para lanzar una convocatoria. Devuelve la lista de lo que falta.
function faltantes($pdo, $id) {
    // El salario sale del tabulador vigente: se vuelve a leer por si el tabulador se actualizó después de crear la convocatoria
    consulta($pdo, "UPDATE cp SET salario_mensual_publicado = s.sueldo_mensual_concepto_07 FROM dbo.convocatoria_plazas cp JOIN dbo.vw_sueldo_plaza s ON s.id_plaza = cp.id_plaza WHERE cp.id_convocatoria = ?", [$id]);
    $c = consulta($pdo, "SELECT c.lugar, m.nombre AS modalidad, t.nombre AS tipo, COALESCE((SELECT valor FROM dbo.configuracion WHERE clave = 'institucion'), N'') AS institucion
            FROM dbo.convocatorias c JOIN dbo.modalidades_convocatoria m ON m.id_modalidad = c.id_modalidad JOIN dbo.tipos_personal t ON t.id_tipo_personal = c.id_tipo_personal WHERE c.id_convocatoria = ?", [$id])->fetch(PDO::FETCH_ASSOC);
    $p = consulta($pdo, "SELECT TOP 1 id_area_conocimiento, horario_labores, periodo_contratacion_meses, perfil_profesional, salario_mensual_publicado FROM dbo.convocatoria_plazas WHERE id_convocatoria = ?", [$id])->fetch(PDO::FETCH_ASSOC);
    $f = [];
    if (trim($c['institucion']) === '') $f[] = 'nombre del Instituto (Ajustes)';
    if (!$c['lugar']) $f[] = 'lugar de la convocatoria';
    if (!$p) return array_merge($f, ['plaza convocada']);
    if ($p['salario_mensual_publicado'] === null) $f[] = 'salario de la plaza en el tabulador (concepto 07)';
    if ($c['modalidad'] === 'Abierta') {                       // la convocatoria abierta pide además estos datos
        if ($c['tipo'] === 'Docente' && !$p['id_area_conocimiento']) $f[] = 'área de conocimiento';
        if (!$p['horario_labores']) $f[] = 'horario de labores';
        if (!$p['periodo_contratacion_meses']) $f[] = 'periodo de contratación';
        if (!$p['perfil_profesional']) $f[] = 'perfil profesional';
    }
    return $f;
}

// Valida y devuelve los datos editables de una convocatoria. El lugar sale del catálogo: estado + municipio (si el estado ya tiene municipios cargados).
function datos_convocatoria($pdo, $d) {
    $idEntidad = (int)($d['id_entidad'] ?? 0);
    $entidad = consulta($pdo, "SELECT nombre FROM dbo.entidades_federativas WHERE id_entidad = ?", [$idEntidad])->fetchColumn();
    if (!$entidad) throw new Exception('Elige el estado del lugar de la convocatoria.');
    $idMunicipio = null; $lugar = $entidad;
    if (escalar($pdo, "SELECT COUNT(*) FROM dbo.municipios WHERE id_entidad = ?", [$idEntidad])) {
        $idMunicipio = (int)($d['id_municipio'] ?? 0);
        $municipio = consulta($pdo, "SELECT nombre FROM dbo.municipios WHERE id_municipio = ? AND id_entidad = ?", [$idMunicipio, $idEntidad])->fetchColumn();
        if (!$municipio) throw new Exception('Elige el municipio del lugar de la convocatoria.');
        $lugar = "$municipio, $entidad";
    }
    $horario = trim($d['horario'] ?? ''); $perfil = trim($d['perfil'] ?? '');
    $meses = (int)(($d['meses'] ?? '') ?: 6); $idArea = (int)($d['id_area'] ?? 0) ?: null;
    if (mb_strlen($horario) > 120 || mb_strlen($perfil) > 1000) throw new Exception('Algún texto excede el largo permitido (horario 120, perfil 1000).');
    if ($meses < 1 || $meses > 12) throw new Exception('El periodo de contratación debe ser de 1 a 12 meses.');
    if ($idArea && !escalar($pdo, "SELECT COUNT(*) FROM dbo.areas_conocimiento WHERE id_area_conocimiento = ?", [$idArea])) throw new Exception('Área de conocimiento inválida.');
    return [$lugar, $horario ?: null, $perfil ?: null, $meses, $idArea, $idEntidad, $idMunicipio];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $d = entrada();
    $accion = $d['accion'] ?? '';
    try {
        // ---------- Crear: una convocatoria por cada plaza (se aparta la plaza) ----------
        if ($accion === 'crear') {
            if (!$gestiona) salida(['error' => 'Tu rol no puede crear convocatorias.'], 403);
            $idModalidad = escalar($pdo, "SELECT id_modalidad FROM dbo.modalidades_convocatoria WHERE nombre = ?", [$d['modalidad'] ?? '']);
            $idTipo = escalar($pdo, "SELECT id_tipo_personal FROM dbo.tipos_personal WHERE nombre = ?", [$d['tipo'] ?? '']);
            if (!$idModalidad || !$idTipo) salida(['error' => 'Elige la modalidad (Abierta o Cerrada) y el tipo de personal.'], 422);
            [$lugar, $horario, $perfil, $meses, $idArea, $idEntidad, $idMunicipio] = datos_convocatoria($pdo, $d);
            $cantidad = max(1, min(50, (int)($d['cantidad'] ?? 1)));
            $areas = array_map('intval', $d['areas'] ?? []);              // un área por convocatoria cuando se crean varias
            $plazas = consulta($pdo, "SELECT TOP ($cantidad) p.id_plaza, p.clave_presupuestal, s.sueldo_mensual_concepto_07 AS sueldo FROM dbo.plazas p
                    JOIN dbo.categorias c ON c.id_categoria = p.id_categoria JOIN dbo.codigos_movimiento cm ON cm.id_codigo_movimiento = p.id_codigo_movimiento
                    JOIN dbo.estados_plaza e ON e.id_estado_plaza = p.id_estado_plaza LEFT JOIN dbo.vw_sueldo_plaza s ON s.id_plaza = p.id_plaza
                    WHERE c.clave = ? AND p.horas = ? AND cm.codigo = ? AND e.nombre = N'Libre' AND p.activo = 1 AND c.id_tipo_personal = ? ORDER BY p.id_plaza",
                    [strtoupper($d['clave_categoria'] ?? ''), (int)($d['horas'] ?? 0), $d['codigo'] ?? '', $idTipo])->fetchAll(PDO::FETCH_ASSOC);
            if (!$plazas) throw new Exception('No hay plazas libres de ese tipo. Elige otro tipo de plaza del catálogo.');
            if (count($plazas) < $cantidad) throw new Exception('Solo hay ' . count($plazas) . ' plaza(s) libre(s) de ese tipo.');

            $pdo->beginTransaction();
            $anio = (int)date('Y'); $creadas = [];
            foreach ($plazas as $k => $p) {
                // El área de conocimiento solo existe en personal docente; cada convocatoria puede llevar la suya
                $idAreaPlaza = ($d['tipo'] ?? '') === 'No Docente' ? null : (($areas[$k] ?? 0) ?: $idArea);
                if ($idAreaPlaza && !escalar($pdo, "SELECT COUNT(*) FROM dbo.areas_conocimiento WHERE id_area_conocimiento = ?", [$idAreaPlaza])) throw new Exception('Área de conocimiento inválida.');
                $numero = (int)escalar($pdo, "SELECT COALESCE(MAX(TRY_CAST(LEFT(folio, CHARINDEX('/', folio) - 1) AS INT)), 0) + 1 FROM dbo.convocatorias WHERE anio = ?", [$anio]);
                $folio = sprintf('%02d/%d', $numero, $anio);                    // ej. 03/2026
                $id = consulta($pdo, "INSERT INTO dbo.convocatorias (folio, anio, id_modalidad, id_tipo_personal, id_estado_convocatoria, lugar, id_entidad, id_municipio, creada_por)
                        OUTPUT INSERTED.id_convocatoria VALUES (?, ?, ?, ?, (SELECT id_estado_convocatoria FROM dbo.estados_convocatoria WHERE nombre = N'Borrador'), ?, ?, ?, ?)",
                        [$folio, $anio, $idModalidad, $idTipo, $lugar, $idEntidad, $idMunicipio, $_SESSION['uid']])->fetchColumn();
                consulta($pdo, "INSERT INTO dbo.convocatoria_plazas (id_convocatoria, id_plaza, id_area_conocimiento, horario_labores, periodo_contratacion_meses, perfil_profesional, salario_mensual_publicado)
                        VALUES (?,?,?,?,?,?,?)", [$id, $p['id_plaza'], $idAreaPlaza, $horario, $meses, $perfil, $p['sueldo']]);
                consulta($pdo, "UPDATE dbo.plazas SET id_estado_plaza = (SELECT id_estado_plaza FROM dbo.estados_plaza WHERE nombre = N'En convocatoria'), actualizado_en = SYSDATETIME(), actualizado_por = ? WHERE id_plaza = ?", [$_SESSION['uid'], $p['id_plaza']]);
                consulta($pdo, "INSERT INTO dbo.plazas_historial (id_plaza, id_usuario, tipo_cambio, comentario) VALUES (?, ?, 'CONVOCATORIA', ?)", [$p['id_plaza'], $_SESSION['uid'], "Incluida en la convocatoria $folio"]);
                bitacora($pdo, 'ALTA', 'convocatorias', $id, $folio . ': ' . $p['clave_presupuestal']);
                $creadas[] = ['id' => $id, 'folio' => $folio];
            }
            $pdo->commit();
            salida(['ok' => true, 'creadas' => $creadas], 201);
        }

        // ---------- Varias a la vez: cancelar (dar de baja), restaurar o eliminar ----------
        if ($accion === 'masiva') {
            if (!$gestiona) salida(['error' => 'Tu rol no puede modificar convocatorias.'], 403);
            $op = $d['operacion'] ?? '';
            if (!in_array($op, ['cancelar', 'restaurar', 'eliminar'])) salida(['error' => 'Operación inválida.'], 422);
            $ids = array_values(array_unique(array_filter(array_map('intval', $d['ids'] ?? []))));
            if (!$ids) salida(['error' => 'Selecciona al menos una convocatoria.'], 422);
            if (count($ids) > 200) salida(['error' => 'Máximo 200 convocatorias por operación.'], 422);
            $hechas = 0; $fallas = [];
            foreach ($ids as $idc) {
                $f = consulta($pdo, "SELECT c.folio, e.nombre AS estado FROM dbo.convocatorias c JOIN dbo.estados_convocatoria e ON e.id_estado_convocatoria = c.id_estado_convocatoria WHERE c.id_convocatoria = ?", [$idc])->fetch(PDO::FETCH_ASSOC);
                try {
                    if (!$f) throw new Exception("La convocatoria $idc no existe.");
                    if ($op === 'cancelar') {
                        if (!isset($transiciones[$f['estado']]['Cancelada'])) throw new Exception("{$f['folio']}: no se puede dar de baja en estado «{$f['estado']}».");
                        cancelar_convocatoria($pdo, $idc, $f['folio'], $f['estado']);
                    } elseif ($op === 'restaurar') {
                        if ($f['estado'] !== 'Cancelada') throw new Exception("{$f['folio']}: solo se restauran convocatorias dadas de baja (está en «{$f['estado']}»).");
                        restaurar_convocatoria($pdo, $idc, $f['folio']);
                    } else {
                        eliminar_convocatoria($pdo, $idc, $f['folio'], $f['estado']);
                    }
                    $hechas++;
                } catch (Exception $e) { $fallas[] = ($f['folio'] ?? "#$idc") . ': ' . ltrim(preg_replace('/^' . preg_quote($f['folio'] ?? '', '/') . ':\\s*/', '', mensaje_error($e))); }
            }
            salida(['ok' => true, 'hechas' => $hechas, 'errores' => $fallas]);
        }

        $id = (int)($d['id'] ?? 0);
        $c = consulta($pdo, "SELECT c.id_convocatoria, c.folio, e.nombre AS estado FROM dbo.convocatorias c JOIN dbo.estados_convocatoria e ON e.id_estado_convocatoria = c.id_estado_convocatoria WHERE c.id_convocatoria = ?", [$id])->fetch(PDO::FETCH_ASSOC);
        if (!$c) salida(['error' => 'La convocatoria no existe.'], 404);

        // ---------- Editar los datos (solo en Borrador) ----------
        if ($accion === 'editar') {
            if (!$gestiona) salida(['error' => 'Tu rol no puede editar convocatorias.'], 403);
            if ($c['estado'] !== 'Borrador') salida(['error' => 'Solo se puede editar una convocatoria en Borrador. Regrésala a borrador para modificarla.'], 422);
            [$lugar, $horario, $perfil, $meses, $idArea, $idEntidad, $idMunicipio] = datos_convocatoria($pdo, $d);
            if (escalar($pdo, "SELECT t.nombre FROM dbo.convocatorias c JOIN dbo.tipos_personal t ON t.id_tipo_personal = c.id_tipo_personal WHERE c.id_convocatoria = ?", [$id]) === 'No Docente') $idArea = null;   // no hay áreas de conocimiento en no docente
            $pdo->beginTransaction();
            consulta($pdo, "UPDATE dbo.convocatorias SET lugar = ?, id_entidad = ?, id_municipio = ? WHERE id_convocatoria = ?", [$lugar, $idEntidad, $idMunicipio, $id]);
            consulta($pdo, "UPDATE dbo.convocatoria_plazas SET id_area_conocimiento = ?, horario_labores = ?, periodo_contratacion_meses = ?, perfil_profesional = ? WHERE id_convocatoria = ?", [$idArea, $horario, $meses, $perfil, $id]);
            bitacora($pdo, 'EDICION', 'convocatorias', $id, $c['folio']);
            $pdo->commit();
            salida(['ok' => true]);
        }

        // ---------- Recalcular / editar las fechas (convocatoria ya publicada) ----------
        if ($accion === 'fechas') {
            if (!$gestiona) salida(['error' => 'Tu rol no puede editar las fechas.'], 403);
            if ($c['estado'] !== 'Publicada') salida(['error' => 'Las fechas solo se editan en una convocatoria Publicada.'], 422);
            $fecha = v_fecha($d['fecha_publicacion'] ?? '', 'La fecha de publicación');
            $dias = ($d['dias_dictaminacion'] ?? '') !== '' ? (int)$d['dias_dictaminacion'] : null;
            consulta($pdo, "EXEC dbo.sp_calcular_periodos_convocatoria @id_convocatoria = ?, @fecha_publicacion = ?, @dias_dictaminacion = ?", [$id, $fecha, $dias])->fetchAll();
            consulta($pdo, "UPDATE dbo.convocatorias SET fecha_emision = ? WHERE id_convocatoria = ?", [$fecha, $id]);
            bitacora($pdo, 'FECHAS_CONVOCATORIA', 'convocatorias', $id, $c['folio'] . ": publicación $fecha, dictaminación " . ($dias ?? 'mínimo') . ' días');
            salida(['ok' => true]);
        }

        // ---------- Cambiar de estado ----------
        if ($accion === 'estado') {
            $nuevo = $d['estado'] ?? '';
            $permitidos = $transiciones[$c['estado']][$nuevo] ?? null;
            if ($permitidos === null) salida(['error' => "No se puede pasar de «{$c['estado']}» a «$nuevo»."], 422);
            if (!array_intersect($permitidos, $roles)) salida(['error' => 'Tu rol no puede realizar este cambio.'], 403);
            if (in_array($nuevo, ['En autorización', 'Publicada'])) {         // no se lanza sin los datos mínimos
                $falta = faltantes($pdo, $id);
                if ($falta) salida(['error' => 'Faltan datos mínimos para continuar: ' . implode(', ', $falta) . '.'], 422);
            }
            if ($nuevo === 'Publicada') {                       // calcula todas las fechas desde la fecha de publicación
                $fecha = v_fecha($d['fecha_publicacion'] ?? '', 'La fecha de publicación');
                $dias = ($d['dias_dictaminacion'] ?? '') !== '' ? (int)$d['dias_dictaminacion'] : null;
                consulta($pdo, "EXEC dbo.sp_calcular_periodos_convocatoria @id_convocatoria = ?, @fecha_publicacion = ?, @dias_dictaminacion = ?", [$id, $fecha, $dias])->fetchAll();
                consulta($pdo, "UPDATE dbo.convocatorias SET fecha_emision = ? WHERE id_convocatoria = ?", [$fecha, $id]);
            }
            if ($nuevo === 'Autorizada')
                consulta($pdo, "UPDATE dbo.convocatorias SET autorizada_por = ?, autorizada_en = SYSDATETIME() WHERE id_convocatoria = ?", [$_SESSION['uid'], $id]);
            if ($c['estado'] === 'Cancelada' && $nuevo === 'Borrador') { restaurar_convocatoria($pdo, $id, $c['folio']); salida(['ok' => true]); }
            if ($nuevo === 'Cancelada') { cancelar_convocatoria($pdo, $id, $c['folio'], $c['estado']); salida(['ok' => true]); }
            if ($nuevo === 'Cerrada') liberar_plazas($pdo, $id);   // las plazas vuelven al inventario
            poner_estado_convocatoria($pdo, $id, $nuevo);
            bitacora($pdo, 'ESTADO_CONVOCATORIA', 'convocatorias', $id, $c['folio'] . ': ' . $c['estado'] . ' -> ' . $nuevo);
            salida(['ok' => true]);
        }

        // ---------- Eliminar (borrador, cancelada o cerrada) ----------
        if ($accion === 'eliminar') {
            if (!$gestiona) salida(['error' => 'Tu rol no puede eliminar convocatorias.'], 403);
            eliminar_convocatoria($pdo, $id, $c['folio'], $c['estado']);
            salida(['ok' => true]);
        }
        salida(['error' => 'Acción desconocida.'], 422);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        salida(['error' => mensaje_error($e)], 422);
    }
}

// ---------- Una convocatoria completa ----------
if (isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    $c = consulta($pdo, "SELECT c.id_convocatoria AS id, c.folio, m.nombre AS modalidad, t.nombre AS tipo, e.nombre AS estado, c.lugar, c.id_entidad, c.id_municipio,
            CONVERT(VARCHAR(10), c.fecha_publicacion, 103) AS publicacion, CONVERT(VARCHAR(10), c.fecha_publicacion, 23) AS publicacion_iso
            FROM dbo.convocatorias c JOIN dbo.modalidades_convocatoria m ON m.id_modalidad = c.id_modalidad JOIN dbo.tipos_personal t ON t.id_tipo_personal = c.id_tipo_personal
            JOIN dbo.estados_convocatoria e ON e.id_estado_convocatoria = c.id_estado_convocatoria WHERE c.id_convocatoria = ?$solo_publicas", [$id])->fetch(PDO::FETCH_ASSOC);
    if (!$c) salida(['error' => 'La convocatoria no existe.'], 404);
    $c['periodos'] = consulta($pdo, "SELECT tp.nombre, CONVERT(VARCHAR(10), p.fecha_inicio, 103) AS inicio, CONVERT(VARCHAR(10), p.fecha_fin, 103) AS fin
            FROM dbo.convocatoria_periodos p JOIN dbo.tipos_periodo tp ON tp.id_tipo_periodo = p.id_tipo_periodo WHERE p.id_convocatoria = ? ORDER BY tp.orden", [$id])->fetchAll(PDO::FETCH_ASSOC);
    $c['plazas'] = consulta($pdo, "SELECT pl.clave_presupuestal AS clave, cat.descripcion AS categoria, pl.horas, cm.codigo, cp.salario_mensual_publicado AS salario, cp.horario_labores AS horario, a.nombre AS area,
            cp.id_area_conocimiento AS id_area, cp.periodo_contratacion_meses AS meses, cp.perfil_profesional AS perfil
            FROM dbo.convocatoria_plazas cp JOIN dbo.plazas pl ON pl.id_plaza = cp.id_plaza JOIN dbo.categorias cat ON cat.id_categoria = pl.id_categoria
            JOIN dbo.codigos_movimiento cm ON cm.id_codigo_movimiento = pl.id_codigo_movimiento LEFT JOIN dbo.areas_conocimiento a ON a.id_area_conocimiento = cp.id_area_conocimiento
            WHERE cp.id_convocatoria = ? ORDER BY pl.clave_presupuestal", [$id])->fetchAll(PDO::FETCH_ASSOC);
    $c['acciones'] = [];                                  // estados a los que este usuario puede pasarla
    foreach ($transiciones[$c['estado']] ?? [] as $estado => $quienes) if (array_intersect($quienes, $roles)) $c['acciones'][] = $estado;
    $c['puede_eliminar'] = $gestiona && in_array($c['estado'], ['Borrador', 'Cancelada', 'Cerrada']);
    $c['puede_editar'] = $gestiona && $c['estado'] === 'Borrador';
    $c['puede_fechas'] = $gestiona && $c['estado'] === 'Publicada';
    $c['faltantes'] = $ve_todo && in_array($c['estado'], ['Borrador', 'En autorización', 'Autorizada']) ? faltantes($pdo, $id) : [];
    salida($c);
}

// ---------- Listado ----------
salida(consulta($pdo, "SELECT c.id_convocatoria AS id, c.folio, m.nombre AS modalidad, t.nombre AS tipo, e.nombre AS estado,
        (SELECT TOP 1 pl.clave_presupuestal FROM dbo.convocatoria_plazas cp JOIN dbo.plazas pl ON pl.id_plaza = cp.id_plaza WHERE cp.id_convocatoria = c.id_convocatoria) AS plaza,
        COALESCE(CONVERT(VARCHAR(10), c.fecha_publicacion, 103), N'') AS publicacion,
        COALESCE((SELECT CONVERT(VARCHAR(10), p.fecha_fin, 103) FROM dbo.convocatoria_periodos p JOIN dbo.tipos_periodo tp ON tp.id_tipo_periodo = p.id_tipo_periodo
                  WHERE p.id_convocatoria = c.id_convocatoria AND tp.clave = 'VIGENCIA'), N'') AS vigencia_fin
        FROM dbo.convocatorias c JOIN dbo.modalidades_convocatoria m ON m.id_modalidad = c.id_modalidad JOIN dbo.tipos_personal t ON t.id_tipo_personal = c.id_tipo_personal
        JOIN dbo.estados_convocatoria e ON e.id_estado_convocatoria = c.id_estado_convocatoria WHERE 1 = 1$solo_publicas ORDER BY c.id_convocatoria DESC")->fetchAll(PDO::FETCH_ASSOC));
