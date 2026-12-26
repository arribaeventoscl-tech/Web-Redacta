<?php
/* Consultas y reglas de publicaciones, categorías y menús. */
declare(strict_types=1);

final class Contenido
{
    private static ?array $categorias = null;

    /* Árbol aplanado en orden, con su nivel de profundidad */
    public static function categorias(): array
    {
        if (self::$categorias === null) {
            $hijos = [];
            foreach (BD::filas('SELECT * FROM {categorias} ORDER BY orden, nombre') as $c) {
                $hijos[(int) $c['padre_id']][] = $c;
            }
            self::$categorias = [];
            $recorrer = function (int $padre, int $nivel) use (&$recorrer, $hijos): void {
                foreach ($hijos[$padre] ?? [] as $c) {
                    if ($nivel > 10 || isset(self::$categorias[$c['id']])) {
                        continue;
                    }
                    self::$categorias[$c['id']] = $c + ['nivel' => $nivel];
                    $recorrer((int) $c['id'], $nivel + 1);
                }
            };
            $recorrer(0, 0);
        }
        return self::$categorias;
    }

    public static function descendientes(int $id): array
    {
        $ids = [$id];
        foreach (self::categorias() as $c) {
            if (in_array((int) $c['padre_id'], $ids, true)) {
                $ids[] = (int) $c['id'];
            }
        }
        return $ids;
    }

    /* Publicaciones visibles. Filtros: tipo, categoria, etiqueta, buscar, destacada, excluir, orden */
    public static function publicadas(array $filtros = [], int $limite = 12, int $desde = 0): array
    {
        [$donde, $parametros] = self::condiciones($filtros);
        $orden = ($filtros['orden'] ?? '') === 'leidas' ? 'p.lecturas DESC, p.fecha_publicacion DESC' : 'p.fecha_publicacion DESC, p.id DESC';
        return BD::filas(
            "SELECT p.id, p.tipo, p.titulo, p.slug, p.bajada, p.fecha_publicacion, p.lecturas, p.destacada, p.autor_id,
                    m.ruta, m.variantes, m.ancho, m.alto, m.alt
             FROM {publicaciones} p LEFT JOIN {medios} m ON m.id = p.imagen_id
             WHERE $donde ORDER BY $orden LIMIT ? OFFSET ?",
            [...$parametros, $limite, $desde]
        );
    }

    public static function contar(array $filtros = []): int
    {
        [$donde, $parametros] = self::condiciones($filtros);
        return (int) BD::valor("SELECT COUNT(*) FROM {publicaciones} p WHERE $donde", $parametros);
    }

    private static function condiciones(array $f): array
    {
        $donde = ["p.estado = 'publicada'", 'p.fecha_publicacion <= ?', 'p.tipo = ?'];
        $parametros = [ahora(), $f['tipo'] ?? 'noticia'];
        if (!empty($f['categoria'])) {
            $ids = self::descendientes((int) $f['categoria']);
            $donde[] = 'EXISTS (SELECT 1 FROM {publicacion_categoria} pc WHERE pc.publicacion_id = p.id AND pc.categoria_id IN (' . implode(',', array_fill(0, count($ids), '?')) . '))';
            array_push($parametros, ...$ids);
        }
        if (!empty($f['etiqueta'])) {
            $donde[] = "CONCAT(',', p.etiquetas, ',') LIKE ?";
            $parametros[] = '%,' . addcslashes($f['etiqueta'], '%_\\') . ',%';
        }
        if (!empty($f['buscar'])) {
            $donde[] = '(p.titulo LIKE ? OR p.bajada LIKE ? OR p.contenido LIKE ?)';
            $patron = '%' . addcslashes(mb_substr($f['buscar'], 0, 80), '%_\\') . '%';
            array_push($parametros, $patron, $patron, $patron);
        }
        if (!empty($f['destacada'])) {
            $donde[] = 'p.destacada = 1';
        }
        if (!empty($f['excluir'])) {
            $ids = array_map('intval', $f['excluir']);
            $donde[] = 'p.id NOT IN (' . implode(',', $ids) . ')';
        }
        return [implode(' AND ', $donde), $parametros];
    }

