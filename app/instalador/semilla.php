<?php
/* Contenido inicial del sitio. */
declare(strict_types=1);

/* Dibuja una imagen de ejemplo con degradado y la incorpora a la biblioteca */
function semilla_imagen(int $usuario, string $nombre, array $desde, array $hasta, int $ancho = 1600, int $alto = 900): ?int
{
    if (!extension_loaded('gd')) {
        return null;
    }
    $imagen = imagecreatetruecolor($ancho, $alto);
    for ($y = 0; $y < $alto; $y++) {
        $t = $y / $alto;
        $color = imagecolorallocate($imagen, (int) ($desde[0] + ($hasta[0] - $desde[0]) * $t), (int) ($desde[1] + ($hasta[1] - $desde[1]) * $t), (int) ($desde[2] + ($hasta[2] - $desde[2]) * $t));
        imageline($imagen, 0, $y, $ancho, $y, $color);
    }
    imagealphablending($imagen, true);
    $velo = imagecolorallocatealpha($imagen, 255, 255, 255, 105);
    imagefilledellipse($imagen, (int) ($ancho * .78), (int) ($alto * .25), (int) ($alto * .9), (int) ($alto * .9), $velo);
    imagefilledellipse($imagen, (int) ($ancho * .15), (int) ($alto * .9), (int) ($alto * .7), (int) ($alto * .7), $velo);
    $temporal = WR_RAIZ . '/almacen/semilla.png';
    imagepng($imagen, $temporal);
    try {
        return (int) Medios::incorporar($temporal, "$nombre.png", $usuario, $nombre)['id'];
    } catch (RuntimeException $e) {
        error_log($e->getMessage());
        return null;
    } finally {
        @unlink($temporal);
    }
}

