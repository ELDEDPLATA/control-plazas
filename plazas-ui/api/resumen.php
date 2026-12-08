<?php
// Tarjetas del panel: total de plazas, libres, ocupadas, convocatorias activas...
require __DIR__ . '/db.php';
requiere();
salida(consulta($pdo, "SELECT * FROM dbo.vw_resumen_tablero")->fetch(PDO::FETCH_ASSOC));
