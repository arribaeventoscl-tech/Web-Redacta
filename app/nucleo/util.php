<?php
/* Funciones de uso general: texto, direcciones, fechas y números. */
declare(strict_types=1);

function e(mixed $texto): string
{
    return htmlspecialchars((string) $texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/* ---------- Direcciones: funcionan en la raíz o en cualquier subcarpeta ---------- */

function ruta_base(): string
{
    static $base = null;
    if ($base === null) {
        $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/.');
    }
    return $base;
}

function url_limpias(): bool
{
    /* La variable la define .htaccess, nginx o el enrutador; IIS usa la suya propia */
    return isset($_SERVER['WR_REESCRITURA']) || isset($_SERVER['REDIRECT_WR_REESCRITURA']) || isset($_SERVER['IIS_WasUrlRewritten']);
}

function ruta_actual(): string
{
    if (isset($_GET['ruta']) && is_string($_GET['ruta'])) {
        return trim($_GET['ruta'], '/');
    }
    $ruta = rawurldecode((string) parse_url('http://x' . ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH));
    $base = ruta_base();
    if ($base !== '' && str_starts_with($ruta, $base)) {
        $ruta = substr($ruta, strlen($base));
    }
    $ruta = trim($ruta, '/');
    return $ruta === 'index.php' ? '' : $ruta;
}

function url(string $ruta = '', array $parametros = []): string
{
    $ruta = ltrim($ruta, '/');
    if (url_limpias() || $ruta === '') {
        $url = ruta_base() . '/' . $ruta;
    } else {
        $url = ruta_base() . '/index.php';
        $parametros = ['ruta' => $ruta] + $parametros;
    }
    if ($parametros) {
        $url .= '?' . str_replace('%2F', '/', http_build_query($parametros));
    }
    return $url;
}

function recurso(string $ruta): string
{
    $archivo = WR_RAIZ . '/' . $ruta;
    $version = is_file($archivo) ? '?v=' . filemtime($archivo) : '';
    return ruta_base() . '/' . $ruta . $version;
}

function origen(): string
{
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $host = preg_replace('/[^a-z0-9.\-:\[\]]/i', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
    return ($https ? 'https://' : 'http://') . $host;
}

function redirigir(string $url, int $codigo = 302): never
{
    header('Location: ' . $url, true, $codigo);
    exit;
}

function responder_json(array $datos, int $codigo = 200): never
{
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* ---------- Entrada ---------- */

function post(string $nombre, string $defecto = ''): string
{
    $valor = $_POST[$nombre] ?? $defecto;
    return is_string($valor) ? trim($valor) : $defecto;
}

function get(string $nombre, string $defecto = ''): string
{
    $valor = $_GET[$nombre] ?? $defecto;
    return is_string($valor) ? trim($valor) : $defecto;
}

function es_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
}

/* ---------- Formato chileno ---------- */

function ahora(): string
{
    return date('Y-m-d H:i:s');
}

/* dd/mm/aaaa hh:mm */
function fecha(?string $valor, bool $hora = true): string
{
    if (!$valor || ($t = strtotime($valor)) === false) {
        return '';
    }
    return date($hora ? 'd/m/Y H:i' : 'd/m/Y', $t);
}

/* Convierte lo escrito como dd/mm/aaaa [hh:mm] al formato de la base de datos */
function leer_fecha(string $texto): ?string
{
    if (!preg_match('~^(\d{1,2})[/\-](\d{1,2})[/\-](\d{4})(?:\s+(\d{1,2}):(\d{2}))?$~', trim($texto), $m)) {
        return null;
    }
    if (!checkdate((int) $m[2], (int) $m[1], (int) $m[3]) || (int) ($m[4] ?? 0) > 23 || (int) ($m[5] ?? 0) > 59) {
        return null;
    }
    return sprintf('%04d-%02d-%02d %02d:%02d:00', $m[3], $m[2], $m[1], $m[4] ?? 0, $m[5] ?? 0);
}

function numero(int|float|string|null $n, int $decimales = 0): string
{
    return number_format((float) $n, $decimales, ',', '.');
}

function dinero(int|float|string|null $n): string
{
    return '$' . numero($n);
}

function peso_archivo(int $bytes): string
{
    if ($bytes >= 1048576) {
        return numero($bytes / 1048576, 1) . ' MB';
    }
    return numero(max(1, $bytes / 1024)) . ' KB';
}

function slug(string $texto, int $largo = 150): string
{
    $texto = strtr(mb_strtolower($texto), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'à' => 'a', 'è' => 'e', 'ç' => 'c']);
    $texto = trim((string) preg_replace('/[^a-z0-9]+/', '-', $texto), '-');
    return trim(substr($texto, 0, $largo), '-') ?: 'sin-titulo';
}

function resumen(string $html, int $largo = 160): string
{
    $html = preg_replace('/\[banner:\d+\]/', '', $html);
    $texto = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    return mb_strlen($texto) > $largo ? rtrim(mb_substr($texto, 0, $largo)) . '…' : $texto;
}
