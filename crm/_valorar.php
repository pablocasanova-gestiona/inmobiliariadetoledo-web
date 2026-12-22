<?php
// CRM · Valoración por comparación con testigos (homogeneización, descarte de atípicos y ponderación).
// Sigue los criterios del método de comparación de la Orden ECO/805/2003, de 27 de marzo (BOE núm. 85, de 9/4/2003),
// pero NO es una tasación oficial: esa solo la emiten sociedades de tasación homologadas.
declare(strict_types=1);
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(403); exit; }

const VAL_FUENTES = ['cartera' => 'Cartera propia', 'venta_propia' => 'Venta cerrada propia', 'portal' => 'Portal inmobiliario',
    'cooperacion' => 'Agencia colaboradora', 'notaria' => 'Dato notarial / registral', 'cartel' => 'Cartel / particular', 'otro' => 'Otro'];
const VAL_MIN_TESTIGOS = 10;
const VAL_CONSERVACION = ['reformar' => 0.85, 'bueno' => 1.0, 'reformado' => 1.07, 'nuevo' => 1.12];
const VAL_EXTRAS = ['garaje' => 0.03, 'terraza' => 0.03, 'piscina' => 0.03, 'trastero' => 0.01, 'exterior' => 0.05];

function val_tablas(PDO $p): void {
    $p->exec('CREATE TABLE IF NOT EXISTS testigos (id INTEGER PRIMARY KEY, creado TEXT NOT NULL, usuario INTEGER, fuente TEXT NOT NULL DEFAULT \'portal\',
        tipo_precio TEXT NOT NULL DEFAULT \'oferta\', fecha TEXT, direccion TEXT NOT NULL DEFAULT \'\', zona TEXT NOT NULL DEFAULT \'\', tipo TEXT NOT NULL DEFAULT \'piso\',
        precio INTEGER NOT NULL, m2 INTEGER NOT NULL, hab INTEGER, banos INTEGER, planta TEXT NOT NULL DEFAULT \'\', ascensor INTEGER NOT NULL DEFAULT 0,
        garaje INTEGER NOT NULL DEFAULT 0, terraza INTEGER NOT NULL DEFAULT 0, piscina INTEGER NOT NULL DEFAULT 0, trastero INTEGER NOT NULL DEFAULT 0,
        exterior INTEGER NOT NULL DEFAULT 1, conservacion TEXT NOT NULL DEFAULT \'bueno\', ano INTEGER, enlace TEXT NOT NULL DEFAULT \'\', notas TEXT NOT NULL DEFAULT \'\',
        inmueble_id INTEGER UNIQUE)');
    $p->exec('CREATE TABLE IF NOT EXISTS valoraciones (id INTEGER PRIMARY KEY, creado TEXT NOT NULL, actualizado TEXT NOT NULL, usuario INTEGER,
        inmueble_id INTEGER NOT NULL REFERENCES inmuebles(id) ON DELETE CASCADE, cliente_id INTEGER, finalidad TEXT NOT NULL DEFAULT \'venta\',
        negociacion REAL NOT NULL DEFAULT 0.06, precio_salida INTEGER, conclusiones TEXT NOT NULL DEFAULT \'\', estado TEXT NOT NULL DEFAULT \'borrador\',
        emitida TEXT, instantanea TEXT, token TEXT UNIQUE)');
    $p->exec('CREATE TABLE IF NOT EXISTS valoracion_testigos (valoracion_id INTEGER NOT NULL REFERENCES valoraciones(id) ON DELETE CASCADE,
        testigo_id INTEGER NOT NULL REFERENCES testigos(id) ON DELETE CASCADE, incluido INTEGER NOT NULL DEFAULT 1, forzado INTEGER NOT NULL DEFAULT 0,
        coef_manual REAL, motivo TEXT NOT NULL DEFAULT \'\', PRIMARY KEY (valoracion_id, testigo_id))');
    $cols = array_column($p->query('PRAGMA table_info(inmuebles)')->fetchAll(), 'name');
    if (!in_array('ano', $cols, true)) $p->exec('ALTER TABLE inmuebles ADD COLUMN ano INTEGER');
}

// Factor de planta: bajo sin vistas penaliza; subir sin ascensor penaliza; alturas con ascensor suman.
function val_planta(array $x): float {
    $tipo = $x['tipo'] ?? 'piso';
    if (in_array($tipo, ['chalet', 'adosado', 'rustica', 'terreno', 'nave', 'edificio'], true)) return 1.0;
    $pl = strtolower(trim((string)($x['planta'] ?? '')));
    $n = in_array($pl, ['bj', 'baja', 'b', '0', 'bajo'], true) ? 0 : (is_numeric($pl) ? (int)$pl : (str_starts_with($pl, 'at') ? 5 : null));
    if ($n === null) return 1.0;
    $asc = (int)($x['ascensor'] ?? 0) === 1;
    if ($n === 0) return 0.95;
    if (!$asc && $n >= 2) return max(0.80, 1 - 0.04 * ($n - 1));
    if ($asc && $n >= 3) return 1.03;
    return 1.0;
}

function val_cons(array $x): float { return VAL_CONSERVACION[$x['conservacion'] ?? 'bueno'] ?? 1.0; }

// Coeficientes que llevan el €/m² del testigo a las características de la vivienda valorada.
function val_factores(array $s, array $t): array {
    $f = [];
    $f['superficie'] = ($s['m2'] && $t['m2']) ? max(0.88, min(1.12, ($t['m2'] / $s['m2']) ** 0.12)) : 1.0;
    $f['estado'] = val_cons($s) / max(0.5, val_cons($t));
    $f['planta'] = val_planta($s) / max(0.5, val_planta($t));
    $f['antiguedad'] = (!empty($s['ano']) && !empty($t['ano'])) ? max(0.85, min(1.15, 1 + 0.003 * ((int)$s['ano'] - (int)$t['ano']))) : 1.0;
    $e = 1.0;
    foreach (VAL_EXTRAS as $k => $v) $e *= (1 + $v) ** ((int)!empty($s[$k]) - (int)!empty($t[$k]));
    $f['extras'] = $e;
    return array_map(fn($x) => round($x, 4), $f);
}

function val_mediana(array $v): float { sort($v); $n = count($v); if (!$n) return 0; return $n % 2 ? $v[intdiv($n, 2)] : ($v[$n / 2 - 1] + $v[$n / 2]) / 2; }

// Percentil ponderado (para el rango de valor).
function val_percentil(array $pares, float $q): float {
    usort($pares, fn($a, $b) => $a[0] <=> $b[0]);
    $tot = array_sum(array_column($pares, 1)); $acc = 0;
    foreach ($pares as [$v, $w]) { $acc += $w; if ($acc >= $q * $tot) return $v; }
    return $pares ? end($pares)[0] : 0;
}

