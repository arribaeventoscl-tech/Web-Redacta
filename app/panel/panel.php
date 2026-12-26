<?php
/* Panel de administración: despacho de módulos, plantilla común y ayudas. */
declare(strict_types=1);

/* módulo => [título, icono, grupo, solo administradores] */
const MODULOS = [
    'inicio' => ['Inicio', 'grafico', 'General', false],
    'publicaciones' => ['Publicaciones', 'editar', 'Contenido', false],
    'categorias' => ['Categorías', 'componentes', 'Contenido', true],
    'medios' => ['Medios', 'subir', 'Contenido', false],
    'menus' => ['Menús', 'menu', 'Apariencia', true],
    'diseno' => ['Diseño', 'lateral', 'Apariencia', true],
    'bloques' => ['Bloques del sitio', 'componentes', 'Apariencia', true],
    'publicidad' => ['Publicidad', 'dinero', 'Negocio', true],
    'suscriptores' => ['Suscriptores', 'personas', 'Comunicación', true],
    'boletines' => ['Boletines', 'correo', 'Comunicación', true],
    'usuarios' => ['Usuarios', 'escudo', 'Sistema', true],
    'ajustes' => ['Ajustes', 'ajustes', 'Sistema', true],
];

/* grupo => [texto en el menú superior, icono] */
const GRUPOS = [
    'General' => ['Inicio', 'inicio'],
    'Contenido' => ['Contenido', 'editar'],
    'Apariencia' => ['Apariencia', 'lateral'],
    'Negocio' => ['Negocio', 'dinero'],
    'Comunicación' => ['Comunicación', 'correo'],
    'Sistema' => ['Sistema', 'ajustes'],
];

function purl(string $ruta = '', array $parametros = []): string
{
    return url(rtrim(Config::obtener('panel') . '/' . $ruta, '/'), $parametros);
}

function avisar(string $mensaje, string $tipo = 'exito'): void
{
    $_SESSION['avisos'][] = [$tipo, $mensaje];
}

function volver(string $ruta, string $mensaje = '', string $tipo = 'exito'): never
{
    if ($mensaje !== '') {
        avisar($mensaje, $tipo);
    }
    redirigir(purl($ruta));
}

function icono(string $nombre, string $clase = ''): string
{
    return '<svg class="icono ' . $clase . '" aria-hidden="true"><use href="#i-' . $nombre . '"></use></svg>';
}

