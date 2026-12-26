<?php
/* Redacción y envío de boletines. */
declare(strict_types=1);

require_once WR_RAIZ . '/app/modulos/boletines.php';

function panel_boletines(array $partes): void
{
    $accion = $partes[0] ?? '';
    if ($accion === 'procesar' && es_post()) {
        $r = Boletines::procesar(25);
        $tipo = $r['errores'] ? 'error' : 'exito';
        volver('boletines', "Enviados: {$r['enviados']}. Errores: {$r['errores']}. Pendientes: {$r['pendientes']}."
            . ($r['errores'] ? ' ' . Correo::$ultimoError : ($r['pendientes'] && !$r['enviados'] ? ' Se alcanzó el límite por hora.' : '')), $tipo);
    }
    if ($accion === 'nuevo' || ctype_digit($accion)) {
        boletines_editor((int) $accion);
        return;
    }
    if (es_post() && post('accion') === 'eliminar') {
        BD::ejecutar('DELETE FROM {cola_correos} WHERE boletin_id = ?', [(int) post('id')]);
        BD::eliminar('boletines', (int) post('id'));
        volver('boletines', 'Boletín eliminado.');
    }

    $filas = BD::filas("SELECT b.id, b.asunto, b.para_que, b.estado, b.creado,
        COUNT(q.id) AS total, COALESCE(SUM(q.estado = 'enviado'), 0) AS enviados, COALESCE(SUM(q.estado = 'error'), 0) AS fallidos
        FROM {boletines} b LEFT JOIN {cola_correos} q ON q.boletin_id = b.id GROUP BY b.id, b.asunto, b.para_que, b.estado, b.creado ORDER BY b.id DESC LIMIT 100");
    $html = '<section class="tarjeta"><div class="tabla-contenedor"><table class="tabla"><thead><tr><th class="fija">Asunto</th><th>Para</th><th>Estado</th><th>Creado</th><th class="num">Destinatarios</th><th class="num">Enviados</th><th class="num">Fallidos</th><th></th></tr></thead><tbody>';
    foreach ($filas as $b) {
        $color = ['borrador' => 'e-naranja', 'enviando' => 'e-indigo', 'enviado' => 'e-verde'][$b['estado']];
        $html .= '<tr><td class="fija"><a href="' . e(purl('boletines/' . $b['id'])) . '">' . e($b['asunto']) . '</a></td><td>' . e($b['para_que']) . '</td>'
            . '<td><span class="etiqueta ' . $color . '">' . e($b['estado']) . '</span></td><td>' . fecha($b['creado']) . '</td>'
            . '<td class="num">' . numero($b['total']) . '</td><td class="num">' . numero($b['enviados']) . '</td><td class="num">' . numero($b['fallidos']) . '</td>'
            . '<td class="celda-acciones"><form method="post" class="en-linea">' . campo_csrf() . '<input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="' . (int) $b['id'] . '">'
            . '<button class="btn-icono" title="Eliminar" data-confirmar="borrar">' . icono('borrar') . '</button></form></td></tr>';
    }
    $html .= '</tbody></table></div>' . ($filas ? '' : '<div class="vacio"><strong>Todavía no hay boletines</strong></div>') . '</section>';

    $pendientes = Boletines::pendientes();
    $cron = Correo::url('tareas/' . Ajustes::obtener('clave_tareas'));
    $html .= '<section class="tarjeta"><div class="tarjeta-titulo"><div><h2>Envío</h2><p>' . numero($pendientes) . ' correos pendientes · límite de ' . numero(Ajustes::obtener('correo_por_hora')) . ' por hora</p></div></div>'
        . ($pendientes ? '<form method="post" action="' . e(purl('boletines/procesar')) . '">' . campo_csrf() . '<button class="btn">' . icono('correo') . 'Enviar lote ahora</button></form>' : '')
        . '<p class="nota">Para que se envíen solos, crea en el hosting una tarea programada cada 5 minutos:<br><code>curl -s ' . e($cron) . '</code></p></section>';

    panel_vista('Boletines', $html, 'boletines', ['acciones' => '<a class="btn" href="' . e(purl('boletines/nuevo')) . '">' . icono('mas') . 'Nuevo boletín</a>']);
}

function boletines_editor(int $id): void
{
    $b = $id ? BD::fila('SELECT * FROM {boletines} WHERE id = ?', [$id]) : null;
    if ($id && !$b) {
        volver('boletines', 'El boletín no existe.', 'error');
    }
    $b ??= ['id' => 0, 'asunto' => '', 'contenido' => '', 'para_que' => '', 'estado' => 'borrador'];
    $listas = array_column(BD::filas('SELECT nombre FROM {listas} ORDER BY nombre'), 'nombre', 'nombre');

    if (es_post()) {
        $asunto = mb_substr(post('asunto'), 0, 200);
        $lista = post('para_que');
        if ($asunto === '' || !isset($listas[$lista])) {
            volver('boletines/' . ($id ?: 'nuevo'), 'Indica el asunto y para quién es.', 'error');
        }
        $contenido = (string) ($_POST['contenido'] ?? '');
        /* Las noticias elegidas se agregan al final con su resumen */
        foreach (array_map('intval', (array) ($_POST['noticias'] ?? [])) as $noticia) {
            $p = BD::fila('SELECT * FROM {publicaciones} WHERE id = ?', [$noticia]);
            if ($p) {
                $enlace = e(rtrim(Correo::url(''), '/') . substr(Contenido::enlace($p), strlen(ruta_base())));
                $medio = $p['imagen_id'] ? BD::fila('SELECT * FROM {medios} WHERE id = ?', [$p['imagen_id']]) : null;
                $contenido .= '<hr><h3><a href="' . $enlace . '">' . e($p['titulo']) . '</a></h3>'
                    . ($medio ? '<p><a href="' . $enlace . '"><img src="' . e(Medios::direccion($medio, 'media')) . '" alt="" width="560"></a></p>' : '')
                    . '<p>' . e($p['bajada']) . '</p><p><a href="' . $enlace . '">Leer más</a></p>';
            }
        }
        $datos = ['asunto' => $asunto, 'para_que' => $lista, 'contenido' => Sanitizador::limpiar(Contenido::paraGuardar($contenido))];
        if ($id) {
            BD::actualizar('boletines', $datos, $id);
        } else {
            $id = BD::insertar('boletines', $datos + ['creado' => ahora()]);
        }
        $boletin = $datos + ['id' => $id];
        if (post('accion') === 'prueba') {
            $ok = Correo::enviar(usuario_actual()['correo'], '[Prueba] ' . $asunto, Boletines::componer($boletin, Correo::url('')));
            volver("boletines/$id", $ok ? 'Prueba enviada a ' . usuario_actual()['correo'] . '.' : 'No se pudo enviar: ' . Correo::$ultimoError, $ok ? 'exito' : 'error');
        }
        if (post('accion') === 'enviar') {
            $total = Boletines::encolar($boletin);
            registrar_actividad('Boletín enviado', $asunto);
            volver('boletines', $total ? numero($total) . ' correos en cola. Presiona «Enviar lote ahora» o espera la tarea programada.' : 'No hay suscriptores activos nuevos para este envío.', $total ? 'exito' : 'error');
        }
        volver("boletines/$id", 'Boletín guardado.');
    }

    $noticias = '';
    foreach (Contenido::publicadas([], 12) as $p) {
        $noticias .= '<label class="opcion-cat"><input type="checkbox" name="noticias[]" value="' . (int) $p['id'] . '"> ' . e($p['titulo']) . '</label>';
    }
    $html = '<form method="post">' . campo_csrf() . '<div class="editor-rejilla"><section class="tarjeta">'
        . '<div class="campo"><label>Asunto</label><input class="control titulo-grande" name="asunto" maxlength="200" required value="' . e($b['asunto']) . '"></div>'
        . '<div class="campo"><label>Mensaje</label><textarea name="contenido" data-editor>' . e(Contenido::paraMostrar($b['contenido'])) . '</textarea></div></section>'
        . '<div class="editor-lateral"><section class="tarjeta"><div class="campo"><label>Para quién</label><select class="control" name="para_que" required>' . opciones_select($listas, $b['para_que']) . '</select></div>'
        . '<button class="btn btn-blanco btn-bloque" name="accion" value="guardar">' . icono('guardar') . 'Guardar</button>'
        . '<button class="btn btn-suave btn-bloque" name="accion" value="prueba">Enviarme una prueba</button>'
        . '<button class="btn btn-bloque" name="accion" value="enviar" data-confirmar="guardar" data-titulo="¿Enviar el boletín?" data-mensaje="Se enviará a todos los suscriptores activos de la lista.">' . icono('correo') . 'Enviar</button></section>'
        . '<section class="tarjeta"><div class="tarjeta-titulo"><h2>Agregar noticias</h2></div><div class="lista-cat">' . $noticias . '</div><p class="nota">Las marcadas se añaden al guardar.</p></section></div></div></form>';

    panel_vista($id ? 'Editar boletín' : 'Nuevo boletín', $html, 'boletines', ['editor' => true,
        'acciones' => '<a class="btn btn-blanco" href="' . e(purl('boletines')) . '">' . icono('volver') . 'Volver</a>']);
}
