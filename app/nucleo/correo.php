<?php
/* Núcleo de correo: SMTP, mail() del hosting o archivo (para probar sin enviar). */
declare(strict_types=1);

require_once WR_RAIZ . '/app/librerias/PHPMailer/Exception.php';
require_once WR_RAIZ . '/app/librerias/PHPMailer/PHPMailer.php';
require_once WR_RAIZ . '/app/librerias/PHPMailer/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;

final class Correo
{
    public static string $ultimoError = '';

    /* Dirección completa usando la del sitio configurada en los ajustes */
    public static function url(string $ruta): string
    {
        $base = rtrim(Ajustes::obtener('url_sitio') ?: origen() . ruta_base(), '/');
        return $base . substr(url($ruta), strlen(ruta_base()));
    }

    public static function enviar(string $para, string $asunto, string $html, array $cabeceras = []): bool
    {
        self::$ultimoError = '';
        $modo = Ajustes::obtener('correo_modo');
        $remitente = Ajustes::obtener('correo_remitente') ?: 'no-responder@' . (parse_url(Ajustes::obtener('url_sitio'), PHP_URL_HOST) ?: 'localhost');
        try {
            $correo = new PHPMailer(true);
            $correo->CharSet = 'UTF-8';
            $correo->setFrom($remitente, Ajustes::obtener('nombre_sitio'));
            $correo->addAddress($para);
            $correo->Subject = $asunto;
            $correo->isHTML(true);
            $correo->Body = $html;
            $correo->AltBody = trim(html_entity_decode(strip_tags(preg_replace(['~<a[^>]+href="([^"]+)"[^>]*>(.*?)</a>~s', '~</(p|h\d|li|div|tr)>~'], ['$2: $1', "$0\n"], $html)), ENT_QUOTES, 'UTF-8'));
            foreach ($cabeceras as $nombre => $valor) {
                $correo->addCustomHeader($nombre, $valor);
            }
            if ($modo === 'smtp') {
                $correo->isSMTP();
                $correo->Host = Ajustes::obtener('smtp_servidor');
                $correo->Port = (int) Ajustes::obtener('smtp_puerto');
                $correo->Timeout = 15;
                $usuario = Ajustes::obtener('smtp_usuario');
                if ($usuario !== '') {
                    $correo->SMTPAuth = true;
                    $correo->Username = $usuario;
                    $correo->Password = Ajustes::obtener('smtp_clave');
                }
                $seguridad = Ajustes::obtener('smtp_seguridad');
                $correo->SMTPSecure = in_array($seguridad, ['tls', 'ssl'], true) ? $seguridad : '';
                $correo->SMTPAutoTLS = $seguridad !== 'ninguna';
            } elseif ($modo === 'mail') {
                $correo->isMail();
            } else {
                $correo->preSend();
                $carpeta = WR_RAIZ . '/almacen/correos';
                if (!is_dir($carpeta)) {
                    mkdir($carpeta, 0755, true);
                }
                /* Extensión .php con salida inmediata: no se puede leer desde la web */
                return file_put_contents($carpeta . '/' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.eml.php',
                    "<?php exit; ?>\nEnlaces y texto:\n{$correo->AltBody}\n\n" . $correo->getSentMIMEMessage()) !== false;
            }
            return $correo->send();
        } catch (Throwable $e) {
            self::$ultimoError = $e->getMessage();
            error_log('Correo: ' . $e->getMessage());
            return false;
        }
    }

    public static function plantilla(string $titulo, string $cuerpo, string $pie = ''): string
    {
        $sitio = e(Ajustes::obtener('nombre_sitio'));
        return '<!DOCTYPE html><html lang="es"><body style="margin:0;background:#f2f3f7;font-family:Arial,Helvetica,sans-serif;color:#1c1f2a">'
            . '<div style="max-width:640px;margin:0 auto;padding:20px"><div style="background:#ffffff;border-radius:12px;padding:26px">'
            . '<p style="margin:0 0 4px;font-size:13px;color:#6e6e7a">' . $sitio . '</p><h1 style="font-size:22px;margin:0 0 16px">' . e($titulo) . '</h1>'
            . $cuerpo . '</div><div style="font-size:12px;color:#6e6e7a;text-align:center;padding:14px">' . ($pie ?: $sitio) . '</div></div></body></html>';
    }
}
