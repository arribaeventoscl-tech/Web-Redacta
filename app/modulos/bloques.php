<?php
/* Bloques que se arrastran a las zonas de las plantillas. */
declare(strict_types=1);

final class Bloques
{
    /* Las mismas zonas en todas las plantillas: cambiar de plantilla conserva el diseño */
    public const ZONAS = [
        'cabecera' => 'Cabecera (bajo el logo)',
        'portada_superior' => 'Portada: arriba',
        'contenido_superior' => 'Sobre el contenido',
        'lateral' => 'Columna lateral',
        'contenido_inferior' => 'Bajo el contenido',
        'pie' => 'Pie de página',
    ];

    public const TIPOS = [
        'menu' => 'Menú', 'publicidad' => 'Publicidad', 'ultimas' => 'Últimas noticias', 'mas_leidas' => 'Más leídas',
        'categorias' => 'Secciones', 'buscador' => 'Buscador', 'suscripcion' => 'Suscripción', 'html' => 'Texto o HTML',
    ];

    private static ?array $porZona = null;
    private static ?array $banners = null;

    public static function zona(string $zona): string
    {
        if (self::$porZona === null) {
            self::$porZona = [];
            foreach (BD::filas('SELECT * FROM {bloques} ORDER BY orden') as $b) {
                self::$porZona[$b['zona']][] = $b;
            }
        }
        $html = '';
        foreach (self::$porZona[$zona] ?? [] as $b) {
            $config = json_decode($b['config'], true) ?: [];
            $cuerpo = self::cuerpo($b['tipo'], $config);
            if ($cuerpo !== '') {
                $titulo = $b['titulo'] !== '' ? '<h2 class="bloque-titulo">' . e($b['titulo']) . '</h2>' : '';
                $html .= '<section class="bloque bloque-' . e($b['tipo']) . '">' . $titulo . $cuerpo . '</section>';
            }
        }
        return $html === '' ? '' : '<div class="zona zona-' . $zona . '">' . $html . '</div>';
    }

    private static function cuerpo(string $tipo, array $c): string
    {
        $cantidad = max(1, min(30, (int) ($c['cantidad'] ?? 5)));
        switch ($tipo) {
            case 'menu':
                $menu = Contenido::menu((int) ($c['menu'] ?? 0));
                return $menu ? '<nav class="menu">' . self::lista($menu) . '</nav>' : '';
            case 'publicidad':
                return self::publicidad(array_map('intval', (array) ($c['banners'] ?? [])), max(1, min(10, (int) ($c['cantidad'] ?? 1))));
            case 'ultimas':
            case 'mas_leidas':
                $filtros = ['categoria' => (int) ($c['categoria'] ?? 0)] + ($tipo === 'mas_leidas' ? ['orden' => 'leidas'] : []);
                $html = '';
                foreach (Contenido::publicadas($filtros, $cantidad) as $p) {
                    $html .= '<li><a href="' . e(Contenido::enlace($p)) . '">' . e($p['titulo']) . '</a><small>' . fecha($p['fecha_publicacion']) . '</small></li>';
                }
                return $html === '' ? '' : '<ol class="lista-noticias ' . $tipo . '">' . $html . '</ol>';
            case 'categorias':
                $html = '';
                foreach (Contenido::categorias() as $cat) {
                    $html .= '<li style="--nivel:' . $cat['nivel'] . '"><a href="' . e(url('categoria/' . $cat['slug'])) . '">' . e($cat['nombre']) . '</a></li>';
                }
                return $html === '' ? '' : '<ul class="lista-secciones">' . $html . '</ul>';
            case 'buscador':
                return '<form class="formulario-linea" method="get" action="' . e(url_limpias() ? url('buscar') : ruta_base() . '/index.php') . '">'
                    . (url_limpias() ? '' : '<input type="hidden" name="ruta" value="buscar">')
                    . '<input type="search" name="q" placeholder="Buscar noticias" required aria-label="Buscar"><button>Buscar</button></form>';
            case 'suscripcion':
                $lista = (string) ($c['lista'] ?? '');
                if ($lista === '') {
                    return '';
                }
                return '<form class="formulario-suscripcion" method="post" action="' . e(url('suscribir')) . '">'
                    . (!empty($c['texto']) ? '<p>' . e($c['texto']) . '</p>' : '')
                    . '<input type="hidden" name="para_que" value="' . e($lista) . '">'
                    . '<input type="text" name="nombre" placeholder="Tu nombre" maxlength="120" aria-label="Nombre">'
                    . '<input type="email" name="correo" placeholder="Tu correo" required maxlength="190" aria-label="Correo">'
                    . '<input type="text" name="web" class="trampa" tabindex="-1" autocomplete="off" aria-hidden="true">'
                    . '<button>Suscribirme</button></form>';
            case 'html':
                return trim((string) ($c['html'] ?? '')) === '' ? '' : '<div class="texto-libre">' . Contenido::paraMostrar($c['html']) . '</div>';
        }
        return '';
    }

    private static function lista(array $elementos): string
    {
        $html = '<ul>';
        foreach ($elementos as $el) {
            $html .= '<li' . ($el['hijos'] ? ' class="con-hijos"' : '') . '><a href="' . e($el['url']) . '"' . ($el['nueva'] ? ' target="_blank" rel="noopener"' : '') . '>' . e($el['titulo']) . '</a>'
                . ($el['hijos'] ? self::lista($el['hijos']) : '') . '</li>';
        }
        return $html . '</ul>';
    }

    /* Banners activos y vigentes */
    private static function vigentes(): array
    {
        if (self::$banners === null) {
            $hoy = date('Y-m-d');
            self::$banners = [];
            $filas = BD::filas('SELECT b.*, m.ruta, m.ancho, m.alto FROM {banners} b LEFT JOIN {medios} m ON m.id = b.medio_id
                WHERE b.activo = 1 AND (b.desde IS NULL OR b.desde <= ?) AND (b.hasta IS NULL OR b.hasta >= ?)', [$hoy, $hoy]);
            foreach ($filas as $f) {
                self::$banners[(int) $f['id']] = $f;
            }
        }
        return self::$banners;
    }

    /* Se entregan todos los candidatos y el navegador rota: así funciona con la caché */
    public static function publicidad(array $ids, int $cantidad = 1): string
    {
        $banners = self::vigentes();
        if ($ids) {
            $banners = array_intersect_key($banners, array_flip($ids));
        }
        $html = '';
        $i = 0;
        foreach ($banners as $b) {
            if ($b['tipo'] === 'html') {
                $interior = Contenido::paraMostrar($b['html']);
            } elseif ($b['ruta']) {
                $interior = '<img src="' . e(Medios::url($b['ruta'])) . '" alt="' . e($b['nombre']) . '" width="' . (int) $b['ancho'] . '" height="' . (int) $b['alto'] . '" loading="lazy">';
                if ($b['enlace'] !== '') {
                    $interior = '<a href="' . e(url('ir/' . $b['id'])) . '" target="_blank" rel="noopener sponsored">' . $interior . '</a>';
                }
            } else {
                continue;
            }
            $html .= '<div class="banner" data-banner="' . (int) $b['id'] . '" data-tipo="' . e($b['tipo']) . '"' . ($i++ >= $cantidad ? ' hidden' : '') . '>' . $interior . '</div>';
        }
        return $html === '' ? '' : '<div class="rotador" data-cantidad="' . $cantidad . '">' . $html . '</div>';
    }
}
