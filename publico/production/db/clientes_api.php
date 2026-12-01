<?php
/**
 * Endpoint JSON de consulta de clientes (solo lectura).
 *
 * Contrato:
 *   - Sesión obligatoria; todo se filtra por el bss_id de la sesión.
 *   - Lectura: auth_exigir(..., 'clientes', 'ver').
 *   - Sin CSRF y sin rutas de escritura: este módulo no crea, edita ni borra.
 *
 * Acciones:
 *   listar   (GET o POST)  clientes con sus métricas + resumen de la cartera.
 *   obtener  (GET o POST)  ficha de un cliente + su historial de órdenes.
 *
 * Códigos: 200 éxito, 400 acción desconocida, 403 sin sesión/permiso,
 * 404 cliente inexistente o de otro negocio, 422 datos inválidos.
 */

require_once('../../../configurar/configuracion.php');
require_once('../../../configurar/session.php');
require_once('../../../configurar/auth.php');
require_once('../../../configurar/clientes_repo.php');
require_once('../../../configurar/api_json.php');

// configuracion.php silencia mysqli; el repo usa excepciones para los errores.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conexion->set_charset('utf8mb4');

[$bss_id, $usuario_id] = api_sesion();

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$action = is_string($action) ? trim($action) : '';

try {
    switch ($action) {
        case 'listar':
            auth_exigir($conexion, $bss_id, $usuario_id, 'clientes', 'ver');

            $entrada = array_merge($_GET, api_datos());
            $filtros = _clientes_api_filtros($entrada);

            $filas = clientes_listar($conexion, $bss_id, $filtros);
            $resumen = clientes_resumen($conexion, $bss_id, $filtros);

            api_json(true, 'Clientes cargados.', [
                'filas' => $filas,
                'resumen' => $resumen,
                'total' => count($filas),
                'limite' => 300,
                'truncado' => count($filas) >= 300,
            ]);
            break;

        case 'obtener':
            auth_exigir($conexion, $bss_id, $usuario_id, 'clientes', 'ver');

            $entrada = array_merge($_GET, api_datos());
            $clienteId = _clientes_api_positivo($entrada['id'] ?? null, 'id del cliente', true);
            $limite = _clientes_api_positivo($entrada['limite'] ?? null, 'límite del historial', false);

            $cliente = clientes_obtener($conexion, $bss_id, (int) $clienteId);
            if ($cliente === null) {
                api_json(false, 'Cliente no encontrado.', null, 404);
            }

            $historial = clientes_historial(
                $conexion,
                $bss_id,
                (int) $clienteId,
                $limite === null ? 50 : (int) $limite
            );

            api_json(true, 'Cliente cargado.', [
                'cliente' => $cliente,
                'historial' => $historial,
            ]);
            break;

        default:
            api_json(false, 'Acción no válida.', null, 400);
    }
} catch (RuntimeException $e) {
    api_json(
        false,
        $e->getMessage() !== '' ? $e->getMessage() : 'Datos inválidos.',
        null,
        422
    );
} catch (Throwable $e) {
    error_log('clientes_api: ' . $e->getMessage());
    api_json(false, 'No se pudo completar la solicitud.', null, 500);
}

/* ============================================================================
 * Utilidades internas
 * ==========================================================================*/

/**
 * Normaliza los filtros admitidos por el repo desde la petición.
 *
 * @param array<string, mixed> $entrada
 * @return array<string, mixed>
 */
function _clientes_api_filtros(array $entrada): array
{
    $filtros = [];

    if (array_key_exists('q', $entrada)) {
        if (!is_scalar($entrada['q'])) {
            throw new RuntimeException('La búsqueda no es válida.');
        }
        $q = trim((string) $entrada['q']);
        if (mb_strlen($q) > 100) {
            $q = mb_substr($q, 0, 100);
        }
        if ($q !== '') {
            $filtros['q'] = $q;
        }
    }

    $sucursalId = _clientes_api_positivo($entrada['sucursal_id'] ?? null, 'id de sucursal', false);
    if ($sucursalId !== null) {
        $filtros['sucursal_id'] = (int) $sucursalId;
    }

    if (array_key_exists('con_compras', $entrada) && _clientes_api_booleano($entrada['con_compras'])) {
        $filtros['con_compras'] = true;
    }

    return $filtros;
}

/**
 * Lee un entero positivo. Devuelve null si es opcional y viene vacío.
 */
function _clientes_api_positivo(mixed $valor, string $etiqueta, bool $obligatorio): ?int
{
    if ($valor === null || $valor === '') {
        if ($obligatorio) {
            throw new RuntimeException('El ' . $etiqueta . ' es obligatorio.');
        }
        return null;
    }

    if (is_int($valor)) {
        $texto = (string) $valor;
    } elseif (is_string($valor)) {
        $texto = trim($valor);
    } else {
        throw new RuntimeException('El ' . $etiqueta . ' no es válido.');
    }

    if (!preg_match('/^\d+$/', $texto)) {
        throw new RuntimeException('El ' . $etiqueta . ' no es válido.');
    }

    $numero = (int) $texto;
    if ($numero <= 0) {
        throw new RuntimeException('El ' . $etiqueta . ' no es válido.');
    }

    return $numero;
}

/**
 * Interpreta un valor de formulario como booleano.
 */
function _clientes_api_booleano(mixed $valor): bool
{
    if (is_bool($valor)) {
        return $valor;
    }
    if (is_int($valor)) {
        return $valor === 1;
    }
    if (is_string($valor)) {
        return in_array(strtolower(trim($valor)), ['1', 'true', 'on', 'si', 'sí', 'yes'], true);
    }

    return false;
}
