<?php
// CRM · Informe de valoración para el cliente (v3: documento por páginas, ~20 págs., con datos oficiales).
// Enlace del cliente: /informe/<token>/ (con fotos) o /informe/<token>/sin-fotos/  ·  Vista previa con sesión: /crm/informe.php?id=<n>[&f=sinfotos]
// Imágenes: ?foto=001.jpg · ?mapa=parcela|zona (plano catastral y foto aérea, en caché).
declare(strict_types=1);
require __DIR__ . '/_lib.php';
require __DIR__ . '/_valorar.php';
require __DIR__ . '/_oficiales.php';
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: strict-origin-when-cross-origin');

function no(int $c, string $m): never { http_response_code($c); header('Content-Type: text/html; charset=utf-8'); echo '<!doctype html><meta charset="utf-8"><title>Informe</title><p style="font:16px Arial;padding:30px">' . htmlspecialchars($m) . ' <a href="/">Ir a la web</a></p>'; exit; }
if (!crm_es_https()) no(403, 'Este informe solo se puede ver con conexión segura.');
$p = crm_bd(); val_tablas($p); val_tablas_extra($p); val_tabla_notariado($p); val_tablas_revision($p);
$borrador = false; $tok = '';
if (!empty($_GET['t'])) {
    $tok = preg_replace('/[^a-f0-9]/', '', (string)$_GET['t']);
    if (strlen($tok) !== 32 || crm_frenar('inf:' . crm_ip(), 60, 600)) no(404, 'Informe no encontrado.');
    $s = $p->prepare('SELECT id, instantanea FROM valoraciones WHERE token=? AND emitida IS NOT NULL'); $s->execute([$tok]); $row = $s->fetch();
    if (!$row) { crm_intento('inf:' . crm_ip()); no(404, 'Informe no encontrado o retirado.'); }
    $d = json_decode((string)$row['instantanea'], true); $vid = (int)$row['id'];
} else {
    $u = crm_usuario(); if (!$u) no(401, 'Entra en el CRM para ver la vista previa.');
    $vid = (int)($_GET['id'] ?? 0); $d = val_datos($vid); if (!$d || !ve_fila($u, $d['inmueble'])) no(404, 'No existe esa valoración.');
    $d['zona'] = val_zona($d['inmueble']); $d['agente'] = $u; $d['emitida'] = crm_ahora(); $d['tendencia'] = val_tendencia($d['zona'], $d['inmueble']); $d['zonas'] = val_zonas_lista();
    $d['notariado'] = val_notariado($d['zona']); $d['oficiales'] = ine_resumen(ine_datos());
    $borrador = true;
}
$cat = json_decode((string)($d['valoracion']['catastro'] ?? ''), true) ?: [];
$base = $tok ? '/informe/' . $tok . '/' : '/crm/informe.php?id=' . $vid . '&';

// ---------- Imágenes ----------
if (isset($_GET['foto'])) {
    $f = basename((string)$_GET['foto']);
    $ruta = crm_privado() . '/fotos-valoraciones/' . $vid . '/' . $f;
    if (!preg_match('/^\d{3}\.jpg$/', $f) || !is_file($ruta)) { http_response_code(404); exit; }
    $et = '"' . md5($ruta . filemtime($ruta) . filesize($ruta)) . '"';
    header('Cache-Control: private, no-cache'); header('ETag: ' . $et); // al cambiar la portada, el navegador no enseña la foto vieja
    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $et) { http_response_code(304); exit; }
    header('Content-Type: image/jpeg'); readfile($ruta); exit;
}
if (isset($_GET['mapa'])) {
    $capa = $_GET['mapa'] === 'zona' ? 'zona' : 'parcela';
    $f = !empty($cat['lat']) ? val_mapa((float)$cat['lat'], (float)$cat['lon'], $capa) : null;
    if (!$f) { http_response_code(404); exit; }
    header('Content-Type: image/png'); header('Cache-Control: private, max-age=604800'); readfile($f); exit;
}

// ---------- Visitas del cliente (solo enlace con token; no cuentan los robots que generan la vista previa de WhatsApp) ----------
$ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
if ($tok && !preg_match('/whatsapp|facebookexternalhit|facebot|bot|crawl|spider|preview|telegram|slack|discord|curl|wget|python/i', $ua)) {
    $p->prepare('INSERT INTO informe_visitas VALUES (?,?,?,?)')->execute([$vid, crm_ahora(), crm_ip(), (string)($_GET['f'] ?? '')]);
    $p->prepare('UPDATE valoraciones SET vistas=vistas+1, ultima_vista=? WHERE id=?')->execute([crm_ahora(), $vid]);
    $s = $p->prepare('SELECT vistas FROM valoraciones WHERE id=?'); $s->execute([$vid]);
    if ((int)$s->fetchColumn() === 1) {
        $v0 = $d['valoracion'];
        $p->prepare('INSERT INTO actividades (creado,contacto_id,inmueble_id,tipo,texto,fecha,hecha) VALUES (?,?,?,\'llamada\',?,?,0)')
          ->execute([crm_ahora(), $v0['cliente_id'] ?: null, $v0['inmueble_id'], 'Ha abierto su informe de valoración por primera vez. Llamar hoy: resolver dudas y ofrecer la visita para actualizarlo.', date('Y-m-d')]);
        if ($v0['cliente_id']) $p->prepare('UPDATE contactos SET proxima_accion=\'Llamar: ha abierto su informe de valoración\', proxima_fecha=?, actualizado=? WHERE id=?')->execute([date('Y-m-d'), crm_ahora(), $v0['cliente_id']]);
    }
}

// ---------- Datos ----------
$fotos = val_fotos($vid);
$conFotos = ($_GET['f'] ?? '') !== 'sinfotos' && $fotos;
$E = json_decode((string)@file_get_contents(__DIR__ . '/_empresa.json'), true) ?: ['MARCA' => 'Inmobiliaria de Toledo'];
$v = $d['valoracion']; $s = $d['inmueble']; $c = $d['calculo']; $z = $d['zona'] ?? null; $cli = $d['cliente'] ?? null; $ag = $d['agente'] ?? [];
$T = $d['tendencia'] ?? null; $O = $d['oficiales'] ?? null; $N = $d['notariado'] ?? null;
$h = fn($x) => htmlspecialchars((string)$x, ENT_QUOTES, 'UTF-8');
$eur = fn($n) => $n === null || $n === '' ? '—' : number_format((float)$n, 0, ',', '.') . ' €';
$num = fn($n, $dec = 0) => number_format((float)$n, $dec, ',', '.');
$pct = fn($n) => $n === null ? '—' : (($n > 0 ? '+' : '') . number_format((float)$n, 1, ',', '.') . ' %');
$calle = fn($x) => trim(preg_replace('/[\s,]*(n[º°o]\.?\s*)?\d.*$/u', '', (string)$x), " ,") ?: '—';
$MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
$fecha = function ($f) use ($MESES) { if (!$f) return ''; $t = strtotime((string)$f); return date('j', $t) . ' de ' . $MESES[(int)date('n', $t) - 1] . ' de ' . date('Y', $t); };
$per = function (string $k, bool $corto = false) use ($MESES) { // «2026-10» → «octubre de 2026» / «oct 26»; «2026-T3» → «3.º trimestre de 2026»
    if (preg_match('/^(\d{4})-T(\d)$/', $k, $m)) return $corto ? 'T' . $m[2] . ' ' . substr($m[1], 2) : $m[2] . '.º trimestre de ' . $m[1];
    [$a, $mm] = array_map('intval', explode('-', $k)); $n = $MESES[$mm - 1]; return $corto ? mb_substr($n, 0, 3) . ' ' . substr((string)$a, 2) : $n . ' de ' . $a; };
$TI = CRM_TIPOS_INM; $FU = VAL_FUENTES; $CO = ['reformar' => 'A reformar', 'bueno' => 'Buen estado', 'reformado' => 'Reformado', 'nuevo' => 'Obra nueva'];
$usados = array_values(array_filter($c['filas'], fn($r) => (int)($r['incluido'] ?? 1) === 1 && empty($r['atipico'])));
$fuera = array_values(array_filter($c['filas'], fn($r) => !((int)($r['incluido'] ?? 1) === 1 && empty($r['atipico']))));
$fiab = ['alta' => 'Alta', 'media' => 'Media', 'baja' => 'Baja'][$c['fiabilidad'] ?? ''] ?? '—';
$completo = !empty($c['suficiente']);
$salida = $v['precio_salida'] ?: ($c['valor'] ? (int)(min(round($c['valor'] * 1.04 / 1000) * 1000, $c['max'] ?? PHP_INT_MAX)) : null);
$extras = array_values(array_filter(array_map(fn($k, $t) => !empty($s[$k]) ? $t : null, ['ascensor', 'garaje', 'terraza', 'piscina', 'trastero', 'exterior'], ['Ascensor', 'Garaje', 'Terraza', 'Piscina', 'Trastero', 'Exterior'])));
$ref = 'VAL-' . date('Y', strtotime((string)$d['emitida'])) . '-' . str_pad((string)$v['id'], 4, '0', STR_PAD_LEFT);
$finalidad = ['venta' => 'Fijar el precio de venta', 'alquiler' => 'Fijar la renta de alquiler', 'herencia' => 'Herencia o reparto', 'divorcio' => 'Divorcio o liquidación', 'otra' => 'Otra'][$v['finalidad']] ?? '';
$web = rtrim(preg_match('#^https?://#', (string)($E['DOMINIO'] ?? '')) ? $E['DOMINIO'] : 'https://' . ($E['DOMINIO'] ?? 'www.inmobiliariadetoledo.com'), '/');
$webTxt = preg_replace('#^https?://#', '', $web);
$urlZona = val_url_zona($z);
$zonaNom = $z['nombre'] ?? ($s['zona'] ?: 'la zona');
$titulo = ($TI[$s['tipo']] ?? 'Vivienda') . ' en ' . ($s['zona'] ?: $s['direccion']);
$cliNom = $cli ? trim($cli['nombre'] . ' ' . $cli['apellidos']) : '';
$mediaBruta = $usados ? array_sum(array_column($usados, 'eur_m2')) / count($usados) : null;
$valCat = $v['valor_catastral'] ?? null;
$hayMapa = !empty($cat['mapa']);
$utm = fn(string $url, string $donde) => $url . (str_contains($url, '?') ? '&' : '?') . 'utm_source=informe&utm_medium=whatsapp&utm_campaign=valoracion&utm_content=' . rawurlencode($donde);
$img = fn(string $que) => $tok ? $base . $que : $base . str_replace(['foto/', 'mapa/', '.png'], ['foto=', 'mapa=', ''], $que);
$enlFormato = $tok ? ($conFotos ? $base . 'sin-fotos/' : $base) : ($base . 'f=' . ($conFotos ? 'sinfotos' : 'fotos'));
$portada = $conFotos ? $img('foto/' . $fotos[0]) : ($hayMapa ? $img('mapa/parcela.png') : '');
$ogImg = $tok && $portada ? $web . $portada : $web . '/assets/img/logo.png';

