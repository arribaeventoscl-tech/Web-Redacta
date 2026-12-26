<?php
/*
 * Solo para desarrollo: imita las reglas de .htaccess con el servidor de PHP,
 * sirviendo el sitio dentro de la subcarpeta /web-redacta.
 *   php -S localhost:8765 pruebas/enrutador.php
 */
$raiz = dirname(__DIR__);
$prefijo = '/web-redacta';
$ruta = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

if (!str_starts_with($ruta, $prefijo . '/')) {
    header('Location: ' . $prefijo . '/');
    exit;
}
$relativa = substr($ruta, strlen($prefijo) + 1);

if (preg_match('~^(app|config|almacen|pruebas|\.git)(/|$)|\.\.~', $relativa)) {
    http_response_code(403);
    exit('Prohibido');
}

$_SERVER['WR_REESCRITURA'] = '1';
if (preg_match('~^rescate(\.php)?/?$~', $relativa)) {
    $_SERVER['SCRIPT_NAME'] = "$prefijo/rescate.php";
    require "$raiz/rescate.php";
    return;
}

$archivo = "$raiz/$relativa";
if ($relativa !== '' && is_file($archivo) && !preg_match('~\.(php|sql|md|log)$~i', $relativa)) {
    $tipos = ['css' => 'text/css', 'js' => 'text/javascript', 'svg' => 'image/svg+xml', 'webp' => 'image/webp', 'jpg' => 'image/jpeg',
        'png' => 'image/png', 'gif' => 'image/gif', 'mp4' => 'video/mp4', 'webm' => 'video/webm', 'pdf' => 'application/pdf'];
    header('Content-Type: ' . ($tipos[strtolower(pathinfo($archivo, PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
    header('Content-Length: ' . filesize($archivo));
    readfile($archivo);
    return;
}

$_SERVER['SCRIPT_NAME'] = "$prefijo/index.php";
require "$raiz/index.php";
