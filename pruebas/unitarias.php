<?php
/* Pruebas que no necesitan base de datos:  php pruebas/unitarias.php */
if (PHP_SAPI !== 'cli') {
    exit;
}
define('WR_RAIZ', dirname(__DIR__));
$_SERVER['SCRIPT_NAME'] = '/sitio/index.php';
$_SERVER['REQUEST_URI'] = '/sitio/categoria/deportes?pagina=2';
require WR_RAIZ . '/app/nucleo/util.php';
require WR_RAIZ . '/app/nucleo/sanitizador.php';

$fallas = 0;
function comprobar(string $nombre, bool $ok): void
{
    global $fallas;
    echo ($ok ? 'OK    ' : 'FALLA ') . $nombre . PHP_EOL;
    $fallas += $ok ? 0 : 1;
}

$sucio = '<h1>T</h1><p onclick="x()" class="MsoNormal centrado" style="color: red; background: url(x)">a<script>b</script></p>'
    . '<a href=" jaVaScript:alert(1)">m</a><a href="https://ok.cl" target="_blank">n</a><iframe src="https://malo.com/x"></iframe>'
    . '<iframe src="https://www.youtube-nocookie.com/embed/abc"></iframe><img src="data:text/html,x"><img src="{medios}/a.webp"><!-- c --><o:p>ñandú</o:p>';
$limpio = Sanitizador::limpiar($sucio);
comprobar('quita scripts y eventos', !str_contains($limpio, 'script') && !str_contains($limpio, 'onclick'));
comprobar('quita direcciones peligrosas', !str_contains(strtolower($limpio), 'javascript:') && !str_contains($limpio, 'data:'));
comprobar('solo marcos permitidos', !str_contains($limpio, 'malo.com') && str_contains($limpio, 'youtube-nocookie'));
comprobar('h1 pasa a h2', str_contains($limpio, '<h2>T</h2>'));
comprobar('limpia clases de Word y estilos con url', str_contains($limpio, 'class="centrado"') && str_contains($limpio, 'style="color: red"'));
comprobar('conserva texto, tildes y marca de medios', str_contains(html_entity_decode($limpio), 'ñandú') && str_contains($limpio, '{medios}/a.webp'));
comprobar('enlace nuevo con noopener', str_contains($limpio, 'rel="noopener"'));

comprobar('fecha dd/mm/aaaa hh:mm', fecha('2026-03-05 09:07:00') === '05/03/2026 09:07');
comprobar('lee fecha chilena', leer_fecha('5/3/2026 9:07') === '2026-03-05 09:07:00');
comprobar('rechaza fecha imposible', leer_fecha('31/02/2026') === null);
comprobar('miles con punto y signo peso', numero(1234567) === '1.234.567' && dinero(25000) === '$25.000');
comprobar('slug con tildes', slug('¡Ñandúes en la Región!') === 'nandues-en-la-region');
comprobar('ruta dentro de subcarpeta', ruta_base() === '/sitio' && ruta_actual() === 'categoria/deportes');
comprobar('url sin reescritura', url('noticia/a') === '/sitio/index.php?ruta=noticia/a');
$_SERVER['WR_REESCRITURA'] = '1';
comprobar('url limpia', url('noticia/a') === '/sitio/noticia/a');

echo $fallas ? "$fallas prueba(s) fallaron" . PHP_EOL : 'Todo correcto' . PHP_EOL;
exit($fallas ? 1 : 0);
