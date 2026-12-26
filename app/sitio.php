<?php
/* Sitio público. */
declare(strict_types=1);

require_once WR_RAIZ . '/app/modulos/bloques.php';

function sitio_ejecutar(string $ruta): void
{
    cabeceras_seguridad();
    $partes = explode('/', $ruta);
    $seccion = $partes[0];
    $valor = (string) ($partes[1] ?? '');

    /* Direcciones de servicio: siguen disponibles aun en mantenimiento */
    switch ($seccion) {
        case 'contar':
            sitio_contar();
        case 'tareas':
            sitio_tareas($valor);
        case 'baja':
            sitio_baja($valor);
            return;
        case 'confirmar':
            sitio_confirmar($valor);
            return;
    }

    if (Ajustes::obtener('mantenimiento') === '1' && !usuario_actual()) {
        http_response_code(503);
        header('Retry-After: 3600');
        echo pagina_simple(Ajustes::obtener('nombre_sitio'), '<p>Estamos haciendo mejoras. Volvemos pronto.</p>');
        return;
    }

    if ($seccion === 'robots.txt') {
        header('Content-Type: text/plain; charset=utf-8');
        echo "User-agent: *\nDisallow: " . ruta_base() . "/ir/\nSitemap: " . origen() . url('sitemap.xml') . "\n";
        return;
    }
    if ($seccion === 'sitemap.xml' || $seccion === 'rss') {
        sitio_xml($seccion);
        return;
    }
    if ($seccion === 'ir') {
        sitio_clic((int) $valor);
    }
    if ($seccion === 'suscribir' && es_post()) {
        sitio_suscribir();
        return;
    }

    ob_start();
    $cacheable = true;
    $pagina = max(1, (int) get('pagina', '1'));
    if ($ruta === '') {
        sitio_listado(['titulo' => '', 'portada' => true], [], $pagina);
    } elseif ($seccion === 'noticia' && $valor !== '') {
        sitio_publicacion($valor, 'noticia');
    } elseif ($seccion === 'categoria' && $valor !== '') {
        $categoria = array_column(Contenido::categorias(), null, 'slug')[$valor] ?? null;
        $categoria ? sitio_listado(['titulo' => $categoria['nombre'], 'descripcion' => $categoria['descripcion']], ['categoria' => $categoria['id']], $pagina) : sitio_no_encontrado();
    } elseif ($seccion === 'etiqueta' && $valor !== '') {
        sitio_listado(['titulo' => '#' . $valor], ['etiqueta' => $valor], $pagina);
    } elseif ($seccion === 'buscar') {
        $cacheable = false;
        $q = get('q');
        sitio_listado(['titulo' => 'Resultados para «' . $q . '»'], ['buscar' => $q === '' ? "\x01" : $q], $pagina);
    } elseif ($seccion === 'vista-previa' && usuario_actual()) {
        $cacheable = false;
        sitio_publicacion($valor, null);
    } elseif (count($partes) === 1) {
        sitio_publicacion($seccion, 'pagina');
    } else {
        sitio_no_encontrado();
    }
    $html = (string) ob_get_clean();
    if ($cacheable && Ajustes::obtener('mantenimiento') !== '1') {
        Cache::guardar($html);
    }
    echo $html;
}

/* ---------- Plantilla ---------- */

function sitio_plantilla(): string
{
    $nombre = slug(Ajustes::obtener('plantilla'));
    return is_file(WR_RAIZ . "/plantillas/$nombre/plantilla.php") ? $nombre : 'diario';
}