/* Atributo para entregar datos a JavaScript sin scripts en línea */
function datos_json(mixed $datos): string
{
    return e(json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

function opciones_select(array $opciones, mixed $elegida): string
{
    $html = '';
    foreach ($opciones as $valor => $texto) {
        $html .= '<option value="' . e($valor) . '"' . ((string) $valor === (string) $elegida ? ' selected' : '') . '>' . e($texto) . '</option>';
    }
    return $html;
}

function panel_ejecutar(string $ruta): void
{
    cabeceras_seguridad(true);
    $partes = $ruta === '' ? ['inicio'] : explode('/', $ruta);
    $modulo = array_shift($partes);

    try {
        BD::conectar();
        BD::valor('SELECT 1 FROM {usuarios} LIMIT 1');
    } catch (PDOException $e) {
        error_log('BD panel: ' . $e->getMessage());
        /* Sin base de datos el panel se convierte en la pantalla de rescate */
        redirigir(ruta_base() . (url_limpias() ? '/rescate' : '/rescate.php'));
    }

    sesion_iniciar();
    require __DIR__ . '/acceso.php';

    if (in_array($modulo, ['ingresar', 'recuperar', 'restablecer'], true)) {
        acceso_ejecutar($modulo, $partes);
        return;
    }
    if (!usuario_actual()) {
        redirigir(purl('ingresar'));
    }
    if (es_post()) {
        exigir_csrf();
    }
    if ($modulo === 'salir' && es_post()) {
        $_SESSION = [];
        session_destroy();
        setcookie('wr_panel', '', time() - 3600, ruta_base() . '/');
        redirigir(purl('ingresar'));
    }
    if ($modulo === 'perfil') {
        acceso_perfil();
        return;
    }
    if (!isset(MODULOS[$modulo]) || (MODULOS[$modulo][3] && !es_administrador())) {
        http_response_code(404);
        panel_vista('No encontrado', '<div class="tarjeta"><p>La sección no existe o no tienes permiso para verla.</p><a class="btn" href="' . e(purl()) . '">Volver al inicio</a></div>', '');
        return;
    }
    require __DIR__ . "/$modulo.php";
    ('panel_' . $modulo)($partes);
}

/* Envuelve el contenido con cabecera, menú lateral y scripts */
function panel_vista(string $titulo, string $contenido, string $modulo, array $opciones = []): void
{
    $u = usuario_actual();
    $iniciales = mb_strtoupper(mb_substr($u['nombre'], 0, 2));
    $sitio = Ajustes::obtener('nombre_sitio');
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="robots" content="noindex, nofollow">
  <meta name="csrf" content="<?= e(token_csrf()) ?>">
  <meta name="panel" content="<?= e(purl()) ?>">
  <title><?= e($titulo) ?> · <?= e($sitio) ?></title>
  <link rel="icon" type="image/svg+xml" href="<?= e(recurso('recursos/logo.svg')) ?>">
  <link rel="stylesheet" href="<?= e(recurso('recursos/panel/estilos.css')) ?>">
<?php if (!empty($opciones['editor'])): ?>
  <link rel="stylesheet" href="<?= e(recurso('recursos/jodit/jodit.min.css')) ?>">
<?php endif; ?>
  <link rel="stylesheet" href="<?= e(recurso('recursos/panel/panel.css')) ?>">
</head>
<body>
  <div class="cargador" id="cargador" role="status"><div class="giro"></div><span>Cargando…</span></div>
  <a class="saltar" href="#principal">Saltar al contenido</a>
  <header class="cabecera">
    <button type="button" class="btn-icono solo-movil" data-abrir-lateral aria-label="Abrir menú"><?= icono('menu') ?></button>
    <a class="marca" href="<?= e(purl()) ?>">
      <img class="marca-img" src="<?= e(recurso('recursos/logo.svg')) ?>" alt="Web Redacta">
      <span class="marca-texto"><strong><?= e($sitio) ?></strong><small>Web Redacta</small></span>
    </a>
    <nav class="modulos" aria-label="Secciones">
<?php
    $grupoActual = MODULOS[$modulo][2] ?? 'General';
    $mostrados = [];
    foreach (MODULOS as $clave => [, , $g, $soloAdmin]) {
        if (isset($mostrados[$g]) || ($soloAdmin && !es_administrador())) {
            continue;
        }
        $mostrados[$g] = true;
        echo '<a' . ($g === $grupoActual ? ' class="activo" aria-current="true"' : '') . ' href="' . e(purl($clave === 'inicio' ? '' : $clave)) . '">'
            . icono(GRUPOS[$g][1]) . e(GRUPOS[$g][0]) . '</a>';
    }
?>
    </nav>
    <div class="cabecera-acciones">
      <button type="button" class="btn-icono solo-escritorio" data-contraer aria-label="Contraer o expandir el menú lateral"><?= icono('lateral') ?></button>
      <a class="btn-icono" href="<?= e(url()) ?>" target="_blank" rel="noopener" title="Ver el sitio" aria-label="Ver el sitio"><?= icono('ojo') ?></a>
      <div class="desplegable">
        <button type="button" class="avatar" data-menu="menu-perfil" aria-expanded="false" aria-label="Mi cuenta" style="--c:var(--morado);border:0"><?= e($iniciales) ?></button>
        <div class="desplegable-menu" id="menu-perfil" hidden>
          <span class="item"><span class="avatar" style="--c:var(--morado)"><?= e($iniciales) ?></span><span><strong><?= e($u['nombre']) ?></strong><small><?= e($u['correo']) ?></small></span></span>
          <hr>
          <a href="<?= e(purl('perfil')) ?>"><?= icono('usuario') ?>Mi perfil</a>
          <form method="post" action="<?= e(purl('salir')) ?>"><?= campo_csrf() ?><button class="btn btn-blanco btn-bloque"><?= icono('salir') ?>Cerrar sesión</button></form>
        </div>
      </div>
    </div>
  </header>

  <aside class="lateral" aria-label="Menú principal">
<?php
    $grupo = '';
    foreach (MODULOS as $clave => [$nombre, $dibujo, $g, $soloAdmin]) {
        if ($soloAdmin && !es_administrador()) {
            continue;
        }
        /* En pantallas anchas se ven solo las del grupo elegido arriba; en el celular, todas */
        $otro = $g === $grupoActual ? '' : ' otro-grupo';
        if ($g !== $grupo) {
            echo '<p class="lateral-titulo' . $otro . '">' . e($grupo = $g) . '</p>';
        }
        echo '<a class="' . ($clave === $modulo ? 'activo' : '') . $otro . '"' . ($clave === $modulo ? ' aria-current="page"' : '') . ' href="' . e(purl($clave === 'inicio' ? '' : $clave)) . '" title="' . e($nombre) . '">'
            . '<span class="ficha" style="--c:var(--' . ($clave === $modulo ? 'azul' : 'indigo') . ')">' . icono($dibujo) . '</span><span>' . e($nombre) . '</span></a>';
    }
?>
  </aside>
  <button type="button" class="velo" aria-label="Cerrar menú" hidden></button>

  <main class="contenido" id="principal">
    <div class="pagina-cabecera">
      <div><h1><?= e($titulo) ?></h1><?php if (!empty($opciones['ayuda'])): ?><p><?= e($opciones['ayuda']) ?></p><?php endif; ?></div>
      <div class="acciones"><?= $opciones['acciones'] ?? '' ?></div>
    </div>
    <?= $contenido ?>
  </main>
<?php foreach ($_SESSION['avisos'] ?? [] as [$tipo, $mensaje]): ?>
  <span hidden data-destello="<?= e($tipo) ?>"><?= e($mensaje) ?></span>
<?php endforeach; unset($_SESSION['avisos']); ?>
  <script src="<?= e(recurso('recursos/panel/iconos.js')) ?>"></script>
  <script src="<?= e(recurso('recursos/panel/app.js')) ?>"></script>
  <script src="<?= e(recurso('recursos/panel/tablas.js')) ?>"></script>
  <script src="<?= e(recurso('recursos/panel/graficos.js')) ?>"></script>
<?php if (!empty($opciones['editor'])): ?>
  <script src="<?= e(recurso('recursos/jodit/jodit.min.js')) ?>"></script>
<?php endif; ?>
  <script src="<?= e(recurso('recursos/panel/panel.js')) ?>"></script>
</body>
</html>
<?php
}

/* Ventana modal. Con $volver (al editar) se abre sola y al cerrarla regresa al listado. */
function modal(string $id, string $titulo, string $cuerpo, string $volver = '', string $clase = ''): string
{
    return '<dialog class="dialogo dialogo-form ' . $clase . '" id="' . e($id) . '" aria-label="' . e($titulo) . '"' . ($volver !== '' ? ' data-abierto data-volver="' . e($volver) . '"' : '') . '>'
        . '<div class="dialogo-cabeza"><h2>' . e($titulo) . '</h2><button type="button" class="btn-icono" data-cerrar aria-label="Cerrar">' . icono('x') . '</button></div>'
        . $cuerpo . '</dialog>';
}

/* Pie de un formulario en ventana modal */
function modal_botones(string $texto = 'Guardar'): string
{
    return '<div class="dialogo-botones"><button type="button" class="btn btn-blanco" data-cerrar>Cancelar</button><button class="btn">' . e($texto) . '</button></div>';
}

/* Botón que abre una ventana modal */
function boton_modal(string $id, string $texto, string $clase = ''): string
{
    return '<button type="button" class="btn ' . $clase . '" data-abrir="' . e($id) . '">' . icono('mas') . e($texto) . '</button>';
}

/* Paginación en el servidor */
function paginacion(string $ruta, array $filtros, int $pagina, int $total, int $porPagina): string
{
    $paginas = max(1, (int) ceil($total / $porPagina));
    $html = '<div class="tabla-pie"><span>' . numero($total) . ' registros · página ' . $pagina . ' de ' . $paginas . '</span><div class="paginacion">';
    for ($p = max(1, $pagina - 3); $p <= min($paginas, $pagina + 3); $p++) {
        $html .= '<a class="btn btn-s ' . ($p === $pagina ? '' : 'btn-blanco') . '" href="' . e(purl($ruta, array_filter($filtros, 'strlen') + ['p' => $p])) . '">' . $p . '</a>';
    }
    return $html . '</div></div>';
}

/* Envía un CSV que Excel abre bien y sin fórmulas inyectadas */
function descargar_csv(string $nombre, array $encabezados, iterable $filas): never
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $nombre . '-' . date('Ymd') . '.csv"');
    $salida = fopen('php://output', 'w');
    fwrite($salida, "\xEF\xBB\xBF");
    fputcsv($salida, $encabezados, ';', '"', '');
    foreach ($filas as $fila) {
        fputcsv($salida, array_map(fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : $v, array_values($fila)), ';', '"', '');
    }
    exit;
}
