<?php
/*
 * Web Redacta — pantalla de rescate.
 * Es autónoma a propósito: no usa app/ ni necesita la base de datos, para que funcione
 * cuando el sitio está caído, mal configurado o fue alterado.
 */
declare(strict_types=1);

ini_set('display_errors', '0');
define('R', __DIR__);
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; style-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");

$base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/rescate.php')), '/.');
session_name('wr_rescate');
session_set_cookie_params(['path' => $base . '/', 'httponly' => true, 'samesite' => 'Strict', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
session_start();
$csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));

function h(mixed $t): string { return htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8'); }
function p(string $n): string { return isset($_POST[$n]) && is_string($_POST[$n]) ? trim($_POST[$n]) : ''; }

function leer_config(): array
{
    try {
        return is_file(R . '/config/config.php') ? (array) include R . '/config/config.php' : [];
    } catch (Throwable) {
        return [];
    }
}

function guardar_config(array $datos): void
{
    if (file_put_contents(R . '/config/config.php', "<?php\nreturn " . var_export($datos, true) . ";\n") === false) {
        throw new RuntimeException('No se pudo escribir config/config.php.');
    }
    if (function_exists('opcache_invalidate')) {
        opcache_invalidate(R . '/config/config.php', true);
    }
}

function conectar(array $bd): PDO
{
    return new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $bd['servidor'] ?? '', (int) ($bd['puerto'] ?? 3306), $bd['nombre'] ?? ''),
        $bd['usuario'] ?? '', $bd['clave'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 8]);
}

/* Solo las tablas de esta instalación (por prefijo) */
function tablas(PDO $pdo, string $prefijo): array
{
    return array_values(array_filter($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN), fn ($t) => str_starts_with($t, $prefijo)));
}

function vaciar_cache(): void
{
    foreach (glob(R . '/almacen/cache/*.html*') ?: [] as $a) {
        @unlink($a);
    }
}

/* Máximo de 8 intentos fallidos cada 15 minutos por dirección IP */
function bloqueado(bool $sumar = false): bool
{
    $archivo = R . '/almacen/rescate_intentos.php';
    $datos = is_file($archivo) ? (array) include $archivo : [];
    $ip = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '');
    $datos[$ip] = array_filter($datos[$ip] ?? [], fn ($t) => $t > time() - 900);
    if ($sumar) {
        $datos[$ip][] = time();
        @file_put_contents($archivo, '<?php return ' . var_export($datos, true) . ';');
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($archivo, true);
        }
    }
    return count($datos[$ip]) >= 8;
}

function clave_valida(string $clave): bool
{
    if (strlen($clave) < 12) {
        return false;
    }
    $hashes = [leer_config()['rescate_hash'] ?? null];
    if (is_file(R . '/almacen/rescate_hash.php')) {
        $hashes[] = include R . '/almacen/rescate_hash.php';
    }
    foreach ($hashes as $hash) {
        if (is_string($hash) && password_verify(strtoupper($clave), $hash)) {
            return true;
        }
    }
    /* Clave temporal creada por FTP: <?php return 'una-clave-larga'; */
    $temporal = R . '/almacen/rescate_clave.php';
    if (is_file($temporal)) {
        $valor = include $temporal;
        return is_string($valor) && strlen($valor) >= 12 && hash_equals($valor, $clave);
    }
    return false;
}

/* Lee los archivos de un ZIP oficial, quitando la carpeta contenedora si la tiene */
function leer_paquete(ZipArchive $zip): array
{
    $nombres = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $n = $zip->getNameIndex($i);
        if (!str_ends_with($n, '/') && !str_contains($n, '..')) {
            $nombres[] = $n;
        }
    }
    $prefijo = null;
    foreach ($nombres as $n) {
        if (str_ends_with($n, 'rescate.php') && ($prefijo === null || strlen($n) - 11 < strlen($prefijo))) {
            $prefijo = substr($n, 0, -11);
        }
    }
    if ($prefijo === null) {
        throw new RuntimeException('El ZIP no parece ser un paquete de Web Redacta.');
    }
    $archivos = [];
    foreach ($nombres as $n) {
        $relativa = substr($n, strlen($prefijo));
        if (str_starts_with($n, $prefijo) && !preg_match('~^(\.git|\.github|\.vs|pruebas)/|^config/config\.php$~', $relativa)) {
            $archivos[$relativa] = $n;
        }
    }
    return $archivos;
}

