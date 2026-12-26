<?php
/* Usuarios del sistema: administradores y publicadores. */
declare(strict_types=1);

function panel_usuarios(array $partes): void
{
    $yo = (int) usuario_actual()['id'];
    if (es_post()) {
        $id = (int) post('id');
        if (post('accion') === 'eliminar') {
            if ($id === $yo) {
                volver('usuarios', 'No puedes eliminar tu propia cuenta.', 'error');
            }
            BD::ejecutar('DELETE FROM {tokens} WHERE usuario_id = ?', [$id]);
            BD::eliminar('usuarios', $id);
            registrar_actividad('Usuario eliminado', "id $id");
            volver('usuarios', 'Usuario eliminado. Sus publicaciones se conservan.');
        }
        $nombre = mb_substr(post('nombre'), 0, 120);
        $correo = mb_strtolower(post('correo'));
        $clave = (string) ($_POST['clave'] ?? '');
        $destino = $id ? "usuarios/$id" : 'usuarios';
        if ($nombre === '' || !filter_var($correo, FILTER_VALIDATE_EMAIL) || BD::valor('SELECT 1 FROM {usuarios} WHERE correo = ? AND id <> ?', [$correo, $id])) {
            volver($destino, 'Revisa el nombre y el correo (no puede repetirse).', 'error');
        }
        if ((!$id || $clave !== '') && mb_strlen($clave) < 10) {
            volver($destino, 'La contraseña debe tener al menos 10 caracteres.', 'error');
        }
        $datos = ['nombre' => $nombre, 'correo' => $correo, 'rol' => post('rol') === 'administrador' ? 'administrador' : 'publicador', 'activo' => post('activo') === '1' ? 1 : 0];
        /* Nadie puede quitarse a sí mismo el acceso: siempre queda un administrador */
        if ($id === $yo) {
            $datos['rol'] = 'administrador';
            $datos['activo'] = 1;
        }
        if ($clave !== '') {
            $datos['clave_hash'] = password_hash($clave, PASSWORD_DEFAULT);
            if ($id === $yo) {
                $_SESSION['huella'] = hash('sha256', $datos['clave_hash']);
            }
        }
        $id ? BD::actualizar('usuarios', $datos, $id) : BD::insertar('usuarios', $datos + ['creado' => ahora()]);
        registrar_actividad('Usuario guardado', $correo);
        volver('usuarios', 'Usuario guardado.');
    }

    $actual = BD::fila('SELECT * FROM {usuarios} WHERE id = ?', [(int) ($partes[0] ?? 0)]) ?? ['id' => 0, 'nombre' => '', 'correo' => '', 'rol' => 'publicador', 'activo' => 1];
    $html = '<section class="tarjeta"><div class="tabla-contenedor"><table class="tabla"><thead><tr><th class="fija">Nombre</th><th>Correo</th><th>Rol</th><th>Estado</th><th>Último ingreso</th><th></th></tr></thead><tbody>';
    foreach (BD::filas('SELECT * FROM {usuarios} ORDER BY nombre') as $u) {
        $html .= '<tr><td class="fija"><a href="' . e(purl('usuarios/' . $u['id'])) . '">' . e($u['nombre']) . '</a></td><td>' . e($u['correo']) . '</td><td>' . ucfirst($u['rol']) . '</td>'
            . '<td><span class="etiqueta ' . ($u['activo'] ? 'e-verde">Activo' : 'e-rojo">Inactivo') . '</span></td><td>' . (fecha($u['ultimo_ingreso']) ?: 'Nunca') . '</td><td class="celda-acciones">'
            . '<a class="btn-icono" title="Editar" href="' . e(purl('usuarios/' . $u['id'])) . '">' . icono('editar') . '</a>';
        if ((int) $u['id'] !== $yo) {
            $html .= '<form method="post" class="en-linea" action="' . e(purl('usuarios')) . '">' . campo_csrf() . '<input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="' . (int) $u['id'] . '">'
                . '<button class="btn-icono" title="Eliminar" data-confirmar="borrar">' . icono('borrar') . '</button></form>';
        }
        $html .= '</td></tr>';
    }
    $html .= '</tbody></table></div></section>';

    $formulario = '<form method="post" action="' . e(purl('usuarios')) . '" data-validar>' . campo_csrf() . '<input type="hidden" name="id" value="' . (int) $actual['id'] . '"><div class="campos">'
        . '<div class="campo c-6"><label>Nombre</label><input class="control" name="nombre" required value="' . e($actual['nombre']) . '"></div>'
        . '<div class="campo c-6"><label>Correo</label><input class="control" type="email" name="correo" required value="' . e($actual['correo']) . '"></div>'
        . '<div class="campo c-6"><label>Contraseña' . ($actual['id'] ? ' (vacía: no cambia)' : '') . '</label><input class="control" type="password" name="clave" minlength="10" autocomplete="new-password"' . ($actual['id'] ? '' : ' required') . '></div>'
        . '<div class="campo c-6"><label>Rol</label><select class="control" name="rol">' . opciones_select(['publicador' => 'Publicador: noticias y medios', 'administrador' => 'Administrador: todo'], $actual['rol']) . '</select></div>'
        . '<div class="campo c-12"><label class="interruptor"><input type="checkbox" role="switch" name="activo" value="1"' . ($actual['activo'] ? ' checked' : '') . '>Activo</label></div></div>'
        . modal_botones() . '</form>';
    $html .= modal('modal-usuario', $actual['id'] ? 'Editar usuario' : 'Nuevo usuario', $formulario, $actual['id'] ? purl('usuarios') : '');

    panel_vista('Usuarios', $html, 'usuarios', ['acciones' => boton_modal('modal-usuario', 'Nuevo usuario')]);
}
