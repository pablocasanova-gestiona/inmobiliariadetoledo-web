<?php
// CRM · Datos oficiales de mercado para el informe de valoración (conector propio, sin terceros).
// INE (API pública wstempus): compraventas, hipotecas y títulos de adquisición de viviendas en la provincia de Toledo
// e Índice de Precios de Vivienda de Castilla-La Mancha. Se guardan 7 días en privado/cache-oficiales/ine.json;
// si el INE no responde se usa la última copia buena (y el informe dice de qué fecha es).
declare(strict_types=1);
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(403); exit; }

const INE_SERIES = [
    // Estadística de Transmisiones de Derechos de la Propiedad (tabla 6150 y 6149) · provincia de Toledo · mensual
    'ETDP1596' => 'compraventas', 'ETDP1595' => 'compraventas_nueva', 'ETDP1594' => 'compraventas_usada',
    'ETDP1593' => 'compraventas_libre', 'ETDP1592' => 'compraventas_protegida',
    'ETDP1235' => 'transmisiones_total', 'ETDP1234' => 'tit_compraventa', 'ETDP1231' => 'tit_herencia', 'ETDP1233' => 'tit_donacion',
    'ETDP1232' => 'tit_permuta', 'ETDP1230' => 'tit_otros',
    // Estadística de Hipotecas (tabla 76317) · viviendas · provincia de Toledo · mensual (importe en miles de euros)
    'HPT34572' => 'hipotecas', 'HPT34519' => 'hipotecas_importe_miles',
    // Índice de Precios de Vivienda (tabla 80270) · trimestral
    'IPV1579' => 'ipv_clm', 'IPV1581' => 'ipv_clm_anual', 'IPV1209' => 'ipv_esp', 'IPV1376' => 'ipv_esp_anual',
];

// Periodo del INE a texto ordenable: mensual «2026-10»; trimestral «2026-T3» (FK_Periodo 19..22 = T1..T4).
function ine_periodo(int $anyo, int $p): string { return $p >= 19 && $p <= 22 ? $anyo . '-T' . ($p - 18) : sprintf('%04d-%02d', $anyo, $p); }

function ine_datos(bool $forzar = false): array {
    $dir = crm_privado() . '/cache-oficiales'; if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $f = $dir . '/ine.json';
    $viejo = is_file($f) ? (json_decode((string)file_get_contents($f), true) ?: []) : [];
    if (!$forzar && $viejo && time() - (int)($viejo['_t'] ?? 0) < 7 * 86400) return $viejo;
    if (!function_exists('val_http')) return $viejo;
    $nuevo = ['_t' => time(), 'consultado' => date('c'), 'series' => []];
    foreach (INE_SERIES as $cod => $clave) {
        $j = json_decode((string)val_http('https://servicios.ine.es/wstempus/js/es/DATOS_SERIE/' . $cod . '?nult=25', 15), true);
        if (empty($j['Data'])) continue;
        $pts = [];
        foreach ($j['Data'] as $x) if (isset($x['Valor']) && empty($x['Secreto'])) $pts[ine_periodo((int)$x['Anyo'], (int)$x['FK_Periodo'])] = (float)$x['Valor'];
        ksort($pts); $nuevo['series'][$clave] = ['cod' => $cod, 'nombre' => trim((string)$j['Nombre']), 'd' => $pts];
    }
    if (count($nuevo['series']) < count(INE_SERIES) / 2) return $viejo ?: $nuevo; // el INE ha fallado: nos quedamos con lo que había
    file_put_contents($f, json_encode($nuevo, JSON_UNESCAPED_UNICODE)); return $nuevo;
}

// Resumen listo para el informe: últimos 12 meses frente a los 12 anteriores, medias y reparto.
function ine_resumen(array $o): ?array {
    $s = $o['series'] ?? []; if (empty($s['compraventas']['d'])) return null;
    $ult = function (string $k, int $n, int $desde = 0) use ($s) { $d = $s[$k]['d'] ?? []; return array_slice($d, max(0, count($d) - $n - $desde), $n, true); };
    $suma = fn(array $a) => array_sum($a);
    $cv12 = $ult('compraventas', 12); $cv12a = $ult('compraventas', 12, 12);
    $h12 = $ult('hipotecas', 12); $hi12 = $ult('hipotecas_importe_miles', 12);
    $r = ['ultimo_mes' => array_key_last($s['compraventas']['d']), 'consultado' => $o['consultado'] ?? null,
        'cv12' => $suma($cv12), 'cv12_var' => count($cv12a) === 12 && $suma($cv12a) ? round(($suma($cv12) / $suma($cv12a) - 1) * 100, 1) : null,
        'cv_nueva12' => $suma($ult('compraventas_nueva', 12)), 'cv_usada12' => $suma($ult('compraventas_usada', 12)),
        'cv_libre12' => $suma($ult('compraventas_libre', 12)), 'cv_protegida12' => $suma($ult('compraventas_protegida', 12)),
        'hip12' => $suma($h12), 'hip_media' => $suma($h12) ? (int)round($suma($hi12) * 1000 / $suma($h12)) : null,
        'serie_cv' => $ult('compraventas', 24), 'serie_hip' => $ult('hipotecas', 24), 'serie_hip_imp' => $ult('hipotecas_importe_miles', 24),
        'titulos' => array_filter(['Compraventa' => $suma($ult('tit_compraventa', 12)), 'Herencia' => $suma($ult('tit_herencia', 12)), 'Donación' => $suma($ult('tit_donacion', 12)),
            'Permuta' => $suma($ult('tit_permuta', 12)), 'Otros' => $suma($ult('tit_otros', 12))]),
        'ipv_clm' => $s['ipv_clm']['d'] ?? [], 'ipv_esp' => $s['ipv_esp']['d'] ?? [],
        'ipv_clm_anual' => ($a = $s['ipv_clm_anual']['d'] ?? []) ? end($a) : null, 'ipv_esp_anual' => ($a = $s['ipv_esp_anual']['d'] ?? []) ? end($a) : null,
        'ipv_ultimo' => ($a = $s['ipv_clm']['d'] ?? []) ? array_key_last($a) : null];
    $r['ratio_hip'] = $r['cv12'] ? round($r['hip12'] / $r['cv12'] * 100) : null;
    return $r;
}
