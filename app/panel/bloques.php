<?php
/* Bloques del sitio: se arrastran desde la paleta a las zonas. */
declare(strict_types=1);

require_once WR_RAIZ . '/app/modulos/bloques.php';

function panel_bloques(array $partes): void
{
    if (es_post()) {
        bloques_guardar();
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
        'estilos' => array_map(fn ($id) => ['id' => $id, 'nombre' => Bloques::ESTILOS[$id][0]], array_keys(Bloques::ESTILOS)),
        'efectos' => array_map(fn ($id) => ['id' => $id, 'nombre' => Bloques::EFECTOS[$id]], array_keys(Bloques::EFECTOS)),
    ];

    $html = '<form class="tarjeta" method="post" data-diseno data-bloques="' . datos_json($bloques) . '" data-opciones="' . datos_json($opciones) . '">' . campo_csrf()
        . '<input type="hidden" name="accion" value="bloques"><input type="hidden" name="bloques">'
        . '<div class="tarjeta-titulo"><div><h2>Bloques del sitio</h2><p>Arrastra un bloque de la paleta a una zona. También puedes mover los que ya están.</p></div></div>'
        . '<div class="paleta" data-paleta></div><div class="zonas" data-zonas></div>'
        . '<div class="barra-guardar"><a class="btn btn-blanco" href="' . e(url()) . '" target="_blank" rel="noopener">Ver el sitio</a><button class="btn">Guardar diseño</button></div></form>';

    panel_vista('Bloques del sitio', $html, 'bloques', ['editor' => true]);
}

function bloques_guardar(): never
{
    $lista = json_decode((string) ($_POST['bloques'] ?? ''), true);
    if (!is_array($lista)) {
        volver('bloques', 'No se recibió el diseño. Intenta nuevamente.', 'error');
    }
    BD::ejecutar('DELETE FROM {bloques}');
    foreach (array_slice($lista, 0, 80) as $orden => $b) {
        if (!isset(Bloques::ZONAS[$b['zona'] ?? ''], Bloques::TIPOS[$b['tipo'] ?? ''])) {
            continue;
        }
        $c = (array) ($b['config'] ?? []);
        $config = array_filter([
            'estilo' => isset(Bloques::ESTILOS[$c['estilo'] ?? '']) ? $c['estilo'] : '', 'efecto' => isset(Bloques::EFECTOS[$c['efecto'] ?? '']) ? $c['efecto'] : '',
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
    volver('bloques', 'Diseño guardado.');
}