/* $pagina: titulo, descripcion, imagen, canonica, contenido, portada, sin_lateral, publicacion, indexar */
function sitio_mostrar(array $pagina): void
{
    $plantilla = sitio_plantilla();
    $pagina += ['titulo' => '', 'descripcion' => Ajustes::obtener('lema'), 'imagen' => '', 'canonica' => '', 'contenido' => '', 'portada' => false, 'sin_lateral' => false, 'publicacion' => 0, 'indexar' => true, 'editar' => null];
    $info = json_decode((string) file_get_contents(WR_RAIZ . "/plantillas/$plantilla/plantilla.json"), true) ?: [];
    $sitio = Ajustes::obtener('nombre_sitio');
    $logo = Ajustes::obtener('logo') ? BD::fila('SELECT * FROM {medios} WHERE id = ?', [(int) Ajustes::obtener('logo')]) : null;

    $variables = [];
    foreach (['color_primario' => '--primario', 'color_secundario' => '--secundario', 'color_cabecera' => '--cabecera'] as $ajuste => $variable) {
        if (preg_match('/^#[0-9a-f]{6}$/i', Ajustes::obtener($ajuste))) {
            $variables[] = "$variable: " . Ajustes::obtener($ajuste);
        }
    }
    $fuentes = ['serif' => 'Georgia, "Times New Roman", serif', 'sans' => 'system-ui, "Segoe UI", Roboto, Arial, sans-serif', 'redonda' => '"Trebuchet MS", "Segoe UI", Verdana, sans-serif'];
    if (isset($fuentes[Ajustes::obtener('fuente')])) {
        $variables[] = '--fuente-titulos: ' . $fuentes[Ajustes::obtener('fuente')];
    }

    Bloques::$enPortada = (bool) $pagina['portada'];
    /* La portada va primero: sus grupos eligen las noticias antes que los demás */
    $zonaArriba = $pagina['portada'] ? Bloques::zona('portada_superior') : '';
    $zonaLateral = $pagina['sin_lateral'] ? '' : Bloques::zona('lateral');
    foreach (['logo_alto' => '--logo-alto', 'logo_alto_movil' => '--logo-alto-movil'] as $ajuste => $variable) {
        if ((int) Ajustes::obtener($ajuste) > 0) {
            $variables[] = "$variable: " . (int) Ajustes::obtener($ajuste) . 'px';
        }
    }

    $svg = Ajustes::obtener('logo_svg');
    $fuente = $svg !== '' ? 'data:image/svg+xml;base64,' . base64_encode($svg) : ($logo ? e(Medios::url($logo['ruta'])) : '');
    $logoHtml = $fuente !== '' ? '<img src="' . $fuente . '" alt="' . e($sitio) . '">' : '<span>' . e($sitio) . '</span>';
    $redes = '';
    foreach (['facebook' => 'Facebook', 'instagram' => 'Instagram', 'x' => 'X', 'youtube' => 'YouTube'] as $red => $texto) {
        if (preg_match('~^https?://~', Ajustes::obtener($red))) {
            $redes .= '<a href="' . e(Ajustes::obtener($red)) . '" target="_blank" rel="noopener">' . $texto . '</a>';
        }
    }
    $lema = Ajustes::obtener('lema');
    $textoPie = Ajustes::obtener('texto_pie') ?: '© ' . date('Y') . ' ' . $sitio;
    $tituloCompleto = $pagina['titulo'] !== '' ? $pagina['titulo'] . ' · ' . $sitio : $sitio . ($lema ? ' · ' . $lema : '');
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($tituloCompleto) ?></title>
<meta name="description" content="<?= e($pagina['descripcion']) ?>">
<?php if (!$pagina['indexar']): ?><meta name="robots" content="noindex">
<?php endif; ?>
<?php if ($pagina['canonica']): ?><link rel="canonical" href="<?= e($pagina['canonica']) ?>">
<meta property="og:url" content="<?= e($pagina['canonica']) ?>">
<?php endif; ?>
<meta property="og:title" content="<?= e($pagina['titulo'] ?: $sitio) ?>">
<meta property="og:description" content="<?= e($pagina['descripcion']) ?>">
<meta property="og:type" content="<?= $pagina['publicacion'] ? 'article' : 'website' ?>">
<?php if ($pagina['imagen']): ?><meta property="og:image" content="<?= e($pagina['imagen']) ?>">
<?php endif; ?>
<link rel="alternate" type="application/rss+xml" title="<?= e($sitio) ?>" href="<?= e(url('rss')) ?>">
<link rel="icon" type="image/svg+xml" href="<?= e(recurso('recursos/logo.svg')) ?>">
<link rel="stylesheet" href="<?= e(recurso('recursos/sitio.css')) ?>">
<link rel="stylesheet" href="<?= e(recurso("plantillas/$plantilla/estilos.css")) ?>">
<?php if ($variables): ?><style>:root{<?= e(implode(';', $variables)) ?>}</style>
<?php endif; ?>
<script src="<?= e(recurso('recursos/sitio.js')) ?>" defer data-contar="<?= e(url('contar')) ?>" data-publicacion="<?= (int) $pagina['publicacion'] ?>"></script>
</head>
<body class="plantilla-<?= e($plantilla) ?><?= $pagina['portada'] ? ' es-portada' : '' ?><?= Ajustes::obtener('color_cabecera') !== '' ? ' cabecera-color' : '' ?>">
<a class="saltar" href="#principal">Saltar al contenido</a>
<?php require WR_RAIZ . "/plantillas/$plantilla/plantilla.php"; ?>
<?= barra_edicion($pagina['editar']) ?>
</body>
</html>
<?php
}

