<?php
/* Web Redacta — controlador frontal. Todas las direcciones del sitio pasan por aquí. */
declare(strict_types=1);

define('WR_RAIZ', __DIR__);

if (PHP_VERSION_ID < 80100) {
    http_response_code(500);
    exit('Web Redacta necesita PHP 8.1 o superior. Versión actual: ' . PHP_VERSION);
}

/* La caché responde antes de cargar el sistema y sin tocar la base de datos */
require WR_RAIZ . '/app/nucleo/cache.php';
Cache::servir();

require WR_RAIZ . '/app/arranque.php';
ejecutar_aplicacion();
