<?php
// Páginas que ve el cliente (valoración, agenda, ficha del piso, dossier). Usan la plantilla de la web que genera gen.py (crm/_plantilla.html).
declare(strict_types=1);
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(403); exit; }
require_once __DIR__ . '/_lib.php'; require_once __DIR__ . '/_valorar.php'; require_once __DIR__ . '/_guia.php'; require_once __DIR__ . '/_proceso.php'; require_once __DIR__ . '/_publicar.php';
function h($t): string { return htmlspecialchars((string)$t, ENT_QUOTES); }
function eur($n): string { return number_format((float)$n, 0, ',', '.') . ' €'; }
function vista(string $titulo, string $desc, string $cuerpo, string $ruta, bool $indexar = false, int $codigo = 200): never {
    http_response_code($codigo); header('Content-Type: text/html; charset=utf-8'); if (!$indexar) header('X-Robots-Tag: noindex, nofollow'); header('Cache-Control: ' . ($indexar ? 'public, max-age=300' : 'no-store'));
    $t = (string)file_get_contents(__DIR__ . '/_plantilla.html');
    echo strtr($t, ['%%TITULO%%' => h($titulo), '%%DESC%%' => h($desc), '%%CUERPO%%' => $cuerpo, '/%%RUTA%%/' => h($ruta), 'content="noindex,follow"' => $indexar ? 'content="index,follow"' : 'content="noindex,nofollow"']); exit;
}
function vista_no(string $m): never { vista('No disponible | Inmobiliaria de Toledo', '', '<section class="cab-zona"><h1>Este enlace no está disponible</h1><p>' . h($m) . '</p><p><a class="btn" href="/">Ir a la web</a></p></section>', '/', false, 404); }
function vista_bd(): PDO { $p = crm_bd(); val_tablas($p); val_tablas_extra($p); val_tabla_notariado($p); val_tablas_revision($p); proc_tablas($p); pub_tablas($p); return $p; }
// Enlace personal del cliente (32 caracteres al azar). Frena a quien prueba enlaces.
function vista_proceso(): array {
    vista_bd(); $t = (string)($_GET['t'] ?? ''); if (!preg_match('/^[a-f0-9]{32}$/', $t) || crm_frenar('vis:' . crm_ip(), 40, 600)) vista_no('Comprueba que has copiado el enlace entero.');
    $s = crm_bd()->prepare('SELECT * FROM procesos WHERE token=?'); $s->execute([$t]); $x = $s->fetch(); if (!$x) { crm_intento('vis:' . crm_ip()); vista_no('Comprueba que has copiado el enlace entero.'); }
    $s = crm_bd()->prepare('SELECT id,nombre,responsable FROM contactos WHERE id=?'); $s->execute([$x['contacto_id']]); return [$x, $s->fetch() ?: [], $x['inmueble_id'] ? proc_inm((int)$x['inmueble_id']) : null];
}
function vista_ficha(array $i, string $fotoBase, string $lado): string {
    $j = pub_json($i); $n = count($j['fotos']); $f = '';
    for ($k = 1; $k <= $n; $k++) $f .= '<img src="' . h($fotoBase . $k) . '" alt="' . h($j['titulo']) . " · foto $k\" loading=\"" . ($k < 3 ? 'eager' : 'lazy') . '">';
    $r = [['Superficie construida', $i['m2'] ? $i['m2'] . ' m²' : ''], ['Habitaciones', $i['hab']], ['Baños', $i['banos']], ['Planta', $j['planta']], ['Estado', ['reformar' => 'A reformar', 'bueno' => 'Buen estado', 'reformado' => 'Reformado', 'nuevo' => 'Obra nueva'][$i['conservacion']] ?? ''], ['Año de construcción', $i['ano'] ?? '']];
    foreach (['ascensor' => 'Ascensor', 'garaje' => 'Garaje', 'terraza' => 'Terraza', 'piscina' => 'Piscina', 'trastero' => 'Trastero', 'exterior' => 'Exterior'] as $k => $t) if ($i[$k]) $r[] = [$t, 'Sí'];
    $r[] = ['Certificado energético', $i['certificado'] === '' ? '' : (strlen($i['certificado']) === 1 ? 'Letra ' . $i['certificado'] : CERT[$i['certificado']])];
    $tb = ''; foreach ($r as [$a, $b]) if ((string)$b !== '') $tb .= '<tr><th>' . h($a) . '</th><td>' . h($b) . '</td></tr>';
    return '<article class="ficha"><h1>' . h($j['titulo']) . '</h1><p class="ficha-zona">' . h($i['zona']) . ($i['estado'] === 'reservado' ? ' · <b>Reservado</b>' : '') . '</p><p class="ficha-precio">' . eur($i['precio']) . ($i['operacion'] === 'alquiler' ? ' al mes' : '') . '</p><div class="galeria">' . ($f ?: '<div class="sin-foto">Fotos próximamente</div>')
        . '</div><div class="ficha-cols"><div><h2>Descripción</h2><p>' . nl2br(h($i['descripcion'])) . '</p><h2>Características</h2><table class="carac">' . $tb . '</table><p class="ref">Referencia: ' . h($i['ref']) . '</p></div><aside class="contactar">' . $lado . '</aside></div></article>';
}
function vista_foto(array $i, int $n): never { $l = pub_fotos((int)$i['id']); if (!isset($l[$n - 1])) { http_response_code(404); exit; } header('Content-Type: image/jpeg'); header('Cache-Control: public, max-age=3600'); readfile($l[$n - 1]); exit; }