/* Archivos ejecutables o de configuración que no deberían existir */
function sospechosos(array $oficiales): array
{
    $lista = [];
    $recorrido = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(R, FilesystemIterator::SKIP_DOTS));
    foreach ($recorrido as $archivo) {
        $rel = str_replace('\\', '/', substr($archivo->getPathname(), strlen(R) + 1));
        if (preg_match('~^(\.git|\.vs|pruebas)/|^config/config\.php$|^almacen/~', $rel)) {
            continue;
        }
        $peligroso = preg_match('~\.(php\d?|phtml|phar|cgi|pl|asp|aspx)$|(^|/)(\.htaccess|\.user\.ini|php\.ini)$~i', $rel);
        if (str_starts_with($rel, 'medios/')) {
            if ($peligroso && $rel !== 'medios/.htaccess') {
                $lista[] = $rel;
            }
        } elseif ($oficiales && $peligroso && !isset($oficiales[$rel])) {
            $lista[] = $rel;
        }
    }
    return $lista;
}

function aislar(string $relativa): void
{
    $carpeta = R . '/almacen/cuarentena';
    if (!is_dir($carpeta)) {
        mkdir($carpeta, 0755, true);
    }
    rename(R . '/' . $relativa, $carpeta . '/' . date('Ymd-His') . '-' . str_replace('/', '__', $relativa) . '.cuarentena');
}

