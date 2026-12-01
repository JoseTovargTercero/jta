<?php
/**
 * Ejecutor de la suite de pruebas de JTA.
 *
 * Uso:
 *   C:\xampp\php\php.exe tests\run.php
 *   C:\xampp\php\php.exe tests\run.php auth        (filtra por texto)
 */

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$filtro = isset($argv[1]) ? trim((string) $argv[1]) : '';

$archivos = glob(__DIR__ . '/*_test.php');
if ($archivos === false) {
    $archivos = [];
}
sort($archivos, SORT_STRING);

foreach ($archivos as $archivo) {
    require_once $archivo;
}

$casos = $GLOBALS['jta_tests'];
if ($filtro !== '') {
    $casos = array_values(array_filter(
        $casos,
        static fn(array $caso): bool => stripos($caso['nombre'], $filtro) !== false
    ));
}

$nombreBase = getenv('JTA_TEST_DB');
if ($nombreBase === false || $nombreBase === '') {
    $nombreBase = 'jta_test';
}

echo "== JTA · suite de pruebas ==\n";
echo 'PHP ' . PHP_VERSION . ' | base ' . $nombreBase . ' | ' . count($archivos) . " archivo(s)\n";
if ($filtro !== '') {
    echo 'Filtro: ' . $filtro . "\n";
}
echo "\n";

if ($casos === []) {
    echo "No hay casos que ejecutar.\n";
    exit(1);
}

/**
 * Primer punto del código de la prueba (fuera del arnés).
 */
function jta_ubicacion(Throwable $e): string
{
    $propio = [__FILE__, __DIR__ . '/bootstrap.php'];
    foreach ($e->getTrace() as $frame) {
        $archivo = $frame['file'] ?? '';
        if ($archivo !== '' && !in_array($archivo, $propio, true)) {
            return $archivo . ':' . ($frame['line'] ?? 0);
        }
    }
    return $e->getFile() . ':' . $e->getLine();
}

$ok = 0;
$fallos = [];

foreach ($casos as $caso) {
    $nombre = $caso['nombre'];
    try {
        $caso['fn']();
        $ok++;
        echo '[OK]   ' . $nombre . "\n";
    } catch (Throwable $e) {
        $fallos[] = ['nombre' => $nombre, 'error' => $e];
        echo '[FALLO] ' . $nombre . "\n";
    }
}

if ($fallos !== []) {
    echo "\n-- Detalle de fallos --\n";
    foreach ($fallos as $fallo) {
        /** @var Throwable $e */
        $e = $fallo['error'];
        $tipo = $e instanceof JtaAssertionFailed ? 'assert' : get_class($e);
        echo '· ' . $fallo['nombre'] . "\n";
        echo '  [' . $tipo . '] ' . $e->getMessage() . "\n";
        echo '  en ' . jta_ubicacion($e) . "\n";
    }
}

$total = count($casos);
echo "\nResultado: " . $ok . ' ok, ' . count($fallos) . ' fallo(s), ' . $total . " caso(s).\n";

exit($fallos === [] ? 0 : 1);