// Calcula la valoración. $s = inmueble valorado; $ts = testigos con sus marcas (incluido, forzado, coef_manual).
function val_calcular(array $s, array $ts, float $negociacion): array {
    $hoy = time(); $filas = [];
    foreach ($ts as $t) {
        $eur = $t['precio'] / max(1, $t['m2']);
        $neg = $t['tipo_precio'] === 'oferta' ? $negociacion : 0.0;
        $base = $eur * (1 - $neg);
        $f = val_factores($s, $t);
        $tot = array_product($f) * (($t['coef_manual'] ?? null) ? (float)$t['coef_manual'] : 1.0);
        $avisos = [];
        $lejos = $tot < 0.70 || $tot > 1.30;
        if ($lejos) $avisos[] = 'Poco parecido: necesita un ajuste del ' . round(($tot - 1) * 100) . ' % (máximo ±30 %)';
        elseif ($tot < 0.80 || $tot > 1.20) $avisos[] = 'Ajuste alto (' . round(($tot - 1) * 100) . ' %)';
        if (($t['tipo'] ?? '') !== ($s['tipo'] ?? '') && !in_array([$t['tipo'], $s['tipo']], [['piso', 'atico'], ['atico', 'piso'], ['piso', 'duplex'], ['duplex', 'piso'], ['chalet', 'adosado'], ['adosado', 'chalet']], true)) $avisos[] = 'Tipo distinto';
        $meses = $t['fecha'] ? max(0, ($hoy - strtotime(substr((string)$t['fecha'], 0, 10))) / 2629800) : 6;
        if ($meses > 12) $avisos[] = 'Dato de hace más de un año';
        $peso = 1 / (1 + 4 * abs(log(max(0.01, $tot))));      // cuanto más parecido, más pesa
        $peso *= $meses <= 6 ? 1 : ($meses <= 12 ? 0.85 : 0.6);  // datos recientes pesan más
        $peso *= in_array($t['fuente'], ['venta_propia', 'notaria'], true) || $t['tipo_precio'] === 'cierre' ? 1.25 : 1; // precios de cierre pesan más
        $filas[] = $t + ['eur_m2' => round($eur), 'negociacion' => $neg, 'factores' => $f, 'factor_total' => round($tot, 4),
            'eur_m2_hom' => round($base * $tot), 'peso' => round($peso, 3), 'avisos' => $avisos, 'atipico' => $lejos && empty($t['forzado'])];
    }
    // Descarte automático de atípicos (más de 2,5 desviaciones medianas), salvo los que el agente fuerce.
    $inc = array_filter($filas, fn($r) => (int)($r['incluido'] ?? 1) === 1 && !$r['atipico']);
    $vals = array_column($inc, 'eur_m2_hom'); $med = val_mediana($vals);
    $mad = val_mediana(array_map(fn($v) => abs($v - $med), $vals)) ?: max(1, $med * 0.05);
    foreach ($filas as &$r) {
        if ((int)($r['incluido'] ?? 1) !== 1 || $r['atipico']) continue;
        if (count($vals) >= 5 && abs($r['eur_m2_hom'] - $med) > 2.5 * 1.4826 * $mad && empty($r['forzado'])) { $r['atipico'] = true; $r['avisos'][] = 'Atípico: se aparta del resto'; }
    }
    unset($r);
    $usados = array_values(array_filter($filas, fn($r) => (int)($r['incluido'] ?? 1) === 1 && !$r['atipico']));
    $n = count($usados); $res = ['n' => $n, 'filas' => $filas, 'suficiente' => $n >= VAL_MIN_TESTIGOS, 'minimo' => VAL_MIN_TESTIGOS];
    if (!$n || empty($s['m2'])) return $res + ['eur_m2' => null, 'valor' => null];
    $sw = array_sum(array_column($usados, 'peso'));
    $m = array_sum(array_map(fn($r) => $r['eur_m2_hom'] * $r['peso'], $usados)) / $sw;
    $var = array_sum(array_map(fn($r) => $r['peso'] * ($r['eur_m2_hom'] - $m) ** 2, $usados)) / $sw;
    $cv = $m ? sqrt($var) / $m : 0;
    $pares = array_map(fn($r) => [$r['eur_m2_hom'], $r['peso']], $usados);
    $p20 = $n >= 4 ? val_percentil($pares, 0.2) : $m * 0.95; $p80 = $n >= 4 ? val_percentil($pares, 0.8) : $m * 1.05;
    $p20 = min($p20, $m * 0.97); $p80 = max($p80, $m * 1.03);
    $red = fn($v) => (int)(round($v / 1000) * 1000);
    $fiab = $n >= VAL_MIN_TESTIGOS && $cv <= 0.10 ? 'alta' : ($n >= 6 && $cv <= 0.18 ? 'media' : 'baja');
    return $res + ['eur_m2' => (int)round($m), 'valor' => $red($m * $s['m2']), 'min' => $red($p20 * $s['m2']), 'max' => $red($p80 * $s['m2']),
        'cv' => round($cv, 3), 'fiabilidad' => $fiab, 'mediana' => (int)round(val_mediana(array_column($usados, 'eur_m2_hom')))];
}

// Datos completos de una valoración (inmueble, testigos marcados y cálculo).
function val_datos(int $id): ?array {
    $p = crm_bd();
    $s = $p->prepare('SELECT * FROM valoraciones WHERE id=?'); $s->execute([$id]); $v = $s->fetch(); if (!$v) return null;
    $s = $p->prepare('SELECT * FROM inmuebles WHERE id=?'); $s->execute([$v['inmueble_id']]); $inm = $s->fetch() ?: [];
    $s = $p->prepare('SELECT t.*, vt.incluido, vt.forzado, vt.coef_manual, vt.motivo FROM valoracion_testigos vt JOIN testigos t ON t.id=vt.testigo_id WHERE vt.valoracion_id=? ORDER BY t.id');
    $s->execute([$id]); $ts = $s->fetchAll();
    $cli = null; if ($v['cliente_id']) { $s = $p->prepare('SELECT id,nombre,apellidos,telefono,email FROM contactos WHERE id=?'); $s->execute([$v['cliente_id']]); $cli = $s->fetch() ?: null; }
    return ['valoracion' => $v, 'inmueble' => $inm, 'cliente' => $cli, 'calculo' => val_aplicar_ajuste(val_calcular($inm, $ts, (float)$v['negociacion']), $v['ajuste'] ?? null)];
}

