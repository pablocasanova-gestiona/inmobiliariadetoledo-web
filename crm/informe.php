<?php
// CRM · Informe de valoración para el cliente (v2).
// Enlace del cliente: /informe/<token>/ (con fotos) o /informe/<token>/sin-fotos/  ·  Vista previa con sesión: /crm/informe.php?id=<n>[&f=sinfotos]
// Imágenes del informe: ?foto=001.jpg · ?mapa=parcela|zona (plano catastral y foto aérea, en caché).
declare(strict_types=1);
require __DIR__ . '/_lib.php';
require __DIR__ . '/_valorar.php';
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: strict-origin-when-cross-origin');

function no(int $c, string $m): never { http_response_code($c); header('Content-Type: text/html; charset=utf-8'); echo '<!doctype html><meta charset="utf-8"><title>Informe</title><p style="font:16px Arial;padding:30px">' . htmlspecialchars($m) . ' <a href="/">Ir a la web</a></p>'; exit; }
if (!crm_es_https()) no(403, 'Este informe solo se puede ver con conexión segura.');
$p = crm_bd(); val_tablas($p); val_tablas_extra($p);
$borrador = false; $tok = '';
if (!empty($_GET['t'])) {
    $tok = preg_replace('/[^a-f0-9]/', '', (string)$_GET['t']);
    if (strlen($tok) !== 32 || crm_frenar('inf:' . crm_ip(), 60, 600)) no(404, 'Informe no encontrado.');
    $s = $p->prepare('SELECT id, instantanea FROM valoraciones WHERE token=? AND estado=\'emitida\''); $s->execute([$tok]); $row = $s->fetch();
    if (!$row) { crm_intento('inf:' . crm_ip()); no(404, 'Informe no encontrado o retirado.'); }
    $d = json_decode((string)$row['instantanea'], true); $vid = (int)$row['id'];
    $s = $p->prepare('SELECT catastro, valor_catastral FROM valoraciones WHERE id=?'); $s->execute([$vid]); $vivo = $s->fetch();
    $d['valoracion']['catastro'] = $d['valoracion']['catastro'] ?? $vivo['catastro']; $d['valoracion']['valor_catastral'] = $d['valoracion']['valor_catastral'] ?? $vivo['valor_catastral'];
} else {
    $u = crm_usuario(); if (!$u) no(401, 'Entra en el CRM para ver la vista previa.');
    $vid = (int)($_GET['id'] ?? 0); $d = val_datos($vid); if (!$d) no(404, 'No existe esa valoración.');
    $d['zona'] = val_zona($d['inmueble']); $d['agente'] = $u; $d['emitida'] = crm_ahora(); $d['tendencia'] = val_tendencia($d['zona'], $d['inmueble']); $d['zonas'] = val_zonas_lista();
    $borrador = true;
}
$cat = json_decode((string)($d['valoracion']['catastro'] ?? ''), true) ?: [];
$base = $tok ? '/informe/' . $tok . '/' : '/crm/informe.php?id=' . $vid . '&';

// ---------- Imágenes ----------
if (isset($_GET['foto'])) {
    $f = basename((string)$_GET['foto']);
    $ruta = crm_privado() . '/fotos-valoraciones/' . $vid . '/' . $f;
    if (!preg_match('/^\d{3}\.jpg$/', $f) || !is_file($ruta)) { http_response_code(404); exit; }
    $lm = gmdate('D, d M Y H:i:s', (int)filemtime($ruta)) . ' GMT'; $et = '"' . md5($ruta . filemtime($ruta) . filesize($ruta)) . '"';
    header('Cache-Control: private, no-cache'); header('Last-Modified: ' . $lm); header('ETag: ' . $et); // al cambiar la portada, el navegador no enseña la foto vieja
    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $et) { http_response_code(304); exit; }
    header('Content-Type: image/jpeg'); readfile($ruta); exit;
}
if (isset($_GET['mapa'])) {
    $capa = $_GET['mapa'] === 'zona' ? 'zona' : 'parcela';
    $f = !empty($cat['lat']) ? val_mapa((float)$cat['lat'], (float)$cat['lon'], $capa) : null; // ya en caché desde el CRM
    if (!$f) { http_response_code(404); exit; }
    header('Content-Type: image/png'); header('Cache-Control: private, max-age=604800'); readfile($f); exit;
}

// ---------- Visitas del cliente (solo enlace con token; no cuentan los robots que generan la vista previa de WhatsApp) ----------
$ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
if ($tok && !preg_match('/whatsapp|facebookexternalhit|facebot|bot|crawl|spider|preview|telegram|slack|discord|curl|wget|python/i', $ua)) {
    $p->prepare('INSERT INTO informe_visitas VALUES (?,?,?,?)')->execute([$vid, crm_ahora(), crm_ip(), (string)($_GET['f'] ?? '')]);
    $p->prepare('UPDATE valoraciones SET vistas=vistas+1, ultima_vista=? WHERE id=?')->execute([crm_ahora(), $vid]);
    $s = $p->prepare('SELECT vistas FROM valoraciones WHERE id=?'); $s->execute([$vid]); $n = (int)$s->fetchColumn();
    if ($n === 1) {
        $v0 = $d['valoracion'];
        $p->prepare('INSERT INTO actividades (creado,contacto_id,inmueble_id,tipo,texto,fecha,hecha) VALUES (?,?,?,\'llamada\',?,?,0)')
          ->execute([crm_ahora(), $v0['cliente_id'] ?: null, $v0['inmueble_id'], 'Ha abierto su informe de valoración por primera vez. Llamar hoy: resolver dudas y ofrecer la visita para actualizarlo.', date('Y-m-d')]);
        if ($v0['cliente_id']) $p->prepare('UPDATE contactos SET proxima_accion=\'Llamar: ha abierto su informe de valoración\', proxima_fecha=?, actualizado=? WHERE id=?')->execute([date('Y-m-d'), crm_ahora(), $v0['cliente_id']]);
    }
}