// ---------- Gráficos (SVG hecho en el servidor: igual en el móvil, en pantalla y al imprimir) ----------
$ROJO = '#C60B12'; $OSC = '#1E130D'; $SUBE = '#1d7a3a'; $GRIS = '#8a807b'; $CLARO = '#d9cfcb';
function t(float $x, float $y, string $s, string $a = ''): string { return '<text x="' . round($x, 1) . '" y="' . round($y, 1) . '" ' . $a . '>' . htmlspecialchars($s, ENT_QUOTES, 'UTF-8') . '</text>'; }
function nf($n, int $d = 0): string { return number_format((float)$n, $d, ',', '.'); }

// Barras mensuales. $series = [nombre => [periodo => valor]] (apiladas si hay varias)
function g_barras(array $series, array $col, callable $etq, int $H = 260): string {
    $ks = array_keys(reset($series)); $n = count($ks); if (!$n) return '';
    $tot = array_map(fn($k) => array_sum(array_map(fn($s) => $s[$k] ?? 0, $series)), $ks); $mx = (max($tot) * 1.12) ?: 1;
    $W = 700; $L = 46; $B = 46; $bw = ($W - $L - 10) / $n;
    $o = '<svg viewBox="0 0 ' . $W . ' ' . $H . '" width="100%" role="img">';
    for ($g = 0; $g <= 4; $g++) { $y = 10 + ($H - 10 - $B) * (1 - $g / 4); $o .= '<line x1="' . $L . '" x2="' . $W . '" y1="' . round($y) . '" y2="' . round($y) . '" stroke="#eee"/>' . t($L - 5, $y + 4, nf($mx * $g / 4), 'font-size="10" fill="#888" text-anchor="end"'); }
    foreach ($ks as $i => $k) {
        $y0 = $H - $B; $x = $L + $i * $bw + $bw * .15;
        foreach ($series as $nom => $sv) { $hgt = ($H - 10 - $B) * ($sv[$k] ?? 0) / $mx; $o .= '<rect x="' . round($x, 1) . '" y="' . round($y0 - $hgt, 1) . '" width="' . round($bw * .7, 1) . '" height="' . round($hgt, 1) . '" fill="' . $col[$nom] . '"/>'; $y0 -= $hgt; }
        $st = max(1, (int)ceil($n / 12)); if ($i % $st === 0 || ($i === $n - 1 && ($n - 1) % $st >= $st / 2 + .5)) $o .= t($x + $bw * .35, $H - $B + 16, $etq($k), 'font-size="10" fill="#666" text-anchor="middle"');
    }
    return $o . '</svg>';
}
// Líneas. $series = [nombre => [periodo => valor]]
function g_lineas(array $series, array $col, callable $etq, int $H = 260, string $suf = ''): string {
    $ks = []; foreach ($series as $sv) $ks = array_merge($ks, array_keys($sv)); $ks = array_values(array_unique($ks)); sort($ks); $n = count($ks); if ($n < 2) return '';
    $vals = []; foreach ($series as $sv) $vals = array_merge($vals, array_values($sv)); $mn = min($vals); $mx = max($vals); $pad = (($mx - $mn) * .12) ?: 1; $mn -= $pad; $mx += $pad;
    $W = 700; $L = 56; $R = 80; $B = 50; $sx = fn($i) => $L + ($W - $L - $R) * $i / ($n - 1); $sy = fn($y) => 12 + ($H - 12 - $B) * (1 - ($y - $mn) / ($mx - $mn));
    $o = '<svg viewBox="0 0 ' . $W . ' ' . $H . '" width="100%" role="img">';
    for ($g = 0; $g <= 4; $g++) { $yy = $mn + ($mx - $mn) * $g / 4; $o .= '<line x1="' . $L . '" x2="' . ($W - $R) . '" y1="' . round($sy($yy)) . '" y2="' . round($sy($yy)) . '" stroke="#eee"/>' . t($L - 6, $sy($yy) + 4, nf($yy, $mx < 500 ? 1 : 0) . $suf, 'font-size="10" fill="#888" text-anchor="end"'); }
    foreach ($ks as $i => $k) if ($i % max(1, (int)ceil($n / 10)) === 0 || $i === $n - 1) $o .= t($sx($i), $H - $B + 16, $etq($k), 'font-size="10" fill="#666" text-anchor="middle"');
    $lx = $L;
    foreach ($series as $nom => $sv) {
        $pts = []; foreach ($ks as $i => $k) if (isset($sv[$k])) $pts[] = [$sx($i), $sy($sv[$k]), $sv[$k]];
        if (!$pts) continue; $dp = ''; foreach ($pts as $j => $q) $dp .= ($j ? ' L' : 'M') . round($q[0], 1) . ' ' . round($q[1], 1);
        $o .= '<path d="' . $dp . '" fill="none" stroke="' . $col[$nom] . '" stroke-width="3" stroke-linejoin="round"/>';
        foreach ($pts as $q) $o .= '<circle cx="' . round($q[0], 1) . '" cy="' . round($q[1], 1) . '" r="3.2" fill="' . $col[$nom] . '"/>';
        $u = end($pts); $o .= t($u[0] + 7, $u[1] + 4, nf($u[2], $u[2] < 500 ? 1 : 0) . $suf, 'font-size="11.5" font-weight="700" fill="' . $col[$nom] . '"');
        if (count($series) > 1) { $o .= '<rect x="' . $lx . '" y="' . ($H - 14) . '" width="14" height="4" fill="' . $col[$nom] . '"/>' . t($lx + 19, $H - 9, $nom, 'font-size="11" fill="#333"'); $lx += 30 + mb_strlen($nom) * 6.6; }
    }
    return $o . '</svg>';
}
// Anillo con leyenda. $dat = [nombre => valor]
function g_anillo(array $dat, array $colores, string $centro, string $sub): string {
    $dat = array_filter($dat); $tot = array_sum($dat); if (!$tot) return ''; $a0 = -M_PI / 2; $i = 0; $o = '<svg viewBox="0 0 520 200" width="100%" role="img">';
    foreach ($dat as $k => $n) {
        $a1 = $a0 + 2 * M_PI * $n / $tot; $col = $colores[$i % count($colores)];
        $o .= $n >= $tot ? '<circle cx="100" cy="100" r="70" fill="none" stroke="' . $col . '" stroke-width="32"/>'
            : '<path d="M' . round(100 + 70 * cos($a0), 2) . ' ' . round(100 + 70 * sin($a0), 2) . ' A70 70 0 ' . ($a1 - $a0 > M_PI ? 1 : 0) . ' 1 ' . round(100 + 70 * cos($a1), 2) . ' ' . round(100 + 70 * sin($a1), 2) . '" fill="none" stroke="' . $col . '" stroke-width="32"/>';
        $o .= '<rect x="205" y="' . (30 + $i * 28) . '" width="14" height="14" rx="3" fill="' . $col . '"/>' . t(226, 42 + $i * 28, $k . ': ' . nf($n) . ' (' . nf($n / $tot * 100, 1) . ' %)', 'font-size="14" fill="#333"');
        $a0 = $a1; $i++;
    }
    return $o . t(100, 104, $centro, 'font-size="21" font-weight="800" fill="#1E130D" text-anchor="middle"') . t(100, 122, $sub, 'font-size="10" fill="#666" text-anchor="middle"') . '</svg>';
}

// Termómetro: dónde cae el valor y el precio de salida dentro del mercado.
$termo = '';
if ($c['valor'] && !empty($c['min'])) {
    $lo = $c['min'] * 0.9; $hi = $c['max'] * 1.1; $X0 = 20; $X1 = 680; $sc = fn($x) => $X0 + ($X1 - $X0) * ($x - $lo) / max(1, $hi - $lo);
    $termo = '<svg viewBox="0 0 700 140" width="100%" role="img"><defs><linearGradient id="gt" x1="0" x2="1"><stop offset="0" stop-color="' . $SUBE . '"/><stop offset=".5" stop-color="#e3b22b"/><stop offset="1" stop-color="' . $ROJO . '"/></linearGradient></defs>'
        . '<rect x="' . $X0 . '" y="44" width="' . ($X1 - $X0) . '" height="18" rx="9" fill="url(#gt)"/>'
        . '<rect x="' . round($sc($c['min'])) . '" y="40" width="' . round($sc($c['max']) - $sc($c['min'])) . '" height="26" rx="6" fill="none" stroke="' . $OSC . '" stroke-width="2"/>'
        . t($X0, 14, 'Se vende rápido', 'font-size="12" fill="' . $SUBE . '" font-weight="700"') . t(($sc($c['min']) + $sc($c['max'])) / 2, 14, 'Precio de mercado', 'font-size="12" fill="' . $OSC . '" font-weight="700" text-anchor="middle"')
        . t($X1, 14, 'Tarda y acaba bajando', 'font-size="12" fill="' . $ROJO . '" font-weight="700" text-anchor="end"')
        . t($sc($c['min']), 84, nf($c['min']) . ' €', 'font-size="11" fill="#555" text-anchor="middle"') . t($sc($c['max']), 84, nf($c['max']) . ' €', 'font-size="11" fill="#555" text-anchor="middle"');
    $xv = $sc($c['valor']);
    $termo .= '<path d="M' . round($xv - 8) . ' 24 L' . round($xv + 8) . ' 24 L' . round($xv) . ' 40 Z" fill="' . $OSC . '"/>' . t($xv, 108, 'Valor ' . nf($c['valor']) . ' €', 'font-size="13" font-weight="800" fill="' . $OSC . '" text-anchor="middle"');
    if ($salida) $termo .= '<circle cx="' . round($sc($salida)) . '" cy="53" r="8" fill="#fff" stroke="' . $ROJO . '" stroke-width="4"/>' . t($sc($salida), 130, '○ Salida recomendada ' . nf($salida) . ' €', 'font-size="12" font-weight="700" fill="' . $ROJO . '" text-anchor="middle"');
    $termo .= '</svg>';
}

