<?php
/* Biblioteca de medios: sanea y optimiza lo que se sube. */
declare(strict_types=1);

final class Medios
{
    private const ARCHIVOS = [
        'pdf' => ['application/pdf'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
        'mp3' => ['audio/mpeg'],
    ];

    public static function url(string $ruta): string
    {
        return ruta_base() . '/medios/' . $ruta;
    }

    public static function variantes(array $medio): array
    {
        return json_decode((string) ($medio['variantes'] ?? ''), true) ?: [];
    }

    /* Dirección de una imagen: 'miniatura', 'media' o la principal */
    public static function direccion(array $medio, string $tamano = ''): string
    {
        return self::url(self::variantes($medio)[$tamano]['ruta'] ?? $medio['ruta']);
    }

    public static function srcset(array $medio): string
    {
        $partes = [];
        foreach (self::variantes($medio) as $v) {
            $partes[] = self::url($v['ruta']) . ' ' . (int) $v['ancho'] . 'w';
        }
        if ($partes && $medio['ancho']) {
            $partes[] = self::url($medio['ruta']) . ' ' . (int) $medio['ancho'] . 'w';
        }
        return implode(', ', $partes);
    }

    /* Recibe un elemento de $_FILES y devuelve el registro creado */
    public static function subir(array $archivo, int $usuarioId, string $alt = ''): array
    {
        $error = $archivo['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($error !== UPLOAD_ERR_OK) {
            throw new RuntimeException(in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? 'El archivo supera el máximo que permite el hosting (' . ini_get('upload_max_filesize') . ').'
                : 'No se pudo recibir el archivo.');
        }
        if (!is_uploaded_file($archivo['tmp_name'])) {
            throw new RuntimeException('Archivo no válido.');
        }
        return self::incorporar($archivo['tmp_name'], (string) $archivo['name'], $usuarioId, $alt);
    }

    public static function incorporar(string $origen, string $nombreOriginal, int $usuarioId, string $alt = ''): array
    {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($origen) ?: '';
        $extension = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));
        $base = slug(pathinfo($nombreOriginal, PATHINFO_FILENAME), 60) . '-' . bin2hex(random_bytes(4));
        $carpeta = date('Y/m');
        $destino = WR_RAIZ . '/medios/' . $carpeta;
        if (!is_dir($destino) && !mkdir($destino, 0755, true)) {
            throw new RuntimeException('No se pudo crear la carpeta en medios/. Revisa los permisos.');
        }

        $datos = ['nombre' => mb_substr($nombreOriginal, 0, 190), 'alt' => mb_substr($alt, 0, 190), 'usuario_id' => $usuarioId ?: null, 'creado' => ahora()];