$fotos = val_fotos($vid);
$conFotos = ($_GET['f'] ?? '') !== 'sinfotos' && $fotos;
$E = json_decode((string)@file_get_contents(__DIR__ . '/_empresa.json'), true) ?: ['MARCA' => 'Inmobiliaria de Toledo'];
$v = $d['valoracion']; $s = $d['inmueble']; $c = $d['calculo']; $z = $d['zona'] ?? null; $cli = $d['cliente'] ?? null; $ag = $d['agente'] ?? []; $T = $d['tendencia'] ?? null;
$h = fn($x) => htmlspecialchars((string)$x, ENT_QUOTES, 'UTF-8');
$eur = fn($n) => $n === null || $n === '' ? '—' : number_format((float)$n, 0, ',', '.') . ' €';
$num = fn($n, $dec = 0) => number_format((float)$n, $dec, ',', '.');
$pct = fn($n) => $n === null ? '—' : (($n > 0 ? '+' : '') . $num($n, 1) . ' %');
$calle = fn($x) => trim(preg_replace('/[\s,]*(n[º°o]\.?\s*)?\d.*$/u', '', (string)$x), " ,") ?: '—';
$MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
$fecha = function ($f) use ($MESES) { if (!$f) return ''; $t = strtotime((string)$f); return date('j', $t) . ' de ' . $MESES[(int)date('n', $t) - 1] . ' de ' . date('Y', $t); };
$mesTxt = function (string $ym, bool $corto = false) use ($MESES) { [$a, $m] = array_map('intval', explode('-', $ym)); $n = $MESES[$m - 1]; return $corto ? mb_substr($n, 0, 3) . ' ' . substr((string)$a, 2) : $n . ' ' . $a; };
$TI = CRM_TIPOS_INM; $FU = VAL_FUENTES; $CO = ['reformar' => 'A reformar', 'bueno' => 'Buen estado', 'reformado' => 'Reformado', 'nuevo' => 'Obra nueva'];
$usados = array_values(array_filter($c['filas'], fn($r) => (int)($r['incluido'] ?? 1) === 1 && empty($r['atipico'])));
$fuera = array_values(array_filter($c['filas'], fn($r) => !((int)($r['incluido'] ?? 1) === 1 && empty($r['atipico']))));
$fiab = ['alta' => 'Alta', 'media' => 'Media', 'baja' => 'Baja'][$c['fiabilidad'] ?? ''] ?? '—';
$completo = !empty($c['suficiente']);
$salida = $v['precio_salida'] ?: ($c['valor'] ? (int)(min(round($c['valor'] * 1.04 / 1000) * 1000, $c['max'] ?? PHP_INT_MAX)) : null);
$extras = implode(' · ', array_filter(array_map(fn($k, $t) => !empty($s[$k]) ? $t : null, ['ascensor', 'garaje', 'terraza', 'piscina', 'trastero', 'exterior'], ['Ascensor', 'Garaje', 'Terraza', 'Piscina', 'Trastero', 'Exterior'])));
$ref = 'VAL-' . date('Y', strtotime((string)$d['emitida'])) . '-' . str_pad((string)$v['id'], 4, '0', STR_PAD_LEFT);
$finalidad = ['venta' => 'Fijar el precio de venta', 'alquiler' => 'Fijar la renta de alquiler', 'herencia' => 'Herencia o reparto', 'divorcio' => 'Divorcio o liquidación', 'otra' => 'Otra'][$v['finalidad']] ?? '';
$web = rtrim(preg_match('#^https?://#', (string)($E['DOMINIO'] ?? '')) ? $E['DOMINIO'] : 'https://' . ($E['DOMINIO'] ?? 'www.inmobiliariadetoledo.com'), '/');
$urlZona = val_url_zona($z);
$zonaNom = $z['nombre'] ?? ($s['zona'] ?: 'la zona');
$titulo = ($TI[$s['tipo']] ?? 'Vivienda') . ' en ' . ($s['zona'] ?: $s['direccion']);
$mediaBruta = $usados ? array_sum(array_column($usados, 'eur_m2')) / count($usados) : null;
$valCat = $v['valor_catastral'] ?? null;
$hayMapa = !empty($cat['mapa']);
$utm = fn(string $url, string $donde) => $url . (str_contains($url, '?') ? '&' : '?') . 'utm_source=informe&utm_medium=whatsapp&utm_campaign=valoracion&utm_content=' . rawurlencode($donde);

// ---------- Gráficos (SVG generado en el servidor: se ve igual en el móvil y al imprimir) ----------
$ROJO = '#C60B12'; $OSC = '#1E130D'; $SUBE = '#1d7a3a'; $GRIS = '#8a807b';
function svg_txt(float $x, float $y, string $t, string $extra = ''): string { return '<text x="' . round($x, 1) . '" y="' . round($y, 1) . '" ' . $extra . '>' . htmlspecialchars($t, ENT_QUOTES, 'UTF-8') . '</text>'; }

// 1) Termómetro de precio: dónde cae el valor y el precio de salida dentro del mercado.
$termo = '';
if ($c['valor'] && !empty($c['min'])) {
    $lo = $c['min'] * 0.9; $hi = $c['max'] * 1.1; $W = 700; $X0 = 20; $X1 = 680;
    $sc = fn($x) => $X0 + ($X1 - $X0) * ($x - $lo) / max(1, $hi - $lo);
    $termo = '<svg viewBox="0 0 ' . $W . ' 138" width="100%" role="img" aria-label="Posición del precio dentro del mercado">'
        . '<defs><linearGradient id="gt" x1="0" x2="1"><stop offset="0" stop-color="' . $SUBE . '"/><stop offset=".5" stop-color="#e3b22b"/><stop offset="1" stop-color="' . $ROJO . '"/></linearGradient></defs>'
        . '<rect x="' . $X0 . '" y="44" width="' . ($X1 - $X0) . '" height="18" rx="9" fill="url(#gt)" opacity=".9"/>'
        . '<rect x="' . round($sc($c['min'])) . '" y="40" width="' . round($sc($c['max']) - $sc($c['min'])) . '" height="26" rx="6" fill="none" stroke="' . $OSC . '" stroke-width="2"/>'
        . svg_txt($X0, 14, 'Se vende rápido', 'font-size="12" fill="' . $SUBE . '" font-weight="700"')
        . svg_txt(($sc($c['min']) + $sc($c['max'])) / 2, 14, 'Precio de mercado', 'font-size="12" fill="' . $OSC . '" font-weight="700" text-anchor="middle"')
        . svg_txt($X1, 14, 'Tarda y acaba bajando', 'font-size="12" fill="' . $ROJO . '" font-weight="700" text-anchor="end"')
        . svg_txt($sc($c['min']), 84, number_format($c['min'], 0, ',', '.') . ' €', 'font-size="11" fill="#555" text-anchor="middle"')
        . svg_txt($sc($c['max']), 84, number_format($c['max'], 0, ',', '.') . ' €', 'font-size="11" fill="#555" text-anchor="middle"');
    $xv = $sc($c['valor']);
    $termo .= '<path d="M' . round($xv - 8) . ' 24 L' . round($xv + 8) . ' 24 L' . round($xv) . ' 40 Z" fill="' . $OSC . '"/>'
        . svg_txt($xv, 108, 'Valor ' . number_format($c['valor'], 0, ',', '.') . ' €', 'font-size="13" font-weight="800" fill="' . $OSC . '" text-anchor="middle"');
    if ($salida) $termo .= '<circle cx="' . round($sc($salida)) . '" cy="53" r="8" fill="#fff" stroke="' . $ROJO . '" stroke-width="4"/>'
        . svg_txt($sc($salida), 130, '○ Salida recomendada ' . number_format($salida, 0, ',', '.') . ' €', 'font-size="12" font-weight="700" fill="' . $ROJO . '" text-anchor="middle"');
    $termo .= '</svg>';
}