// Tendencia de precios de la zona.
$tend = ''; $tendTxt = ''; $tendClase = 'est'; $vs = []; $ini = 0;
if ($T && !empty($T['puntos']) && count($T['puntos']) >= 2) {
    $pts = $T['puntos']; $ks = array_keys($pts); $vs = array_values($pts); $n = count($vs);
    $mn = min($vs) * 0.97; $mx = max($vs) * 1.03; $W = 700; $H = 270; $L = 56; $R = 20; $TT = 20; $B = 40;
    $sx = fn($i) => $L + ($W - $L - $R) * ($n > 1 ? $i / ($n - 1) : .5); $sy = fn($y) => $TT + ($H - $TT - $B) * (1 - ($y - $mn) / max(1, $mx - $mn));
    $col = ($T['direccion'] ?? 'estable') === 'sube' ? $SUBE : (($T['direccion'] ?? '') === 'baja' ? $ROJO : $GRIS);
    $tend = '<svg viewBox="0 0 ' . $W . ' ' . $H . '" width="100%" role="img"><defs><linearGradient id="ga" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' . $col . '" stop-opacity=".28"/><stop offset="1" stop-color="' . $col . '" stop-opacity="0"/></linearGradient></defs>';
    for ($g = 0; $g <= 4; $g++) { $yy = $mn + ($mx - $mn) * $g / 4; $tend .= '<line x1="' . $L . '" x2="' . ($W - $R) . '" y1="' . round($sy($yy)) . '" y2="' . round($sy($yy)) . '" stroke="#eee"/>' . t($L - 6, $sy($yy) + 4, nf($yy), 'font-size="10" fill="#888" text-anchor="end"'); }
    $linea = ''; foreach ($vs as $i => $y) $linea .= ($i ? ' L' : 'M') . round($sx($i), 1) . ' ' . round($sy($y), 1);
    $racha = (int)($T['racha'] ?? 0); $ini = max(0, $n - 1 - $racha);
    $tend .= '<path d="' . $linea . ' L' . round($sx($n - 1), 1) . ' ' . ($H - $B) . ' L' . $L . ' ' . ($H - $B) . ' Z" fill="url(#ga)"/><path d="' . $linea . '" fill="none" stroke="#bdb3ae" stroke-width="2.5"/>';
    if ($T['suficiente'] && $racha) { $tr = ''; for ($i = $ini; $i < $n; $i++) $tr .= ($i === $ini ? 'M' : ' L') . round($sx($i), 1) . ' ' . round($sy($vs[$i]), 1); $tend .= '<path d="' . $tr . '" fill="none" stroke="' . $col . '" stroke-width="4" stroke-linecap="round"/>'; }
    foreach ($vs as $i => $y) {
        $tend .= '<circle cx="' . round($sx($i), 1) . '" cy="' . round($sy($y), 1) . '" r="' . ($i === $n - 1 ? 6 : 3.5) . '" fill="' . ($i >= $ini && $T['suficiente'] ? $col : '#bdb3ae') . '" stroke="#fff" stroke-width="1.5"/>';
        if ($i % max(1, (int)ceil($n / 8)) === 0 || $i === $n - 1) $tend .= t($sx($i), $H - $B + 18, $per($ks[$i], true), 'font-size="10" fill="#666" text-anchor="middle"');
    }
    $tend .= t($sx($n - 1) - 8, $sy($vs[$n - 1]) - 12, nf($vs[$n - 1]) . ' €/m²', 'font-size="13" font-weight="800" fill="' . $col . '" text-anchor="end"') . '</svg>';
    if ($T['suficiente']) {
        $tendClase = ['sube' => 'sube', 'baja' => 'baja'][$T['direccion']] ?? 'est';
        $mesesTxt = $racha === 1 ? '1 mes' : $racha . ' meses';
        $tendTxt = ['sube' => '▲ El precio en ' . $zonaNom . ' lleva SUBIENDO ' . $mesesTxt . ' seguidos', 'baja' => '▼ El precio en ' . $zonaNom . ' lleva BAJANDO ' . $mesesTxt . ' seguidos',
            'estable' => '▬ El precio en ' . $zonaNom . ' lleva ESTABLE ' . $mesesTxt][$T['direccion']];
    }
}
$varsvg = '';
if ($T && $T['suficiente'] && ($vv = array_filter(['3 meses' => $T['var3'], '6 meses' => $T['var6'], '12 meses' => $T['var12']], fn($x) => $x !== null))) {
    $m = max(1, max(array_map('abs', $vv))); $i = 0; $varsvg = '<svg viewBox="0 0 700 ' . (count($vv) * 44 + 6) . '" width="100%" role="img">';
    foreach ($vv as $k => $x) { $y = 6 + $i * 44; $w = 220 * abs($x) / $m; $cx = 350;
        $varsvg .= t(0, $y + 22, 'Variación en ' . $k, 'font-size="14" fill="#555"') . '<line x1="' . $cx . '" x2="' . $cx . '" y1="' . $y . '" y2="' . ($y + 34) . '" stroke="#ccc"/>'
            . '<rect x="' . round($x >= 0 ? $cx : $cx - $w) . '" y="' . ($y + 7) . '" width="' . round(max(2, $w)) . '" height="22" rx="4" fill="' . ($x > 0.25 ? $SUBE : ($x < -0.25 ? $ROJO : $GRIS)) . '"/>'
            . t($x >= 0 ? $cx + $w + 8 : $cx - $w - 8, $y + 24, ($x > 0 ? '+' : '') . nf($x, 1) . ' %', 'font-size="15" font-weight="800" fill="' . $OSC . '"' . ($x < 0 ? ' text-anchor="end"' : '')); $i++; }
    $varsvg .= '</svg>';
}

// Comparativa de €/m².
$comp = '';
$barras = array_filter(['Su vivienda (valoración)' => $c['eur_m2'] ?: null, 'Media de los testigos (sin ajustar)' => $mediaBruta ? (int)round($mediaBruta) : null,
    'Media publicada de la zona (oferta)' => $z['venta'] ?? null, 'Precio real escriturado (Notariado)' => $N['eur_m2'] ?? null]);
if (count($barras) >= 2) {
    $m = max($barras) * 1.12; $i = 0; $cols = [$ROJO, $CLARO, $OSC, '#a76400'];
    $comp = '<svg viewBox="0 0 700 ' . (count($barras) * 50 + 4) . '" width="100%" role="img">';
    foreach ($barras as $k => $x) { $y = 4 + $i * 50; $w = (int)round(330 * $x / $m);
        $comp .= t(0, $y + 26, $k, 'font-size="12.5" fill="#333"') . '<rect x="250" y="' . ($y + 9) . '" width="' . $w . '" height="26" rx="4" fill="' . $cols[$i] . '"/>' . t(258 + $w, $y + 27, nf($x) . ' €/m²', 'font-size="13.5" font-weight="700" fill="' . $OSC . '"'); $i++; }
    $comp .= '</svg>';
}

// Nube de testigos.
$nube = '';
if (count($usados) >= 3 && $s['m2'] && $c['eur_m2']) {
    $xs = array_merge(array_column($usados, 'm2'), [$s['m2']]); $ys = array_merge(array_column($usados, 'eur_m2_hom'), [$c['eur_m2']]);
    $x0 = min($xs) * .9; $x1 = max($xs) * 1.08; $y0 = min($ys) * .93; $y1 = max($ys) * 1.05; $W = 700; $H = 300; $L = 60; $B = 40;
    $sx = fn($x) => $L + ($W - $L - 20) * ($x - $x0) / max(1, $x1 - $x0); $sy = fn($y) => 14 + ($H - 14 - $B) * (1 - ($y - $y0) / max(1, $y1 - $y0));
    $nube = '<svg viewBox="0 0 ' . $W . ' ' . $H . '" width="100%" role="img">';
    for ($g = 0; $g <= 4; $g++) { $yy = $y0 + ($y1 - $y0) * $g / 4; $xx = $x0 + ($x1 - $x0) * $g / 4;
        $nube .= '<line x1="' . $L . '" x2="' . ($W - 20) . '" y1="' . round($sy($yy)) . '" y2="' . round($sy($yy)) . '" stroke="#eee"/>' . t($L - 6, $sy($yy) + 4, nf($yy), 'font-size="10" fill="#888" text-anchor="end"') . t($sx($xx), $H - $B + 16, nf($xx) . ' m²', 'font-size="10" fill="#888" text-anchor="middle"'); }
    $nube .= '<line x1="' . $L . '" x2="' . ($W - 20) . '" y1="' . round($sy($c['eur_m2'])) . '" y2="' . round($sy($c['eur_m2'])) . '" stroke="' . $ROJO . '" stroke-dasharray="5 4"/>';
    foreach ($usados as $i => $r) $nube .= '<circle cx="' . round($sx($r['m2']), 1) . '" cy="' . round($sy($r['eur_m2_hom']), 1) . '" r="9" fill="' . $OSC . '" fill-opacity=".78"/>' . t($sx($r['m2']), $sy($r['eur_m2_hom']) + 3.5, (string)($i + 1), 'font-size="9" fill="#fff" text-anchor="middle" font-weight="700"');
    $nube .= '<circle cx="' . round($sx($s['m2']), 1) . '" cy="' . round($sy($c['eur_m2']), 1) . '" r="13" fill="' . $ROJO . '" stroke="#fff" stroke-width="3"/>' . t($sx($s['m2']) + 17, $sy($c['eur_m2']) + 22, 'Su vivienda', 'font-size="12.5" font-weight="800" fill="' . $ROJO . '"')
        . t($W - 20, $H - 4, 'Superficie construida', 'font-size="10" fill="#888" text-anchor="end"') . t(0, 10, '€/m² ajustado', 'font-size="10" fill="#888"') . '</svg>';
}

