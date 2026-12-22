<?php
// Mensaje de contacto o petición de visita de un inmueble.
declare(strict_types=1);
require __DIR__ . '/_comun.php';
$in = entrada();
$c = ['nombre' => limpiar($in['nombre'] ?? '', 80), 'telefono' => limpiar($in['telefono'] ?? '', 30),
      'email' => filter_var($in['email'] ?? '', FILTER_VALIDATE_EMAIL) ?: '', 'zona' => ''];
if ($c['nombre'] === '' || !telefono_valido($c['telefono'])) salir(['ok' => false, 'error' => 'contacto'], 422);
if (empty($in['rgpd'])) salir(['ok' => false, 'error' => 'rgpd'], 422);
limitar();
guardar('contacto', $c, ['ref' => limpiar($in['ref'] ?? '', 40), 'mensaje' => limpiar($in['mensaje'] ?? '', 2000), 'comercial' => !empty($in['comercial']), 'pagina' => limpiar($in['pagina'] ?? '')]);
salir(['ok' => true]);