// 2) Tendencia de precios de la zona.
$tend = ''; $tendTxt = ''; $tendClase = 'est';
if ($T && !empty($T['puntos']) && count($T['puntos']) >= 2) {
    $pts = $T['puntos']; $ks = array_keys($pts); $vs = array_values($pts); $n = count($vs);
    $mn = min($vs) * 0.97; $mx = max($vs) * 1.03; $W = 700; $H = 250; $L = 56; $R = 20; $TT = 20; $B = 40;
    $sx = fn($i) => $L + ($W - $L - $R) * ($n > 1 ? $i / ($n - 1) : .5); $sy = fn($y) => $TT + ($H - $TT - $B) * (1 - ($y - $mn) / max(1, $mx - $mn));
    $col = ($T['direccion'] ?? 'estable') === 'sube' ? $SUBE : (($T['direccion'] ?? '') === 'baja' ? $ROJO : $GRIS);
    $tend = '<svg viewBox="0 0 ' . $W . ' ' . $H . '" width="100%" role="img" aria-label="Evolución del precio por metro cuadrado en la zona">'
        . '<defs><linearGradient id="ga" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' . $col . '" stop-opacity=".28"/><stop offset="1" stop-color="' . $col . '" stop-opacity="0"/></linearGradient></defs>';
    for ($g = 0; $g <= 4; $g++) { $yy = $mn + ($mx - $mn) * $g / 4; $tend .= '<line x1="' . $L . '" x2="' . ($W - $R) . '" y1="' . round($sy($yy)) . '" y2="' . round($sy($yy)) . '" stroke="#eee"/>' . svg_txt($L - 6, $sy($yy) + 4, number_format($yy, 0, ',', '.'), 'font-size="10" fill="#888" text-anchor="end"'); }
    $linea = ''; foreach ($vs as $i => $y) $linea .= ($i ? ' L' : 'M') . round($sx($i), 1) . ' ' . round($sy($y), 1);
    $racha = (int)($T['racha'] ?? 0); $ini = max(0, $n - 1 - $racha);
    $tend .= '<path d="' . $linea . ' L' . round($sx($n - 1), 1) . ' ' . ($H - $B) . ' L' . $L . ' ' . ($H - $B) . ' Z" fill="url(#ga)"/>'
        . '<path d="' . $linea . '" fill="none" stroke="#bdb3ae" stroke-width="2.5"/>';
    if ($T['suficiente'] && $racha) { $tr = ''; for ($i = $ini; $i < $n; $i++) $tr .= ($i === $ini ? 'M' : ' L') . round($sx($i), 1) . ' ' . round($sy($vs[$i]), 1); $tend .= '<path d="' . $tr . '" fill="none" stroke="' . $col . '" stroke-width="4" stroke-linecap="round"/>'; }
    $paso = max(1, (int)ceil($n / 8));
    foreach ($vs as $i => $y) {
        $tend .= '<circle cx="' . round($sx($i), 1) . '" cy="' . round($sy($y), 1) . '" r="' . ($i === $n - 1 ? 6 : 3.5) . '" fill="' . ($i >= $ini && $T['suficiente'] ? $col : '#bdb3ae') . '" stroke="#fff" stroke-width="1.5"/>';
        if ($i % $paso === 0 || $i === $n - 1) $tend .= svg_txt($sx($i), $H - $B + 18, $mesTxt($ks[$i], true), 'font-size="10" fill="#666" text-anchor="middle"');
    }
    $tend .= svg_txt($sx($n - 1) - 8, $sy($vs[$n - 1]) - 12, number_format($vs[$n - 1], 0, ',', '.') . ' €/m²', 'font-size="13" font-weight="800" fill="' . $col . '" text-anchor="end"') . '</svg>';
    if ($T['suficiente']) {
        $tendClase = ['sube' => 'sube', 'baja' => 'baja'][$T['direccion']] ?? 'est';
        $mesesTxt = $racha === 1 ? '1 mes' : $racha . ' meses';
        $tendTxt = ['sube' => '▲ El precio en ' . $zonaNom . ' lleva SUBIENDO ' . $mesesTxt . ' seguidos',
            'baja' => '▼ El precio en ' . $zonaNom . ' lleva BAJANDO ' . $mesesTxt . ' seguidos',
            'estable' => '▬ El precio en ' . $zonaNom . ' lleva ESTABLE ' . $mesesTxt][$T['direccion']];
    }
}
// Barras de variación 3 / 6 / 12 meses.
$varsvg = '';
if ($T && $T['suficiente']) {
    $vv = array_filter(['3 meses' => $T['var3'], '6 meses' => $T['var6'], '12 meses' => $T['var12']], fn($x) => $x !== null);
    if ($vv) {
        $m = max(1, max(array_map('abs', $vv))); $W = 330; $i = 0;
        $varsvg = '<svg viewBox="0 0 ' . $W . ' ' . (count($vv) * 40 + 6) . '" width="100%" role="img" aria-label="Variación del precio">';
        foreach ($vv as $k => $x) { $y = 6 + $i * 40; $w = 95 * abs($x) / $m; $cx = 120;
            $varsvg .= svg_txt(0, $y + 20, $k, 'font-size="12" fill="#555"') . '<line x1="' . $cx . '" x2="' . $cx . '" y1="' . $y . '" y2="' . ($y + 30) . '" stroke="#ccc"/>'
                . '<rect x="' . round($x >= 0 ? $cx : $cx - $w) . '" y="' . ($y + 6) . '" width="' . round(max(2, $w)) . '" height="18" rx="3" fill="' . ($x > 0.25 ? $SUBE : ($x < -0.25 ? $ROJO : $GRIS)) . '"/>'
                . svg_txt($x >= 0 ? $cx + $w + 5 : $cx - $w - 5, $y + 20, ($x > 0 ? '+' : '') . number_format($x, 1, ',', '.') . ' %', 'font-size="12" font-weight="700" fill="' . $OSC . '"' . ($x < 0 ? ' text-anchor="end"' : '')); $i++; }
        $varsvg .= '</svg>';
    }
}

// 3) Comparativa de €/m²: esta vivienda, media de testigos y media publicada de la zona.
$comp = '';
$barras = array_filter(['Esta vivienda (valoración)' => $c['eur_m2'] ?: null, 'Media de los testigos (sin ajustar)' => $mediaBruta ? (int)round($mediaBruta) : null, 'Media publicada de la zona' => $z['venta'] ?? null]);
if (count($barras) >= 2) {
    $m = max($barras) * 1.12; $W = 700; $i = 0;
    $comp = '<svg viewBox="0 0 ' . $W . ' ' . (count($barras) * 46 + 4) . '" width="100%" role="img" aria-label="Comparativa de precio por metro cuadrado">';
    foreach ($barras as $k => $x) { $y = 4 + $i * 46; $w = (int)round(($W - 350) * $x / $m);
        $comp .= svg_txt(0, $y + 24, $k, 'font-size="12" fill="#333"') . '<rect x="250" y="' . ($y + 8) . '" width="' . $w . '" height="24" rx="4" fill="' . ($i === 0 ? $ROJO : ($i === 1 ? '#d9cfcb' : $OSC)) . '"/>'
            . svg_txt(256 + $w, $y + 25, number_format($x, 0, ',', '.') . ' €/m²', 'font-size="13" font-weight="700" fill="' . $OSC . '"'); $i++; }
    $comp .= '</svg>';
}