// Barras de cada testigo ajustado.
$svgT = '';
if ($usados && $c['eur_m2']) {
    $vals = array_column($usados, 'eur_m2_hom'); $refs = array_filter([$c['eur_m2'], $z['venta'] ?? null]);
    $mx = max(array_merge($vals, $refs)) * 1.04; $lo = floor(min(array_merge($vals, $refs)) * 0.88 / 100) * 100; $W = 700; $fh = 22; $H = count($usados) * $fh + 48; $x0 = 200;
    $sc = fn($v) => $x0 + ($W - $x0 - 54) * max(0, $v - $lo) / max(1, $mx - $lo);
    $svgT = '<svg viewBox="0 0 ' . $W . ' ' . $H . '" width="100%" role="img">';
    foreach ($usados as $i => $r) { $y = 10 + $i * $fh;
        $svgT .= t($x0 - 6, $y + 14, ($i + 1) . '. ' . mb_strimwidth($calle($r['direccion']), 0, 26, '…'), 'font-size="11" text-anchor="end" fill="#555"')
            . '<rect x="' . $x0 . '" y="' . ($y + 3) . '" width="' . round($sc($r['eur_m2_hom']) - $x0) . '" height="15" rx="2" fill="' . ($r['tipo_precio'] === 'cierre' ? $OSC : '#cbbfba') . '"/>' . t($sc($r['eur_m2_hom']) + 4, $y + 14, nf($r['eur_m2_hom']), 'font-size="10.5" fill="#333"'); }
    $yb = 10 + count($usados) * $fh;
    $svgT .= '<line x1="' . round($sc($c['eur_m2'])) . '" x2="' . round($sc($c['eur_m2'])) . '" y1="4" y2="' . $yb . '" stroke="' . $ROJO . '" stroke-width="2.5"/>' . t($sc($c['eur_m2']), $yb + 15, 'Resultado ' . nf($c['eur_m2']) . ' €/m²', 'font-size="12" font-weight="800" fill="' . $ROJO . '" text-anchor="middle"');
    if (!empty($z['venta'])) $svgT .= '<line x1="' . round($sc($z['venta'])) . '" x2="' . round($sc($z['venta'])) . '" y1="4" y2="' . $yb . '" stroke="' . $OSC . '" stroke-dasharray="4 3"/>' . t($sc($z['venta']), $yb + 31, 'Media publicada de la zona ' . nf($z['venta']) . ' €/m²', 'font-size="10.5" fill="' . $OSC . '" text-anchor="middle"');
    $svgT .= '</svg>';
}

// Ranking de zonas comparables.
$rank = ''; $rankTxt = '';
if ($z && !empty($z['clave']) && ($todas = $d['zonas'] ?? [])) {
    $esBarrio = str_starts_with($z['clave'], 'toledo/');
    $grupo = array_values(array_filter($todas, fn($x) => !empty($x['venta']) && ($esBarrio ? str_starts_with($x['clave'], 'toledo/') || $x['clave'] === 'toledo' : !str_starts_with($x['clave'], 'toledo/'))));
    usort($grupo, fn($a, $b) => $b['venta'] <=> $a['venta']); $pos = array_search($z['clave'], array_column($grupo, 'clave'), true);
    if ($pos !== false && count($grupo) >= 4) {
        $desde = max(0, min($pos - 5, count($grupo) - 12)); $sel = array_slice($grupo, $desde, 12); $m = max(array_column($sel, 'venta')) * 1.1; $fh = 28;
        $rank = '<svg viewBox="0 0 700 ' . (count($sel) * $fh + 6) . '" width="100%" role="img">';
        foreach ($sel as $i => $x) { $y = 3 + $i * $fh; $yo = $x['clave'] === $z['clave']; $w = (int)round(340 * $x['venta'] / $m);
            $rank .= t(0, $y + 18, ($desde + $i + 1) . '.º ' . mb_strimwidth($x['nombre'], 0, 34, '…'), 'font-size="12.5" fill="' . ($yo ? $ROJO : '#333') . '"' . ($yo ? ' font-weight="800"' : ''))
                . '<rect x="250" y="' . ($y + 5) . '" width="' . $w . '" height="18" rx="3" fill="' . ($yo ? $ROJO : $CLARO) . '"/>' . t(256 + $w, $y + 18, nf($x['venta']) . ' €/m²', 'font-size="12" fill="' . $OSC . '"' . ($yo ? ' font-weight="800"' : '')); }
        $rank .= '</svg>'; $rankTxt = $zonaNom . ' ocupa el puesto ' . ($pos + 1) . ' de ' . count($grupo) . ($esBarrio ? ' zonas de Toledo capital' : ' municipios del entorno') . ' por precio medio publicado.';
    }
}

// Origen de los testigos.
$anillo = '';
if ($usados) { $cu = []; foreach ($usados as $r) { $k = $r['tipo_precio'] === 'cierre' ? 'Ventas cerradas' : ($FU[$r['fuente']] ?? 'Otros') . ' (oferta)'; $cu[$k] = ($cu[$k] ?? 0) + 1; } arsort($cu);
    $anillo = g_anillo($cu, [$OSC, $ROJO, '#a76400', $GRIS, $CLARO], (string)array_sum($cu), 'testigos'); }

// Datos oficiales del INE (provincia de Toledo).
$gCV = $gHip = $gHipImp = $gTit = $gIPV = '';
if ($O) {
    $gCV = g_barras(['cv' => $O['serie_cv']], ['cv' => $OSC], fn($k) => $per($k, true));
    $impMed = []; foreach ($O['serie_hip'] as $k => $n) if ($n && isset($O['serie_hip_imp'][$k])) $impMed[$k] = round($O['serie_hip_imp'][$k] * 1000 / $n);
    $gHip = g_barras(['h' => $O['serie_hip']], ['h' => $ROJO], fn($k) => $per($k, true), 220);
    $gHipImp = g_lineas(['Importe medio por hipoteca' => $impMed], ['Importe medio por hipoteca' => $OSC], fn($k) => $per($k, true), 200, ' €');
    $gTit = g_anillo($O['titulos'], [$OSC, $ROJO, '#a76400', $GRIS, $CLARO], nf(array_sum($O['titulos'])), 'viviendas');
    $gIPV = g_lineas(['Castilla-La Mancha' => $O['ipv_clm'], 'España' => $O['ipv_esp']], ['Castilla-La Mancha' => $ROJO, 'España' => $OSC], fn($k) => $per($k, true), 250);
}

// ---------- Páginas ----------
$P = []; // cada página: id, título para el índice ('' = continuación), html
$pag = function (string $id, string $tit, string $html, string $clase = '') use (&$P) { $P[] = ['id' => $id, 'tit' => $tit, 'html' => $html, 'clase' => $clase]; };
$nSec = 0;
$secc = function (string $tit, string $sub = '') use (&$nSec) { return '<header class="secc"><span class="sn">' . str_pad((string)++$nSec, 2, '0', STR_PAD_LEFT) . '</span><div><h2>' . htmlspecialchars($tit) . '</h2>' . ($sub ? '<p>' . htmlspecialchars($sub) . '</p>' : '') . '</div></header>'; };
$cont = fn(string $tit) => '<header class="secc cont"><div><h2>' . htmlspecialchars($tit) . '</h2></div></header>';
$fuente = fn(string $t) => '<p class="fuente">Fuente: ' . $t . '</p>';

// Carta e índice (el índice se rellena al final, cuando ya se sabe en qué página cae cada sección)
$pag('carta', '', '__CARTA__');

// Resumen
$h3 = $secc('Resumen', 'Lo esencial de su informe en una página');
$h3 .= '<div class="res-rango"><small>Su vivienda se mueve en el mercado entre</small><b>' . $h($eur($c['min'] ?? null)) . ' <i>y</i> ' . $h($eur($c['max'] ?? null)) . '</b>'
    . '<span>El valor exacto y el precio de salida recomendado están en la página __P_valor__, después de enseñarle de dónde salen.</span></div>'
    . ($tendTxt ? '<div class="res-tend t-' . $tendClase . '">' . $h($tendTxt) . '</div>' : '');
$h3 .= '<div class="kpis">'
    . '<div><b>' . $h($s['m2'] ? $num($s['m2']) . ' m²' : '—') . '</b><span>Superficie construida' . (!empty($cat['m2']) ? ' según Catastro' : '') . '</span></div>'
    . '<div><b>' . (int)$c['n'] . '</b><span>Viviendas comparables analizadas una a una</span></div>'
    . '<div><b>' . $h($fiab) . '</b><span>Fiabilidad del cálculo (dispersión ' . (isset($c['cv']) ? round($c['cv'] * 100) : '—') . ' %)</span></div>'
    . '<div><b>' . $h(!empty($z['venta']) ? $num($z['venta']) . ' €/m²' : '—') . '</b><span>Media publicada de ' . $h($zonaNom) . '</span></div>'
    . '<div class="' . ($T && $T['suficiente'] ? 't-' . $tendClase : '') . '"><b>' . $h($T && $T['suficiente'] ? $pct($T['var12'] ?? $T['var6'] ?? $T['var3']) : '—') . '</b><span>Variación del precio de la zona' . ($T && $T['suficiente'] ? ' en ' . ($T['var12'] !== null ? '12' : ($T['var6'] !== null ? '6' : '3')) . ' meses' : '') . '</span></div>'
    . '<div><b>' . $h($O ? $num($O['cv12']) : '—') . '</b><span>Compraventas de vivienda en la provincia en 12 meses (INE)</span></div></div>';
$h3 .= '<div class="importante"><b>Este precio puede variar cuando veamos la vivienda.</b> Lo hemos calculado con los datos oficiales de Catastro y con ' . (int)$c['n'] . ' viviendas parecidas, sin entrar en ella. La reforma, las vistas, la luz, el ruido o el estado real de la cocina y los baños pueden subirlo o bajarlo.'
    . '<a class="btn" href="#visita">¿Quiere que le hagamos una visita sin compromiso y actualicemos el informe?</a></div>';
$h3 .= '<h3>Qué contiene este informe</h3><ul class="contiene"><li>Los datos oficiales de su vivienda en <b>Catastro</b>' . ($hayMapa ? ', con plano y foto aérea' : '') . '.</li><li>El <b>mercado de su zona</b>: precios, ranking y tendencia mes a mes.</li>'
    . ($O ? '<li>El mercado de la provincia con <b>datos oficiales del INE</b>: compraventas, hipotecas, herencias y evolución de precios.</li>' : '')
    . '<li><b>' . (int)$c['n'] . ' viviendas comparables</b>, cada una con su enlace para comprobarla.</li><li>El cálculo paso a paso y <b>su valor de mercado</b> con el precio de salida recomendado.</li></ul>';
$pag('resumen', 'Resumen', $h3);

// Su vivienda
$h4 = $secc('Su vivienda', (string)$s['direccion']);
$h4 .= '<div class="ficha-grande">'
    . '<div><span>Tipo</span><b>' . $h($TI[$s['tipo']] ?? '') . '</b></div><div><span>Superficie construida</span><b>' . $h($s['m2'] ? $s['m2'] . ' m²' : '—') . '</b></div>'
    . '<div><span>Habitaciones</span><b>' . $h($s['hab'] ?: '—') . '</b></div><div><span>Baños</span><b>' . $h($s['banos'] ?: '—') . '</b></div>'
    . '<div><span>Planta</span><b>' . $h($s['planta'] ?: '—') . '</b></div><div><span>Año de construcción</span><b>' . $h(($s['ano'] ?? '') ?: '—') . '</b></div>'
    . '<div><span>Estado de conservación</span><b>' . $h($CO[$s['conservacion']] ?? '—') . '</b></div><div><span>Finalidad del informe</span><b>' . $h($finalidad) . '</b></div></div>';
