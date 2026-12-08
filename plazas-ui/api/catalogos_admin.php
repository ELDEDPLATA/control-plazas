<?php
// Administración de catálogos: solo el administrador del sistema los consulta, agrega, edita y elimina.
// Cada catálogo se describe en $CATALOGOS (tabla, columnas y reglas). Los nombres de tabla y columna salen de esta lista, nunca del usuario.
require __DIR__ . '/db.php';
require __DIR__ . '/lib.php';
requiere(['Administrador del sistema']);

// Tipos de columna: texto (letras, sin números), libre (cualquier texto), abrev, clave (mayúsculas y números), entero, bool, fecha, enum, fk
// 'solo_alta' = se escribe al crear y ya no se cambia (otros datos dependen de ese valor)
$CATALOGOS = [
 'areas'      => ['titulo' => 'Áreas de conocimiento', 'tabla' => 'areas_conocimiento', 'pk' => 'id_area_conocimiento', 'orden' => 'nombre',
                  'cols' => [['n' => 'nombre', 'e' => 'Nombre', 'tipo' => 'texto', 'req' => 1, 'max' => 80]]],
 'titulos'    => ['titulo' => 'Títulos académicos', 'tabla' => 'titulos_academicos', 'pk' => 'id_titulo', 'orden' => 'abreviatura',
                  'cols' => [['n' => 'abreviatura', 'e' => 'Abreviatura', 'tipo' => 'abrev', 'req' => 1, 'max' => 15, 'solo_alta' => 1], ['n' => 'nombre', 'e' => 'Nombre', 'tipo' => 'texto', 'req' => 1, 'max' => 60]]],
 'grados'     => ['titulo' => 'Grados académicos', 'tabla' => 'grados_academicos', 'pk' => 'id_grado_academico', 'orden' => 'nivel',
                  'cols' => [['n' => 'nombre', 'e' => 'Nombre', 'tipo' => 'texto', 'req' => 1, 'max' => 40], ['n' => 'nivel', 'e' => 'Nivel (1 a 9)', 'tipo' => 'entero', 'req' => 1, 'min' => 1, 'max' => 9]]],
 'documentos' => ['titulo' => 'Tipos de documento del expediente', 'tabla' => 'tipos_documento', 'pk' => 'id_tipo_documento', 'orden' => 'nombre',
                  'cols' => [['n' => 'nombre', 'e' => 'Nombre', 'tipo' => 'libre', 'req' => 1, 'max' => 80], ['n' => 'obligatorio', 'e' => 'Obligatorio', 'tipo' => 'bool']]],
 'motivos'    => ['titulo' => 'Motivos de rechazo de documentos', 'tabla' => 'motivos_rechazo', 'pk' => 'id_motivo_rechazo', 'orden' => 'descripcion',
                  'cols' => [['n' => 'descripcion', 'e' => 'Motivo', 'tipo' => 'libre', 'req' => 1, 'max' => 200], ['n' => 'activo', 'e' => 'Activo', 'tipo' => 'bool']]],
 'inhabiles'  => ['titulo' => 'Calendario: días inhábiles (para calcular fechas)', 'tabla' => 'dias_inhabiles', 'pk' => 'id_dia_inhabil', 'orden' => 'fecha DESC',
                  'cols' => [['n' => 'fecha', 'e' => 'Fecha', 'tipo' => 'fecha', 'req' => 1], ['n' => 'descripcion', 'e' => 'Descripción', 'tipo' => 'texto', 'req' => 1, 'max' => 120],
                             ['n' => 'tipo', 'e' => 'Tipo', 'tipo' => 'enum', 'req' => 1, 'valores' => ['FESTIVO', 'RECESO', 'OTRO']]]],
 'conceptos'  => ['titulo' => 'Tabulador: conceptos salariales', 'tabla' => 'conceptos_salariales', 'pk' => 'id_concepto', 'orden' => 'clave',
                  'cols' => [['n' => 'clave', 'e' => 'Clave', 'tipo' => 'clave', 'req' => 1, 'max' => 5, 'solo_alta' => 1], ['n' => 'descripcion', 'e' => 'Descripción', 'tipo' => 'libre', 'max' => 120],
                             ['n' => 'aplica_a', 'e' => 'Aplica a', 'tipo' => 'enum', 'req' => 1, 'valores' => ['DOCENTE', 'NO_DOCENTE', 'AMBOS']]]],
 'jornadas'   => ['titulo' => 'Jornadas: horas fijas de medio tiempo, tres cuartos y tiempo completo', 'tabla' => 'tipos_jornada', 'pk' => 'id_tipo_jornada', 'orden' => 'id_tipo_jornada',
                  'cols' => [['n' => 'nombre', 'e' => 'Jornada', 'tipo' => 'texto', 'req' => 1, 'max' => 40], ['n' => 'horas_referencia', 'e' => 'Horas fijas (vacío = se capturan)', 'tipo' => 'entero', 'min' => 1, 'max' => 40]]],
 'sexos'      => ['titulo' => 'Sexo (opciones del registro de personal)', 'tabla' => 'sexos', 'pk' => 'id_sexo', 'orden' => 'id_sexo',
                  'cols' => [['n' => 'nombre', 'e' => 'Opción', 'tipo' => 'texto', 'req' => 1, 'max' => 40], ['n' => 'clave_curp', 'e' => 'Letra en la CURP (vacío = no se compara)', 'tipo' => 'enum', 'valores' => ['H', 'M', 'X']], ['n' => 'activo', 'e' => 'Activo', 'tipo' => 'bool']]],
 'categorias' => ['titulo' => 'Tabulador: categorías y claves', 'tabla' => 'categorias', 'pk' => 'id_categoria', 'orden' => 'clave',
                  'cols' => [['n' => 'clave', 'e' => 'Clave', 'tipo' => 'clave', 'req' => 1, 'max' => 10, 'solo_alta' => 1], ['n' => 'descripcion', 'e' => 'Descripción', 'tipo' => 'libre', 'req' => 1, 'max' => 150],
                             ['n' => 'id_tipo_personal', 'e' => 'Tipo de personal', 'tipo' => 'fk', 'req' => 1, 'fk' => ['tipos_personal', 'id_tipo_personal', 'nombre']],
                             ['n' => 'id_tipo_jornada', 'e' => 'Jornada', 'tipo' => 'fk', 'fk' => ['tipos_jornada', 'id_tipo_jornada', 'nombre']],
                             ['n' => 'nivel', 'e' => 'Nivel', 'tipo' => 'clave', 'max' => 3], ['n' => 'tipo_pago', 'e' => 'Pago', 'tipo' => 'enum', 'req' => 1, 'valores' => ['MENSUAL', 'POR_HORA']],
                             ['n' => 'activa', 'e' => 'Activa', 'tipo' => 'bool']]],
];

