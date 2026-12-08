<?php
// Tabulador salarial: consultar por año y zona, editar los importes de un nivel, copiar a un año nuevo y activar un año.
require __DIR__ . '/db.php';
require __DIR__ . '/lib.php';
requiere(['Recursos Humanos', 'Administrador del sistema', 'Director']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requiere(['Recursos Humanos', 'Administrador del sistema']);
    $d = entrada();
    $accion = $d['accion'] ?? '';
    try {
        // ---- Cambiar los importes (y el estatus) de un nivel: categoría x zona x año ----
        if ($accion === 'actualizar') {
            $nivel = (int)($d['id_nivel'] ?? 0);
            $estatus = $d['estatus'] ?? '';
            if (!in_array($estatus, ['VIGENTE', 'EN_REVISION', 'INACTIVO'])) throw new Exception('Estatus inválido.');
            if (!escalar($pdo, "SELECT COUNT(*) FROM dbo.tabulador_niveles WHERE id_tabulador_nivel = ?", [$nivel])) throw new Exception('El nivel no existe.');
            $pdo->beginTransaction();
            foreach (($d['importes'] ?? []) as $concepto => $valor) {
                if (!is_numeric($valor) || $valor < 0 || $valor > 999999.99) throw new Exception("El importe del concepto $concepto debe ser un número de 0 a 999,999.99.");
                $n = consulta($pdo, "UPDATE dbo.tabulador_importes SET importe = ? WHERE id_tabulador_nivel = ? AND id_concepto = (SELECT id_concepto FROM dbo.conceptos_salariales WHERE clave = ?)", [round((float)$valor, 2), $nivel, (string)$concepto])->rowCount();
                if (!$n) throw new Exception("El concepto $concepto no pertenece a este nivel.");
            }
            consulta($pdo, "UPDATE dbo.tabulador_niveles SET estatus = ? WHERE id_tabulador_nivel = ?", [$estatus, $nivel]);
            bitacora($pdo, 'EDICION', 'tabulador_niveles', $nivel, 'Importes actualizados');
            $pdo->commit();
            salida(['ok' => true]);
        }
        // ---- Crear un año nuevo copiando el tabulador vigente (después se editan los importes) ----
        if ($accion === 'nueva_version') {
            $anio = (int)($d['anio'] ?? 0);
            $actual = (int)date('Y');
            if ($anio < $actual || $anio > $actual + 5) throw new Exception("El año del tabulador debe estar entre $actual y " . ($actual + 5) . '. No se crean tabuladores de años pasados.');
            if (escalar($pdo, "SELECT COUNT(*) FROM dbo.tabulador_versiones WHERE anio = ?", [$anio])) throw new Exception("Ya existe el tabulador $anio.");
            $origen = escalar($pdo, "SELECT TOP 1 id_tabulador_version FROM dbo.tabulador_versiones ORDER BY vigente DESC, anio DESC");
            if (!$origen) throw new Exception('No hay un tabulador del cual copiar. Carga primero el 2026.');
            $pdo->beginTransaction();
            $nuevo = consulta($pdo, "INSERT INTO dbo.tabulador_versiones (anio, nombre, vigente, cargado_por, observaciones) OUTPUT INSERTED.id_tabulador_version
                    VALUES (?, ?, 0, ?, N'Copia del tabulador anterior: actualizar importes')", [$anio, "Tabulador $anio", $_SESSION['uid']])->fetchColumn();
            consulta($pdo, "INSERT INTO dbo.tabulador_niveles (id_tabulador_version, id_categoria, id_zona, estatus) SELECT ?, id_categoria, id_zona, estatus FROM dbo.tabulador_niveles WHERE id_tabulador_version = ?", [$nuevo, $origen]);
            consulta($pdo, "INSERT INTO dbo.tabulador_importes (id_tabulador_nivel, id_concepto, importe)
                    SELECT n2.id_tabulador_nivel, i.id_concepto, i.importe FROM dbo.tabulador_niveles n1
                    JOIN dbo.tabulador_importes i ON i.id_tabulador_nivel = n1.id_tabulador_nivel
                    JOIN dbo.tabulador_niveles n2 ON n2.id_tabulador_version = ? AND n2.id_categoria = n1.id_categoria AND n2.id_zona = n1.id_zona
                    WHERE n1.id_tabulador_version = ?", [$nuevo, $origen]);
            bitacora($pdo, 'ALTA', 'tabulador_versiones', $nuevo, "Tabulador $anio");
            $pdo->commit();
            salida(['ok' => true, 'anio' => $anio], 201);
        }
        // ---- Marcar un año como el vigente (el que usan las convocatorias y los sueldos) ----
        if ($accion === 'activar') {
            $anio = (int)($d['anio'] ?? 0);
            if (!escalar($pdo, "SELECT COUNT(*) FROM dbo.tabulador_versiones WHERE anio = ?", [$anio])) throw new Exception('Ese año no existe.');
            consulta($pdo, "UPDATE dbo.tabulador_versiones SET vigente = CASE WHEN anio = ? THEN 1 ELSE 0 END", [$anio]);
            bitacora($pdo, 'EDICION', 'tabulador_versiones', $anio, 'Año vigente');
            salida(['ok' => true]);
        }
        // ---- Agregar al tabulador una categoría que todavía no tiene nivel en ese año y zona (importes en 0 para capturarlos) ----
        if ($accion === 'agregar_nivel') {
            $anio = (int)($d['anio'] ?? 0); $zona = $d['zona'] ?? ''; $clave = strtoupper(trim($d['clave'] ?? ''));
            $version = escalar($pdo, "SELECT id_tabulador_version FROM dbo.tabulador_versiones WHERE anio = ?", [$anio]);
            $idZona = escalar($pdo, "SELECT id_zona FROM dbo.zonas_economicas WHERE nombre = ?", [$zona]);
            $cat = consulta($pdo, "SELECT c.id_categoria, t.nombre AS tipo FROM dbo.categorias c JOIN dbo.tipos_personal t ON t.id_tipo_personal = c.id_tipo_personal WHERE c.clave = ? AND c.activa = 1", [$clave])->fetch(PDO::FETCH_ASSOC);
            if (!$version || !$idZona || !$cat) throw new Exception('Año, zona o categoría inválidos.');
            if (escalar($pdo, "SELECT COUNT(*) FROM dbo.tabulador_niveles WHERE id_tabulador_version = ? AND id_categoria = ? AND id_zona = ?", [$version, $cat['id_categoria'], $idZona])) throw new Exception('Esa categoría ya está en el tabulador.');
            $pdo->beginTransaction();
            $nivel = consulta($pdo, "INSERT INTO dbo.tabulador_niveles (id_tabulador_version, id_categoria, id_zona, estatus) OUTPUT INSERTED.id_tabulador_nivel VALUES (?, ?, ?, 'EN_REVISION')", [$version, $cat['id_categoria'], $idZona])->fetchColumn();
            consulta($pdo, "INSERT INTO dbo.tabulador_importes (id_tabulador_nivel, id_concepto, importe) SELECT ?, id_concepto, 0 FROM dbo.conceptos_salariales WHERE aplica_a IN ('AMBOS', ?)",
                [$nivel, $cat['tipo'] === 'Docente' ? 'DOCENTE' : 'NO_DOCENTE']);
            bitacora($pdo, 'ALTA', 'tabulador_niveles', $nivel, "$clave $zona $anio");
            $pdo->commit();
            salida(['ok' => true], 201);
        }
        // ---- Quitar un nivel obsoleto del tabulador de ese año ----
        if ($accion === 'eliminar_nivel') {
            $nivel = (int)($d['id_nivel'] ?? 0);
            if (!consulta($pdo, "DELETE FROM dbo.tabulador_niveles WHERE id_tabulador_nivel = ?", [$nivel])->rowCount()) throw new Exception('El nivel no existe.');   // sus importes se borran en cascada
            bitacora($pdo, 'ELIMINACION', 'tabulador_niveles', $nivel);
            salida(['ok' => true]);
        }
        salida(['error' => 'Acción desconocida.'], 422);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        salida(['error' => mensaje_error($e)], 422);
    }
}

$anios = consulta($pdo, "SELECT anio, vigente FROM dbo.tabulador_versiones ORDER BY anio DESC")->fetchAll(PDO::FETCH_ASSOC);
$anio = (int)($_GET['anio'] ?? 0);
if (!$anio && $anios) { $vig = array_values(array_filter($anios, fn($a) => $a['vigente'])); $anio = (int)($vig ? $vig[0]['anio'] : $anios[0]['anio']); }
$zona = $_GET['zona'] ?? 'Zona III';

// ---- Detalle de un nivel (para editar) ----
if (isset($_GET['clave'])) {
    $n = consulta($pdo, "SELECT n.id_tabulador_nivel AS id_nivel, n.estatus, c.descripcion FROM dbo.tabulador_niveles n
            JOIN dbo.tabulador_versiones v ON v.id_tabulador_version = n.id_tabulador_version JOIN dbo.categorias c ON c.id_categoria = n.id_categoria
            JOIN dbo.zonas_economicas z ON z.id_zona = n.id_zona WHERE v.anio = ? AND c.clave = ? AND z.nombre = ?", [$anio, $_GET['clave'], $zona])->fetch(PDO::FETCH_ASSOC);
    if (!$n) salida(['error' => 'El nivel no existe.'], 404);
    $n['importes'] = array_map(fn($r) => ['concepto' => $r['concepto'], 'descripcion' => $r['descripcion'], 'importe' => (float)$r['importe']],
        consulta($pdo, "SELECT co.clave AS concepto, COALESCE(co.descripcion, N'') AS descripcion, i.importe FROM dbo.tabulador_importes i
            JOIN dbo.conceptos_salariales co ON co.id_concepto = i.id_concepto WHERE i.id_tabulador_nivel = ? ORDER BY co.clave", [$n['id_nivel']])->fetchAll(PDO::FETCH_ASSOC));
    salida($n);
}

// ---- Lista del año y zona elegidos ----
$filas = consulta($pdo, "SELECT clave, categoria, sueldo_base, compensacion, estatus FROM dbo.vw_tabulador_zona WHERE zona = ? AND anio = ? ORDER BY clave", [$zona, $anio])->fetchAll(PDO::FETCH_NUM);
// Categorías activas que aún no tienen nivel en este año y zona (para poder agregarlas)
$faltan = consulta($pdo, "SELECT c.clave, c.descripcion FROM dbo.categorias c WHERE c.activa = 1 AND NOT EXISTS (SELECT 1 FROM dbo.tabulador_niveles n
        JOIN dbo.tabulador_versiones v ON v.id_tabulador_version = n.id_tabulador_version JOIN dbo.zonas_economicas z ON z.id_zona = n.id_zona
        WHERE n.id_categoria = c.id_categoria AND v.anio = ? AND z.nombre = ?) ORDER BY c.clave", [$anio, $zona])->fetchAll(PDO::FETCH_ASSOC);
salida(['anios' => $anios, 'anio' => $anio, 'faltan' => $faltan, 'filas' => array_map(fn($r) => [$r[0], $r[1], (float)$r[2], (float)$r[3], $r[4]], $filas)]);