// Lectura de testigos pegados desde una hoja de cálculo (columnas por nombre; separador tabulador, ; o ,).
function val_leer_pegado(string $txt): array {
    $lineas = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $txt)), fn($l) => $l !== ''));
    if (count($lineas) < 2) return [];
    $sep = str_contains($lineas[0], "\t") ? "\t" : (substr_count($lineas[0], ';') >= substr_count($lineas[0], ',') ? ';' : ',');
    $cab = array_map(fn($c) => crm_norm(trim($c, " \"'")), str_getcsv($lineas[0], $sep));
    $alias = ['direccion' => ['direccion', 'calle', 'domicilio'], 'zona' => ['zona', 'barrio', 'municipio', 'localidad', 'pueblo'], 'precio' => ['precio', 'importe', 'precio (€)', 'precio €'],
        'm2' => ['m2', 'metros', 'superficie', 'm²', 'sup'], 'hab' => ['hab', 'habitaciones', 'dormitorios'], 'banos' => ['banos', 'aseos'], 'planta' => ['planta', 'piso'],
        'ascensor' => ['ascensor'], 'garaje' => ['garaje', 'parking', 'plaza'], 'terraza' => ['terraza'], 'piscina' => ['piscina'], 'trastero' => ['trastero'],
        'exterior' => ['exterior'], 'conservacion' => ['estado', 'conservacion'], 'ano' => ['ano', 'año', 'ano construccion', 'antiguedad'], 'fecha' => ['fecha'],
        'tipo' => ['tipo', 'tipologia'], 'tipo_precio' => ['oferta/cierre', 'tipo precio', 'tipo_precio'], 'fuente' => ['fuente', 'origen', 'agencia'], 'enlace' => ['enlace', 'url', 'link'], 'notas' => ['notas', 'observaciones']];
    $idx = [];
    foreach ($alias as $k => $ns) foreach ($cab as $i => $c) if (in_array($c, array_map('crm_norm', $ns), true)) { $idx[$k] = $i; break; }
    if (!isset($idx['precio'], $idx['m2'])) return ['error' => 'Faltan las columnas «precio» y «m2» en la primera fila.'];
    $si = fn($v) => in_array(crm_norm((string)$v), ['si', 's', 'x', '1', 'yes', 'true'], true) ? 1 : 0;
    $out = [];
    foreach (array_slice($lineas, 1, 200) as $l) {
        $c = str_getcsv($l, $sep); $g = fn($k) => isset($idx[$k]) ? trim((string)($c[$idx[$k]] ?? '')) : '';
        $precio = crm_int(preg_replace('/[,.]\d{1,2}$/', '', $g('precio'))); $m2 = crm_int(preg_replace('/[,.]\d{1,2}$/', '', $g('m2')));
        if (!$precio || !$m2) continue;
        $cons = crm_norm($g('conservacion'));
        $cons = preg_match('/(a|para) reformar|reformar/', $cons) && !str_contains($cons, 'reformad') ? 'reformar' : (str_contains($cons, 'reformad') ? 'reformado' : (preg_match('/nuev|estren/', $cons) ? 'nuevo' : 'bueno'));
        $fecha = $g('fecha'); if (preg_match('#^(\d{1,2})[/-](\d{1,2})[/-](\d{4})$#', $fecha, $m)) $fecha = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        $tipo = crm_norm($g('tipo')); $tipo = array_key_exists($tipo, CRM_TIPOS_INM) ? $tipo : (str_contains($tipo, 'chalet') || str_contains($tipo, 'casa') ? 'chalet' : (str_contains($tipo, 'atico') ? 'atico' : (str_contains($tipo, 'adosad') ? 'adosado' : 'piso')));
        $tp = crm_norm($g('tipo_precio')); $fu = crm_norm($g('fuente'));
        $out[] = ['direccion' => mb_substr($g('direccion'), 0, 200), 'zona' => mb_substr($g('zona'), 0, 120), 'precio' => $precio, 'm2' => $m2, 'hab' => crm_int($g('hab')), 'banos' => crm_int($g('banos')),
            'planta' => mb_substr($g('planta'), 0, 10), 'ascensor' => $si($g('ascensor')), 'garaje' => $si($g('garaje')), 'terraza' => $si($g('terraza')), 'piscina' => $si($g('piscina')),
            'trastero' => $si($g('trastero')), 'exterior' => isset($idx['exterior']) ? $si($g('exterior')) : 1, 'conservacion' => $cons, 'ano' => crm_int($g('ano')),
            'fecha' => crm_fecha($fecha) ?: date('Y-m-d'), 'tipo' => $tipo, 'tipo_precio' => str_contains($tp, 'cierre') || str_contains($tp, 'vend') ? 'cierre' : 'oferta',
            'fuente' => array_key_exists($fu, VAL_FUENTES) ? $fu : ($fu !== '' && !str_contains($fu, 'portal') && !str_contains($fu, 'idealista') && !str_contains($fu, 'fotocasa') ? 'cooperacion' : 'portal'),
            'enlace' => preg_match('#^https?://#', $g('enlace')) ? mb_substr($g('enlace'), 0, 300) : '', 'notas' => mb_substr($g('notas') . ($fu !== '' && !array_key_exists($fu, VAL_FUENTES) ? ' (fuente: ' . $g('fuente') . ')' : ''), 0, 500)];
    }
    return $out;
}

function val_guardar_testigo(array $d, int $uid): int {
    $p = crm_bd();
    $v = ['fuente' => crm_opcion($d['fuente'] ?? '', VAL_FUENTES, 'portal'), 'tipo_precio' => ($d['tipo_precio'] ?? '') === 'cierre' ? 'cierre' : 'oferta',
        'fecha' => crm_fecha($d['fecha'] ?? '') ?: date('Y-m-d'), 'direccion' => crm_txt($d['direccion'] ?? '', 200), 'zona' => crm_txt($d['zona'] ?? '', 120),
        'tipo' => crm_opcion($d['tipo'] ?? '', CRM_TIPOS_INM, 'piso'), 'precio' => crm_int($d['precio'] ?? ''), 'm2' => crm_int($d['m2'] ?? ''), 'hab' => crm_int($d['hab'] ?? ''),
        'banos' => crm_int($d['banos'] ?? ''), 'planta' => crm_txt($d['planta'] ?? '', 10), 'conservacion' => crm_opcion($d['conservacion'] ?? '', VAL_CONSERVACION, 'bueno'),
        'ano' => crm_int($d['ano'] ?? ''), 'enlace' => preg_match('#^https?://#', (string)($d['enlace'] ?? '')) ? crm_txt($d['enlace'], 300) : '', 'notas' => crm_txt($d['notas'] ?? '', 500),
        'descripcion' => crm_txt($d['descripcion'] ?? '', 3000)];
    foreach (['ascensor', 'garaje', 'terraza', 'piscina', 'trastero', 'exterior'] as $k) $v[$k] = crm_bool($d[$k] ?? ($k === 'exterior' ? 1 : 0));
    if (!$v['precio'] || !$v['m2'] || $v['m2'] < 10) throw new InvalidArgumentException('Cada testigo necesita precio y metros (m²).');
    if ($v['precio'] / $v['m2'] < 150 || $v['precio'] / $v['m2'] > 15000) throw new InvalidArgumentException('El precio por m² de un testigo no es creíble (' . round($v['precio'] / $v['m2']) . ' €/m²). Revisa precio y metros.');
    $id = (int)($d['id'] ?? 0); if ($id && $v['descripcion'] === '') unset($v['descripcion']); // al editar a mano no se pierde el texto del anuncio
    if ($id) { $p->prepare('UPDATE testigos SET ' . implode(',', array_map(fn($k) => "$k=?", array_keys($v))) . ' WHERE id=?')->execute(array_merge(array_values($v), [$id])); return $id; }
    $v['creado'] = crm_ahora(); $v['usuario'] = $uid;
    $p->prepare('INSERT INTO testigos (' . implode(',', array_keys($v)) . ') VALUES (' . implode(',', array_fill(0, count($v), '?')) . ')')->execute(array_values($v));
    return (int)$p->lastInsertId();
}

// Precio medio publicado de la zona (informe citado en la web), para dar contexto en el informe.
function val_zona(array $inm): ?array {
    $f = dirname(__DIR__) . '/api/precios.json'; if (!is_file($f)) return null;
    static $memo = null; $d = $memo ??= json_decode((string)file_get_contents($f), true); if (!$d) return null;
    $zo = crm_norm((string)($inm['zona'] ?? '')); $z = $zo . ' ' . crm_norm((string)($inm['direccion'] ?? ''));
    $mejor = null; $pt = -1;
    foreach ($d['zonas'] as $k => $x) {
        $n = crm_norm($x['nombre']); if ($n === '') continue;
        // 2 = la zona escrita coincide con un barrio o pueblo (o forma parte de su nombre); 1 = el nombre aparece en la dirección
        $punt = ($zo !== '' && (str_contains($n, $zo) || str_contains($zo, $n))) ? 2 : (str_contains($z, $n) ? 1 : -1);
        if ($punt > $pt || ($punt === $pt && $punt >= 0 && $k !== 'toledo' && ($mejor['clave'] ?? '') === 'toledo')) { if ($punt >= 0) { $mejor = $x + ['clave' => $k]; $pt = $punt; } }
    }
    if (!empty($inm['solo_clave'])) return $mejor;
    if ($mejor && !$mejor['venta'] && str_starts_with($mejor['clave'], 'toledo/')) $mejor = ['nombre' => $mejor['nombre'] . ' (sin dato propio; se usa Toledo ciudad)', 'venta' => $d['zonas']['toledo']['venta'], 'alquiler' => $d['zonas']['toledo']['alquiler'], 'clave' => 'toledo'];
    return $mejor ? $mejor + ['fuente' => $d['fuente']] : null;
}

