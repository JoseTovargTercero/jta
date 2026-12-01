<?php
/**
 * Repositorio de roles y permisos por acción.
 *
 * Reglas:
 *   - Todo se filtra por bss_id: un rol de otro negocio es inexistente.
 *   - rol_permisos se reemplaza en bloque dentro de una transacción.
 *   - es_admin es un flag interno: estas funciones nunca lo modifican.
 *
 * Sin sesiones, sin cabeceras y sin HTML.
 */

/**
 * Lista los roles de un negocio ordenados por nombre.
 *
 * @return array<int, array<string, mixed>>
 */
function roles_listar(mysqli $db, int $bssId, bool $soloActivos = false): array
{
    $sql = 'SELECT `id`, `bss_id`, `nombre`, `descripcion`, `es_admin`, `activo`, `creado`
            FROM `roles`
            WHERE `bss_id` = ?';
    if ($soloActivos) {
        $sql .= ' AND `activo` = 1';
    }
    $sql .= ' ORDER BY `nombre` ASC, `id` ASC';

    $stmt = $db->prepare($sql);
    $stmt->bind_param('i', $bssId);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return array_map('_roles_normalizar_fila', $filas);
}

/**
 * Devuelve un rol del negocio con su matriz de permisos.
 *
 * La clave 'permisos' es ['modulo.accion' => true].
 *
 * @return array<string, mixed>|null
 */
function roles_obtener(mysqli $db, int $bssId, int $rolId): ?array
{
    $stmt = $db->prepare(
        'SELECT `id`, `bss_id`, `nombre`, `descripcion`, `es_admin`, `activo`, `creado`
         FROM `roles`
         WHERE `id` = ? AND `bss_id` = ?
         LIMIT 1'
    );
    $stmt->bind_param('ii', $rolId, $bssId);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($fila === null) {
        return null;
    }

    $fila = _roles_normalizar_fila($fila);

    $stmt = $db->prepare(
        'SELECT `modulo`, `accion`
         FROM `rol_permisos`
         WHERE `rol_id` = ? AND `permitido` = 1'
    );
    $stmt->bind_param('i', $rolId);
    $stmt->execute();
    $permisosFilas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $permisos = [];
    foreach ($permisosFilas as $permiso) {
        $permisos[$permiso['modulo'] . '.' . $permiso['accion']] = true;
    }
    $fila['permisos'] = $permisos;

    return $fila;
}

/**
 * Crea un rol en el negocio y devuelve su id.
 */
function roles_crear(mysqli $db, int $bssId, string $nombre, string $descripcion = ''): int
{
    $nombre = _roles_nombre($nombre);
    $descripcion = _roles_descripcion($descripcion);

    _roles_exigir_nombre_libre($db, $bssId, $nombre, null);

    try {
        $stmt = $db->prepare(
            'INSERT INTO `roles` (`bss_id`, `nombre`, `descripcion`, `es_admin`, `activo`)
             VALUES (?, ?, ?, 0, 1)'
        );
        $stmt->bind_param('iss', $bssId, $nombre, $descripcion);
        $stmt->execute();
        $id = (int) $db->insert_id;
        $stmt->close();
    } catch (mysqli_sql_exception $e) {
        if ((int) $e->getCode() === 1062) {
            throw new RuntimeException('Ya existe un rol con ese nombre en este negocio.');
        }
        throw new RuntimeException('No se pudo crear el rol.');
    }

    if ($id <= 0) {
        throw new RuntimeException('No se pudo crear el rol.');
    }

    return $id;
}

/**
 * Actualiza nombre, descripción y estado de un rol. Nunca toca es_admin.
 */
