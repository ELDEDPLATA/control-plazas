<?php
// Listas para los formularios: categorías, plazas disponibles, departamentos y personal.
require __DIR__ . '/db.php';
requiere(['Recursos Humanos', 'Administrador del sistema', 'Director']);
$q = [
 'categorias'    => "SELECT c.clave, c.descripcion, tp.nombre AS grupo, COALESCE(tj.horas_referencia, 0) AS horas_fijas, COALESCE(tj.nombre, N'') AS jornada FROM dbo.categorias c JOIN dbo.tipos_personal tp ON tp.id_tipo_personal = c.id_tipo_personal LEFT JOIN dbo.tipos_jornada tj ON tj.id_tipo_jornada = c.id_tipo_jornada WHERE c.activa = 1 ORDER BY tp.nombre, c.clave",
 'disponibles'   => "SELECT * FROM dbo.vw_plazas_disponibles ORDER BY clave_categoria, horas, codigo_movimiento",
 'departamentos' => "SELECT id_departamento, nombre FROM dbo.departamentos WHERE activo = 1 ORDER BY nombre",
 'plazas_libres' => "SELECT clave_presupuestal AS clave, categoria, grupo, horas, codigo_movimiento AS codigo FROM dbo.vw_inventario_plazas WHERE estatus = N'Libre' ORDER BY clave_presupuestal",
 'areas'         => "SELECT id_area_conocimiento AS id, nombre FROM dbo.areas_conocimiento ORDER BY nombre",
 'sexos'         => "SELECT id_sexo AS id, nombre FROM dbo.sexos WHERE activo = 1 ORDER BY id_sexo",
 'titulos'       => "SELECT abreviatura, nombre FROM dbo.titulos_academicos ORDER BY abreviatura",
 'entidades'     => "SELECT id_entidad, clave, nombre FROM dbo.entidades_federativas ORDER BY CASE WHEN clave = 'NE' THEN 1 ELSE 0 END, nombre",
 'personal'      => "SELECT pe.id_personal, LTRIM(RTRIM(CONCAT(per.titulo_abrev, N' ', per.nombres, N' ', per.apellido_paterno, N' ', per.apellido_materno))) AS nombre, t.nombre AS tipo,
      COALESCE((SELECT SUM(pl.horas) FROM dbo.asignaciones_plaza ap JOIN dbo.plazas pl ON pl.id_plaza = ap.id_plaza WHERE ap.id_personal = pe.id_personal AND ap.estatus = 'VIGENTE'), 0) AS horas_actuales
      FROM dbo.personal pe JOIN dbo.personas per ON per.id_persona = pe.id_persona JOIN dbo.tipos_personal t ON t.id_tipo_personal = pe.id_tipo_personal WHERE pe.activo = 1 ORDER BY per.apellido_paterno, per.nombres",
];
$t = $_GET['t'] ?? '';
if ($t === 'municipios') salida(consulta($pdo, "SELECT id_municipio AS id, nombre FROM dbo.municipios WHERE id_entidad = ? ORDER BY nombre", [(int)($_GET['entidad'] ?? 0)])->fetchAll(PDO::FETCH_ASSOC));   // municipios de una entidad
if (!isset($q[$t])) salida(['error' => 'Catálogo desconocido'], 404);
salida(consulta($pdo, $q[$t])->fetchAll(PDO::FETCH_ASSOC));
