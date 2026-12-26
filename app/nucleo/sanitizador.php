<?php
/* Limpia el HTML del editor dejando solo etiquetas, atributos y estilos permitidos. */
declare(strict_types=1);

final class Sanitizador
{
    private const ETIQUETAS = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'sub', 'sup', 'mark', 'small', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li',
        'blockquote', 'a', 'img', 'figure', 'figcaption', 'table', 'caption', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th', 'colgroup', 'col',
        'div', 'span', 'hr', 'pre', 'code', 'video', 'source', 'audio', 'iframe'];

    /* Estas se eliminan junto con su contenido; las demás desconocidas conservan el texto */
    private const BORRAR = ['script', 'style', 'noscript', 'template', 'object', 'embed', 'applet', 'form', 'input', 'button', 'select', 'textarea', 'svg', 'math', 'head', 'meta', 'link', 'title', 'base'];

    private const ATRIBUTOS = [
        '*' => ['style', 'class', 'title'],
        'a' => ['href', 'target', 'rel'],
        'img' => ['src', 'srcset', 'sizes', 'alt', 'width', 'height'],
        'video' => ['src', 'poster', 'controls', 'preload', 'width', 'height'],
        'audio' => ['src', 'controls', 'preload'],
        'source' => ['src', 'type'],
        'iframe' => ['src', 'width', 'height', 'allowfullscreen'],
        'td' => ['colspan', 'rowspan'], 'th' => ['colspan', 'rowspan', 'scope'], 'col' => ['span'], 'ol' => ['start', 'type'],
    ];

    private const ESTILOS = ['text-align', 'color', 'background-color', 'font-size', 'font-family', 'font-weight', 'font-style', 'text-decoration',
        'width', 'height', 'max-width', 'margin', 'margin-left', 'margin-right', 'margin-top', 'margin-bottom', 'padding', 'float', 'display',
        'border', 'border-collapse', 'border-color', 'border-width', 'border-style', 'line-height', 'vertical-align', 'list-style-type'];

    private const MARCOS = '~^https://(www\.youtube\.com/embed/|www\.youtube-nocookie\.com/embed/|player\.vimeo\.com/video/|www\.google\.com/maps/embed)~';

    public static function limpiar(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }
        $previo = libxml_use_internal_errors(true);
        $documento = new DOMDocument();
        $documento->loadHTML('<?xml encoding="utf-8"?><!DOCTYPE html><html><body>' . $html . '</body></html>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previo);
        $cuerpo = $documento->getElementsByTagName('body')->item(0);
        if ($cuerpo === null) {
            return '';
        }
        self::recorrer($cuerpo);
        $salida = '';
        foreach ($cuerpo->childNodes as $hijo) {
            $salida .= $documento->saveHTML($hijo);
        }
        /* saveHTML codifica las llaves de {medios}/ dentro de las direcciones */
        return trim(str_replace('%7Bmedios%7D', '{medios}', $salida));
    }

    private static function recorrer(DOMNode $padre): void
    {
        foreach (iterator_to_array($padre->childNodes) as $nodo) {
            if ($nodo instanceof DOMText && !($nodo instanceof DOMCdataSection)) {
                continue;
            }
            if (!$nodo instanceof DOMElement) {
                $padre->removeChild($nodo);
                continue;
            }
            $etiqueta = strtolower($nodo->nodeName);
            if (in_array($etiqueta, self::BORRAR, true)) {
                $padre->removeChild($nodo);
                continue;
            }
            self::recorrer($nodo);
            if ($etiqueta === 'h1') {
                $nuevo = $nodo->ownerDocument->createElement('h2');
                while ($nodo->firstChild) {
                    $nuevo->appendChild($nodo->firstChild);
                }
                $padre->replaceChild($nuevo, $nodo);
                continue;
            }
            if (!in_array($etiqueta, self::ETIQUETAS, true)) {
                while ($nodo->firstChild) {
                    $padre->insertBefore($nodo->firstChild, $nodo);
                }
                $padre->removeChild($nodo);
                continue;
            }
            self::atributos($nodo, $etiqueta);
            $sinOrigen = ($etiqueta === 'iframe' || $etiqueta === 'img') && !$nodo->hasAttribute('src');
            if ($sinOrigen) {
                $padre->removeChild($nodo);
            }
        }
    }

    private static function atributos(DOMElement $nodo, string $etiqueta): void
    {
        $permitidos = array_merge(self::ATRIBUTOS['*'], self::ATRIBUTOS[$etiqueta] ?? []);
        foreach (iterator_to_array($nodo->attributes) as $atributo) {
            $nombre = strtolower($atributo->nodeName);
            $valor = trim($atributo->nodeValue ?? '');
            $valido = in_array($nombre, $permitidos, true);
            if ($valido && in_array($nombre, ['href', 'src', 'poster'], true)) {
                $valido = $etiqueta === 'iframe' ? (bool) preg_match(self::MARCOS, $valor) : self::direccionSegura($valor);
            }
            if ($valido && $nombre === 'srcset') {
                foreach (explode(',', $valor) as $parte) {
                    $valido = $valido && self::direccionSegura(strtok(trim($parte), ' ') ?: '');
                }
            }
            if ($valido && $nombre === 'style') {
                $valor = self::estilos($valor);
                $valido = $valor !== '';
                $nodo->setAttribute('style', $valor);
            }
            if ($valido && $nombre === 'class') {
                $clases = array_filter(preg_split('/\s+/', $valor), fn ($c) => preg_match('/^[a-z0-9_-]+$/i', $c) && !str_starts_with($c, 'Mso'));
                $valido = (bool) $clases;
                $nodo->setAttribute('class', implode(' ', $clases));
            }
            if (!$valido) {
                $nodo->removeAttribute($atributo->nodeName);
            }
        }
        if ($etiqueta === 'a' && $nodo->getAttribute('target') === '_blank') {
            $nodo->setAttribute('rel', 'noopener');
        }
        if ($etiqueta === 'img') {
            $nodo->setAttribute('loading', 'lazy');
        }
    }

    public static function direccionSegura(string $valor): bool
    {
        $limpio = preg_replace('/[\x00-\x20]+/', '', $valor);
        if ($limpio === '') {
            return false;
        }
        if (preg_match('~^([a-z][a-z0-9+.\-]*):~i', $limpio, $m)) {
            return in_array(strtolower($m[1]), ['http', 'https', 'mailto', 'tel'], true);
        }
        return true;
    }

    private static function estilos(string $texto): string
    {
        $salida = [];
        foreach (explode(';', $texto) as $regla) {
            [$propiedad, $valor] = array_pad(explode(':', $regla, 2), 2, '');
            $propiedad = strtolower(trim($propiedad));
            $valor = trim($valor);
            if ($valor !== '' && in_array($propiedad, self::ESTILOS, true) && !preg_match('/url\s*\(|expression|javascript|[\\\\<>@]/i', $valor)) {
                $salida[] = "$propiedad: $valor";
            }
        }
        return implode('; ', $salida);
    }
}
