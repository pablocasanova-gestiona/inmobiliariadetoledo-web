<?php
// Valoración online: guarda al propietario (captación) y calcula un precio orientativo.
// Precio = m² construidos (Catastro) × precio medio de oferta de la zona × ajustes.
// Si la zona no tiene precio publicado, no se inventa: se devuelve valor = null y se valora a mano en 24 h.
declare(strict_types=1);
require __DIR__ . '/_comun.php';

$in = entrada();
$c = is_array($in['contacto'] ?? null) ? $in['contacto'] : [];
$v = is_array($in['vivienda'] ?? null) ? $in['vivienda'] : [];
$cat = is_array($in['catastro'] ?? null) ? $in['catastro'] : [];
$zona = limpiar($in['zona'] ?? '', 80);

$nombre = limpiar($c['nombre'] ?? '', 80);
$apellidos = limpiar($c['apellidos'] ?? '', 120);
$tel = limpiar($c['telefono'] ?? '', 30);
$email = limpiar($c['email'] ?? '', 120);
if ($nombre === '' || $apellidos === '' || !telefono_valido($tel)) salir(['ok' => false, 'error' => 'contacto'], 422);
if (empty($c['rgpd'])) salir(['ok' => false, 'error' => 'rgpd'], 422);
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $email = '';
limitar();

$m2 = (int)preg_replace('/\D/', '', (string)($v['m2'] ?? '')); if ($m2 < 15 || $m2 > 3000) $m2 = (int)($cat['m2'] ?? 0); $v['m2'] = $m2;
$precios = json_decode((string)file_get_contents(__DIR__ . '/precios.json'), true); $z = $precios['zonas'][$zona] ?? null; $nombreZona = $z['nombre'] ?? $zona;
// Busca 10 viviendas comparables en el banco de testigos (o las más cercanas a esa cifra); si hay menos de 5, precio medio de la zona ajustado.
require_once __DIR__ . '/../crm/_lib.php'; require_once __DIR__ . '/../crm/_valorar.php';
$o = $m2 >= 15 ? val_online(['id' => 0, 'tipo' => in_array($v['tipo'] ?? '', ['piso', 'atico', 'duplex', 'chalet'], true) ? $v['tipo'] : 'piso', 'zona' => $nombreZona, 'direccion' => '', 'm2' => $m2, 'hab' => is_numeric($v['habitaciones'] ?? null) ? (int)$v['habitaciones'] : null,
    'conservacion' => $v['estado'] ?? 'bueno', 'planta' => (string)($v['planta'] ?? ''), 'ascensor' => (int)!empty($v['ascensor']), 'garaje' => (int)!empty($v['garaje']), 'terraza' => (int)!empty($v['terraza']), 'piscina' => (int)!empty($v['piscina']), 'exterior' => (int)!empty($v['exterior']), 'trastero' => 0, 'ano' => $cat['ano'] ?? null]) : null;
$valor = $o ? ['medio' => $o['valor'], 'min' => $o['min'], 'max' => $o['max'], 'm2' => $o['eur_m2']] : null; $alquiler = null; $base = $o['base'] ?? null; if ($o) $nombreZona = $o['zona'];
$alq = $z['alquiler'] ?? (str_starts_with($zona, 'toledo') ? $precios['zonas']['toledo']['alquiler'] : null);
if ($o && $alq) { $k = $base ? max(0.7, min(1.3, $o['eur_m2'] / $base)) : 1; $r = fn(float $x) => (int)(round($x / 10) * 10); $am = $r($m2 * $alq * $k); $alquiler = ['medio' => $am, 'min' => $r($am * 0.92), 'max' => $r($am * 1.08)]; }

$direccion = limpiar($cat['direccion'] ?? '', 200);
guardar('valoracion', [
    'nombre' => $nombre, 'apellidos' => $apellidos, 'telefono' => $tel, 'email' => $email,
    'zona' => $nombreZona, 'direccion' => $direccion, 'rc' => limpiar($cat['rc'] ?? '', 20),
], ['contacto' => ['intencion' => limpiar($c['intencion'] ?? ''), 'plazo' => limpiar($c['plazo'] ?? ''), 'informe' => !empty($c['informe']), 'comercial' => !empty($c['comercial'])],
    'vivienda' => $v, 'catastro' => $cat, 'zona' => $zona, 'valor' => $valor, 'alquiler' => $alquiler, 'pagina' => limpiar($in['pagina'] ?? '', 200)],
   $valor['medio'] ?? null);

salir(['ok' => true, 'valor' => $valor, 'alquiler' => $alquiler, 'base' => $base, 'zona' => $nombreZona, 'fuente' => $precios['fuente'] ?? '', 'metodo' => $o['metodo'] ?? '', 'n' => $o['n'] ?? 0, 'testigos' => $o['testigos'] ?? []]);