// 4) Nube de testigos: superficie frente a €/m² ajustado, con la vivienda valorada.
$nube = '';
if (count($usados) >= 3 && $s['m2'] && $c['eur_m2']) {
    $xs = array_merge(array_column($usados, 'm2'), [$s['m2']]); $ys = array_merge(array_column($usados, 'eur_m2_hom'), [$c['eur_m2']]);
    $x0 = min($xs) * .9; $x1 = max($xs) * 1.08; $y0 = min($ys) * .93; $y1 = max($ys) * 1.05; $W = 700; $H = 280; $L = 60; $B = 40;
    $sx = fn($x) => $L + ($W - $L - 20) * ($x - $x0) / max(1, $x1 - $x0); $sy = fn($y) => 14 + ($H - 14 - $B) * (1 - ($y - $y0) / max(1, $y1 - $y0));
    $nube = '<svg viewBox="0 0 ' . $W . ' ' . $H . '" width="100%" role="img" aria-label="Testigos por superficie y precio por metro cuadrado">';
    for ($g = 0; $g <= 4; $g++) { $yy = $y0 + ($y1 - $y0) * $g / 4; $xx = $x0 + ($x1 - $x0) * $g / 4;
        $nube .= '<line x1="' . $L . '" x2="' . ($W - 20) . '" y1="' . round($sy($yy)) . '" y2="' . round($sy($yy)) . '" stroke="#eee"/>' . svg_txt($L - 6, $sy($yy) + 4, number_format($yy, 0, ',', '.'), 'font-size="10" fill="#888" text-anchor="end"')
            . svg_txt($sx($xx), $H - $B + 16, number_format($xx, 0, ',', '.') . ' m²', 'font-size="10" fill="#888" text-anchor="middle"'); }
    $nube .= '<line x1="' . $L . '" x2="' . ($W - 20) . '" y1="' . round($sy($c['eur_m2'])) . '" y2="' . round($sy($c['eur_m2'])) . '" stroke="' . $ROJO . '" stroke-dasharray="5 4"/>';
    foreach ($usados as $i => $r) $nube .= '<circle cx="' . round($sx($r['m2']), 1) . '" cy="' . round($sy($r['eur_m2_hom']), 1) . '" r="8" fill="' . $OSC . '" fill-opacity=".75"/>' . svg_txt($sx($r['m2']), $sy($r['eur_m2_hom']) + 3.5, (string)($i + 1), 'font-size="9" fill="#fff" text-anchor="middle" font-weight="700"');
    $nube .= '<circle cx="' . round($sx($s['m2']), 1) . '" cy="' . round($sy($c['eur_m2']), 1) . '" r="12" fill="' . $ROJO . '" stroke="#fff" stroke-width="3"/>'
        . svg_txt($sx($s['m2']) + 16, $sy($c['eur_m2']) - 10, 'Su vivienda', 'font-size="12" font-weight="800" fill="' . $ROJO . '"')
        . svg_txt($W - 20, $H - 4, 'Superficie construida', 'font-size="10" fill="#888" text-anchor="end"') . svg_txt(0, 10, '€/m² ajustado', 'font-size="10" fill="#888"') . '</svg>';
}

// 5) Barras de cada testigo ajustado.
$svgT = '';
if ($usados && $c['eur_m2']) {
    $vals = array_column($usados, 'eur_m2_hom'); $refs = array_filter([$c['eur_m2'], $z['venta'] ?? null]);
    $mx = max(array_merge($vals, $refs)) * 1.04; $lo = floor(min(array_merge($vals, $refs)) * 0.88 / 100) * 100; $W = 700; $fh = 20; $H = count($usados) * $fh + 44; $x0 = 190;
    $sc = fn($v) => $x0 + ($W - $x0 - 54) * max(0, $v - $lo) / max(1, $mx - $lo);
    $svgT = '<svg viewBox="0 0 ' . $W . ' ' . $H . '" width="100%" role="img" aria-label="Precio por metro cuadrado ajustado de cada testigo">';
    foreach ($usados as $i => $r) { $y = 10 + $i * $fh;
        $svgT .= svg_txt($x0 - 6, $y + 13, ($i + 1) . '. ' . mb_strimwidth($calle($r['direccion']), 0, 26, '…'), 'font-size="10.5" text-anchor="end" fill="#555"')
            . '<rect x="' . $x0 . '" y="' . ($y + 3) . '" width="' . round($sc($r['eur_m2_hom']) - $x0) . '" height="13" rx="2" fill="' . ($r['tipo_precio'] === 'cierre' ? $OSC : '#cbbfba') . '"/>'
            . svg_txt($sc($r['eur_m2_hom']) + 4, $y + 13, number_format($r['eur_m2_hom'], 0, ',', '.'), 'font-size="10" fill="#333"'); }
    $yb = 10 + count($usados) * $fh;
    $svgT .= '<line x1="' . round($sc($c['eur_m2'])) . '" x2="' . round($sc($c['eur_m2'])) . '" y1="4" y2="' . $yb . '" stroke="' . $ROJO . '" stroke-width="2.5"/>'
        . svg_txt($sc($c['eur_m2']), $yb + 15, 'Resultado ' . number_format($c['eur_m2'], 0, ',', '.') . ' €/m²', 'font-size="11.5" font-weight="800" fill="' . $ROJO . '" text-anchor="middle"');
    if (!empty($z['venta'])) $svgT .= '<line x1="' . round($sc($z['venta'])) . '" x2="' . round($sc($z['venta'])) . '" y1="4" y2="' . $yb . '" stroke="' . $OSC . '" stroke-dasharray="4 3"/>'
        . svg_txt($sc($z['venta']), $yb + 30, 'Media publicada de la zona ' . number_format($z['venta'], 0, ',', '.') . ' €/m²', 'font-size="10" fill="' . $OSC . '" text-anchor="middle"');
    $svgT .= '</svg>';
}

// 6) Ranking de zonas comparables (mismo grupo: barrios de Toledo o municipios del entorno).
$rank = '';
$todas = $d['zonas'] ?? [];
if ($z && !empty($z['clave']) && $todas) {
    $esBarrio = str_starts_with($z['clave'], 'toledo/');
    $grupo = array_values(array_filter($todas, fn($x) => !empty($x['venta']) && ($esBarrio ? str_starts_with($x['clave'], 'toledo/') || $x['clave'] === 'toledo' : !str_starts_with($x['clave'], 'toledo/'))));
    usort($grupo, fn($a, $b) => $b['venta'] <=> $a['venta']);
    $pos = array_search($z['clave'], array_column($grupo, 'clave'), true);
    if ($pos !== false && count($grupo) >= 4) {
        $desde = max(0, min($pos - 4, count($grupo) - 9)); $sel = array_slice($grupo, $desde, 9);
        $m = max(array_column($sel, 'venta')) * 1.1; $W = 700; $fh = 26;
        $rank = '<svg viewBox="0 0 ' . $W . ' ' . (count($sel) * $fh + 6) . '" width="100%" role="img" aria-label="Precio por metro cuadrado de zonas comparables">';
        foreach ($sel as $i => $x) { $y = 3 + $i * $fh; $yo = $x['clave'] === $z['clave']; $w = (int)round(($W - 340) * $x['venta'] / $m);
            $rank .= svg_txt(0, $y + 17, ($desde + $i + 1) . '.º ' . mb_strimwidth($x['nombre'], 0, 34, '…'), 'font-size="12" fill="' . ($yo ? $ROJO : '#333') . '"' . ($yo ? ' font-weight="800"' : ''))
                . '<rect x="230" y="' . ($y + 4) . '" width="' . $w . '" height="17" rx="3" fill="' . ($yo ? $ROJO : '#d9cfcb') . '"/>'
                . svg_txt(236 + $w, $y + 17, number_format($x['venta'], 0, ',', '.') . ' €/m²', 'font-size="11.5" fill="' . $OSC . '"' . ($yo ? ' font-weight="800"' : '')); }
        $rank .= '</svg>';
        $rankTxt = $zonaNom . ' ocupa el puesto ' . ($pos + 1) . ' de ' . count($grupo) . ($esBarrio ? ' barrios de Toledo' : ' municipios del entorno') . ' por precio medio publicado.';
    }
}

