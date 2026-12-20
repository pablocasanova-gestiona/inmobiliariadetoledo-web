<?php
// Conector propio con los servicios web públicos de Catastro (datos no protegidos).
// accion=calles&municipio=&q=          -> calles que empiezan/contienen q
// accion=inmuebles&municipio=&tipo=&calle=&numero=  -> un inmueble o la lista del portal
// accion=rc&rc=                         -> ficha por referencia catastral
declare(strict_types=1);
require __DIR__ . '/_comun.php';

const OVC = 'https://ovc.catastro.meh.es/OVCServWeb/OVCWcfCallejero/COVCCallejero.svc/json/';

function pedir(string $servicio, array $params): array {
    $url = OVC . $servicio . '?' . http_build_query($params);
    $cache = carpeta_privada() . '/cache-catastro';
    if (!is_dir($cache)) @mkdir($cache, 0750, true);
    $f = $cache . '/' . sha1($url) . '.json';
    if (is_file($f) && filemtime($f) > time() - 86400 * 7) return json_decode((string)file_get_contents($f), true) ?: [];
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_USERAGENT => 'InmobiliariaDeToledo/1.0 (+https://www.inmobiliariadetoledo.com)']);
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($raw === false || $code >= 400) salir(['error' => 'catastro_caido'], 502);
    $j = json_decode($raw, true);
    if (!is_array($j)) salir(['error' => 'catastro_caido'], 502);
    @file_put_contents($f, $raw);
    return $j;
}

function normal(string $t): string {
    $t = mb_strtoupper(trim($t));
    return strtr($t, ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'À' => 'A', 'È' => 'E']);
}

function lista($x): array { return isset($x[0]) ? $x : ($x ? [$x] : []); }

function ficha_bi(array $bi): array {
    $rc = $bi['idbi']['rc'] ?? [];
    $loint = $bi['dt']['locs']['lous']['lourb']['loint'] ?? [];
    return [
        'rc' => ($rc['pc1'] ?? '') . ($rc['pc2'] ?? '') . ($rc['car'] ?? '') . ($rc['cc1'] ?? '') . ($rc['cc2'] ?? ''),
        'direccion' => $bi['ldt'] ?? '',
        'uso' => $bi['debi']['luso'] ?? '',
        'm2' => isset($bi['debi']['sfc']) ? (int)str_replace('.', '', (string)$bi['debi']['sfc']) : null,
        'ano' => isset($bi['debi']['ant']) ? (int)$bi['debi']['ant'] : null,
        'escalera' => $loint['es'] ?? '', 'planta' => $loint['pt'] ?? '', 'puerta' => $loint['pu'] ?? '',
    ];
}

function errores($r): ?string {
    $lerr = $r['lerr'] ?? null;
    if (!$lerr) return null;
    $e = lista($lerr['err'] ?? []);
    return $e ? 'no_encontrado' : null;
}

$accion = $_GET['accion'] ?? '';
$mun = normal((string)($_GET['municipio'] ?? ''));

if ($accion === 'calles') {
    $q = normal((string)($_GET['q'] ?? ''));
    if (mb_strlen($q) < 3 || !$mun) salir(['calles' => []]);
    $r = pedir('ObtenerCallejero', ['Provincia' => 'TOLEDO', 'Municipio' => $mun, 'TipoVia' => '', 'NomVia' => $q]);
    $calles = [];
    foreach (lista($r['consulta_callejeroResult']['callejero']['calle'] ?? []) as $c) {
        $calles[] = ['tipo' => $c['dir']['tv'] ?? '', 'nombre' => $c['dir']['nv'] ?? ''];
    }
    salir(['calles' => $calles]);
}

if ($accion === 'inmuebles') {
    $calle = normal((string)($_GET['calle'] ?? ''));
    $num = preg_replace('/[^0-9A-Z]/', '', strtoupper((string)($_GET['numero'] ?? '')));
    $tipo = preg_replace('/[^A-Z]/', '', strtoupper((string)($_GET['tipo'] ?? '')));
    if (!$mun || !$calle || !$num) salir(['error' => 'faltan_datos'], 400);
    $r = pedir('Consulta_DNPLOC', ['Provincia' => 'TOLEDO', 'Municipio' => $mun, 'Sigla' => $tipo, 'Calle' => $calle,
        'Numero' => $num, 'Bloque' => '', 'Escalera' => '', 'Planta' => '', 'Puerta' => '']);
    $res = $r['consulta_dnplocResult'] ?? [];
    if ($e = errores($res)) salir(['error' => $e], 404);
    if (!empty($res['bico']['bi'])) salir(['inmueble' => ficha_bi($res['bico']['bi'])]);
    $out = [];
    foreach (lista($res['lrcdnp']['rcdnp'] ?? []) as $x) {
        $rc = $x['rc'] ?? [];
        $li = $x['dt']['locs']['lous']['lourb']['loint'] ?? [];
        $out[] = ['rc' => ($rc['pc1'] ?? '') . ($rc['pc2'] ?? '') . ($rc['car'] ?? '') . ($rc['cc1'] ?? '') . ($rc['cc2'] ?? ''),
            'escalera' => $li['es'] ?? '', 'planta' => $li['pt'] ?? '', 'puerta' => $li['pu'] ?? '',
            'uso' => $x['debi']['luso'] ?? '',
            'm2' => isset($x['debi']['sfc']) ? (int)str_replace('.', '', (string)$x['debi']['sfc']) : null,
            'ano' => isset($x['debi']['ant']) ? (int)$x['debi']['ant'] : null,
            'direccion' => $calle . ' ' . $num . ', ' . $mun];
    }
    if (!$out) salir(['error' => 'no_encontrado'], 404);
    // Solo viviendas (fuera garajes y trasteros); si no hay ninguna, se enseña todo.
    $viv = array_values(array_filter($out, fn($x) => $x['uso'] === 'Residencial'));
    if ($viv) $out = $viv;
    usort($out, fn($a, $b) => [$a['escalera'], (int)$a['planta'], $a['puerta']] <=> [$b['escalera'], (int)$b['planta'], $b['puerta']]);
    if (count($out) === 1) salir(['inmueble' => $out[0]]);
    salir(['inmuebles' => $out]);
}

if ($accion === 'rc') {
    $rc = preg_replace('/[^0-9A-Z]/', '', strtoupper((string)($_GET['rc'] ?? '')));
    if (strlen($rc) < 14) salir(['error' => 'rc'], 400);
    $r = pedir('Consulta_DNPRC', ['RefCat' => $rc]);
    $res = $r['consulta_dnprcResult'] ?? [];
    if ($e = errores($res)) salir(['error' => $e], 404);
    if (!empty($res['bico']['bi'])) salir(['inmueble' => ficha_bi($res['bico']['bi'])]);
    salir(['error' => 'no_encontrado'], 404);
}

salir(['error' => 'accion'], 400);
