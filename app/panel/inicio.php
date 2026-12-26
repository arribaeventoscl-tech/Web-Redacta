<?php
/* Resumen del sitio. */
declare(strict_types=1);

function panel_inicio(array $partes): void
{
    $indicadores = [
        ['Noticias publicadas', Contenido::contar(), 'editar', '--azul'],
        ['Lecturas totales', BD::valor('SELECT COALESCE(SUM(lecturas), 0) FROM {publicaciones}'), 'ojo', '--morado'],
        ['Suscriptores activos', BD::valor("SELECT COUNT(*) FROM {suscriptores} WHERE estado = 'activo'"), 'personas', '--verde'],
        ['Archivos en medios', BD::valor('SELECT COUNT(*) FROM {medios}'), 'subir', '--naranja'],
    ];
    $html = '<div class="indicadores">';
    foreach ($indicadores as [$texto, $valor, $dibujo, $color]) {
        $html .= '<div class="indicador" style="--c:var(' . $color . ')">' . icono($dibujo) . '<strong>' . numero($valor) . '</strong><span>' . e($texto) . '</span></div>';
    }
    $html .= '</div><div class="rejilla">';

    if (es_administrador()) {
        $dias = [];
        for ($i = 13; $i >= 0; $i--) {
            $dias[date('Y-m-d', time() - $i * 86400)] = [0, 0];
        }
        foreach (BD::filas('SELECT dia, SUM(vistas) AS v, SUM(clics) AS c FROM {banner_estadisticas} WHERE dia >= ? GROUP BY dia', [array_key_first($dias)]) as $f) {
            $dias[$f['dia']] = [(int) $f['v'], (int) $f['c']];
        }
        $etiquetas = array_map(fn ($d) => date('d/m', strtotime($d)), array_keys($dias));
        $series = [
            ['nombre' => 'Vistas', 'color' => '#007aff', 'valores' => array_column(array_values($dias), 0)],
            ['nombre' => 'Clics', 'color' => '#ff9500', 'valores' => array_column(array_values($dias), 1)],
        ];
        $html .= '<section class="tarjeta col-12"><div class="tarjeta-titulo"><div><h2>Publicidad</h2><p>Últimos 14 días</p></div></div>'
            . '<div class="grafico" data-grafico="lineas" data-etiquetas="' . datos_json($etiquetas) . '" data-series="' . datos_json($series) . '"></div></section>';
    }

    $html .= '<section class="tarjeta col-6"><div class="tarjeta-titulo"><h2>Más leídas</h2></div><ul class="lista">';
    foreach (Contenido::publicadas(['orden' => 'leidas'], 6) as $p) {
        $html .= '<li><div><strong>' . e($p['titulo']) . '</strong><small>' . fecha($p['fecha_publicacion']) . '</small></div><b>' . numero($p['lecturas']) . '</b></li>';
    }
    $html .= '</ul></section><section class="tarjeta col-6"><div class="tarjeta-titulo"><h2>Actividad reciente</h2></div><ul class="lista">';
    $actividad = BD::filas('SELECT a.*, u.nombre FROM {actividad} a LEFT JOIN {usuarios} u ON u.id = a.usuario_id'
        . (es_administrador() ? '' : ' WHERE a.usuario_id = ' . (int) usuario_actual()['id']) . ' ORDER BY a.id DESC LIMIT 8');
    foreach ($actividad as $a) {
        $html .= '<li><div><strong>' . e($a['accion']) . '</strong><small>' . e($a['detalle']) . ' · ' . e($a['nombre'] ?? '—') . '</small></div><small>' . fecha($a['creado']) . '</small></li>';
    }
    $html .= $actividad ? '' : '<li><small>Todavía no hay actividad.</small></li>';
    $html .= '</ul></section></div>';

    panel_vista('Hola, ' . usuario_actual()['nombre'], $html, 'inicio', [
        'acciones' => '<a class="btn" href="' . e(purl('publicaciones/nueva')) . '">' . icono('mas') . 'Nueva noticia</a>',
    ]);
}