/* ---------- Páginas ---------- */

/* Con sesión iniciada: el administrador edita todo; el publicador, solo lo suyo */
function puede_editar(array $p): bool
{
    $u = usuario_actual();
    return $u && (es_administrador() || (int) ($p['autor_id'] ?? 0) === (int) $u['id']);
}

function direccion_panel(string $ruta = ''): string
{
    return url(trim(Config::obtener('panel', 'panel') . '/' . $ruta, '/'));
}

function boton_editar(array $p): string
{
    return puede_editar($p) ? '<a class="editar-nota" href="' . e(direccion_panel('publicaciones/' . (int) $p['id'])) . '" aria-label="Editar: ' . e($p['titulo']) . '">✎ Editar</a>' : '';
}

/* Menú flotante de quien tiene sesión; en una noticia o página ofrece editarla */
function barra_edicion(?array $p): string
{
    if (!usuario_actual()) {
        return '';
    }
    $enlaces = $p && puede_editar($p)
        ? '<a href="' . e(direccion_panel('publicaciones/' . (int) $p['id'])) . '">✎ Editar esta ' . ($p['tipo'] === 'pagina' ? 'página' : 'noticia') . '</a>' : '';
    foreach (['publicaciones/nueva' => '＋ Nueva noticia', 'publicaciones' => 'Publicaciones', 'medios' => 'Medios', '' => 'Panel'] as $ruta => $texto) {
        $enlaces .= '<a href="' . e(direccion_panel($ruta)) . '">' . $texto . '</a>';
    }
    return '<details class="barra-edicion"><summary>✎ Opciones de edición</summary><nav>' . $enlaces . '</nav></details>';
}

function sitio_tarjeta(array $p, string $clase = '', string $tamano = 'miniatura'): string
{
    $enlace = e(Contenido::enlace($p));
    $imagen = '';
    if ($p['ruta']) {
        $srcset = Medios::srcset($p);
        $imagen = '<a class="tarjeta-imagen" href="' . $enlace . '" tabindex="-1"><img src="' . e(Medios::direccion($p, $tamano)) . '"'
            . ($srcset ? ' srcset="' . e($srcset) . '" sizes="' . ($tamano === 'miniatura' ? '(max-width: 700px) 100vw, 400px' : '(max-width: 900px) 100vw, 800px') . '"' : '')
            . ' alt="' . e($p['alt']) . '"' . ($clase === 'principal' ? ' fetchpriority="high"' : ' loading="lazy"') . '></a>';
    }
    return '<article class="tarjeta ' . $clase . '">' . boton_editar($p) . $imagen .'<div class="tarjeta-texto"><h2><a href="' . $enlace . '">' . e($p['titulo']) . '</a></h2>'
        . '<p>' . e($p['bajada']) . '</p><time datetime="' . e($p['fecha_publicacion']) . '">' . fecha($p['fecha_publicacion']) . '</time></div></article>';
}