$h4 .= '<h3>Lo que suma valor</h3><div class="chips">' . ($extras ? implode('', array_map(fn($x) => '<span>✓ ' . $h($x) . '</span>', $extras)) : '<span class="nada">Sin extras indicados</span>') . '</div>';
if ($portada) $h4 .= '<figure class="foto-viv"><img src="' . $h($portada) . '" alt=""><figcaption>' . ($conFotos ? 'Foto de la vivienda' : 'Situación de la parcela en el plano catastral') . '</figcaption></figure>';
$pag('vivienda', 'Su vivienda', $h4);

// Catastro: ficha oficial
$h5 = $secc('Datos oficiales de Catastro', 'Sede Electrónica de la Dirección General del Catastro');
if ($cat && !empty($cat['m2'])) {
    $h5 .= '<div class="doc-cat"><div class="doc-cab"><b>Consulta descriptiva · datos no protegidos</b><span>Consultado el ' . $h($fecha($cat['consultado'] ?? '')) . '</span></div>'
        . '<div class="doc-rc"><small>Referencia catastral</small><b>' . $h($cat['rc']) . '</b></div>'
        . '<div class="ficha-grande"><div class="ancha"><span>Localización</span><b>' . $h($cat['direccion'] ?? $s['direccion']) . '</b></div>'
        . '<div><span>Clase</span><b>Urbano</b></div><div><span>Uso principal</span><b>' . $h($cat['uso'] ?: '—') . '</b></div>'
        . '<div><span>Superficie construida</span><b>' . $h($num($cat['m2'])) . ' m²</b></div><div><span>Año de construcción</span><b>' . $h($cat['ano'] ?: '—') . '</b></div>'
        . (!empty($cat['participacion']) ? '<div><span>Coeficiente de participación</span><b>' . $h($cat['participacion']) . ' %</b></div>' : '')
        . (!empty($cat['suelo']) ? '<div><span>Superficie de la parcela</span><b>' . $h($num($cat['suelo'])) . ' m²</b></div>' : '') . '</div>';
    if (!empty($cat['construcciones'])) $h5 .= '<h3>Elementos construidos</h3><table class="mini"><tr><th>Uso</th><th>Planta</th><th class="n">Superficie</th></tr>' . implode('', array_map(fn($k) => '<tr><td>' . $h($k['uso']) . '</td><td>' . $h($k['planta']) . '</td><td class="n">' . $h($k['m2']) . ' m²</td></tr>', $cat['construcciones'])) . '</table>';
    $h5 .= '</div><div class="dos"><div class="caja-dato"><small>Valor catastral</small><b>' . ($valCat ? $h($eur($valCat)) : 'Ver recibo del IBI') . '</b>' . ($valCat && $c['valor'] ? '<span>El valor de mercado es <b>' . $h($num($c['valor'] / $valCat, 2)) . ' veces</b> el valor catastral.</span>' : '<span>No es un dato público: solo lo ve el titular.</span>') . '</div>'
        . '<div class="caja-dato"><small>Para qué sirve</small><span>El valor catastral se usa para el IBI y otros impuestos y suele estar muy por debajo del precio de mercado. No sirve para fijar el precio de venta.</span></div></div>';
    $h5 .= '<p class="nota">Compruebe estos datos en la <a href="https://www1.sedecatastro.gob.es/CYCBienInmueble/OVCConCiud.aspx?RefC=' . $h(rawurlencode(substr((string)$cat['rc'], 0, 14))) . '" target="_blank" rel="noopener">Sede Electrónica del Catastro</a>.' . ($valCat ? ' El valor catastral nos lo ha facilitado usted.' : '') . '</p>';
} else $h5 .= '<p>Todavía no hemos incorporado la consulta de Catastro de esta vivienda. La haremos en la visita.</p>';
$pag('catastro', 'Datos oficiales de Catastro', $h5);

// Catastro: plano y foto aérea
if ($hayMapa) {
    $h6 = $secc('Plano catastral y foto aérea', 'Su parcela vista desde el aire');
    $h6 .= '<figure class="mapa-grande"><img src="' . $h($img('mapa/parcela.png')) . '" alt="Plano catastral sobre foto aérea"><figcaption>Parcelas catastrales sobre la ortofoto. El punto rojo marca la parcela de su vivienda.</figcaption></figure>';
    $h6 .= '<figure class="mapa-medio"><img src="' . $h($img('mapa/zona.png')) . '" alt="Foto aérea del entorno"><figcaption>El entorno de la vivienda, unos 900 metros de ancho.</figcaption></figure>';
    $h6 .= $fuente('Cartografía de la Dirección General del Catastro · Ortofoto PNOA © Instituto Geográfico Nacional (CC BY 4.0).');
    $pag('plano', 'Plano catastral y foto aérea', $h6);
}

// Fotos (versión con fotos)
if ($conFotos) foreach (array_chunk($fotos, 6) as $i => $grupo) {
    $h7 = ($i === 0 ? $secc('Fotos de la vivienda', count($fotos) . ' fotos') : $cont('Fotos de la vivienda (continuación)'));
    $h7 .= '<div class="galeria">' . implode('', array_map(fn($f) => '<img src="' . $h($img('foto/' . $f)) . '" alt="" loading="lazy">', $grupo)) . '</div>';
    $pag('fotos' . $i, $i === 0 ? 'Fotos de la vivienda' : '', $h7);
}

// Mercado de la zona
$h8 = $secc('El mercado de ' . $zonaNom, 'Precio publicado y posición frente a las zonas de alrededor');
if (!empty($z['venta'])) $h8 .= '<div class="dato-grande"><b>' . $h($num($z['venta'])) . ' €/m²</b><span>Precio medio de la vivienda en venta en ' . $h($z['nombre']) . '</span></div>';
$h8 .= '<p>Es la media de toda la zona y no distingue estado, planta ni extras. Por eso su valoración sale de comparar con viviendas parecidas, una a una. Así queda su vivienda frente a las referencias del mercado:</p>' . $comp;
if ($rank) $h8 .= '<h3>Su zona frente a las de alrededor</h3><p>' . $h($rankTxt) . '</p>' . $rank;
$h8 .= $fuente($h($z['fuente'] ?? 'Informe de precios de idealista') . ' (precios de oferta).' . ($N ? ' Notariado: ' . $h($N['periodo']) . '.' : ''));
if ($urlZona) $h8 .= '<p class="enlace-web"><a href="' . $h($utm($urlZona, 'mercado-zona')) . '">Vea en nuestra web los precios, las calles y las viviendas a la venta en ' . $h($zonaNom) . ' →</a></p>';
$pag('zona', 'El mercado de su zona', $h8);

// Tendencia
$h9 = $secc('¿Sube o baja el precio en ' . $zonaNom . '?', 'El dato que más pesa a la hora de decidir cuándo vender');
if ($T && $T['suficiente']) {
    $h9 .= '<div class="tendencia t-' . $tendClase . '"><div class="t-big">' . $h($tendTxt) . '</div><div class="t-sub">' . ($T['var_racha'] !== null ? 'En ese tiempo ha pasado de ' . $h($num($vs[$ini])) . ' a ' . $h($num($T['ultimo'])) . ' €/m² (' . $h($pct($T['var_racha'])) . ').' : '') . ' Último dato: ' . $h($per($T['ultimo_mes'])) . '.</div></div>' . $tend . $varsvg;
    $h9 .= '<div class="caja-dato ancha"><small>Qué significa para usted</small><span>' . ($T['direccion'] === 'sube' ? 'El mercado le acompaña. Es buen momento para salir a un precio ajustado: los compradores ven que los precios suben y deciden antes.' : ($T['direccion'] === 'baja' ? 'El mercado se está enfriando. Salir con un precio realista desde el primer día es más importante que nunca: esperar suele significar vender por menos.' : 'El mercado está tranquilo. El precio lo marcará sobre todo cómo se presente la vivienda frente a las que compiten con ella.')) . '</span></div>';
    $h9 .= $fuente($h($T['fuente']) . '. Un mes cuenta como estable si varía menos de un 0,25 %.');
} elseif ($T && !empty($T['puntos'])) $h9 .= $tend . '<p>Todavía tenemos pocos meses de datos de esta zona (' . count($T['puntos']) . ') para hablar de tendencia con rigor. En la visita le enseñamos la evolución con los últimos datos.</p>' . $fuente($h($T['fuente']));
else $h9 .= '<p>Todavía no tenemos una serie mensual de precios de esta zona con la que medir la tendencia sin inventar nada. En la visita le explicamos cómo se está moviendo el mercado de su calle.</p>';
$pag('tendencia', 'Tendencia de precios de su zona', $h9);

