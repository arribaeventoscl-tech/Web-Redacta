<?php
/* Clientes, banners y sus vistas y clics. */
declare(strict_types=1);

function panel_publicidad(array $partes): void
{
    $accion = $partes[0] ?? '';
    if (es_post()) {
        publicidad_guardar();
    }

    $desde = (leer_fecha(get('desde')) ?? date('Y-m-d', time() - 29 * 86400));
    $hasta = (leer_fecha(get('hasta')) ?? date('Y-m-d'));
    $desde = substr($desde, 0, 10);
    $hasta = substr($hasta, 0, 10);
    $banners = BD::filas("SELECT b.*, c.nombre AS cliente, m.ruta, m.variantes, COALESCE(SUM(s.vistas), 0) AS vistas, COALESCE(SUM(s.clics), 0) AS clics
        FROM {banners} b JOIN {clientes} c ON c.id = b.cliente_id LEFT JOIN {medios} m ON m.id = b.medio_id
        LEFT JOIN {banner_estadisticas} s ON s.banner_id = b.id AND s.dia BETWEEN ? AND ?
        GROUP BY b.id, c.nombre, m.ruta, m.variantes ORDER BY b.activo DESC, c.nombre, b.nombre", [$desde, $hasta]);

    if ($accion === 'exportar') {
        $filas = BD::filas('SELECT c.nombre AS cliente, b.nombre AS banner, s.dia, s.vistas, s.clics FROM {banner_estadisticas} s JOIN {banners} b ON b.id = s.banner_id
            JOIN {clientes} c ON c.id = b.cliente_id WHERE s.dia BETWEEN ? AND ? ORDER BY c.nombre, b.nombre, s.dia', [$desde, $hasta]);
        descargar_csv('publicidad', ['Cliente', 'Banner', 'Día', 'Vistas', 'Clics'], array_map(fn ($f) => array_merge($f, ['dia' => fecha($f['dia'], false)]), $filas));
    }

    $clientes = array_column(BD::filas('SELECT id, nombre FROM {clientes} ORDER BY nombre'), 'nombre', 'id');
    $rango = ['desde' => fecha($desde, false), 'hasta' => fecha($hasta, false)];

    $html = '<section class="tarjeta"><form class="filtros" method="get" action="' . e(purl('publicidad')) . '">' . (url_limpias() ? '' : '<input type="hidden" name="ruta" value="' . e(Config::obtener('panel') . '/publicidad') . '">')
        . '<label>Desde <input class="control" name="desde" value="' . e($rango['desde']) . '" placeholder="dd/mm/aaaa"></label><label>Hasta <input class="control" name="hasta" value="' . e($rango['hasta']) . '" placeholder="dd/mm/aaaa"></label>'
        . '<button class="btn btn-blanco">Ver período</button></form><div class="tabla-contenedor"><table class="tabla"><thead><tr><th class="fija">Banner</th><th>Cliente</th><th>Estado</th><th>Vigencia</th><th class="num">Valor</th><th class="num">Vistas</th><th class="num">Clics</th><th class="num">%</th><th></th></tr></thead><tbody>';
    $hoy = date('Y-m-d');
    foreach ($banners as $b) {
        [$estado, $color] = !$b['activo'] ? ['Pausado', 'e-rojo'] : (($b['hasta'] && $b['hasta'] < $hoy) ? ['Vencido', 'e-naranja'] : (($b['desde'] && $b['desde'] > $hoy) ? ['Programado', 'e-indigo'] : ['Activo', 'e-verde']));
        $mini = $b['ruta'] ? '<img class="mini" src="' . e(Medios::direccion($b, 'miniatura')) . '" alt=""> ' : '';
        $html .= '<tr><td class="fija">' . $mini . '' . e($b['nombre']) . '</td><td>' . e($b['cliente']) . '</td><td><span class="etiqueta ' . $color . '">' . $estado . '</span></td>'
            . '<td>' . ($b['desde'] || $b['hasta'] ? fecha($b['desde'], false) . ' – ' . fecha($b['hasta'], false) : 'Sin límite') . '</td><td class="num">' . dinero($b['valor']) . '</td>'
            . '<td class="num">' . numero($b['vistas']) . '</td><td class="num">' . numero($b['clics']) . '</td><td class="num">' . numero($b['vistas'] ? $b['clics'] * 100 / $b['vistas'] : 0, 2) . '</td>'
            . '<td class="celda-acciones"><a class="btn-icono" title="Editar" href="' . e(purl('publicidad', ['banner' => $b['id']])) . '">' . icono('editar') . '</a>'
            . '<form method="post" class="en-linea">' . campo_csrf() . '<input type="hidden" name="accion" value="eliminar_banner"><input type="hidden" name="id" value="' . (int) $b['id'] . '">'
            . '<button class="btn-icono" title="Eliminar" data-confirmar="borrar">' . icono('borrar') . '</button></form></td></tr>';
    }
    $html .= '</tbody></table></div>' . ($banners ? '' : '<div class="vacio"><strong>Todavía no hay banners</strong></div>') . '</section>';

    $b = null;
    foreach ($banners as $fila) {
        if ((int) $fila['id'] === (int) get('banner')) {
            $b = $fila;
        }
    }
    $b ??= ['id' => 0, 'cliente_id' => 0, 'nombre' => '', 'tipo' => 'imagen', 'medio_id' => null, 'html' => '', 'enlace' => '', 'valor' => 0, 'desde' => null, 'hasta' => null, 'activo' => 1, 'ruta' => null, 'variantes' => ''];

    $banner = '<form method="post" data-validar>' . campo_csrf() . '<input type="hidden" name="accion" value="banner"><input type="hidden" name="id" value="' . (int) $b['id'] . '">'
        . '<p class="nota">Para mostrarlo, agrégalo a un bloque «Publicidad» en Bloques del sitio o insértalo dentro de una noticia.</p>';
    if (!$clientes) {
        $banner .= '<p>Primero crea un cliente.</p></form>';
    } else {
        $banner .= '<div class="campos"><div class="campo c-6"><label>Cliente</label><select class="control" name="cliente_id">' . opciones_select($clientes, $b['cliente_id']) . '</select></div>'
            . '<div class="campo c-6"><label>Nombre del banner</label><input class="control" name="nombre" required value="' . e($b['nombre']) . '"></div>'
            . '<div class="campo c-6"><label>Tipo</label><select class="control" name="tipo">' . opciones_select(['imagen' => 'Imagen', 'html' => 'Código HTML'], $b['tipo']) . '</select></div>'
            . '<div class="campo c-6"><label>Enlace al hacer clic</label><input class="control" type="url" name="enlace" value="' . e($b['enlace']) . '" placeholder="https://"></div>'
            . '<div class="campo c-12"><label>Imagen</label><input type="hidden" name="medio_id" id="imagen_id" value="' . (int) $b['medio_id'] . '"><div id="vista-portada">' . ($b['ruta'] ? '<img src="' . e(Medios::direccion($b, 'miniatura')) . '" alt="">' : '') . '</div>'
            . '<div class="fila"><button type="button" class="btn btn-blanco btn-s" data-portada>Elegir imagen</button><button type="button" class="btn btn-blanco btn-s" data-quitar-portada>Quitar</button></div></div>'
            . '<div class="campo c-12"><label>Código HTML (solo tipo HTML)</label><textarea class="control" name="html" rows="3">' . e($b['html']) . '</textarea></div>'
            . '<div class="campo c-3"><label>Desde</label><input class="control" name="desde" value="' . e(fecha($b['desde'], false)) . '" placeholder="dd/mm/aaaa"></div>'
            . '<div class="campo c-3"><label>Hasta</label><input class="control" name="hasta" value="' . e(fecha($b['hasta'], false)) . '" placeholder="dd/mm/aaaa"></div>'
            . '<div class="campo c-3"><label>Valor cobrado ($)</label><input class="control" type="number" min="0" name="valor" value="' . (int) $b['valor'] . '"></div>'
            . '<div class="campo c-3"><label class="interruptor"><input type="checkbox" role="switch" name="activo" value="1"' . ($b['activo'] ? ' checked' : '') . '>Activo</label></div></div>'
            . modal_botones('Guardar banner') . '</form>';
    }

    $c =BD::fila('SELECT * FROM {clientes} WHERE id = ?', [(int) get('cliente')]) ?? ['id' => 0, 'nombre' => '', 'contacto' => '', 'correo' => '', 'telefono' => ''];
    $html .= '<section class="tarjeta"><div class="tarjeta-titulo"><h2>Clientes</h2>' . boton_modal('modal-cliente', 'Nuevo cliente', 'btn-blanco') . '</div>'
        . '<div class="tabla-contenedor"><table class="tabla"><thead><tr><th class="fija">Cliente</th><th>Contacto</th><th>Correo</th><th>Teléfono</th><th class="num">Banners</th><th></th></tr></thead><tbody>';
    $totales = array_count_values(array_column($banners, 'cliente_id'));
    foreach (BD::filas('SELECT * FROM {clientes} ORDER BY nombre') as $cl) {
        $html .= '<tr><td class="fija">' . e($cl['nombre']) . '</td><td>' . e($cl['contacto']) . '</td><td>' . e($cl['correo']) . '</td><td>' . e($cl['telefono']) . '</td>'
            . '<td class="num">' . numero($totales[$cl['id']] ?? 0) . '</td>'
            . '<td class="celda-acciones"><a class="btn-icono" title="Editar" href="' . e(purl('publicidad', ['cliente' => $cl['id']])) . '">' . icono('editar') . '</a>'
            . '<form method="post" class="en-linea">' . campo_csrf() . '<input type="hidden" name="accion" value="eliminar_cliente"><input type="hidden" name="id" value="' . (int) $cl['id'] . '">'
            . '<button class="btn-icono" title="Eliminar" data-confirmar="borrar">' . icono('borrar') . '</button></form></td></tr>';
    }
    $html .= '</tbody></table></div>' . ($clientes ? '' : '<div class="vacio"><strong>Todavía no hay clientes</strong></div>') . '</section>';

    $cliente = '<form method="post" data-validar>' . campo_csrf() . '<input type="hidden" name="accion" value="cliente"><input type="hidden" name="id" value="' . (int) $c['id'] . '"><div class="campos">';
    foreach (['nombre' => 'Nombre del cliente', 'contacto' => 'Persona de contacto', 'correo' => 'Correo', 'telefono' => 'Teléfono'] as $campo => $texto) {
        $cliente .= '<div class="campo c-6"><label>' . $texto . '</label><input class="control" name="' . $campo . '" value="' . e($c[$campo]) . '"' . ($campo === 'nombre' ? ' required' : '') . '></div>';
    }
    $cliente .= '</div>' . modal_botones('Guardar cliente') . '</form>';

    $html .= modal('modal-banner', $b['id'] ? 'Editar banner' : 'Nuevo banner', $banner, $b['id'] ? purl('publicidad') : '', 'dialogo-xl')
        . modal('modal-cliente', $c['id'] ? 'Editar cliente' : 'Nuevo cliente', $cliente, $c['id'] ? purl('publicidad') : '');

    panel_vista('Publicidad', $html, 'publicidad', ['editor' => true,
        'acciones' => '<a class="btn btn-blanco" href="' . e(purl('publicidad/exportar', $rango)) . '">' . icono('descargar') . 'Exportar CSV</a>' . boton_modal('modal-banner', 'Nuevo banner')]);
}

function publicidad_guardar(): never
{
    $accion = post('accion');
    $id = (int) post('id');
    if ($accion === 'cliente') {
        $datos = ['nombre' => mb_substr(post('nombre'), 0, 150), 'contacto' => mb_substr(post('contacto'), 0, 150), 'correo' => mb_substr(post('correo'), 0, 190), 'telefono' => mb_substr(post('telefono'), 0, 40)];
        if ($datos['nombre'] === '') {
            volver('publicidad', 'Escribe el nombre del cliente.', 'error');
        }
        $id ? BD::actualizar('clientes', $datos, $id) : BD::insertar('clientes', $datos + ['creado' => ahora()]);
        volver('publicidad', 'Cliente guardado.');
    }
    if ($accion === 'eliminar_cliente') {
        if (BD::valor('SELECT 1 FROM {banners} WHERE cliente_id = ?', [$id])) {
            volver('publicidad', 'El cliente tiene banners: elimínalos primero.', 'error');
        }
        BD::eliminar('clientes', $id);
        volver('publicidad', 'Cliente eliminado.');
    }
    if ($accion === 'eliminar_banner') {
        BD::ejecutar('DELETE FROM {banner_estadisticas} WHERE banner_id = ?', [$id]);
        BD::eliminar('banners', $id);
        Cache::limpiar();
        volver('publicidad', 'Banner eliminado.');
    }

    $enlace = post('enlace');
    if ($enlace !== '' && !preg_match('~^https?://~i', $enlace)) {
        $enlace = 'https://' . $enlace;
    }
    $datos = [
        'cliente_id' => (int) post('cliente_id'), 'nombre' => mb_substr(post('nombre'), 0, 150), 'tipo' => post('tipo') === 'html' ? 'html' : 'imagen',
        'medio_id' => (int) post('medio_id') ?: null, 'html' => Contenido::paraGuardar((string) ($_POST['html'] ?? '')), 'enlace' => mb_substr($enlace, 0, 500),
        'valor' => max(0, (int) post('valor')), 'desde' => ($f = leer_fecha(post('desde'))) ? substr($f, 0, 10) : null,
        'hasta' => ($f = leer_fecha(post('hasta'))) ? substr($f, 0, 10) : null, 'activo' => post('activo') === '1' ? 1 : 0,
    ];
    if ($datos['nombre'] === '' || !BD::valor('SELECT 1 FROM {clientes} WHERE id = ?', [$datos['cliente_id']])) {
        volver('publicidad', 'Indica el cliente y el nombre del banner.', 'error');
    }
    if ($datos['tipo'] === 'imagen' && !$datos['medio_id']) {
        volver('publicidad', 'Elige la imagen del banner.', 'error');
    }
    $id ? BD::actualizar('banners', $datos, $id) : BD::insertar('banners', $datos + ['creado' => ahora()]);
    Cache::limpiar();
    volver('publicidad', 'Banner guardado.');
}
