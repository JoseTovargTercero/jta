<?php
/**
 * Endpoint JSON del módulo de categorías de producto.
 *
 * Contrato:
 *   - Sesión obligatoria; todo se filtra por el bss_id de la sesión.
 *   - Lectura: auth_exigir(..., 'catalogo', 'ver').
 *   - Mutaciones: POST + csrf_exigir() + auth_exigir() según la operación.
 *   - Toda mutación deja rastro en `auditoria` con entidad 'categoria'.
 *
 * Acciones:
 *   listar     (GET o POST)  árbol y lista plana de categorías.
 *   guardar    (POST)        crea (id = 0) o actualiza (id > 0) una categoría.
 *   eliminar   (POST)        borra una categoría sin hijas ni productos.
 *   reordenar  (POST)        aplica el orden recibido en ids[].
 */

require_once('../../../configurar/configuracion.php');
require_once('../../../configurar/session.php');
require_once('../../../configurar/auth.php');
require_once('../../../configurar/csrf.php');
require_once('../../../configurar/auditoria.php');
require_once('../../../configurar/categorias_repo.php');
require_once('../../../configurar/api_json.php');

// configuracion.php silencia mysqli; los errores de base deben llegar como 422.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

[$bss_id, $usuario_id] = api_sesion();

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$action = is_string($action) ? trim($action) : '';

try {
    switch ($action) {
        case 'listar':
            auth_exigir($conexion, $bss_id, $usuario_id, 'catalogo', 'ver');

            api_json(true, 'Categorías cargadas.', [
                'arbol' => categorias_arbol($conexion, $bss_id),
                'filas' => categorias_listar($conexion, $bss_id),
            ]);
            break;

        case 'guardar':
            api_exigir_post();
            csrf_exigir();

            $datos = api_datos();
            $categoriaId = _categorias_api_id($datos['id'] ?? $datos['categoria_id'] ?? 0);
            if ($categoriaId > 0) {
                auth_exigir($conexion, $bss_id, $usuario_id, 'catalogo', 'editar');
            } else {
                auth_exigir($conexion, $bss_id, $usuario_id, 'catalogo', 'crear');
            }

            $campos = _categorias_api_campos($datos);

            if ($categoriaId > 0) {
                $antes = categorias_obtener($conexion, $bss_id, $categoriaId);
                if ($antes === null) {
                    throw new RuntimeException('La categoría no pertenece a este negocio.');
                }

                categorias_actualizar($conexion, $bss_id, $categoriaId, $campos);

                $despues = categorias_obtener($conexion, $bss_id, $categoriaId);
                auditar($conexion, 'categoria', $categoriaId, 'editar', $antes, $despues);

                api_json(true, 'Categoría actualizada.', [
                    'id' => $categoriaId,
                    'categoria' => $despues,
                ]);
            }

            $nuevoId = categorias_crear($conexion, $bss_id, $campos);
            $despues = categorias_obtener($conexion, $bss_id, $nuevoId);
            auditar($conexion, 'categoria', $nuevoId, 'crear', null, $despues);

            api_json(true, 'Categoría creada.', [
                'id' => $nuevoId,
                'categoria' => $despues,
            ]);
            break;

        case 'eliminar':
            api_exigir_post();
            csrf_exigir();
            auth_exigir($conexion, $bss_id, $usuario_id, 'catalogo', 'eliminar');

            $datos = api_datos();
            $categoriaId = _categorias_api_id($datos['id'] ?? $datos['categoria_id'] ?? 0);
            if ($categoriaId <= 0) {
                throw new RuntimeException('Categoría inválida.');
            }

            $antes = categorias_obtener($conexion, $bss_id, $categoriaId);
            if ($antes === null) {
                throw new RuntimeException('La categoría no pertenece a este negocio.');
            }

            categorias_eliminar($conexion, $bss_id, $categoriaId);
            auditar($conexion, 'categoria', $categoriaId, 'eliminar', $antes, null);

            api_json(true, 'Categoría eliminada.');
            break;

        case 'reordenar':
            api_exigir_post();
            csrf_exigir();
            auth_exigir($conexion, $bss_id, $usuario_id, 'catalogo', 'editar');

            $datos = api_datos();
            $ids = _categorias_api_ids($datos['ids'] ?? []);
            if ($ids === []) {
                throw new RuntimeException('No se recibió el orden de las categorías.');
            }

            categorias_reordenar($conexion, $bss_id, $ids);
            auditar($conexion, 'categoria', null, 'reordenar', null, ['orden' => $ids]);

            api_json(true, 'Orden de categorías actualizado.');
            break;

        default:
            api_json(false, 'Acción no válida.', null, 400);
    }
} catch (mysqli_sql_exception $e) {
    api_json(
        false,
        $e->getMessage() !== '' ? $e->getMessage() : 'No se pudo completar la operación.',
        null,
        422
    );
} catch (RuntimeException $e) {
    api_json(
        false,
        $e->getMessage() !== '' ? $e->getMessage() : 'No se pudo completar la operación.',
        null,
        422
    );
}

/* ============================================================================
 * Utilidades internas
 * ==========================================================================*/

/**
 * Convierte un id recibido en entero no negativo.
 */
function _categorias_api_id(mixed $valor): int
{
    if (is_int($valor)) {
        return max(0, $valor);
    }
    if (is_string($valor) && preg_match('/^\d+$/', trim($valor)) === 1) {
        return (int) trim($valor);
    }
    if (is_float($valor) && (float) (int) $valor === $valor) {
        return max(0, (int) $valor);
    }

    return 0;
}

/**
 * Extrae del formulario solo los campos que admite el repositorio.
 *
 * No inventa claves ausentes: en una edición parcial, el repositorio conserva
 * el valor actual de lo que no se envía.
 *
 * @param array<string, mixed> $datos
 * @return array<string, mixed>
 */
function _categorias_api_campos(array $datos): array
{
    $campos = [];

    foreach (['nombre', 'slug', 'grupo'] as $clave) {
        if (array_key_exists($clave, $datos) && is_scalar($datos[$clave])) {
            $campos[$clave] = (string) $datos[$clave];
        }
    }

    foreach (['grupo', 'padre_id'] as $clave) {
        if (array_key_exists($clave, $datos) && ($datos[$clave] === null || is_scalar($datos[$clave]))) {
            $campos[$clave] = $datos[$clave];
        }
    }

    foreach (['orden', 'activo'] as $clave) {
        if (array_key_exists($clave, $datos) && is_scalar($datos[$clave])) {
            $campos[$clave] = $datos[$clave];
        }
    }

    return $campos;
}

/**
 * Normaliza la lista de ids recibida en ids[] (o en un JSON string).
 *
 * @return array<int, int>
 */
function _categorias_api_ids(mixed $crudo): array
{
    if (is_string($crudo)) {
        $decodificado = json_decode($crudo, true);
        $crudo = is_array($decodificado) ? $decodificado : [];
    }
    if (!is_array($crudo)) {
        return [];
    }

    $ids = [];
    foreach ($crudo as $valor) {
        if (!is_scalar($valor)) {
            continue;
        }
        $id = _categorias_api_id($valor);
        if ($id > 0 && !in_array($id, $ids, true)) {
            $ids[] = $id;
        }
    }

    return $ids;
}