// 7) Anillo: de dónde salen los testigos.
$anillo = '';
if ($usados) {
    $cuenta = []; foreach ($usados as $r) { $k = $r['tipo_precio'] === 'cierre' ? 'Ventas cerradas' : ($FU[$r['fuente']] ?? 'Otros') . ' (oferta)'; $cuenta[$k] = ($cuenta[$k] ?? 0) + 1; }
    arsort($cuenta); $tot = array_sum($cuenta); $colores = [$OSC, $ROJO, '#a76400', '#8a807b', '#d9cfcb', '#5b4a42']; $a0 = -M_PI / 2; $i = 0;
    $anillo = '<svg viewBox="0 0 400 170" width="100%" role="img" aria-label="Origen de los testigos">';
    foreach ($cuenta as $k => $nn) {
        $a1 = $a0 + 2 * M_PI * $nn / $tot; $col = $colores[$i % count($colores)];
        if ($nn === $tot) $anillo .= '<circle cx="80" cy="85" r="60" fill="none" stroke="' . $col . '" stroke-width="26"/>';
        else $anillo .= '<path d="M' . round(80 + 60 * cos($a0), 2) . ' ' . round(85 + 60 * sin($a0), 2) . ' A60 60 0 ' . ($a1 - $a0 > M_PI ? 1 : 0) . ' 1 ' . round(80 + 60 * cos($a1), 2) . ' ' . round(85 + 60 * sin($a1), 2) . '" fill="none" stroke="' . $col . '" stroke-width="26"/>';
        $anillo .= '<rect x="165" y="' . (30 + $i * 24) . '" width="12" height="12" rx="2" fill="' . $col . '"/>' . svg_txt(183, 40 + $i * 24, $k . ': ' . $nn, 'font-size="11.5" fill="#333"');
        $a0 = $a1; $i++;
    }
    $anillo .= svg_txt(80, 92, (string)$tot, 'font-size="24" font-weight="800" fill="' . $OSC . '" text-anchor="middle"') . svg_txt(80, 108, 'testigos', 'font-size="10" fill="#666" text-anchor="middle"') . '</svg>';
}

$logo = '/assets/img/logo.png';
$fotoPortada = $conFotos ? $base . 'foto/' . $fotos[0] : ($hayMapa ? $base . 'mapa/parcela.png' : '');
if (!$tok) { $fotoPortada = $conFotos ? $base . 'foto=' . $fotos[0] : ($hayMapa ? $base . 'mapa=parcela' : ''); }
$img = fn(string $que) => $tok ? $base . $que : $base . str_replace(['foto/', 'mapa/', '.png'], ['foto=', 'mapa=', ''], $que);
$enlFormato = $tok ? ($conFotos ? $base . 'sin-fotos/' : $base) : ($base . 'f=' . ($conFotos ? 'sinfotos' : 'fotos'));
$ogImg = $tok && $fotoPortada ? $web . $fotoPortada : $web . '/assets/img/logo.png';

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; font-src 'self'; script-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
?><!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">
<title>Su informe de valoración · <?= $h($titulo) ?> · <?= $h($E['MARCA']) ?></title>
<meta property="og:type" content="website"><meta property="og:site_name" content="<?= $h($E['MARCA']) ?>">
<meta property="og:title" content="<?= $h('Informe de valoración: ' . $titulo) ?>">
<meta property="og:description" content="<?= $h('Valor de mercado, ' . (int)$c['n'] . ' viviendas comparables verificables y la tendencia de precios de ' . $zonaNom . '. Ábralo aquí.') ?>">
<meta property="og:image" content="<?= $h($ogImg) ?>">
<link rel="icon" href="/assets/img/favicon.svg">
<link rel="stylesheet" href="/crm/informe.css">
</head><body class="<?= $conFotos ? 'con-fotos' : 'sin-fotos' ?>">
<?php if ($borrador): ?><div class="borr">BORRADOR</div><?php endif; ?>
<header class="web"><a href="<?= $h($utm('/', 'cabecera')) ?>"><img src="<?= $h($logo) ?>" alt="<?= $h($E['MARCA']) ?>" width="170" height="43"></a>
<nav><?php if ($urlZona): ?><a href="<?= $h($utm($urlZona, 'menu-zona')) ?>">Precios en <?= $h($zonaNom) ?></a><?php endif; ?><a href="<?= $h($utm('/venta-viviendas/', 'menu-comprar')) ?>">Viviendas en venta</a><a href="<?= $h($utm('/guias/vender-casa-en-toledo/', 'menu-guia')) ?>">Guía para vender</a><a class="cta" href="#visita">Pedir visita gratis</a></nav></header>
<div class="barra"><button class="btn-imprimir">Imprimir o guardar en PDF</button><a href="<?= $h($enlFormato) ?>"><?= $conFotos ? 'Ver versión sin fotos' : ($fotos ? 'Ver versión con fotos' : '') ?></a></div>

<main class="hoja">
<!-- PORTADA -->
<section class="portada<?= $fotoPortada ? ' con-img' : '' ?>"<?= $fotoPortada ? ' style="background-image:linear-gradient(180deg,rgba(30,19,13,.25),rgba(30,19,13,.92) 70%),url(\'' . $h($fotoPortada) . '\')"' : '' ?>>
<div class="p-top"><img src="<?= $h($logo) ?>" alt="" class="p-logo"><span>Informe de valoración de mercado<br><b>Ref. <?= $h($ref) ?></b> · <?= $h($fecha($d['emitida'])) ?></span></div>
<div class="p-cuerpo"><h1><?= $h($titulo) ?></h1><p class="dir"><?= $h($s['direccion']) ?><?= $cli ? '<br>Preparado para <b>' . $h(trim($cli['nombre'] . ' ' . $cli['apellidos'])) . '</b>' : '' ?></p>
<small>Valor de mercado estimado</small><div class="val"><?= $h($eur($c['valor'])) ?></div>
<div class="rng">Horquilla de mercado <b><?= $h($eur($c['min'] ?? null)) ?></b> – <b><?= $h($eur($c['max'] ?? null)) ?></b></div>
<span class="sello <?= $completo ? '' : 'prov' ?>"><?= $completo ? '✔ Informe completo · ' . (int)$c['n'] . ' testigos verificables' : 'Informe provisional · ' . (int)$c['n'] . ' testigos (mínimo ' . (int)$c['minimo'] . ')' ?></span>
<?php if ($tendTxt): ?><span class="sello t-<?= $tendClase ?>"><?= $h($tendTxt) ?></span><?php endif; ?></div>
</section>

