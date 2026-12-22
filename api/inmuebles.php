<?php
// Inmuebles publicados en la web desde el CRM (los lee el buscador). ?mapa=1 → mapa del sitio para Google.
declare(strict_types=1); require __DIR__ . '/../crm/_vista.php';
$p = vista_bd(); $l = $p->query("SELECT i.*, x.desde publicado_desde FROM inmuebles i JOIN publicaciones x ON x.inmueble_id=i.id AND x.portal='web' WHERE i.estado IN ('en_venta','en_alquiler','reservado') ORDER BY x.desde DESC")->fetchAll();
if (isset($_GET['mapa'])) { header('Content-Type: application/xml; charset=utf-8'); echo '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'; foreach ($l as $i) echo '<url><loc>' . h(proc_web() . "/inmueble/{$i['ref']}/") . '</loc><lastmod>' . substr($i['actualizado'], 0, 10) . '</lastmod></url>'; echo '</urlset>'; exit; }
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: public, max-age=60'); echo json_encode(array_map('pub_json', $l), JSON_UNESCAPED_UNICODE);
