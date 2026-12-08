<?php
// Documento imprimible de una convocatoria, con el formato de las convocatorias 2026 del TecNM (abierta o cerrada).
require __DIR__ . '/db.php';
header('Content-Type: text/html; charset=utf-8');          // db.php envía JSON; aquí la respuesta es una página
if (empty($_SESSION['uid'])) { http_response_code(401); exit('Inicia sesión para ver este documento.'); }
$h = fn($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');
$ve_todo = (bool)array_intersect(['Recursos Humanos', 'Administrador del sistema', 'Director'], $_SESSION['roles']);
$solo = $ve_todo ? '' : " AND e.nombre IN (N'Publicada', N'En dictaminación', N'Cerrada')";

$id = (int)($_GET['id'] ?? 0);
$c = consulta($pdo, "SELECT c.id_convocatoria, c.folio, m.nombre AS modalidad, t.nombre AS tipo, e.nombre AS estado, c.lugar, c.fecha_publicacion,
        COALESCE((SELECT valor FROM dbo.configuracion WHERE clave = 'institucion'), N'Instituto Tecnológico') AS institucion
        FROM dbo.convocatorias c JOIN dbo.modalidades_convocatoria m ON m.id_modalidad = c.id_modalidad JOIN dbo.tipos_personal t ON t.id_tipo_personal = c.id_tipo_personal
        JOIN dbo.estados_convocatoria e ON e.id_estado_convocatoria = c.id_estado_convocatoria WHERE c.id_convocatoria = ?$solo", [$id])->fetch(PDO::FETCH_ASSOC);
if (!$c) { http_response_code(404); exit('La convocatoria no existe.'); }
$plazas = consulta($pdo, "SELECT pl.clave_presupuestal AS clave, cat.descripcion AS categoria, cat.nivel, pl.horas, cp.salario_mensual_publicado AS salario, cp.horario_labores AS horario,
        cp.periodo_contratacion_meses AS meses, cp.perfil_profesional AS perfil, a.nombre AS area
        FROM dbo.convocatoria_plazas cp JOIN dbo.plazas pl ON pl.id_plaza = cp.id_plaza JOIN dbo.categorias cat ON cat.id_categoria = pl.id_categoria
        LEFT JOIN dbo.areas_conocimiento a ON a.id_area_conocimiento = cp.id_area_conocimiento WHERE cp.id_convocatoria = ? ORDER BY pl.clave_presupuestal", [$id])->fetchAll(PDO::FETCH_ASSOC);
$periodos = consulta($pdo, "SELECT tp.nombre, CONVERT(VARCHAR(10), p.fecha_inicio, 103) AS inicio, CONVERT(VARCHAR(10), p.fecha_fin, 103) AS fin
        FROM dbo.convocatoria_periodos p JOIN dbo.tipos_periodo tp ON tp.id_tipo_periodo = p.id_tipo_periodo WHERE p.id_convocatoria = ? ORDER BY tp.orden", [$id])->fetchAll(PDO::FETCH_ASSOC);
$abierta = $c['modalidad'] === 'Abierta';
$meses = ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
$f = $c['fecha_publicacion'] ? strtotime($c['fecha_publicacion']) : time();
$fecha = ($c['lugar'] ?: '________') . ', a ' . date('j', $f) . ' de ' . $meses[(int)date('n', $f) - 1] . ' de ' . date('Y', $f);
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><title>Convocatoria <?= $h($c['folio']) ?></title>
<style>
 body{font-family:Arial,Helvetica,sans-serif;font-size:13px;color:#111;max-width:820px;margin:20px auto;padding:0 18px;line-height:1.45}
 h1{font-size:20px;text-align:center;border:1px solid #555;padding:10px;margin:18px 0}h3{background:#444;color:#fff;text-align:center;padding:6px;font-size:14px;margin:20px 0 10px}
 .c{text-align:center}.r{text-align:right;font-style:italic}table{width:100%;border-collapse:collapse;margin:8px 0}th,td{border:1px solid #777;padding:6px 8px;text-align:left;vertical-align:top}th{background:#eee}
 .aviso{background:#fff3cd;border:1px solid #e0c36a;padding:8px;margin:10px 0}.firma{margin-top:70px;text-align:center}.barra{text-align:right;margin-bottom:10px}
 @media print{.barra,.aviso.noimp{display:none}body{margin:0}}
</style></head><body>
<div class="barra"><button onclick="window.print()">Imprimir / guardar como PDF</button></div>
<?php if ($c['estado'] !== 'Publicada' && $c['estado'] !== 'Cerrada'): ?><div class="aviso noimp">Vista previa: la convocatoria está en estado «<?= $h($c['estado']) ?>». Las fechas se calculan al publicarla.</div><?php endif; ?>
<?php if ($c['tipo'] === 'No Docente'): ?><div class="aviso noimp">El formato del personal no docente sigue pendiente (Manual de Personal No Docente); se muestra el formato docente como base.</div><?php endif; ?>
<p class="c"><b>SUBSECRETARÍA DE EDUCACIÓN SUPERIOR<br>TECNOLÓGICO NACIONAL DE MÉXICO<br><?= $h(mb_strtoupper($c['institucion'], 'UTF-8')) ?></b></p>
<h1><?= $abierta ? 'CONVOCATORIA ABIERTA' : 'CONVOCATORIA CERRADA<br>PROMOCIÓN, COMPACTACIÓN Y REGULARIZACIÓN' ?></h1>
<p class="r"><?= $h($fecha) ?></p>
<h3>Convocatoria <?= $h($c['tipo'] === 'Docente' ? 'Docente' : 'No Docente') ?> N° <?= $h($c['folio']) ?></h3>
<?php if ($abierta): ?>
<p>Con fundamento en la Ley Federal de los Trabajadores al Servicio del Estado, reglamentaria del apartado B) del artículo 123 de la Constitución Política de los Estados Unidos Mexicanos, Ley de Presupuesto, Contabilidad y Gasto Público Federal, Reglamento de las Condiciones Generales de Trabajo del Personal de la Secretaría de Educación Pública, Reglamento Interior de Trabajo del Personal Docente de los Institutos Tecnológicos, Artículos: 5, 8, 23, 24, 25, 26, 27, 104, 106, 107, inciso a), 108, 120, 121, 123, 124 inciso a), 126, 127, 128, 129, 130 y 131, que establecen los criterios para el ingreso del personal docente, así como el numeral 22 de la Minuta de Revisión Salarial SEP-SNTE 2024; la Dirección del <?= $h($c['institucion']) ?>:</p>
<h3>Convoca a concurso abierto</h3>
<p>A todas las personas interesadas en participar en la Convocatoria, para cubrir las necesidades académicas y que cumplan con los requisitos reglamentarios de la plaza que a continuación se señala:</p>
<?php else: ?>
<p>Con fundamento en la Ley Federal de los Trabajadores al Servicio del Estado, reglamentaria del apartado B) del artículo 123 de la Constitución Política de los Estados Unidos Mexicanos, Ley de Presupuesto, Contabilidad y Gasto Público Federal, Reglamento de las Condiciones Generales de Trabajo del Personal de la Secretaría de Educación Pública (1946), lo previsto en los artículos 5, 9, 105, 113, 114, 122, 123, 124 inciso b), 125, 133, 134 incisos a), b), c), d), e) y f), 162, 163, 164 y 165 del Reglamento Interior de Trabajo del Personal Docente de los Institutos Tecnológicos, así como el numeral 22 de la Minuta de Revisión Salarial SEP-SNTE 2024.</p>
<p class="c">El <?= $h($c['institucion']) ?></p>
<h3>Convoca a concurso cerrado para promoción, compactación y regularización</h3>
<p>Al personal docente interesado en participar, que cumpla con los requisitos de la plaza que a continuación se señala, para promociones, compactaciones y regularizaciones:</p>
<?php endif; ?>
<table><tr><th>Clave presupuestal</th><th>Descripción de la plaza</th><th>Salario mensual (concepto 07)</th><th>Categoría y nivel</th><th>Horas</th></tr>
<?php foreach ($plazas as $p): ?><tr><td><?= $h($p['clave']) ?></td><td><?= $h($p['categoria']) ?></td><td><?= $p['salario'] !== null ? '$' . number_format((float)$p['salario'], 2) : '—' ?></td><td><?= $h($p['nivel'] ?: '—') ?></td><td><?= (int)$p['horas'] ?> horas</td></tr><?php endforeach; ?></table>
<?php if ($abierta && $plazas): $p = $plazas[0]; ?>
<table><tr><th>Adscripción</th><td><?= $h(mb_strtoupper($c['institucion'], 'UTF-8')) ?></td></tr><?php if ($c['tipo'] === 'Docente'): ?><tr><th>Área de conocimiento</th><td><?= $h($p['area'] ?: '—') ?></td></tr><?php endif; ?><tr><th>Horario de labores</th><td><?= $h($p['horario'] ?: '—') ?></td></tr>
<tr><th>Periodo de contratación</th><td><?= (int)$p['meses'] ?> meses, sujeto al cumplimiento satisfactorio de sus obligaciones docentes con fines de permanencia.</td></tr></table>
<h3>Perfil</h3><p><?= $h($p['perfil'] ?: 'Contar con carreras afines al área de conocimiento.') ?></p>
<?php endif; ?>
<h3>Requisitos</h3>
<p>Los requisitos reglamentarios correspondientes al nivel y categoría a concursar (Alternativas I y II), conforme al Reglamento Interior de Trabajo del Personal Docente de los Institutos Tecnológicos.</p>
<?php if ($abierta): ?><h3>Condiciones generales para el proceso</h3>
<p>Los aspirantes se someterán a los procedimientos y pruebas para evaluar su capacidad profesional y docente, de acuerdo con el Artículo 129 del Reglamento: crítica escrita del programa de estudios o de investigación; exposición escrita de un tema del programa (máximo 20 cuartillas); exposición oral; interrogatorio sobre la materia; prueba didáctica (tema fijado con al menos 48 horas de anticipación); formulación de un proyecto de investigación; y desarrollo de las prácticas correspondientes. La Comisión Dictaminadora determinará a cuáles se someterán. Los criterios de selección se apegan a los Artículos 130 y 131. En condiciones similares tendrán preferencia quienes laboran en el Instituto.</p><?php endif; ?>
<h3>Periodos de convocatoria</h3>
<?php if ($periodos): ?><table><tr><th>Etapa</th><th>Inicio</th><th>Fin</th></tr><?php foreach ($periodos as $p): ?><tr><td><?= $h($p['nombre']) ?></td><td><?= $h($p['inicio']) ?></td><td><?= $h($p['fin']) ?></td></tr><?php endforeach; ?></table>
<?php else: ?><p>Las fechas se calcularán al publicar la convocatoria.</p><?php endif; ?>
<h3>Trámites</h3><p>Presentar en el Departamento de Recursos Humanos la solicitud debidamente requisitada y acompañada del Currículum Vitae, adjuntando copia fotostática de los documentos que lo avalen, en el periodo de recepción indicado.</p>
<h3>Inconformidades</h3><p>En caso de inconformidad, después de recibir el Dictamen Preliminar, los aspirantes tendrán 10 días naturales para presentar una solicitud de revisión a la Comisión Dictaminadora del Centro de Trabajo, con copia a la Dirección. La Comisión dispondrá de 10 días naturales posteriores para ratificar o rectificar su dictamen y emitir el Dictamen Definitivo.</p>
<h3>Resultados</h3><p>La Comisión Dictaminadora entregará por escrito a la Dirección y a la Organización Sindical los resultados del concurso dentro de los 30 días naturales siguientes a la celebración de este.</p>
<p class="aviso">[Texto de equidad de género: pendiente de definir por la Dirección.]</p>
<div class="firma"><b>A T E N T A M E N T E</b><br><i>Excelencia en Educación Tecnológica®</i><br><br><br>_______________________________________<br>NOMBRE DEL (LA) DIRECTOR(A), FIRMA Y SELLO DE LA DIRECCIÓN DEL INSTITUTO O CENTRO</div>
</body></html>