function sembrar(int $admin, bool $ejemplos): void
{
    $menu = BD::insertar('menus', ['nombre' => 'Menú principal']);
    BD::insertar('menu_elementos', ['menu_id' => $menu, 'tipo' => 'inicio', 'orden' => 0]);
    BD::insertar('listas', ['nombre' => 'Boletín de noticias', 'descripcion' => 'Resumen periódico de las noticias del sitio.']);

    $bloques = [['cabecera', 'menu', '', ['menu' => $menu]]];
    $orden = 1;

    if ($ejemplos) {
        $categorias = [];
        foreach (['Actualidad' => null, 'Deportes' => null, 'Cultura' => null, 'Economía' => null, 'Comuna' => 'Actualidad'] as $nombre => $padre) {
            $categorias[$nombre] = BD::insertar('categorias', ['nombre' => $nombre, 'slug' => slug($nombre), 'padre_id' => $padre ? $categorias[$padre] : null, 'orden' => count($categorias)]);
        }
        foreach (['Actualidad', 'Deportes', 'Cultura', 'Economía'] as $nombre) {
            BD::insertar('menu_elementos', ['menu_id' => $menu, 'tipo' => 'categoria', 'referencia_id' => $categorias[$nombre], 'orden' => $orden++]);
        }
        BD::insertar('menu_elementos', ['menu_id' => $menu, 'tipo' => 'categoria', 'referencia_id' => $categorias['Comuna'], 'nivel' => 1, 'orden' => 1]);

        $noticias = [
            ['Bienvenidos a nuestro nuevo sitio de noticias', 'Comuna', 'Estrenamos un portal pensado para informar rápido y claro desde cualquier dispositivo.', [30, 64, 175], [14, 165, 233]],
            ['El equipo local avanza a la final del campeonato', 'Deportes', 'Con un gol en los últimos minutos, el plantel aseguró su paso a la definición del torneo.', [6, 95, 70], [52, 211, 153]],
            ['Festival de verano anuncia su programación', 'Cultura', 'Música, teatro y ferias de artesanía se tomarán la plaza durante tres jornadas.', [109, 40, 217], [236, 72, 153]],
            ['Pymes de la zona registran aumento de ventas', 'Economía', 'Los comerciantes destacan el impacto de las ferias y del turismo de temporada.', [154, 52, 18], [251, 191, 36]],
            ['Comienzan las obras de mejoramiento del centro', 'Actualidad', 'Los trabajos contemplan nuevas veredas, iluminación y áreas verdes.', [30, 41, 59], [100, 116, 139]],
            ['Abren inscripciones para talleres gratuitos', 'Cultura', 'Los cupos son limitados y están dirigidos a jóvenes y adultos mayores.', [157, 23, 77], [251, 113, 133]],
        ];
        foreach ($noticias as $i => [$titulo, $categoria, $bajada, $desde, $hasta]) {
            $momento = date('Y-m-d H:i:s', time() - $i * 3600 * 5 - 60);
            $id = BD::insertar('publicaciones', [
                'titulo' => $titulo, 'slug' => slug($titulo), 'bajada' => $bajada, 'estado' => 'publicada', 'autor_id' => $admin,
                'contenido' => "<p>$bajada</p><p>Este es un texto de ejemplo. Edítalo o elimínalo desde el panel de administración, en la sección <strong>Publicaciones</strong>.</p><h2>Cómo publicar</h2><ul><li>Escribe el título y la bajada.</li><li>Redacta como en Word e inserta imágenes o videos donde quieras.</li><li>Elige las categorías y presiona <em>Publicar</em>.</li></ul>",
                'imagen_id' => semilla_imagen($admin, "Imagen de ejemplo " . ($i + 1), $desde, $hasta), 'destacada' => $i === 0 ? 1 : 0,
                'fecha_publicacion' => $momento, 'creado' => $momento, 'actualizado' => $momento,
            ]);
            BD::insertar('publicacion_categoria', ['publicacion_id' => $id, 'categoria_id' => $categorias[$categoria]]);
        }

        foreach (['Quiénes somos' => '<p>Somos un medio de comunicación local. Reemplaza este texto con la presentación de tu organización.</p>',
                  'Contacto' => '<p>Escríbenos a <strong>contacto@tudominio.cl</strong> o visítanos en nuestra oficina.</p>'] as $titulo => $contenido) {
            $id = BD::insertar('publicaciones', ['tipo' => 'pagina', 'titulo' => $titulo, 'slug' => slug($titulo), 'contenido' => $contenido, 'estado' => 'publicada',
                'autor_id' => $admin, 'fecha_publicacion' => ahora(), 'creado' => ahora(), 'actualizado' => ahora()]);
            BD::insertar('menu_elementos', ['menu_id' => $menu, 'tipo' => 'pagina', 'referencia_id' => $id, 'orden' => $orden++]);
        }

        $cliente = BD::insertar('clientes', ['nombre' => 'Cliente de ejemplo', 'creado' => ahora()]);
        $banner = BD::insertar('banners', ['cliente_id' => $cliente, 'nombre' => 'Banner de ejemplo', 'html' => '',
            'medio_id' => semilla_imagen($admin, 'Anuncie aquí', [15, 23, 42], [79, 70, 229], 600, 500), 'creado' => ahora()]);
        $bloques[] = ['lateral', 'publicidad', 'Publicidad', ['banners' => [$banner], 'cantidad' => 1]];
    }

    array_push($bloques,
        ['lateral', 'mas_leidas', 'Lo más leído', ['cantidad' => 5]],
        ['lateral', 'categorias', 'Secciones', []],
        ['lateral', 'suscripcion', 'Suscríbete', ['lista' => 'Boletín de noticias']],
        ['pie', 'menu', 'Navegación', ['menu' => $menu]],
        ['pie', 'buscador', 'Buscar', []]
    );
    foreach ($bloques as $i => [$zona, $tipo, $titulo, $config]) {
        BD::insertar('bloques', ['zona' => $zona, 'tipo' => $tipo, 'titulo' => $titulo, 'config' => json_encode($config), 'orden' => $i]);
    }
}
