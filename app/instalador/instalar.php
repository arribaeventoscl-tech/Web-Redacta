<?php
/* Asistente de instalación. Solo corre mientras no exista config/config.php. */
declare(strict_types=1);

function instalador_codigo(): string
{
    $archivo = WR_RAIZ . '/almacen/codigo_instalacion.php';
    if (!is_file($archivo)) {
        /* Con extensión .php el código no se puede leer desde el navegador en ningún servidor */
        @file_put_contents($archivo, "<?php exit; ?>\n" . strtoupper(bin2hex(random_bytes(5))) . "\n");
    }
    return trim((string) (@file($archivo)[1] ?? ''));
}

function instalador_requisitos(): array
{
    $escribible = fn (string $c) => is_dir(WR_RAIZ . "/$c") && is_writable(WR_RAIZ . "/$c");
    return [
        ['PHP 8.1 o superior (actual: ' . PHP_VERSION . ')', PHP_VERSION_ID >= 80100, true],
        ['Extensión PDO MySQL', extension_loaded('pdo_mysql'), true],
        ['Extensión mbstring', extension_loaded('mbstring'), true],
        ['Extensión DOM', class_exists('DOMDocument'), true],
        ['Extensión fileinfo', class_exists('finfo'), true],
        ['Extensión GD (imágenes)', extension_loaded('gd'), true],
        ['Extensión ZIP (restaurar archivos)', class_exists('ZipArchive'), false],
        ['Extensión OpenSSL (correo seguro)', extension_loaded('openssl'), false],
        ['Carpeta config/ con permiso de escritura', $escribible('config'), true],
        ['Carpeta almacen/ con permiso de escritura', $escribible('almacen'), true],
        ['Carpeta medios/ con permiso de escritura', $escribible('medios'), true],
        ['Direcciones sin .php (mod_rewrite)', url_limpias(), false],
    ];
}

function instalador_ejecutar(): void
{
    cabeceras_seguridad(true);
    sesion_iniciar();
    $codigo = instalador_codigo();
    $errores = [];
    $v = [
        'servidor' => 'localhost', 'puerto' => '3306', 'nombre' => '', 'usuario' => '', 'prefijo' => 'wr_',
        'sitio' => 'Mi sitio de noticias', 'admin_nombre' => '', 'admin_correo' => '',
        'panel' => 'gestion-' . bin2hex(random_bytes(3)), 'plantilla' => 'diario', 'zona' => 'America/Santiago', 'ejemplo' => '1',
    ];
    $requisitos = instalador_requisitos();
    $cumple = !array_filter($requisitos, fn ($r) => $r[2] && !$r[1]);

    if (es_post()) {
        exigir_csrf();
        foreach (array_keys($v) as $campo) {
            $v[$campo] = post($campo);
        }
        $claveBd = (string) ($_POST['clave'] ?? '');
        $claveAdmin = (string) ($_POST['admin_clave'] ?? '');
        $v['panel'] = slug($v['panel'], 40);

        if (!$cumple) {
            $errores[] = 'El hosting no cumple los requisitos obligatorios.';
        }
        if ($codigo === '' || !hash_equals($codigo, strtoupper(post('codigo')))) {
            $errores[] = 'El código de instalación no coincide con el del archivo almacen/codigo_instalacion.php.';
            usleep(700000);
        }
        if (!filter_var($v['admin_correo'], FILTER_VALIDATE_EMAIL)) {
            $errores[] = 'El correo del administrador no es válido.';
        }
        if (mb_strlen($claveAdmin) < 10) {
            $errores[] = 'La contraseña del administrador debe tener al menos 10 caracteres.';
        }
        if (strlen($v['panel']) < 6 || in_array($v['panel'], ['sin-titulo', 'admin', 'administrador', 'rescate', 'noticia', 'categoria'], true)) {
            $errores[] = 'La dirección del panel debe tener al menos 6 caracteres y no ser una palabra obvia.';
        }
        if (!preg_match('/^[a-z0-9_]{1,20}$/i', $v['prefijo'])) {
            $errores[] = 'El prefijo de tablas solo admite letras, números y guion bajo.';
        }

        $bd = ['servidor' => $v['servidor'], 'puerto' => (int) $v['puerto'], 'nombre' => $v['nombre'], 'usuario' => $v['usuario'], 'clave' => $claveBd, 'prefijo' => $v['prefijo']];
        if (!$errores) {
            try {
                BD::conectar($bd);
            } catch (PDOException $ex) {
                $errores[] = 'No se pudo conectar a la base de datos: ' . $ex->getMessage();
            }
        }
        if (!$errores) {
            try {
                if (BD::conectar()->query(BD::sql("SHOW TABLES LIKE '" . $v['prefijo'] . "usuarios'"))->fetch()) {
                    if (post('reemplazar') !== '1') {
                        $errores[] = 'La base de datos ya tiene una instalación con ese prefijo. Marca «Reemplazar la instalación existente» o usa otro prefijo.';
                    }
                }
                if (!$errores) {
                    $recuperacion = instalador_instalar($bd, $v, $claveAdmin);
                    instalador_final($v, $recuperacion);
                    return;
                }
            } catch (Throwable $ex) {
                error_log((string) $ex);
                $errores[] = 'La instalación no se pudo completar: ' . $ex->getMessage();
            }
        }
    }

    instalador_formulario($v, $errores, $requisitos, $cumple);
}