function sitio_listado(array $pagina, array $filtros, int $numero): void
{
    $porPagina = max(3, min(48, (int) Ajustes::obtener('por_pagina')));
    $total = Contenido::contar($filtros);
    $paginas = max(1, (int) ceil($total / $porPagina));
    $esPortada = !empty($pagina['portada']) && $numero === 1;
    $filas = Contenido::publicadas($filtros, $porPagina, ($numero - 1) * $porPagina);

    $html = $pagina['titulo'] !== '' ? '<header class="encabezado"><h1>' . e($pagina['titulo']) . '</h1>' . (!empty($pagina['descripcion']) ? '<p>' . e($pagina['descripcion']) . '</p>' : '') . '</header>' : '';

    /* Si la portada se armó con grupos de noticias, ellos reemplazan al listado automático */
    if (!empty($pagina['portada']) && $numero === 1 && Bloques::hayGrupos()) {
        $filas = [];
        $paginas = 1;
    }

    if ($esPortada && $filas) {
        /* La principal es la destacada más reciente; si no hay, la última */
        $principal = Contenido::publicadas(['destacada' => true], 1)[0] ?? $filas[0];
        $filas = array_values(array_filter($filas, fn ($f) => $f['id'] !== $principal['id']));
        $html .= sitio_tarjeta($principal, 'principal', 'media');
    }
    if ($filas) {
        $html .= '<div class="rejilla-noticias">' . implode('', array_map('sitio_tarjeta', $filas)) . '</div>';
    } elseif (!$esPortada || !$total) {
        $html .= '<p class="vacio">Todavía no hay publicaciones aquí.</p>';
    }

    if ($paginas > 1) {
        $ruta = ruta_actual();
        $extra = get('q') !== '' ? ['q' => get('q')] : [];
        $enlace = fn (int $n) => e(url($ruta, $extra + ($n > 1 ? ['pagina' => $n] : [])));
        $html .= '<nav class="paginas" aria-label="Páginas">' . ($numero > 1 ? '<a href="' . $enlace($numero - 1) . '">← Más recientes</a>' : '<span></span>')
            . '<span>Página ' . numero($numero) . ' de ' . numero($paginas) . '</span>' . ($numero < $paginas ? '<a href="' . $enlace($numero + 1) . '">Anteriores →</a>' : '<span></span>') . '</nav>';
    }

    sitio_mostrar(['titulo' => $pagina['titulo'], 'descripcion' => ($pagina['descripcion'] ?? '') ?: Ajustes::obtener('lema'), 'contenido' => $html,
        'portada' => $esPortada, 'indexar' => !isset($filtros['buscar'])]);
}

