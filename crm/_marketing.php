<?php
// CRM · Marketing: elegir una campaña prediseñada, formato, inversión, fechas y zonas, y crearla en Meta por su API (conector propio).
// Seguridad del dinero: la campaña nace SIEMPRE en pausa. Solo gasta cuando una persona con permiso «marketing_gasto» pulsa «Activar».
// La llave de Meta vive en privado/meta.json (fuera de la carpeta pública) y nunca vuelve al navegador.
declare(strict_types=1);
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(403); exit; }

const MK_FORMATOS = [ // formato => [nombre, letra del fichero, extensión, dónde sale]
    'publicacion' => ['Publicación', 'f', 'jpg', ['facebook_positions' => ['feed'], 'instagram_positions' => ['stream']]],
    'historia' => ['Historia', 'h', 'jpg', ['facebook_positions' => ['story'], 'instagram_positions' => ['story'], 'device_platforms' => ['mobile']]],
    'reel' => ['Reel', 'r', 'mp4', ['facebook_positions' => ['facebook_reels'], 'instagram_positions' => ['reels'], 'device_platforms' => ['mobile']]],
];
const MK_RADIO_MIN = 15; const MK_RADIO_MAX = 80; const MK_MAX_DISENOS = 6; const MK_MIN_DIA = 5; const MK_TOPE = 500; // km y €; 15 km es el mínimo de Meta para vivienda en Europa
class MkError extends RuntimeException {}

function mk_tablas(): void {
    crm_bd()->exec("CREATE TABLE IF NOT EXISTS campanas (id INTEGER PRIMARY KEY, creado TEXT NOT NULL, actualizado TEXT NOT NULL, usuario INTEGER, nombre TEXT NOT NULL, disenos TEXT NOT NULL, formatos TEXT NOT NULL, textos TEXT NOT NULL DEFAULT '{}',
        tipo TEXT NOT NULL, euros INTEGER NOT NULL, inicio TEXT NOT NULL, fin TEXT NOT NULL, zonas TEXT NOT NULL, estado TEXT NOT NULL DEFAULT 'borrador', meta TEXT NOT NULL DEFAULT '{}', error TEXT NOT NULL DEFAULT '', datos TEXT NOT NULL DEFAULT '{}', ocupada INTEGER NOT NULL DEFAULT 0)");
}
function mk_disenos(): array { static $d; if (!$d) foreach (json_decode((string)file_get_contents(__DIR__ . '/_campanas.json'), true) as $x) $d[$x['id']] = $x; return $d; }
function mk_centros(): array { static $z; return $z ??= json_decode((string)file_get_contents(__DIR__ . '/_zonas_meta.json'), true); }
function mk_fichero(array $d, string $f): string { return MK_FORMATOS[$f][1] . sprintf('%02d', $d['n']) . '.' . MK_FORMATOS[$f][2]; }
function mk_ruta(string $n): string { return dirname(__DIR__) . '/assets/meta/' . $n; }
function mk_cfg(?array $n = null): array {
    $f = crm_privado() . '/meta.json';
    if ($n !== null) { $t = $f . '.tmp'; file_put_contents($t, json_encode($n, JSON_UNESCAPED_UNICODE)); @chmod($t, 0600); rename($t, $f); return $n; }
    return is_file($f) ? (json_decode((string)file_get_contents($f), true) ?: []) : [];
}
function mk_lista_para_usar(array $c): bool { return !empty($c['token']) && !empty($c['cuenta']) && !empty($c['pagina']); }
function mk_empresa(): string { $e = json_decode((string)@file_get_contents(__DIR__ . '/_empresa.json'), true) ?: []; return (string)($e['RAZON_SOCIAL'] ?? ''); }
function mk_tope(): int { return (int)(ajuste('mk_tope') ?? MK_TOPE); }

// ---------- hablar con Meta ----------
function mk_meta(string $metodo, string $ruta, array $datos = [], ?string $token = null, bool $fichero = false): array {
    $token ??= (string)(mk_cfg()['token'] ?? ''); if ($token === '') throw new MkError('Falta conectar con Meta.');
    $url = (getenv('CRM_PRUEBAS') === '1' && getenv('META_URL') ? getenv('META_URL') : 'https://graph.facebook.com') . '/v27.0/' . $ruta;
    if (!$fichero) $datos = array_map(fn($v) => is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (is_bool($v) ? ($v ? 'true' : 'false') : (string)$v), $datos) + ['locale' => 'es_ES'];
    if ($metodo === 'GET') $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($datos);
    $h = curl_init($url); $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $fichero ? 90 : 40, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token]];
    if ($metodo === 'POST') { $o[CURLOPT_POST] = true; $o[CURLOPT_POSTFIELDS] = $fichero ? $datos : http_build_query($datos); }
    curl_setopt_array($h, $o); $r = curl_exec($h); $cod = (int)curl_getinfo($h, CURLINFO_RESPONSE_CODE);
    if ($r === false) throw new MkError('Meta no contesta. Inténtalo en unos minutos.');
    $j = json_decode((string)$r, true);
    if (!is_array($j)) throw new MkError('Meta ha contestado algo que no entiendo (código ' . $cod . ').');
    if (isset($j['error'])) throw new MkError(mk_error($j['error']));
    if ($cod >= 400) throw new MkError('Meta ha rechazado la orden (código ' . $cod . ').');
    return $j;
}
function mk_error(array $e): string {
    $c = (int)($e['code'] ?? 0); $m = trim(($e['error_user_title'] ?? '') . '. ' . ($e['error_user_msg'] ?? ''), '. ') ?: (string)($e['message'] ?? 'Error desconocido');
    $a = match (true) { $c === 190 => 'La llave de Meta ha caducado o no vale. Dirección tiene que conectar otra vez. ', in_array($c, [10, 200, 294], true) => 'A la llave de Meta le falta permiso. ', in_array($c, [4, 17, 32, 613, 80004], true) => 'Demasiadas órdenes seguidas: espera unos minutos. ', default => '' };
    return $a . 'Meta dice: ' . mb_substr($m, 0, 400);
}