function instalador_instalar(array $bd, array $v, string $claveAdmin): string
{
    set_time_limit(180);
    $pdo = BD::conectar();
    $esquema = (string) file_get_contents(__DIR__ . '/esquema.sql');
    preg_match_all('/\{([a-z_]+)\}/', $esquema, $m);
    foreach (array_unique($m[1]) as $tabla) {
        $pdo->exec(BD::sql("DROP TABLE IF EXISTS {{$tabla}}"));
    }
    foreach (preg_split('/;\s*[\r\n]+/', $esquema) as $sentencia) {
        if (trim($sentencia) !== '') {
            $pdo->exec(BD::sql($sentencia));
        }
    }

    $admin = BD::insertar('usuarios', [
        'nombre' => $v['admin_nombre'] ?: 'Administrador', 'correo' => mb_strtolower($v['admin_correo']),
        'clave_hash' => password_hash($claveAdmin, PASSWORD_DEFAULT), 'rol' => 'administrador', 'creado' => ahora(),
    ]);
    $plantilla = is_file(WR_RAIZ . '/plantillas/' . slug($v['plantilla']) . '/plantilla.json') ? slug($v['plantilla']) : 'diario';
    Ajustes::guardar([
        'nombre_sitio' => $v['sitio'] ?: 'Mi sitio', 'plantilla' => $plantilla, 'url_sitio' => origen() . ruta_base(),
        'correo_remitente' => $v['admin_correo'], 'clave_tareas' => bin2hex(random_bytes(12)),
    ]);
    require __DIR__ . '/semilla.php';
    sembrar($admin, $v['ejemplo'] === '1');

    $recuperacion = implode('-', str_split(strtoupper(bin2hex(random_bytes(12))), 6));
    $zona = in_array($v['zona'], ['America/Santiago', 'Etc/GMT+4', 'Etc/GMT+3'], true) ? $v['zona'] : 'America/Santiago';
    $hash = password_hash($recuperacion, PASSWORD_DEFAULT);
    Config::guardar([
        'bd' => $bd, 'panel' => $v['panel'], 'zona_horaria' => $zona,
        'clave_secreta' => bin2hex(random_bytes(32)), 'rescate_hash' => $hash, 'depurar' => false,
    ]);
    file_put_contents(WR_RAIZ . '/almacen/rescate_hash.php', "<?php return " . var_export($hash, true) . ";\n");
    @unlink(WR_RAIZ . '/almacen/codigo_instalacion.php');
    Cache::limpiar();
    return $recuperacion;
}

function instalador_final(array $v, string $recuperacion): void
{
    $panel = origen() . url($v['panel']);
    $cuerpo = '<p class="ok">La instalación terminó correctamente.</p>'
        . '<p><strong>Guarda estos datos ahora. La clave de recuperación no se vuelve a mostrar.</strong></p>'
        . '<dl><dt>Panel de administración (dirección secreta)</dt><dd><code>' . e($panel) . '</code></dd>'
        . '<dt>Usuario</dt><dd><code>' . e($v['admin_correo']) . '</code></dd>'
        . '<dt>Clave de recuperación</dt><dd><code class="grande">' . e($recuperacion) . '</code></dd>'
        . '<dt>Pantalla de rescate</dt><dd><code>' . e(origen() . ruta_base() . (url_limpias() ? '/rescate' : '/rescate.php')) . '</code></dd></dl>'
        . '<p><a class="boton" href="' . e(url($v['panel'])) . '">Entrar al panel</a> <a href="' . e(url()) . '">Ver el sitio</a></p>';
    echo pagina_simple('¡Listo!', $cuerpo);
}

