<?php
/* Caché de páginas completas en disco. No depende del resto del sistema. */
declare(strict_types=1);

final class Cache
{
    private const DURACION = 300;

    private static function carpeta(): string
    {
        return WR_RAIZ . '/almacen/cache';
    }

    /* Devuelve el archivo que corresponde a la petición, o null si no se puede cachear */
    private static function archivo(): ?string
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || isset($_COOKIE['wr_panel'])) {
            return null;
        }
        foreach ($_GET as $clave => $valor) {
            if (!in_array($clave, ['ruta', 'pagina'], true) || !is_string($valor) || ($clave === 'pagina' && !ctype_digit($valor))) {
                return null;
            }
        }
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        $llave = ($https ? 's' : '') . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '');
        return self::carpeta() . '/' . md5($llave) . '.html';
    }

    public static function servir(): void
    {
        $archivo = self::archivo();
        if ($archivo === null || !is_file($archivo) || filemtime($archivo) < time() - self::DURACION) {
            return;
        }
        $modificado = filemtime($archivo);
        $etag = '"' . md5($archivo . $modificado) . '"';
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-cache');
        header('ETag: ' . $etag);
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('X-Cache: acierto');
        if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
            http_response_code(304);
            exit;
        }
        readfile($archivo);
        exit;
    }

    public static function guardar(string $html): void
    {
        $archivo = self::archivo();
        if ($archivo === null || http_response_code() !== 200) {
            return;
        }
        if (!is_dir(self::carpeta()) && !@mkdir(self::carpeta(), 0755, true)) {
            return;
        }
        $temporal = $archivo . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($temporal, $html) !== false) {
            @rename($temporal, $archivo);
        }
    }

    public static function limpiar(): void
    {
        foreach (glob(self::carpeta() . '/*.html*') ?: [] as $archivo) {
            @unlink($archivo);
        }
    }
}