// ---------- comprobar lo que se pide ----------
function mk_validar(array $in): array {
    $D = mk_disenos(); $dis = array_values(array_unique(array_filter(array_map('strval', (array)($in['disenos'] ?? [])), fn($x) => isset($D[$x]))));
    if (!$dis) throw new MkError('Elige al menos una campaña.'); if (count($dis) > MK_MAX_DISENOS) throw new MkError('Como mucho ' . MK_MAX_DISENOS . ' diseños por campaña: con más, el dinero se reparte tanto que no se ve cuál funciona.');
    $for = array_values(array_intersect(array_keys(MK_FORMATOS), array_map('strval', (array)($in['formatos'] ?? [])))); if (!$for) throw new MkError('Elige publicación, historia o reel.');
    $tipo = ($in['tipo'] ?? '') === 'dia' ? 'dia' : 'total'; $eu = (int)($in['euros'] ?? 0); $hoy = date('Y-m-d');
    foreach (['inicio', 'fin'] as $k) { $f = DateTime::createFromFormat('!Y-m-d', (string)($in[$k] ?? '')); if (!$f || $f->format('Y-m-d') !== ($in[$k] ?? '')) throw new MkError('Pon la fecha de ' . ($k === 'inicio' ? 'inicio' : 'finalización') . '.'); }
    if ($in['inicio'] < $hoy) throw new MkError('La fecha de inicio ya ha pasado.'); if ($in['fin'] < $in['inicio']) throw new MkError('La finalización es anterior al inicio.');
    if ($in['inicio'] === $hoy && $in['fin'] === $hoy) throw new MkError('Meta pide al menos un día entero: pon la finalización mañana o después.');
    $dias = mk_dias($in['inicio'], $in['fin']); if ($dias > 90) throw new MkError('Como mucho 90 días. Después se revisa y se lanza otra.');
    mk_dinero($tipo, $eu, $dias);
    $C = mk_centros(); $zon = []; foreach ((array)($in['zonas'] ?? []) as $z) { $n = (string)($z['centro'] ?? ''); $km = (int)($z['km'] ?? 0); if (!isset($C[$n])) throw new MkError('Zona no válida.'); if ($km < MK_RADIO_MIN || $km > MK_RADIO_MAX) throw new MkError('El radio va de ' . MK_RADIO_MIN . ' a ' . MK_RADIO_MAX . ' km. Es el mínimo que Meta deja en anuncios de vivienda.'); $zon[$n] = ['centro' => $n, 'km' => $km]; }
    if (!$zon) throw new MkError('Elige al menos una zona.'); if (count($zon) > 10) throw new MkError('Como mucho 10 zonas.');
    $tx = []; foreach ($dis as $d) { $t = (array)(($in['textos'] ?? [])[$d] ?? []); $a = trim(mb_substr((string)($t['texto'] ?? ''), 0, 500)); $b = trim(mb_substr((string)($t['titulo'] ?? ''), 0, 60)); if ($a !== '' && $a !== $D[$d]['texto']) $tx[$d]['texto'] = $a; if ($b !== '' && $b !== $D[$d]['titulo']) $tx[$d]['titulo'] = $b; }
    $nom = crm_txt($in['nombre'] ?? '', 80) ?: $D[$dis[0]]['titulo'] . (count($dis) > 1 ? ' y ' . (count($dis) - 1) . ' más' : '');
    return ['nombre' => $nom, 'disenos' => json_encode($dis), 'formatos' => json_encode($for), 'textos' => json_encode((object)$tx, JSON_UNESCAPED_UNICODE), 'tipo' => $tipo, 'euros' => $eu, 'inicio' => $in['inicio'], 'fin' => $in['fin'], 'zonas' => json_encode(array_values($zon), JSON_UNESCAPED_UNICODE)];
}
function mk_dias(string $a, string $b): int { return (int)(new DateTime($a))->diff(new DateTime($b))->days + 1; }
function mk_dinero(string $tipo, int $eu, int $dias): int {
    $tot = $tipo === 'dia' ? $eu * $dias : $eu; if ($eu < 1) throw new MkError('Pon la inversión en euros, sin decimales.');
    if ($tot / $dias < MK_MIN_DIA) throw new MkError('Muy poca inversión: pon al menos ' . MK_MIN_DIA . ' € por día (' . MK_MIN_DIA * $dias . ' € para ' . $dias . ' días). Con menos, Meta casi no lo enseña.');
    if ($tot > mk_tope()) throw new MkError('Son ' . number_format($tot, 0, ',', '.') . ' € y el tope por campaña es de ' . number_format(mk_tope(), 0, ',', '.') . ' €. Dirección lo puede subir en «Conexión con Meta».');
    return $tot;
}
function mk_fila(int $id): array { $s = crm_bd()->prepare('SELECT * FROM campanas WHERE id=?'); $s->execute([$id]); $c = $s->fetch(); if (!$c) throw new MkError('Esa campaña no existe.'); foreach (['disenos', 'formatos', 'textos', 'zonas', 'meta', 'datos'] as $k) $c[$k] = json_decode($c[$k], true) ?: []; return $c; }
function mk_guarda(int $id, array $d): void { $d['actualizado'] = crm_ahora(); foreach ($d as $k => $v) if (is_array($v)) $d[$k] = json_encode($v ?: new stdClass, JSON_UNESCAPED_UNICODE); crm_bd()->prepare('UPDATE campanas SET ' . implode(',', array_map(fn($k) => "$k=?", array_keys($d))) . ' WHERE id=?')->execute([...array_values($d), $id]); }
function mk_contactos(int $id): int { $s = crm_bd()->prepare("SELECT COUNT(*) FROM contactos c WHERE c.notas LIKE ? OR EXISTS (SELECT 1 FROM actividades a WHERE a.contacto_id=c.id AND a.texto LIKE ?)"); $b = "%Campaña: %-c$id.%"; $s->execute([$b, $b]); return (int)$s->fetchColumn(); }
function mk_sale(array $c): array {
    $dias = mk_dias($c['inicio'], $c['fin']); $tot = $c['tipo'] === 'dia' ? $c['euros'] * $dias : (int)$c['euros'];
    if ($c['estado'] === 'activa' && $c['fin'] < date('Y-m-d')) { $c['estado'] = 'terminada'; }
    [$h, $t] = mk_avance($c); $m = $c['meta']; unset($c['meta'], $c['ocupada']);
    return $c + ['dias' => $dias, 'total' => (int)$tot, 'hecho' => $h, 'pasos' => $t, 'contactos' => mk_contactos((int)$c['id']), 'en_meta' => !empty($m['campana']), 'enlace' => !empty($m['campana']) ? 'https://adsmanager.facebook.com/adsmanager/manage/campaigns?act=' . rawurlencode((string)($m['cuenta'] ?? '')) . '&selected_campaign_ids=' . rawurlencode((string)$m['campana']) : ''];
}