// ¿Este testigo es de la misma zona? Compara barrios y pueblos de la lista, no el texto tal cual («Buenavista» = «Buenavista - Valparaíso - La Legua»).
function val_clave(string $zona, string $dir = ''): string { static $m = []; return $m["$zona|$dir"] ??= (string)(val_zona(['zona' => $zona, 'direccion' => $dir, 'solo_clave' => 1])['clave'] ?? ''); }
function val_misma_zona(array $i, array $t): bool {
    $a = val_clave((string)$i['zona'], (string)($i['direccion'] ?? '')); $b = val_clave((string)$t['zona'], (string)$t['direccion']);
    if ($a === '' || $b === '') { $z = crm_norm((string)$i['zona']); return $z !== '' && str_contains(crm_norm($t['zona'] . ' ' . $t['direccion']), $z); }
    return $a === $b || ($a === 'toledo' && str_starts_with($b, 'toledo/'));
}

// Pasa la cartera del CRM (inmuebles con precio) al banco de testigos: en venta = oferta; vendido = cierre propio.
function val_cartera_a_testigos(int $uid): void {
    $p = crm_bd();
    foreach ($p->query("SELECT * FROM inmuebles WHERE operacion='venta' AND precio IS NOT NULL AND m2 IS NOT NULL AND m2 >= 10 AND estado IN ('en_venta','reservado','vendido')")->fetchAll() as $i) {
        $d = ['fuente' => $i['estado'] === 'vendido' ? 'venta_propia' : 'cartera', 'tipo_precio' => $i['estado'] === 'vendido' ? 'cierre' : 'oferta', 'fecha' => substr((string)$i['actualizado'], 0, 10),
            'direccion' => $i['direccion'], 'zona' => $i['zona'], 'tipo' => $i['tipo'], 'precio' => $i['precio'], 'm2' => $i['m2'], 'hab' => $i['hab'], 'banos' => $i['banos'], 'planta' => $i['planta'],
            'conservacion' => $i['conservacion'] ?: 'bueno', 'ano' => $i['ano'] ?? null, 'notas' => 'De la cartera: ' . $i['ref']];
        foreach (['ascensor', 'garaje', 'terraza', 'piscina', 'trastero', 'exterior'] as $k) $d[$k] = $i[$k];
        $s = $p->prepare('SELECT id FROM testigos WHERE inmueble_id=?'); $s->execute([$i['id']]); $tid = $s->fetchColumn();
        try { $d['id'] = (int)$tid; $tid = val_guardar_testigo($d, $uid); $p->prepare('UPDATE testigos SET inmueble_id=? WHERE id=?')->execute([$i['id'], $tid]); } catch (InvalidArgumentException $e) {}
    }
}

// Al crear una valoración, añade solos los testigos del banco de la misma zona y tipo (hasta 20, los más recientes).
function val_sugerir(int $vid, int $uid): int {
    $d = val_datos($vid); if (!$d) return 0;
    val_cartera_a_testigos($uid);
    $z = crm_norm((string)$d['inmueble']['zona']); if ($z === '') return 0;
    $grupo = in_array($d['inmueble']['tipo'], ['chalet', 'adosado'], true) ? ['chalet', 'adosado'] : (in_array($d['inmueble']['tipo'], ['piso', 'atico', 'duplex', 'estudio'], true) ? ['piso', 'atico', 'duplex', 'estudio'] : [$d['inmueble']['tipo']]);
    $p = crm_bd(); $n = 0;
    foreach ($p->query('SELECT * FROM testigos ORDER BY fecha DESC')->fetchAll() as $t) {
        if ($n >= 20) break;
        if ((int)$t['inmueble_id'] === (int)$d['inmueble']['id'] || !in_array($t['tipo'], $grupo, true) || !val_misma_zona($d['inmueble'], $t)) continue;
        $p->prepare('INSERT OR IGNORE INTO valoracion_testigos (valoracion_id,testigo_id) VALUES (?,?)')->execute([$vid, $t['id']]); $n++;
    }
    return $n;
}

// ======================= Ampliación del informe (dic 2026) =======================
function val_tablas_extra(PDO $p): void {
    $cols = array_column($p->query('PRAGMA table_info(valoraciones)')->fetchAll(), 'name');
    foreach (['catastro' => 'TEXT', 'valor_catastral' => 'INTEGER', 'vistas' => 'INTEGER NOT NULL DEFAULT 0', 'ultima_vista' => 'TEXT'] as $c => $t)
        if (!in_array($c, $cols, true)) $p->exec("ALTER TABLE valoraciones ADD COLUMN $c $t");
    $p->exec('CREATE TABLE IF NOT EXISTS serie_precios (zona TEXT NOT NULL, mes TEXT NOT NULL, eur_m2 INTEGER NOT NULL, fuente TEXT NOT NULL, PRIMARY KEY (zona, mes, fuente))');
    $p->exec('CREATE TABLE IF NOT EXISTS informe_visitas (valoracion_id INTEGER NOT NULL, momento TEXT NOT NULL, ip TEXT, formato TEXT)');
    // Punto de partida de la serie: el informe de precios publicado que ya usa la web (sin inventar nada).
    $f = dirname(__DIR__) . '/api/precios.json';
    if (is_file($f) && ($d = json_decode((string)file_get_contents($f), true)) && preg_match('/(enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|octubre|noviembre|diciembre)\s+(\d{4})/i', (string)$d['fuente'], $m)) {
        $mes = sprintf('%s-%02d', $m[2], array_search(strtolower($m[1]), ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre']));
        $s = $p->prepare('INSERT OR IGNORE INTO serie_precios VALUES (?,?,?,?)');
        foreach ($d['zonas'] as $k => $z) if (!empty($z['venta'])) $s->execute([$k, $mes, (int)$z['venta'], 'idealista']);
    }
}

function val_http(string $url, int $t = 12): ?string {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $t, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERAGENT => 'InmobiliariaDeToledo/1.0 (+https://www.inmobiliariadetoledo.com)']);
    $r = curl_exec($ch); $c = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return ($r === false || $c >= 400) ? null : (string)$r;
}

