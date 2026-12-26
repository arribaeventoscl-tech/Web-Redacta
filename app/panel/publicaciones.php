<?php
/* Noticias y páginas: listado y editor. */
declare(strict_types=1);

function panel_publicaciones(array $partes): void
{
    $accion = $partes[0] ?? '';
    if ($accion === 'nueva' || ctype_digit($accion)) {
        publicaciones_editor((int) $accion);
        return;
    }
    if (es_post() && post('accion') === 'eliminar') {
        $p = publicacion_propia((int) post('id'));
        BD::eliminar('publicaciones', (int) $p['id']);
        BD::ejecutar('DELETE FROM {publicacion_categoria} WHERE publicacion_id = ?', [$p['id']]);
        BD::ejecutar("DELETE FROM {menu_elementos} WHERE tipo IN ('pagina', 'publicacion') AND referencia_id = ?", [$p['id']]);
        Cache::limpiar();
        registrar_actividad('Publicación eliminada', $p['titulo']);
        volver('publicaciones', 'Publicación eliminada.');
    }

    $filtros = ['q' => get('q'), 'tipo' => get('tipo'), 'estado' => get('estado')];
    $donde = ['1 = 1'];
    $parametros = [];
    if (!es_administrador()) {
        $donde[] = 'p.autor_id = ?';
        $parametros[] = usuario_actual()['id'];
    }
    foreach (['tipo', 'estado'] as $campo) {
        if ($filtros[$campo] !== '') {
            $donde[] = "p.$campo = ?";
            $parametros[] = $filtros[$campo];
        }
    }
    if ($filtros['q'] !== '') {
        $donde[] = 'p.titulo LIKE ?';
        $parametros[] = '%' . addcslashes($filtros['q'], '%_\\') . '%';
    }
    $donde = implode(' AND ', $donde);
    $pagina = max(1, (int) get('p', '1'));
    $total = (int) BD::valor("SELECT COUNT(*) FROM {publicaciones} p WHERE $donde", $parametros);
    $filas = BD::filas("SELECT p.*, u.nombre AS autor FROM {publicaciones} p LEFT JOIN {usuarios} u ON u.id = p.autor_id WHERE $donde ORDER BY p.actualizado DESC LIMIT 20 OFFSET ?",
        [...$parametros, ($pagina - 1) * 20]);

    $html = '<section class="tarjeta"><form class="filtros" method="get" action="' . e(purl('publicaciones')) . '">'
        . (url_limpias() ? '' : '<input type="hidden" name="ruta" value="' . e(Config::obtener('panel') . '/publicaciones') . '">')
        . '<input class="control buscador" name="q" placeholder="Buscar por título" value="' . e($filtros['q']) . '">'
        . '<select class="control" name="tipo">' . opciones_select(['' => 'Todo tipo', 'noticia' => 'Noticias', 'pagina' => 'Páginas'], $filtros['tipo']) . '</select>'
        . '<select class="control" name="estado">' . opciones_select(['' => 'Todo estado', 'publicada' => 'Publicadas', 'borrador' => 'Borradores'], $filtros['estado']) . '</select>'
        . '<button class="btn btn-blanco">' . icono('buscar') . 'Buscar</button></form>'
        . '<div class="tabla-contenedor"><table class="tabla"><thead><tr><th class="fija">Título</th><th>Tipo</th><th>Estado</th><th>Fecha</th><th>Autor</th><th class="num">Lecturas</th><th></th></tr></thead><tbody>';
    foreach ($filas as $f) {
        [$estado, $color] = $f['estado'] === 'borrador' ? ['Borrador', 'e-naranja'] : ($f['fecha_publicacion'] > ahora() ? ['Programada', 'e-indigo'] : ['Publicada', 'e-verde']);
        $html .= '<tr><td class="fija"><a href="' . e(purl('publicaciones/' . $f['id'])) . '">' . e($f['titulo']) . '</a>' . ($f['destacada'] ? ' ★' : '') . '</td>'
            . '<td>' . ($f['tipo'] === 'pagina' ? 'Página' : 'Noticia') . '</td><td><span class="etiqueta ' . $color . '">' . $estado . '</span></td>'
            . '<td>' . fecha($f['fecha_publicacion']) . '</td><td>' . e($f['autor']) . '</td><td class="num">' . numero($f['lecturas']) . '</td>'
            . '<td class="celda-acciones"><a class="btn-icono" href="' . e(purl('publicaciones/' . $f['id'])) . '" title="Editar">' . icono('editar') . '</a>'
            . '<form method="post" class="en-linea">' . campo_csrf() . '<input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="' . (int) $f['id'] . '">'
            . '<button class="btn-icono" title="Eliminar" data-confirmar="borrar">' . icono('borrar') . '</button></form></td></tr>';
    }
    $html .= '</tbody></table></div>' . ($filas ? '' : '<div class="vacio"><strong>Sin publicaciones</strong></div>') . paginacion('publicaciones', $filtros, $pagina, $total, 20) . '</section>';

    panel_vista('Publicaciones', $html, 'publicaciones', [
        'acciones' => '<a class="btn" href="' . e(purl('publicaciones/nueva')) . '">' . icono('mas') . 'Nueva</a>',
    ]);
}

