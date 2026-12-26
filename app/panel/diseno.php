<?php
/* Diseño: bloques arrastrables en las zonas, plantilla y apariencia. */
declare(strict_types=1);

require_once WR_RAIZ . '/app/modulos/bloques.php';

function panel_diseno(array $partes): void
{
    if (es_post()) {
        diseno_guardar();
    }

    $bloques = array_map(fn ($b) => ['zona' => $b['zona'], 'tipo' => $b['tipo'], 'titulo' => $b['titulo'], 'config' => (object) (json_decode($b['config'], true) ?: [])],
        BD::filas('SELECT * FROM {bloques} ORDER BY orden'));
    foreach ($bloques as &$b) {
        if (isset($b['config']->html)) {
            $b['config']->html = Contenido::paraMostrar($b['config']->html);
        }
    }
    unset($b);
    $categorias = [['id' => 0, 'nombre' => 'Todas']];
    foreach (Contenido::categorias() as $c) {
        $categorias[] = ['id' => (int) $c['id'], 'nombre' => str_repeat('— ', $c['nivel']) . $c['nombre']];
    }
    $opciones = [
        'zonas' => Bloques::ZONAS, 'tipos' => Bloques::TIPOS,
        'menus' => BD::filas('SELECT id, nombre FROM {menus} ORDER BY nombre'),
        'banners' => BD::filas('SELECT id, nombre FROM {banners} ORDER BY nombre'),
        'listas' => BD::filas('SELECT nombre AS id, nombre FROM {listas} ORDER BY nombre'),
        'categorias' => $categorias,
    ];

    $plantillas = '';
    foreach (glob(WR_RAIZ . '/plantillas/*/plantilla.json') as $archivo) {
        $clave = basename(dirname($archivo));
        $info = json_decode((string) file_get_contents($archivo), true) ?: [];
        $plantillas .= '<label class="plantilla-opcion"><input type="radio" name="plantilla" value="' . e($clave) . '"' . (Ajustes::obtener('plantilla') === $clave ? ' checked' : '') . '>'
            . '<span><strong>' . e($info['nombre'] ?? $clave) . '</strong><small>' . e($info['descripcion'] ?? '') . '</small></span></label>';
    }
    $color = fn (string $n, string $defecto) => '<div class="campo c-3"><label>' . ($n === 'color_primario' ? 'Color principal' : 'Color del pie') . '</label>'
        . '<input class="control" type="color" name="' . $n . '" value="' . e(Ajustes::obtener($n) ?: $defecto) . '">'
        . '<label class="casilla"><input type="checkbox" name="usar_' . $n . '" value="1"' . (Ajustes::obtener($n) ? ' checked' : '') . '> Usar este color</label></div>';
    $logo = Ajustes::obtener('logo') ? BD::fila('SELECT * FROM {medios} WHERE id = ?', [(int) Ajustes::obtener('logo')]) : null;

    $html = '<form class="tarjeta" method="post">' . campo_csrf() . '<input type="hidden" name="accion" value="apariencia"><div class="tarjeta-titulo"><h2>Plantilla y apariencia</h2></div>'
        . '<div class="plantillas">' . $plantillas . '</div><div class="campos">' . $color('color_primario', '#1d4ed8') . $color('color_secundario', '#111827')
        . '<div class="campo c-3"><label>Letra de los títulos</label><select class="control" name="fuente">' . opciones_select(['' => 'La de la plantilla', 'serif' => 'Clásica (con serifa)', 'sans' => 'Moderna', 'redonda' => 'Amigable'], Ajustes::obtener('fuente')) . '</select></div>'
        . '<div class="campo c-3"><label>Logo</label><input type="hidden" name="logo" id="imagen_id" value="' . e(Ajustes::obtener('logo')) . '"><div id="vista-portada">' . ($logo ? '<img src="' . e(Medios::direccion($logo, 'miniatura')) . '" alt="">' : '') . '</div>'
        . '<div class="fila"><button type="button" class="btn btn-blanco btn-s" data-portada>Elegir</button><button type="button" class="btn btn-blanco btn-s" data-quitar-portada>Quitar</button></div></div>'
        . '<div class="campo c-12"><label>Texto del pie</label><input class="control" name="texto_pie" value="' . e(Ajustes::obtener('texto_pie')) . '"></div></div>'
        . '<div class="barra-guardar"><button class="btn">Guardar apariencia</button></div></form>'
        . '<form class="tarjeta" method="post" data-diseno data-bloques="' . datos_json($bloques) . '" data-opciones="' . datos_json($opciones) . '">' . campo_csrf()
        . '<input type="hidden" name="accion" value="bloques"><input type="hidden" name="bloques">'
        . '<div class="tarjeta-titulo"><div><h2>Bloques del sitio</h2><p>Arrastra un bloque de la paleta a una zona. También puedes mover los que ya están.</p></div></div>'
        . '<div class="paleta" data-paleta></div><div class="zonas" data-zonas></div>'
        . '<div class="barra-guardar"><a class="btn btn-blanco" href="' . e(url()) . '" target="_blank" rel="noopener">Ver el sitio</a><button class="btn">Guardar diseño</button></div></form>';

    panel_vista('Diseño', $html, 'diseno', ['editor' => true]);
}