// Datos públicos de Catastro por referencia: superficie, año, uso, parcela, participación y coordenadas.
function val_catastro(string $rc): array {
    $rc = preg_replace('/[^0-9A-Z]/', '', strtoupper($rc));
    if (strlen($rc) < 14) throw new InvalidArgumentException('La referencia catastral tiene que tener 20 caracteres (o al menos los 14 primeros).');
    $out = ['rc' => $rc, 'consultado' => date('c')];
    $j = json_decode((string)val_http('https://ovc.catastro.meh.es/OVCServWeb/OVCWcfCallejero/COVCCallejero.svc/json/Consulta_DNPRC?' . http_build_query(['RefCat' => $rc])), true);
    $res = $j['consulta_dnprcResult'] ?? [];
    $bi = $res['bico']['bi'] ?? null;
    if (!$bi && !empty($res['lrcdnp']['rcdnp'])) { // referencia de parcela con varios inmuebles: no se elige uno al azar
        $l = isset($res['lrcdnp']['rcdnp'][0]) ? $res['lrcdnp']['rcdnp'] : [$res['lrcdnp']['rcdnp']];
        $out['varios'] = array_map(fn($x) => ['rc' => implode('', $x['rc'] ?? []), 'direccion' => $x['dt']['locs']['lous']['lourb']['loint'] ?? null, 'uso' => $x['debi']['luso'] ?? '', 'm2' => isset($x['debi']['sfc']) ? (int)str_replace('.', '', (string)$x['debi']['sfc']) : null], array_slice($l, 0, 60));
    }
    if ($bi) {
        $d = $bi['debi'] ?? [];
        $out += ['direccion' => $bi['ldt'] ?? '', 'uso' => $d['luso'] ?? '', 'm2' => isset($d['sfc']) ? (int)str_replace('.', '', (string)$d['sfc']) : null,
            'ano' => isset($d['ant']) ? (int)$d['ant'] : null, 'participacion' => isset($d['cpt']) ? (string)$d['cpt'] : null,
            'planta' => $bi['dt']['locs']['lous']['lourb']['loint']['pt'] ?? '', 'suelo' => isset($res['bico']['finca']['dff']['ss']) ? (int)str_replace('.', '', (string)$res['bico']['finca']['dff']['ss']) : null];
        $cons = $res['bico']['lcons'] ?? []; if (isset($cons['cons'])) $cons = $cons['cons']; $cons = isset($cons[0]) ? $cons : ($cons ? [$cons] : []); // Catastro lo da como lista directa
        $out['construcciones'] = array_slice(array_map(fn($c) => ['uso' => $c['lcd'] ?? '', 'm2' => isset($c['dfcons']['stl']) ? (int)str_replace('.', '', (string)$c['dfcons']['stl']) : null, 'planta' => $c['dt']['lourb']['loint']['pt'] ?? ''], $cons), 0, 12);
    }
    $x = val_http('https://ovc.catastro.meh.es/ovcservweb/OVCSWLocalizacionRC/OVCCoordenadas.asmx/Consulta_CPMRC?' . http_build_query(['Provincia' => '', 'Municipio' => '', 'SRS' => 'EPSG:4326', 'RC' => substr($rc, 0, 14)]));
    if ($x && preg_match('#<xcen>([-\d.]+)</xcen>\s*<ycen>([-\d.]+)</ycen>#', $x, $m)) { $out['lon'] = (float)$m[1]; $out['lat'] = (float)$m[2]; }
    if (empty($out['m2']) && empty($out['varios']) && empty($out['lat'])) throw new RuntimeException('Catastro no ha devuelto datos para esa referencia. Revísala o inténtalo en un rato.');
    return $out;
}

// Imagen de mapa (plano catastral sobre foto aérea del PNOA, o solo foto aérea), guardada en caché.
function val_mapa(float $lat, float $lon, string $capa, int $w = 900, int $h = 520): ?string {
    $dir = crm_privado() . '/cache-mapas'; if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $f = $dir . '/' . sha1("$lat,$lon,$capa,$w,$h") . '.png';
    if (is_file($f) && filesize($f) > 1000) return $f;
    $dy = $capa === 'zona' ? 0.0040 : 0.0011; $dx = $dy * ($w / $h) / cos(deg2rad($lat));
    $bbox = implode(',', [$lon - $dx, $lat - $dy, $lon + $dx, $lat + $dy]);
    $orto = val_http('https://www.ign.es/wms-inspire/pnoa-ma?' . http_build_query(['SERVICE' => 'WMS', 'VERSION' => '1.1.1', 'REQUEST' => 'GetMap', 'LAYERS' => 'OI.OrthoimageCoverage', 'STYLES' => '', 'SRS' => 'EPSG:4326', 'BBOX' => $bbox, 'WIDTH' => $w, 'HEIGHT' => $h, 'FORMAT' => 'image/jpeg']), 20);
    $cat = $capa === 'zona' ? null : val_http('https://ovc.catastro.meh.es/Cartografia/WMS/ServidorWMS.aspx?' . http_build_query(['SERVICE' => 'WMS', 'VERSION' => '1.1.1', 'REQUEST' => 'GetMap', 'LAYERS' => 'Catastro', 'STYLES' => '', 'SRS' => 'EPSG:4326', 'BBOX' => $bbox, 'WIDTH' => $w, 'HEIGHT' => $h, 'FORMAT' => 'image/png', 'TRANSPARENT' => 'TRUE']), 20);
    if (!function_exists('imagecreatefromstring')) { if ($orto) { file_put_contents($f, $orto); return $f; } return null; }
    $base = $orto ? @imagecreatefromstring($orto) : null;
    if (!$base) { if ($cat && ($ci = @imagecreatefromstring($cat))) { imagepng($ci, $f); return $f; } return null; }
    if ($cat && ($ci = @imagecreatefromstring($cat))) { imagealphablending($base, true); imagecopy($base, $ci, 0, 0, 0, 0, $w, $h); }
    $rojo = imagecolorallocate($base, 198, 11, 18); $bl = imagecolorallocate($base, 255, 255, 255);
    $cx = intdiv($w, 2); $cy = intdiv($h, 2);
    imagefilledellipse($base, $cx, $cy, 26, 26, $bl); imagefilledellipse($base, $cx, $cy, 18, 18, $rojo);
    imagepng($base, $f, 6); return $f;
}

// Fotos de la vivienda (solo JPEG ya reducido en el navegador).
function val_dir_fotos(int $vid): string { $d = crm_privado() . '/fotos-valoraciones/' . $vid; if (!is_dir($d)) @mkdir($d, 0750, true); return $d; }
function val_fotos(int $vid): array {
    $d = crm_privado() . '/fotos-valoraciones/' . $vid; if (!is_dir($d)) return [];
    $l = glob($d . '/*.jpg') ?: []; natsort($l); return array_values(array_map('basename', $l));
}

