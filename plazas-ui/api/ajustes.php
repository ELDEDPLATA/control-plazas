<?php
// Ajustes del sistema: lee y actualiza la tabla "configuracion".
require __DIR__ . '/db.php';
requiere(['Recursos Humanos', 'Administrador del sistema']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $d = entrada();
    $clave = $d['clave'] ?? '';
    $valor = trim($d['valor'] ?? '');
    if (!escalar($pdo, "SELECT COUNT(*) FROM dbo.configuracion WHERE clave = ?", [$clave])) salida(['error' => 'Ajuste desconocido.'], 404);

    // Estos ajustes deben ser números enteros positivos (o vacíos)
    $numericos = ['tope_horas_por_plaza', 'tope_horas_por_persona', 'edad_candidato_jubilacion', 'doc_tamano_max_mb'];
    if (in_array($clave, $numericos) && $valor !== '' && !ctype_digit($valor)) salida(['error' => 'Este ajuste debe ser un número entero.'], 422);

    consulta($pdo, "UPDATE dbo.configuracion SET valor = ?, actualizado_en = SYSDATETIME(), actualizado_por = ? WHERE clave = ?", [$valor === '' ? null : $valor, $_SESSION['uid'], $clave]);
    bitacora($pdo, 'AJUSTE', 'configuracion', $clave, $valor);
    salida(['ok' => true]);
}
salida(consulta($pdo, "SELECT clave, valor, descripcion FROM dbo.configuracion ORDER BY clave")->fetchAll(PDO::FETCH_ASSOC));