function roles_actualizar(
    mysqli $db,
    int $bssId,
    int $rolId,
    string $nombre,
    string $descripcion = '',
    bool $activo = true
): bool {
    $nombre = _roles_nombre($nombre);
    $descripcion = _roles_descripcion($descripcion);

    if (_roles_fila($db, $bssId, $rolId) === null) {
        throw new RuntimeException('El rol no pertenece a este negocio.');
    }

    $actual = _roles_fila($db, $bssId, $rolId);
    if ($actual !== null && (int) $actual['es_admin'] === 1 && !$activo) {
        throw new RuntimeException('El rol administrador del sistema no se puede desactivar.');
    }

    _roles_exigir_nombre_libre($db, $bssId, $nombre, $rolId);

    $activoInt = $activo ? 1 : 0;

    try {
        $stmt = $db->prepare(
            'UPDATE `roles`
             SET `nombre` = ?, `descripcion` = ?, `activo` = ?
             WHERE `id` = ? AND `bss_id` = ?'
        );
        $stmt->bind_param('ssiii', $nombre, $descripcion, $activoInt, $rolId, $bssId);
        $stmt->execute();
        $stmt->close();
    } catch (mysqli_sql_exception $e) {
        if ((int) $e->getCode() === 1062) {
            throw new RuntimeException('Ya existe un rol con ese nombre en este negocio.');
        }
        throw new RuntimeException('No se pudo actualizar el rol.');
    }

    return true;
}

/**
 * Elimina un rol sin usuarios asignados. Los permisos caen por FK.
 */
function roles_eliminar(mysqli $db, int $bssId, int $rolId): bool
{
    $actual = _roles_fila($db, $bssId, $rolId);
    if ($actual === null) {
        throw new RuntimeException('El rol no pertenece a este negocio.');
    }

    if ((int) $actual['es_admin'] === 1) {
        throw new RuntimeException('El rol administrador del sistema no se puede eliminar.');
    }

    if (roles_usuarios_asignados($db, $bssId, $rolId) > 0) {
        throw new RuntimeException('El rol tiene usuarios asignados.');
    }

    $stmt = $db->prepare('DELETE FROM `roles` WHERE `id` = ? AND `bss_id` = ?');
    $stmt->bind_param('ii', $rolId, $bssId);
    $stmt->execute();
    $stmt->close();

    return true;
}

/**
 * Reemplaza la matriz completa de permisos de un rol.
 *
 * Acepta una lista de claves ['ventas.ver', ...] o un mapa
 * ['ventas.ver' => true, 'stock.editar' => false]. Solo se guardan las claves
 * con formato válido y, si auth_catalogo_plano() está disponible, las que
 * pertenecen al catálogo.
 *
 * @param array<int|string, mixed> $permisos
 */
function roles_guardar_permisos(mysqli $db, int $bssId, int $rolId, array $permisos): bool
{
    if (_roles_fila($db, $bssId, $rolId) === null) {
        throw new RuntimeException('El rol no pertenece a este negocio.');
    }

    $claves = _roles_normalizar_permisos($permisos);

    $db->begin_transaction();
    try {
        $stmt = $db->prepare('DELETE FROM `rol_permisos` WHERE `rol_id` = ?');
        $stmt->bind_param('i', $rolId);
        $stmt->execute();
        $stmt->close();

        if ($claves !== []) {
            $stmt = $db->prepare(
                'INSERT INTO `rol_permisos` (`rol_id`, `modulo`, `accion`, `permitido`)
                 VALUES (?, ?, ?, 1)'
            );
            foreach ($claves as $clave) {
                $partes = explode('.', $clave, 2);
                $modulo = $partes[0];
                $accion = $partes[1];
                $stmt->bind_param('iss', $rolId, $modulo, $accion);
                $stmt->execute();
            }
            $stmt->close();
        }

        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        throw new RuntimeException('No se pudieron guardar los permisos del rol.');
    }

    return true;
}

/**
 * Cuenta los usuarios del negocio que tienen asignado el rol.
 */