$mensajes = [];
$informe = null;
$dentro = !empty($_SESSION['rescate']) && $_SESSION['rescate'] > time() - 1800;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && hash_equals($csrf, p('csrf'))) {
    try {
        $accion = p('accion');
        if ($accion === 'entrar') {
            if (bloqueado()) {
                $mensajes[] = ['error', 'Demasiados intentos. Espera 15 minutos.'];
            } elseif (clave_valida(p('clave'))) {
                session_regenerate_id(true);
                $_SESSION['rescate'] = time();
                $dentro = true;
            } else {
                bloqueado(true);
                usleep(800000);
                $mensajes[] = ['error', 'Clave incorrecta.'];
            }
        } elseif ($dentro) {
            $_SESSION['rescate'] = time();
            $config = leer_config();
            $bd = $config['bd'] ?? [];
            $prefijo = $bd['prefijo'] ?? 'wr_';
            set_time_limit(300);

            if ($accion === 'salir') {
                unset($_SESSION['rescate']);
                $dentro = false;
            } elseif ($accion === 'bd') {
                $nuevo = ['servidor' => p('servidor'), 'puerto' => (int) p('puerto'), 'nombre' => p('nombre'), 'usuario' => p('usuario'),
                    'clave' => (string) ($_POST['clave_bd'] ?? ''), 'prefijo' => preg_replace('/[^a-z0-9_]/i', '', p('prefijo')) ?: 'wr_'];
                conectar($nuevo);
                guardar_config(['bd' => $nuevo] + $config);
                vaciar_cache();
                $mensajes[] = ['ok', 'Conexión comprobada y configuración guardada.'];
            } elseif ($accion === 'admin') {
                $correo = mb_strtolower(p('correo'));
                if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || strlen(p('nueva')) < 10) {
                    throw new RuntimeException('Escribe un correo válido y una contraseña de al menos 10 caracteres.');
                }
                $pdo = conectar($bd);
                $s = $pdo->prepare("INSERT INTO `{$prefijo}usuarios` (nombre, correo, clave_hash, rol, activo, creado) VALUES ('Administrador', ?, ?, 'administrador', 1, ?)
                    ON DUPLICATE KEY UPDATE clave_hash = VALUES(clave_hash), rol = 'administrador', activo = 1");
                $s->execute([$correo, password_hash(p('nueva'), PASSWORD_DEFAULT), date('Y-m-d H:i:s')]);
                $pdo->exec("DELETE FROM `{$prefijo}intentos`");
                $mensajes[] = ['ok', "Administrador $correo habilitado con la nueva contraseña."];
            } elseif ($accion === 'respaldo') {
                $pdo = conectar($bd);
                header('Content-Type: application/sql; charset=utf-8');
                header('Content-Disposition: attachment; filename="respaldo-' . date('Ymd-His') . '.sql"');
                echo "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n";
                foreach (tablas($pdo, $prefijo) as $t) {
                    echo "\nDROP TABLE IF EXISTS `$t`;\n" . $pdo->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM)[1] . ";\n";
                    foreach ($pdo->query("SELECT * FROM `$t`", PDO::FETCH_ASSOC) as $fila) {
                        echo "INSERT INTO `$t` (`" . implode('`, `', array_keys($fila)) . '`) VALUES ('
                            . implode(', ', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $fila)) . ");\n";
                    }
                }
                exit;
            } elseif ($accion === 'reiniciar') {
                if (p('confirmar') !== 'REINICIAR') {
                    throw new RuntimeException('Para continuar escribe REINICIAR en mayúsculas.');
                }
                $avisos = [];
                try {
                    $pdo = conectar($bd);
                    foreach (tablas($pdo, $prefijo) as $t) {
                        $pdo->exec("DROP TABLE `$t`");
                    }
                } catch (PDOException) {
                    $avisos[] = 'No se pudo conectar a la base de datos: sus tablas no se borraron.';
                }
                if (p('medios') === '1') {
                    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(R . '/medios', FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
                    foreach ($it as $a) {
                        if ($a->getFilename() !== '.htaccess') {
                            $a->isDir() ? @rmdir($a->getPathname()) : @unlink($a->getPathname());
                        }
                    }
                }
                vaciar_cache();
                @unlink(R . '/almacen/rescate_hash.php');
                @unlink(R . '/almacen/rescate_clave.php');
                @unlink(R . '/almacen/codigo_instalacion.php');
                if (is_file(R . '/config/config.php') && !unlink(R . '/config/config.php')) {
                    throw new RuntimeException('No se pudo borrar config/config.php.');
                }
                session_destroy();
                echo '<!DOCTYPE html><meta charset="utf-8"><title>Reiniciado</title><link rel="stylesheet" href="recursos/simple.css"><main class="caja"><h1>Sistema reiniciado</h1><p>'
                    . h(implode(' ', $avisos)) . '</p><p><a class="boton" href="' . h($base . '/') . '">Ir al asistente de instalación</a></p></main>';
                exit;
            } elseif ($accion === 'revisar' || $accion === 'restaurar') {
                if (!class_exists('ZipArchive')) {
                    throw new RuntimeException('El hosting no tiene la extensión ZIP. Restaura los archivos por FTP.');
                }
                $paquete = R . '/almacen/paquete.zip';
                if (($_FILES['paquete']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                    move_uploaded_file($_FILES['paquete']['tmp_name'], $paquete);
                } elseif ($accion === 'revisar') {
                    @unlink($paquete);
                }
                $informe = ['cambiados' => [], 'faltan' => [], 'extra' => [], 'con_paquete' => is_file($paquete)];
                $oficiales = [];
                if ($informe['con_paquete']) {
                    $zip = new ZipArchive();
                    if ($zip->open($paquete) !== true) {
                        throw new RuntimeException('No se pudo abrir el ZIP.');
                    }
                    $oficiales = leer_paquete($zip);
                    foreach ($oficiales as $rel => $nombre) {
                        $contenido = $zip->getFromName($nombre);
                        $local = R . '/' . $rel;
                        $estado = !is_file($local) ? 'faltan' : (hash('sha256', $contenido) !== hash_file('sha256', $local) ? 'cambiados' : null);
                        if ($estado) {
                            $informe[$estado][] = $rel;
                            if ($accion === 'restaurar') {
                                if (!is_dir(dirname($local))) {
                                    mkdir(dirname($local), 0755, true);
                                }
                                file_put_contents($local, $contenido);
                            }
                        }
                    }
                    $zip->close();
                }
                $informe['extra'] = sospechosos($oficiales);
                if ($accion === 'restaurar') {
                    array_map('aislar', $informe['extra']);
                    vaciar_cache();
                    if (function_exists('opcache_reset')) {
                        opcache_reset();
                    }
                    @unlink($paquete);
                    $mensajes[] = ['ok', 'Se restauraron ' . (count($informe['cambiados']) + count($informe['faltan'])) . ' archivos y se aislaron ' . count($informe['extra']) . '.'];
                    $informe = null;
                }
            }
        }
    } catch (Throwable $ex) {
        $mensajes[] = ['error', $ex->getMessage()];
    }
}

$config = leer_config();
$bd = $config['bd'] ?? [];
$oculto = '<input type="hidden" name="csrf" value="' . h($csrf) . '">';
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Rescate · Web Redacta</title>
<link rel="stylesheet" href="<?= h($base) ?>/recursos/simple.css">
</head>
<body>
<main class="caja">
<h1>Rescate del sitio</h1>
<?php foreach ($mensajes as [$tipo, $texto]): ?><p class="<?= h($tipo) ?>"><?= h($texto) ?></p><?php endforeach; ?>

