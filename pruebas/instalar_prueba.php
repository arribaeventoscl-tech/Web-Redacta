<?php
/*
 * Solo para desarrollo: ejecuta el instalador desde la consola.
 * Variables de entorno: WR_BD_SERVIDOR, WR_BD_NOMBRE, WR_BD_USUARIO, WR_BD_CLAVE.
 * La cuenta de prueba queda en almacen/prueba_credenciales.php (fuera de Git).
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
define('WR_RAIZ', dirname(__DIR__));
$_SERVER += ['HTTP_HOST' => 'localhost:8765', 'WR_REESCRITURA' => '1', 'REQUEST_URI' => '/web-redacta/'];
$_SERVER['SCRIPT_NAME'] = '/web-redacta/index.php';
$_SERVER['REQUEST_METHOD'] = 'POST';

require WR_RAIZ . '/app/nucleo/cache.php';
require WR_RAIZ . '/app/arranque.php';
require WR_RAIZ . '/app/instalador/instalar.php';

$clave = 'Prueba-' . bin2hex(random_bytes(8));
ob_start();
$_POST = [
    'csrf' => token_csrf(), 'codigo' => instalador_codigo(), 'servidor' => getenv('WR_BD_SERVIDOR'), 'puerto' => '3306',
    'nombre' => getenv('WR_BD_NOMBRE'), 'usuario' => getenv('WR_BD_USUARIO'), 'clave' => getenv('WR_BD_CLAVE'), 'prefijo' => 'prueba_', // nunca wr_: «reemplazar» borraría el sitio real si comparten base
    'reemplazar' => '1', 'sitio' => 'Diario de Prueba', 'admin_nombre' => 'Admin Prueba', 'admin_correo' => 'admin@example.com',
    'admin_clave' => $clave, 'panel' => 'gestion-prueba', 'plantilla' => 'diario', 'zona' => 'America/Santiago', 'ejemplo' => '1',
];
file_put_contents(WR_RAIZ . '/almacen/prueba_credenciales.php', "<?php exit; ?>\nadmin@example.com\n$clave\n");
instalador_ejecutar();
$salida = ob_get_clean();
echo trim(preg_replace('/\s+/', ' ', strip_tags(str_replace('<', ' <', $salida)))), PHP_EOL;