function sitio_publicacion(string $slug, ?string $tipo): void
{
    if ($tipo === null) {
        $p = BD::fila('SELECT * FROM {publicaciones} WHERE id = ?', [(int) $slug]);
        if ($p && !es_administrador() && (int) $p['autor_id'] !== (int) usuario_actual()['id']) {
            $p = null;
        }
    } else {
        $p = BD::fila("SELECT * FROM {publicaciones} WHERE slug = ? AND tipo = ? AND estado = 'publicada' AND fecha_publicacion <= ?", [$slug, $tipo, ahora()]);
    }
    if (!$p) {
        sitio_no_encontrado();
        return;
    }
    $medio = $p['imagen_id'] ? BD::fila('SELECT * FROM {medios} WHERE id = ?', [$p['imagen_id']]) : null;
    $categorias = BD::filas('SELECT c.id, c.nombre, c.slug FROM {categorias} c JOIN {publicacion_categoria} pc ON pc.categoria_id = c.id WHERE pc.publicacion_id = ? ORDER BY c.nombre', [$p['id']]);
    $esNoticia = $p['tipo'] === 'noticia';

    $html = $tipo === null ? '<p class="aviso-previa">Vista previa: ' . e($p['estado']) . ' · ' . fecha($p['fecha_publicacion']) . '</p>' : '';
    $html .= '<article class="publicacion">';
    if ($categorias) {
        $html .= '<p class="secciones">' . implode('', array_map(fn ($c) => '<a href="' . e(url('categoria/' . $c['slug'])) . '">' . e($c['nombre']) . '</a>', $categorias)) . '</p>';
    }
    $html .= '<h1>' . e($p['titulo']) . '</h1>';
    if ($esNoticia) {
        $html .= ($p['bajada'] !== '' ? '<p class="bajada">' . e($p['bajada']) . '</p>' : '') . '<p class="meta"><time datetime="' . e($p['fecha_publicacion']) . '">' . fecha($p['fecha_publicacion']) . '</time></p>';
    }
    if ($medio) {
        $srcset = Medios::srcset($medio);
        $html .= '<figure class="portada"><img src="' . e(Medios::url($medio['ruta'])) . '"' . ($srcset ? ' srcset="' . e($srcset) . '" sizes="(max-width: 900px) 100vw, 800px"' : '')
            . ' width="' . (int) $medio['ancho'] . '" height="' . (int) $medio['alto'] . '" alt="' . e($medio['alt']) . '" fetchpriority="high"></figure>';
    }
    /* [banner:N] dentro del texto muestra esa publicidad */
    $contenido = preg_replace_callback('/(?:<p>\s*)?\[banner:(\d+)\](?:\s*<\/p>)?/', fn ($m) => Bloques::publicidad([(int) $m[1]]), Contenido::paraMostrar($p['contenido']));
    $html .= '<div class="cuerpo">' . $contenido . '</div>';
    if ($p['etiquetas'] !== '') {
        $html .= '<p class="etiquetas">' . implode('', array_map(fn ($t) => '<a href="' . e(url('etiqueta/' . $t)) . '">#' . e($t) . '</a>', explode(',', $p['etiquetas']))) . '</p>';
    }
    $absoluta = origen() . Contenido::enlace($p);
    if ($esNoticia) {
        $html .= '<p class="compartir">Compartir: <a href="https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode($absoluta) . '" target="_blank" rel="noopener">Facebook</a>'
            . '<a href="https://wa.me/?text=' . rawurlencode($p['titulo'] . ' ' . $absoluta) . '" target="_blank" rel="noopener">WhatsApp</a>'
            . '<a href="https://twitter.com/intent/tweet?url=' . rawurlencode($absoluta) . '&amp;text=' . rawurlencode($p['titulo']) . '" target="_blank" rel="noopener">X</a></p>';
    }
    $html .= '</article>';

    if ($esNoticia && $categorias && $tipo !== null) {
        $relacionadas = Contenido::publicadas(['categoria' => $categorias[0]['id'], 'excluir' => [$p['id']]], 3);
        if ($relacionadas) {
            $html .= '<section class="relacionadas"><h2>También te puede interesar</h2><div class="rejilla-noticias">' . implode('', array_map('sitio_tarjeta', $relacionadas)) . '</div></section>';
        }
    }

    sitio_mostrar(['titulo' => $p['titulo'], 'descripcion' => $p['bajada'] ?: resumen($p['contenido']), 'contenido' => $html,
        'imagen' => $medio ? origen() . Medios::url($medio['ruta']) : '', 'canonica' => $absoluta,
        'editar' => $p, 'publicacion' => $tipo === null ? 0 : (int) $p['id'],'indexar' => $tipo !== null]);
}

function sitio_no_encontrado(): void
{
    http_response_code(404);
    sitio_mostrar(['titulo' => 'Página no encontrada', 'indexar' => false,
        'contenido' => '<header class="encabezado"><h1>Página no encontrada</h1><p>El contenido que buscas no existe o fue movido.</p><p><a href="' . e(url()) . '">Volver a la portada</a></p></header>']);
}