    public static function enlace(array $publicacion): string
    {
        return url(($publicacion['tipo'] === 'pagina' ? '' : 'noticia/') . $publicacion['slug']);
    }

    /* Palabras que no puede usar una página porque ya son direcciones del sistema */
    public static function slugLibre(string $tabla, string $base, int $id = 0): string
    {
        $reservados = ['noticia', 'categoria', 'etiqueta', 'buscar', 'suscribir', 'confirmar', 'baja', 'contar', 'ir', 'rss', 'tareas', 'rescate',
            'medios', 'recursos', 'plantillas', 'app', 'config', 'almacen', 'vista-previa', (string) Config::obtener('panel')];
        $slug = $base;
        for ($n = 2; in_array($slug, $reservados, true) || BD::valor("SELECT 1 FROM {{$tabla}} WHERE slug = ? AND id <> ?", [$slug, $id]); $n++) {
            $slug = "$base-$n";
        }
        return $slug;
    }

    /* Convierte las direcciones de medios a una marca portátil y viceversa */
    public static function paraGuardar(string $html): string
    {
        return str_replace([origen() . ruta_base() . '/medios/', ruta_base() . '/medios/'], '{medios}/', $html);
    }

    public static function paraMostrar(string $html): string
    {
        return str_replace('{medios}/', ruta_base() . '/medios/', $html);
    }

    /* Menú como árbol: cada elemento con su dirección y sus hijos */
    public static function menu(int $id): array
    {
        $elementos = BD::filas(
            "SELECT e.*, c.slug AS categoria_slug, c.nombre AS categoria_nombre, p.slug AS pub_slug, p.tipo AS pub_tipo, p.titulo AS pub_titulo
             FROM {menu_elementos} e
             LEFT JOIN {categorias} c ON e.tipo = 'categoria' AND c.id = e.referencia_id
             LEFT JOIN {publicaciones} p ON e.tipo IN ('pagina', 'publicacion') AND p.id = e.referencia_id AND p.estado = 'publicada'
             WHERE e.menu_id = ? ORDER BY e.orden", [$id]);
        $arbol = [];
        $pila = [];
        foreach ($elementos as $el) {
            [$direccion, $titulo] = match ($el['tipo']) {
                'inicio' => [url(), 'Inicio'],
                'categoria' => [$el['categoria_slug'] ? url('categoria/' . $el['categoria_slug']) : null, $el['categoria_nombre']],
                'pagina', 'publicacion' => [$el['pub_slug'] ? self::enlace(['tipo' => $el['pub_tipo'], 'slug' => $el['pub_slug']]) : null, $el['pub_titulo']],
                default => [enlace_fijo($el['url']), $el['url']],
            };
            if ($direccion === null) {
                continue;
            }
            $nodo = ['titulo' => $el['titulo'] ?: (string) $titulo, 'url' => $direccion, 'nueva' => (bool) $el['nueva_pestana'], 'hijos' => []];
            $nivel = min((int) $el['nivel'], count($pila));
            array_splice($pila, $nivel);
            if ($nivel === 0) {
                $arbol[] = $nodo;
                $pila[0] = &$arbol[array_key_last($arbol)];
            } else {
                $padre = &$pila[$nivel - 1];
                $padre['hijos'][] = $nodo;
                $pila[$nivel] = &$padre['hijos'][array_key_last($padre['hijos'])];
                unset($padre);
            }
        }
        unset($pila);
        return $arbol;
    }
}

/* Enlaces fijos: admite direcciones completas o rutas internas del sitio */
function enlace_fijo(?string $valor): string
{
    $valor = trim((string) $valor);
    if ($valor === '' || $valor === '#') {
        return '#';
    }
    if (preg_match('~^(https?://|mailto:|tel:|#)~i', $valor)) {
        return $valor;
    }
    return preg_match('~^[a-z][a-z0-9+.\-]*:~i', $valor) ? '#' : url(ltrim($valor, '/'));
}