// Serie mensual de €/m² de una zona y su tendencia. Prioridad: Notariado > idealista > otras > banco de testigos propio.
function val_tendencia(?array $zona, array $inm): ?array {
    $p = crm_bd(); $serie = []; $fuente = '';
    if ($zona && !empty($zona['clave'])) {
        foreach (['notariado' => 'Portal Estadístico del Notariado (precios de compraventa)', 'idealista' => 'Informes de precios de idealista (oferta)', 'otra' => 'Otra fuente'] as $fu => $nom) {
            $s = $p->prepare('SELECT mes, eur_m2 FROM serie_precios WHERE zona=? AND fuente=? ORDER BY mes'); $s->execute([$zona['clave'], $fu]);
            $r = $s->fetchAll(PDO::FETCH_KEY_PAIR); if (count($r) >= 3) { $serie = $r; $fuente = $nom; break; }
        }
    }
    if (count($serie) < 3) { // banco de testigos propio: mediana mensual (mín. 3 testigos por mes)
        $z = crm_norm((string)($inm['zona'] ?? '')); $meses = [];
        if ($z !== '') foreach ($p->query('SELECT fecha, precio, m2, zona, direccion FROM testigos')->fetchAll() as $t)
            if (str_contains(crm_norm($t['zona'] . ' ' . $t['direccion']), $z) && $t['fecha']) $meses[substr($t['fecha'], 0, 7)][] = $t['precio'] / max(1, $t['m2']);
        ksort($meses); $r = [];
        foreach ($meses as $m => $v) if (count($v) >= 3) $r[$m] = (int)round(val_mediana($v));
        if (count($r) >= 3) { $serie = $r; $fuente = 'Banco de testigos de Inmobiliaria de Toledo (mediana mensual)'; }
    }
    if (count($serie) < 2) return $serie ? ['puntos' => $serie, 'fuente' => $fuente, 'suficiente' => false] : null;
    $serie = array_slice($serie, -24, null, true); $k = array_keys($serie); $v = array_values($serie); $n = count($v);
    $dir = function ($a, $b) { $c = ($b - $a) / max(1, $a); return $c > 0.0025 ? 'sube' : ($c < -0.0025 ? 'baja' : 'estable'); };
    $ult = $dir($v[$n - 2], $v[$n - 1]); $racha = 1;
    for ($i = $n - 2; $i >= 1; $i--) { if ($dir($v[$i - 1], $v[$i]) === $ult) $racha++; else break; }
    $var = fn($m) => $n > $m ? round(($v[$n - 1] / $v[$n - 1 - $m] - 1) * 100, 1) : null;
    $desde = $v[$n - 1 - $racha] ?? $v[0];
    return ['puntos' => $serie, 'fuente' => $fuente, 'suficiente' => $n >= 3, 'direccion' => $ult, 'racha' => $racha,
        'var_racha' => round(($v[$n - 1] / max(1, $desde) - 1) * 100, 1), 'var3' => $var(3), 'var6' => $var(6), 'var12' => $var(12),
        'ultimo_mes' => end($k), 'ultimo' => end($v)];
}

// Lee una serie pegada: líneas «mes valor» (mes como 2026-11, 11/2026, nov 2026 o noviembre 2026).
function val_leer_serie(string $txt): array {
    $mm = ['ene' => 1, 'feb' => 2, 'mar' => 3, 'abr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'ago' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dic' => 12];
    $out = [];
    foreach (preg_split('/\r?\n/', $txt) as $l) {
        $l = crm_norm($l); $mes = null;
        if (preg_match('/(\d{4})[-\/](\d{1,2})\b/', $l, $m)) $mes = sprintf('%04d-%02d', $m[1], $m[2]);
        elseif (preg_match('/\b(\d{1,2})[-\/](\d{4})/', $l, $m)) $mes = sprintf('%04d-%02d', $m[2], $m[1]);
        elseif (preg_match('/\b(ene|feb|mar|abr|may|jun|jul|ago|sep|oct|nov|dic)[a-z]*\.?\s*(de\s*)?(\d{4})/', $l, $m)) $mes = sprintf('%04d-%02d', $m[3], $mm[$m[1]]);
        if (!$mes) continue;
        $resto = preg_replace('/^.*?(\d{4}[-\/]\d{1,2}|\d{1,2}[-\/]\d{4}|(ene|feb|mar|abr|may|jun|jul|ago|sep|oct|nov|dic)[a-z]*\.?\s*(de\s*)?\d{4})/', '', $l);
        if (!preg_match('/(\d{1,2}\.\d{3}|\d{3,5})(?:,\d+)?\s*(€|eur)?/', $resto, $m)) continue;
        $val = (int)str_replace('.', '', $m[1]); if ($val >= 200 && $val <= 20000) $out[$mes] = $val;
    }
    ksort($out); return $out;
}

// URL de la página de la web para la zona (para llevar tráfico desde el informe).
function val_url_zona(?array $zona): ?string {
    if (!$zona || empty($zona['clave'])) return null;
    if ($zona['clave'] === 'toledo') return '/venta-viviendas/toledo/';
    if (str_starts_with($zona['clave'], 'toledo/')) return '/venta-viviendas/' . $zona['clave'] . '/';
    return '/zona/' . $zona['clave'] . '/';
}

function val_zonas_lista(): array {
    $f = dirname(__DIR__) . '/api/precios.json'; $d = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    return $d ? array_map(fn($k, $z) => ['clave' => $k, 'nombre' => $z['nombre'], 'venta' => $z['venta']], array_keys($d['zonas']), $d['zonas']) : [];
}

// Datos del Portal Estadístico del Notariado por zona (se copian a mano del portal público: no tiene API).
function val_tabla_notariado(PDO $p): void {
    $p->exec('CREATE TABLE IF NOT EXISTS zona_notariado (zona TEXT PRIMARY KEY, periodo TEXT NOT NULL, compraventas INTEGER, eur_m2 INTEGER, superficie INTEGER,
        importe_medio INTEGER, pct_hipoteca REAL, prestamo_medio INTEGER, ambito TEXT NOT NULL DEFAULT \'\', actualizado TEXT NOT NULL)');
}
function val_notariado(?array $zona): ?array {
    if (!$zona || empty($zona['clave'])) return null; $p = crm_bd(); val_tabla_notariado($p);
    foreach ([$zona['clave'], 'toledo'] as $k) { $s = $p->prepare('SELECT * FROM zona_notariado WHERE zona=?'); $s->execute([$k]); if ($r = $s->fetch()) return $r + ['propia' => $k === $zona['clave']]; }
    return null;
}

// ======================= Revisión del agente: ajuste por criterios profesionales =======================
// Solo criterios que el cálculo NO recoge ya (superficie, estado, planta, ascensor, antigüedad y extras ya están en la homogeneización).
// [nombre, mínimo %, máximo %, palabras que se buscan en los anuncios de los testigos, fundamento profesional]
const VAL_CRITERIOS = [
    'calidades' => ['Calidades y acabados', -6, 8, ['calidades', 'alta gama', 'suelo radiante', 'domótica', 'domotica', 'carpintería de aluminio', 'climalit', 'aire acondicionado por conductos', 'premium'],
        'Las calidades de suelos, carpintería, cocina, baños e instalaciones no figuran en Catastro ni en los datos básicos de los testigos, y el comprador las paga.'],
    'energia' => ['Eficiencia energética', -4, 4, ['aerotermia', 'placas solares', 'fotovoltaica', 'calificación energética a', 'certificado energético a', 'eficiencia energética a', 'bomba de calor'],
        'La calificación energética y las instalaciones eficientes reducen el gasto del comprador y el certificado es obligatorio en la venta (Real Decreto 390/2021).'],
    'vistas' => ['Vistas', 0, 6, ['vistas', 'vistas despejadas', 'vistas a la catedral', 'vistas al tajo', 'vistas panorámicas', 'vistas panoramicas'],
        'Unas vistas despejadas o singulares son un atributo escaso y permanente que el mercado valora y que los datos de superficie no reflejan.'],
    'luz' => ['Orientación y luminosidad', -4, 4, ['luminoso', 'luminosa', 'muy luminoso', 'orientación sur', 'orientacion sur', 'soleado', 'mucha luz'],
        'La orientación y la luz natural influyen en el confort y en el consumo, y se comprueban en la visita.'],
    'distribucion' => ['Distribución y aprovechamiento', -6, 3, ['buena distribución', 'buena distribucion', 'sin pasillos', 'diáfano', 'diafano', 'bien distribuido'],
        'Una distribución funcional aprovecha mejor los metros; pasillos largos o estancias poco útiles restan valor a igualdad de superficie.'],
    'ruido' => ['Ruido y entorno inmediato', -6, 3, ['tranquilo', 'tranquila', 'silencioso', 'zona tranquila', 'sin ruidos'],
        'El ruido de tráfico, locales u ocio cercanos, o al contrario un entorno tranquilo, cambia el precio entre viviendas de la misma zona.'],
    'edificio' => ['Edificio y zonas comunes', -8, 4, ['zonas comunes', 'urbanización privada', 'urbanizacion privada', 'fachada rehabilitada', 'conserje', 'portero', 'jardín comunitario', 'jardin comunitario'],
        'El estado de la fachada, la cubierta y las zonas comunes, las derramas previstas y los servicios del edificio afectan al precio.'],
    'situacion' => ['Situación dentro de la zona', -6, 6, ['junto a', 'cerca de', 'a un paso', 'a pie de', 'céntrico', 'centrico', 'primera línea', 'primera linea'],
        'Dentro de un mismo barrio hay calles más demandadas que otras por servicios, accesos, aparcamiento o colegios.'],
    'juridico' => ['Situación jurídica u ocupación', -25, 0, ['ocupada', 'ocupado', 'alquilada', 'alquilado', 'con inquilino', 'nuda propiedad', 'usufructo'],
        'Una vivienda alquilada, ocupada o con cargas no se puede entregar libre al comprador y su precio de mercado baja.'],
];
const VAL_AJUSTE_MAX = 15; // tope del ajuste total, en %

