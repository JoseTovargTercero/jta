<?php
/**
 * Endpoint JSON de stock crítico (solo lectura).
 *
 * Acción única:
 *   listar (GET o POST)  Sincroniza las alertas del negocio y devuelve el
 *                        stock crítico actual con sus filtros.
 *
 * La sincronización solo escribe en `stock_alertas` a través del repositorio;
 * el endpoint no recibe mutaciones ni exige CSRF.
 */

require_once('../../../configurar/configuracion.php');
require_once('../../../configurar/session.php');
require_once('../../../configurar/auth.php');
require_once('../../../configurar/inventario_repo.php');
require_once('../../../configurar/api_json.php');

$conexion->set_charset('utf8mb4');

[$bss_id, $usuario_id] = api_sesion();

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$action = is_string($action) ? trim($action) : '';

try {
    if ($action !== 'listar') {
        api_json(false, 'Acción no válida.', null, 400);
    }

    auth_exigir($conexion, $bss_id, $usuario_id, 'stock', 'ver');

    $entrada = array_merge($_GET, api_datos());

    $filtros = [];

    $sucursalId = _stock_critico_api_entero_positivo($entrada['sucursal_id'] ?? null);
    if ($sucursalId !== null) {
        $filtros['sucursal_id'] = $sucursalId;
    }

    if (_stock_critico_api_booleano($entrada['solo_agotados'] ?? false)) {
        $filtros['solo_agotados'] = true;
    }

    $q = _stock_critico_api_texto($entrada['q'] ?? null, 100);
    if ($q !== '') {
        $filtros['q'] = $q;
    }

    // Mantiene las alertas del negocio alineadas con el stock actual.
    try {
        inventario_alertas_sincronizar_todo($conexion, $bss_id);
    } catch (Throwable $e) {
        error_log('stock_critico_api (alertas): ' . $e->getMessage());
        api_json(false, 'No se pudieron sincronizar las alertas de stock.', null, 500);
    }

    $filas = inventario_stock_critico($conexion, $bss_id, $filtros);

    $agotados = 0;
    $criticos = 0;
    foreach ($filas as $fila) {
        if (($fila['estado'] ?? '') === 'AGOTADO') {
            $agotados++;
        } else {
            $criticos++;
        }
    }

    api_json(true, 'Stock crítico cargado.', [
        'filas' => $filas,
        'resumen' => [
            'agotados' => $agotados,
            'criticos' => $criticos,
            'total' => count($filas),
        ],
    ]);
} catch (RuntimeException $e) {
    api_json(
        false,
        $e->getMessage() !== '' ? $e->getMessage() : 'No se pudo consultar el stock crítico.',
        null,
        422
    );
} catch (Throwable $e) {
    error_log('stock_critico_api: ' . $e->getMessage());
    api_json(false, 'No se pudo consultar el stock crítico.', null, 500);
}

/* ============================================================================
 * Utilidades internas
 * ==========================================================================*/

/**
 * Devuelve un entero positivo o null si el valor no es válido.
 */
function _stock_critico_api_entero_positivo(mixed $valor): ?int
{
    if (is_int($valor)) {
        return $valor > 0 ? $valor : null;
    }
    if (is_string($valor)) {
        $valor = trim($valor);
        if ($valor === '' || !ctype_digit($valor)) {
            return null;
        }
        $numero = (int) $valor;

        return $numero > 0 ? $numero : null;
    }

    return null;
}

/**
 * Interpreta un valor de filtro como booleano.
 */
function _stock_critico_api_booleano(mixed $valor): bool
{
    if (is_bool($valor)) {
        return $valor;
    }
    if (is_int($valor) || is_float($valor)) {
        return (int) $valor !== 0;
    }
    if (is_string($valor)) {
        return in_array(strtolower(trim($valor)), ['1', 'true', 'si', 'sí', 'yes', 'on'], true);
    }

    return false;
}

/**
 * Lee un texto de filtro, recortado y limitado a la longitud indicada.
 */
function _stock_critico_api_texto(mixed $valor, int $maximo): string
{
    if (!is_string($valor) && !is_int($valor) && !is_float($valor)) {
        return '';
    }
    $texto = trim((string) $valor);
    if ($texto === '') {
        return '';
    }

    return mb_substr($texto, 0, $maximo);
}
