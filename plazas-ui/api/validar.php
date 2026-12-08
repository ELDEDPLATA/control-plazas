<?php
// Validaciones compartidas. Cada función devuelve el valor ya normalizado o lanza una Exception
// con un mensaje claro en español. La validación del servidor es la que manda; la del navegador solo ayuda.

const EXPEDIENTE_MAX = 12;   // largo máximo del número de expediente o control (cámbialo aquí)
const CURP_ENTIDADES = 'AS|BC|BS|CC|CL|CM|CS|CH|DF|DG|GT|GR|HG|JC|MC|MN|MS|NT|NL|OC|PL|QT|QR|SP|SL|SR|TC|TS|TL|VZ|YN|ZS|NE';

// Nombre de usuario: minúsculas, 4 a 20 caracteres (letras, números, punto, guion y guion bajo)
function v_usuario($u) {
    $u = strtolower(trim($u));
    if (!preg_match('/^[a-z0-9._-]{4,20}$/', $u))
        throw new Exception('El nombre de usuario debe tener de 4 a 20 caracteres: letras sin acentos, números, punto, guion o guion bajo.');
    return $u;
}

function v_correo($c, $dominio = null) {
    $c = strtolower(trim($c));
    if (strlen($c) > 150 || !filter_var($c, FILTER_VALIDATE_EMAIL)) throw new Exception('Correo electrónico inválido.');
    if ($dominio && !str_ends_with($c, '@' . strtolower($dominio))) throw new Exception("El correo debe ser institucional (@$dominio).");
    return $c;
}

function v_password($p) {
    if (strlen($p) < 8 || strlen($p) > 72 || !preg_match('/[A-Za-z]/', $p) || !preg_match('/\d/', $p))
        throw new Exception('La contraseña debe tener de 8 a 72 caracteres, con al menos una letra y un número.');
    return $p;
}

