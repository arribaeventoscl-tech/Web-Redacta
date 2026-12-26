<?php
/* Acceso a MySQL/MariaDB. En las consultas, {tabla} se reemplaza por el nombre con prefijo. */
declare(strict_types=1);

final class BD
{
    private static ?PDO $pdo = null;
    private static string $prefijo = 'wr_';

    public static function conectar(?array $datos = null): PDO
    {
        if (self::$pdo !== null && $datos === null) {
            return self::$pdo;
        }
        $datos ??= (array) Config::obtener('bd', []);
        self::$prefijo = preg_replace('/[^a-z0-9_]/i', '', $datos['prefijo'] ?? 'wr_');
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $datos['servidor'] ?? 'localhost', (int) ($datos['puerto'] ?? 3306), $datos['nombre'] ?? '');
        self::$pdo = new PDO($dsn, $datos['usuario'] ?? '', $datos['clave'] ?? '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 8,
        ]);
        self::$pdo->exec("SET time_zone = '" . date('P') . "'");
        return self::$pdo;
    }

    public static function sql(string $sql): string
    {
        return preg_replace('/\{([a-z_]+)\}/', '`' . self::$prefijo . '$1`', $sql);
    }

    public static function ejecutar(string $sql, array $parametros = []): PDOStatement
    {
        $sentencia = self::conectar()->prepare(self::sql($sql));
        foreach (array_values($parametros) as $i => $valor) {
            $tipo = is_int($valor) || is_bool($valor) ? PDO::PARAM_INT : ($valor === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $sentencia->bindValue($i + 1, is_bool($valor) ? (int) $valor : $valor, $tipo);
        }
        $sentencia->execute();
        return $sentencia;
    }

    public static function filas(string $sql, array $parametros = []): array
    {
        return self::ejecutar($sql, $parametros)->fetchAll();
    }

    public static function fila(string $sql, array $parametros = []): ?array
    {
        return self::ejecutar($sql, $parametros)->fetch() ?: null;
    }

    public static function valor(string $sql, array $parametros = []): mixed
    {
        $valor = self::ejecutar($sql, $parametros)->fetchColumn();
        return $valor === false ? null : $valor;
    }

    /* Los nombres de columna vienen siempre del código, nunca del usuario */
    public static function insertar(string $tabla, array $datos): int
    {
        $columnas = implode('`, `', array_keys($datos));
        $marcas = implode(', ', array_fill(0, count($datos), '?'));
        self::ejecutar("INSERT INTO {{$tabla}} (`$columnas`) VALUES ($marcas)", array_values($datos));
        return (int) self::conectar()->lastInsertId();
    }

    public static function actualizar(string $tabla, array $datos, int $id): void
    {
        $asignaciones = implode(', ', array_map(fn ($c) => "`$c` = ?", array_keys($datos)));
        self::ejecutar("UPDATE {{$tabla}} SET $asignaciones WHERE id = ?", [...array_values($datos), $id]);
    }

    public static function eliminar(string $tabla, int $id): void
    {
        self::ejecutar("DELETE FROM {{$tabla}} WHERE id = ?", [$id]);
    }
}
