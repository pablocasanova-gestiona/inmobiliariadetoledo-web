<?php
// Funciones comunes de la API de la web. Los datos se guardan FUERA de la carpeta pública.
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function salir(array $datos, int $codigo = 200): void {
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

function carpeta_privada(): string {
    // httpdocs/api/_comun.php -> raíz del dominio (fuera de httpdocs)
    $dir = getenv('INMO_PRIVADO') ?: dirname(__DIR__, 2) . '/privado';
    if (!is_dir($dir)) { @mkdir($dir, 0750, true); }
    return $dir;
}

function ajustes(): array {
    $f = carpeta_privada() . '/ajustes.php';
    $base = ['avisar_a' => 'info@inmobiliariadetoledo.com', 'remitente' => 'web@inmobiliariadetoledo.com', 'crm_webhook' => '', 'crm_clave' => ''];
    if (is_file($f)) { $a = include $f; if (is_array($a)) $base = array_merge($base, $a); }
    return $base;
}

function bd(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $pdo = new PDO('sqlite:' . carpeta_privada() . '/contactos.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('PRAGMA journal_mode=WAL');
    $pdo->exec('CREATE TABLE IF NOT EXISTS contactos (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        creado TEXT NOT NULL,
        tipo TEXT NOT NULL,          -- valoracion | aviso | contacto
        nombre TEXT, apellidos TEXT, telefono TEXT, email TEXT,
        zona TEXT, direccion TEXT, ref_catastral TEXT,
        valor INTEGER, datos TEXT NOT NULL,
        ip TEXT, enviado_crm INTEGER DEFAULT 0)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS limites (ip TEXT, momento INTEGER)');
    return $pdo;
}

function entrada(): array {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') salir(['ok' => false, 'error' => 'metodo'], 405);
    $raw = file_get_contents('php://input', false, null, 0, 20000);
    $j = json_decode($raw ?: '', true);
    if (!is_array($j)) salir(['ok' => false, 'error' => 'datos'], 400);
    return $j;
}

function limpiar($v, int $max = 200): string {
    return mb_substr(trim(strip_tags((string)($v ?? ''))), 0, $max);
}

function telefono_valido(string $t): bool {
    return strlen(preg_replace('/\D/', '', $t)) >= 9;
}

function ip(): string { return $_SERVER['REMOTE_ADDR'] ?? ''; }

// Máximo 8 envíos por IP cada 10 minutos (frena el spam sin molestar a nadie).
function limitar(): void {
    $p = bd(); $ahora = time();
    $p->prepare('DELETE FROM limites WHERE momento < ?')->execute([$ahora - 600]);
    $s = $p->prepare('SELECT COUNT(*) FROM limites WHERE ip = ?'); $s->execute([ip()]);
    if ((int)$s->fetchColumn() >= 8) salir(['ok' => false, 'error' => 'demasiados'], 429);
    $p->prepare('INSERT INTO limites VALUES (?, ?)')->execute([ip(), $ahora]);
}

function guardar(string $tipo, array $c, array $datos, $valor = null): int {
    $valor = $valor === null ? null : (int)$valor;
    $p = bd();
    $s = $p->prepare('INSERT INTO contactos (creado,tipo,nombre,apellidos,telefono,email,zona,direccion,ref_catastral,valor,datos,ip) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
    $s->execute([date('c'), $tipo, $c['nombre'] ?? '', $c['apellidos'] ?? '', $c['telefono'] ?? '', $c['email'] ?? '',
        $c['zona'] ?? '', $c['direccion'] ?? '', $c['rc'] ?? '', $valor, json_encode($datos, JSON_UNESCAPED_UNICODE), ip()]);
    $id = (int)$p->lastInsertId();
    avisar($tipo, $c, $datos, $valor, $id);
    return $id;
}

// Aviso inmediato por correo y, cuando exista, al CRM.
function avisar(string $tipo, array $c, array $datos, ?int $valor, int $id): void {
  try {
    $a = ajustes();
    $titulos = ['valoracion' => 'Nueva VALORACIÓN (vendedor)', 'aviso' => 'Nuevo COMPRADOR/INQUILINO buscando', 'contacto' => 'Nuevo contacto web'];
    $asunto = ($titulos[$tipo] ?? 'Nuevo contacto') . ' · ' . ($c['nombre'] ?? '') . ' ' . ($c['apellidos'] ?? '') . ' · ' . ($c['telefono'] ?? '');
    $cuerpo = "Ficha #$id\n\n";
    foreach (['nombre','apellidos','telefono','email','zona','direccion','rc'] as $k) if (!empty($c[$k])) $cuerpo .= ucfirst($k) . ': ' . $c[$k] . "\n";
    if ($valor) $cuerpo .= 'Valor estimado: ' . number_format($valor, 0, ',', '.') . " €\n";
    $cuerpo .= "\nTodo lo que ha rellenado:\n" . json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    $cab = "From: Web Inmobiliaria de Toledo <{$a['remitente']}>\r\nContent-Type: text/plain; charset=UTF-8";
    if (!empty($c['email']) && filter_var($c['email'], FILTER_VALIDATE_EMAIL)) $cab .= "\r\nReply-To: {$c['email']}";
    @mail($a['avisar_a'], '=?UTF-8?B?' . base64_encode($asunto) . '?=', $cuerpo, $cab);

    if (!empty($a['crm_webhook'])) {
        $ch = curl_init($a['crm_webhook']);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $a['crm_clave']],
            CURLOPT_POSTFIELDS => json_encode(['id' => $id, 'tipo' => $tipo, 'contacto' => $c, 'valor' => $valor, 'datos' => $datos], JSON_UNESCAPED_UNICODE)]);
        $ok = curl_exec($ch) !== false && curl_getinfo($ch, CURLINFO_HTTP_CODE) < 300;
        curl_close($ch);
        if ($ok) bd()->prepare('UPDATE contactos SET enviado_crm = 1 WHERE id = ?')->execute([$id]);
    }
  } catch (Throwable $e) { error_log('aviso fallido: ' . $e->getMessage()); } // el contacto ya está guardado
}