if ($O) {
    // Precios oficiales (IPV)
    $hi = $secc('Así han subido los precios en la región', 'Índice de Precios de Vivienda del INE · precios de compraventas reales');
    $hi .= '<div class="kpis tres"><div class="' . ($O['ipv_clm_anual'] >= 0 ? 't-sube' : 't-baja') . '"><b>' . $h($pct($O['ipv_clm_anual'])) . '</b><span>Subida anual en Castilla-La Mancha (' . $h($per((string)$O['ipv_ultimo'])) . ')</span></div>'
        . '<div><b>' . $h($pct($O['ipv_esp_anual'])) . '</b><span>Subida anual en España</span></div>'
        . '<div><b>' . $h($O['ipv_clm'] ? $num(end($O['ipv_clm']), 1) : '—') . '</b><span>Índice de Castilla-La Mancha (2015 = 100)</span></div></div>';
    $hi .= '<h3>Evolución del índice, trimestre a trimestre</h3>' . $gIPV;
    $hi .= '<p>El índice mide cómo cambia el precio de las viviendas que se compran de verdad, no el de los anuncios. Si en Castilla-La Mancha el índice pasa de 100 a 113, una vivienda tipo vale hoy un 13 % más que en el año de referencia.</p>';
    $hi .= $fuente('INE, Índice de Precios de Vivienda (tabla 80270), base 2015. Consultado el ' . $h($fecha($O['consultado'] ?? '')) . '.');
    $pag('ipv', 'Precios oficiales en la región', $hi);

    // Compraventas
    $h10 = $secc('Cuántas viviendas se venden', 'Compraventas de vivienda en la provincia de Toledo · datos oficiales del INE');
    $h10 .= '<div class="kpis tres"><div><b>' . $h($num($O['cv12'])) . '</b><span>Compraventas de vivienda en los últimos 12 meses</span></div>'
        . '<div class="' . ($O['cv12_var'] !== null ? ($O['cv12_var'] >= 0 ? 't-sube' : 't-baja') : '') . '"><b>' . $h($pct($O['cv12_var'])) . '</b><span>Frente a los 12 meses anteriores</span></div>'
        . '<div><b>' . $h($num($O['cv12'] / 12)) . '</b><span>Viviendas vendidas al mes, de media</span></div></div>';
    $h10 .= '<h3>Compraventas inscritas, mes a mes</h3>' . $gCV;
    $h10 .= '<div class="dos"><div><h3>Nueva o de segunda mano</h3>' . g_anillo(['Segunda mano' => $O['cv_usada12'], 'Nueva' => $O['cv_nueva12']], [$OSC, $ROJO], nf($O['cv12']), '12 meses') . '</div>'
        . '<div><h3>Libre o protegida</h3>' . g_anillo(['Libre' => $O['cv_libre12'], 'Protegida' => $O['cv_protegida12']], [$OSC, '#a76400'], nf($O['cv12']), '12 meses') . '</div></div>';
    $h10 .= '<p>' . ($O['cv_usada12'] > $O['cv_nueva12'] ? 'La mayoría de las compras son de <b>vivienda de segunda mano</b>: ' . ($s['conservacion'] === 'nuevo' ? 'aun así,' : '') . ' es el segmento con más compradores.' : 'La vivienda nueva pesa mucho en las compras de la provincia.') . '</p>';
    $h10 .= $fuente('INE, Estadística de Transmisiones de Derechos de la Propiedad (tabla 6150). Compraventas inscritas en los Registros de la Propiedad de la provincia de Toledo hasta ' . $h($per($O['ultimo_mes'])) . '.');
    $pag('compraventas', 'Cuántas viviendas se venden', $h10);

    // Hipotecas
    $h11 = $secc('Hipotecas: cómo compran los compradores', 'Provincia de Toledo · datos oficiales del INE');
    $h11 .= '<div class="kpis tres"><div><b>' . $h($num($O['hip12'])) . '</b><span>Hipotecas sobre vivienda en 12 meses</span></div>'
        . '<div><b>' . $h($eur($O['hip_media'])) . '</b><span>Importe medio por hipoteca</span></div>'
        . '<div><b>' . $h($O['ratio_hip'] ?? '—') . '</b><span>Hipotecas por cada 100 compraventas</span></div></div>';
    $h11 .= '<h3>Hipotecas sobre vivienda, mes a mes</h3>' . $gHip . '<h3>Importe medio por hipoteca</h3>' . $gHipImp;
    $h11 .= '<p>Una parte importante de los compradores necesita hipoteca. Un precio dentro de mercado facilita que el banco tase la vivienda por lo que se paga y que la operación salga adelante.</p>';
    $h11 .= $fuente('INE, Estadística de Hipotecas (tabla 76317). Hipotecas constituidas sobre viviendas e inscritas en los Registros de la Propiedad de la provincia de Toledo.');
    $pag('hipotecas', 'Hipotecas', $h11);

    // Títulos
    $ht2 = $secc('Cómo cambian de manos las viviendas', 'Compraventas, herencias y donaciones · provincia de Toledo');
    $ht2 .= '<p>En los últimos 12 meses se inscribieron <b>' . $h($num(array_sum($O['titulos']))) . '</b> transmisiones de vivienda en la provincia. Las <b>herencias</b> fueron ' . $h($num($O['titulos']['Herencia'] ?? 0)) . ' y las donaciones ' . $h($num($O['titulos']['Donación'] ?? 0)) . '.</p>' . $gTit;
    $ht2 .= '<div class="caja-dato ancha"><small>Si la vivienda viene de una herencia</small><span>Para repartir o vender una vivienda heredada, conocer su valor de mercado es el primer paso. Este informe sirve para que todos los herederos partan del mismo dato. Si necesitan una tasación oficial para un trámite, se lo indicamos.</span></div>';
    $ht2 .= $fuente('INE, Estadística de Transmisiones de Derechos de la Propiedad (tabla 6149), últimos 12 meses publicados hasta ' . $h($per($O['ultimo_mes'])) . '.');
    $pag('titulos', 'Cómo cambian de manos las viviendas', $ht2);
}

// Notariado (si se ha cargado)
if ($N) {
    $h12 = $secc('Lo que dicen las escrituras', 'Precios reales de compraventa ante notario' . ($N['propia'] ? ' en ' . $zonaNom : ' en Toledo'));
    $h12 .= '<div class="kpis tres">'
        . ($N['eur_m2'] ? '<div><b>' . $h($num($N['eur_m2'])) . ' €/m²</b><span>Precio medio real escriturado</span></div>' : '')
        . ($N['compraventas'] ? '<div><b>' . $h($num($N['compraventas'])) . '</b><span>Compraventas escrituradas</span></div>' : '')
        . ($N['importe_medio'] ? '<div><b>' . $h($eur($N['importe_medio'])) . '</b><span>Importe medio de compraventa</span></div>' : '')
        . ($N['superficie'] ? '<div><b>' . $h($num($N['superficie'])) . ' m²</b><span>Superficie media vendida</span></div>' : '')
        . ($N['pct_hipoteca'] !== null ? '<div><b>' . $h($num($N['pct_hipoteca'], 1)) . ' %</b><span>Compras con préstamo hipotecario</span></div>' : '')
        . ($N['prestamo_medio'] ? '<div><b>' . $h($eur($N['prestamo_medio'])) . '</b><span>Préstamo hipotecario medio</span></div>' : '') . '</div>';
    if ($N['eur_m2'] && !empty($z['venta'])) $h12 .= '<p>El precio de oferta publicado (' . $h($num($z['venta'])) . ' €/m²) está un <b>' . $h($pct(($z['venta'] / $N['eur_m2'] - 1) * 100)) . '</b> por encima o por debajo del precio real escriturado (' . $h($num($N['eur_m2'])) . ' €/m²). Por eso en la valoración descontamos un margen de negociación a los precios de anuncio.</p>';
    $h12 .= $fuente('Portal Estadístico del Notariado (penotariado.com) · ' . $h($N['ambito'] ?: ($N['propia'] ? $zonaNom : 'Toledo')) . ' · ' . $h($N['periodo']) . '.');
    $pag('notariado', 'Lo que dicen las escrituras', $h12);
}

// Método explicado
$h13 = $secc('Cómo hemos calculado su valor', 'Método de comparación, el que usan los tasadores');
$h13 .= '<ol class="pasos"><li><b>Elegimos viviendas parecidas</b><span>Del mismo tipo, en la misma zona y de tamaño similar, en venta o vendidas hace poco. Hemos revisado ' . count($c['filas']) . '.</span></li>'
    . '<li><b>Las igualamos a la suya</b><span>Ajustamos el precio por m² de cada una por superficie, estado de conservación, planta y ascensor, antigüedad y extras. A los precios de oferta les quitamos un ' . $h($num((float)$v['negociacion'] * 100, 1)) . ' % de negociación.</span></li>'
    . '<li><b>Apartamos las que no sirven</b><span>Si una necesita un ajuste de más del 30 % o su precio se sale de lo normal frente al resto, no cuenta.' . ($fuera ? ' Han quedado fuera ' . count($fuera) . '.' : '') . '</span></li>'
    . '<li><b>Ponderamos</b><span>Pesan más las más parecidas, las más recientes y las ventas cerradas. La media ponderada da el precio por m² de su vivienda.</span></li>'
    . '<li><b>Contrastamos con los datos oficiales</b><span>Comparamos el resultado con la media de la zona, la tendencia de precios, Catastro y las estadísticas del INE.</span></li></ol>';
$h13 .= '<div class="caja-dato ancha"><small>Criterio técnico</small><span>Seguimos como referencia técnica el método de comparación de la Orden ECO/805/2003, de 27 de marzo, sobre normas de valoración de bienes inmuebles (BOE núm. 85, de 9 de abril de 2003). Este informe no es una tasación oficial.</span></div>';
$pag('metodo', 'Cómo hemos calculado su valor', $h13);

// Testigos (7 por página)
$filaT = function (array $r, int $i) use ($h, $eur, $num, $calle, $TI, $CO, $FU): string {
    $aj = $r['factor_total'] * (1 - $r['negociacion']); $enl = preg_match('#^https?://#i', (string)($r['enlace'] ?? '')) ? (string)$r['enlace'] : '';
    return '<tr><td><span class="num">' . ($i + 1) . '</span></td><td><b>' . $h($calle($r['direccion'])) . '</b><br><span class="nota">' . $h($r['zona']) . ' · ' . $h($TI[$r['tipo']] ?? '') . ($r['hab'] ? ' · ' . (int)$r['hab'] . ' hab.' : '') . ($r['planta'] ? ' · pl. ' . $h($r['planta']) : '') . ' · ' . $h($CO[$r['conservacion']] ?? '') . '</span></td>'
        . '<td>' . $h($FU[$r['fuente']] ?? $r['fuente']) . '<br><span class="nota">' . ($r['tipo_precio'] === 'cierre' ? 'Venta cerrada' : 'Oferta') . ' · ' . $h($r['fecha'] ? date('d/m/Y', strtotime((string)$r['fecha'])) : '') . '</span>'
        . ($enl ? '<br><a class="ver" href="' . $h($enl) . '" rel="noopener nofollow" target="_blank">Ver anuncio ↗</a>' : ($r['tipo_precio'] === 'cierre' ? '<br><span class="nota">Venta: sin anuncio público</span>' : '')) . '</td>'
        . '<td class="n" data-l="Precio">' . $h($eur($r['precio'])) . '</td><td class="n" data-l="m²">' . (int)$r['m2'] . '</td><td class="n" data-l="€/m²">' . $h($num($r['eur_m2'])) . '</td>'
        . '<td class="n" data-l="Ajuste">' . ($aj >= 1 ? '+' : '') . round(($aj - 1) * 100) . ' %</td><td class="n fin" data-l="€/m² ajustado"><b>' . $h($num($r['eur_m2_hom'])) . '</b></td></tr>';
};
$cabT = '<table class="testigos"><tr><th>#</th><th>Situación</th><th>Fuente</th><th class="n">Precio</th><th class="n">m²</th><th class="n">€/m²</th><th class="n">Ajuste</th><th class="n">€/m² ajust.</th></tr>';
$trozos = array_chunk($usados, 12, true);
foreach ($trozos as $k => $grupo) {
    $ht = $k === 0 ? $secc('Las ' . count($usados) . ' viviendas comparables', 'Cada testigo de portal lleva su enlace para que pueda comprobarlo') : $cont('Viviendas comparables (continuación)');
    $ht .= $cabT; foreach ($grupo as $i => $r) $ht .= $filaT($r, $i); $ht .= '</table>';
    if ($k === count($trozos) - 1) $ht .= '<p class="nota">Las direcciones salen sin número para proteger a sus propietarios. Los anuncios pueden retirarse con el tiempo; la fecha indica cuándo lo consultamos. Si un enlace ya no funciona, esa vivienda se ha vendido o retirado.' . ($fuera ? ' Se revisaron otras ' . count($fuera) . ' viviendas que no entran en el cálculo.' : '') . '</p>';
    $pag('testigos' . $k, $k === 0 ? 'Las viviendas comparables' : '', $ht);
}

