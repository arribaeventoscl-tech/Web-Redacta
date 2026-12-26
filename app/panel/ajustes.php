<?php
/* Ajustes generales, medios, correo, seguridad y respaldo. */
declare(strict_types=1);

function panel_ajustes(array $partes): void
{
    if (($partes[0] ?? '') === 'respaldo' && es_post()) {
        ajustes_respaldo();
    }
    if (es_post()) {
        ajustes_guardar();
    }

    $v = fn (string $n) => e(Ajustes::obtener($n));
    $campo = function (string $n, string $texto, string $ancho = 'c-6', string $tipo = 'text', string $extra = '') use ($v): string {
        $valor = $tipo === 'password' ? '' : $v($n);
        return "<div class=\"campo $ancho\"><label>$texto</label><input class=\"control\" type=\"$tipo\" name=\"$n\" value=\"$valor\" $extra></div>";
    };
    $seccion = fn (string $accion, string $titulo, string $cuerpo, string $extra = '') => '<form class="tarjeta" method="post">' . campo_csrf()
        . '<input type="hidden" name="accion" value="' . $accion . '"><div class="tarjeta-titulo"><h2>' . $titulo . '</h2></div><div class="campos">' . $cuerpo . '</div>'
        . '<div class="barra-guardar">' . $extra . '<button class="btn">Guardar</button></div></form>';

    $urlActual = origen() . ruta_base();
    $html = $seccion('general', 'General',
        $campo('nombre_sitio', 'Nombre del sitio', 'c-6', 'text', 'required') . $campo('lema', 'Lema o descripción')
        . $campo('url_sitio', 'Dirección del sitio (se usa en los correos)', 'c-6', 'url') . $campo('por_pagina', 'Noticias por página', 'c-3', 'number', 'min="3" max="48"')
        . '<div class="campo c-3"><label class="interruptor"><input type="checkbox" role="switch" name="mantenimiento" value="1"' . (Ajustes::obtener('mantenimiento') === '1' ? ' checked' : '') . '>Modo mantenimiento</label></div>'
        . (rtrim(Ajustes::obtener('url_sitio'), '/') !== $urlActual ? '<p class="nota c-12">Estás entrando por ' . e($urlActual) . '. Si cambiaste de dominio, actualiza la dirección.</p>' : '')
        . $campo('facebook', 'Facebook', 'c-3', 'url') . $campo('instagram', 'Instagram', 'c-3', 'url') . $campo('x', 'X', 'c-3', 'url') . $campo('youtube', 'YouTube', 'c-3', 'url'));

    $html .= $seccion('medios', 'Imágenes y archivos',
        $campo('imagen_ancho', 'Ancho máximo de imagen (px)', 'c-3', 'number', 'min="600" max="3000"') . $campo('imagen_calidad', 'Calidad (50 a 95)', 'c-3', 'number', 'min="50" max="95"')
        . $campo('video_mb', 'Peso máximo de video (MB)', 'c-3', 'number', 'min="1" max="500"') . $campo('archivo_mb', 'Peso máximo de documento (MB)', 'c-3', 'number', 'min="1" max="200"')
        . '<p class="nota c-12">El hosting permite subir hasta ' . e(ini_get('upload_max_filesize')) . ' por archivo (post_max_size ' . e(ini_get('post_max_size')) . ').</p>');

    $html .= $seccion('correo', 'Correo',
        '<div class="campo c-6"><label>Forma de envío</label><select class="control" name="correo_modo">' . opciones_select(['archivo' => 'No enviar (guardar en almacen/correos)', 'mail' => 'Correo del hosting (mail)', 'smtp' => 'Servidor SMTP (recomendado)'], Ajustes::obtener('correo_modo')) . '</select></div>'
        . $campo('correo_remitente', 'Correo remitente', 'c-6', 'email') . $campo('smtp_servidor', 'Servidor SMTP') . $campo('smtp_puerto', 'Puerto', 'c-3', 'number')
        . '<div class="campo c-3"><label>Seguridad</label><select class="control" name="smtp_seguridad">' . opciones_select(['tls' => 'STARTTLS (587)', 'ssl' => 'SSL (465)', 'ninguna' => 'Ninguna'], Ajustes::obtener('smtp_seguridad')) . '</select></div>'
        . $campo('smtp_usuario', 'Usuario SMTP', 'c-6', 'text', 'autocomplete="off"') . $campo('smtp_clave', 'Contraseña SMTP (vacía: no cambia)', 'c-6', 'password', 'autocomplete="new-password"')
        . $campo('correo_por_hora', 'Máximo de correos por hora', 'c-3', 'number', 'min="1"'),
        '<button class="btn btn-blanco" name="probar" value="1">Guardar y enviarme una prueba</button>');

    $html .= '<form class="tarjeta" method="post">' . campo_csrf() . '<input type="hidden" name="accion" value="seguridad"><div class="tarjeta-titulo"><div><h2>Seguridad</h2><p>Para cambiar estos datos confirma tu contraseña.</p></div></div><div class="campos">'
        . '<div class="campo c-4"><label>Dirección secreta del panel</label><input class="control" name="panel" value="' . e(Config::obtener('panel')) . '" minlength="6" required></div>'
        . '<div class="campo c-4"><label>Zona horaria</label><select class="control" name="zona_horaria">' . opciones_select(['America/Santiago' => 'Santiago de Chile (con horario de verano)', 'Etc/GMT+4' => 'Fija UTC-4', 'Etc/GMT+3' => 'Fija UTC-3'], Config::zona()) . '</select></div>'
        . '<div class="campo c-4"><label>Tu contraseña</label><input class="control" type="password" name="actual" required autocomplete="current-password"></div>'
        . '<label class="casilla c-12"><input type="checkbox" name="nueva_recuperacion" value="1"> Generar una clave de recuperación nueva (la anterior deja de servir)</label></div>'
        . '<div class="barra-guardar"><button class="btn">Guardar</button></div></form>';

    $html .= '<section class="tarjeta"><div class="tarjeta-titulo"><div><h2>Mantención</h2><p>Respaldo y caché</p></div></div><div class="fila">'
        . '<form method="post" action="' . e(purl('ajustes/respaldo')) . '">' . campo_csrf() . '<button class="btn btn-blanco">' . icono('descargar') . 'Descargar respaldo de la base de datos</button></form>'
        . '<form method="post">' . campo_csrf() . '<input type="hidden" name="accion" value="cache"><button class="btn btn-blanco">' . icono('refrescar') . 'Vaciar caché</button></form></div>'
        . '<p class="nota">Los archivos subidos están en la carpeta <code>medios/</code>: respáldala por FTP. Restaurar archivos o volver al estado inicial se hace en <code>' . e(ruta_base() . (url_limpias() ? '/rescate' : '/rescate.php')) . '</code>.</p></section>';

    panel_vista('Ajustes', $html, 'ajustes');
}