function val_tablas_revision(PDO $p): void {
    $cols = array_column($p->query('PRAGMA table_info(valoraciones)')->fetchAll(), 'name');
    foreach (['ajuste' => 'TEXT', 'revisada_por' => 'INTEGER', 'revisada_en' => 'TEXT'] as $c => $t) if (!in_array($c, $cols, true)) $p->exec("ALTER TABLE valoraciones ADD COLUMN $c $t");
    $cols = array_column($p->query('PRAGMA table_info(testigos)')->fetchAll(), 'name');
    if (!in_array('descripcion', $cols, true)) $p->exec('ALTER TABLE testigos ADD COLUMN descripcion TEXT NOT NULL DEFAULT \'\'');
}

// Aplica el ajuste guardado al cálculo por comparación (el valor sin ajustar se conserva como «base»).
function val_aplicar_ajuste(array $c, ?string $ajusteJson): array {
    $a = json_decode((string)$ajusteJson, true) ?: []; $pct = (float)($a['total'] ?? 0);
    $c['ajuste'] = $a + ['total' => 0, 'criterios' => [], 'justificacion' => ''];
    if (!$pct || empty($c['valor'])) return $c;
    $red = fn($v) => (int)(round($v / 1000) * 1000); $k = 1 + $pct / 100;
    $c['base'] = ['valor' => $c['valor'], 'min' => $c['min'], 'max' => $c['max'], 'eur_m2' => $c['eur_m2']];
    $c['valor'] = $red($c['valor'] * $k); $c['min'] = $red($c['min'] * $k); $c['max'] = $red($c['max'] * $k); $c['eur_m2'] = (int)round($c['eur_m2'] * $k);
    return $c;
}

// «Buscar la justificación»: para cada criterio, busca pruebas en los datos y redacta el fundamento.
function val_justificar(array $d, array $criterios): array {
    $p = crm_bd(); $s = $d['inmueble']; $c = $d['calculo'];
    $base = $c['base']['valor'] ?? $c['valor']; $baseM2 = $c['base']['eur_m2'] ?? $c['eur_m2'];
    // Testigos de la zona y del mismo tipo de vivienda en el banco, con su €/m² de oferta o cierre.
    $zona = crm_norm((string)$s['zona']); $banco = [];
    foreach ($p->query('SELECT precio, m2, notas, descripcion, zona, direccion, tipo FROM testigos')->fetchAll() as $t) {
        if ($zona !== '' && !str_contains(crm_norm($t['zona'] . ' ' . $t['direccion']), $zona)) continue;
        $banco[] = ['m2e' => $t['precio'] / max(1, $t['m2']), 'txt' => crm_norm($t['notas'] . ' ' . $t['descripcion'])];
    }
    $out = []; $total = 0; $avisos = [];
    foreach ($criterios as $cr) {
        $k = (string)($cr['clave'] ?? ''); if (!isset(VAL_CRITERIOS[$k])) continue;
        [$nom, $min, $max, $kw, $fund] = VAL_CRITERIOS[$k];
        $pct = round(max($min, min($max, (float)str_replace(',', '.', (string)($cr['pct'] ?? 0)))), 1);
        if ((float)($cr['pct'] ?? 0) != $pct) $avisos[] = $nom . ': el ajuste se ha limitado a ' . $pct . ' % (margen profesional de ' . $min . ' a +' . $max . ' %).';
        $nota = crm_txt($cr['nota'] ?? '', 600);
        // Pruebas en el banco de testigos: anuncios que mencionan el atributo frente a los que no.
        $con = []; $sin = [];
        foreach ($banco as $b) { $si = false; foreach ($kw as $w) if (str_contains($b['txt'], crm_norm($w))) { $si = true; break; } if ($si) $con[] = $b['m2e']; else $sin[] = $b['m2e']; }
        $prueba = null;
        if (count($con) >= 2 && count($sin) >= 2) {
            $dif = round((val_mediana($con) / val_mediana($sin) - 1) * 100, 1);
            $prueba = ['n_con' => count($con), 'n_sin' => count($sin), 'dif' => $dif,
                'texto' => 'En el banco de testigos de la zona, los ' . count($con) . ' anuncios que mencionan este atributo tienen un precio mediano por m² ' . ($dif >= 0 ? 'un ' . str_replace('.', ',', (string)$dif) . ' % superior' : 'un ' . str_replace('.', ',', (string)abs($dif)) . ' % inferior') . ' al de los ' . count($sin) . ' que no lo mencionan.'];
            if ($pct > 0 && $dif < 0 || $pct < 0 && $dif > 0) $avisos[] = $nom . ': los datos del banco de testigos apuntan en la dirección contraria al ajuste. Revisa el criterio o explícalo bien en la nota.';
            elseif (abs($pct) > abs($dif) + 2) $avisos[] = $nom . ': el ajuste (' . $pct . ' %) es mayor que la diferencia que se ve en los testigos (' . $dif . ' %).';
        }
        // Solapes con lo que ya mide el cálculo.
        if ($k === 'calidades' && in_array($s['conservacion'] ?? '', ['reformado', 'nuevo'], true)) $avisos[] = 'Calidades: el estado «' . ($s['conservacion'] === 'nuevo' ? 'Obra nueva' : 'Reformado') . '» ya suma en el cálculo. Ajusta solo lo que va más allá de una reforma normal.';
        if ($k === 'luz' && empty($s['exterior'])) $avisos[] = 'Orientación y luminosidad: la vivienda figura como interior; el cálculo ya lo tiene en cuenta en «extras».';
        if ($k === 'edificio' && !empty($s['piscina'])) $avisos[] = 'Edificio y zonas comunes: la piscina ya suma en el cálculo como extra.';
        if (!$pct && $nota === '') continue;
        if ($pct && mb_strlen($nota) < 15) $avisos[] = $nom . ': falta la nota del agente con lo que ha visto (mínimo una frase). Sin ella el ajuste no se puede justificar ante el cliente.';
        $total += $pct;
        $txt = $nom . ' (' . ($pct > 0 ? '+' : '') . str_replace('.', ',', (string)$pct) . ' %). ' . ($nota !== '' ? rtrim($nota, '. ') . '. ' : '') . $fund . ($prueba ? ' ' . $prueba['texto'] : '');
        $out[] = ['clave' => $k, 'nombre' => $nom, 'pct' => $pct, 'nota' => $nota, 'fundamento' => $fund, 'prueba' => $prueba, 'texto' => $txt];
    }
    $total = round($total, 1);
    if (abs($total) > VAL_AJUSTE_MAX) { $avisos[] = 'El ajuste total (' . $total . ' %) supera el máximo de ±' . VAL_AJUSTE_MAX . ' %. Se limita a ' . ($total > 0 ? '+' : '-') . VAL_AJUSTE_MAX . ' %. Si de verdad es tan distinta, añade testigos más parecidos.'; $total = $total > 0 ? VAL_AJUSTE_MAX : -VAL_AJUSTE_MAX; }
    // ¿Dónde cae el valor ajustado frente a los testigos?
    $nuevoM2 = $baseM2 ? $baseM2 * (1 + $total / 100) : null; $pos = null;
    $usados = array_values(array_filter($c['filas'], fn($r) => (int)($r['incluido'] ?? 1) === 1 && empty($r['atipico'])));
    if ($nuevoM2 && $usados) {
        $vals = array_column($usados, 'eur_m2_hom'); sort($vals); $debajo = count(array_filter($vals, fn($x) => $x < $nuevoM2));
        $pos = (int)round($debajo / count($vals) * 100);
        if ($nuevoM2 > max($vals)) $avisos[] = 'Con el ajuste, el precio por m² (' . (int)round($nuevoM2) . ' €) queda por ENCIMA de todos los testigos ajustados. Muy difícil de defender: busca testigos con esas características.';
        elseif ($nuevoM2 < min($vals)) $avisos[] = 'Con el ajuste, el precio por m² (' . (int)round($nuevoM2) . ' €) queda por DEBAJO de todos los testigos ajustados.';
    }
    $res = ['total' => $total, 'criterios' => $out, 'avisos' => $avisos, 'base' => $base, 'valor' => $base ? (int)(round($base * (1 + $total / 100) / 1000) * 1000) : null, 'percentil' => $pos];
    $res['justificacion'] = $out ? 'Tras revisar la vivienda, el agente aplica un ajuste del ' . ($total > 0 ? '+' : '') . str_replace('.', ',', (string)$total) . ' % sobre el valor por comparación (' . number_format((float)$base, 0, ',', '.') . ' €) por los siguientes criterios, que el método de comparación no recoge: ' . implode(' ', array_column($out, 'texto'))
        . ($pos !== null ? ' Con este ajuste, su precio por m² queda por encima del ' . $pos . ' % de las viviendas comparables ya ajustadas.' : '') : '';
    return $res;
}

