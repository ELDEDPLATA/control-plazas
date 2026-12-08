<?php require __DIR__ . '/api/auth.php'; if (empty($_SESSION['uid'])) { header('Location: index.php'); exit; } ?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Control y Gestión de Plazas</title><link rel="stylesheet" href="estilos.css"></head><body>
<div class="app"><nav class="side" id="side"></nav><div><header class="top"><input id="buscador" style="max-width:340px" placeholder="Buscar en el sistema... (Enter)"><div id="user"></div></header><div id="regreso" class="regreso"></div><main class="main" id="main"></main></div></div>
<script src="validacion.js"></script>
<script src="app.js"></script></body></html>
