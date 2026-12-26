<?php
/* Menús del sitio. */
declare(strict_types=1);

function panel_menus(array $partes): void
{
    if (es_post()) {
        $accion = post('accion');
        $id = (int) post('id');
        if ($accion === 'crear' && post('nombre') !== '') {
            $id = BD::insertar('menus', ['nombre' => mb_substr(post('nombre'), 0, 120)]);
            volver("menus/$id", 'Menú creado. Agrégale elementos.');
        }
        if ($accion === 'eliminar') {
            BD::ejecutar('DELETE FROM {menu_elementos} WHERE menu_id = ?', [$id]);
            BD::eliminar('menus', $id);
            Cache::limpiar();
            volver('menus', 'Menú eliminado.');
        }
        if ($accion === 'guardar' && BD::valor('SELECT 1 FROM {menus} WHERE id = ?', [$id])) {
            if (post('nombre') !== '') {
                BD::actualizar('menus', ['nombre' => mb_substr(post('nombre'), 0, 120)], $id);
            }
            BD::ejecutar('DELETE FROM {menu_elementos} WHERE menu_id = ?', [$id]);
            $nivelAnterior = -1;
            foreach (array_slice((array) json_decode((string) ($_POST['elementos'] ?? '[]'), true), 0, 200) as $orden => $el) {
                $tipo = in_array($el['tipo'] ?? '', ['inicio', 'categoria', 'pagina', 'publicacion', 'enlace'], true) ? $el['tipo'] : 'enlace';
                $nivelAnterior = max(0, min((int) ($el['nivel'] ?? 0), $nivelAnterior + 1, 2));
                BD::insertar('menu_elementos', [
                    'menu_id' => $id, 'tipo' => $tipo, 'referencia_id' => (int) ($el['referencia'] ?? 0) ?: null,
                    'titulo' => mb_substr(trim((string) ($el['titulo'] ?? '')), 0, 150), 'url' => mb_substr(trim((string) ($el['url'] ?? '')), 0, 500),
                    'nueva_pestana' => empty($el['nueva']) ? 0 : 1, 'nivel' => $nivelAnterior, 'orden' => $orden,
                ]);
            }
            Cache::limpiar();
            registrar_actividad('Menú guardado', post('nombre'));
            volver('menus', 'Menú guardado.');
        }
        volver('menus', 'Escribe un nombre para el menú.', 'error');
    }

    $menus = BD::filas('SELECT * FROM {menus} ORDER BY id');
    $id = (int) ($partes[0] ?? 0);
    $actual = array_column($menus, null, 'id')[$id] ?? null;

    $html = '<section class="tarjeta"><div class="tabla-contenedor"><table class="tabla"><thead><tr><th class="fija">Menú</th><th class="num">Elementos</th><th></th></tr></thead><tbody>';
    $totales = array_column(BD::filas('SELECT menu_id, COUNT(*) AS n FROM {menu_elementos} GROUP BY menu_id'), 'n', 'menu_id');
    foreach ($menus as $m) {
        $html .= '<tr><td class="fija">' . e($m['nombre']) . '</td><td class="num">' . numero($totales[$m['id']] ?? 0) . '</td>'
            . '<td class="celda-acciones"><a class="btn-icono" title="Editar" href="' . e(purl('menus/' . $m['id'])) . '">' . icono('editar') . '</a>'
            . '<form method="post" class="en-linea" action="' . e(purl('menus')) . '">' . campo_csrf() . '<input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="' . (int) $m['id'] . '">'
            . '<button class="btn-icono" title="Eliminar" data-confirmar="borrar">' . icono('borrar') . '</button></form></td></tr>';
    }
    $html .= '</tbody></table></div>' . ($menus ? '' : '<div class="vacio"><strong>Sin menús</strong></div>')
        . '<p class="nota">Para mostrar un menú en el sitio, agrégalo como bloque en <a href="' . e(purl('diseno')) . '">Diseño</a>.</p></section>';
    $html .= modal('modal-menu-nuevo', 'Nuevo menú', '<form method="post" action="' . e(purl('menus')) . '" data-validar>' . campo_csrf() . '<input type="hidden" name="accion" value="crear">'
        . '<div class="campo"><label>Nombre del menú</label><input class="control" name="nombre" required></div>' . modal_botones('Crear') . '</form>');

    if ($actual) {
        $elementos = array_map(fn ($el) => [
            'tipo' => $el['tipo'], 'referencia' => (int) $el['referencia_id'], 'titulo' => $el['titulo'], 'url' => $el['url'],
            'nueva' => (bool) $el['nueva_pestana'], 'nivel' => (int) $el['nivel'],
        ], BD::filas('SELECT * FROM {menu_elementos} WHERE menu_id = ? ORDER BY orden', [$id]));
        $categorias = [];
        foreach (Contenido::categorias() as $c) {
            $categorias[] = ['id' => (int) $c['id'], 'nombre' => str_repeat('— ', $c['nivel']) . $c['nombre']];
        }
        $opciones = [
            'categoria' => $categorias,
            'pagina' => BD::filas("SELECT id, titulo AS nombre FROM {publicaciones} WHERE tipo = 'pagina' AND estado = 'publicada' ORDER BY titulo"),
            'publicacion' => BD::filas("SELECT id, titulo AS nombre FROM {publicaciones} WHERE tipo = 'noticia' AND estado = 'publicada' ORDER BY fecha_publicacion DESC LIMIT 100"),
        ];
        $editor = '<form method="post" action="' . e(purl('menus')) . '" data-menu-editor data-elementos="' . datos_json($elementos) . '" data-opciones="' . datos_json($opciones) . '">'
            . campo_csrf() . '<input type="hidden" name="accion" value="guardar"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="elementos">'
            . '<div class="campo"><label>Nombre</label><input class="control" name="nombre" value="' . e($actual['nombre']) . '" required></div>'
            . '<p class="nota">Arrastra para ordenar. Usa → y ← para crear submenús.</p><ul class="ordenable" data-lista></ul>'
            . '<div class="fila agregar"><select class="control" data-nuevo-tipo>' . opciones_select(['categoria' => 'Categoría', 'pagina' => 'Página', 'publicacion' => 'Noticia', 'enlace' => 'Enlace fijo', 'inicio' => 'Portada'], 'categoria') . '</select>'
            . '<button type="button" class="btn btn-blanco" data-agregar>' . icono('mas') . 'Agregar elemento</button></div>'
            . '<div class="barra-guardar"><button class="btn">Guardar menú</button></div></form>'
            . '<form method="post" action="' . e(purl('menus')) . '">' . campo_csrf() . '<input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="' . $id . '">'
            . '<button class="btn btn-blanco btn-s" data-confirmar="borrar">Eliminar este menú</button></form>';
        $html .= modal('modal-menu', 'Editar menú', $editor, purl('menus'), 'dialogo-xl');
    }
    panel_vista('Menús', $html, 'menus', ['acciones' => boton_modal('modal-menu-nuevo', 'Nuevo menú')]);
}
