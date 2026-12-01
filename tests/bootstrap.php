<?php
/**
 * Arnés de pruebas de JTA (sin dependencias externas).
 *
 * - Solo se ejecuta por CLI.
 * - Recrea la base `jta_test` desde sql/jta_schema.sql + sql/migracion_*.sql.
 * - Expone test(), asserts y utilidades de base de datos / sesión.
 *
 * Uso:  C:\xampp\php\php.exe tests\run.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Solo CLI\n");
}

if (!defined('JTA_ROOT')) {
    define('JTA_ROOT', dirname(__DIR__));
}

$GLOBALS['jta_tests'] = [];

/**
 * Registra un caso de prueba.
 */
function test(string $nombre, callable $fn): void
{
    $GLOBALS['jta_tests'][] = ['nombre' => $nombre, 'fn' => $fn];
}

final class JtaAssertionFailed extends RuntimeException
{
}

function jta_fallo(string $mensaje): never
{
    throw new JtaAssertionFailed($mensaje);
}

function jta_export(mixed $valor): string
{
    if (is_object($valor)) {
        return get_class($valor);
    }
    if (is_string($valor)) {
        return "'" . $valor . "'";
    }
    if (is_bool($valor)) {
        return $valor ? 'true' : 'false';
    }
    if (is_null($valor)) {
        return 'null';
    }
    $json = json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return $json === false ? var_export($valor, true) : $json;
}

function assert_true(mixed $valor, string $mensaje = ''): void
{
    if ($valor !== true) {
        jta_fallo(($mensaje !== '' ? $mensaje . ': ' : '') . 'se esperaba true, llegó ' . jta_export($valor));
    }
}

function assert_false(mixed $valor, string $mensaje = ''): void
{
    if ($valor !== false) {
        jta_fallo(($mensaje !== '' ? $mensaje . ': ' : '') . 'se esperaba false, llegó ' . jta_export($valor));
    }
}

function assert_null(mixed $valor, string $mensaje = ''): void
{
    if ($valor !== null) {
        jta_fallo(($mensaje !== '' ? $mensaje . ': ' : '') . 'se esperaba null, llegó ' . jta_export($valor));
    }
}

function assert_not_null(mixed $valor, string $mensaje = ''): void
{
    if ($valor === null) {
        jta_fallo(($mensaje !== '' ? $mensaje . ': ' : '') . 'se esperaba un valor, llegó null');
    }
}

function assert_same(mixed $esperado, mixed $real, string $mensaje = ''): void
{
    if ($esperado !== $real) {
        jta_fallo(
            ($mensaje !== '' ? $mensaje . ': ' : '')
            . 'se esperaba ' . jta_export($esperado) . ' y llegó ' . jta_export($real)
        );
    }
}

function assert_not_same(mixed $noEsperado, mixed $real, string $mensaje = ''): void
{
    if ($noEsperado === $real) {
        jta_fallo(($mensaje !== '' ? $mensaje . ': ' : '') . 'no se esperaba ' . jta_export($real));
    }
}

function assert_count(int $esperado, array $real, string $mensaje = ''): void
{
    if (count($real) !== $esperado) {
        jta_fallo(
            ($mensaje !== '' ? $mensaje . ': ' : '')
            . 'se esperaban ' . $esperado . ' elementos y llegaron ' . count($real)
            . ' (' . jta_export(array_keys($real)) . ')'
        );
    }
}

function assert_key(string|int $clave, array $real, string $mensaje = ''): void
{
    if (!array_key_exists($clave, $real)) {
        jta_fallo(($mensaje !== '' ? $mensaje . ': ' : '') . 'falta la clave ' . jta_export($clave));
    }
}

function assert_contains(string $aguja, string $pajar, string $mensaje = ''): void
{
    if (!str_contains($pajar, $aguja)) {
        jta_fallo(($mensaje !== '' ? $mensaje . ': ' : '') . 'no se encontró ' . jta_export($aguja) . ' en el texto');
    }
}

/**
 * Ejecuta un callable y devuelve la excepción lanzada (falla si no lanza).
 */
function assert_throws(callable $fn, string $clase = Throwable::class, string $mensaje = ''): Throwable
{
    try {
        $fn();
    } catch (Throwable $e) {
        if (!($e instanceof $clase)) {
            jta_fallo(
                ($mensaje !== '' ? $mensaje . ': ' : '')
                . 'se esperaba ' . $clase . ' y se lanzó ' . get_class($e) . ' (' . $e->getMessage() . ')'
            );
        }
        return $e;
    }
    jta_fallo(($mensaje !== '' ? $mensaje . ': ' : '') . 'se esperaba una excepción ' . $clase . ' y no se lanzó ninguna');
}

/* ============================================================================
 * Base de datos de pruebas
 * ==========================================================================*/

