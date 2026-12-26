<?php
/* Diseño: plantilla y apariencia. */
declare(strict_types=1);

function panel_diseno(array $partes): void
{
    if (es_post()) {
        diseno_guardar();
    }

    $plantillas = '';
    foreach (glob(WR_RAIZ . '/plantillas/*/plantilla.json') as $archivo) {
        $clave = basename(dirname($archivo));
        $info = json_decode((string) file_get_contents($archivo), true) ?: [];
        $plantillas .= '<label class="plantilla-opcion"><input type="radio" name="plantilla" value="' . e($clave) . '"' . (Ajustes::obtener('plantilla') === $clave ? ' checked' : '') . '>'
            . '<span><strong>' . e($info['nombre'] ?? $clave) . '</strong><small>' . e($info['descripcion'] ?? '') . '</small></span></label>';
    }
    $color = fn (string $n, string $defecto) => '<div class="campo c-3"><label>' . ['color_primario' => 'Color principal', 'color_secundario' => 'Color del pie', 'color_cabecera' => 'Color de la cabecera'][$n] . '</label>'
        . '<input class="control" type="color" name="' . $n . '" value="' . e(Ajustes::obtener($n) ?: $defecto) . '">'
        . '<label class="casilla"><input type="checkbox" name="usar_' . $n . '" value="1"' . (Ajustes::obtener($n) ? ' checked' : '') . '> Usar este color</label></div>';
    $logo = Ajustes::obtener('logo') ? BD::fila('SELECT * FROM {medios} WHERE id = ?', [(int) Ajustes::obtener('logo')]) : null;

    $medida = fn (string $n, string $texto, int $min, int $max, int $defecto) => '<div class="campo c-3"><label>' . $texto . '</label><input class="control" type="number" name="' . $n . '" min="' . $min . '" max="' . $max . '" value="' . ((int) Ajustes::obtener($n) ?: $defecto) . '"></div>';
    $svg = Ajustes::obtener('logo_svg');

    $html = '<form class="tarjeta" method="post" enctype="multipart/form-data">' . campo_csrf() . '<input type="hidden" name="accion" value="apariencia"><div class="tarjeta-titulo"><h2>Plantilla y apariencia</h2></div>'
        . '<div class="plantillas">' . $plantillas . '</div><div class="campos">' . $color('color_primario', '#1d4ed8') . $color('color_secundario', '#111827') . $color('color_cabecera', '#a32cec')
        .'<div class="campo c-3"><label>Letra de los títulos</label><select class="control" name="fuente">' . opciones_select(['' => 'La de la plantilla', 'serif' => 'Clásica (con serifa)', 'sans' => 'Moderna', 'redonda' => 'Amigable'], Ajustes::obtener('fuente')) . '</select></div>'
        /* Fila del logo: en las cuatro columnas el control va justo bajo el título y la vista previa debajo */
        . '<div class="campo c-3"><label>Logo</label><input type="hidden" name="logo" id="imagen_id" value="' . e(Ajustes::obtener('logo')) . '">'
        . '<div class="fila fila-control"><button type="button" class="btn btn-blanco btn-s" data-portada>Elegir</button><button type="button" class="btn btn-blanco btn-s" data-quitar-portada>Quitar</button></div>'
        . '<div id="vista-portada">' . ($logo ? '<img src="' . e(Medios::direccion($logo, 'miniatura')) . '" alt="">' : '') . '</div></div>'
        . '<div class="campo c-3"><label>Logo en SVG</label><input class="control" type="file" name="logo_svg" accept=".svg,image/svg+xml">'
        . ($svg ? '<img class="vista-logo" src="data:image/svg+xml;base64,' . base64_encode($svg) . '" alt="Logo SVG actual"><label class="casilla"><input type="checkbox" name="quitar_svg" value="1"> Quitar el SVG</label>' : '')
        . '<p class="nota">Si hay un SVG, se usa en lugar de la imagen.</p></div>'
        . $medida('logo_alto', 'Alto logo en computador (px)', 30, 200, 64)
        . $medida('logo_alto_movil', 'Alto logo en celular (px)', 20, 120, 44)
        . '<div class="campo c-12"><label>Texto del pie</label><input class="control" name="texto_pie" value="' . e(Ajustes::obtener('texto_pie')) . '"></div></div>'
        . '<div class="barra-guardar"><button class="btn">Guardar apariencia</button></div></form>';

    panel_vista('Diseño', $html, 'diseno', ['editor' => true]);
}

/* El logo solo se muestra dentro de <img> (ahí un SVG no ejecuta código); igual se le quita lo activo */
function diseno_limpiar_svg(string $contenido): ?string
{
    if (stripos($contenido, '<!ENTITY') !== false) {
        return null;
    }
    $doc = new DOMDocument();
    $previo = libxml_use_internal_errors(true);
    $ok = $doc->loadXML($contenido, LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($previo);
    if (!$ok || $doc->documentElement->localName !== 'svg') {
        return null;
    }
    foreach (iterator_to_array($doc->getElementsByTagName('*')) as $nodo) {
        if (in_array(strtolower($nodo->localName), ['script', 'foreignobject'], true)) {
            $nodo->parentNode?->removeChild($nodo);
            continue;
        }
        foreach (iterator_to_array($nodo->attributes) as $atributo) {
            $nombre = strtolower($atributo->localName);
            if (str_starts_with($nombre, 'on') || ($nombre === 'href' && !preg_match('~^\s*(#|data:image/)~i', $atributo->value))) {
                $nodo->removeAttributeNode($atributo);
            }
        }
    }
    $svg = (string) $doc->saveXML($doc->documentElement);
    return str_contains($svg, 'http://www.w3.org/2000/svg') ? $svg : preg_replace('/<svg\b/', '<svg xmlns="http://www.w3.org/2000/svg"', $svg, 1);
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
        foreach (['color_primario', 'color_secundario', 'color_cabecera'] as $c) {
            $valores[$c] = post("usar_$c") === '1' && preg_match('/^#[0-9a-f]{6}$/i', post($c)) ? post($c) : '';
        }
        $valores['logo_alto'] = (string) max(30, min(200, (int) post('logo_alto') ?: 64));
        $valores['logo_alto_movil'] = (string) max(20, min(120, (int) post('logo_alto_movil') ?: 44));
        if (post('quitar_svg') === '1') {
            $valores['logo_svg'] = '';
        }
        $archivo = $_FILES['logo_svg'] ?? null;
        if ($archivo && $archivo['error'] !== UPLOAD_ERR_NO_FILE) {
            $svg = $archivo['error'] === UPLOAD_ERR_OK && $archivo['size'] <= 500000 && is_uploaded_file($archivo['tmp_name'])
                ? diseno_limpiar_svg((string) file_get_contents($archivo['tmp_name'])) : null;
            if ($svg === null) {
                volver('diseno', 'El logo debe ser un archivo SVG válido de hasta 500 KB.', 'error');
            }
            $valores['logo_svg'] = $svg;
        }
        Ajustes::guardar($valores);
        Cache::limpiar();
        volver('diseno', 'Apariencia actualizada.');
    }
    volver('diseno');
}
