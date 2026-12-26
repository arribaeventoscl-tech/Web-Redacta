<?php
/* Sesión del panel, token antifalsificación, límite de intentos y cabeceras. */
declare(strict_types=1);

function sesion_iniciar(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('wr_panel');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => ruta_base() . '/',
        'secure' => str_starts_with(origen(), 'https'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    session_start();
}

function token_csrf(): string
{
    sesion_iniciar();
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function campo_csrf(): string
{
    return '<input type="hidden" name="csrf" value="' . e(token_csrf()) . '">';
}

function exigir_csrf(): void
{
    $recibido = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? '';
    if (!is_string($recibido) || !hash_equals(token_csrf(), $recibido)) {
        http_response_code(403);
        /* También ocurre cuando los archivos superan post_max_size y PHP descarta todo */
        exit(pagina_simple('Solicitud no válida', '<p>La sesión expiró o el archivo enviado es demasiado grande. Vuelve atrás, recarga la página e inténtalo de nuevo.</p>'));
    }
}

function ip_cliente(): string
{
    return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);
}

/* Límite de intentos: devuelve false cuando se superó el máximo en la ventana de tiempo */
function intento_permitido(string $clave, int $maximo = 5, int $minutos = 15): bool
{
    $clave = hash('sha256', $clave);
    BD::ejecutar('DELETE FROM {intentos} WHERE momento < ?', [date('Y-m-d H:i:s', time() - 86400)]);
    $usados = (int) BD::valor('SELECT COUNT(*) FROM {intentos} WHERE clave = ? AND momento > ?', [$clave, date('Y-m-d H:i:s', time() - $minutos * 60)]);
    if ($usados >= $maximo) {
        return false;
    }
    BD::insertar('intentos', ['clave' => $clave, 'momento' => ahora()]);
    return true;
}

function intentos_olvidar(string $clave): void
{
    BD::ejecutar('DELETE FROM {intentos} WHERE clave = ?', [hash('sha256', $clave)]);
}

function cabeceras_seguridad(bool $panel = false): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header_remove('X-Powered-By');
    if ($panel) {
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex, nofollow');
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob: https:; "
            . "media-src 'self' https:; font-src 'self' data:; frame-src 'self' https://www.youtube-nocookie.com https://www.youtube.com https://player.vimeo.com; "
            . "object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
    }
}

function usuario_actual(): ?array
{
    static $usuario = false;
    if ($usuario === false) {
        $usuario = null;
        if (isset($_COOKIE['wr_panel'])) {
            sesion_iniciar();
            if (!empty($_SESSION['usuario_id'])) {
                $fila = BD::fila('SELECT id, nombre, correo, rol, clave_hash FROM {usuarios} WHERE id = ? AND activo = 1', [$_SESSION['usuario_id']]);
                /* Si la clave cambió en otra parte, esta sesión deja de valer */
                if ($fila && hash_equals($_SESSION['huella'] ?? '', hash('sha256', $fila['clave_hash']))) {
                    unset($fila['clave_hash']);
                    $usuario = $fila;
                }
            }
        }
    }
    return $usuario;
}

function iniciar_sesion_usuario(array $usuario): void
{
    sesion_iniciar();
    session_regenerate_id(true);
    $_SESSION = ['usuario_id' => (int) $usuario['id'], 'huella' => hash('sha256', $usuario['clave_hash'])];
    BD::actualizar('usuarios', ['ultimo_ingreso' => ahora()], (int) $usuario['id']);
}

function es_administrador(): bool
{
    return (usuario_actual()['rol'] ?? '') === 'administrador';
}

function registrar_actividad(string $accion, string $detalle = ''): void
{
    BD::insertar('actividad', [
        'usuario_id' => usuario_actual()['id'] ?? null, 'accion' => $accion,
        'detalle' => mb_substr($detalle, 0, 250), 'ip' => ip_cliente(), 'creado' => ahora(),
    ]);
}
