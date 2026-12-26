<?php
/* Importación única de noticias desde el WordPress anterior. Se quita del proyecto después de usarla.
   Solo responde a un POST con la clave guardada en el ajuste clave_importar. */
declare(strict_types=1);

function importar_bajar(string $url): string
{
    if (!str_starts_with($url, 'https://www.chillanonline.cl/')) {
        throw new RuntimeException('Dirección no permitida');
    }
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_USERAGENT => 'WebRedacta/1.0', CURLOPT_FOLLOWLOCATION => false]);
    $cuerpo = curl_exec($c);
    $estado = curl_getinfo($c, CURLINFO_HTTP_CODE);
    if ($cuerpo === false || $estado !== 200) {
        throw new RuntimeException("No se pudo leer $url ($estado)");
    }
    return $cuerpo;
}

function importar_texto(string $html): string
{
    return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

/* Trae las noticias recientes de una categoría; se detiene a los 20 s y avisa cuántas faltan */
function importar_categoria(string $slug, int $cuantas): array
{
    $api = 'https://www.chillanonline.cl/V7/wp-json/wp/v2';
    $categoria = (int) BD::valor('SELECT id FROM {categorias} WHERE slug = ?', [$slug]);
    $origen = json_decode(importar_bajar("$api/categories?slug=" . rawurlencode($slug)), true)[0]['id'] ?? 0;
    if (!$categoria || !$origen) {
        return ['nuevas' => 0, 'pendientes' => 0, 'errores' => ["Categoría desconocida: $slug"]];
    }
    $notas = json_decode(importar_bajar("$api/posts?categories=$origen&per_page=$cuantas&_embed=wp:featuredmedia"), true) ?: [];
    $autor = (int) BD::valor("SELECT id FROM {usuarios} WHERE rol = 'administrador' ORDER BY id LIMIT 1");
    $inicio = microtime(true);
    $resultado = ['nuevas' => 0, 'pendientes' => 0, 'errores' => []];
    foreach ($notas as $n) {
        $direccion = mb_substr((string) $n['slug'], 0, 180);
        $id = (int) BD::valor('SELECT id FROM {publicaciones} WHERE slug = ?', [$direccion]);
        if (!$id) {
            if (microtime(true) - $inicio > 20) {
                $resultado['pendientes']++;
                continue;
            }
            $titulo = mb_substr(importar_texto($n['title']['rendered']), 0, 250);
            $imagen = null;
            $foto = $n['_embedded']['wp:featuredmedia'][0]['source_url'] ?? '';
            $temporal = tempnam(sys_get_temp_dir(), 'wr');
            try {
                file_put_contents($temporal, importar_bajar($foto));
                $imagen = Medios::incorporar($temporal, basename((string) parse_url($foto, PHP_URL_PATH)), $autor, $titulo)['id'];
            } catch (Throwable $e) {
                $resultado['errores'][] = "Foto de $direccion: " . $e->getMessage();
            }
            @unlink($temporal);
            $fecha = date('Y-m-d H:i:s', strtotime($n['date']));
            $id = BD::insertar('publicaciones', [
                'tipo' => 'noticia', 'titulo' => $titulo, 'slug' => $direccion,
                'bajada' => resumen($n['excerpt']['rendered'] ?? '', 250),
                'contenido' => Sanitizador::limpiar($n['content']['rendered']),
                'imagen_id' => $imagen, 'estado' => 'publicada', 'fecha_publicacion' => $fecha, 'destacada' => 0,
                'autor_id' => $autor, 'etiquetas' => '', 'creado' => $fecha, 'actualizado' => ahora(),
            ]);
            $resultado['nuevas']++;
        }
        if (!BD::valor('SELECT 1 FROM {publicacion_categoria} WHERE publicacion_id = ? AND categoria_id = ?', [$id, $categoria])) {
            BD::ejecutar('INSERT INTO {publicacion_categoria} (publicacion_id, categoria_id) VALUES (?, ?)', [$id, $categoria]);
        }
    }
    Cache::limpiar();
    return $resultado;
}
