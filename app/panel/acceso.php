<?php
/* Ingreso, recuperación de contraseña y perfil propio. */
declare(strict_types=1);

function acceso_ejecutar(string $pantalla, array $partes): void
{
    $error = '';
    $aviso = '';
    $token = (string) ($partes[0] ?? '');
    if (es_post()) {
        exigir_csrf();
    }

    if ($pantalla === 'ingresar') {
        if (usuario_actual()) {
            redirigir(purl());
        }
        if (es_post()) {
            $correo = mb_strtolower(post('correo'));
            $llave = 'ingreso|' . ip_cliente();
            if (!intento_permitido($llave, 8)) {
                $error = 'Demasiados intentos. Espera 15 minutos.';
            } else {
                $u = BD::fila('SELECT * FROM {usuarios} WHERE correo = ? AND activo = 1', [$correo]);
                if ($u && password_verify((string) ($_POST['clave'] ?? ''), $u['clave_hash'])) {
                    intentos_olvidar($llave);
                    iniciar_sesion_usuario($u);
                    redirigir(purl());
                }
                $error = 'Correo o contraseña incorrectos.';
                usleep(400000);
            }
        }
    } elseif ($pantalla === 'recuperar') {
        if (es_post()) {
            $correo = mb_strtolower(post('correo'));
            if (intento_permitido('recuperar|' . ip_cliente(), 4, 30)) {
                $u = BD::fila('SELECT id, nombre FROM {usuarios} WHERE correo = ? AND activo = 1', [$correo]);
                if ($u) {
                    require_once WR_RAIZ . '/app/nucleo/correo.php';
                    $secreto = bin2hex(random_bytes(24));
                    BD::ejecutar('DELETE FROM {tokens} WHERE usuario_id = ?', [$u['id']]);
                    BD::insertar('tokens', ['usuario_id' => $u['id'], 'token_hash' => hash('sha256', $secreto), 'expira' => date('Y-m-d H:i:s', time() + 3600)]);
                    /* La dirección sale de los ajustes, no de la cabecera Host que envía el navegador */
                    $enlace = Correo::url(Config::obtener('panel') . '/restablecer/' . $secreto);
                    Correo::enviar($correo, 'Restablecer tu contraseña', Correo::plantilla('Restablecer contraseña',
                        '<p>Hola ' . e($u['nombre']) . ', recibimos una solicitud para cambiar tu contraseña.</p><p><a href="' . e($enlace) . '">Crear una contraseña nueva</a></p><p>El enlace vence en una hora. Si no lo pediste, ignora este correo.</p>'));
                }
            }
            /* Misma respuesta exista o no el correo */
            $aviso = 'Si el correo está registrado, recibirás las instrucciones en unos minutos.';
        }
    } else {
        $fila = BD::fila('SELECT * FROM {tokens} WHERE token_hash = ? AND expira > ?', [hash('sha256', $token), ahora()]);
        if (!$fila) {
            $error = 'El enlace no es válido o ya venció. Solicita uno nuevo.';
            $pantalla = 'recuperar';
        } elseif (es_post()) {
            $nueva = (string) ($_POST['clave'] ?? '');
            if (mb_strlen($nueva) < 10 || $nueva !== (string) ($_POST['repetir'] ?? '')) {
                $error = 'La contraseña debe tener al menos 10 caracteres y coincidir en ambos campos.';
            } else {
                BD::actualizar('usuarios', ['clave_hash' => password_hash($nueva, PASSWORD_DEFAULT)], (int) $fila['usuario_id']);
                BD::ejecutar('DELETE FROM {tokens} WHERE usuario_id = ?', [$fila['usuario_id']]);
                avisar('Contraseña actualizada. Ya puedes ingresar.');
                redirigir(purl('ingresar'));
            }
        }
    }
    acceso_vista($pantalla, $token, $error, $aviso);
}