function instalador_formulario(array $v, array $errores, array $requisitos, bool $cumple): void
{
    $campo = function (string $nombre, string $etiqueta, string $tipo = 'text', string $extra = '') use ($v): string {
        $valor = $tipo === 'password' ? '' : ($v[$nombre] ?? '');
        return "<label>$etiqueta<input type=\"$tipo\" name=\"$nombre\" value=\"" . e($valor) . "\" $extra></label>";
    };
    $opciones = function (string $nombre, array $lista) use ($v): string {
        $html = "<select name=\"$nombre\">";
        foreach ($lista as $valor => $texto) {
            $html .= '<option value="' . e($valor) . '"' . ($v[$nombre] === (string) $valor ? ' selected' : '') . '>' . e($texto) . '</option>';
        }
        return $html . '</select>';
    };
    $plantillas = [];
    foreach (glob(WR_RAIZ . '/plantillas/*/plantilla.json') as $archivo) {
        $plantillas[basename(dirname($archivo))] = json_decode((string) file_get_contents($archivo), true)['nombre'] ?? basename(dirname($archivo));
    }

    $html = '';
    foreach ($errores as $error) {
        $html .= '<p class="error">' . e($error) . '</p>';
    }
    $html .= '<details' . ($cumple ? '' : ' open') . '><summary>Requisitos del hosting: ' . ($cumple ? 'correctos' : 'faltan algunos') . '</summary><ul>';
    foreach ($requisitos as [$texto, $ok, $obligatorio]) {
        $html .= '<li class="' . ($ok ? 'si' : 'no') . '">' . e($texto) . (!$ok && !$obligatorio ? ' (opcional)' : '') . '</li>';
    }
    $html .= '</ul></details><form method="post" action="">' . campo_csrf()
        . '<fieldset><legend>1. Comprobación de propietario</legend><p>Abre por FTP o administrador de archivos <code>almacen/codigo_instalacion.php</code> y copia el código.</p>'
        . $campo('codigo', 'Código de instalación', 'text', 'required autocomplete="off"') . '</fieldset>'
        . '<fieldset><legend>2. Base de datos</legend><div class="dos">' . $campo('servidor', 'Servidor', 'text', 'required') . $campo('puerto', 'Puerto', 'number', 'required')
        . $campo('nombre', 'Nombre de la base', 'text', 'required') . $campo('usuario', 'Usuario', 'text', 'required autocomplete="off"')
        . $campo('clave', 'Contraseña', 'password', 'autocomplete="new-password"') . $campo('prefijo', 'Prefijo de tablas', 'text', 'required') . '</div>'
        . '<label class="casilla"><input type="checkbox" name="reemplazar" value="1"> Reemplazar la instalación existente (borra sus tablas)</label></fieldset>'
        . '<fieldset><legend>3. Sitio y administrador</legend><div class="dos">' . $campo('sitio', 'Nombre del sitio', 'text', 'required')
        . '<label>Plantilla' . $opciones('plantilla', $plantillas) . '</label>'
        . $campo('admin_nombre', 'Tu nombre', 'text', 'required') . $campo('admin_correo', 'Tu correo', 'email', 'required')
        . $campo('admin_clave', 'Contraseña (mínimo 10)', 'password', 'required minlength="10" autocomplete="new-password"')
        . $campo('panel', 'Dirección secreta del panel', 'text', 'required minlength="6"')
        . '<label>Hora' . $opciones('zona', ['America/Santiago' => 'Santiago de Chile (con horario de verano)', 'Etc/GMT+4' => 'Fija UTC-4', 'Etc/GMT+3' => 'Fija UTC-3']) . '</label>'
        . '<label>Contenido' . $opciones('ejemplo', ['1' => 'Sitio inicial con ejemplos', '0' => 'Sitio vacío']) . '</label></div></fieldset>'
        . '<button class="boton" type="submit"' . ($cumple ? '' : ' disabled') . '>Instalar</button></form>';

    echo pagina_simple('Instalar Web Redacta', $html);
}