<div class="importante"><b>Este precio puede variar cuando veamos la vivienda.</b> Lo hemos calculado con los datos de Catastro y con <?= (int)$c['n'] ?> viviendas parecidas, sin entrar en ella. La reforma, las vistas, la luz, el ruido o el estado real de la cocina y los baños pueden subirlo o bajarlo.
<a class="btn" href="#visita">¿Quiere que le hagamos una visita sin compromiso y actualicemos el informe?</a></div>

<div class="kpis">
<div><b><?= $h($c['eur_m2'] ? $num($c['eur_m2']) . ' €/m²' : '—') ?></b><span>Precio por m² de su vivienda</span></div>
<div><b><?= $h($s['m2'] ? $num($s['m2']) . ' m²' : '—') ?></b><span>Superficie construida<?= !empty($cat['m2']) ? ' (Catastro)' : '' ?></span></div>
<div><b><?= (int)$c['n'] ?></b><span>Viviendas comparadas</span></div>
<div><b><?= $h($fiab) ?></b><span>Fiabilidad (dispersión <?= isset($c['cv']) ? round($c['cv'] * 100) : '—' ?> %)</span></div>
<div><b><?= $h(!empty($z['venta']) ? $num($z['venta']) . ' €/m²' : '—') ?></b><span>Media publicada de la zona</span></div>
<div class="<?= $T && $T['suficiente'] ? 't-' . $tendClase : '' ?>"><b><?= $h($T && $T['suficiente'] ? $pct($T['var12'] ?? $T['var6'] ?? $T['var3']) : '—') ?></b><span>Variación de la zona en <?= $T && $T['suficiente'] ? ($T['var12'] !== null ? '12' : ($T['var6'] !== null ? '6' : '3')) : '' ?> meses</span></div>
</div>

<h2>Dónde está su precio</h2>
<?= $termo ?>
<?php if ($salida): ?><div class="salida"><div>Precio de salida recomendado<b><?= $h($eur($salida)) ?></b></div><p>Deja un pequeño margen para negociar sin salirse del mercado. Si la vivienda sale por encima de la horquilla, suele tardar más en venderse y acaba bajando de precio: pierde atractivo en los portales y los compradores la ven «quemada».</p></div><?php endif; ?>

<!-- TENDENCIA -->
<h2>¿Sube o baja el precio en <?= $h($zonaNom) ?>?</h2>
<?php if ($T && $T['suficiente']): ?>
<div class="tendencia t-<?= $tendClase ?>"><div class="t-big"><?= $h($tendTxt) ?></div>
<div class="t-sub"><?= $T['var_racha'] !== null ? 'En ese tiempo ha pasado de ' . $h($num($vs[$ini])) . ' a ' . $h($num($T['ultimo'])) . ' €/m² (' . $h($pct($T['var_racha'])) . ').' : '' ?> Último dato: <?= $h($mesTxt($T['ultimo_mes'])) ?>.</div></div>
<?= $tend ?>
<div class="dos"><div><?= $varsvg ?></div><div><p><b>Qué significa para usted:</b>
<?php if ($T['direccion'] === 'sube'): ?> el mercado le acompaña. Es buen momento para salir a un precio ajustado: los compradores ven que los precios suben y deciden antes.
<?php elseif ($T['direccion'] === 'baja'): ?> el mercado se está enfriando. Salir con un precio realista desde el primer día es más importante que nunca: esperar suele significar vender por menos.
<?php else: ?> el mercado está tranquilo. El precio lo marcará sobre todo cómo se presente la vivienda frente a las que compiten con ella.
<?php endif; ?></p><p class="nota">Fuente de la serie: <?= $h($T['fuente']) ?>. Un mes cuenta como estable si varía menos de un 0,25 %.</p></div></div>
<?php elseif ($T && !empty($T['puntos'])): ?>
<?= $tend ?><p class="nota">Todavía tenemos pocos meses de datos de esta zona (<?= count($T['puntos']) ?>) para hablar de tendencia con rigor. En la visita le enseñamos la evolución con los últimos datos. Fuente: <?= $h($T['fuente']) ?>.</p>
<?php else: ?><p class="nota">Todavía no tenemos una serie mensual de precios de esta zona con la que medir la tendencia sin inventar nada. En la visita le explicamos cómo se está moviendo el mercado de su calle.</p><?php endif; ?>

<!-- LA VIVIENDA -->
<h2 class="salto">1. Su vivienda</h2>
<div class="dos"><div class="ficha">
<div><span>Tipo</span><b><?= $h($TI[$s['tipo']] ?? '') ?></b></div><div><span>Superficie construida</span><b><?= $h($s['m2'] ? $s['m2'] . ' m²' : '—') ?></b></div>
<div><span>Habitaciones</span><b><?= $h($s['hab'] ?: '—') ?></b></div><div><span>Baños</span><b><?= $h($s['banos'] ?: '—') ?></b></div>
<div><span>Planta</span><b><?= $h($s['planta'] ?: '—') ?></b></div><div><span>Año de construcción</span><b><?= $h($s['ano'] ?? '' ?: '—') ?></b></div>
<div><span>Estado</span><b><?= $h($CO[$s['conservacion']] ?? '—') ?></b></div><div><span>Extras</span><b><?= $h($extras ?: '—') ?></b></div>
</div>
<?php if ($hayMapa): ?><figure class="mapa"><img src="<?= $h($img('mapa/parcela.png')) ?>" alt="Plano catastral sobre foto aérea" loading="lazy"><figcaption>Parcela en el plano catastral sobre la foto aérea del PNOA. Fuentes: Dirección General del Catastro · PNOA © Instituto Geográfico Nacional (CC BY 4.0).</figcaption></figure><?php endif; ?>
</div>