function acceso_vista(string $pantalla, string $token, string $error, string $aviso): void
{
    $sitio = Ajustes::obtener('nombre_sitio');
    $titulos = ['ingresar' => '¡Bienvenido!', 'recuperar' => 'Recuperar contraseña', 'restablecer' => 'Nueva contraseña'];
    $destello = $_SESSION['avisos'][0][1] ?? '';
    unset($_SESSION['avisos']);
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>Ingresar · <?= e($sitio) ?></title>
  <link rel="icon" type="image/svg+xml" href="<?= e(recurso('recursos/logo.svg')) ?>">
  <link rel="stylesheet" href="<?= e(recurso('recursos/panel/estilos.css')) ?>">
  <link rel="stylesheet" href="<?= e(recurso('recursos/panel/panel.css')) ?>">
</head>
<body>
  <div class="cargador" id="cargador" role="status"><div class="giro"></div><span>Cargando…</span></div>
  <main class="login">
    <section class="login-arte">
      <span class="burbuja b1"></span><span class="burbuja b2"></span><span class="burbuja b3"></span>
      <div class="marca"><img class="marca-img" src="<?= e(recurso('recursos/logo.svg')) ?>" alt="Web Redacta"><span class="marca-texto"><strong><?= e($sitio) ?></strong><small>Web Redacta</small></span></div>
      <div><h2>Publica, ordena y difunde.</h2><p>Noticias, medios, publicidad y boletines en un solo lugar.</p></div>
      <div></div>
    </section>
    <section class="login-panel">
      <div class="login-caja">
        <div><h1><?= e($titulos[$pantalla]) ?></h1></div>
        <?php if ($error): ?><div class="alerta a-rojo"><div><?= e($error) ?></div></div><?php endif; ?>
        <?php if ($aviso || $destello): ?><div class="alerta a-verde"><div><?= e($aviso ?: $destello) ?></div></div><?php endif; ?>
        <form class="pila" method="post" action="<?= e(purl($pantalla . ($pantalla === 'restablecer' ? '/' . $token : ''))) ?>">
          <?= campo_csrf() ?>
          <?php if ($pantalla !== 'restablecer'): ?>
          <div class="campo"><label for="correo">Correo</label><input class="control" id="correo" name="correo" type="email" required autocomplete="username"></div>
          <?php endif; ?>
          <?php if ($pantalla !== 'recuperar'): ?>
          <div class="campo"><label for="clave">Contraseña</label><input class="control" id="clave" name="clave" type="password" required autocomplete="<?= $pantalla === 'ingresar' ? 'current' : 'new' ?>-password"></div>
          <?php endif; ?>
          <?php if ($pantalla === 'restablecer'): ?>
          <div class="campo"><label for="repetir">Repetir contraseña</label><input class="control" id="repetir" name="repetir" type="password" required autocomplete="new-password"></div>
          <?php endif; ?>
          <button type="submit" class="btn btn-bloque"><?= $pantalla === 'ingresar' ? 'Ingresar' : ($pantalla === 'recuperar' ? 'Enviar enlace' : 'Guardar') ?></button>
        </form>
        <p class="nota" style="text-align:center">
          <?php if ($pantalla === 'ingresar'): ?><a href="<?= e(purl('recuperar')) ?>">¿Olvidaste tu contraseña?</a>
          <?php else: ?><a href="<?= e(purl('ingresar')) ?>">Volver al ingreso</a><?php endif; ?>
        </p>
      </div>
    </section>
  </main>
  <script src="<?= e(recurso('recursos/panel/iconos.js')) ?>"></script>
  <script src="<?= e(recurso('recursos/panel/app.js')) ?>"></script>
</body>
</html>
<?php
}

function acceso_perfil(): void
{
    $u = BD::fila('SELECT * FROM {usuarios} WHERE id = ?', [usuario_actual()['id']]);
    if (es_post()) {
        $nombre = post('nombre');
        $correo = mb_strtolower(post('correo'));
        $nueva = (string) ($_POST['nueva'] ?? '');
        if (!password_verify((string) ($_POST['actual'] ?? ''), $u['clave_hash'])) {
            volver('perfil', 'La contraseña actual no es correcta.', 'error');
        }
        if ($nombre === '' || !filter_var($correo, FILTER_VALIDATE_EMAIL) || BD::valor('SELECT 1 FROM {usuarios} WHERE correo = ? AND id <> ?', [$correo, $u['id']])) {
            volver('perfil', 'Revisa el nombre y el correo (no puede estar en uso).', 'error');
        }
        $datos = ['nombre' => $nombre, 'correo' => $correo];
        if ($nueva !== '') {
            if (mb_strlen($nueva) < 10) {
                volver('perfil', 'La contraseña nueva debe tener al menos 10 caracteres.', 'error');
            }
            $datos['clave_hash'] = password_hash($nueva, PASSWORD_DEFAULT);
            $_SESSION['huella'] = hash('sha256', $datos['clave_hash']);
        }
        BD::actualizar('usuarios', $datos, (int) $u['id']);
        volver('perfil', 'Perfil actualizado.');
    }
    $html = '<form class="tarjeta" method="post" data-validar>' . campo_csrf() . '<div class="campos">'
        . '<div class="campo c-6"><label>Nombre</label><input class="control" name="nombre" value="' . e($u['nombre']) . '" required></div>'
        . '<div class="campo c-6"><label>Correo</label><input class="control" type="email" name="correo" value="' . e($u['correo']) . '" required></div>'
        . '<div class="campo c-6"><label>Contraseña actual</label><input class="control" type="password" name="actual" required autocomplete="current-password"></div>'
        . '<div class="campo c-6"><label>Contraseña nueva (opcional)</label><input class="control" type="password" name="nueva" minlength="10" autocomplete="new-password"></div>'
        . '</div><div class="barra-guardar"><button class="btn">Guardar</button></div></form>';
    panel_vista('Mi perfil', $html, '');
}