// Homogeneización detallada
if ($usados) {
    $hh = $secc('Los ajustes, uno a uno', 'Cómo hemos igualado cada vivienda a la suya');
    $f = fn($x) => ($x >= 1 ? '+' : '') . round(($x - 1) * 100) . ' %';
    $hh .= '<table class="ajustes"><tr><th>#</th><th class="n">Superficie</th><th class="n">Estado</th><th class="n">Planta</th><th class="n">Antigüedad</th><th class="n">Extras</th><th class="n">Negociación</th><th class="n">Total</th></tr>';
    foreach ($usados as $i => $r) { $fc = $r['factores'] ?? []; $hh .= '<tr><td><span class="num">' . ($i + 1) . '</span></td><td class="n">' . $f($fc['superficie'] ?? 1) . '</td><td class="n">' . $f($fc['estado'] ?? 1) . '</td><td class="n">' . $f($fc['planta'] ?? 1) . '</td><td class="n">' . $f($fc['antiguedad'] ?? 1) . '</td><td class="n">' . $f($fc['extras'] ?? 1) . '</td><td class="n">' . ($r['negociacion'] ? '−' . $num($r['negociacion'] * 100, 1) . ' %' : '—') . '</td><td class="n"><b>' . $f($r['factor_total'] * (1 - $r['negociacion'])) . '</b></td></tr>'; }
    $hh .= '</table><p class="nota">Un valor positivo significa que su vivienda es mejor que el testigo en ese aspecto, y al revés. Por ejemplo, si el testigo no tiene ascensor y la suya sí, su precio por m² se ajusta al alza.</p>';
    if ($anillo) $hh .= '<div class="dos"><div><h3>De dónde salen los datos</h3>' . $anillo . '</div><div><h3>Por qué es fiable</h3><p>La dispersión entre testigos ajustados es del <b>' . (isset($c['cv']) ? round($c['cv'] * 100) : '—') . ' %</b>: ' . (['alta' => 'muy baja; los datos coinciden mucho.', 'media' => 'moderada.', 'baja' => 'alta; conviene la visita para afinar.'][$c['fiabilidad'] ?? ''] ?? '') . '</p></div></div>';
    $pag('ajustes', 'Los ajustes, uno a uno', $hh);
}

// Análisis gráfico
$ha = $secc('Su vivienda frente a las comparables', 'Lo mismo, en dos gráficos');
$ha .= '<h3>Cada testigo, ya ajustado a su vivienda</h3>' . $svgT . '<p class="nota">Barras oscuras: ventas cerradas. Barras claras: ofertas, ya con el descuento de negociación.</p>';
if ($nube) $ha .= '<h3>Tamaño y precio: dónde se sitúa su vivienda</h3>' . $nube . '<p class="nota">Cada punto negro es un testigo (el número es el de la tabla). El punto rojo es su vivienda.</p>';
$pag('analisis', 'Su vivienda frente a las comparables', $ha);

// Criterios profesionales del agente (si los hay)
$AJ = $c['ajuste'] ?? ['total' => 0, 'criterios' => []]; $BASE = $c['base'] ?? null;
if (!empty($AJ['criterios'])) {
    $hj = $secc('La opinión profesional de su agente', 'Lo que los datos no ven y el agente sí');
    $hj .= '<div class="kpis tres"><div><b>' . $h($eur($BASE['valor'] ?? $c['valor'])) . '</b><span>Valor por comparación con los testigos</span></div>'
        . '<div class="' . ($AJ['total'] >= 0 ? 't-sube' : 't-baja') . '"><b>' . $h($pct($AJ['total'])) . '</b><span>Ajuste por criterios profesionales</span></div>'
        . '<div><b>' . $h($eur($c['valor'])) . '</b><span>Valor de mercado final</span></div></div>';
    $hj .= '<table class="criterios"><tr><th>Criterio</th><th class="n">Ajuste</th><th>Por qué</th></tr>';
    foreach ($AJ['criterios'] as $cr) $hj .= '<tr><td><b>' . $h($cr['nombre']) . '</b></td><td class="n"><b class="' . ($cr['pct'] >= 0 ? 'sube' : 'baja') . '">' . $h($pct($cr['pct'])) . '</b></td><td>' . ($cr['nota'] ? '<b>' . $h($cr['nota']) . '.</b> ' : '') . $h($cr['fundamento']) . (!empty($cr['prueba']) ? '<br><span class="prueba-dato">📊 ' . $h($cr['prueba']['texto']) . '</span>' : '') . '</td></tr>';
    $hj .= '</table>';
    if (trim((string)($AJ['justificacion'] ?? '')) !== '') $hj .= '<div class="caja-dato ancha"><small>Justificación</small><span>' . nl2br($h($AJ['justificacion'])) . '</span></div>';
    $hj .= '<p class="nota">Ajustes limitados a un máximo de ±15 % en total y solo por criterios que el método de comparación no recoge ya. Revisado por ' . $h($AJ['por'] ?? ($ag['nombre'] ?? '')) . '.</p>';
    $pag('criterios', 'La opinión profesional de su agente', $hj);
}

// VALORACIÓN
$hv = $secc('Su valoración', 'El resultado de todo lo anterior');
$hv .= '<div class="valor-final"><small>Valor de mercado estimado</small><b>' . $h($eur($c['valor'])) . '</b><span>Horquilla de mercado: ' . $h($eur($c['min'] ?? null)) . ' – ' . $h($eur($c['max'] ?? null)) . '</span>'
    . '<em class="' . ($completo ? '' : 'prov') . '">' . ($completo ? '✔ Informe completo · ' . (int)$c['n'] . ' testigos' : 'Informe provisional · ' . (int)$c['n'] . ' testigos (mínimo ' . (int)$c['minimo'] . ')') . '</em></div>';
if (!empty($AJ['total']) && $BASE) $hv .= '<div class="cadena"><span>Comparación con testigos<b>' . $h($eur($BASE['valor'])) . '</b></span><i>' . $h($pct($AJ['total'])) . '</i><span>Criterio profesional del agente<b>' . $h($eur($c['valor'])) . '</b></span></div>';
$hv .= '<div class="kpis tres"><div><b>' . $h($c['eur_m2'] ? $num($c['eur_m2']) . ' €/m²' : '—') . '</b><span>Precio por m² de su vivienda</span></div><div><b>' . $h($s['m2'] ? $num($s['m2']) . ' m²' : '—') . '</b><span>Superficie construida</span></div><div><b>' . $h($fiab) . '</b><span>Fiabilidad</span></div></div>';
$hv .= '<h3>Dónde está su precio</h3>' . $termo;
if ($salida) $hv .= '<div class="salida"><div>Precio de salida recomendado<b>' . $h($eur($salida)) . '</b></div><p>Deja un pequeño margen para negociar sin salirse del mercado. Si la vivienda sale por encima de la horquilla, suele tardar más en venderse y acaba bajando de precio: pierde atractivo en los portales y los compradores la ven «quemada».</p></div>';
if (trim((string)$v['conclusiones']) !== '') $hv .= '<div class="conclus"><b>Conclusiones de su agente</b><p>' . nl2br($h($v['conclusiones'])) . '</p></div>';
$hv .= '<div class="importante"><b>Recuerde: este precio puede variar cuando veamos la vivienda.</b><a class="btn" href="#visita">Pedir la visita sin compromiso y actualizar el informe</a></div>';
$pag('valor', 'Su valoración', $hv, 'p-valor');

// Próximos pasos + visita
$hp = $secc('Próximos pasos', 'Qué hacer ahora si piensa vender');
$hp .= '<ol class="pasos"><li><b>Visita sin compromiso</b><span>30 minutos en su vivienda para comprobar lo que no se ve en los datos y actualizar este informe gratis.</span></li>'
    . '<li><b>Precio de salida</b><span>Fijamos juntos el precio con el que salir al mercado, dentro de la horquilla.</span></li>'
    . '<li><b>Documentación</b><span>Escritura, nota simple, último recibo del IBI y certificado de eficiencia energética, obligatorio para vender (Real Decreto 390/2021). Si es un piso, el certificado de la comunidad de estar al corriente de pago.</span></li>'
    . '<li><b>Impuestos del vendedor</b><span>La plusvalía municipal y, si hay ganancia, el IRPF. En la visita le damos una primera idea.</span></li></ol>';
$hp .= '<section class="visita" id="visita"><h3>¿Afinamos el precio con una visita?</h3><p>Este informe se ha hecho sin ver su vivienda. <b>El precio recomendado puede cambiar</b> cuando la veamos. Se lo actualizamos gratis.</p>'
    . '<form data-api="contacto" class="f-visita"><input type="hidden" name="ref" value="' . $h($ref) . '"><input type="hidden" name="mensaje" value="' . $h('Quiero una visita sin compromiso para actualizar mi informe de valoración ' . $ref . '.') . '">'
    . '<label>Nombre<input name="nombre" required autocomplete="name" value="' . $h($cli['nombre'] ?? '') . '"></label><label>Teléfono<input name="telefono" type="tel" required autocomplete="tel" value="' . $h($cli['telefono'] ?? '') . '"></label>'
    . '<label class="chk"><input type="checkbox" name="rgpd" value="1"> He leído y acepto la <a href="/privacidad/" target="_blank">política de privacidad</a>.</label><button type="submit">Quiero la visita sin compromiso</button><p class="form-msg" role="status"></p></form>'
    . '<p class="solo-papel">Pídala en <b>' . $h($webTxt) . '</b> o escríbanos a <b>' . $h($E['EMAIL'] ?? '') . '</b> indicando la referencia <b>' . $h($ref) . '</b>.</p>'
    . (!empty($E['TELEFONO']) ? '<p>O llámenos: <a href="tel:' . $h(preg_replace('/\s/', '', $E['TELEFONO'])) . '"><b>' . $h($E['TELEFONO']) . '</b></a></p>' : '') . '</section>';
