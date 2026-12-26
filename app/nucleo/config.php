<?php
/* Configuración del servidor (config/config.php) y ajustes del sitio (tabla ajustes). */
declare(strict_types=1);

final class Config
{
    private static ?array $datos = null;

    public static function archivo(): string
    {
        return WR_RAIZ . '/config/config.php';
    }

    private static function datos(): array
    {
        if (self::$datos === null) {
            self::$datos = is_file(self::archivo()) ? (array) require self::archivo() : [];
        }
        return self::$datos;
    }

    public static function instalado(): bool
    {
        return is_file(self::archivo()) && isset(self::datos()['bd']);
    }

    public static function obtener(string $clave, mixed $defecto = null): mixed
    {
        return self::datos()[$clave] ?? $defecto;
    }

    public static function zona(): string
    {
        $zona = (string) self::obtener('zona_horaria', 'America/Santiago');
        return in_array($zona, timezone_identifiers_list(DateTimeZone::ALL_WITH_BC), true) ? $zona : 'America/Santiago';
    }

    public static function guardar(array $cambios): void
    {
        $datos = array_merge(self::datos(), $cambios);
        $codigo = "<?php\n/* Generado por Web Redacta. No subir a repositorios: contiene claves. */\nreturn " . var_export($datos, true) . ";\n";
        $temporal = self::archivo() . '.tmp.php';
        if (file_put_contents($temporal, $codigo) === false || !rename($temporal, self::archivo())) {
            throw new RuntimeException('No se pudo escribir en la carpeta config/. Revisa sus permisos.');
        }
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate(self::archivo(), true);
        }
        self::$datos = $datos;
    }
}

final class Ajustes
{
    private static ?array $datos = null;

    private const DEFECTO = [
        'nombre_sitio' => 'Mi sitio', 'lema' => '', 'url_sitio' => '', 'plantilla' => 'diario',
        'logo' => '', 'logo_alto' => '64', 'logo_alto_movil' => '44', 'texto_pie' => '', 'color_primario' => '', 'color_secundario' => '', 'color_cabecera' => '', 'fuente' => '',
        'por_pagina' => '12', 'imagen_ancho' => '1200', 'imagen_calidad' => '82', 'video_mb' => '50', 'archivo_mb' => '15',
        'mantenimiento' => '0', 'facebook' => '', 'instagram' => '', 'x' => '', 'youtube' => '',
        'correo_modo' => 'archivo', 'smtp_servidor' => '', 'smtp_puerto' => '587', 'smtp_usuario' => '', 'smtp_clave' => '',
        'smtp_seguridad' => 'tls', 'correo_remitente' => '', 'correo_por_hora' => '200',
    ];

    public static function obtener(string $nombre): string
    {
        if (self::$datos === null) {
            self::$datos = self::DEFECTO;
            foreach (BD::filas('SELECT nombre, valor FROM {ajustes}') as $fila) {
                self::$datos[$fila['nombre']] = (string) $fila['valor'];
            }
        }
        return (string) (self::$datos[$nombre] ?? '');
    }

    public static function guardar(array $valores): void
    {
        foreach ($valores as $nombre => $valor) {
            BD::ejecutar('INSERT INTO {ajustes} (nombre, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)', [$nombre, $valor]);
        }
        self::$datos = null;
    }
}