/* Los publicadores solo pueden tocar lo suyo */
function publicacion_propia(int $id): array
{
    $p = BD::fila('SELECT * FROM {publicaciones} WHERE id = ?', [$id]);
    if (!$p || (!es_administrador() && (int) $p['autor_id'] !== (int) usuario_actual()['id'])) {
        volver('publicaciones', 'La publicación no existe o no tienes permiso.', 'error');
    }
    return $p;
}

function publicaciones_editor(int $id): void
{
    $p = $id ? publicacion_propia($id) : [
        'id' => 0, 'tipo' => get('tipo') === 'pagina' ? 'pagina' : 'noticia', 'titulo' => '', 'slug' => '', 'bajada' => '', 'contenido' => '',
        'imagen_id' => null, 'estado' => 'borrador', 'fecha_publicacion' => ahora(), 'destacada' => 0, 'etiquetas' => '',
    ];
    $elegidas = $id ? array_map('intval', array_column(BD::filas('SELECT categoria_id FROM {publicacion_categoria} WHERE publicacion_id = ?', [$id]), 'categoria_id')) : [];

    if (es_post()) {
        publicaciones_guardar($p);
    }

    $imagen = $p['imagen_id'] ? BD::fila('SELECT * FROM {medios} WHERE id = ?', [$p['imagen_id']]) : null;
    $categorias = '';
    foreach (Contenido::categorias() as $c) {
        $categorias .= '<label class="opcion-cat" style="padding-left:' . ($c['nivel'] * 18) . 'px"><input type="checkbox" name="categorias[]" value="' . (int) $c['id'] . '"'
            . (in_array((int) $c['id'], $elegidas, true) ? ' checked' : '') . '> ' . e($c['nombre']) . '</label>';
    }
    $banners = es_administrador() ? array_column(BD::filas('SELECT id, nombre FROM {banners} WHERE activo = 1 ORDER BY nombre'), 'nombre', 'id') : [];

    $html = '<form method="post" id="form-publicacion" data-autoguardar="pub-' . (int) $p['id'] . '" data-banners="' . datos_json($banners) . '">' . campo_csrf()
        . '<div class="editor-rejilla"><section class="tarjeta">'
        . '<div class="campo"><label for="titulo">Título</label><input class="control titulo-grande" id="titulo" name="titulo" maxlength="250" required value="' . e($p['titulo']) . '"></div>'
        . '<div class="campo"><label for="bajada">Bajada (resumen)</label><textarea class="control" id="bajada" name="bajada" rows="2" maxlength="500">' . e($p['bajada']) . '</textarea></div>'
        . '<div class="campo"><label>Contenido</label><textarea id="contenido" name="contenido" data-editor>' . e(Contenido::paraMostrar($p['contenido'])) . '</textarea></div>'
        . '</section><div class="editor-lateral">'
        . '<section class="tarjeta"><div class="campo"><label>Tipo</label><select class="control" name="tipo">' . opciones_select(['noticia' => 'Noticia', 'pagina' => 'Página'], $p['tipo']) . '</select></div>'
        . '<div class="campo"><label>Fecha de publicación</label><input class="control" name="fecha" value="' . e(fecha($p['fecha_publicacion'])) . '" pattern="\d{1,2}/\d{1,2}/\d{4}( \d{1,2}:\d{2})?" data-formato="Usa dd/mm/aaaa hh:mm" placeholder="dd/mm/aaaa hh:mm"><span class="ayuda">Una fecha futura la deja programada.</span></div>'
        . '<label class="interruptor"><input type="checkbox" role="switch" name="destacada" value="1"' . ($p['destacada'] ? ' checked' : '') . '>Destacada en portada</label>'
        . '<p class="nota">Estado actual: <strong>' . e($p['estado']) . '</strong></p>'
        . '<button class="btn btn-bloque" name="estado" value="publicada">' . icono('check') . 'Publicar</button>'
        . '<button class="btn btn-blanco btn-bloque" name="estado" value="borrador">' . icono('guardar') . 'Guardar borrador</button>'
        . ($p['id'] ? '<a class="btn btn-suave btn-bloque" href="' . e(url('vista-previa/' . $p['id'])) . '" target="_blank" rel="noopener">' . icono('ojo') . 'Vista previa</a>' : '')
        . '</section>'
        . '<section class="tarjeta"><div class="tarjeta-titulo"><h2>Imagen de portada</h2></div><input type="hidden" name="imagen_id" id="imagen_id" value="' . (int) $p['imagen_id'] . '">'
        . '<div id="vista-portada">' . ($imagen ? '<img src="' . e(Medios::direccion($imagen, 'miniatura')) . '" alt="">' : '') . '</div>'
        . '<div class="fila"><button type="button" class="btn btn-blanco btn-s" data-portada>' . icono('subir') . 'Elegir</button><button type="button" class="btn btn-blanco btn-s" data-quitar-portada>Quitar</button></div></section>'
        . '<section class="tarjeta"><div class="tarjeta-titulo"><h2>Categorías</h2></div><div class="lista-cat">' . ($categorias ?: '<p class="nota">Aún no hay categorías.</p>') . '</div>'
        . '<div class="campo"><label>Etiquetas (separadas por coma)</label><input class="control" name="etiquetas" value="' . e(str_replace(',', ', ', $p['etiquetas'])) . '"></div>'
        . '<div class="campo"><label>Dirección (opcional)</label><input class="control" name="slug" value="' . e($p['slug']) . '" placeholder="se genera del título"></div></section>'
        . '</div></div></form>';

    panel_vista($p['id'] ? 'Editar publicación' : 'Nueva publicación', $html, 'publicaciones', [
        'editor' => true,
        'acciones' => '<a class="btn btn-blanco" href="' . e(purl('publicaciones')) . '">' . icono('volver') . 'Volver</a>',
    ]);
}

