<?php
/* Biblioteca de medios. También atiende al selector del editor (JSON). */
declare(strict_types=1);

function medio_para_js(array $m): array
{
    return [
        'id' => (int) $m['id'], 'tipo' => $m['tipo'], 'nombre' => $m['nombre'], 'alt' => $m['alt'], 'mime' => $m['mime'],
        'url' => Medios::url($m['ruta']), 'miniatura' => Medios::direccion($m, 'miniatura'), 'srcset' => $m['tipo'] === 'imagen' ? Medios::srcset($m) : '',
        'ancho' => (int) $m['ancho'], 'alto' => (int) $m['alto'], 'peso' => peso_archivo((int) $m['peso']),
    ];
}

function medios_filtrar(string $tipo, string $buscar, int $pagina, int $porPagina): array
{
    $donde = ['1 = 1'];
    $parametros = [];
    if (in_array($tipo, ['imagen', 'video', 'archivo'], true)) {
        $donde[] = 'tipo = ?';
        $parametros[] = $tipo;
    }
    if ($buscar !== '') {
        $donde[] = '(nombre LIKE ? OR alt LIKE ?)';
        $patron = '%' . addcslashes($buscar, '%_\\') . '%';
        array_push($parametros, $patron, $patron);
    }
    $donde = implode(' AND ', $donde);
    return [
        BD::filas("SELECT * FROM {medios} WHERE $donde ORDER BY id DESC LIMIT ? OFFSET ?", [...$parametros, $porPagina, ($pagina - 1) * $porPagina]),
        (int) BD::valor("SELECT COUNT(*) FROM {medios} WHERE $donde", $parametros),
    ];
}

function panel_medios(array $partes): void
{
    $accion = $partes[0] ?? '';
    if ($accion === 'lista') {
        $pagina = max(1, (int) get('p', '1'));
        [$filas, $total] = medios_filtrar(get('tipo'), get('q'), $pagina, 24);
        responder_json(['medios' => array_map('medio_para_js', $filas), 'mas' => $total > $pagina * 24]);
    }
    if ($accion === 'subir' && es_post()) {
        try {
            $medio = Medios::subir($_FILES['archivo'] ?? [], (int) usuario_actual()['id'], post('alt'));
            registrar_actividad('Archivo subido', $medio['nombre']);
            responder_json(['medio' => medio_para_js($medio)]);
        } catch (RuntimeException $e) {
            responder_json(['error' => $e->getMessage()], 422);
        }
    }
    if (es_post()) {
        $medio = BD::fila('SELECT * FROM {medios} WHERE id = ?', [(int) post('id')]);
        if (!$medio || (!es_administrador() && (int) $medio['usuario_id'] !== (int) usuario_actual()['id'])) {
            volver('medios', 'No tienes permiso sobre ese archivo.', 'error');
        }
        if (post('accion') === 'eliminar') {
            Medios::eliminar((int) $medio['id']);
            Cache::limpiar();
            registrar_actividad('Archivo eliminado', $medio['nombre']);
            volver('medios', 'Archivo eliminado.');
        }
        BD::actualizar('medios', ['alt' => mb_substr(post('alt'), 0, 190)], (int) $medio['id']);
        volver('medios', 'Descripción guardada.');
    }

    $tipo = get('tipo');
    $buscar = get('q');
    $pagina = max(1, (int) get('p', '1'));
    [$filas, $total] = medios_filtrar($tipo, $buscar, $pagina, 24);
    $espacio = (int) BD::valor('SELECT COALESCE(SUM(peso), 0) FROM {medios}');

    $subida = '<div class="zona-subir" data-subir-medios><input type="file" multiple accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,.pdf,.docx,.xlsx,.pptx,.mp3">'
        . icono('subir', 'icono-l') . '<p><strong>Arrastra archivos aquí o haz clic para elegirlos</strong><br><small>Las imágenes se reducen a ' . numero(Ajustes::obtener('imagen_ancho')) . ' px de ancho y se optimizan. '
        . 'Videos MP4/WebM hasta ' . (int) Ajustes::obtener('video_mb') . ' MB. El hosting admite hasta ' . e(ini_get('upload_max_filesize')) . ' por archivo.</small></p></div>';
    $html = '<section class="tarjeta"><form class="filtros" method="get" action="' . e(purl('medios')) . '">' . (url_limpias() ? '' : '<input type="hidden" name="ruta" value="' . e(Config::obtener('panel') . '/medios') . '">')
        . '<input class="control buscador" name="q" placeholder="Buscar" value="' . e($buscar) . '"><select class="control" name="tipo">'
        . opciones_select(['' => 'Todo', 'imagen' => 'Imágenes', 'video' => 'Videos', 'archivo' => 'Archivos'], $tipo) . '</select><button class="btn btn-blanco">Buscar</button>'
        . '<span class="nota">Espacio usado: ' . peso_archivo($espacio) . '</span></form><div class="galeria-medios">';
    foreach ($filas as $m) {
        $vista = $m['tipo'] === 'imagen' ? '<img src="' . e(Medios::direccion($m, 'miniatura')) . '" alt="" loading="lazy">'
            : '<span class="medio-icono">' . e(strtoupper(pathinfo($m['ruta'], PATHINFO_EXTENSION))) . '</span>';
        $oculto = campo_csrf() . '<input type="hidden" name="id" value="' . (int) $m['id'] . '">';
        /* Fotos y videos se amplían en una ventana; los demás archivos se abren aparte */
        $ampliar = $m['tipo'] === 'archivo' ? '' : ' data-ampliar="' . e($m['tipo']) . '" data-nombre="' . e($m['nombre']) . '"';
        $html .= '<figure class="medio"><a href="' . e(Medios::url($m['ruta'])) . '" target="_blank" rel="noopener"' . $ampliar . '>' . $vista . '</a>'
            . '<figcaption><strong title="' . e($m['nombre']) . '">' . e($m['nombre']) . '</strong><small>' . ($m['ancho'] ? (int) $m['ancho'] . '×' . (int) $m['alto'] . ' · ' : '') . peso_archivo((int) $m['peso']) . '</small>'
            . '<form method="post" action="' . e(purl('medios')) . '" class="fila">' . $oculto . '<input class="control" name="alt" value="' . e($m['alt']) . '" placeholder="Descripción"><button class="btn-icono" title="Guardar descripción">' . icono('guardar') . '</button></form>'
            . '<form method="post" action="' . e(purl('medios')) . '">' . $oculto . '<input type="hidden" name="accion" value="eliminar"><button class="btn btn-blanco btn-s" data-confirmar="borrar" data-mensaje="Se borra del hosting. Las publicaciones que lo usen quedarán sin él.">Eliminar</button></form>'
            . '</figcaption></figure>';
    }
    $html .= '</div>' . ($filas ? '' : '<div class="vacio"><strong>No hay archivos</strong></div>') . paginacion('medios', ['q' => $buscar, 'tipo' => $tipo], $pagina, $total, 24) . '</section>';

    $html .= modal('modal-subir', 'Subir archivos', $subida);
    $html .= modal('modal-ver', 'Vista ampliada', '<div class="visor"></div>', '', 'dialogo-visor');
    panel_vista('Medios', $html, 'medios', ['acciones' => boton_modal('modal-subir', 'Subir archivos')]);
}
