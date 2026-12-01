<?php
/**
 * Endpoint JSON del módulo de roles y permisos.
 *
 * Contrato:
 *   - Sesión obligatoria; todo se filtra por el bss_id de la sesión.
 *   - Lectura: auth_exigir(..., 'roles', 'ver').
 *   - Mutaciones: POST + auth_exigir(..., 'roles', 'editar') + csrf_exigir().
 *   - Toda mutación deja rastro en `auditoria`.
 *   - `es_admin` nunca se recibe ni se modifica desde aquí.
 *
 * Acciones:
 *   listar    (GET o POST)  roles con su matriz + catálogo de permisos.
 *   guardar   (POST)        crea (id = 0) o actualiza (id > 0) un rol.
 *   permisos  (POST)        reemplaza la matriz de permisos de un rol.
 *   eliminar  (POST)        borra un rol sin usuarios asignados.
 */

require_once('../../../configurar/configuracion.php');
require_once('../../../configurar/session.php');
require_once('../../../configurar/auth.php');
require_once('../../../configurar/csrf.php');
require_once('../../../configurar/auditoria.php');
require_once('../../../configurar/roles_repo.php');
require_once('../../../configurar/api_json.php');

// configuracion.php silencia mysqli. Los repos detectan duplicados por
// mysqli_sql_exception, así que este endpoint vuelve a activar el modo estricto.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

[$bss_id, $usuario_id] = api_sesion();

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$action = is_string($action) ? trim($action) : '';

try {
    switch ($action) {
        case 'listar':
            auth_exigir($conexion, $bss_id, $usuario_id, 'roles', 'ver');

            $roles = [];
            foreach (roles_listar($conexion, $bss_id) as $fila) {
                $rol = roles_obtener($conexion, $bss_id, (int) $fila['id']);
                if ($rol === null) {
                    continue;
                }
                $rol['usuarios_asignados'] = roles_usuarios_asignados($conexion, $bss_id, (int) $rol['id']);
                $roles[] = $rol;
            }

            api_json(true, 'Roles cargados.', [
                'roles' => $roles,
                'catalogo' => auth_catalogo(),
            ]);
            break;

        case 'guardar':
            api_exigir_post();
            auth_exigir($conexion, $bss_id, $usuario_id, 'roles', 'editar');
            csrf_exigir();

            $datos = api_datos();
            $rolId = isset($datos['id']) && is_scalar($datos['id']) ? (int) $datos['id'] : 0;
            if ($rolId < 0) {
                throw new RuntimeException('Rol inválido.');
            }
            $nombre = isset($datos['nombre']) && is_scalar($datos['nombre']) ? (string) $datos['nombre'] : '';
            $descripcion = isset($datos['descripcion']) && is_scalar($datos['descripcion']) ? (string) $datos['descripcion'] : '';
            $activo = _roles_api_activo($datos['activo'] ?? '0');

            if ($rolId > 0) {
                $antes = roles_obtener($conexion, $bss_id, $rolId);
                if ($antes === null) {
                    throw new RuntimeException('El rol no pertenece a este negocio.');
                }

                roles_actualizar($conexion, $bss_id, $rolId, $nombre, $descripcion, $activo);

                $despues = roles_obtener($conexion, $bss_id, $rolId);
                auditar($conexion, 'rol', $rolId, 'editar', $antes, $despues);

                api_json(true, 'Rol actualizado.', ['id' => $rolId, 'rol' => $despues]);
            }

            $nuevoId = roles_crear($conexion, $bss_id, $nombre, $descripcion);
            if (!$activo) {
                // roles_crear() siempre nace activo; el estado se ajusta después.
                roles_actualizar($conexion, $bss_id, $nuevoId, $nombre, $descripcion, false);
            }

            $despues = roles_obtener($conexion, $bss_id, $nuevoId);
            auditar($conexion, 'rol', $nuevoId, 'crear', null, $despues);

            api_json(true, 'Rol creado.', ['id' => $nuevoId, 'rol' => $despues]);
            break;

        case 'permisos':
            api_exigir_post();
            auth_exigir($conexion, $bss_id, $usuario_id, 'roles', 'editar');
            csrf_exigir();

            $datos = api_datos();
            $rolId = isset($datos['rol_id']) && is_scalar($datos['rol_id']) ? (int) $datos['rol_id'] : 0;
            if ($rolId <= 0) {
                throw new RuntimeException('Rol inválido.');
            }

            $antes = roles_obtener($conexion, $bss_id, $rolId);
            if ($antes === null) {
                throw new RuntimeException('El rol no pertenece a este negocio.');
            }

            $permisos = _roles_api_permisos($datos['permisos'] ?? []);
            roles_guardar_permisos($conexion, $bss_id, $rolId, $permisos);

            $despues = roles_obtener($conexion, $bss_id, $rolId);
            auditar(
                $conexion,
                'rol',
                $rolId,
                'permisos',
                ['permisos' => array_keys($antes['permisos'] ?? [])],
                ['permisos' => array_keys($despues['permisos'] ?? [])]
            );

            api_json(true, 'Permisos actualizados.', [
                'id' => $rolId,
                'permisos' => $despues['permisos'] ?? [],
            ]);
            break;

        case 'eliminar':
            api_exigir_post();
            auth_exigir($conexion, $bss_id, $usuario_id, 'roles', 'editar');
            csrf_exigir();

            $datos = api_datos();
            $rolId = isset($datos['id']) && is_scalar($datos['id']) ? (int) $datos['id'] : 0;
            if ($rolId <= 0 && isset($datos['rol_id']) && is_scalar($datos['rol_id'])) {
                $rolId = (int) $datos['rol_id'];
            }
            if ($rolId <= 0) {
                throw new RuntimeException('Rol inválido.');
            }

            $antes = roles_obtener($conexion, $bss_id, $rolId);
            if ($antes === null) {
                throw new RuntimeException('El rol no pertenece a este negocio.');
            }

            roles_eliminar($conexion, $bss_id, $rolId);
            auditar($conexion, 'rol', $rolId, 'eliminar', $antes, null);

            api_json(true, 'Rol eliminado.');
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
 * Interpreta un valor de formulario como booleano.
 */
function _roles_api_activo(mixed $valor): bool
{
    if (is_bool($valor)) {
        return $valor;
    }
    if (is_int($valor)) {
        return $valor === 1;
    }
    if (is_string($valor)) {
        return in_array(strtolower(trim($valor)), ['1', 'on', 'true', 'si', 'sí', 'yes'], true);
    }

    return false;
}

/**
 * Acepta la matriz como lista de claves o como JSON string.
 *
 * @return array<int|string, mixed>
 */
function _roles_api_permisos(mixed $crudo): array
{
    if (is_string($crudo)) {
        $decodificado = json_decode($crudo, true);
        $crudo = is_array($decodificado) ? $decodificado : [];
    }

    return is_array($crudo) ? $crudo : [];
}
