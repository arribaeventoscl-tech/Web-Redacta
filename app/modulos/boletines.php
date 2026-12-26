<?php
/* Cola de envío de boletines, con límite por hora para no ser bloqueado por el hosting. */
declare(strict_types=1);

require_once WR_RAIZ . '/app/nucleo/correo.php';

final class Boletines
{
    public static function encolar(array $boletin): int
    {
        $sentencia = BD::ejecutar(
            "INSERT IGNORE INTO {cola_correos} (boletin_id, suscriptor_id) SELECT ?, id FROM {suscriptores} WHERE para_que = ? AND estado = 'activo'",
            [(int) $boletin['id'], $boletin['para_que']]
        );
        $total = $sentencia->rowCount();
        BD::actualizar('boletines', ['estado' => $total ? 'enviando' : 'borrador'], (int) $boletin['id']);
        return $total;
    }

    public static function pendientes(): int
    {
        return (int) BD::valor("SELECT COUNT(*) FROM {cola_correos} WHERE estado = 'pendiente'");
    }

    public static function procesar(int $maximo = 25): array
    {
        $resultado = ['enviados' => 0, 'errores' => 0, 'pendientes' => 0];
        /* Un solo proceso a la vez: evita correos duplicados */
        $candado = fopen(WR_RAIZ . '/almacen/correo.lock', 'c');
        if (!$candado || !flock($candado, LOCK_EX | LOCK_NB)) {
            $resultado['pendientes'] = self::pendientes();
            return $resultado;
        }
        set_time_limit(240);
        $enLaHora = (int) BD::valor("SELECT COUNT(*) FROM {cola_correos} WHERE enviado_en > ?", [date('Y-m-d H:i:s', time() - 3600)]);
        $maximo = max(0, min($maximo, (int) Ajustes::obtener('correo_por_hora') - $enLaHora));

        $filas = BD::filas("SELECT q.id, q.intentos, s.correo, s.nombre, s.token, s.estado AS situacion, b.asunto, b.contenido, b.para_que
            FROM {cola_correos} q JOIN {boletines} b ON b.id = q.boletin_id JOIN {suscriptores} s ON s.id = q.suscriptor_id
            WHERE q.estado = 'pendiente' ORDER BY q.id LIMIT ?", [$maximo]);
        $limite = time() + 180;
        foreach ($filas as $f) {
            if (time() > $limite) {
                break;
            }
            if ($f['situacion'] !== 'activo') {
                BD::eliminar('cola_correos', (int) $f['id']);
                continue;
            }
            $baja = Correo::url('baja/' . $f['token']);
            $ok = Correo::enviar($f['correo'], $f['asunto'], self::componer($f, $baja),
                ['List-Unsubscribe' => "<$baja>", 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click']);
            if ($ok) {
                BD::actualizar('cola_correos', ['estado' => 'enviado', 'enviado_en' => ahora(), 'error' => ''], (int) $f['id']);
                $resultado['enviados']++;
            } else {
                $intentos = (int) $f['intentos'] + 1;
                BD::actualizar('cola_correos', ['intentos' => $intentos, 'estado' => $intentos >= 3 ? 'error' : 'pendiente', 'error' => mb_substr(Correo::$ultimoError, 0, 250)], (int) $f['id']);
                $resultado['errores']++;
                /* Si fallan varios seguidos el problema es la configuración: detenerse */
                if ($resultado['errores'] >= 3 && $resultado['enviados'] === 0) {
                    break;
                }
            }
        }
        BD::ejecutar("UPDATE {boletines} b SET estado = 'enviado' WHERE estado = 'enviando' AND NOT EXISTS (SELECT 1 FROM {cola_correos} q WHERE q.boletin_id = b.id AND q.estado = 'pendiente')");
        $resultado['pendientes'] = self::pendientes();
        flock($candado, LOCK_UN);
        fclose($candado);
        return $resultado;
    }

    /* Arma el correo: en los mensajes las imágenes necesitan la dirección completa */
    public static function componer(array $boletin, string $baja): string
    {
        $medios = rtrim(Correo::url(''), '/') . '/medios/';
        $contenido = str_replace('{medios}/', $medios, $boletin['contenido']);
        $contenido = preg_replace(['/\[banner:\d+\]/', '/<img /'], ['', '<img style="max-width:100%;height:auto" '], $contenido);
        return Correo::plantilla($boletin['asunto'], $contenido,
            'Recibes este correo porque te suscribiste a «' . e($boletin['para_que']) . '». <a href="' . e($baja) . '">Darme de baja</a>');
    }
}
