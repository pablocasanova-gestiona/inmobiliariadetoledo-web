<?php
// CRM · «Tu día, paso a paso»: el comercial abre el CRM y el sistema le dice qué hacer, en qué orden, qué decir
// y, según lo que pase, deja programado el siguiente paso. No tiene que pensar: solo seguir las tarjetas.
declare(strict_types=1);
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(403); exit; }

// Resultados posibles de cada paso y lo que hace el sistema con cada uno.
const GUIA_RESULTADOS = [
    'hecho' => 'Hecho',
    'contesto' => 'Ha contestado',
    'no_contesta' => 'No contesta',
    'no_interesa' => 'No le interesa',
    'cita' => 'Cita / visita concertada',
    'luego' => 'Ahora no puedo: dejar para luego',
    'enviado' => 'Mensaje enviado por el portal',
    'interesa' => 'Le interesa: crear su ficha',
    'es_agencia' => 'Es una agencia',
];

function guia_nombre(array $c): string { return trim(($c['nombre'] ?? '') . ' ' . ($c['apellidos'] ?? '')) ?: 'el contacto'; }
function guia_hace(string $momento): string {
    $s = time() - strtotime($momento); if ($s < 3600) return 'hace ' . max(1, intdiv($s, 60)) . ' min';
    if ($s < 86400) return 'hace ' . intdiv($s, 3600) . ' h'; $d = intdiv($s, 86400); return 'hace ' . $d . ($d === 1 ? ' día' : ' días');
}