function ajustes_guardar(): never
{
    $accion = post('accion');
    $entre = fn (string $n, int $min, int $max) => (string) max($min, min($max, (int) post($n)));
    $web = fn (string $n) => preg_match('~^https?://~i', post($n)) ? mb_substr(post($n), 0, 250) : '';

    if ($accion === 'general') {
        Ajustes::guardar([
            'nombre_sitio' => mb_substr(post('nombre_sitio'), 0, 120) ?: 'Mi sitio', 'lema' => mb_substr(post('lema'), 0, 200), 'url_sitio' => rtrim($web('url_sitio'), '/'),
            'por_pagina' => $entre('por_pagina', 3, 48), 'mantenimiento' => post('mantenimiento') === '1' ? '1' : '0',
            'facebook' => $web('facebook'), 'instagram' => $web('instagram'), 'x' => $web('x'), 'youtube' => $web('youtube'),
        ]);
    } elseif ($accion === 'medios') {
        Ajustes::guardar(['imagen_ancho' => $entre('imagen_ancho', 600, 3000), 'imagen_calidad' => $entre('imagen_calidad', 50, 95),
            'video_mb' => $entre('video_mb', 1, 500), 'archivo_mb' => $entre('archivo_mb', 1, 200)]);
    } elseif ($accion === 'correo') {
        $valores = [
            'correo_modo' => in_array(post('correo_modo'), ['smtp', 'mail', 'archivo'], true) ? post('correo_modo') : 'archivo',
            'correo_remitente' => post('correo_remitente'), 'smtp_servidor' => post('smtp_servidor'), 'smtp_puerto' => $entre('smtp_puerto', 1, 65535),
            'smtp_seguridad' => post('smtp_seguridad'), 'smtp_usuario' => post('smtp_usuario'), 'correo_por_hora' => $entre('correo_por_hora', 1, 100000),
        ];
        if ((string) ($_POST['smtp_clave'] ?? '') !== '') {
            $valores['smtp_clave'] = (string) $_POST['smtp_clave'];
        }
        Ajustes::guardar($valores);
        if (post('probar') === '1') {
            require_once WR_RAIZ . '/app/nucleo/correo.php';
            $ok = Correo::enviar(usuario_actual()['correo'], 'Prueba de correo', Correo::plantilla('Prueba de correo', '<p>El envío de correos funciona.</p>'));
            volver('ajustes', $ok ? 'Correo de prueba procesado.' : 'No se pudo enviar: ' . Correo::$ultimoError, $ok ? 'exito' : 'error');
        }
    } elseif ($accion === 'seguridad') {
        $hash = (string) BD::valor('SELECT clave_hash FROM {usuarios} WHERE id = ?', [usuario_actual()['id']]);
        if (!password_verify((string) ($_POST['actual'] ?? ''), $hash)) {
            volver('ajustes', 'La contraseña no es correcta.', 'error');
        }
        $panel = slug(post('panel'), 40);
        if (strlen($panel) < 6 || in_array($panel, ['sin-titulo', 'admin', 'administrador', 'rescate', 'noticia', 'categoria', 'etiqueta', 'medios', 'recursos'], true)
            || BD::valor('SELECT 1 FROM {publicaciones} WHERE slug = ?', [$panel])) {
            volver('ajustes', 'Elige una dirección de al menos 6 caracteres que no sea obvia ni coincida con una página.', 'error');
        }
        $zona = in_array(post('zona_horaria'), ['America/Santiago', 'Etc/GMT+4', 'Etc/GMT+3'], true) ? post('zona_horaria') : 'America/Santiago';
        $cambios = ['panel' => $panel, 'zona_horaria' => $zona];
        if (post('nueva_recuperacion') === '1') {
            $clave = implode('-', str_split(strtoupper(bin2hex(random_bytes(12))), 6));
            $cambios['rescate_hash'] = password_hash($clave, PASSWORD_DEFAULT);
            file_put_contents(WR_RAIZ . '/almacen/rescate_hash.php', "<?php return " . var_export($cambios['rescate_hash'], true) . ";\n");
            avisar('Clave de recuperación nueva (anótala ahora, no se volverá a mostrar): ' . $clave, 'info');
            $_SESSION['clave_nueva'] = $clave;
        }
        Config::guardar($cambios);
        registrar_actividad('Seguridad actualizada');
    }
    Cache::limpiar();
    if (isset($_SESSION['clave_nueva'])) {
        $clave = $_SESSION['clave_nueva'];
        unset($_SESSION['clave_nueva'], $_SESSION['avisos']);
        panel_vista('Clave de recuperación', '<div class="tarjeta"><p>Anótala y guárdala fuera del hosting. No se volverá a mostrar.</p><p><code class="clave-grande">' . e($clave) . '</code></p>'
            . '<a class="btn" href="' . e(purl('ajustes')) . '">Ya la guardé</a></div>', 'ajustes');
        exit;
    }
    volver('ajustes', 'Ajustes guardados.');
}

/* Volcado SQL de las tablas del sitio */
function ajustes_respaldo(): never
{
    set_time_limit(300);
    $pdo = BD::conectar();
    $prefijo = (string) (Config::obtener('bd')['prefijo'] ?? 'wr_');
    registrar_actividad('Respaldo descargado');
    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="respaldo-' . date('Ymd-His') . '.sql"');
    echo "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n";
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $tabla) {
        if (!str_starts_with($tabla, $prefijo)) {
            continue;
        }
        echo "\nDROP TABLE IF EXISTS `$tabla`;\n" . $pdo->query("SHOW CREATE TABLE `$tabla`")->fetch(PDO::FETCH_NUM)[1] . ";\n";
        foreach ($pdo->query("SELECT * FROM `$tabla`") as $fila) {
            echo "INSERT INTO `$tabla` (`" . implode('`, `', array_keys($fila)) . '`) VALUES ('
                . implode(', ', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $fila)) . ");\n";
        }
    }
    exit;
}
