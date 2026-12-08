<?php
// Concentrado de plazas por clave, horas y código de movimiento.
require __DIR__ . '/db.php';
requiere(['Recursos Humanos', 'Administrador del sistema', 'Director']);
salida(consulta($pdo, "SELECT * FROM dbo.vw_concentrado_plazas ORDER BY clave_categoria, horas, codigo_movimiento")->fetchAll(PDO::FETCH_ASSOC));