<?php if (!$dentro): ?>
<form method="post"><?= $oculto ?><input type="hidden" name="accion" value="entrar">
<label>Clave de recuperación<input type="password" name="clave" required autocomplete="off"></label>
<button class="boton">Entrar</button></form>
<details><summary>¿Perdiste la clave?</summary><p>Por FTP o administrador de archivos crea <code>almacen/rescate_clave.php</code> con el contenido <code>&lt;?php return 'una-clave-de-12-o-mas';</code>, entra con esa clave y luego borra el archivo.</p></details>
<?php else:
    try {
        $pdo = conectar($bd);
        $estado = ['ok', 'Conectado. Tablas del sitio: ' . count(tablas($pdo, $bd['prefijo'] ?? 'wr_'))];
    } catch (Throwable $ex) {
        $estado = ['error', 'Sin conexión: ' . $ex->getMessage()];
    }
?>
<p class="<?= $estado[0] ?>">Base de datos — <?= h($estado[1]) ?></p>

<?php if ($informe): ?>
<section><h2>Resultado de la revisión</h2>
<?php if (!$informe['con_paquete']): ?><p>Sin paquete oficial solo se buscan archivos peligrosos dentro de <code>medios/</code>.</p><?php endif; ?>
<?php foreach (['cambiados' => 'Modificados', 'faltan' => 'Faltantes', 'extra' => 'Extraños'] as $k => $titulo): ?>
<h3><?= $titulo ?> (<?= count($informe[$k]) ?>)</h3><ul><?php foreach (array_slice($informe[$k], 0, 200) as $a): ?><li><code><?= h($a) ?></code></li><?php endforeach; ?></ul>
<?php endforeach; ?>
<?php if ($informe['cambiados'] || $informe['faltan'] || $informe['extra']): ?>
<form method="post"><?= $oculto ?><input type="hidden" name="accion" value="restaurar"><button class="boton rojo">Restaurar y aislar los extraños</button></form>
<?php endif; ?></section>
<?php endif; ?>

<details><summary>1. Conexión a la base de datos</summary>
<form method="post"><?= $oculto ?><input type="hidden" name="accion" value="bd"><div class="dos">
<label>Servidor<input name="servidor" value="<?= h($bd['servidor'] ?? 'localhost') ?>" required></label>
<label>Puerto<input type="number" name="puerto" value="<?= h($bd['puerto'] ?? 3306) ?>" required></label>
<label>Base<input name="nombre" value="<?= h($bd['nombre'] ?? '') ?>" required></label>
<label>Usuario<input name="usuario" value="<?= h($bd['usuario'] ?? '') ?>" required></label>
<label>Contraseña<input type="password" name="clave_bd" autocomplete="new-password"></label>
<label>Prefijo<input name="prefijo" value="<?= h($bd['prefijo'] ?? 'wr_') ?>"></label></div>
<button class="boton">Probar y guardar</button></form></details>

<details><summary>2. Recuperar el acceso de administrador</summary>
<?php if (!empty($config['panel'])): ?><p>Dirección del panel: <code><?= h($base . '/' . $config['panel']) ?></code></p><?php endif; ?>
<form method="post"><?= $oculto ?><input type="hidden" name="accion" value="admin">
<label>Correo<input type="email" name="correo" required></label>
<label>Nueva contraseña<input type="password" name="nueva" minlength="10" required autocomplete="new-password"></label>
<button class="boton">Guardar contraseña</button></form></details>

<details><summary>3. Respaldar la base de datos</summary>
<form method="post"><?= $oculto ?><input type="hidden" name="accion" value="respaldo"><button class="boton">Descargar respaldo SQL</button></form></details>

<details><summary>4. Revisar y reparar archivos</summary>
<p>Sube el ZIP oficial de Web Redacta (en GitHub: <em>Code → Download ZIP</em>) para comparar cada archivo.</p>
<form method="post" enctype="multipart/form-data"><?= $oculto ?><input type="hidden" name="accion" value="revisar">
<label>Paquete ZIP (opcional)<input type="file" name="paquete" accept=".zip"></label><button class="boton">Revisar</button></form></details>

<details><summary>5. Volver al estado de instalación</summary>
<p><strong>Borra todas las tablas del sitio y su configuración.</strong> Descarga antes un respaldo.</p>
<form method="post"><?= $oculto ?><input type="hidden" name="accion" value="reiniciar">
<label class="casilla"><input type="checkbox" name="medios" value="1"> Borrar también las imágenes, videos y archivos subidos</label>
<label>Escribe REINICIAR<input name="confirmar" required autocomplete="off"></label>
<button class="boton rojo">Reiniciar el sistema</button></form></details>

<form method="post"><?= $oculto ?><input type="hidden" name="accion" value="salir"><button class="boton gris">Cerrar rescate</button></form>
<?php endif; ?>
</main>
</body>
</html>