// Valida un valor según el tipo de su columna y lo devuelve listo para guardar
function valor_columna($pdo, $col, $v) {
    $v = is_string($v) ? trim($v) : $v;
    $req = !empty($col['req']); $e = $col['e'];
    if ($col['tipo'] === 'bool') return !empty($v) && $v !== '0' && $v !== 'false' ? 1 : 0;
    if ($v === '' || $v === null) { if ($req) throw new Exception("$e es obligatorio."); return null; }
    $max = $col['max'] ?? 200;
    switch ($col['tipo']) {
        case 'texto':   $v = preg_replace('/\s+/u', ' ', $v);
                        if (mb_strlen($v) > $max || !preg_match('/^\p{L}[\p{L} .,\'&()\/-]*$/u', $v)) throw new Exception("$e solo admite letras (sin números) y signos básicos, máximo $max caracteres."); return $v;
        case 'libre':   $v = preg_replace('/\s+/u', ' ', $v);
                        if (mb_strlen($v) > $max || preg_match('/[\x00-\x1F]/', $v)) throw new Exception("$e no es válido (máximo $max caracteres)."); return $v;
        case 'abrev':   if (!preg_match('/^[\p{L}.]{2,' . $max . '}$/u', $v)) throw new Exception("$e solo admite letras y punto (2 a $max caracteres)."); return $v;
        case 'clave':   $v = strtoupper($v);
                        if (!preg_match('/^[A-Z0-9]{1,' . $max . '}$/', $v)) throw new Exception("$e solo admite letras y números sin espacios (máximo $max)."); return $v;
        case 'entero':  if (!ctype_digit((string)$v) || $v < ($col['min'] ?? 0) || $v > ($col['max'] ?? 999999)) throw new Exception("$e debe ser un número entre " . ($col['min'] ?? 0) . ' y ' . ($col['max'] ?? 999999) . '.'); return (int)$v;
        case 'fecha':   return v_fecha($v, $e);
        case 'enum':    if (!in_array($v, $col['valores'])) throw new Exception("$e inválido."); return $v;
        case 'fk':      [$t, $k] = $col['fk'];
                        if (!escalar($pdo, "SELECT COUNT(*) FROM dbo.$t WHERE $k = ?", [(int)$v])) throw new Exception("$e inválido."); return (int)$v;
    }
    throw new Exception("Tipo de columna desconocido.");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $d = entrada();
    $cat = $CATALOGOS[$d['catalogo'] ?? ''] ?? null;
    if (!$cat) salida(['error' => 'Catálogo desconocido.'], 404);
    $accion = $d['accion'] ?? '';
    $id = (int)($d['id'] ?? 0);
    try {
        if ($accion === 'eliminar') {
            try { consulta($pdo, "DELETE FROM dbo.{$cat['tabla']} WHERE {$cat['pk']} = ?", [$id]); }
            catch (PDOException $e) {
                if (stripos($e->getMessage(), 'REFERENCE') !== false) throw new Exception('Está en uso en el sistema y no se puede eliminar. Si tiene la opción «Activo/Activa», desactívalo.');
                throw $e;
            }
            bitacora($pdo, 'ELIMINACION', $cat['tabla'], $id);
            salida(['ok' => true]);
        }
        if (!in_array($accion, ['crear', 'editar'])) salida(['error' => 'Acción desconocida.'], 422);
        $nombres = []; $valores = [];
        foreach ($cat['cols'] as $col) {
            if ($accion === 'editar' && !empty($col['solo_alta'])) continue;       // estas columnas no se cambian después de crear
            $nombres[] = $col['n'];
            $valores[] = $valorCol = valor_columna($pdo, $col, $d['valores'][$col['n']] ?? '');
            if ($accion === 'crear' && $col['tipo'] === 'fecha' && $valorCol !== null && $valorCol < date('Y-m-d')) throw new Exception(($col['e'] ?? 'La fecha') . ' no puede ser una fecha pasada.');
        }
        try {
            if ($accion === 'crear') {
                consulta($pdo, "INSERT INTO dbo.{$cat['tabla']} (" . implode(', ', $nombres) . ") VALUES (" . implode(', ', array_fill(0, count($nombres), '?')) . ")", $valores);
            } else {
                consulta($pdo, "UPDATE dbo.{$cat['tabla']} SET " . implode(', ', array_map(fn($n) => "$n = ?", $nombres)) . " WHERE {$cat['pk']} = ?", array_merge($valores, [$id]));
            }
        } catch (PDOException $e) {
            if (preg_match('/UNIQUE|duplicate|uq_/i', $e->getMessage())) throw new Exception('Ya existe un registro con ese valor.');
            throw $e;
        }
        bitacora($pdo, $accion === 'crear' ? 'ALTA' : 'EDICION', $cat['tabla'], $id, $d['catalogo']);
        salida(['ok' => true], $accion === 'crear' ? 201 : 200);
    } catch (Exception $e) { salida(['error' => mensaje_error($e)], 422); }
}