$hp .= '<div class="tarjetas">' . ($urlZona ? '<a href="' . $h($utm($urlZona, 'tarjeta-zona')) . '"><b>Precios en ' . $h($zonaNom) . '</b><span>Calles, €/m² y viviendas a la venta</span></a>' : '')
    . '<a href="' . $h($utm('/guias/vender-casa-en-toledo/', 'tarjeta-guia')) . '"><b>Guía para vender su casa</b><span>Pasos, papeles, impuestos y plazos</span></a>'
    . '<a href="' . $h($utm('/venta-viviendas/', 'tarjeta-comprar')) . '"><b>¿Busca otra vivienda?</b><span>Vea lo que tenemos a la venta</span></a>'
    . '<a href="' . $h($utm('/valora-tu-vivienda/', 'tarjeta-valorador')) . '"><b>¿Conoce a otro propietario?</b><span>Puede valorar su casa gratis en nuestra web</span></a></div>';
$pag('pasos', 'Próximos pasos', $hp);

// Condiciones, fuentes y firma
$hc = $secc('Condiciones y fuentes', 'Lo que debe saber de este documento');
$hc .= '<div class="aviso"><b>Importante:</b> este documento es un <b>informe de valoración de mercado</b> elaborado por ' . $h($E['RAZON_SOCIAL'] ?? $E['MARCA']) . ' para orientar la venta o el alquiler. <b>No es una tasación oficial</b>: no sirve para hipotecas ni para otros fines que exijan la tasación de una sociedad homologada por el Banco de España. <b>El precio recomendado puede variar tras ver la vivienda.</b> Validez: 3 meses desde la fecha del informe. No se han comprobado cargas ni la situación registral.</div>';
$hc .= '<h3>Fuentes utilizadas</h3><ul class="fuentes"><li><b>Dirección General del Catastro</b>: datos descriptivos no protegidos y cartografía.</li><li><b>Instituto Geográfico Nacional</b>: ortofoto PNOA (CC BY 4.0).</li>'
    . ($O ? '<li><b>Instituto Nacional de Estadística (INE)</b>: Transmisiones de Derechos de la Propiedad, Hipotecas e Índice de Precios de Vivienda. Consultado el ' . $h($fecha($O['consultado'] ?? '')) . '.</li>' : '')
    . ($N ? '<li><b>Portal Estadístico del Notariado</b>: ' . $h($N['periodo']) . '.</li>' : '')
    . (!empty($z['fuente']) ? '<li><b>' . $h($z['fuente']) . '</b>: precios medios de oferta por zona.</li>' : '')
    . ($T && !empty($T['fuente']) ? '<li><b>Serie de tendencia</b>: ' . $h($T['fuente']) . '.</li>' : '')
    . '<li><b>Testigos</b>: anuncios públicos consultados por nuestro equipo, cartera propia, agencias colaboradoras y ventas cerradas.</li>'
    . '<li><b>Criterio técnico</b>: Orden ECO/805/2003, de 27 de marzo (BOE núm. 85, de 9 de abril de 2003).</li></ul>';
$hc .= '<div class="firma"><div><small>Elaborado por</small><b>' . $h($ag['nombre'] ?? '') . '</b><br>' . $h($E['MARCA']) . (!empty($ag['email']) ? '<br>' . $h($ag['email']) : '') . '</div>'
    . '<div><small>Empresa</small><b>' . $h($E['RAZON_SOCIAL'] ?? '') . (!empty($E['CIF']) ? ' · CIF ' . $h($E['CIF']) : '') . '</b><br>' . $h(($E['DIRECCION'] ?? '') . ', ' . ($E['CP'] ?? '') . ' ' . ($E['CIUDAD'] ?? '')) . '<br>' . $h($E['EMAIL'] ?? '') . (!empty($E['TELEFONO']) ? ' · ' . $h($E['TELEFONO']) : '') . '<br><a href="' . $h($utm('/', 'firma')) . '">' . $h($webTxt) . '</a></div></div>';
$pag('condiciones', 'Condiciones y fuentes', $hc);

// Numeración (la portada es la 1) e índice.
$numPag = []; foreach ($P as $i => $x) $numPag[$x['id']] = $i + 2; $total = count($P) + 1;
$indice = '<ol class="indice">' . implode('', array_map(fn($x) => $x['tit'] ? '<li><a href="#p-' . $x['id'] . '">' . htmlspecialchars($x['tit']) . '</a><i></i><span>' . $numPag[$x['id']] . '</span></li>' : '', $P)) . '</ol>';
$carta = '<div class="carta"><p class="lugar">Toledo, ' . $h($fecha($d['emitida'])) . '</p><p>' . ($cliNom ? 'Estimado/a ' . $h($cliNom) . ':' : 'Estimado/a propietario/a:') . '</p>'
    . '<p>Gracias por confiar en ' . $h($E['MARCA']) . '. Le presentamos el informe de valoración de mercado de su vivienda en <b>' . $h($s['direccion']) . '</b>.</p>'
    . '<p>No es una cifra sacada de un algoritmo. Hemos estudiado su vivienda con los datos oficiales de Catastro, el mercado de ' . $h($zonaNom) . ($O ? ' y el de la provincia con datos del INE' : '') . ', y la hemos comparado con <b>' . (int)$c['n'] . ' viviendas</b> parecidas, una a una. Cada paso está explicado para que vea de dónde sale el precio.</p>'
    . '<p>Lo hemos hecho sin entrar en su casa. Por eso le ofrecemos una <b>visita sin compromiso</b> para comprobar lo que los datos no ven y actualizar el informe.</p>'
    . '<p>Quedo a su disposición para cualquier duda.</p><p class="firma-carta"><b>' . $h($ag['nombre'] ?? '') . '</b><br>' . $h($E['MARCA']) . '</p></div>'
    . '<h3 class="t-indice">Contenido del informe</h3>' . $indice;

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; font-src 'self'; script-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
$cabPag = '<header class="pc"><img src="/assets/img/logo.png" alt="' . $h($E['MARCA']) . '" class="pc-logo"><div class="pc-r"><b>Informe de valoración de mercado</b><span>' . $h($titulo) . ' · Ref. ' . $h($ref) . '</span></div></header>';
$pie = fn(int $n) => '<footer class="pp"><img src="/crm/img/marca-it.png" alt="" class="pp-it"><span>' . $h(($E['RAZON_SOCIAL'] ?? $E['MARCA']) . ' · ' . ($E['DIRECCION'] ?? '') . ' · ' . ($E['CP'] ?? '') . ' ' . ($E['CIUDAD'] ?? '') . ' · ' . $webTxt) . '</span><b>' . $n . ' / ' . $total . '</b></footer>';
?><!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">
<title>Su informe de valoración · <?= $h($titulo) ?> · <?= $h($E['MARCA']) ?></title>
<meta property="og:type" content="website"><meta property="og:site_name" content="<?= $h($E['MARCA']) ?>">
<meta property="og:title" content="<?= $h('Informe de valoración: ' . $titulo) ?>">
<meta property="og:description" content="<?= $h($total . ' páginas: Catastro, ' . (int)$c['n'] . ' viviendas comparables verificables, datos oficiales y la tendencia de precios de ' . $zonaNom . '.') ?>">
<meta property="og:image" content="<?= $h($ogImg) ?>">
<link rel="icon" href="/assets/img/favicon.svg"><link rel="stylesheet" href="/crm/informe.css">
</head><body class="<?= $conFotos ? 'con-fotos' : 'sin-fotos' ?>">
<?php if ($borrador): ?><div class="borr">BORRADOR</div><?php endif; ?>
<nav class="web"><a href="<?= $h($utm('/', 'cabecera')) ?>"><img src="/assets/img/logo.png" alt="<?= $h($E['MARCA']) ?>" width="160" height="44"></a>
<div><?php if ($urlZona): ?><a href="<?= $h($utm($urlZona, 'menu-zona')) ?>">Precios en <?= $h($zonaNom) ?></a><?php endif; ?><a href="<?= $h($utm('/guias/vender-casa-en-toledo/', 'menu-guia')) ?>">Guía para vender</a><a class="cta" href="#visita">Pedir visita gratis</a></div></nav>
<div class="barra"><button class="btn-imprimir">Descargar en PDF</button><a href="#p-indice">Índice</a><a href="#p-valor">Ir a su valoración</a><?php if ($fotos): ?><a href="<?= $h($enlFormato) ?>"><?= $conFotos ? 'Versión sin fotos' : 'Versión con fotos' ?></a><?php endif; ?></div>
<main class="doc">
<section class="pag portada" id="p-portada">
  <div class="po-top"><img src="/assets/img/logo.png" alt="<?= $h($E['MARCA']) ?>" class="po-logo"><div class="po-tipo">Informe de valoración<br><b>de mercado</b></div></div>
  <div class="po-img<?= $portada ? '' : ' vacia' ?>"<?= $portada ? ' style="background-image:url(\'' . $h($portada) . '\')"' : '' ?>><span class="esq e1"></span><span class="esq e2"></span><?php if (!$portada): ?><img src="/crm/img/marca-it.png" alt="" class="po-it"><?php endif; ?></div>
  <div class="po-pie"><img src="/crm/img/marca-it.png" alt="" class="po-marca"><div class="po-txt"><h1><?= $h($titulo) ?></h1><p><?= $h($s['direccion']) ?></p>
  <dl><?php if ($cliNom): ?><div><dt>Preparado para</dt><dd><?= $h($cliNom) ?></dd></div><?php endif; ?><div><dt>Fecha</dt><dd><?= $h($fecha($d['emitida'])) ?></dd></div><div><dt>Referencia</dt><dd><?= $h($ref) ?></dd></div><div><dt>Páginas</dt><dd><?= $total ?></dd></div></dl></div></div>
</section>
<?php foreach ($P as $i => $x): $html = $x['html'] === '__CARTA__' ? $carta : $x['html']; $html = preg_replace_callback('/__P_(\w+)__/', fn($m) => (string)($numPag[$m[1]] ?? ''), $html); ?>
<section class="pag <?= $h($x['clase']) ?>" id="p-<?= $x['id'] === 'carta' ? 'indice' : $h($x['id']) ?>"><?= $cabPag ?><div class="pcuerpo"><?= $html ?></div><?= $pie($i + 2) ?></section>
<?php endforeach; ?>
</main>
<a class="flotante" href="#visita">Pedir visita gratis</a>
<script src="/crm/imprimir.js"></script>
<script src="/assets/js/web.js"></script>
</body></html>
