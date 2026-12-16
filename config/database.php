<?php
declare(strict_types=1);

/**
 * Conexión PDO única (singleton) a MySQL.
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        DB_HOST,
        DB_PORT,
        DB_NAME
    );

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
        ]);
    } catch (PDOException $e) {
        http_response_code(500);
        $msg = 'No se pudo conectar con la base de datos.';
        if (APP_ENV === 'development') {
            $msg .= '<br><small>' . htmlspecialchars($e->getMessage()) . '</small>';
        }
        echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>Error de conexión</title><link rel="stylesheet" href="assets/vendor/bootstrap.min.css"></head>'
            . '<body class="bg-light"><div class="container py-5"><div class="alert alert-danger">'
            . '<h4 class="alert-heading">Error de conexión</h4><p>' . $msg . '</p>'
            . '<hr><p class="mb-0">Verifica la configuración en <code>config/config.php</code> o ejecuta el instalador <a href="install.php">install.php</a>.</p>'
            . '</div></div></body></html>';
        exit;
    }

    return $pdo;
}

/** Ejecuta una consulta y devuelve el statement. */
function db_query(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

/** Devuelve todas las filas. */
function fetch_all(string $sql, array $params = []): array
{
    return db_query($sql, $params)->fetchAll();
}

/** Devuelve una fila o null. */
function fetch_one(string $sql, array $params = []): ?array
{
    $row = db_query($sql, $params)->fetch();
    return $row === false ? null : $row;
}

/** Devuelve un valor escalar o null. */
function fetch_value(string $sql, array $params = [])
{
    $value = db_query($sql, $params)->fetchColumn();
    return $value === false ? null : $value;
}

/** Ejecuta INSERT/UPDATE/DELETE y devuelve filas afectadas. */
function db_exec(string $sql, array $params = []): int
{
    return db_query($sql, $params)->rowCount();
}

/** Último ID insertado. */
function db_last_id(): int
{
    return (int) db()->lastInsertId();
}