// ---- Sin parámetros: lista de catálogos. Con ?c=: columnas, opciones de las listas y filas ----
if (!isset($_GET['c'])) salida(array_map(fn($k, $c) => ['clave' => $k, 'titulo' => $c['titulo']], array_keys($CATALOGOS), $CATALOGOS));
$cat = $CATALOGOS[$_GET['c']] ?? null;
if (!$cat) salida(['error' => 'Catálogo desconocido.'], 404);
$cols = [];
foreach ($cat['cols'] as $col) {
    if ($col['tipo'] === 'fk') { [$t, $k, $etiqueta] = $col['fk']; $col['opciones'] = consulta($pdo, "SELECT $k AS id, $etiqueta AS nombre FROM dbo.$t ORDER BY $k")->fetchAll(PDO::FETCH_ASSOC); }
    $cols[] = $col;
}
$selects = array_map(fn($c) => $c['tipo'] === 'fecha' ? "CONVERT(VARCHAR(10), {$c['n']}, 23) AS {$c['n']}" : $c['n'], $cat['cols']);
$filas = consulta($pdo, "SELECT {$cat['pk']} AS id, " . implode(', ', $selects) . " FROM dbo.{$cat['tabla']} ORDER BY {$cat['orden']}")->fetchAll(PDO::FETCH_ASSOC);
salida(['titulo' => $cat['titulo'], 'columnas' => $cols, 'filas' => $filas]);