function test_db(): mysqli
{
    static $db = null;
    if ($db instanceof mysqli) {
        return $db;
    }

    $host = getenv('JTA_TEST_DB_HOST');
    if ($host === false || $host === '') {
        $host = getenv('DB_HOST');
    }
    if ($host === false || $host === '') {
        $host = '127.0.0.1';
    }

    $user = getenv('JTA_TEST_DB_USER');
    if ($user === false || $user === '') {
        $user = getenv('DB_USER');
    }
    if ($user === false || $user === '') {
        $user = 'root';
    }

    $pass = getenv('JTA_TEST_DB_PASS');
    if ($pass === false) {
        $pass = getenv('DB_PASS');
    }
    if ($pass === false) {
        $pass = '';
    }

    $nombre = getenv('JTA_TEST_DB');
    if ($nombre === false || $nombre === '') {
        $nombre = 'jta_test';
    }
    if (!preg_match('/^[A-Za-z0-9_]+$/', $nombre)) {
        jta_fallo('Nombre de base de pruebas inválido: ' . $nombre);
    }
    // Protección: la suite recrea la base entera. Nunca debe apuntar a producción.
    // Nombres permitidos: jta_test o jta_test_<sufijo> (una base por subagente).
    if (!preg_match('/^jta_test(_[a-z0-9]+)?$/', $nombre)) {
        jta_fallo('La base de pruebas debe llamarse jta_test o jta_test_<sufijo> (recibido: ' . $nombre . ')');
    }

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    try {
        $raiz = new mysqli($host, $user, $pass);
        $raiz->set_charset('utf8mb4');
        $raiz->query("DROP DATABASE IF EXISTS `$nombre`");
        $raiz->query("CREATE DATABASE `$nombre` CHARACTER SET utf8mb4 COLLATE utf8mb4_spanish2_ci");
        $raiz->close();

        $db = new mysqli($host, $user, $pass, $nombre);
        $db->set_charset('utf8mb4');
    } catch (mysqli_sql_exception $e) {
        jta_fallo('No se pudo preparar la base de pruebas: ' . $e->getMessage());
    }

    jta_cargar_esquema($db);

    return $db;
}

function jta_ejecutar_sql(mysqli $db, string $ruta): void
{
    if (!is_file($ruta)) {
        jta_fallo('No existe el archivo SQL: ' . $ruta);
    }
    $sql = file_get_contents($ruta);
    if ($sql === false || trim($sql) === '') {
        jta_fallo('Archivo SQL vacío: ' . $ruta);
    }
    $sql = preg_replace('/^\xEF\xBB\xBF/', '', $sql) ?? $sql;

    try {
        if (!$db->multi_query($sql)) {
            jta_fallo('Error SQL en ' . basename($ruta) . ': ' . $db->error);
        }
        while ($db->more_results()) {
            if (!$db->next_result()) {
                break;
            }
        }
    } catch (mysqli_sql_exception $e) {
        jta_fallo('Error SQL en ' . basename($ruta) . ': ' . $e->getMessage());
    }
    if ($db->errno !== 0) {
        jta_fallo('Error SQL en ' . basename($ruta) . ': ' . $db->error);
    }
}

function jta_cargar_esquema(mysqli $db): void
{
    jta_ejecutar_sql($db, JTA_ROOT . '/sql/jta_schema.sql');

    $migraciones = glob(JTA_ROOT . '/sql/migracion_*.sql');
    if ($migraciones === false) {
        $migraciones = [];
    }
    // Convención de la serie versionada: NNN_nombre.sql (p. ej. 000_fase0_...).
    // Las migraciones históricas de un solo uso ya están reflejadas en jta_schema.sql
    // y no son idempotentes, así que no se recargan.
    $migraciones = array_values(array_filter(
        $migraciones,
        static fn(string $ruta): bool => (bool) preg_match('/\/migracion_\d{3}_[^\/]+\.sql$/', $ruta)
    ));
    sort($migraciones, SORT_STRING);
    foreach ($migraciones as $migracion) {
        jta_ejecutar_sql($db, $migracion);
    }
}

/**
 * Vacía las tablas indicadas (con FK desactivadas).
 */
function test_reset(string ...$tablas): void
{
    $db = test_db();
    $db->query('SET FOREIGN_KEY_CHECKS = 0');
    try {
        foreach ($tablas as $tabla) {
            if (!preg_match('/^[A-Za-z0-9_]+$/', $tabla)) {
                jta_fallo('Nombre de tabla inválido: ' . $tabla);
            }
            $db->query("TRUNCATE TABLE `$tabla`");
        }
    } finally {
        $db->query('SET FOREIGN_KEY_CHECKS = 1');
    }
}

/**
 * Asegura un negocio y devuelve su id.
 */
function test_seed_negocio(int $bssId = 1): int
{
    $db = test_db();
    $stmt = $db->prepare(
        "INSERT IGNORE INTO `negocio` (`id`, `tipo`, `nombre`, `estado`, `tiene_tienda_virtual`)
         VALUES (?, 'test', 'Negocio de prueba', 'activo', 0)"
    );
    $stmt->bind_param('i', $bssId);
    $stmt->execute();
    $stmt->close();
    return $bssId;
}

/**
 * Crea una sucursal de prueba y devuelve su id.
 */
function test_seed_sucursal(int $bssId, string $nombre = 'Sucursal de prueba'): int
{
    $db = test_db();
    $stmt = $db->prepare(
        "INSERT INTO `sucursales` (`bss_id`, `tipo`, `nombre`, `principal`, `stockCritico`)
         VALUES (?, 'test', ?, 0, 10)"
    );
    $stmt->bind_param('is', $bssId, $nombre);
    $stmt->execute();
    $id = (int) $db->insert_id;
    $stmt->close();
    return $id;
}

/**
 * Deja la sesión y la petición en un estado limpio y controlado.
 */
function test_session(array $datos = []): void
{
    $_SESSION = $datos;
    $_POST = [];
    $_GET = [];
    $_REQUEST = [];
    $_SERVER['REMOTE_ADDR'] = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $_SERVER['HTTP_USER_AGENT'] = $_SERVER['HTTP_USER_AGENT'] ?? 'JTA-Test/1.0';
}