function sitio_mensaje(string $titulo, string $cuerpo): void
{
    sitio_mostrar(['titulo' => $titulo, 'indexar' => false, 'sin_lateral' => true, 'contenido' => '<div class="mensaje"><h1>' . e($titulo) . '</h1>' . $cuerpo . '</div>']);
}

/* ---------- Publicidad y lecturas ---------- */

function sitio_sumar_banner(int $id, string $columna): void
{
    $columna = $columna === 'clics' ? 'clics' : 'vistas';
    if (BD::valor('SELECT 1 FROM {banners} WHERE id = ?', [$id])) {
        BD::ejecutar("INSERT INTO {banner_estadisticas} (banner_id, dia, $columna) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE $columna = $columna + 1", [$id, date('Y-m-d')]);
    }
}

function es_robot(): bool
{
    return (bool) preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|curl|wget/i', $_SERVER['HTTP_USER_AGENT'] ?? 'bot');
}

/* Lo llama el navegador: así se cuenta aunque la página venga de la caché */
function sitio_contar(): never
{
    $origenPeticion = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin';
    if (es_post() && $origenPeticion === 'same-origin' && !es_robot() && !usuario_actual()) {
        if ($id = (int) post('p')) {
            BD::ejecutar('UPDATE {publicaciones} SET lecturas = lecturas + 1 WHERE id = ?', [$id]);
        }
        foreach (array_slice(array_unique(array_filter(array_map('intval', explode(',', post('v'))))), 0, 20) as $banner) {
            sitio_sumar_banner($banner, 'vistas');
        }
        if ($banner = (int) post('c')) {
            sitio_sumar_banner($banner, 'clics');
        }
    }
    http_response_code(204);
    exit;
}

function sitio_clic(int $id): never
{
    $destino = (string) BD::valor('SELECT enlace FROM {banners} WHERE id = ?', [$id]);
    if ($destino === '') {
        redirigir(url());
    }
    if (!es_robot() && !usuario_actual()) {
        sitio_sumar_banner($id, 'clics');
    }
    header('Cache-Control: no-store');
    redirigir($destino);
}

/* ---------- Suscripciones ---------- */

function sitio_suscribir(): void
{
    $correo = mb_strtolower(post('correo'));
    $lista = post('para_que');
    $respuesta = '<p>Revisa tu correo y confirma la suscripción con el enlace que te enviamos.</p>';
    if (post('web') !== '') {
        sitio_mensaje('¡Gracias!', $respuesta);
        return;
    }
    if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || !BD::valor('SELECT 1 FROM {listas} WHERE nombre = ?', [$lista])) {
        sitio_mensaje('No pudimos suscribirte', '<p>Revisa el correo escrito e inténtalo de nuevo.</p>');
        return;
    }
    if (!intento_permitido('suscribir|' . ip_cliente(), 5, 30)) {
        sitio_mensaje('Demasiadas solicitudes', '<p>Inténtalo más tarde.</p>');
        return;
    }
    $actual = BD::fila('SELECT * FROM {suscriptores} WHERE correo = ? AND para_que = ?', [$correo, $lista]);
    if (($actual['estado'] ?? '') !== 'activo') {
        require_once WR_RAIZ . '/app/nucleo/correo.php';
        $token = $actual['token'] ?? bin2hex(random_bytes(20));
        if ($actual) {
            BD::actualizar('suscriptores', ['estado' => 'pendiente', 'baja' => null], (int) $actual['id']);
        } else {
            BD::insertar('suscriptores', ['correo' => $correo, 'nombre' => mb_substr(post('nombre'), 0, 120), 'para_que' => $lista, 'token' => $token, 'creado' => ahora()]);
        }
        $enlace = e(Correo::url('confirmar/' . $token));
        Correo::enviar($correo, 'Confirma tu suscripción', Correo::plantilla('Confirma tu suscripción',
            '<p>Para recibir «' . e($lista) . '» confirma tu correo:</p><p><a href="' . $enlace . '">Confirmar suscripción</a></p><p>Si no la pediste, ignora este mensaje.</p>'));
    }
    sitio_mensaje('¡Casi listo!', $respuesta);
}

