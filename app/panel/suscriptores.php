<?php
/* Suscriptores (separados de los usuarios del sistema) y las listas «para qué». */
declare(strict_types=1);

function panel_suscriptores(array $partes): void
{
    $listas = array_column(BD::filas('SELECT nombre FROM {listas} ORDER BY nombre'), 'nombre', 'nombre');

    if (es_post()) {
        $accion = post('accion');
        $id = (int) post('id');
        if ($accion === 'lista') {
            $nombre = mb_substr(post('nombre'), 0, 80);
            if ($nombre === '' || isset($listas[$nombre])) {
                volver('suscriptores', 'Escribe un nombre que no exista todavía.', 'error');
            }
            BD::insertar('listas', ['nombre' => $nombre, 'descripcion' => mb_substr(post('descripcion'), 0, 300)]);
            volver('suscriptores', 'Lista creada. Agrega un bloque «Suscripción» en Bloques del sitio para recibir inscritos.');
        }
        if ($accion === 'eliminar_lista') {
            $lista = BD::fila('SELECT * FROM {listas} WHERE id = ?', [$id]);
            if ($lista && BD::valor('SELECT 1 FROM {suscriptores} WHERE para_que = ?', [$lista['nombre']])) {
                volver('suscriptores', 'La lista tiene inscritos: elimínalos primero.', 'error');
            }
            BD::eliminar('listas', $id);
            volver('suscriptores', 'Lista eliminada.');
        }
        if ($accion === 'agregar') {
            $correo = mb_strtolower(post('correo'));
            $lista = post('para_que');
            if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || !isset($listas[$lista])) {
                volver('suscriptores', 'Revisa el correo y la lista.', 'error');
            }
            BD::ejecutar("INSERT INTO {suscriptores} (correo, nombre, para_que, estado, token, creado, confirmado) VALUES (?, ?, ?, 'activo', ?, ?, ?)
                ON DUPLICATE KEY UPDATE estado = 'activo', nombre = VALUES(nombre), baja = NULL",
                [$correo, mb_substr(post('nombre'), 0, 120), $lista, bin2hex(random_bytes(20)), ahora(), ahora()]);
            volver('suscriptores', 'Suscriptor agregado.');
        }
        if ($accion === 'estado') {
            $estado = post('estado') === 'activo' ? 'activo' : 'baja';
            BD::actualizar('suscriptores', ['estado' => $estado, 'baja' => $estado === 'baja' ? ahora() : null], $id);
            volver('suscriptores', 'Estado actualizado.');
        }
        if ($accion === 'eliminar') {
            BD::ejecutar('DELETE FROM {cola_correos} WHERE suscriptor_id = ?', [$id]);
            BD::eliminar('suscriptores', $id);
            volver('suscriptores', 'Suscriptor eliminado.');
        }
    }

    $filtros = ['q' => get('q'), 'lista' => get('lista'), 'estado' => get('estado')];
    $donde = ['1 = 1'];
    $parametros = [];
    if ($filtros['q'] !== '') {
        $donde[] = '(correo LIKE ? OR nombre LIKE ?)';
        $patron = '%' . addcslashes($filtros['q'], '%_\\') . '%';
        array_push($parametros, $patron, $patron);
    }
    foreach (['lista' => 'para_que', 'estado' => 'estado'] as $filtro => $columna) {
        if ($filtros[$filtro] !== '') {
            $donde[] = "$columna = ?";
            $parametros[] = $filtros[$filtro];
        }
    }
    $donde = implode(' AND ', $donde);

    if (($partes[0] ?? '') === 'exportar') {
        $filas = BD::filas("SELECT correo, nombre, para_que, estado, creado FROM {suscriptores} WHERE $donde ORDER BY id", $parametros);
        descargar_csv('suscriptores', ['Correo', 'Nombre', 'Para qué', 'Estado', 'Inscrito'], array_map(fn ($f) => array_merge($f, ['creado' => fecha($f['creado'])]), $filas));
    }

    $pagina = max(1, (int) get('p', '1'));
    $total = (int) BD::valor("SELECT COUNT(*) FROM {suscriptores} WHERE $donde", $parametros);
    $filas = BD::filas("SELECT * FROM {suscriptores} WHERE $donde ORDER BY id DESC LIMIT 25 OFFSET ?", [...$parametros, ($pagina - 1) * 25]);

    $html = '<section class="tarjeta"><form class="filtros" method="get" action="' . e(purl('suscriptores')) . '">'
        . (url_limpias() ? '' : '<input type="hidden" name="ruta" value="' . e(Config::obtener('panel') . '/suscriptores') . '">')
        . '<input class="control buscador" name="q" placeholder="Buscar correo o nombre" value="' . e($filtros['q']) . '">'
        . '<select class="control" name="lista">' . opciones_select(['' => 'Todas las listas'] + $listas, $filtros['lista']) . '</select>'
        . '<select class="control" name="estado">' . opciones_select(['' => 'Todo estado', 'activo' => 'Activos', 'pendiente' => 'Sin confirmar', 'baja' => 'De baja'], $filtros['estado']) . '</select>'
        . '<button class="btn btn-blanco">' . icono('buscar') . 'Filtrar</button></form>'
        . '<div class="tabla-contenedor"><table class="tabla"><thead><tr><th class="fija">Correo</th><th>Nombre</th><th>Para qué</th><th>Estado</th><th>Inscrito</th><th></th></tr></thead><tbody>';
    foreach ($filas as $s) {
        $color = ['activo' => 'e-verde', 'pendiente' => 'e-naranja', 'baja' => 'e-rojo'][$s['estado']];
        $oculto = campo_csrf() . '<input type="hidden" name="id" value="' . (int) $s['id'] . '">';
        $html .= '<tr><td class="fija">' . e($s['correo']) . '</td><td>' . e($s['nombre']) . '</td><td>' . e($s['para_que']) . '</td><td><span class="etiqueta ' . $color . '">' . e($s['estado']) . '</span></td><td>' . fecha($s['creado']) . '</td>'
            . '<td class="celda-acciones"><form method="post" class="en-linea">' . $oculto . '<input type="hidden" name="accion" value="estado"><input type="hidden" name="estado" value="' . ($s['estado'] === 'activo' ? 'baja' : 'activo') . '">'
            . '<button class="btn-icono" title="' . ($s['estado'] === 'activo' ? 'Dar de baja' : 'Activar') . '" data-confirmar="estado">' . icono($s['estado'] === 'activo' ? 'x' : 'check') . '</button></form>'
            . '<form method="post" class="en-linea">' . $oculto . '<input type="hidden" name="accion" value="eliminar"><button class="btn-icono" title="Eliminar" data-confirmar="borrar">' . icono('borrar') . '</button></form></td></tr>';
    }
    $html .= '</tbody></table></div>' . ($filas ? '' : '<div class="vacio"><strong>Sin suscriptores</strong></div>') . paginacion('suscriptores', $filtros, $pagina, $total, 25) . '</section>';

    $html .= '<section class="tarjeta"><div class="tarjeta-titulo"><div><h2>Listas (para qué)</h2><p>Boletín, convocatoria, curso, tema…</p></div>' . boton_modal('modal-lista', 'Nueva lista', 'btn-blanco') . '</div>'
        . '<div class="tabla-contenedor"><table class="tabla"><thead><tr><th class="fija">Lista</th><th>Descripción</th><th class="num">Activos</th><th></th></tr></thead><tbody>';
    $totales = array_column(BD::filas("SELECT para_que, COUNT(*) AS n FROM {suscriptores} WHERE estado = 'activo' GROUP BY para_que"), 'n', 'para_que');
    foreach (BD::filas('SELECT * FROM {listas} ORDER BY nombre') as $l) {
        $html .= '<tr><td class="fija">' . e($l['nombre']) . '</td><td>' . e($l['descripcion']) . '</td><td class="num">' . numero($totales[$l['nombre']] ?? 0) . '</td>'
            . '<td class="celda-acciones"><form method="post" class="en-linea">' . campo_csrf() . '<input type="hidden" name="accion" value="eliminar_lista"><input type="hidden" name="id" value="' . (int) $l['id'] . '">'
            . '<button class="btn-icono" title="Eliminar" data-confirmar="borrar">' . icono('borrar') . '</button></form></td></tr>';
    }
    $html .= '</tbody></table></div>' . ($listas ? '' : '<div class="vacio"><strong>Sin listas</strong></div>') . '</section>';

    $html .= modal('modal-suscriptor', 'Agregar suscriptor', '<form method="post" data-validar>' . campo_csrf() . '<input type="hidden" name="accion" value="agregar"><div class="campos">'
        . '<div class="campo c-6"><label>Correo</label><input class="control" type="email" name="correo" required></div><div class="campo c-6"><label>Nombre</label><input class="control" name="nombre"></div>'
        . '<div class="campo c-12"><label>Para qué</label><select class="control" name="para_que">' . opciones_select($listas, '') . '</select></div></div>' . modal_botones('Agregar') . '</form>');
    $html .= modal('modal-lista', 'Nueva lista', '<form method="post" data-validar>' . campo_csrf() . '<input type="hidden" name="accion" value="lista"><div class="campos">'
        . '<div class="campo c-12"><label>Nombre de la lista</label><input class="control" name="nombre" required></div>'
        . '<div class="campo c-12"><label>Descripción</label><input class="control" name="descripcion"></div></div>' . modal_botones('Crear lista') . '</form>');

    panel_vista('Suscriptores', $html, 'suscriptores', [
        'acciones' => '<a class="btn btn-blanco" href="' . e(purl('suscriptores/exportar', array_filter($filtros, 'strlen'))) . '">' . icono('descargar') . 'Exportar CSV</a>' . boton_modal('modal-suscriptor', 'Agregar suscriptor'),
    ]);
}