<div class="catastro"><h3>Datos oficiales de Catastro</h3>
<?php if ($cat && !empty($cat['m2'])): ?><div class="ficha">
<div><span>Referencia catastral</span><b><?= $h($cat['rc']) ?></b></div><div><span>Superficie construida</span><b><?= $h($num($cat['m2'])) ?> m²</b></div>
<div><span>Uso principal</span><b><?= $h($cat['uso'] ?: '—') ?></b></div><div><span>Año de construcción</span><b><?= $h($cat['ano'] ?: '—') ?></b></div>
<?php if (!empty($cat['participacion'])): ?><div><span>Participación en el edificio</span><b><?= $h($cat['participacion']) ?> %</b></div><?php endif; ?>
<?php if (!empty($cat['suelo'])): ?><div><span>Superficie de la parcela</span><b><?= $h($num($cat['suelo'])) ?> m²</b></div><?php endif; ?>
<div><span>Valor catastral</span><b><?= $valCat ? $h($eur($valCat)) : 'Consúltelo en su recibo del IBI' ?></b></div>
<?php if ($valCat && $c['valor']): ?><div><span>Valor de mercado / valor catastral</span><b><?= $h($num($c['valor'] / $valCat, 2)) ?> veces</b></div><?php endif; ?>
</div>
<?php if (!empty($cat['construcciones'])): ?><table class="mini"><tr><th>Elemento construido (Catastro)</th><th>Planta</th><th class="n">m²</th></tr><?php foreach ($cat['construcciones'] as $k): ?><tr><td><?= $h($k['uso']) ?></td><td><?= $h($k['planta']) ?></td><td class="n"><?= $h($k['m2']) ?></td></tr><?php endforeach; ?></table><?php endif; ?>
<p class="nota">Datos públicos de la Sede Electrónica del Catastro consultados el <?= $h($fecha($cat['consultado'] ?? '')) ?>. <a href="https://www1.sedecatastro.gob.es/CYCBienInmueble/OVCConCiud.aspx?RefC=<?= $h(rawurlencode(substr((string)$cat['rc'], 0, 14))) ?>" rel="noopener" target="_blank">Compruébelos en Catastro</a>. El valor catastral no es público: solo lo ve el titular (aparece en el recibo del IBI). <?= $valCat ? 'El que figura aquí nos lo ha facilitado usted.' : '' ?> El valor catastral sirve para impuestos y suele estar muy por debajo del precio de mercado.</p>
<?php else: ?><p class="nota">Ref. catastral: <?= $h($s['rc'] ?: '—') ?>. Superficie y año según la información de la vivienda.</p><?php endif; ?></div>

<?php if ($conFotos): ?><h2 class="salto">2. Fotos de la vivienda</h2>
<div class="galeria"><?php foreach ($fotos as $i => $f): ?><img src="<?= $h($img('foto/' . $f)) ?>" alt="Foto <?= $i + 1 ?> de la vivienda" loading="lazy"><?php endforeach; ?></div><?php endif; ?>

<!-- MERCADO -->
<h2 class="salto"><?= $conFotos ? '3' : '2' ?>. Mercado de <?= $h($zonaNom) ?></h2>
<?php if (!empty($z['venta'])): ?><p>El precio medio publicado de la vivienda en venta en <b><?= $h($z['nombre']) ?></b> es de <b><?= $h($num($z['venta'])) ?> €/m²</b> (fuente: <?= $h($z['fuente']) ?>). Es la media de toda la zona y no distingue estado, planta ni extras. Por eso su valoración sale de comparar con viviendas parecidas, una a una.</p>
<?php else: ?><p>No hay precio medio publicado de esta zona en el informe que usamos como referencia, así que el valor sale solo de la comparación con viviendas parecidas.</p><?php endif; ?>
<?= $comp ?>
<?php if ($rank): ?><h3>Su zona frente a las de alrededor</h3><p><?= $h($rankTxt) ?></p><?= $rank ?><p class="nota">Precio medio publicado de cada zona. Fuente: <?= $h($z['fuente'] ?? '') ?>.</p><?php endif; ?>
<?php if ($urlZona): ?><p class="enlace-web"><a href="<?= $h($utm($urlZona, 'mercado-zona')) ?>">Vea en nuestra web los precios, las calles y las viviendas a la venta en <?= $h($zonaNom) ?> →</a></p><?php endif; ?>

<!-- TESTIGOS -->
<h2 class="salto"><?= $conFotos ? '4' : '3' ?>. Las <?= (int)$c['n'] ?> viviendas con las que la hemos comparado</h2>
<p>Hemos elegido viviendas parecidas de la zona, en venta o ya vendidas. A cada una le ajustamos el precio por m² para igualarla a la suya: tamaño, estado, planta y ascensor, antigüedad y extras. A los precios de oferta les quitamos un <?= $h($num((float)$v['negociacion'] * 100, 1)) ?> % de negociación, porque casi nunca se vende al precio del anuncio. <b>Cada testigo de portal lleva su enlace para que pueda comprobarlo.</b></p>
<table class="testigos"><tr><th>#</th><th>Situación y características</th><th>Fuente</th><th class="n">Precio</th><th class="n">m²</th><th class="n">€/m²</th><th class="n">Ajuste</th><th class="n">€/m² ajustado</th></tr>
<?php foreach ($usados as $i => $r): $aj = $r['factor_total'] * (1 - $r['negociacion']); $enl = preg_match('#^https?://#i', (string)($r['enlace'] ?? '')) ? (string)$r['enlace'] : ''; ?>
<tr><td><span class="num"><?= $i + 1 ?></span></td><td><b><?= $h($calle($r['direccion'])) ?></b><br><span class="nota"><?= $h($r['zona']) ?> · <?= $h($TI[$r['tipo']] ?? '') ?><?= $r['hab'] ? ' · ' . (int)$r['hab'] . ' hab.' : '' ?><?= $r['planta'] ? ' · pl. ' . $h($r['planta']) : '' ?> · <?= $h($CO[$r['conservacion']] ?? '') ?></span></td>
<td><?= $h($FU[$r['fuente']] ?? $r['fuente']) ?><br><span class="nota"><?= $r['tipo_precio'] === 'cierre' ? 'Venta cerrada' : 'Oferta' ?> · <?= $h($r['fecha'] ? date('d/m/Y', strtotime((string)$r['fecha'])) : '') ?></span>
<?php if ($enl): ?><br><a class="ver" href="<?= $h($enl) ?>" rel="noopener nofollow" target="_blank">Ver anuncio ↗</a><?php elseif ($r['tipo_precio'] === 'cierre'): ?><br><span class="nota">Dato de venta: sin anuncio público</span><?php endif; ?></td>
<td class="n" data-l="Precio"><?= $h($eur($r['precio'])) ?></td><td class="n" data-l="m²"><?= (int)$r['m2'] ?></td><td class="n" data-l="€/m²"><?= $h($num($r['eur_m2'])) ?></td>
<td class="n" data-l="Ajuste"><?= ($aj >= 1 ? '+' : '') . round(($aj - 1) * 100) ?> %</td><td class="n fin" data-l="€/m² ajustado"><b><?= $h($num($r['eur_m2_hom'])) ?></b></td></tr>
<?php endforeach; ?></table>
<p class="nota">Las direcciones salen sin número para proteger a sus propietarios. Los anuncios de portales pueden retirarse con el tiempo; la fecha indica cuándo lo consultamos. Si un enlace ya no funciona, es que esa vivienda se ha vendido o retirado.</p>
<?php if ($fuera): ?><p class="nota">Hemos revisado otras <?= count($fuera) ?> viviendas que no entran en el cálculo por ser poco parecidas o tener precios fuera de lo normal en la zona.</p><?php endif; ?>
<h3>Cada testigo, ya ajustado a su vivienda</h3><?= $svgT ?><p class="nota">Barras oscuras: ventas cerradas. Barras claras: ofertas, ya con el descuento de negociación.</p>
<?php if ($nube): ?><h3>Tamaño y precio: dónde se sitúa su vivienda</h3><?= $nube ?><p class="nota">Cada punto negro es un testigo (el número es el de la tabla). El punto rojo es su vivienda.</p><?php endif; ?>
<?php if ($anillo): ?><div class="dos junto"><div><h3>De dónde salen los datos</h3><?= $anillo ?></div><div><h3>Por qué es fiable</h3><p>Usamos <?= $completo ? 'al menos ' . (int)$c['minimo'] : (int)$c['n'] ?> testigos y apartamos solos los que se salen de lo normal. La dispersión entre testigos ajustados es del <?= isset($c['cv']) ? round($c['cv'] * 100) : '—' ?> %: <?= ['alta' => 'muy baja, los datos coinciden mucho', 'media' => 'moderada', 'baja' => 'alta, por lo que conviene la visita para afinar'][$c['fiabilidad'] ?? ''] ?? '' ?>.</p></div></div><?php endif; ?>

