<?php
declare(strict_types=1);
// La entrada es /area-privada/. Quien venga por la dirección antigua /crm/ pasa a la nueva.
if (str_starts_with((string)($_SERVER['REQUEST_URI'] ?? ''), '/crm')) { header('Cache-Control: no-store'); header('Location: /area-privada/', true, 302); exit; }
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self'; script-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
$v = (string)@filemtime(__DIR__ . '/app.js') . @filemtime(__DIR__ . '/app.css') . @filemtime(__DIR__ . '/marketing.js') . @filemtime(__DIR__ . '/documentos.js');
?><!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#C60B12">
<title>Área privada · Inmobiliaria de Toledo</title>
<link rel="icon" href="/assets/img/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="/crm/app.css?v=<?= htmlspecialchars($v) ?>">
</head>
<body>
<header class="cab"><img src="/assets/img/logo.png" alt="Inmobiliaria de Toledo" class="cab-logo"><span class="cab-t">Área privada</span><span id="yo" class="cab-yo"></span></header>
<main id="app" aria-live="polite"><p class="cargando">Cargando…</p></main>
<nav id="menu" class="menu" hidden>
  <a href="#panel" data-v="panel">Tu día</a>
  <a href="#captacion" data-v="captacion">Captación</a>
  <a href="#compradores" data-v="compradores">Compradores</a>
  <a href="#agenda" data-v="agenda">Agenda</a>
  <a href="#contactos" data-v="contactos">Contactos</a>
  <a href="#inmuebles" data-v="inmuebles">Inmuebles</a>
  <a href="#tareas" data-v="tareas">Tareas</a>
  <a href="#mercado" data-v="mercado">Mercado</a>
  <a href="#marketing" data-v="marketing" data-p="marketing">Marketing</a>
  <a href="#facturacion" data-v="facturacion" data-p="facturacion">Facturación</a>
  <a href="#equipo" data-v="equipo">Equipo</a>
</nav>
<div id="aviso" class="aviso" role="status" hidden></div>
<script src="/crm/marketing.js?v=<?= htmlspecialchars($v) ?>"></script>
<script src="/crm/documentos.js?v=<?= htmlspecialchars($v) ?>"></script>
<script src="/crm/app.js?v=<?= htmlspecialchars($v) ?>"></script>
</body>
</html>
