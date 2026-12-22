<?php
// Ficha del inmueble. /inmueble/IT-00001/ (público, si está publicado en WEB) · /ficha/<enlace del cliente>/ (la que se manda por WhatsApp)
declare(strict_types=1); require __DIR__ . '/_vista.php';
if (isset($_GET['ref'])) {
    vista_bd(); $i = pub_en_web((string)$_GET['ref']); if (!$i) vista_no('Este inmueble ya no está publicado. Mira los que tenemos ahora.');
    if (isset($_GET['foto'])) vista_foto($i, (int)$_GET['foto']);
    $f = '<h2>¿Quieres verlo?</h2><form class="form-aviso" data-api="contacto" novalidate><input type="hidden" name="ref" value="' . h($i['ref']) . '"><label>Nombre<input name="nombre" required></label><label>Teléfono<input name="telefono" required inputmode="tel"></label><label>Email<input name="email" type="email"></label><label>Mensaje<textarea name="mensaje">Quiero más información y visitar este inmueble.</textarea></label><label class="check"><input type="checkbox" name="rgpd" required> Acepto la <a href="/privacidad/">política de privacidad</a>.</label><label class="check"><input type="checkbox" name="comercial" value="1"> Quiero que me aviséis por WhatsApp de otras viviendas que me encajen (opcional).</label><button class="btn" type="submit">Pedir información y visita</button><p class="form-msg" role="status"></p></form>';
    vista(pub_titulo($i) . ' · ' . eur($i['precio']) . ' | Inmobiliaria de Toledo', mb_substr($i['descripcion'], 0, 155), vista_ficha($i, "/inmueble/{$i['ref']}/foto/", $f), "/inmueble/{$i['ref']}/", true);
}
[$x, $c, $i] = vista_proceso(); if (!$i || $x['tipo'] !== 'comprador' || !in_array($i['estado'], ['en_venta', 'en_alquiler', 'reservado'], true)) vista_no('Esta vivienda ya no está disponible. Escríbenos y te enseñamos otras parecidas.');
if (isset($_GET['foto'])) vista_foto($i, (int)$_GET['foto']);
vista(pub_titulo($i) . ' | Inmobiliaria de Toledo', '', vista_ficha($i, "/ficha/{$x['token']}/foto/", '<h2>¿Quieres una visita?</h2><p>Elige la que mejor se adapte a tus necesidades.</p><p><a class="btn btn-grande" href="/agenda/' . $x['token'] . '/">Elegir día y hora</a></p>'), '/');