function sitio_confirmar(string $token): void
{
    $s = BD::fila('SELECT * FROM {suscriptores} WHERE token = ?', [$token]);
    if (!$s || $s['estado'] === 'baja') {
        sitio_mensaje('Enlace no válido', '<p>Vuelve a suscribirte desde el sitio.</p>');
        return;
    }
    if ($s['estado'] === 'pendiente') {
        BD::actualizar('suscriptores', ['estado' => 'activo', 'confirmado' => ahora()], (int) $s['id']);
    }
    sitio_mensaje('Suscripción confirmada', '<p>Desde ahora recibirás «' . e($s['para_que']) . '».</p>');
}

/* El GET solo pregunta (los antivirus abren enlaces); la baja se hace con POST */
function sitio_baja(string $token): void
{
    $s = BD::fila('SELECT * FROM {suscriptores} WHERE token = ?', [$token]);
    if (!$s) {
        sitio_mensaje('Enlace no válido', '<p>No encontramos esa suscripción.</p>');
        return;
    }
    if (es_post()) {
        BD::actualizar('suscriptores', ['estado' => 'baja', 'baja' => ahora()], (int) $s['id']);
        sitio_mensaje('Suscripción cancelada', '<p>No volverás a recibir «' . e($s['para_que']) . '».</p>');
        return;
    }
    sitio_mensaje('Cancelar suscripción', '<p>¿Dejar de recibir «' . e($s['para_que']) . '» en ' . e($s['correo']) . '?</p>'
        . '<form method="post" action="' . e(url('baja/' . $token)) . '"><button class="boton">Sí, darme de baja</button></form>');
}

/* Envío programado: llamar desde el cron del hosting */
function sitio_tareas(string $clave): never
{
    header('Content-Type: text/plain; charset=utf-8');
    if ($clave === '' || !hash_equals(Ajustes::obtener('clave_tareas'), $clave)) {
        http_response_code(404);
        exit('No encontrado');
    }
    require_once WR_RAIZ . '/app/modulos/boletines.php';
    $r = Boletines::procesar(50);
    exit("Enviados: {$r['enviados']}. Errores: {$r['errores']}. Pendientes: {$r['pendientes']}.\n");
}

/* ---------- RSS y mapa del sitio ---------- */

function sitio_xml(string $cual): void
{
    header('Content-Type: application/xml; charset=utf-8');
    $x = fn (string $t) => htmlspecialchars($t, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    echo '<?xml version="1.0" encoding="UTF-8"?>';
    if ($cual === 'rss') {
        echo '<rss version="2.0"><channel><title>' . $x(Ajustes::obtener('nombre_sitio')) . '</title><link>' . $x(origen() . url()) . '</link><description>' . $x(Ajustes::obtener('lema')) . '</description>';
        foreach (Contenido::publicadas([], 20) as $p) {
            $enlace = $x(origen() . Contenido::enlace($p));
            echo '<item><title>' . $x($p['titulo']) . "</title><link>$enlace</link><guid>$enlace</guid><description>" . $x($p['bajada']) . '</description><pubDate>' . date(DATE_RSS, strtotime($p['fecha_publicacion'])) . '</pubDate></item>';
        }
        echo '</channel></rss>';
        return;
    }
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>' . $x(origen() . url()) . '</loc></url>';
    foreach (Contenido::categorias() as $c) {
        echo '<url><loc>' . $x(origen() . url('categoria/' . $c['slug'])) . '</loc></url>';
    }
    $filas = BD::filas("SELECT tipo, slug, actualizado FROM {publicaciones} WHERE estado = 'publicada' AND fecha_publicacion <= ? ORDER BY fecha_publicacion DESC LIMIT 5000", [ahora()]);
    foreach ($filas as $p) {
        echo '<url><loc>' . $x(origen() . Contenido::enlace($p)) . '</loc><lastmod>' . date('Y-m-d', strtotime($p['actualizado'])) . '</lastmod></url>';
    }
    echo '</urlset>';
}
