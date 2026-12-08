<?php
// Descarga una plantilla de Excel (.xlsx) con LISTAS DESPLEGABLES tomadas de los catálogos, para no escribir a mano valores como
// categorías, estados, departamentos o títulos. Al terminar de llenarla: Guardar como «CSV UTF-8» y subirla en Importar datos.
require __DIR__ . '/db.php';
requiere(['Recursos Humanos', 'Administrador del sistema']);
if (!class_exists('ZipArchive')) salida(['error' => 'Falta la extensión zip de PHP: en php.ini activa extension=zip y reinicia Apache.'], 500);

$tipo = $_GET['tipo'] ?? '';
$lista = fn($sql) => consulta($pdo, $sql)->fetchAll(PDO::FETCH_COLUMN);
switch ($tipo) {
    case 'plazas':
        $columnas = ['categoria', 'horas', 'codigo', 'grupo_laboral', 'cantidad'];
        $listas = ['categoria' => $lista("SELECT clave FROM dbo.categorias WHERE activa = 1 ORDER BY clave"), 'codigo' => ['10', '95', '20'], 'grupo_laboral' => ['Docente', 'Administrativo', 'Servicios', 'Especialista']];
        break;
    case 'personal':
        $columnas = ['titulo', 'nombres', 'apellido_paterno', 'apellido_materno', 'sexo', 'fecha_nacimiento', 'entidad', 'municipio', 'rfc', 'curp', 'tipo', 'departamento', 'expediente', 'plaza_categoria', 'plaza_horas', 'plaza_codigo'];
        $listas = ['titulo' => $lista("SELECT abreviatura FROM dbo.titulos_academicos ORDER BY abreviatura"), 'sexo' => $lista("SELECT nombre FROM dbo.sexos WHERE activo = 1 ORDER BY id_sexo"),
                   'entidad' => $lista("SELECT nombre FROM dbo.entidades_federativas ORDER BY nombre"), 'municipio' => $lista("SELECT nombre FROM dbo.municipios ORDER BY nombre"),
                   'tipo' => ['Docente', 'No Docente'], 'departamento' => $lista("SELECT nombre FROM dbo.departamentos WHERE activo = 1 ORDER BY nombre"),
                   'plaza_categoria' => $lista("SELECT clave FROM dbo.categorias WHERE activa = 1 ORDER BY clave"), 'plaza_codigo' => ['10', '95', '20']];
        break;
    case 'usuarios':
        $columnas = ['nombre', 'usuario', 'correo', 'rol'];
        $listas = ['rol' => $lista("SELECT nombre FROM dbo.roles WHERE activo = 1 ORDER BY id_rol")];
        break;
    case 'municipios':
        $columnas = ['entidad', 'clave_municipio', 'nombre'];
        $listas = ['entidad' => $lista("SELECT nombre FROM dbo.entidades_federativas ORDER BY nombre")];
        break;
    default: salida(['error' => 'Tipo de plantilla inválido.'], 422);
}
$listas = array_filter($listas);   // una lista vacía (catálogo sin datos) no se convierte en desplegable

function letra_columna($i) { $s = ''; for ($n = $i + 1; $n > 0; $n = intdiv($n - 1, 26)) $s = chr(65 + ($n - 1) % 26) . $s; return $s; }   // 0 -> A, 26 -> AA
function x($t) { return htmlspecialchars((string)$t, ENT_XML1 | ENT_QUOTES, 'UTF-8'); }
function celda($ref, $texto) { return '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">' . x($texto) . '</t></is></c>'; }
$cabecera = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
$ns = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';

// Hoja 2 «Catalogos»: una columna por lista (encabezado = nombre de la lista)
$nombresListas = array_keys($listas); $filasCat = [];
$maxFilas = 1;
foreach ($nombresListas as $c => $nombre) { $maxFilas = max($maxFilas, count($listas[$nombre]) + 1); }
for ($r = 1; $r <= $maxFilas; $r++) {
    $celdas = '';
    foreach ($nombresListas as $c => $nombre) {
        $valor = $r === 1 ? $nombre : ($listas[$nombre][$r - 2] ?? null);
        if ($valor !== null) $celdas .= celda(letra_columna($c) . $r, $valor);
    }
    $filasCat[] = '<row r="' . $r . '">' . $celdas . '</row>';
}
$hojaCatalogos = $cabecera . "<worksheet $ns><sheetData>" . implode('', $filasCat) . '</sheetData></worksheet>';

// Hoja 1 «Plantilla»: encabezados + listas desplegables en las columnas que tienen catálogo (filas 2 a 500)
$encabezados = ''; $validaciones = '';
foreach ($columnas as $i => $col) {
    $encabezados .= celda(letra_columna($i) . '1', $col);
    $pos = array_search($col, $nombresListas, true);
    if ($pos !== false) {
        $letra = letra_columna($i); $letraCat = letra_columna($pos); $fin = count($listas[$col]) + 1;
        $validaciones .= '<dataValidation type="list" allowBlank="1" showErrorMessage="1" errorTitle="Valor no válido" error="Elige un valor de la lista." sqref="' . $letra . '2:' . $letra . '500"><formula1>Catalogos!$' . $letraCat . '$2:$' . $letraCat . '$' . $fin . '</formula1></dataValidation>';
    }
}
$hojaPlantilla = $cabecera . "<worksheet $ns><sheetViews><sheetView workbookViewId=\"0\"><pane ySplit=\"1\" topLeftCell=\"A2\" activePane=\"bottomLeft\" state=\"frozen\"/></sheetView></sheetViews>"
    . '<cols><col min="1" max="' . count($columnas) . '" width="24" customWidth="1"/></cols><sheetData><row r="1">' . $encabezados . '</row></sheetData>'
    . ($validaciones ? '<dataValidations count="' . substr_count($validaciones, '<dataValidation ') . '">' . $validaciones . '</dataValidations>' : '') . '</worksheet>';

$tmp = tempnam(sys_get_temp_dir(), 'tpl');
$zip = new ZipArchive();
$zip->open($tmp, ZipArchive::OVERWRITE);
$zip->addFromString('[Content_Types].xml', $cabecera . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
    . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
    . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
    . '<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
$zip->addFromString('_rels/.rels', $cabecera . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
$zip->addFromString('xl/workbook.xml', $cabecera . "<workbook $ns xmlns:r=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships\"><sheets><sheet name=\"Plantilla\" sheetId=\"1\" r:id=\"rId1\"/><sheet name=\"Catalogos\" sheetId=\"2\" r:id=\"rId2\"/></sheets></workbook>");
$zip->addFromString('xl/_rels/workbook.xml.rels', $cabecera . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/></Relationships>');
$zip->addFromString('xl/worksheets/sheet1.xml', $hojaPlantilla);
$zip->addFromString('xl/worksheets/sheet2.xml', $hojaCatalogos);
$zip->close();

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="plantilla_' . $tipo . '.xlsx"');
header('Content-Length: ' . filesize($tmp));
readfile($tmp);
unlink($tmp);
exit;
