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
    return ['valoracion' => $v, 'inmueble' => $inm, 'cliente' => $cli, 'calculo' => val_calcular($inm, $ts, (float)$v['negociacion'])];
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
        'ano' => crm_int($d['ano'] ?? ''), 'enlace' => preg_match('#^https?://#', (string)($d['enlace'] ?? '')) ? crm_txt($d['enlace'], 300) : '', 'notas' => crm_txt($d['notas'] ?? '', 500)];
    foreach (['ascensor', 'garaje', 'terraza', 'piscina', 'trastero', 'exterior'] as $k) $v[$k] = crm_bool($d[$k] ?? ($k === 'exterior' ? 1 : 0));
    if (!$v['precio'] || !$v['m2'] || $v['m2'] < 10) throw new InvalidArgumentException('Cada testigo necesita precio y metros (m²).');
    if ($v['precio'] / $v['m2'] < 150 || $v['precio'] / $v['m2'] > 15000) throw new InvalidArgumentException('El precio por m² de un testigo no es creíble (' . round($v['precio'] / $v['m2']) . ' €/m²). Revisa precio y metros.');
    $id = (int)($d['id'] ?? 0);
    if ($id) { $p->prepare('UPDATE testigos SET ' . implode(',', array_map(fn($k) => "$k=?", array_keys($v))) . ' WHERE id=?')->execute(array_merge(array_values($v), [$id])); return $id; }
    $v['creado'] = crm_ahora(); $v['usuario'] = $uid;
    $p->prepare('INSERT INTO testigos (' . implode(',', array_keys($v)) . ') VALUES (' . implode(',', array_fill(0, count($v), '?')) . ')')->execute(array_values($v));
    return (int)$p->lastInsertId();
}

// Precio medio publicado de la zona (informe citado en la web), para dar contexto en el informe.
function val_zona(array $inm): ?array {
    $f = dirname(__DIR__) . '/api/precios.json'; if (!is_file($f)) return null;
    $d = json_decode((string)file_get_contents($f), true); if (!$d) return null;
    $zo = crm_norm((string)($inm['zona'] ?? '')); $z = $zo . ' ' . crm_norm((string)($inm['direccion'] ?? ''));
    $mejor = null; $pt = -1;
    foreach ($d['zonas'] as $k => $x) {
        $n = crm_norm($x['nombre']); if ($n === '') continue;
        // 2 = la zona escrita coincide con un barrio o pueblo (o forma parte de su nombre); 1 = el nombre aparece en la dirección
        $punt = ($zo !== '' && (str_contains($n, $zo) || str_contains($zo, $n))) ? 2 : (str_contains($z, $n) ? 1 : -1);
        if ($punt > $pt || ($punt === $pt && $punt >= 0 && $k !== 'toledo' && ($mejor['clave'] ?? '') === 'toledo')) { if ($punt >= 0) { $mejor = $x + ['clave' => $k]; $pt = $punt; } }
    }
    if ($mejor && !$mejor['venta'] && str_starts_with($mejor['clave'], 'toledo/')) $mejor = ['nombre' => $mejor['nombre'] . ' (sin dato propio; se usa Toledo ciudad)', 'venta' => $d['zonas']['toledo']['venta'], 'alquiler' => $d['zonas']['toledo']['alquiler'], 'clave' => 'toledo'];
    return $mejor ? $mejor + ['fuente' => $d['fuente']] : null;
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
        if ((int)$t['inmueble_id'] === (int)$d['inmueble']['id'] || !in_array($t['tipo'], $grupo, true) || !str_contains(crm_norm($t['zona'] . ' ' . $t['direccion']), $z)) continue;
        $p->prepare('INSERT OR IGNORE INTO valoracion_testigos (valoracion_id,testigo_id) VALUES (?,?)')->execute([$vid, $t['id']]); $n++;
    }
    return $n;
}
