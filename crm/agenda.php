<?php
// Agenda del cliente: elige el día y la hora que mejor le vienen. Sin horario puesto por Dirección, pide su preferencia y le llamamos.
declare(strict_types=1); require __DIR__ . '/_vista.php';
[$x, $c, $i] = vista_proceso(); $resp = isset($c['responsable']) ? (int)$c['responsable'] : null; $H = agenda_huecos($resp); $msg = '';
const DIAS = ['', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo']; const MESES = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
$dia = fn($f) => DIAS[(int)date('N', strtotime($f))] . ' ' . (int)date('j', strtotime($f)) . ' de ' . MESES[(int)date('n', strtotime($f))];
$ok = fn($t, $s) => vista('Visita | Inmobiliaria de Toledo', '', '<section class="cab-zona"><h1>' . h($t) . '</h1><p class="entradilla">' . h($s) . '</p></section>', '/');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (crm_frenar('ag:' . crm_ip(), 10, 3600)) vista_no('Demasiados cambios seguidos. Escríbenos y lo cerramos contigo.'); crm_intento('ag:' . crm_ip()); $p = crm_bd();
    if (preg_match('/^(\d{4}-\d\d-\d\d)T(\d\d:\d\d)$/', (string)($_POST['hueco'] ?? ''), $m)) {
        $p->exec('BEGIN IMMEDIATE'); $libre = in_array($m[2], agenda_huecos($resp)[$m[1]] ?? [], true); // se vuelve a mirar: otro cliente puede haberlo cogido
        if ($libre) proc_cita((int)$x['id'], $m[0], null); $p->exec('COMMIT');
        if ($libre) $ok('¡Visita confirmada!', 'Te esperamos el ' . $dia($m[1]) . ' a las ' . $m[2] . '. Si necesitas cambiarla, abre este mismo enlace y elige otra hora.');
        $msg = 'Esa hora se acaba de ocupar. Elige otra, por favor.'; $H = agenda_huecos($resp);
    } elseif (!$H && preg_match('/^\d{4}-\d\d-\d\d$/', (string)($_POST['dia'] ?? '')) && $_POST['dia'] >= date('Y-m-d')) {
        $fr = ($_POST['franja'] ?? '') === 'tarde' ? 'por la tarde' : 'por la mañana';
        proc_mover((int)$x['id'], $x['tipo'] === 'vendedor' ? 'gestion_venta' : $x['fase'], $x['tipo'] === 'vendedor' ? 'esp_cita' : 'ficha', proc_en('now'));
        $p->prepare("INSERT INTO actividades (creado,contacto_id,inmueble_id,tipo,texto,fecha,hecha) VALUES (?,?,?,'visita',?,?,0)")->execute([crm_ahora(), $x['contacto_id'], $x['inmueble_id'], 'Pide visita el ' . date('d/m/Y', strtotime($_POST['dia'])) . " $fr. Llamar para confirmar la hora.", date('Y-m-d')]);
        $ok('¡Recibido!', 'Nos has pedido visita el ' . $dia($_POST['dia']) . " $fr. Te llamamos para confirmar la hora exacta.");
    } else $msg = 'Elige un día y una hora.';
}
$s = crm_bd()->prepare("SELECT inicio FROM citas WHERE proceso_id=? AND estado='activa' AND inicio>=?"); $s->execute([$x['id'], date('Y-m-d\TH:i')]); $ya = $s->fetchColumn();
$b = '<section class="cab-zona"><h1>Elige el día y la hora de tu visita</h1><p class="entradilla">' . ($x['tipo'] === 'vendedor' ? 'Vemos tu vivienda, sin coste ni compromiso, y actualizamos la valoración.' : 'Visita' . ($i ? ' a ' . h(pub_titulo($i)) . ' (' . h($i['ref']) . ')' : '') . '.') . '</p>' . ($ya ? '<p class="nota"><b>Ya tienes visita el ' . h($dia(substr($ya, 0, 10))) . ' a las ' . substr($ya, 11, 5) . '.</b> Si eliges otra hora, la cambiamos.</p>' : '') . ($msg ? '<p class="form-msg error">' . h($msg) . '</p>' : '');
if ($H) { $b .= '<form method="post">'; foreach ($H as $f => $l) { $b .= '<h2 class="ag-dia">' . h(mb_strtoupper(mb_substr($dia($f), 0, 1)) . mb_substr($dia($f), 1)) . '</h2><div class="chips">'; foreach ($l as $t) $b .= '<button class="chip" name="hueco" value="' . $f . 'T' . $t . '">' . $t . '</button>'; $b .= '</div>'; } $b .= '</form>'; }
else $b .= '<form method="post" class="v-paso"><label>¿Qué día te viene mejor?<input type="date" name="dia" required min="' . date('Y-m-d', strtotime('+1 day')) . '"></label><label>¿Cuándo?<select name="franja"><option value="manana">Por la mañana</option><option value="tarde">Por la tarde</option></select></label><button class="btn">Pedir la visita</button></form>';
vista('Elige tu visita | Inmobiliaria de Toledo', '', $b . '</section>', '/');