// Lista ordenada de pasos para el usuario. Dirección ve todo; un agente ve lo suyo y lo que no tiene responsable.
function guia_pasos(array $u): array {
    $p = crm_bd(); $hoy = date('Y-m-d'); $yo = (int)$u['id']; $todo = puede($u, 'ver_todo');
    $mio = fn($resp) => $todo || $resp === null || (int)$resp === $yo;
    $E = json_decode((string)@file_get_contents(__DIR__ . '/_empresa.json'), true) ?: ['MARCA' => 'Inmobiliaria de Toledo'];
    $marca = $E['MARCA'] ?? 'Inmobiliaria de Toledo'; $yoNom = explode(' ', (string)$u['nombre'])[0];
    $pasos = [];
    $add = function (array $x) use (&$pasos) { $pasos[] = $x + ['acciones' => [], 'guion' => '', 'resultados' => ['hecho', 'luego']]; };

    // Quien está en el proceso (vendedor o comprador) solo sale con la tarjeta de su proceso: para no repetir a la misma persona.
    $vistos = []; $enproc = array_flip($p->query("SELECT contacto_id FROM procesos WHERE fase NOT IN ('vendido','comprado')")->fetchAll(PDO::FETCH_COLUMN));
    foreach (proc_tarjetas($u) as $t) { $add($t); $vistos[(int)$t['contacto_id']] = true; }
    foreach ($p->query("SELECT x.*, i.ref, i.zona, i.responsable, t.nombre pn FROM publicaciones x JOIN inmuebles i ON i.id=x.inmueble_id JOIN portales t ON t.clave=x.portal WHERE x.portal<>'web' AND x.enlace='' ORDER BY x.desde")->fetchAll() as $x)
        if ($mio($x['responsable']) && puede($u, 'publicar')) $add(['clave' => 'portal:' . $x['inmueble_id'] . ':' . $x['portal'], 'prio' => 5.2, 'icono' => '📢', 'titulo' => 'Sube ' . $x['ref'] . ' a ' . $x['pn'], 'porque' => 'Está marcado para publicar. Ese portal aún no está conectado: súbelo y pega el enlace del anuncio en la ficha.', 'enlace' => '#i/' . $x['inmueble_id'], 'resultados' => ['luego']]);
    foreach ($p->query("SELECT * FROM inmuebles WHERE estado IN ('en_venta','en_alquiler') AND NOT EXISTS (SELECT 1 FROM publicaciones x WHERE x.inmueble_id=inmuebles.id)")->fetchAll() as $i)
        if ($mio($i['responsable'])) { $f = pub_falta($i); $add(['clave' => 'pub:' . $i['id'], 'prio' => 2.2, 'icono' => '🚀', 'titulo' => ($f ? 'Completa ' : 'Publica ') . $i['ref'], 'porque' => $f ? 'Para poder publicarlo falta: ' . implode(', ', $f) . '.' : 'La ficha está completa y el contrato subido. Elige dónde publicarlo.', 'enlace' => '#i/' . $i['id'], 'resultados' => ['luego']]); }

    // 1 · Tareas creadas por el sistema que son urgentes: ha abierto su informe, pide visita desde el informe.
    $q = $p->query('SELECT a.*, c.nombre, c.apellidos, c.telefono, c.consentimiento, c.responsable, c.tipo ctipo, i.ref, i.direccion idir
        FROM actividades a LEFT JOIN contactos c ON c.id=a.contacto_id LEFT JOIN inmuebles i ON i.id=a.inmueble_id
        WHERE a.hecha=0 AND substr(COALESCE(a.fecha,\'\'),1,10) <= \'' . $hoy . '\' ORDER BY a.fecha, a.id');
    foreach ($q->fetchAll() as $t) {
        if (!$mio($t['responsable'])) continue;
        if (!$t['contacto_id']) { // tarea suelta, sin persona a la que llamar
            $add(['clave' => 'tarea:' . $t['id'], 'prio' => 6, 'icono' => '✅', 'titulo' => ucfirst($t['tipo']) . ': ' . mb_strimwidth((string)$t['texto'], 0, 80, '…'), 'porque' => (string)$t['texto'],
                'inmueble_id' => $t['inmueble_id'], 'enlace' => $t['inmueble_id'] ? '#i/' . $t['inmueble_id'] : null, 'resultados' => ['hecho', 'luego']]); continue; }
        $n = guia_nombre($t); $abre = str_contains($t['texto'], 'abierto su informe'); $visita = $t['tipo'] === 'visita' || str_contains($t['texto'], 'visita sin compromiso');
        $prio = $visita ? 1 : ($abre ? 2 : 6);
        $tit = $visita ? 'Concierta la visita con ' . $n : ($abre ? 'Llama a ' . $n . ': está leyendo su informe' : ucfirst($t['tipo']) . ' · ' . $n);
        $porque = $visita ? 'Ha pedido desde su informe una visita para actualizar la valoración. Es el mejor momento para conseguir el encargo.'
            : ($abre ? 'Acaba de abrir el informe de valoración. Llamar ahora, mientras lo tiene delante, multiplica las opciones de visita.' : $t['texto']);
        $guion = $visita ? "Hola, {$n}. Soy {$yoNom}, de {$marca}. Me ha llegado que quiere que veamos su vivienda para afinar el informe. ¿Le viene bien mañana por la mañana o por la tarde? Son unos 30 minutos."
            : ($abre ? "Hola, {$n}. Soy {$yoNom}, de {$marca}. Le llamo por el informe de valoración que le enviamos. ¿Lo ha podido ver? ¿Le ha surgido alguna duda? Le recuerdo que el precio puede variar al ver la vivienda: si quiere, pasamos a verla sin compromiso y se lo actualizamos." : '');
        $vistos[(int)$t['contacto_id']] = true;
        $add(['clave' => 'tarea:' . $t['id'], 'prio' => $prio + (substr((string)$t['fecha'], 0, 10) < $hoy ? -0.5 : 0), 'icono' => $visita ? '🏠' : ($abre ? '👀' : '✅'),
            'titulo' => $tit, 'porque' => $porque . (substr((string)$t['fecha'], 0, 10) < $hoy ? ' (Lleva retraso.)' : ''), 'guion' => $guion,
            'contacto_id' => $t['contacto_id'], 'inmueble_id' => $t['inmueble_id'], 'telefono' => $t['telefono'], 'whatsapp' => (int)($t['consentimiento'] ?? 0) === 1,
            'resultados' => $visita ? ['cita', 'no_contesta', 'no_interesa', 'luego'] : ($abre ? ['contesto', 'cita', 'no_contesta', 'no_interesa', 'luego'] : ['hecho', 'no_contesta', 'luego'])]);
    }

    // 2 · Contactos nuevos sin atender: llamar ya (la velocidad de respuesta es lo que más convierte).
    foreach ($p->query('SELECT * FROM contactos WHERE etapa=\'nuevo\' AND (proxima_fecha IS NULL OR substr(proxima_fecha,1,10) <= \'' . $hoy . '\') ORDER BY creado')->fetchAll() as $c) {
        if (!$mio($c['responsable']) || isset($vistos[(int)$c['id']]) || isset($enproc[(int)$c['id']])) continue; $vistos[(int)$c['id']] = true;
        $n = guia_nombre($c); $o = $c['origen'];
        [$tit, $guion] = match (true) {
            $o === 'web-valoracion' || $c['tipo'] === 'vendedor' => ['Llama a ' . $n . ': quiere vender', "Hola, {$n}. Soy {$yoNom}, de {$marca}. Ha pedido en nuestra web la valoración de su vivienda. ¿Tiene un minuto? Para darle un precio fiable necesito confirmar un par de datos: ¿la vivienda está reformada? ¿Qué planta es y tiene ascensor? Con eso le preparo un informe completo con viviendas comparables y se lo mando por WhatsApp hoy mismo."],
            $o === 'web-aviso' || in_array($c['tipo'], ['comprador', 'inquilino'], true) => ['Llama a ' . $n . ': busca vivienda', "Hola, {$n}. Soy {$yoNom}, de {$marca}. Se ha apuntado para recibir avisos de viviendas. Para avisarle solo de lo que le encaja: ¿en qué zonas busca, cuántas habitaciones y hasta qué precio? ¿Necesita hipoteca?"],
            default => ['Llama a ' . $n, "Hola, {$n}. Soy {$yoNom}, de {$marca}. Le llamo por el mensaje que nos dejó. ¿En qué le podemos ayudar?"],
        };
        $add(['clave' => 'nuevo:' . $c['id'], 'prio' => 3, 'icono' => '📞', 'titulo' => $tit, 'porque' => 'Contacto nuevo ' . guia_hace($c['creado']) . ' (' . (CRM_ORIGENES[$o] ?? $o) . '). Quien llama en la primera hora gana la mayoría de las veces.',
            'guion' => $guion, 'contacto_id' => $c['id'], 'telefono' => $c['telefono'], 'whatsapp' => (int)$c['consentimiento'] === 1,
            'resultados' => ['contesto', 'cita', 'no_contesta', 'no_interesa', 'luego']]);
    }

    // 3 · Seguimientos con fecha (hoy o vencidos).
    foreach ($p->query('SELECT * FROM contactos WHERE proxima_fecha IS NOT NULL AND substr(proxima_fecha,1,10) <= \'' . $hoy . '\' AND etapa NOT IN (\'cerrado\',\'perdido\',\'nuevo\') ORDER BY proxima_fecha')->fetchAll() as $c) {
        if (!$mio($c['responsable']) || isset($vistos[(int)$c['id']])) continue; $vistos[(int)$c['id']] = true;
        $n = guia_nombre($c); $venc = substr((string)$c['proxima_fecha'], 0, 10) < $hoy;
        $add(['clave' => 'seg:' . $c['id'], 'prio' => $venc ? 4 : 5, 'icono' => '🔁', 'titulo' => ($c['proxima_accion'] ?: 'Seguimiento') . ' · ' . $n,
            'porque' => $venc ? 'Seguimiento con retraso: tocaba el ' . date('d/m', strtotime((string)$c['proxima_fecha'])) . '.' : 'Seguimiento programado para hoy.',
            'guion' => "Hola, {$n}. Soy {$yoNom}, de {$marca}. Le llamo como quedamos" . ($c['tipo'] === 'vendedor' ? ' para ver cómo va lo de su vivienda.' : ' para contarle las novedades que tenemos.'),
            'contacto_id' => $c['id'], 'telefono' => $c['telefono'], 'whatsapp' => (int)$c['consentimiento'] === 1, 'resultados' => ['contesto', 'cita', 'no_contesta', 'no_interesa', 'luego']]);
    }

    // 4 · Valoraciones: listas para revisar, emitidas sin abrir, y viviendas en captación sin valoración.
    if (function_exists('val_datos')) {
        foreach ($p->query('SELECT v.id, v.estado, v.emitida, v.vistas, v.cliente_id, i.direccion, i.zona, i.ref, i.responsable, (SELECT COUNT(*) FROM valoracion_testigos vt WHERE vt.valoracion_id=v.id AND vt.incluido=1) nt
            FROM valoraciones v JOIN inmuebles i ON i.id=v.inmueble_id ORDER BY v.id')->fetchAll() as $v) {
            if (!$mio($v['responsable'])) continue; $donde = $v['direccion'] ?: $v['zona'];
            if ($v['estado'] === 'borrador' && $v['nt'] >= VAL_MIN_TESTIGOS) $add(['clave' => 'valrev:' . $v['id'], 'prio' => 5.5, 'icono' => '📝', 'titulo' => 'Revisa y emite el informe de ' . $donde,
                'porque' => 'Ya tiene ' . $v['nt'] . ' testigos. Mira la vista previa, ajusta si hace falta y emítelo para enviarlo hoy.', 'enlace' => '#v/' . $v['id'], 'resultados' => ['luego']]);
            elseif ($v['estado'] === 'borrador') $add(['clave' => 'valtes:' . $v['id'], 'prio' => 7, 'icono' => '🔎', 'titulo' => 'Busca testigos para ' . $donde,
                'porque' => 'Tiene ' . $v['nt'] . ' de ' . VAL_MIN_TESTIGOS . ' testigos. Usa el botón «➕ Testigo IT» en los anuncios de la zona.', 'enlace' => '#v/' . $v['id'], 'resultados' => ['luego']]);
            elseif ($v['emitida'] && (int)$v['vistas'] === 0 && strtotime((string)$v['emitida']) < time() - 2 * 86400) {
                $s = $p->prepare('SELECT * FROM contactos WHERE id=?'); $s->execute([(int)$v['cliente_id']]); $c = $s->fetch() ?: [];
                if ($c && isset($vistos[(int)$c['id']])) continue; if ($c) $vistos[(int)$c['id']] = true;
                $n = $c ? guia_nombre($c) : 'el propietario';
                $add(['clave' => 'valsin:' . $v['id'], 'prio' => 6.5, 'icono' => '📨', 'titulo' => 'Recuérdale a ' . $n . ' que tiene su informe',
                    'porque' => 'Se envió ' . guia_hace((string)$v['emitida']) . ' y todavía no lo ha abierto.', 'guion' => "Hola, {$n}. Soy {$yoNom}, de {$marca}. Le envié el informe de valoración de su vivienda; ¿le llegó bien el enlace? Se lo reenvío ahora mismo.",
                    'contacto_id' => $c['id'] ?? null, 'telefono' => $c['telefono'] ?? '', 'whatsapp' => (int)($c['consentimiento'] ?? 0) === 1, 'enlace' => '#v/' . $v['id'], 'resultados' => ['contesto', 'no_contesta', 'luego']]);
            }
        }
        foreach ($p->query('SELECT i.* FROM inmuebles i WHERE i.estado=\'captacion\' AND NOT EXISTS (SELECT 1 FROM valoraciones v WHERE v.inmueble_id=i.id) AND NOT EXISTS (SELECT 1 FROM procesos x WHERE x.inmueble_id=i.id AND (x.no_escribir=1 OR x.fase IN (\'baja\',\'vendido\')))')->fetchAll() as $i) {
            if (!$mio($i['responsable'])) continue;
            $add(['clave' => 'valnueva:' . $i['id'], 'prio' => 6, 'icono' => '📊', 'titulo' => 'Prepara la valoración de ' . ($i['direccion'] ?: $i['ref']),
                'porque' => 'Vivienda en captación sin informe. El informe es lo que consigue la visita.', 'enlace' => '#i/' . $i['id'], 'inmueble_id' => $i['id'], 'resultados' => ['luego']]);
        }
    }

    // 5 · Compradores con viviendas que les encajan (cruces).
    foreach ($p->query('SELECT * FROM contactos WHERE tipo IN (\'comprador\',\'inquilino\') AND etapa NOT IN (\'cerrado\',\'perdido\',\'nuevo\')')->fetchAll() as $c) {
        if (!$mio($c['responsable']) || isset($vistos[(int)$c['id']])) continue;
        $cr = crm_cruce_contacto($c); if (!$cr) continue;
        $ya = $p->prepare('SELECT COUNT(*) FROM actividades WHERE contacto_id=? AND texto LIKE ? AND creado > ?');
        $nuevo = array_values(array_filter($cr, function ($i) use ($ya, $c) { $ya->execute([$c['id'], '%' . $i['ref'] . '%', date('Y-m-d', strtotime('-30 days'))]); return !(int)$ya->fetchColumn(); }));
        if (!$nuevo) continue; $i = $nuevo[0]; $n = guia_nombre($c); $vistos[(int)$c['id']] = true;
        $add(['clave' => 'cruce:' . $c['id'] . ':' . $i['id'], 'prio' => 6.2, 'icono' => '🤝', 'titulo' => 'Ofrece a ' . $n . ' la vivienda ' . $i['ref'],
            'porque' => 'Encaja con lo que busca: ' . ($i['zona'] ?: $i['direccion']) . ($i['precio'] ? ', ' . number_format((float)$i['precio'], 0, ',', '.') . ' €' : '') . '.' . (count($nuevo) > 1 ? ' Hay ' . (count($nuevo) - 1) . ' más que le encajan.' : ''),
            'guion' => "Hola, {$n}. Soy {$yoNom}, de {$marca}. Nos ha entrado una vivienda en " . ($i['zona'] ?: 'su zona') . " que encaja con lo que busca. ¿Le paso las fotos y quedamos para verla?",
            'contacto_id' => $c['id'], 'inmueble_id' => $i['id'], 'ref' => $i['ref'], 'telefono' => $c['telefono'], 'whatsapp' => (int)$c['consentimiento'] === 1, 'resultados' => ['contesto', 'cita', 'no_contesta', 'no_interesa', 'luego']]);
    }

    // 6 · Anuncios nuevos de posibles particulares (de las alertas de los portales): primer contacto por el canal del anuncio.
    if (function_exists('alertas_tablas')) { alertas_tablas($p);
        $web = 'https://' . preg_replace('#^https?://#', '', (string)($E['DOMINIO'] ?? 'www.inmobiliariadetoledo.com'));
        foreach ($p->query('SELECT * FROM anuncios_portal WHERE estado=\'contactar\' ORDER BY creado DESC LIMIT 30')->fetchAll() as $a) {
            $pv = alertas_prevaloracion($a);
            $add(['clave' => 'anuncio:' . $a['id'], 'prio' => 6.8, 'icono' => '🆕', 'titulo' => 'Anuncio nuevo en ' . ($a['zona'] ?: $a['portal']) . ': ' . number_format((float)$a['precio'], 0, ',', '.') . ' €, ' . $a['m2'] . ' m²',
                'porque' => ucfirst($a['portal']) . ' · ' . ($a['titulo'] ?: '') . ($a['anunciante'] === 'particular' ? ' · Parece de particular.' : ' · No hay señales de agencia.')
                    . ($pv ? ' Prevaloración orientativa: ' . number_format((float)$pv['valor'], 0, ',', '.') . ' € (' . number_format((float)$pv['eur_m2'], 0, ',', '.') . ' €/m² en ' . $pv['zona'] . ')' . ($pv['dif'] !== null ? ', anunciado un ' . ($pv['dif'] > 0 ? '+' : '') . $pv['dif'] . ' % respecto a esa media.' : '.') : ''),
                'guion' => "Hola. He visto su anuncio en {$a['portal']}. Soy {$yoNom}, de {$marca}. Si le sirve, le preparamos sin compromiso un informe de valoración con viviendas comparables de la zona y datos oficiales, para que sepa si el precio está bien puesto. Puede pedirlo aquí: {$web}/valora-tu-vivienda/ o contestarme a este mensaje.",
                'anuncio_url' => $a['url'], 'resultados' => ['enviado', 'interesa', 'es_agencia', 'no_interesa', 'luego']]);
        }
    }

    usort($pasos, fn($a, $b) => $a['prio'] <=> $b['prio']);
    // Pasos aplazados hoy («luego») van al final.
    $s = $p->prepare('SELECT detalle FROM registro WHERE usuario=? AND accion=\'guía: luego\' AND substr(momento,1,10)=?'); $s->execute([$yo, $hoy]); $luego = array_flip($s->fetchAll(PDO::FETCH_COLUMN));
    usort($pasos, fn($a, $b) => (isset($luego[$a['clave']]) <=> isset($luego[$b['clave']])) ?: $a['prio'] <=> $b['prio']);
    foreach ($pasos as &$x) $x['aplazado'] = isset($luego[$x['clave']]); unset($x);
    $s = $p->prepare('SELECT COUNT(*) FROM registro WHERE usuario=? AND accion LIKE \'guía:%\' AND accion<>\'guía: luego\' AND substr(momento,1,10)=?'); $s->execute([$yo, $hoy]);
    return ['pasos' => $pasos, 'hechos_hoy' => (int)$s->fetchColumn(), 'resultados' => PROC_RESPUESTAS + GUIA_RESULTADOS];
}

// Lo que pasa con cada resultado: se anota en el historial y se programa solo el siguiente paso.
function guia_resultado(array $u, string $clave, string $res, string $nota = '', ?string $fecha = null): string {
    $p = crm_bd(); $ahora = crm_ahora(); $uid = (int)$u['id'];
    if (str_starts_with($clave, 'proc:') && $res !== 'luego') { $m = proc_respuesta($u, (int)substr($clave, 5), $res, crm_txt($nota, 1000), $fecha); crm_anotar($uid, 'guía: ' . $res, $clave); return $m; }
    if (!isset(GUIA_RESULTADOS[$res])) throw new InvalidArgumentException('Resultado no válido.');
    [$tipo, $id] = array_pad(explode(':', $clave, 3), 2, '0'); $id = (int)$id; $partes = explode(':', $clave);
    if ($res === 'luego') { crm_anotar($uid, 'guía: luego', $clave); return 'Lo dejo para el final de tu lista de hoy.'; }
    if ($tipo === 'anuncio') { // anuncios de portales
        $s = $p->prepare('SELECT * FROM anuncios_portal WHERE id=?'); $s->execute([$id]); $a = $s->fetch(); if (!$a) throw new InvalidArgumentException('Ese anuncio ya no existe.');
        $est = ['enviado' => 'contactado', 'es_agencia' => 'agencia', 'no_interesa' => 'descartado', 'interesa' => 'captado', 'hecho' => 'contactado'][$res] ?? null;
        if (!$est) throw new InvalidArgumentException('Resultado no válido para un anuncio.');
        $msg = ['contactado' => 'Hecho. Si contesta o pide la valoración en la web, entrará solo en tu lista.', 'agencia' => 'Marcado como agencia: queda solo como testigo.', 'descartado' => 'Descartado.'][$est] ?? '';
        if ($est === 'captado') {
            $p->prepare('INSERT INTO contactos (creado,actualizado,nombre,tipo,origen,etapa,notas,responsable,proxima_accion,proxima_fecha) VALUES (?,?,?,?,?,?,?,?,?,?)')
              ->execute([$ahora, $ahora, 'Propietario anuncio ' . $a['portal'], 'vendedor', 'portal', 'contactado', 'Anuncio: ' . $a['url'] . ($nota ? "\n" . $nota : ''), $uid, 'Completar teléfono y nombre; preparar el informe de valoración', date('Y-m-d')]);
            $cid = (int)$p->lastInsertId();
            $x = json_decode((string)$a['extras'], true) ?: [];
            $p->prepare('INSERT INTO inmuebles (creado,actualizado,estado,operacion,tipo,direccion,zona,precio,m2,hab,planta,propietario_id,responsable,ascensor,garaje,terraza,piscina,trastero,exterior) VALUES (?,?,\'captacion\',\'venta\',?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
              ->execute([$ahora, $ahora, $a['tipo'], $a['direccion'], $a['zona'], $a['precio'], $a['m2'], $a['hab'], $a['planta'], $cid, $uid, (int)($x['ascensor'] ?? 0), (int)($x['garaje'] ?? 0), (int)($x['terraza'] ?? 0), (int)($x['piscina'] ?? 0), (int)($x['trastero'] ?? 0), (int)($x['exterior'] ?? 1)]);
            $iid = (int)$p->lastInsertId(); $ref = crm_ref($iid);
            $p->prepare('UPDATE anuncios_portal SET estado=?, contacto_id=?, inmueble_id=? WHERE id=?')->execute([$est, $cid, $iid, $id]);
            $msg = 'Ficha creada (' . $ref . '). Completa su teléfono: el siguiente paso será preparar su informe.';
        } else $p->prepare('UPDATE anuncios_portal SET estado=? WHERE id=?')->execute([$est, $id]);
        crm_anotar($uid, 'guía: ' . $res, $clave); return $msg;
    }
    $cid = null; $tid = null;
    if ($tipo === 'tarea') { $s = $p->prepare('SELECT * FROM actividades WHERE id=?'); $s->execute([$id]); $t = $s->fetch(); if (!$t) throw new InvalidArgumentException('Esa tarea ya no existe.'); $cid = $t['contacto_id']; $tid = $id; }
    elseif (in_array($tipo, ['nuevo', 'seg', 'cruce'], true)) $cid = $id;
    elseif ($tipo === 'valsin') { $s = $p->prepare('SELECT cliente_id FROM valoraciones WHERE id=?'); $s->execute([$id]); $cid = $s->fetchColumn() ?: null; }
    $c = null; if ($cid) { $s = $p->prepare('SELECT * FROM contactos WHERE id=?'); $s->execute([$cid]); $c = $s->fetch() ?: null; }
    $nota = crm_txt($nota, 1000);
    $anota = function (string $texto) use ($p, $ahora, $uid, $cid, $tipo, $partes) {
        $p->prepare('INSERT INTO actividades (creado,usuario,contacto_id,inmueble_id,tipo,texto,fecha,hecha) VALUES (?,?,?,?,\'llamada\',?,?,1)')
          ->execute([$ahora, $uid, $cid, $tipo === 'cruce' ? (int)($partes[2] ?? 0) ?: null : null, $texto, $ahora]); };
    $prog = function (string $accion, string $cuando) use ($p, $cid, $ahora) { if ($cid) $p->prepare('UPDATE contactos SET proxima_accion=?, proxima_fecha=?, actualizado=? WHERE id=?')->execute([$accion, $cuando, $ahora, $cid]); };
    $etapa = function (string $e) use ($p, $cid, $ahora) { if ($cid) $p->prepare('UPDATE contactos SET etapa=?, actualizado=? WHERE id=?')->execute([$e, $ahora, $cid]); };
    $cerrarTarea = function () use ($p, $tid) { if ($tid) $p->prepare('UPDATE actividades SET hecha=1 WHERE id=?')->execute([$tid]); };
    $mas = fn(int $dias) => date('Y-m-d', strtotime("+$dias days"));
    $vend = $c && in_array($c['tipo'], ['vendedor', 'propietario_alquiler'], true);
    $ref = $tipo === 'cruce' && ($s = $p->prepare('SELECT ref FROM inmuebles WHERE id=?')) && $s->execute([(int)($partes[2] ?? 0)]) ? (string)$s->fetchColumn() : '';
    $msg = '';
    switch ($res) {
        case 'hecho': $cerrarTarea(); $anota('Hecho: ' . ($nota ?: $clave)); $msg = 'Hecho. Siguiente.'; break;
        case 'contesto':
            $cerrarTarea(); $anota('Ha contestado' . ($ref ? ' (le ofrezco ' . $ref . ')' : '') . ($nota ? ': ' . $nota : '') . '.');
            if ($c && $c['etapa'] === 'nuevo') $etapa('contactado');
            $prog($vend ? 'Volver a llamar: concretar la visita de valoración' : 'Volver a llamar: enviarle opciones', $mas(2)); $msg = 'Anotado. Te lo vuelvo a poner en 2 días para cerrar la visita.'; break;
        case 'cita':
            $cerrarTarea(); $anota('Cita concertada' . ($nota ? ': ' . $nota : '') . '.'); if ($c) $etapa('visita');
            if ($cid) $p->prepare('INSERT INTO actividades (creado,usuario,contacto_id,tipo,texto,fecha,hecha) VALUES (?,?,?,\'visita\',?,?,0)')->execute([$ahora, $uid, $cid, 'Visita concertada' . ($nota ? ': ' . $nota : '') . '. Llevar el informe impreso.', $mas(1)]);
            $prog('Visita: después, actualizar el informe y proponer el encargo', $mas(1)); $msg = '¡Bien! Visita en tu agenda. Después te diré cómo actualizar el informe.'; break;
        case 'no_contesta':
            $s = $p->prepare('SELECT COUNT(*) FROM actividades WHERE contacto_id=? AND texto LIKE \'No contesta%\' AND creado > ?'); $s->execute([$cid, date('Y-m-d', strtotime('-14 days'))]); $n = (int)$s->fetchColumn() + 1;
            $anota('No contesta (intento ' . $n . ')' . ($nota ? ': ' . $nota : '') . '.');
            if ($tid) $p->prepare('UPDATE actividades SET fecha=? WHERE id=?')->execute([$mas(1), $tid]);
            if ($n >= 4) { $cerrarTarea(); $prog('Último intento: si no contesta, pasar a «perdido»', $mas(7)); $msg = 'Cuarto intento sin respuesta. Lo vuelvo a poner dentro de una semana, por última vez.'; }
            else { $prog(($c['proxima_accion'] ?? '') ?: 'Volver a llamar', $mas($n === 1 ? 0 : 1)); if ($n === 1) { if ($tid) $p->prepare('UPDATE actividades SET fecha=? WHERE id=?')->execute([$mas(0), $tid]); crm_anotar($uid, 'guía: luego', $clave); }
                $msg = $n === 1 ? 'Te lo vuelvo a poner al final de la lista de hoy, para probar a otra hora.' : 'Te lo pongo mañana.'; }
            break;
        case 'no_interesa':
            $cerrarTarea(); $anota('No le interesa' . ($nota ? ': ' . $nota : '') . '.');
            if ($tipo !== 'cruce') { $etapa('perdido'); $prog('', ''); if ($cid) $p->prepare('UPDATE contactos SET proxima_fecha=NULL WHERE id=?')->execute([$cid]); $msg = 'Pasado a «perdido». Siguiente.'; }
            else $msg = 'Anotado: no le ofrezco más esa vivienda.';
            break;
    }
    crm_anotar($uid, 'guía: ' . $res, $clave);
    return $msg;
}