function roles_usuarios_asignados(mysqli $db, int $bssId, int $rolId): int
{
    $stmt = $db->prepare(
        'SELECT COUNT(*) AS `total`
         FROM `usuarios`
         WHERE `bss_id` = ? AND `rol_id` = ?'
    );
    $stmt->bind_param('ii', $bssId, $rolId);
    $stmt->execute();
    $total = (int) $stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();

    return $total;
}

/* ============================================================================
 * Utilidades internas
 * ==========================================================================*/

/**
 * @param array<string, mixed> $fila
 * @return array<string, mixed>
 */
function _roles_normalizar_fila(array $fila): array
{
    $fila['id'] = (int) $fila['id'];
    $fila['bss_id'] = (int) $fila['bss_id'];
    $fila['es_admin'] = (int) $fila['es_admin'];
    $fila['activo'] = (int) $fila['activo'];

    return $fila;
}

/**
 * @return array<string, mixed>|null
 */
function _roles_fila(mysqli $db, int $bssId, int $rolId): ?array
{
    $stmt = $db->prepare(
        'SELECT `id`, `bss_id`, `nombre`, `es_admin`
         FROM `roles`
         WHERE `id` = ? AND `bss_id` = ?
         LIMIT 1'
    );
    $stmt->bind_param('ii', $rolId, $bssId);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $fila;
}

function _roles_nombre(string $nombre): string
{
    $nombre = trim($nombre);
    if ($nombre === '') {
        throw new RuntimeException('El nombre del rol es obligatorio.');
    }
    if (mb_strlen($nombre) > 60) {
        throw new RuntimeException('El nombre del rol no puede superar los 60 caracteres.');
    }

    return $nombre;
}

function _roles_descripcion(string $descripcion): string
{
    $descripcion = trim($descripcion);
    if (mb_strlen($descripcion) > 255) {
        throw new RuntimeException('La descripción del rol no puede superar los 255 caracteres.');
    }

    return $descripcion;
}

/**
 * Comprueba que el nombre no esté usado por otro rol del mismo negocio.
 */
function _roles_exigir_nombre_libre(mysqli $db, int $bssId, string $nombre, ?int $excluirId): void
{
    if ($excluirId === null) {
        $stmt = $db->prepare(
            'SELECT `id` FROM `roles` WHERE `bss_id` = ? AND `nombre` = ? LIMIT 1'
        );
        $stmt->bind_param('is', $bssId, $nombre);
    } else {
        $stmt = $db->prepare(
            'SELECT `id` FROM `roles` WHERE `bss_id` = ? AND `nombre` = ? AND `id` <> ? LIMIT 1'
        );
        $stmt->bind_param('isi', $bssId, $nombre, $excluirId);
    }
    $stmt->execute();
    $existe = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($existe !== null) {
        throw new RuntimeException('Ya existe un rol con ese nombre en este negocio.');
    }
}

/**
 * Normaliza, filtra y ordena las claves de permiso recibidas.
 *
 * @param array<int|string, mixed> $permisos
 * @return array<int, string>
 */
function _roles_normalizar_permisos(array $permisos): array
{
    $claves = [];
    foreach ($permisos as $indice => $valor) {
        if (is_int($indice)) {
            if (!is_string($valor)) {
                continue;
            }
            $clave = trim($valor);
        } else {
            if (empty($valor)) {
                continue;
            }
            $clave = trim((string) $indice);
        }

        if (!preg_match('/^[a-z_]+\.[a-z_]+$/', $clave)) {
            continue;
        }
        $claves[$clave] = true;
    }

    $claves = array_keys($claves);

    if (function_exists('auth_catalogo_plano')) {
        $catalogo = auth_catalogo_plano();
        if (is_array($catalogo) && $catalogo !== []) {
            $validas = [];
            foreach ($catalogo as $claveCatalogo) {
                $validas[(string) $claveCatalogo] = true;
            }
            $claves = array_values(array_filter(
                $claves,
                static fn(string $clave): bool => isset($validas[$clave])
            ));
        }
    }

    sort($claves, SORT_STRING);

    return $claves;
}
