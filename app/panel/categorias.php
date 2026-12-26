<?php
/* Categorías y subcategorías. */
declare(strict_types=1);

function panel_categorias(array $partes): void
{
    $todas = Contenido::categorias();
    if (es_post()) {
        $id = (int) post('id');
        if (post('accion') === 'eliminar' && isset($todas[$id])) {
            /* Las subcategorías suben al nivel de la eliminada */
            BD::ejecutar('UPDATE {categorias} SET padre_id = ? WHERE padre_id = ?', [$todas[$id]['padre_id'], $id]);
            BD::ejecutar('DELETE FROM {publicacion_categoria} WHERE categoria_id = ?', [$id]);
            BD::ejecutar("DELETE FROM {menu_elementos} WHERE tipo = 'categoria' AND referencia_id = ?", [$id]);
            BD::eliminar('categorias', $id);
            Cache::limpiar();
            volver('categorias', 'Categoría eliminada.');
        }
        $nombre = mb_substr(post('nombre'), 0, 120);
        $padre = (int) post('padre_id');
        if ($nombre === '') {
            volver('categorias', 'Escribe el nombre de la categoría.', 'error');
        }
        if ($padre && (!isset($todas[$padre]) || ($id && in_array($padre, Contenido::descendientes($id), true)))) {
            volver('categorias', 'Una categoría no puede quedar dentro de sí misma.', 'error');
        }
        $datos = [
            'nombre' => $nombre, 'padre_id' => $padre ?: null, 'descripcion' => mb_substr(post('descripcion'), 0, 300), 'orden' => (int) post('orden'),
            'slug' => Contenido::slugLibre('categorias', slug(post('slug') ?: $nombre), $id),
        ];
        $id && isset($todas[$id]) ? BD::actualizar('categorias', $datos, $id) : BD::insertar('categorias', $datos);
        Cache::limpiar();
        volver('categorias', 'Categoría guardada.');
    }

    $actual = $todas[(int) get('editar')] ?? ['id' => 0, 'nombre' => '', 'padre_id' => 0, 'descripcion' => '', 'orden' => 0, 'slug' => ''];
    $padres = [0 => '(ninguna: categoría principal)'];
    $vetadas = $actual['id'] ? Contenido::descendientes((int) $actual['id']) : [];
    foreach ($todas as $c) {
        if (!in_array((int) $c['id'], $vetadas, true)) {
            $padres[$c['id']] = str_repeat('— ', $c['nivel']) . $c['nombre'];
        }
    }

    $html = '<div class="rejilla"><form class="tarjeta col-4" method="post" action="' . e(purl('categorias')) . '" data-validar>' . campo_csrf()
        . '<div class="tarjeta-titulo"><h2>' . ($actual['id'] ? 'Editar categoría' : 'Nueva categoría') . '</h2></div><input type="hidden" name="id" value="' . (int) $actual['id'] . '">'
        . '<div class="campo"><label>Nombre</label><input class="control" name="nombre" required value="' . e($actual['nombre']) . '"></div>'
        . '<div class="campo"><label>Dentro de</label><select class="control" name="padre_id">' . opciones_select($padres, (int) $actual['padre_id']) . '</select></div>'
        . '<div class="campo"><label>Descripción</label><textarea class="control" name="descripcion" rows="2">' . e($actual['descripcion']) . '</textarea></div>'
        . '<div class="campo"><label>Orden</label><input class="control" type="number" name="orden" value="' . (int) $actual['orden'] . '"></div>'
        . '<div class="campo"><label>Dirección (opcional)</label><input class="control" name="slug" value="' . e($actual['slug']) . '"></div>'
        . '<div class="fila"><button class="btn">Guardar</button>' . ($actual['id'] ? '<a class="btn btn-blanco" href="' . e(purl('categorias')) . '">Cancelar</a>' : '') . '</div></form>'
        . '<section class="tarjeta col-8"><div class="tabla-contenedor"><table class="tabla"><thead><tr><th class="fija">Categoría</th><th>Dirección</th><th class="num">Publicaciones</th><th></th></tr></thead><tbody>';
    $totales = array_column(BD::filas('SELECT categoria_id, COUNT(*) AS n FROM {publicacion_categoria} GROUP BY categoria_id'), 'n', 'categoria_id');
    foreach ($todas as $c) {
        $html .= '<tr><td class="fija" style="padding-left:' . (12 + $c['nivel'] * 22) . 'px">' . ($c['nivel'] ? '└ ' : '') . e($c['nombre']) . '</td>'
            . '<td>/categoria/' . e($c['slug']) . '</td><td class="num">' . numero($totales[$c['id']] ?? 0) . '</td>'
            . '<td class="celda-acciones"><a class="btn-icono" title="Editar" href="' . e(purl('categorias', ['editar' => $c['id']])) . '">' . icono('editar') . '</a>'
            . '<form method="post" class="en-linea" action="' . e(purl('categorias')) . '">' . campo_csrf() . '<input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="' . (int) $c['id'] . '">'
            . '<button class="btn-icono" title="Eliminar" data-confirmar="borrar" data-mensaje="Las publicaciones se conservan; solo pierden esta categoría.">' . icono('borrar') . '</button></form></td></tr>';
    }
    $html .= '</tbody></table></div>' . ($todas ? '' : '<div class="vacio"><strong>Sin categorías</strong></div>') . '</section></div>';

    panel_vista('Categorías', $html, 'categorias');
}