<!-- RESULTADO -->
<h2 class="salto"><?= $conFotos ? '5' : '4' ?>. Resultado</h2>
<p>La media ponderada del precio por m² ajustado es de <b><?= $h($c['eur_m2'] ? $num($c['eur_m2']) . ' €/m²' : '—') ?></b>. Pesan más las viviendas que más se parecen a la suya, los datos más recientes y las ventas cerradas. Multiplicado por <?= $h($s['m2'] ? $s['m2'] . ' m²' : '—') ?>, el <b>valor de mercado estimado es de <?= $h($eur($c['valor'])) ?></b>, dentro de una horquilla de <?= $h($eur($c['min'] ?? null)) ?> a <?= $h($eur($c['max'] ?? null)) ?> (el 60 % central de los testigos).</p>
<?php if (trim((string)$v['conclusiones']) !== ''): ?><div class="conclus"><b>Conclusiones de su agente</b><p><?= nl2br($h($v['conclusiones'])) ?></p></div><?php endif; ?>

<!-- VISITA (llamada a la acción) -->
<section class="visita" id="visita"><h2>¿Afinamos el precio con una visita?</h2>
<p>Este informe se ha hecho sin ver su vivienda. <b>El precio recomendado puede cambiar</b> cuando la veamos: reformas, vistas, luz u orientación pueden sumar. En una visita sin compromiso de 30 minutos lo comprobamos y le <b>actualizamos el informe gratis</b>.</p>
<form data-api="contacto" class="f-visita"><input type="hidden" name="ref" value="<?= $h($ref) ?>"><input type="hidden" name="mensaje" value="<?= $h('Quiero una visita sin compromiso para actualizar mi informe de valoración ' . $ref . '.') ?>">
<label>Nombre<input name="nombre" required autocomplete="name" value="<?= $h($cli['nombre'] ?? '') ?>"></label>
<label>Teléfono<input name="telefono" type="tel" required autocomplete="tel" value="<?= $h($cli['telefono'] ?? '') ?>"></label>
<label class="chk"><input type="checkbox" name="rgpd" value="1"> He leído y acepto la <a href="/privacidad/" target="_blank">política de privacidad</a>.</label>
<button type="submit">Quiero la visita sin compromiso</button><p class="form-msg" role="status"></p></form>
<p class="solo-papel">Pídala en <b><?= $h(preg_replace('#^https?://#', '', $web)) ?></b> o escríbanos a <b><?= $h($E['EMAIL'] ?? '') ?></b> indicando la referencia <b><?= $h($ref) ?></b>.</p>
<?php if (!empty($E['TELEFONO'])): ?><p>O llámenos: <a href="tel:<?= $h(preg_replace('/\s/', '', $E['TELEFONO'])) ?>"><b><?= $h($E['TELEFONO']) ?></b></a></p><?php endif; ?></section>

<section class="mas"><h3>Siga informándose en nuestra web</h3><div class="tarjetas">
<?php if ($urlZona): ?><a href="<?= $h($utm($urlZona, 'tarjeta-zona')) ?>"><b>Precios en <?= $h($zonaNom) ?></b><span>Calles, precio por m² y viviendas a la venta</span></a><?php endif; ?>
<a href="<?= $h($utm('/guias/vender-casa-en-toledo/', 'tarjeta-guia')) ?>"><b>Guía para vender su casa</b><span>Pasos, papeles, impuestos y plazos</span></a>
<a href="<?= $h($utm('/venta-viviendas/', 'tarjeta-comprar')) ?>"><b>¿Busca otra vivienda?</b><span>Vea lo que tenemos a la venta</span></a>
<a href="<?= $h($utm('/valora-tu-vivienda/', 'tarjeta-valorador')) ?>"><b>¿Conoce a otro propietario?</b><span>Puede valorar su casa gratis en nuestra web</span></a>
</div></section>

<!-- MÉTODO -->
<h2><?= $conFotos ? '6' : '5' ?>. Método y condiciones</h2>
<p class="nota">Hemos usado el <b>método de comparación</b> con homogeneización de testigos, siguiendo como criterio técnico la Orden ECO/805/2003, de 27 de marzo, sobre normas de valoración de bienes inmuebles (BOE núm. 85, de 9 de abril de 2003). Los ajustes son: superficie (las viviendas pequeñas suelen tener más €/m²), estado de conservación, planta y ascensor, antigüedad y extras (garaje, terraza, piscina, trastero, exterior). Los testigos con un ajuste total de más del 30 % o con precios anómalos frente al resto se apartan solos.</p>
<div class="aviso"><b>Importante:</b> este documento es un <b>informe de valoración de mercado</b> elaborado por <?= $h($E['RAZON_SOCIAL'] ?? $E['MARCA']) ?> para orientar la venta o el alquiler. <b>No es una tasación oficial</b>: no sirve para hipotecas ni para otros fines que exijan la tasación de una sociedad homologada por el Banco de España. <b>El precio recomendado puede variar tras ver la vivienda.</b> Validez: 3 meses desde la fecha del informe. Se basa en datos públicos de Catastro, en lo que nos ha indicado el propietario y en precios de mercado de fuentes públicas o propias. No se han comprobado cargas ni la situación registral.</div>

<div class="firma"><div><b><?= $h($ag['nombre'] ?? '') ?></b><br><?= $h($E['MARCA']) ?><?= !empty($ag['email']) ? '<br>' . $h($ag['email']) : '' ?></div>
<div><?= $h($E['RAZON_SOCIAL'] ?? '') ?><?= !empty($E['CIF']) ? ' · CIF ' . $h($E['CIF']) : '' ?><br><?= $h(($E['DIRECCION'] ?? '') . ', ' . ($E['CP'] ?? '') . ' ' . ($E['CIUDAD'] ?? '')) ?><br><?= $h($E['EMAIL'] ?? '') ?><?= !empty($E['TELEFONO']) ? ' · ' . $h($E['TELEFONO']) : '' ?><br><a href="<?= $h($utm('/', 'firma')) ?>"><?= $h(preg_replace('#^https?://#', '', $web)) ?></a></div></div>
</main>
<a class="flotante" href="#visita">Pedir visita gratis</a>
<script src="/crm/imprimir.js"></script>
<script src="/assets/js/web.js"></script>
</body></html>
