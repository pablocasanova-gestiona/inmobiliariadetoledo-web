<?php
// Comprador o inquilino que pide aviso de inmuebles en una zona (captación de demanda).
declare(strict_types=1);
require __DIR__ . '/_comun.php';
$in = entrada();
$c = ['nombre' => limpiar($in['nombre'] ?? '', 80), 'telefono' => limpiar($in['telefono'] ?? '', 30),
      'email' => filter_var($in['email'] ?? '', FILTER_VALIDATE_EMAIL) ?: '', 'zona' => limpiar($in['zona'] ?? '', 80)];
if ($c['nombre'] === '' || !telefono_valido($c['telefono'])) salir(['ok' => false, 'error' => 'contacto'], 422);
if (empty($in['rgpd'])) salir(['ok' => false, 'error' => 'rgpd'], 422);
limitar();
guardar('aviso', $c, ['operacion' => limpiar($in['operacion'] ?? '', 20), 'presupuesto' => limpiar($in['presupuesto'] ?? '', 20), 'pagina' => limpiar($in['pagina'] ?? '')]);
salir(['ok' => true]);