function publicaciones_guardar(array $p): never
{
    $titulo = post('titulo');
    $volverA = 'publicaciones/' . ($p['id'] ?: 'nueva');
    if ($titulo === '') {
        volver($volverA, 'El título es obligatorio.', 'error');
    }
    $momento = post('fecha') === '' ? ahora() : leer_fecha(post('fecha'));
    if ($momento === null) {
        volver($volverA, 'La fecha debe tener el formato dd/mm/aaaa hh:mm.', 'error');
    }

    $contenido = publicaciones_imagenes_pegadas((string) ($_POST['contenido'] ?? ''));
    $contenido = Sanitizador::limpiar(Contenido::paraGuardar($contenido));
    $etiquetas = array_unique(array_filter(array_map(fn ($t) => trim(mb_strtolower($t)), explode(',', post('etiquetas')))));
    $tipo = post('tipo') === 'pagina' ? 'pagina' : 'noticia';
    $slug = Contenido::slugLibre('publicaciones', slug(post('slug') ?: $titulo), (int) $p['id']);

    $datos = [
        'tipo' => $tipo, 'titulo' => mb_substr($titulo, 0, 250), 'slug' => $slug,
        'bajada' => mb_substr(post('bajada') ?: resumen($contenido, 200), 0, 500), 'contenido' => $contenido,
        'imagen_id' => (int) post('imagen_id') ?: null, 'estado' => post('estado') === 'publicada' ? 'publicada' : 'borrador',
        'fecha_publicacion' => $momento, 'destacada' => post('destacada') === '1' ? 1 : 0,
        'etiquetas' => mb_substr(implode(',', $etiquetas), 0, 400), 'actualizado' => ahora(),
    ];
    if ($p['id']) {
        $id = (int) $p['id'];
        BD::actualizar('publicaciones', $datos, $id);
    } else {
        $id = BD::insertar('publicaciones', $datos + ['autor_id' => usuario_actual()['id'], 'creado' => ahora()]);
    }
    BD::ejecutar('DELETE FROM {publicacion_categoria} WHERE publicacion_id = ?', [$id]);
    foreach (array_unique(array_map('intval', (array) ($_POST['categorias'] ?? []))) as $categoria) {
        if (isset(Contenido::categorias()[$categoria])) {
            BD::insertar('publicacion_categoria', ['publicacion_id' => $id, 'categoria_id' => $categoria]);
        }
    }
    Cache::limpiar();
    registrar_actividad($datos['estado'] === 'publicada' ? 'Publicación publicada' : 'Borrador guardado', $titulo);
    $mensaje = $datos['estado'] === 'borrador' ? 'Borrador guardado.' : ($momento > ahora() ? 'Programada para el ' . fecha($momento) . '.' : 'Publicada.');
    volver("publicaciones/$id", $mensaje);
}

/* Las imágenes pegadas (por ejemplo desde Word) se convierten en archivos optimizados */
function publicaciones_imagenes_pegadas(string $html): string
{
    return preg_replace_callback('~src="data:image/(?:png|jpe?g|gif|webp);base64,([^"]+)"~i', function (array $m): string {
        $temporal = tempnam(sys_get_temp_dir(), 'wr');
        file_put_contents($temporal, base64_decode($m[1]));
        try {
            $medio = Medios::incorporar($temporal, 'pegada.png', (int) usuario_actual()['id']);
            return 'src="' . e(Medios::url($medio['ruta'])) . '"';
        } catch (RuntimeException $e) {
            avisar('Una imagen pegada no se pudo guardar: ' . $e->getMessage(), 'error');
            return 'src=""';
        } finally {
            @unlink($temporal);
        }
    }, $html) ?? $html;
}