        if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
            $datos += self::imagen($origen, $mime, $carpeta, $base);
        } elseif (in_array($mime, ['video/mp4', 'video/webm'], true)) {
            $datos += self::copiar($origen, "$carpeta/$base." . ($mime === 'video/mp4' ? 'mp4' : 'webm'), 'video', $mime, (int) Ajustes::obtener('video_mb'));
        } elseif (isset(self::ARCHIVOS[$extension]) && in_array($mime, self::ARCHIVOS[$extension], true)) {
            $datos += self::copiar($origen, "$carpeta/$base.$extension", 'archivo', $mime, (int) Ajustes::obtener('archivo_mb'));
        } else {
            throw new RuntimeException('Formato no permitido. Se aceptan imágenes JPG, PNG, WebP o GIF; videos MP4 o WebM; y archivos PDF, Word, Excel, PowerPoint o MP3.');
        }

        $datos['id'] = BD::insertar('medios', $datos);
        return $datos;
    }

    private static function copiar(string $origen, string $ruta, string $tipo, string $mime, int $maximoMb): array
    {
        $peso = (int) filesize($origen);
        if ($peso > $maximoMb * 1048576) {
            throw new RuntimeException("El archivo pesa " . peso_archivo($peso) . " y el máximo es $maximoMb MB." . ($tipo === 'video' ? ' Súbelo a YouTube o Vimeo e insértalo por enlace.' : ''));
        }
        if (!copy($origen, WR_RAIZ . '/medios/' . $ruta)) {
            throw new RuntimeException('No se pudo guardar el archivo.');
        }
        return ['tipo' => $tipo, 'ruta' => $ruta, 'variantes' => '', 'mime' => $mime, 'peso' => $peso, 'ancho' => 0, 'alto' => 0];
    }

    /* Reduce, corrige la orientación y quita metadatos. El original no se conserva. */
    private static function imagen(string $origen, string $mime, string $carpeta, string $base): array
    {
        if (!extension_loaded('gd')) {
            throw new RuntimeException('El hosting no tiene la extensión GD de PHP, necesaria para procesar imágenes.');
        }
        $info = getimagesize($origen);
        if (!$info || $info[0] * $info[1] > 40000000) {
            throw new RuntimeException('La imagen está dañada o es demasiado grande (máximo 40 megapíxeles).');
        }
        /* Un GIF animado perdería la animación al procesarlo */
        if ($mime === 'image/gif' && preg_match_all('/\x21\xF9\x04.{4}\x00[\x2C\x21]/s', (string) file_get_contents($origen)) > 1) {
            return ['ancho' => $info[0], 'alto' => $info[1]] + self::copiar($origen, "$carpeta/$base.gif", 'imagen', $mime, (int) Ajustes::obtener('archivo_mb'));
        }
        self::memoria('512M');
        $imagen = match ($mime) {
            'image/jpeg' => imagecreatefromjpeg($origen),
            'image/png' => imagecreatefrompng($origen),
            'image/webp' => imagecreatefromwebp($origen),
            default => imagecreatefromgif($origen),
        };
        if (!$imagen) {
            throw new RuntimeException('No se pudo leer la imagen.');
        }
        imagepalettetotruecolor($imagen);
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $giro = match ((int) (@exif_read_data($origen)['Orientation'] ?? 1)) { 3 => 180, 6 => -90, 8 => 90, default => 0 };
            if ($giro) {
                $imagen = imagerotate($imagen, $giro, 0);
            }
        }

        $webp = function_exists('imagewebp');
        $transparente = in_array($mime, ['image/png', 'image/webp', 'image/gif'], true);
        $extension = $webp ? 'webp' : ($transparente ? 'png' : 'jpg');
        $calidad = max(50, min(95, (int) Ajustes::obtener('imagen_calidad')));

        $escribir = function (int $anchoMaximo, string $sufijo) use ($imagen, $carpeta, $base, $extension, $calidad): array {
            $ancho = imagesx($imagen);
            $alto = imagesy($imagen);
            $nuevoAncho = min($ancho, $anchoMaximo);
            $nuevoAlto = max(1, (int) round($alto * $nuevoAncho / $ancho));
            $copia = imagecreatetruecolor($nuevoAncho, $nuevoAlto);
            imagealphablending($copia, false);
            imagesavealpha($copia, true);
            imagecopyresampled($copia, $imagen, 0, 0, 0, 0, $nuevoAncho, $nuevoAlto, $ancho, $alto);
            $ruta = "$carpeta/$base$sufijo.$extension";
            $archivo = WR_RAIZ . '/medios/' . $ruta;
            $ok = match ($extension) {
                'webp' => imagewebp($copia, $archivo, $calidad),
                'png' => imagepng($copia, $archivo, 7),
                default => imagejpeg($copia, $archivo, $calidad),
            };
            if (!$ok) {
                throw new RuntimeException('No se pudo guardar la imagen optimizada.');
            }
            return ['ruta' => $ruta, 'ancho' => $nuevoAncho, 'alto' => $nuevoAlto];
        };

        $principal = $escribir(max(600, (int) Ajustes::obtener('imagen_ancho')), '');
        $variantes = [];
        foreach (['miniatura' => 400, 'media' => 800] as $nombre => $ancho) {
            if ($principal['ancho'] > $ancho) {
                $variantes[$nombre] = $escribir($ancho, "-$ancho");
            }
        }
        $peso = (int) filesize(WR_RAIZ . '/medios/' . $principal['ruta']);
        return ['tipo' => 'imagen', 'ruta' => $principal['ruta'], 'ancho' => $principal['ancho'], 'alto' => $principal['alto'],
            'variantes' => $variantes ? json_encode($variantes, JSON_UNESCAPED_SLASHES) : '', 'mime' => 'image/' . ($extension === 'jpg' ? 'jpeg' : $extension), 'peso' => $peso];
    }

    private static function memoria(string $minimo): void
    {
        $actual = (string) ini_get('memory_limit');
        $bytes = fn (string $v) => (int) $v * (['K' => 1024, 'M' => 1048576, 'G' => 1073741824][strtoupper(substr($v, -1))] ?? 1);
        if ($actual !== '-1' && $bytes($actual) < $bytes($minimo)) {
            @ini_set('memory_limit', $minimo);
        }
    }

    public static function eliminar(int $id): void
    {
        $medio = BD::fila('SELECT * FROM {medios} WHERE id = ?', [$id]);
        if (!$medio) {
            return;
        }
        $rutas = array_merge([$medio['ruta']], array_column(self::variantes($medio), 'ruta'));
        foreach ($rutas as $ruta) {
            @unlink(WR_RAIZ . '/medios/' . $ruta);
        }
        BD::ejecutar('UPDATE {publicaciones} SET imagen_id = NULL WHERE imagen_id = ?', [$id]);
        BD::eliminar('medios', $id);
    }
}