function diseno_guardar(): never
{
    if (post('accion') === 'apariencia') {
        $plantilla = slug(post('plantilla'));
        $valores = [
            'fuente' => post('fuente'), 'texto_pie' => mb_substr(post('texto_pie'), 0, 250), 'logo' => (string) ((int) post('logo') ?: ''),
        ];
        if (is_file(WR_RAIZ . "/plantillas/$plantilla/plantilla.php")) {
            $valores['plantilla'] = $plantilla;
        }
        foreach (['color_primario', 'color_secundario'] as $c) {
            $valores[$c] = post("usar_$c") === '1' && preg_match('/^#[0-9a-f]{6}$/i', post($c)) ? post($c) : '';
        }
        Ajustes::guardar($valores);
        Cache::limpiar();
        volver('diseno', 'Apariencia actualizada.');
    }

    $lista = json_decode((string) ($_POST['bloques'] ?? ''), true);
    if (!is_array($lista)) {
        volver('diseno', 'No se recibió el diseño. Intenta nuevamente.', 'error');
    }
    BD::ejecutar('DELETE FROM {bloques}');
    foreach (array_slice($lista, 0, 80) as $orden => $b) {
        if (!isset(Bloques::ZONAS[$b['zona'] ?? ''], Bloques::TIPOS[$b['tipo'] ?? ''])) {
            continue;
        }
        $c = (array) ($b['config'] ?? []);
        $config = array_filter([
            'menu' => (int) ($c['menu'] ?? 0), 'cantidad' => (int) ($c['cantidad'] ?? 0), 'categoria' => (int) ($c['categoria'] ?? 0),
            'banners' => array_values(array_filter(array_map('intval', (array) ($c['banners'] ?? [])))),
            'lista' => (string) ($c['lista'] ?? ''), 'texto' => mb_substr((string) ($c['texto'] ?? ''), 0, 300),
            /* Solo administradores llegan aquí: se permite HTML libre (mapas, widgets, publicidad de terceros) */
            'html' => Contenido::paraGuardar((string) ($c['html'] ?? '')),
        ]);
        BD::insertar('bloques', ['zona' => $b['zona'], 'tipo' => $b['tipo'], 'titulo' => mb_substr(trim((string) ($b['titulo'] ?? '')), 0, 150),
            'config' => json_encode((object) $config, JSON_UNESCAPED_UNICODE), 'orden' => $orden]);
    }
    Cache::limpiar();
    registrar_actividad('Diseño guardado');
    volver('diseno', 'Diseño guardado.');
}
