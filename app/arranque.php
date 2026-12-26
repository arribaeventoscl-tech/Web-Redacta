<?php
/* Carga el núcleo y decide quién atiende la petición: instalador, panel o sitio. */
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', WR_RAIZ . '/almacen/errores.log.php');
mb_internal_encoding('UTF-8');

require WR_RAIZ . '/app/nucleo/util.php';
require WR_RAIZ . '/app/nucleo/config.php';
require WR_RAIZ . '/app/nucleo/bd.php';
require WR_RAIZ . '/app/nucleo/seguridad.php';
require WR_RAIZ . '/app/nucleo/sanitizador.php';
require WR_RAIZ . '/app/modulos/contenido.php';
require WR_RAIZ . '/app/modulos/medios.php';

date_default_timezone_set(Config::zona());

set_exception_handler(function (Throwable $e): void {
    error_log((string) $e);
    if (!headers_sent()) {
        http_response_code(500);
    }
    $detalle = Config::obtener('depurar') ? '<pre>' . e((string) $e) . '</pre>' : '';
    echo pagina_simple('Algo salió mal', '<p>No pudimos completar la operación. Intenta nuevamente en unos minutos.</p>' . $detalle);
});

function ejecutar_aplicacion(): void
{
    $ruta = ruta_actual();

    if (!Config::instalado()) {
        require WR_RAIZ . '/app/instalador/instalar.php';
        instalador_ejecutar();
        return;
    }

    $panel = Config::obtener('panel', 'panel');
    if ($ruta === $panel || str_starts_with($ruta, $panel . '/')) {
        require WR_RAIZ . '/app/panel/panel.php';
        panel_ejecutar(trim(substr($ruta, strlen($panel)), '/'));
        return;
    }

    try {
        BD::conectar();
    } catch (PDOException $e) {
        error_log('BD: ' . $e->getMessage());
        http_response_code(503);
        header('Retry-After: 300');
        echo pagina_simple('Volvemos enseguida', '<p>El sitio está en mantenimiento. Intenta nuevamente en unos minutos.</p>');
        return;
    }

    require WR_RAIZ . '/app/sitio.php';
    sitio_ejecutar($ruta);
}

/* Página mínima para mensajes que no pueden depender de la base de datos */
function pagina_simple(string $titulo, string $cuerpo): string
{
    return '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex"><title>' . e($titulo) . '</title><link rel="stylesheet" href="' . e(recurso('recursos/simple.css')) . '"></head>'
        . '<body><main class="caja"><h1>' . e($titulo) . '</h1>' . $cuerpo . '</main></body></html>';
}