// Nombres y apellidos: solo letras, espacios, apóstrofo, punto y guion. Se normaliza: sin espacios de más y con mayúscula inicial.
function v_nombre($n, $campo, $obligatorio = true) {
    $n = preg_replace('/\s+/u', ' ', trim($n));
    if ($n === '') { if ($obligatorio) throw new Exception("$campo es obligatorio."); return null; }
    if (!preg_match('/^\p{L}[\p{L}\' .-]{1,59}$/u', $n)) throw new Exception("$campo solo admite letras, espacios, apóstrofo, punto y guion (2 a 60 caracteres).");
    $n = mb_convert_case(mb_strtolower($n, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
    foreach (['De', 'Del', 'La', 'Las', 'Los', 'Y', 'Van', 'Von'] as $p)         // partículas en minúscula: "María de la Cruz"
        $n = preg_replace('/(?<=\s)' . $p . '(?=\s)/u', mb_strtolower($p), $n);
    return $n;
}

// Fecha en formato AAAA-MM-DD que exista de verdad
function v_fecha($f, $campo) {
    $d = DateTime::createFromFormat('!Y-m-d', trim($f));
    if (!$d || $d->format('Y-m-d') !== trim($f)) throw new Exception("$campo no es una fecha válida.");
    return $d->format('Y-m-d');
}

function v_fecha_nacimiento($f) {
    $f = v_fecha($f, 'La fecha de nacimiento');
    $edad = (new DateTime($f))->diff(new DateTime('today'))->y;
    if ($edad < 18 || $edad > 100) throw new Exception('La fecha de nacimiento no es válida: la edad debe estar entre 18 y 100 años.');
    return $f;
}

// ---- Iniciales que forman el RFC y la CURP a partir del nombre ----
const PARTICULAS = ['DE', 'DEL', 'LA', 'LAS', 'LOS', 'Y', 'MC', 'MAC', 'VON', 'VAN', 'DA', 'DAS', 'DOS', 'DI', 'LE', 'EL'];

// Palabras de un nombre en mayúsculas y sin acentos, sin partículas ("De la Cruz" -> CRUZ)
function palabras_nombre($texto) {
    $t = strtr(mb_strtoupper(trim((string)$texto), 'UTF-8'), ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U']);
    $p = preg_split('/[\s.\']+/u', $t, -1, PREG_SPLIT_NO_EMPTY);
    return array_values(array_filter($p, fn($w) => !in_array($w, PARTICULAS)));
}
function inicial_letra($w) { $c = mb_substr($w, 0, 1, 'UTF-8'); return preg_match('/^[A-Z]$/', $c) ? $c : 'X'; }   // Ñ y símbolos -> X

// Devuelve las 4 letras esperadas: 1ª del paterno, 1ª vocal interna del paterno, 1ª del materno y 1ª del nombre
function iniciales($nombres, $paterno, $materno) {
    $p = palabras_nombre($paterno); $m = palabras_nombre($materno); $n = palabras_nombre($nombres);
    if (count($n) > 1 && in_array($n[0], ['MARIA', 'JOSE', 'MA', 'J'])) array_shift($n);   // María / José: se usa el segundo nombre
    $ap = $p[0] ?? 'X';
    $vocal = preg_match('/[AEIOU]/', substr($ap, 1), $x) ? $x[0] : 'X';
    return ['paterno' => inicial_letra($ap), 'vocal' => $vocal, 'materno' => $m ? inicial_letra($m[0]) : 'X', 'nombre' => inicial_letra($n[0] ?? 'X')];
}

// Sexo: H (hombre) o M (mujer). Acepta también el texto completo.
function v_sexo($s) {
    $s = strtoupper(trim($s));
    $mapa = ['H' => 'H', 'HOMBRE' => 'H', 'M' => 'M', 'MUJER' => 'M'];
    if (!isset($mapa[$s])) throw new Exception('Elige el sexo (Hombre o Mujer).');
    return $mapa[$s];
}

// Dígito verificador de la CURP (algoritmo oficial del RENAPO)
function curp_digito($c17) {
    $dic = '0123456789ABCDEFGHIJKLMNÑOPQRSTUVWXYZ'; $suma = 0;
    for ($i = 0; $i < 17; $i++) $suma += mb_strpos($dic, mb_substr($c17, $i, 1, 'UTF-8'), 0, 'UTF-8') * (18 - $i);
    return (10 - $suma % 10) % 10;
}

// RFC de persona física (obligatorio). Si se captura debe corresponder a la persona: iniciales del nombre y fecha de nacimiento.
function v_rfc($r, $nacimiento, $ini) {
    $r = mb_strtoupper(trim($r), 'UTF-8');
    if ($r === '') throw new Exception('El RFC es obligatorio.');
    if (!preg_match('/^[A-ZÑ&]{4}\d{6}[A-Z0-9]{3}$/u', $r)) throw new Exception('RFC inválido: son 4 letras, 6 dígitos de fecha y 3 de homoclave.');
    $l = preg_split('//u', mb_substr($r, 0, 4, 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY);
    $ok = $l[0] === $ini['paterno'] && ($l[1] === $ini['vocal'] || $l[1] === 'X') && $l[2] === $ini['materno'] && ($l[3] === $ini['nombre'] || $l[3] === 'X');
    if (!$ok) throw new Exception('El RFC no corresponde al nombre capturado (las 4 primeras letras no coinciden con los apellidos y el nombre).');
    if (mb_substr($r, 4, 6, 'UTF-8') !== date('ymd', strtotime($nacimiento))) throw new Exception('La fecha del RFC no coincide con la fecha de nacimiento.');
    return $r;
}

// CURP (obligatoria). Debe corresponder a la persona: nombre, fecha, sexo, entidad de nacimiento y dígito verificador.
function v_curp($c, $nacimiento, $claveEntidad, $sexo, $ini) {
    $c = strtoupper(trim($c));
    if ($c === '') throw new Exception('La CURP es obligatoria.');
    if (!preg_match('/^[A-Z][AEIOUX][A-Z]{2}\d{6}[HMX](' . CURP_ENTIDADES . ')[B-DF-HJ-NP-TV-Z]{3}[A-Z0-9]\d$/', $c)) throw new Exception('CURP inválida: revisa los 18 caracteres.');
    if ($c[0] !== $ini['paterno'] || ($c[1] !== $ini['vocal'] && $c[1] !== 'X') || $c[2] !== $ini['materno'] || $c[3] !== $ini['nombre'])
        throw new Exception('La CURP no corresponde al nombre capturado (las 4 primeras letras no coinciden con los apellidos y el nombre).');
    if (substr($c, 4, 6) !== date('ymd', strtotime($nacimiento))) throw new Exception('La fecha de la CURP no coincide con la fecha de nacimiento.');
    if ($sexo !== null && $c[10] !== $sexo) throw new Exception('El sexo de la CURP (' . $c[10] . ') no coincide con la opción elegida.');   // si la opción no tiene letra de CURP, no se compara
    if (substr($c, 11, 2) !== $claveEntidad) throw new Exception('La entidad de la CURP (' . substr($c, 11, 2) . ') no coincide con el lugar de nacimiento elegido.');
    if ((int)$c[17] !== curp_digito(substr($c, 0, 17))) throw new Exception('La CURP no es válida: el dígito verificador no coincide.');
    return $c;
}

// Ciudad o municipio de nacimiento (opcional): solo letras y signos básicos, sin números
function v_municipio($m) {
    $m = preg_replace('/\s+/u', ' ', trim($m));
    if ($m === '') return null;
    if (!preg_match('/^\p{L}[\p{L}\' .,-]{1,79}$/u', $m)) throw new Exception('La ciudad o municipio solo admite letras (sin números), espacios y signos básicos.');
    return mb_convert_case(mb_strtolower($m, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
}

// Lugar de una convocatoria o nombre de departamento: solo letras (sin números) y signos básicos
function v_lugar($m, $campo = 'El lugar') {
    $m = preg_replace('/\s+/u', ' ', trim($m));
    if ($m === '') return null;
    if (!preg_match('/^\p{L}[\p{L}\' .,&-]{1,99}$/u', $m)) throw new Exception("$campo solo admite letras (sin números), espacios y signos básicos.");
    return $m;
}

// Título académico: debe ser uno del catálogo (no se escribe libremente). Devuelve la abreviatura oficial.
function v_titulo($pdo, $t) {
    $t = trim($t);
    if ($t === '') return null;
    $abrev = escalar($pdo, "SELECT abreviatura FROM dbo.titulos_academicos WHERE abreviatura = ?", [$t]);
    if (!$abrev) throw new Exception('Elige un título del catálogo.');
    return $abrev;
}

// Número de expediente o control (opcional): letras, números y guion, con largo máximo
function v_expediente($e) {
    $e = strtoupper(trim($e));
    if ($e === '') return null;
    if (!preg_match('/^[A-Z0-9-]{1,' . EXPEDIENTE_MAX . '}$/', $e)) throw new Exception('El expediente solo admite letras, números y guion, máximo ' . EXPEDIENTE_MAX . ' caracteres.');
    return $e;
}