// ---------- crear en Meta, pasito a pasito (si algo falla, se sigue por donde iba y no se duplica) ----------
function mk_plan(array $c): array {
    $l = ['campana']; foreach ($c['formatos'] as $f) $l[] = "grupo:$f";
    foreach ($c['disenos'] as $d) foreach ($c['formatos'] as $f) { if ($f === 'reel') { $l[] = "imagen:$d:historia"; $l[] = "video:$d"; $l[] = "videolisto:$d"; } else $l[] = "imagen:$d:$f"; $l[] = "creatividad:$d:$f"; $l[] = "anuncio:$d:$f"; }
    return array_values(array_unique($l));
}
function mk_avance(array $c): array { $p = mk_plan($c); return [count(array_filter($p, fn($x) => isset($c['meta'][$x]))), count($p)]; }
function mk_geo(array $c): array { $C = mk_centros(); return ['custom_locations' => array_map(fn($z) => ['latitude' => $C[$z['centro']][0], 'longitude' => $C[$z['centro']][1], 'radius' => (int)$z['km'], 'distance_unit' => 'kilometer', 'name' => $z['centro']], $c['zonas'])]; }
function mk_enlace(array $c, string $d, string $f): string { return 'https://www.inmobiliariadetoledo.com/valora-en-5-datos/?' . http_build_query(['utm_source' => 'meta', 'utm_medium' => 'paid', 'utm_campaign' => $d . '-c' . $c['id'], 'utm_content' => $f]); }
function mk_hora(string $dia, bool $fin): string { $t = new DateTime($dia . ($fin ? ' 23:59:00' : ' 08:00:00')); $m = new DateTime('+15 minutes'); return ($t < $m && !$fin ? $m : $t)->format('Y-m-d\TH:i:sO'); }
function mk_paso(array $c, array $cfg): string {
    $m = $c['meta']; $act = 'act_' . ($m['cuenta'] ?? $cfg['cuenta']); $sig = null; foreach (mk_plan($c) as $x) if (!isset($m[$x])) { $sig = $x; break; } if ($sig === null) return '';
    [$q, $d, $f] = array_pad(explode(':', $sig), 3, ''); $D = $d !== '' && $q !== 'grupo' ? mk_disenos()[$d] : []; $tx = $c['textos'][$d] ?? [];
    switch ($q) {
        case 'campana':
            $r = mk_meta('POST', "$act/campaigns", ['name' => 'CRM ' . $c['id'] . ' · ' . $c['nombre'], 'objective' => 'OUTCOME_TRAFFIC', 'buying_type' => 'AUCTION', 'status' => 'PAUSED', 'special_ad_categories' => ['HOUSING'], 'special_ad_category_country' => ['ES'],
                'bid_strategy' => 'LOWEST_COST_WITHOUT_CAP', ($c['tipo'] === 'dia' ? 'daily_budget' : 'lifetime_budget') => $c['euros'] * 100]);
            $m['cuenta'] = $cfg['cuenta']; break;
        case 'grupo':
            $ig = !empty($cfg['instagram']); $pos = MK_FORMATOS[$d][3]; if (!$ig) unset($pos['instagram_positions']);
            $r = mk_meta('POST', "$act/adsets", ['name' => MK_FORMATOS[$d][0], 'campaign_id' => $m['campana'], 'status' => 'ACTIVE', 'billing_event' => 'IMPRESSIONS', 'optimization_goal' => 'LINK_CLICKS', 'destination_type' => 'WEBSITE',
                'start_time' => mk_hora($c['inicio'], false), 'end_time' => mk_hora($c['fin'], true), 'dsa_beneficiary' => $cfg['beneficiario'], 'dsa_payor' => $cfg['pagador'],
                'targeting' => ['geo_locations' => mk_geo($c), 'age_min' => 18, 'age_max' => 65, 'publisher_platforms' => $ig ? ['facebook', 'instagram'] : ['facebook'], 'targeting_automation' => ['advantage_audience' => 0]] + $pos]); break;
        case 'imagen':
            $n = mk_fichero($D, $f); $b = @file_get_contents(mk_ruta($n)); if (!$b) throw new MkError("Falta el fichero $n en el servidor.");
            $r = mk_meta('POST', "$act/adimages", ['bytes' => base64_encode($b)]); $h = array_values($r['images'] ?? [])[0]['hash'] ?? ''; if ($h === '') throw new MkError('Meta no ha guardado la imagen.'); $r = ['id' => $h]; break;
        case 'video':
            $n = mk_fichero($D, 'reel'); if (!is_file(mk_ruta($n))) throw new MkError("Falta el fichero $n en el servidor.");
            $r = mk_meta('POST', "$act/advideos", ['name' => $D['titulo'], 'source' => new CURLFile(mk_ruta($n), 'video/mp4', $n)], null, true); break;
        case 'videolisto':
            $v = mk_meta('GET', $m["video:$d"], ['fields' => 'status']); $e = $v['status']['video_status'] ?? ''; if ($e === 'error') { unset($m["video:$d"]); mk_guarda((int)$c['id'], ['meta' => $m]); throw new MkError('Meta no ha podido preparar el vídeo. Pulsa «Seguir» para subirlo otra vez.'); }
            if ($e !== 'ready') return 'Meta está preparando el vídeo…'; $r = ['id' => 'ok']; break;
        case 'creatividad':
            $u = mk_enlace($c, $d, $f); $cta = ['type' => 'LEARN_MORE', 'value' => ['link' => $u]]; $h = $m['imagen:' . $d . ':' . ($f === 'reel' ? 'historia' : $f)]; $t = $tx['texto'] ?? $D['texto']; $ti = $tx['titulo'] ?? $D['titulo'];
            $s = ['page_id' => $cfg['pagina']] + (!empty($cfg['instagram']) ? ['instagram_user_id' => $cfg['instagram']] : []);
            $s += $f === 'reel' ? ['video_data' => ['video_id' => $m["video:$d"], 'image_hash' => $h, 'message' => $t, 'title' => $ti, 'link_description' => $D['apoyo'], 'call_to_action' => $cta]] : ['link_data' => ['link' => $u, 'message' => $t, 'name' => $ti, 'description' => $D['apoyo'], 'image_hash' => $h, 'call_to_action' => $cta]];
            $r = mk_meta('POST', "$act/adcreatives", ['name' => $D['titulo'] . ' · ' . MK_FORMATOS[$f][0], 'object_story_spec' => $s]); break;
        default:
            $r = mk_meta('POST', "$act/ads", ['name' => $D['titulo'] . ' · ' . MK_FORMATOS[$f][0], 'adset_id' => $m["grupo:$f"], 'creative' => ['creative_id' => $m["creatividad:$d:$f"]], 'status' => 'ACTIVE']);
    }
    if (empty($r['id'])) throw new MkError('Meta no ha confirmado el paso «' . $q . '».');
    $m[$sig] = (string)$r['id']; mk_guarda((int)$c['id'], ['meta' => $m]);
    return ['campana' => 'Campaña creada, en pausa', 'grupo' => 'Zonas, fechas y formato puestos', 'imagen' => 'Imagen subida', 'video' => 'Reel subido', 'videolisto' => 'Reel listo', 'creatividad' => 'Anuncio montado', 'anuncio' => 'Anuncio añadido'][$q];
}
function mk_resultados(array $c): array {
    $id = $c['meta']['campana'] ?? ''; if ($id === '') return $c;
    $e = mk_meta('GET', $id, ['fields' => 'status,effective_status,issues_info']); $r = mk_meta('GET', "$id/insights", ['fields' => 'spend,impressions,reach,inline_link_clicks', 'date_preset' => 'maximum'])['data'][0] ?? [];
    $ads = mk_meta('GET', "$id/ads", ['fields' => 'name,effective_status,insights.date_preset(maximum){spend,impressions,inline_link_clicks}', 'limit' => 50])['data'] ?? [];
    $d = ['gasto' => (float)($r['spend'] ?? 0), 'impresiones' => (int)($r['impressions'] ?? 0), 'personas' => (int)($r['reach'] ?? 0), 'clics' => (int)($r['inline_link_clicks'] ?? 0), 'momento' => crm_ahora(), 'estado_meta' => (string)($e['effective_status'] ?? ''), 'aviso' => (string)($e['issues_info'][0]['error_summary'] ?? ''),
        'anuncios' => array_map(fn($a) => ['nombre' => $a['name'] ?? '', 'estado' => $a['effective_status'] ?? '', 'gasto' => (float)($a['insights']['data'][0]['spend'] ?? 0), 'impresiones' => (int)($a['insights']['data'][0]['impressions'] ?? 0), 'clics' => (int)($a['insights']['data'][0]['inline_link_clicks'] ?? 0)], $ads)];
    $n = ['datos' => $d]; $st = $e['status'] ?? ''; if (in_array($c['estado'], ['pausada', 'activa'], true)) $n['estado'] = $st === 'ACTIVE' ? 'activa' : (in_array($st, ['DELETED', 'ARCHIVED'], true) ? 'borrada' : 'pausada'); // por si alguien lo cambia en Meta
    mk_guarda((int)$c['id'], $n); return mk_fila((int)$c['id']);
}
// ---------- «Conectar con Facebook»: la persona pone usuario y contraseña en Facebook, nunca aquí ----------
const MK_PERMISOS = ['ads_management', 'ads_read', 'business_management', 'pages_show_list', 'pages_read_engagement', 'pages_manage_ads', 'instagram_basic'];
function mk_web_vuelta(): string { return (getenv('CRM_PRUEBAS') === '1' ? 'http://127.0.0.1:8099' : 'https://www.inmobiliariadetoledo.com') . '/crm/meta.php'; }
function mk_ida(array $cfg, int $uid): string {
    if (empty($cfg['app_id']) || empty($cfg['app_secreto'])) throw new MkError('Falta dar de alta la aplicación de Meta.');
    $e = bin2hex(random_bytes(24)); $k = bin2hex(random_bytes(24)); ajuste('mk_ida', json_encode(['e' => hash('sha256', $e), 'k' => hash('sha256', $k), 'u' => $uid, 'h' => time() + 900]));
    setcookie('mk_ida', $k, ['expires' => time() + 900, 'path' => '/crm/', 'secure' => getenv('CRM_PRUEBAS') !== '1', 'httponly' => true, 'samesite' => 'Lax']);
    return 'https://www.facebook.com/v27.0/dialog/oauth?' . http_build_query(['client_id' => $cfg['app_id'], 'redirect_uri' => mk_web_vuelta(), 'state' => $e, 'response_type' => 'code'] + (!empty($cfg['app_config']) ? ['config_id' => $cfg['app_config'], 'override_default_response_type' => 'true'] : ['scope' => implode(',', MK_PERMISOS)]));
}
function mk_oauth(array $d): array {
    $h = curl_init((getenv('CRM_PRUEBAS') === '1' && getenv('META_URL') ? getenv('META_URL') : 'https://graph.facebook.com') . '/v27.0/oauth/access_token?' . http_build_query($d)); curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30]);
    $j = json_decode((string)curl_exec($h), true); if (!is_array($j)) throw new MkError('Meta no contesta. Inténtalo en unos minutos.'); if (isset($j['error'])) throw new MkError('Meta dice: ' . mb_substr((string)($j['error']['message'] ?? ''), 0, 300)); if (empty($j['access_token'])) throw new MkError('Meta no ha dado la llave.'); return $j;
}
function mk_vuelta(array $g, string $galleta): array {
    $i = json_decode((string)ajuste('mk_ida'), true) ?: []; ajuste('mk_ida', '');
    if (!$i || $i['h'] < time() || !hash_equals($i['e'], hash('sha256', (string)($g['state'] ?? ''))) || !hash_equals($i['k'], hash('sha256', $galleta))) return [false, 'El intento ha caducado o no salió del CRM. Vuelve a pulsar «Conectar con Facebook».'];
    if (!empty($g['error']) || empty($g['code'])) return [false, 'No has dado permiso en Facebook. Puedes volver a intentarlo cuando quieras.'];
    $s = crm_bd()->prepare("SELECT rol FROM usuarios WHERE id=? AND activo=1"); $s->execute([$i['u']]); if ($s->fetchColumn() !== 'direccion') return [false, 'Solo Dirección puede conectar Meta.'];
    try {
        $c = mk_cfg(); $a = ['client_id' => $c['app_id'], 'client_secret' => $c['app_secreto']]; $t = mk_oauth($a + ['redirect_uri' => mk_web_vuelta(), 'code' => (string)$g['code']]);
        if (empty($c['app_config'])) $t = mk_oauth($a + ['grant_type' => 'fb_exchange_token', 'fb_exchange_token' => $t['access_token']]); // de una hora a unos 60 días
        mk_cfg(['token' => $t['access_token'], 'caduca' => empty($t['expires_in']) ? 0 : time() + (int)$t['expires_in']] + $c); crm_anotar((int)$i['u'], 'Meta: entrada con Facebook'); return [true, 'Ahora elige la cuenta publicitaria y la página.'];
    } catch (MkError $e) { return [false, $e->getMessage()]; }
}
function mk_conexion_publica(array $c): array { return ['app' => !empty($c['app_id']) && !empty($c['app_secreto']), 'app_id' => $c['app_id'] ?? '', 'app_config' => $c['app_config'] ?? '', 'vuelta' => mk_web_vuelta(), 'caduca' => empty($c['caduca']) ? '' : date('Y-m-d', $c['caduca']), 'dias' => empty($c['caduca']) ? null : (int)floor(($c['caduca'] - time()) / 86400), 'conectado' => mk_lista_para_usar($c), 'hay_llave' => !empty($c['token']), 'cuenta' => $c['cuenta_nombre'] ?? '', 'pagina' => $c['pagina_nombre'] ?? '', 'instagram' => $c['instagram_nombre'] ?? '', 'beneficiario' => $c['beneficiario'] ?? mk_empresa(), 'pagador' => $c['pagador'] ?? mk_empresa(), 'tope' => mk_tope()]; }

