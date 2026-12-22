<?php
// Descarga de documentos y fotos internas del CRM (solo con sesión y si esa persona puede ver el inmueble).
declare(strict_types=1); require __DIR__ . '/_vista.php'; vista_bd(); $u = crm_usuario(); if (!$u || !crm_es_https()) { http_response_code(403); exit('Entra en el CRM'); }
if (isset($_GET['foto'])) { $i = proc_inm((int)($_GET['inm'] ?? 0)); if (!ve_fila($u, $i)) { http_response_code(403); exit; } header('X-Robots-Tag: noindex'); $l = pub_fotos((int)$i['id']); $f = $l[(int)$_GET['foto'] - 1] ?? null; if (!$f) { http_response_code(404); exit; } header('Content-Type: image/jpeg'); header('Cache-Control: no-store'); readfile($f); exit; }
$s = crm_bd()->prepare('SELECT * FROM documentos WHERE id=?'); $s->execute([(int)($_GET['id'] ?? 0)]); $d = $s->fetch(); if (!$d || !ve_fila($u, proc_inm((int)$d['inmueble_id']))) { http_response_code(404); exit('No existe'); }
$f = pub_dir((int)$d['inmueble_id'], 'documentos') . '/' . $d['fichero']; if (!is_file($f)) { http_response_code(404); exit('No existe'); }
crm_anotar((int)$u['id'], 'documento abierto', $d['nombre']); header('Content-Type: ' . (str_ends_with($f, '.pdf') ? 'application/pdf' : 'image/jpeg')); header('X-Content-Type-Options: nosniff'); header('Cache-Control: no-store'); header('Content-Disposition: inline; filename="' . preg_replace('/[^\w. -]/', '_', $d['nombre']) . '"'); readfile($f);