// ======================= Valoración online (web, campañas y actualización a los 20 días) =======================
// Busca 10 viviendas comparables o las más cercanas a esa cifra. Con 5 o más testigos válidos manda la comparación;
// con menos, el precio medio publicado de la zona con ajustes. Siempre se dice cuántos testigos hay: nunca se inventan.
const VAL_MIN_ONLINE = 5;
function val_online(array $i): ?array {
    if (empty($i['m2'])) return null; $i['conservacion'] = ($i['conservacion'] ?? '') ?: 'bueno';
    $z = val_zona($i); $p = crm_bd(); val_tablas($p); $zn = crm_norm((string)($i['zona'] ?? '')); $ts = [];
    $g = in_array($i['tipo'], ['chalet', 'adosado'], true) ? ['chalet', 'adosado'] : (in_array($i['tipo'], ['piso', 'atico', 'duplex', 'estudio'], true) ? ['piso', 'atico', 'duplex', 'estudio'] : [$i['tipo']]);
    if ($zn !== '') foreach ($p->query('SELECT * FROM testigos ORDER BY fecha DESC LIMIT 4000')->fetchAll() as $t)
        if (in_array($t['tipo'], $g, true) && (empty($i['id']) || (int)$t['inmueble_id'] !== (int)$i['id']) && val_misma_zona($i, $t)) $ts[] = $t;
    $pl = fn($t) => abs(log(max(1, $t['m2']) / max(1, $i['m2']))) + (($t['hab'] ?? null) !== null && ($i['hab'] ?? null) !== null ? 0.1 * abs($t['hab'] - $i['hab']) : 0) + ($t['conservacion'] === $i['conservacion'] ? 0 : 0.15);
    usort($ts, fn($a, $b) => $pl($a) <=> $pl($b)); $ts = array_slice($ts, 0, 14); // las más parecidas primero
    $c = $ts ? val_calcular($i, $ts, 0.06) : ['n' => 0, 'valor' => null];
    $lista = array_values(array_map(fn($t) => ['zona' => $t['zona'], 'm2' => (int)$t['m2'], 'hab' => $t['hab'], 'precio' => (int)$t['precio'], 'eur_m2' => (int)$t['eur_m2'], 'fecha' => $t['fecha']], array_filter($c['filas'] ?? [], fn($t) => !$t['atipico'])));
    if ($c['n'] >= VAL_MIN_ONLINE && $c['valor']) return ['valor' => $c['valor'], 'min' => $c['min'], 'max' => $c['max'], 'eur_m2' => $c['eur_m2'], 'n' => $c['n'], 'metodo' => 'testigos', 'testigos' => $lista, 'zona' => $z['nombre'] ?? $i['zona'], 'base' => $z['venta'] ?? null, 'fuente' => $z['fuente'] ?? ''];
    if (!$z || empty($z['venta'])) return null;
    $k = VAL_CONSERVACION[$i['conservacion']] ?? 1.0; $casa = in_array($i['tipo'], ['chalet', 'adosado'], true); $k *= ['atico' => 1.05, 'chalet' => 0.95, 'adosado' => 0.95][$i['tipo']] ?? 1.0;
    if (!$casa) {
        $pt = is_numeric($i['planta'] ?? null) ? (int)$i['planta'] : (preg_match('/^bj|bajo/i', (string)($i['planta'] ?? '')) ? 0 : null); $asc = !empty($i['ascensor']);
        if ($pt === 0) $k *= 0.95; elseif ($pt !== null && $pt >= 2 && !$asc) $k *= 0.92; elseif ($pt !== null && $pt >= 3 && $asc) $k *= 1.03;
        if (empty($i['exterior'])) $k *= 0.95; if (!empty($i['garaje'])) $k *= 1.03;
    }
    if (!empty($i['terraza'])) $k *= 1.03; if (!empty($i['piscina'])) $k *= 1.03; $k = max(0.7, min(1.3, $k));
    $r = fn(float $x) => (int)(round($x / 1000) * 1000); $m = $r($i['m2'] * $z['venta'] * $k);
    return ['valor' => $m, 'min' => $r($m * 0.94), 'max' => $r($m * 1.06), 'eur_m2' => (int)round($z['venta'] * $k), 'n' => $c['n'], 'metodo' => 'zona', 'testigos' => $lista, 'zona' => $z['nombre'], 'base' => $z['venta'], 'fuente' => $z['fuente']];
}