// ---------- órdenes ----------
function mk_api(string $a, array $in, array $u): array {
    mk_tablas(); $p = crm_bd(); $uid = (int)$u['id']; $cfg = mk_cfg(); $dir = $u['rol'] === 'direccion'; $id = (int)($in['id'] ?? 0);
    if (in_array($a, ['mk_app', 'mk_ida', 'mk_llave', 'mk_conectar', 'mk_desconectar', 'mk_guardar_tope'], true) && !$dir) throw new MkError('La conexión con Meta solo la cambia Dirección.');
    switch ($a) {
        case 'mk_inicio':
            $l = array_map(fn($x) => mk_sale(mk_fila((int)$x)), $p->query('SELECT id FROM campanas ORDER BY id DESC LIMIT 200')->fetchAll(PDO::FETCH_COLUMN));
            return ['campanas' => $l, 'disenos' => array_values(array_map(fn($d) => $d + ['ficheros' => array_map(fn($f) => '/assets/meta/' . mk_fichero($d, $f), array_combine(array_keys(MK_FORMATOS), array_keys(MK_FORMATOS)))], mk_disenos())), 'formatos' => array_map(fn($f) => $f[0], MK_FORMATOS), 'centros' => mk_centros(),
                'radio' => [MK_RADIO_MIN, MK_RADIO_MAX], 'min_dia' => MK_MIN_DIA, 'max_disenos' => MK_MAX_DISENOS, 'conexion' => mk_conexion_publica($cfg), 'direccion' => $dir, 'hoy' => date('Y-m-d')];
        case 'mk_guardar':
            $d = mk_validar($in); if ($id) { $c = mk_fila($id); if ($c['estado'] !== 'borrador' || $c['meta']) throw new MkError('Ya está en Meta: solo se puede cambiar la inversión y la fecha de finalización.'); $p->prepare('UPDATE campanas SET ' . implode(',', array_map(fn($k) => "$k=?", array_keys($d))) . ', error=\'\', actualizado=? WHERE id=?')->execute([...array_values($d), crm_ahora(), $id]); }
            else { $d += ['creado' => crm_ahora(), 'actualizado' => crm_ahora(), 'usuario' => $uid]; $p->prepare('INSERT INTO campanas (' . implode(',', array_keys($d)) . ') VALUES (' . implode(',', array_fill(0, count($d), '?')) . ')')->execute(array_values($d)); $id = (int)$p->lastInsertId(); crm_anotar($uid, 'campaña preparada', $d['nombre']); }
            return ['campana' => mk_sale(mk_fila($id))];
        case 'mk_borrar':
            $c = mk_fila($id); if ($c['meta']) throw new MkError('Ya está en Meta. Páusala en vez de borrarla, para no perder los resultados.'); $p->prepare('DELETE FROM campanas WHERE id=?')->execute([$id]); crm_anotar($uid, 'campaña borrada', $c['nombre']); return [];
        case 'mk_enviar': // un paso cada vez; el navegador lo repite hasta terminar
            $c = mk_fila($id); if (!mk_lista_para_usar($cfg)) throw new MkError('Falta conectar con Meta.'); if (!in_array($c['estado'], ['borrador', 'creando', 'error'], true)) throw new MkError('Esta campaña ya está creada en Meta.');
            if (!empty($c['meta']['cuenta']) && $c['meta']['cuenta'] !== $cfg['cuenta']) throw new MkError('Se empezó con otra cuenta publicitaria. Conecta la de antes o prepara una campaña nueva.');
            if (empty($cfg['instagram']) && in_array('historia', $c['formatos'], true)) throw new MkError('Para Historias hace falta una cuenta de Instagram conectada.');
            if (!$c['meta']) { mk_validar(['disenos' => $c['disenos'], 'formatos' => $c['formatos'], 'tipo' => $c['tipo'], 'euros' => $c['euros'], 'inicio' => $c['inicio'], 'fin' => $c['fin'], 'zonas' => $c['zonas']]); crm_anotar($uid, 'campaña enviada a Meta', $c['nombre']); }
            $s = $p->prepare('UPDATE campanas SET ocupada=? WHERE id=? AND ocupada<?'); $s->execute([time() + 120, $id, time()]); if (!$s->rowCount()) return ['espera' => 1, 'texto' => 'Trabajando…', 'campana' => mk_sale($c)];
            try { $t = mk_paso($c, $cfg); $c = mk_fila($id); [$h, $n] = mk_avance($c); mk_guarda($id, ['estado' => $h === $n ? 'pausada' : 'creando', 'error' => '', 'ocupada' => 0]); }
            catch (MkError $e) { mk_guarda($id, ['estado' => $c['meta'] ? 'error' : 'borrador', 'error' => $e->getMessage(), 'ocupada' => 0]); throw $e; }
            return ['texto' => $t, 'fin' => $h === $n, 'campana' => mk_sale(mk_fila($id))];
        case 'mk_activar': case 'mk_pausar':
            $c = mk_fila($id); $si = $a === 'mk_activar'; if (!in_array($c['estado'], ['pausada', 'activa'], true)) throw new MkError('Primero hay que terminar de crearla en Meta.'); if ($si && $c['fin'] < date('Y-m-d')) throw new MkError('La fecha de finalización ya ha pasado. Cámbiala antes de activar.');
            if ($si) { $tot = mk_dinero($c['tipo'], (int)$c['euros'], mk_dias($c['inicio'], $c['fin'])); if ((int)($in['confirmo'] ?? 0) !== $tot) throw new MkError('Confirma la inversión de ' . $tot . ' €.'); }
            mk_meta('POST', $c['meta']['campana'], ['status' => $si ? 'ACTIVE' : 'PAUSED']); mk_guarda($id, ['estado' => $si ? 'activa' : 'pausada', 'error' => '']); crm_anotar($uid, $si ? 'campaña ACTIVADA' : 'campaña pausada', $c['nombre'] . ($si ? " · $tot €" : ''));
            return ['campana' => mk_sale(mk_fila($id))];
        case 'mk_cambiar':
            $c = mk_fila($id); if (!in_array($c['estado'], ['pausada', 'activa'], true)) throw new MkError('Primero hay que terminar de crearla en Meta.'); $eu = (int)($in['euros'] ?? 0); $fin = (string)($in['fin'] ?? ''); $f = DateTime::createFromFormat('!Y-m-d', $fin); if (!$f || $f->format('Y-m-d') !== $fin || $fin <= date('Y-m-d') || $fin < $c['inicio']) throw new MkError('La finalización tiene que ser mañana o después.');
            $dias = mk_dias($c['inicio'], $fin); if ($dias > 90) throw new MkError('Como mucho 90 días.'); mk_dinero($c['tipo'], $eu, $dias); if ($c['tipo'] === 'total' && $eu <= (float)($c['datos']['gasto'] ?? 0)) throw new MkError('Ya se ha gastado más que eso. Pausa la campaña si quieres pararla.');
            if ($fin !== $c['fin']) foreach ($c['formatos'] as $x) mk_meta('POST', $c['meta']["grupo:$x"], ['end_time' => mk_hora($fin, true)]);
            if ($eu !== (int)$c['euros']) mk_meta('POST', $c['meta']['campana'], [($c['tipo'] === 'dia' ? 'daily_budget' : 'lifetime_budget') => $eu * 100]);
            mk_guarda($id, ['euros' => $eu, 'fin' => $fin]); crm_anotar($uid, 'campaña cambiada', $c['nombre'] . " · $eu € · hasta $fin"); return ['campana' => mk_sale(mk_fila($id))];
        case 'mk_resultados': $c = mk_resultados(mk_fila($id)); return ['campana' => mk_sale($c)];

        case 'mk_app': // la aplicación de Meta, una sola vez
            $ai = trim((string)($in['app_id'] ?? '')); $as = trim((string)($in['app_secreto'] ?? '')) ?: (string)($cfg['app_secreto'] ?? ''); $ac = trim((string)($in['app_config'] ?? '')); if (!preg_match('/^\d{8,20}$/', $ai)) throw new MkError('El identificador de la aplicación son solo números.'); if (!preg_match('/^[a-f0-9]{32}$/', $as)) throw new MkError('La clave secreta tiene 32 letras y números.'); if ($ac !== '' && !preg_match('/^\d{8,20}$/', $ac)) throw new MkError('El identificador de configuración son solo números.');
            mk_cfg(['app_id' => $ai, 'app_secreto' => $as, 'app_config' => $ac] + $cfg); crm_anotar($uid, 'aplicación de Meta guardada'); return [];
        case 'mk_ida': return ['ir' => mk_ida($cfg, $uid)];
        case 'mk_llave': // comprueba la llave y dice qué cuentas y páginas ve
            $t = trim((string)($in['llave'] ?? '')) ?: (string)($cfg['token'] ?? ''); if (!preg_match('/^[\w.|-]{30,600}$/', $t)) throw new MkError('Eso no parece una llave de Meta. Cópiala entera, sin espacios.');
            $per = []; foreach (mk_meta('GET', 'me/permissions', [], $t)['data'] ?? [] as $x) if (($x['status'] ?? '') === 'granted') $per[] = $x['permission'];
            $fal = array_values(array_diff(['ads_management', 'ads_read', 'pages_show_list', 'pages_read_engagement'], $per)); if ($per && $fal) throw new MkError('A la llave le faltan estos permisos: ' . implode(', ', $fal) . '.');
            $cu = array_map(fn($x) => ['id' => $x['account_id'], 'nombre' => $x['name'] ?? $x['account_id'], 'ok' => (int)($x['account_status'] ?? 0) === 1 && ($x['currency'] ?? '') === 'EUR', 'moneda' => $x['currency'] ?? ''], mk_meta('GET', 'me/adaccounts', ['fields' => 'account_id,name,account_status,currency', 'limit' => 100], $t)['data'] ?? []);
            $pa = array_map(fn($x) => ['id' => $x['id'], 'nombre' => $x['name'] ?? $x['id'], 'ig' => $x['instagram_business_account']['id'] ?? '', 'ig_nombre' => $x['instagram_business_account']['username'] ?? ''], mk_meta('GET', 'me/accounts', ['fields' => 'id,name,instagram_business_account{id,username}', 'limit' => 100], $t)['data'] ?? []);
            if (!$cu) throw new MkError('La llave funciona, pero no ve ninguna cuenta publicitaria. Asígnala al usuario del sistema en Meta.'); if (!$pa) throw new MkError('La llave funciona, pero no ve ninguna página de Facebook. Asígnala al usuario del sistema en Meta.');
            mk_cfg((trim((string)($in['llave'] ?? '')) !== '' ? ['caduca' => 0] : []) + ['token' => $t, 'vistas' => ['cuentas' => $cu, 'paginas' => $pa]] + $cfg); crm_anotar($uid, 'llave de Meta comprobada'); return ['cuentas' => $cu, 'paginas' => $pa, 'elegida' => ['cuenta' => $cfg['cuenta'] ?? '', 'pagina' => $cfg['pagina'] ?? '']];
        case 'mk_conectar':
            $v = $cfg['vistas'] ?? []; $c = array_values(array_filter($v['cuentas'] ?? [], fn($x) => $x['id'] === (string)($in['cuenta'] ?? '')))[0] ?? null; $g = array_values(array_filter($v['paginas'] ?? [], fn($x) => $x['id'] === (string)($in['pagina'] ?? '')))[0] ?? null; if (!$c || !$g) throw new MkError('Elige la cuenta publicitaria y la página.');
            if (!$c['ok']) throw new MkError($c['moneda'] !== 'EUR' ? 'Esa cuenta publicitaria no está en euros.' : 'Esa cuenta publicitaria no está activa en Meta. Revisa la forma de pago.'); $b = crm_txt($in['beneficiario'] ?? '', 120); $pg = crm_txt($in['pagador'] ?? '', 120); if ($b === '' || $pg === '') throw new MkError('La ley europea obliga a decir quién anuncia y quién paga.');
            mk_cfg(['cuenta' => $c['id'], 'cuenta_nombre' => $c['nombre'], 'pagina' => $g['id'], 'pagina_nombre' => $g['nombre'], 'instagram' => $g['ig'], 'instagram_nombre' => $g['ig_nombre'], 'beneficiario' => $b, 'pagador' => $pg] + $cfg); crm_anotar($uid, 'Meta conectado', $c['nombre'] . ' · ' . $g['nombre']); return ['conexion' => mk_conexion_publica(mk_cfg())];
        case 'mk_desconectar': mk_cfg(array_intersect_key($cfg, ['app_id' => 1, 'app_secreto' => 1, 'app_config' => 1])); crm_anotar($uid, 'Meta desconectado'); return [];
        case 'mk_guardar_tope': $t = (int)($in['tope'] ?? 0); if ($t < 10 || $t > 20000) throw new MkError('Pon un tope entre 10 y 20.000 €.'); ajuste('mk_tope', (string)$t); crm_anotar($uid, 'tope por campaña', "$t €"); return ['tope' => $t];
    }
    throw new MkError('Orden no válida');
}
