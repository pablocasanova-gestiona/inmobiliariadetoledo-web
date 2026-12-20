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

$precios = json_decode((string)file_get_contents(__DIR__ . '/precios.json'), true);
$z = $precios['zonas'][$zona] ?? null;
$nombreZona = $z['nombre'] ?? $zona;
$base = $z['venta'] ?? null;
$alq = $z['alquiler'] ?? null;
if (!$base && str_starts_with($zona, 'toledo/')) {       // barrio de Toledo sin dato propio: media de Toledo capital
    $base = $precios['zonas']['toledo']['venta'];
    $nombreZona = $nombreZona . ' (media de Toledo)';
}
if (!$alq && str_starts_with($zona, 'toledo')) $alq = $precios['zonas']['toledo']['alquiler'];

$m2 = (int)preg_replace('/\D/', '', (string)($v['m2'] ?? ''));
if ($m2 < 15 || $m2 > 3000) $m2 = (int)($cat['m2'] ?? 0);

// Ajustes (editables): estado, tipo, planta/ascensor, exterior, garaje, terraza, piscina.
$k = 1.0;
$k *= ['reformar' => 0.85, 'bueno' => 1.0, 'reformado' => 1.07, 'nuevo' => 1.12][$v['estado'] ?? 'bueno'] ?? 1.0;
$tipo = $v['tipo'] ?? 'piso';
$k *= ['atico' => 1.05, 'chalet' => 0.95][$tipo] ?? 1.0;
if ($tipo !== 'chalet') {
    $planta = is_numeric($v['planta'] ?? null) ? (int)$v['planta'] : null;
    $asc = !empty($v['ascensor']);
    if ($planta === 0) $k *= 0.95;
    elseif ($planta !== null && $planta >= 2 && !$asc) $k *= 0.92;
    elseif ($planta !== null && $planta >= 3 && $asc) $k *= 1.03;
    if (empty($v['exterior'])) $k *= 0.95;
    if (!empty($v['garaje'])) $k *= 1.03;
}
if (!empty($v['terraza'])) $k *= 1.03;
if (!empty($v['piscina'])) $k *= 1.03;
$k = max(0.7, min(1.3, $k));

$valor = null; $alquiler = null;
if ($base && $m2 >= 15) {
    $pm2 = $base * $k;
    $r = fn(float $x, int $paso) => (int)(round($x / $paso) * $paso);
    $medio = $r($m2 * $pm2, 1000);
    $valor = ['medio' => $medio, 'min' => $r($medio * 0.94, 1000), 'max' => $r($medio * 1.06, 1000), 'm2' => (int)round($pm2)];
    if ($alq) {
        $am = $r($m2 * $alq * $k, 10);
        $alquiler = ['medio' => $am, 'min' => $r($am * 0.92, 10), 'max' => $r($am * 1.08, 10)];
    }
}

$direccion = limpiar($cat['direccion'] ?? '', 200);
guardar('valoracion', [
    'nombre' => $nombre, 'apellidos' => $apellidos, 'telefono' => $tel, 'email' => $email,
    'zona' => $nombreZona, 'direccion' => $direccion, 'rc' => limpiar($cat['rc'] ?? '', 20),
], ['contacto' => ['intencion' => limpiar($c['intencion'] ?? ''), 'plazo' => limpiar($c['plazo'] ?? ''), 'informe' => !empty($c['informe'])],
    'vivienda' => $v, 'catastro' => $cat, 'zona' => $zona, 'valor' => $valor, 'alquiler' => $alquiler, 'pagina' => limpiar($in['pagina'] ?? '', 200)],
   $valor['medio'] ?? null);

salir(['ok' => true, 'valor' => $valor, 'alquiler' => $alquiler, 'base' => $base, 'zona' => $nombreZona, 'fuente' => $precios['fuente'] ?? '']);
