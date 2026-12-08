<?php
// Sesión segura + sin caché (para que "Atrás" no muestre páginas protegidas). Inactividad máxima: 30 min.
if (session_status() === PHP_SESSION_NONE) { session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'path' => '/']); session_start(); }
if (!empty($_SESSION['uid'])) {
    if (isset($_SESSION['t']) && time() - $_SESSION['t'] > 1800) { $_SESSION = []; session_destroy(); session_start(); }
    else $_SESSION['t'] = time();
}
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
