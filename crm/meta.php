<?php
// Vuelta de Facebook después de poner usuario y contraseña allí. Cambia el código de un solo uso por la llave y la guarda en el servidor.
declare(strict_types=1); require __DIR__ . '/_vista.php'; require_once __DIR__ . '/_marketing.php'; vista_bd(); mk_tablas();
header('Cache-Control: no-store'); header('Referrer-Policy: no-referrer'); header('X-Robots-Tag: noindex'); header('Content-Type: text/html; charset=utf-8');
[$bien, $m] = mk_vuelta($_GET, (string)($_COOKIE['mk_ida'] ?? '')); setcookie('mk_ida', '', ['expires' => 1, 'path' => '/crm/', 'secure' => getenv('CRM_PRUEBAS') !== '1', 'httponly' => true, 'samesite' => 'Lax']);
$u = '/area-privada/#marketing/conexion'; // el enlace nace en nuestra web: así viaja la sesión del CRM
echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Conexión con Meta</title><link rel="stylesheet" href="/crm/app.css">' . ($bien ? '<meta http-equiv="refresh" content="1;url=' . $u . '">' : '') . '</head><body class="fuera-crm"><main><div class="entrar"><h1>' . ($bien ? 'Conectado con Facebook' : 'No se ha conectado') . '</h1><p>' . htmlspecialchars($m) . '</p><p><a class="btn" href="' . $u . '">Seguir en el CRM</a></p></div></main></body></html>';
