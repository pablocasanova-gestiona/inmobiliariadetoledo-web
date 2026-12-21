<?php
// CRM · Informe de valoración para el cliente. ?t=<token> (enlace del cliente, solo lectura) o ?id=<n> (vista previa, con sesión).
declare(strict_types=1);
require __DIR__ . '/_lib.php';
require __DIR__ . '/_valorar.php';
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'; frame-ancestors 'none'; base-uri 'none'");

function no(int $c, string $m): never { http_response_code($c); echo '<!doctype html><meta charset="utf-8"><title>Informe</title><p style="font:16px Arial;padding:30px">' . htmlspecialchars($m) . '</p>'; exit; }
if (!crm_es_https()) no(403, 'Este informe solo se puede ver con conexión segura.');
$p = crm_bd(); val_tablas($p);
$borrador = false;
if (!empty($_GET['t'])) {
    $t = preg_replace('/[^a-f0-9]/', '', (string)$_GET['t']);
    if (strlen($t) !== 32 || crm_frenar('inf:' . crm_ip(), 60, 600)) no(404, 'Informe no encontrado.');
    $s = $p->prepare('SELECT instantanea FROM valoraciones WHERE token=? AND estado=\'emitida\''); $s->execute([$t]); $j = $s->fetchColumn();
    if (!$j) { crm_intento('inf:' . crm_ip()); no(404, 'Informe no encontrado o retirado.'); }
    $d = json_decode((string)$j, true);
} else {
    $u = crm_usuario(); if (!$u) no(401, 'Entra en el CRM para ver la vista previa.');
    $d = val_datos((int)($_GET['id'] ?? 0)); if (!$d) no(404, 'No existe esa valoración.');
    $d['zona'] = val_zona($d['inmueble']); $d['agente'] = $u; $d['emitida'] = crm_ahora(); $borrador = true;
}
$E = json_decode((string)@file_get_contents(__DIR__ . '/_empresa.json'), true) ?: ['MARCA' => 'Inmobiliaria de Toledo'];
$v = $d['valoracion']; $s = $d['inmueble']; $c = $d['calculo']; $z = $d['zona'] ?? null; $cli = $d['cliente'] ?? null; $ag = $d['agente'] ?? [];
$h = fn($x) => htmlspecialchars((string)$x, ENT_QUOTES, 'UTF-8');
$eur = fn($n) => $n === null || $n === '' ? '—' : number_format((float)$n, 0, ',', '.') . ' €';
$num = fn($n) => number_format((float)$n, 0, ',', '.');
$calle = fn($x) => trim(preg_replace('/[\s,]*(n[º°o]\.?\s*)?\d.*$/u', '', (string)$x), " ,") ?: '—';
$fecha = function ($f) { if (!$f) return ''; $m = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre']; $t = strtotime((string)$f); return date('j', $t) . ' de ' . $m[(int)date('n', $t) - 1] . ' de ' . date('Y', $t); };
$TI = CRM_TIPOS_INM; $FU = VAL_FUENTES; $CO = ['reformar' => 'A reformar', 'bueno' => 'Buen estado', 'reformado' => 'Reformado', 'nuevo' => 'Obra nueva'];
$usados = array_values(array_filter($c['filas'], fn($r) => (int)($r['incluido'] ?? 1) === 1 && empty($r['atipico'])));
$fuera = array_values(array_filter($c['filas'], fn($r) => !((int)($r['incluido'] ?? 1) === 1 && empty($r['atipico']))));
$fiab = ['alta' => 'Alta', 'media' => 'Media', 'baja' => 'Baja'][$c['fiabilidad'] ?? ''] ?? '—';
$completo = !empty($c['suficiente']);
$salida = $v['precio_salida'] ?: ($c['valor'] ? (int)(min(round($c['valor'] * 1.04 / 1000) * 1000, $c['max'] ?? PHP_INT_MAX)) : null);
$extras = implode(' · ', array_filter(array_map(fn($k, $t) => !empty($s[$k]) ? $t : null, ['ascensor', 'garaje', 'terraza', 'piscina', 'trastero', 'exterior'], ['Ascensor', 'Garaje', 'Terraza', 'Piscina', 'Trastero', 'Exterior'])));
$ref = 'VAL-' . date('Y', strtotime((string)$d['emitida'])) . '-' . str_pad((string)$v['id'], 4, '0', STR_PAD_LEFT);
$finalidad = ['venta' => 'Fijar el precio de venta', 'alquiler' => 'Fijar la renta de alquiler', 'herencia' => 'Herencia o reparto', 'divorcio' => 'Divorcio o liquidación', 'otra' => 'Otra'][$v['finalidad']] ?? '';

// Gráfico: €/m² ajustado de cada testigo frente al resultado y a la media publicada de la zona.
$svg = '';
if ($usados && $c['eur_m2']) {
    $vals = array_column($usados, 'eur_m2_hom'); $refs = array_filter([$c['eur_m2'], $z['venta'] ?? null]);
    $mx = max(array_merge($vals, $refs)) * 1.04; $lo = floor(min(array_merge($vals, $refs)) * 0.88 / 100) * 100; $W = 640; $fh = 18; $H = count($usados) * $fh + 40; $x0 = 150;
    $sc = fn($v) => $x0 + ($W - $x0 - 50) * max(0, $v - $lo) / max(1, $mx - $lo);
    $svg = '<svg viewBox="0 0 ' . $W . ' ' . $H . '" width="100%" role="img" aria-label="Precio por metro cuadrado ajustado de cada testigo">';
    foreach ($usados as $i => $r) {
        $y = 10 + $i * $fh;
        $svg .= ($i === 0 ? '<text x="' . $x0 . '" y="' . ($H - 2) . '" font-size="9" fill="#999">' . $num($lo) . ' €/m²</text>' : '') . '<text x="' . ($x0 - 6) . '" y="' . ($y + 12) . '" font-size="10" text-anchor="end" fill="#555">' . $h(mb_strimwidth($calle($r['direccion']) . ' (' . $r['zona'] . ')', 0, 30, '…')) . '</text>'
            . '<rect x="' . $x0 . '" y="' . ($y + 2) . '" width="' . round($sc($r['eur_m2_hom']) - $x0) . '" height="12" fill="#d9cfcb"/>'
            . '<text x="' . (round($sc($r['eur_m2_hom'])) + 4) . '" y="' . ($y + 12) . '" font-size="10" fill="#333">' . $num($r['eur_m2_hom']) . '</text>';
    }
    $yb = 10 + count($usados) * $fh;
    $svg .= '<line x1="' . round($sc($c['eur_m2'])) . '" x2="' . round($sc($c['eur_m2'])) . '" y1="4" y2="' . $yb . '" stroke="#C60B12" stroke-width="2"/>'
        . '<text x="' . round($sc($c['eur_m2'])) . '" y="' . ($yb + 14) . '" font-size="11" font-weight="700" fill="#C60B12" text-anchor="middle">Resultado ' . $num($c['eur_m2']) . ' €/m²</text>';
    if (!empty($z['venta'])) $svg .= '<line x1="' . round($sc($z['venta'])) . '" x2="' . round($sc($z['venta'])) . '" y1="4" y2="' . $yb . '" stroke="#1E130D" stroke-dasharray="4 3"/>'
        . '<text x="' . round($sc($z['venta'])) . '" y="' . ($yb + 28) . '" font-size="10" fill="#1E130D" text-anchor="middle">Media publicada de la zona ' . $num($z['venta']) . ' €/m²</text>';
    $svg .= '</svg>';
}
$logo = is_file(dirname(__DIR__) . '/assets/img/logo.png') ? '/assets/img/logo.png' : '';
?><!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">
<title>Informe de valoración <?= $h($ref) ?> · <?= $h($E['MARCA']) ?></title>
<style>
@page{size:A4;margin:16mm 14mm}
*{box-sizing:border-box}body{margin:0;background:#efebe8;color:#1E130D;font:13px/1.5 "Open Sans",Arial,Helvetica,sans-serif}
.hoja{max-width:820px;margin:20px auto;background:#fff;padding:34px 40px;box-shadow:0 2px 12px rgba(0,0,0,.08);position:relative}
h1{font-size:26px;margin:0 0 4px}h2{font-size:16px;margin:26px 0 10px;padding-bottom:5px;border-bottom:2px solid #C60B12;text-transform:uppercase;letter-spacing:.04em}
.cab{display:flex;align-items:center;justify-content:space-between;border-bottom:4px solid #C60B12;padding-bottom:14px;margin-bottom:22px}.cab img{height:46px}
.cab .r{text-align:right;font-size:12px;color:#555}
.portada{background:#1E130D;color:#fff;padding:22px 24px;border-radius:6px;display:grid;grid-template-columns:1.3fr 1fr;gap:18px;align-items:center}
.portada .val{font-size:38px;font-weight:800;line-height:1.1}.portada small{color:#d9cfcb;display:block}.portada .rng{font-size:15px;margin-top:6px}
.sello{display:inline-block;font-size:11px;font-weight:700;padding:3px 9px;border-radius:12px;background:#C60B12;color:#fff;margin-top:8px}.sello.prov{background:#a76400}
.kpis{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-top:14px}.kpis div{border:1px solid #e6e1de;border-left:4px solid #C60B12;padding:8px 10px;border-radius:4px}.kpis b{display:block;font-size:18px}.kpis span{font-size:11px;color:#666}
table{width:100%;border-collapse:collapse;font-size:11.5px}th,td{text-align:left;padding:6px 5px;border-bottom:1px solid #e6e1de;vertical-align:top}th{background:#f7f3f1;font-size:10.5px;text-transform:uppercase;color:#555}
td.n,th.n{text-align:right;white-space:nowrap}
.ficha{display:grid;grid-template-columns:1fr 1fr;gap:4px 24px}.ficha div{display:flex;justify-content:space-between;border-bottom:1px dotted #ddd;padding:3px 0}.ficha span{color:#666}
.nota{font-size:11px;color:#666}.aviso{background:#fff7ec;border-left:4px solid #a76400;padding:10px 12px;font-size:12px}
.salida{border:2px solid #C60B12;border-radius:6px;padding:12px 16px;margin-top:12px}.salida b{font-size:20px;color:#C60B12}
.firma{display:flex;justify-content:space-between;gap:20px;margin-top:22px}.firma div{flex:1;border-top:1px solid #999;padding-top:6px;font-size:12px}
.borr{position:fixed;top:40%;left:0;right:0;text-align:center;font-size:90px;font-weight:800;color:rgba(198,11,18,.08);transform:rotate(-20deg);pointer-events:none}
.imprimir{text-align:center;margin:14px}.imprimir button{background:#C60B12;color:#fff;border:0;padding:10px 18px;border-radius:6px;font-weight:700;cursor:pointer}
.salto{page-break-before:always}
@media print{body{background:#fff}.hoja{box-shadow:none;margin:0;padding:0;max-width:none}.imprimir{display:none}}
@media(max-width:640px){.hoja{padding:18px}.portada,.ficha{grid-template-columns:1fr}.kpis{grid-template-columns:1fr 1fr}.portada .val{font-size:30px}}
</style></head><body>
<?php if ($borrador): ?><div class="borr">BORRADOR</div><?php endif; ?>
<div class="imprimir"><button class="btn-imprimir">Imprimir o guardar en PDF</button></div>
<main class="hoja">
<div class="cab"><?php if ($logo): ?><img src="<?= $h($logo) ?>" alt="<?= $h($E['MARCA']) ?>"><?php else: ?><b><?= $h($E['MARCA']) ?></b><?php endif; ?>
<div class="r"><b>Informe de valoración de mercado</b><br>Ref. <?= $h($ref) ?> · <?= $h($fecha($d['emitida'])) ?></div></div>

<h1><?= $h(($TI[$s['tipo']] ?? 'Vivienda') . ' en ' . ($s['zona'] ?: $s['direccion'])) ?></h1>
<p><?= $h($s['direccion']) ?><?= $cli ? ' · Para: <b>' . $h(trim($cli['nombre'] . ' ' . $cli['apellidos'])) . '</b>' : '' ?><?= $finalidad ? ' · Finalidad: ' . $h($finalidad) : '' ?></p>

<section class="portada"><div><small>Valor de mercado estimado</small><div class="val"><?= $h($eur($c['valor'])) ?></div>
<div class="rng">Horquilla de mercado: <b><?= $h($eur($c['min'] ?? null)) ?></b> – <b><?= $h($eur($c['max'] ?? null)) ?></b></div>
<span class="sello <?= $completo ? '' : 'prov' ?>"><?= $completo ? 'Informe completo · ' . (int)$c['n'] . ' testigos' : 'Informe provisional · ' . (int)$c['n'] . ' testigos (mínimo ' . (int)$c['minimo'] . ')' ?></span></div>
<div><small>Superficie construida</small><b style="font-size:20px"><?= $h($s['m2'] ? $num($s['m2']) . ' m²' : '—') ?></b><small style="margin-top:8px">Precio por m² resultante</small><b style="font-size:20px"><?= $h($c['eur_m2'] ? $num($c['eur_m2']) . ' €/m²' : '—') ?></b></div></section>

<div class="kpis"><div><b><?= (int)$c['n'] ?></b><span>Testigos utilizados</span></div><div><b><?= $h($fiab) ?></b><span>Fiabilidad (dispersión <?= isset($c['cv']) ? round($c['cv'] * 100) : '—' ?> %)</span></div>
<div><b><?= $h(!empty($z['venta']) ? $num($z['venta']) . ' €/m²' : '—') ?></b><span>Media publicada de la zona</span></div>
<div><b><?= $h(!empty($z['venta']) && $c['eur_m2'] ? (($c['eur_m2'] >= $z['venta'] ? '+' : '') . round(($c['eur_m2'] / $z['venta'] - 1) * 100) . ' %') : '—') ?></b><span>Diferencia con la zona</span></div></div>

<?php if ($salida): ?><div class="salida">Precio de salida recomendado: <b><?= $h($eur($salida)) ?></b><br><span class="nota">Deja un margen de negociación sobre el valor de mercado. Por encima de la horquilla, la vivienda suele tardar más en venderse y acaba bajando de precio.</span></div><?php endif; ?>

<h2>1. La vivienda</h2>
<div class="ficha">
<div><span>Tipo</span><b><?= $h($TI[$s['tipo']] ?? '') ?></b></div><div><span>Superficie construida</span><b><?= $h($s['m2'] ? $s['m2'] . ' m²' : '—') ?></b></div>
<div><span>Habitaciones</span><b><?= $h($s['hab'] ?: '—') ?></b></div><div><span>Baños</span><b><?= $h($s['banos'] ?: '—') ?></b></div>
<div><span>Planta</span><b><?= $h($s['planta'] ?: '—') ?></b></div><div><span>Año de construcción</span><b><?= $h($s['ano'] ?? '' ?: '—') ?></b></div>
<div><span>Estado</span><b><?= $h($CO[$s['conservacion']] ?? '—') ?></b></div><div><span>Ref. catastral</span><b><?= $h($s['rc'] ?: '—') ?></b></div>
</div>
<p><?= $extras ? 'Cuenta con: ' . $h($extras) . '.' : '' ?> <span class="nota">Superficie y año según Catastro o según la visita del agente.</span></p>

<h2>2. Mercado de la zona</h2>
<?php if (!empty($z['venta'])): ?><p>El precio medio publicado de la vivienda en venta en <b><?= $h($z['nombre']) ?></b> es de <b><?= $h($num($z['venta'])) ?> €/m²</b> (fuente: <?= $h($z['fuente']) ?>). Es una media de toda la zona. No distingue el estado, la planta ni los extras de cada vivienda, y por eso esta valoración se hace comparando con viviendas parecidas.</p>
<?php else: ?><p>No hay precio medio publicado de esta zona en el informe que usamos como referencia, así que el valor sale solo de la comparación con viviendas parecidas.</p><?php endif; ?>

<h2>3. Testigos: viviendas comparables</h2>
<p>Hemos comparado la vivienda con <b><?= (int)$c['n'] ?> viviendas parecidas</b> de la zona, en venta o vendidas. A cada una le ajustamos el precio por m² para igualarla a esta vivienda: tamaño, estado, planta y ascensor, antigüedad y extras. A los precios de oferta les descontamos además un <?= round((float)$v['negociacion'] * 100, 1) ?> % de negociación.</p>
<table><tr><th>#</th><th>Situación</th><th>Fuente</th><th class="n">Precio</th><th class="n">m²</th><th class="n">€/m²</th><th class="n">Ajuste</th><th class="n">€/m² ajustado</th></tr>
<?php foreach ($usados as $i => $r): $aj = $r['factor_total'] * (1 - $r['negociacion']); ?>
<tr><td><?= $i + 1 ?></td><td><?= $h($calle($r['direccion'])) ?><br><span class="nota"><?= $h($r['zona']) ?> · <?= $h($TI[$r['tipo']] ?? '') ?><?= $r['hab'] ? ' · ' . (int)$r['hab'] . ' hab.' : '' ?><?= $r['planta'] ? ' · pl. ' . $h($r['planta']) : '' ?> · <?= $h($CO[$r['conservacion']] ?? '') ?></span></td>
<td><?= $h($FU[$r['fuente']] ?? $r['fuente']) ?><br><span class="nota"><?= $r['tipo_precio'] === 'cierre' ? 'Precio de cierre' : 'Precio de oferta' ?> · <?= $h(date('m/Y', strtotime((string)$r['fecha']))) ?></span></td>
<td class="n"><?= $h($eur($r['precio'])) ?></td><td class="n"><?= (int)$r['m2'] ?></td><td class="n"><?= $h($num($r['eur_m2'])) ?></td>
<td class="n"><?= ($aj >= 1 ? '+' : '') . round(($aj - 1) * 100) ?> %</td><td class="n"><b><?= $h($num($r['eur_m2_hom'])) ?></b></td></tr>
<?php endforeach; ?></table>
<?php if ($svg): ?><div style="margin-top:14px"><?= $svg ?></div><?php endif; ?>
<?php if ($fuera): ?><p class="nota">Se han revisado otras <?= count($fuera) ?> viviendas que no entran en el cálculo, por ser poco parecidas o tener precios fuera de lo normal en la zona.</p><?php endif; ?>
<p class="nota">Las direcciones salen sin número para proteger la privacidad de sus propietarios.</p>

<h2 class="<?= count($usados) > 12 ? 'salto' : '' ?>">4. Resultado</h2>
<p>La media ponderada del precio por m² ajustado es de <b><?= $h($c['eur_m2'] ? $num($c['eur_m2']) . ' €/m²' : '—') ?></b>. Pesan más las viviendas que más se parecen a esta, los datos más recientes y los precios de venta cerrada. Multiplicado por <?= $h($s['m2'] ? $s['m2'] . ' m²' : '—') ?>, el <b>valor de mercado estimado es de <?= $h($eur($c['valor'])) ?></b>, dentro de una horquilla de <?= $h($eur($c['min'] ?? null)) ?> a <?= $h($eur($c['max'] ?? null)) ?>. La horquilla recoge el 60 % central de los testigos.</p>
<?php if (trim((string)$v['conclusiones']) !== ''): ?><p><b>Conclusiones del agente:</b> <?= nl2br($h($v['conclusiones'])) ?></p><?php endif; ?>

<h2>5. Método y condiciones</h2>
<p class="nota">Hemos usado el <b>método de comparación</b> con homogeneización de testigos, siguiendo los criterios técnicos de la Orden ECO/805/2003, de 27 de marzo, sobre normas de valoración de bienes inmuebles (BOE núm. 85, de 9 de abril de 2003). Los ajustes son: superficie (las viviendas más pequeñas suelen tener más €/m²), estado de conservación, planta y ascensor, antigüedad y extras (garaje, terraza, piscina, trastero, exterior). Se apartan solos los testigos con precios anómalos frente al resto.</p>
<div class="aviso"><b>Importante:</b> este documento es un <b>informe de valoración de mercado</b> hecho por <?= $h($E['RAZON_SOCIAL'] ?? $E['MARCA']) ?> para orientar la venta o el alquiler. <b>No es una tasación oficial</b>: no sirve para hipotecas ni para otros fines que exijan una tasación de una sociedad homologada por el Banco de España. Su validez es de <b>3 meses</b> desde la fecha del informe. Se basa en los datos de la vivienda que constan en Catastro o que se han visto en la visita, y en precios de mercado de fuentes públicas o propias. No se han comprobado cargas ni la situación registral.</div>

<div class="firma"><div><b><?= $h($ag['nombre'] ?? '') ?></b><br><?= $h($E['MARCA']) ?><?= !empty($ag['email']) ? '<br>' . $h($ag['email']) : '' ?></div>
<div><?= $h($E['RAZON_SOCIAL'] ?? '') ?><?= !empty($E['CIF']) ? ' · CIF ' . $h($E['CIF']) : '' ?><br><?= $h(($E['DIRECCION'] ?? '') . ', ' . ($E['CP'] ?? '') . ' ' . ($E['CIUDAD'] ?? '')) ?><br><?= $h($E['EMAIL'] ?? '') ?><?= !empty($E['TELEFONO']) ? ' · ' . $h($E['TELEFONO']) : '' ?></div></div>
</main>
<div class="imprimir"><button class="btn-imprimir">Imprimir o guardar en PDF</button></div>
<script src="/crm/imprimir.js"></script>
</body></html>
