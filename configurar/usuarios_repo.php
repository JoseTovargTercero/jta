<?php
/**
 * Repositorio de usuarios del panel.
 *
 * Reglas:
 *   - Todo se filtra por bss_id: un usuario de otro negocio es inexistente.
 *   - La columna `contrasena` nunca sale de este archivo.
 *   - Las claves se validan con clave_validar() antes de hashear.
 *   - Un actor no puede desactivarse a sí mismo ni quitarse el nivel 1, y el
 *     negocio no puede quedarse sin ningún nivel 1 activo.
 *
 * Sin sesiones, sin cabeceras y sin HTML.
 */

require_once __DIR__ . '/politica_clave.php';

/**
 * Lista usuarios del negocio con el nombre de su rol y de su sucursal.
 *
 * Filtros: q (nombre/usuario/email), rol_id, status. Máximo 200 filas.
 *
 * @param array<string, mixed> $filtros
 * @return array<int, array<string, mixed>>
 */
function usuarios_listar(mysqli $db, int $bssId, array $filtros = []): array
{
    $columnas = 'u.`id`, u.`nombre`, u.`usuario`, u.`email`, u.`nivel`, u.`status`,
                 u.`bss_id`, u.`id_sucursal`, u.`rol_id`, u.`debe_cambiar_clave`,
                 u.`ultimo_acceso`, u.`creado`,
                 r.`nombre` AS `rol_nombre`, s.`nombre` AS `sucursal_nombre`';

    $where = ['u.`bss_id` = ?'];
    $tipos = 'i';
    $parametros = [$bssId];

    $q = isset($filtros['q']) ? trim((string) $filtros['q']) : '';
    if ($q !== '') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $where[] = '(u.`nombre` LIKE ? OR u.`usuario` LIKE ? OR u.`email` LIKE ?)';
        $tipos .= 'sss';
        $parametros[] = $like;
        $parametros[] = $like;
        $parametros[] = $like;
    }

    $rolId = _usuarios_id_positivo($filtros['rol_id'] ?? null);
    if ($rolId !== null) {
        $where[] = 'u.`rol_id` = ?';
        $tipos .= 'i';
        $parametros[] = $rolId;
    }

    if (array_key_exists('status', $filtros) && $filtros['status'] !== null && $filtros['status'] !== '') {
        $status = (int) $filtros['status'];
        if ($status === 0 || $status === 1) {
            $where[] = 'u.`status` = ?';
            $tipos .= 'i';
            $parametros[] = $status;
        }
    }

    $sql = 'SELECT ' . $columnas . '
            FROM `usuarios` u
            LEFT JOIN `roles` r ON r.`id` = u.`rol_id` AND r.`bss_id` = u.`bss_id`
            LEFT JOIN `sucursales` s ON s.`id` = u.`id_sucursal` AND s.`bss_id` = u.`bss_id`
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY u.`nombre` ASC, u.`id` ASC
            LIMIT 200';

    $stmt = $db->prepare($sql);
    $stmt->bind_param($tipos, ...$parametros);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return array_map('_usuarios_normalizar_fila', $filas);
}

/**
 * Devuelve un usuario del negocio (sin la contraseña).
 *
 * @return array<string, mixed>|null
 */
function usuarios_obtener(mysqli $db, int $bssId, int $usuarioId): ?array
{
    $stmt = $db->prepare(
        'SELECT u.`id`, u.`nombre`, u.`usuario`, u.`email`, u.`nivel`, u.`status`,
                u.`bss_id`, u.`id_sucursal`, u.`rol_id`, u.`debe_cambiar_clave`,
                u.`ultimo_acceso`, u.`creado`,
                r.`nombre` AS `rol_nombre`, s.`nombre` AS `sucursal_nombre`
         FROM `usuarios` u
         LEFT JOIN `roles` r ON r.`id` = u.`rol_id`
         LEFT JOIN `sucursales` s ON s.`id` = u.`id_sucursal`
         WHERE u.`id` = ? AND u.`bss_id` = ?
         LIMIT 1'
    );
    $stmt->bind_param('ii', $usuarioId, $bssId);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($fila === null) {
        return null;
    }

    return _usuarios_normalizar_fila($fila);
}

/**
 * Valida los datos de un usuario.
 *
 * @param array<string, mixed> $datos
 * @return array{ok: bool, errores: array<int, string>}
 */
function usuarios_validar(mysqli $db, int $bssId, array $datos, ?int $excluirId = null): array
{
    $normalizado = _usuarios_normalizar($db, $bssId, $datos, $excluirId);
    $errores = $normalizado['errores'];

    $errores = array_merge(
        $errores,
        _usuarios_errores_clave($datos, $normalizado['datos']['usuario'], $excluirId === null)
    );
    $errores = array_values(array_unique($errores));

    return [
        'ok' => $errores === [],
        'errores' => $errores,
    ];
}

/**
 * Crea un usuario activo y devuelve su id.
 *
 * @param array<string, mixed> $datos
 */
function usuarios_crear(mysqli $db, int $bssId, array $datos): int
{
    $normalizado = _usuarios_normalizar($db, $bssId, $datos, null);
    $errores = array_merge(
        $normalizado['errores'],
        _usuarios_errores_clave($datos, $normalizado['datos']['usuario'], true)
    );
    $errores = array_values(array_unique($errores));

    if ($errores !== []) {
        throw new RuntimeException(implode(' ', $errores));
    }

    $d = $normalizado['datos'];

    $hash = password_hash((string) $datos['contrasena'], PASSWORD_DEFAULT);
    if ($hash === false) {
        throw new RuntimeException('No se pudo cifrar la contraseña.');
    }

    $nombre = $d['nombre'];
    $email = $d['email'];
    $usuario = $d['usuario'];
    $nivel = $d['nivel'];
    // Convención del sistema: status = 0 es activo; status = 1 es inactivo.
    $status = (array_key_exists('status', $datos) && (int) $datos['status'] === 1) ? 1 : 0;
    $idSucursal = (int) $d['id_sucursal'];
    $rolId = $d['rol_id'];
    $debeCambiar = !empty($datos['debe_cambiar_clave']) ? 1 : 0;

    try {
        $stmt = $db->prepare(
            'INSERT INTO `usuarios`
                (`nombre`, `email`, `usuario`, `nivel`, `contrasena`, `status`,
                 `bss_id`, `id_sucursal`, `rol_id`, `debe_cambiar_clave`)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->bind_param(
            'sssssiiiii',
            $nombre,
            $email,
            $usuario,
            $nivel,
            $hash,
            $status,
            $bssId,
            $idSucursal,
            $rolId,
            $debeCambiar
        );
        $stmt->execute();
        $id = (int) $db->insert_id;
        $stmt->close();
    } catch (mysqli_sql_exception $e) {
        if ((int) $e->getCode() === 1062) {
            throw new RuntimeException('Ya existe un usuario con ese nombre de usuario en este negocio.');
        }
        throw new RuntimeException('No se pudo crear el usuario.');
    }

    if ($id <= 0) {
        throw new RuntimeException('No se pudo crear el usuario.');
    }

    return $id;
}

/**
 * Actualiza un usuario. Solo cambia la clave si llega una no vacía.
 *
 * @param array<string, mixed> $datos
 */
function usuarios_actualizar(
    mysqli $db,
    int $bssId,
    int $usuarioId,
    array $datos,
    ?int $actorId = null
): bool {
    $actual = _usuarios_fila_privada($db, $bssId, $usuarioId);
    if ($actual === null) {
        throw new RuntimeException('El usuario no pertenece a este negocio.');
    }

    $normalizado = _usuarios_normalizar($db, $bssId, $datos, $usuarioId);
    $errores = array_merge(
        $normalizado['errores'],
        _usuarios_errores_clave($datos, $normalizado['datos']['usuario'], false)
    );
    $errores = array_values(array_unique($errores));

    if ($errores !== []) {
        throw new RuntimeException(implode(' ', $errores));
    }

    $d = $normalizado['datos'];

    if ($actorId !== null) {
        _usuarios_exigir_jerarquia($db, $bssId, $actual, $actorId, $d['nivel']);
    }

    $nuevoStatus = (int) $actual['status'];
    if (array_key_exists('status', $datos)) {
        // Convención del sistema: 0 = activo, 1 = inactivo.
        $nuevoStatus = ((int) $datos['status'] === 0) ? 0 : 1;
    }
    $nuevoNivel = $d['nivel'];
    $eraAdminActivo = ((string) $actual['nivel'] === '1' && (int) $actual['status'] === 0);

    if ($actorId !== null && $actorId === $usuarioId) {
        if ($nuevoStatus === 1) {
            throw new RuntimeException('No puede desactivar su propio usuario.');
        }
        if ($eraAdminActivo && $nuevoNivel !== '1') {
            throw new RuntimeException('No puede quitarse el nivel de administrador.');
        }
    }

    if ($eraAdminActivo && ($nuevoNivel !== '1' || $nuevoStatus === 1)) {
        if (_usuarios_contar_admin_activos($db, $bssId) <= 1) {
            throw new RuntimeException('El negocio debe conservar al menos un usuario de nivel 1 activo.');
        }
    }

    $hash = (string) $actual['contrasena'];
    if (isset($datos['contrasena']) && is_scalar($datos['contrasena']) && (string) $datos['contrasena'] !== '') {
        $hashNuevo = password_hash((string) $datos['contrasena'], PASSWORD_DEFAULT);
        if ($hashNuevo === false) {
            throw new RuntimeException('No se pudo cifrar la contraseña.');
        }
        $hash = $hashNuevo;
    }

    $debeCambiar = array_key_exists('debe_cambiar_clave', $datos)
        ? (!empty($datos['debe_cambiar_clave']) ? 1 : 0)
        : (int) $actual['debe_cambiar_clave'];

    $nombre = $d['nombre'];
    $email = $d['email'];
    $usuario = $d['usuario'];
    $nivel = $d['nivel'];
    $rolId = $d['rol_id'];
    $idSucursal = (int) $d['id_sucursal'];

    $stmt = $db->prepare(
        'UPDATE `usuarios`
         SET `nombre` = ?, `email` = ?, `usuario` = ?, `nivel` = ?, `rol_id` = ?,
             `id_sucursal` = ?, `debe_cambiar_clave` = ?, `status` = ?, `contrasena` = ?
         WHERE `id` = ? AND `bss_id` = ?'
    );
    $stmt->bind_param(
        'ssssiiiisii',
        $nombre,
        $email,
        $usuario,
        $nivel,
        $rolId,
        $idSucursal,
        $debeCambiar,
        $nuevoStatus,
        $hash,
        $usuarioId,
        $bssId
    );
    try {
        $stmt->execute();
    } catch (mysqli_sql_exception $e) {
        $stmt->close();
        if ((int) $e->getCode() === 1062) {
            throw new RuntimeException('Ya existe un usuario con ese nombre de usuario en este negocio.');
        }
        throw new RuntimeException('No se pudo actualizar el usuario.');
    }
    $stmt->close();

    return true;
}

/**
 * Cambia la clave de un usuario y limpia debe_cambiar_clave.
 */
function usuarios_cambiar_clave(mysqli $db, int $bssId, int $usuarioId, string $nueva): bool
{
    $actual = _usuarios_fila_privada($db, $bssId, $usuarioId);
    if ($actual === null) {
        throw new RuntimeException('El usuario no pertenece a este negocio.');
    }

    $validacion = clave_validar($nueva, ['usuario' => (string) $actual['usuario']]);
    if (!$validacion['ok']) {
        throw new RuntimeException(implode(' ', $validacion['errores']));
    }

    $hash = password_hash($nueva, PASSWORD_DEFAULT);
    if ($hash === false) {
        throw new RuntimeException('No se pudo cifrar la contraseña.');
    }

    $flag = 0;
    $stmt = $db->prepare(
        'UPDATE `usuarios`
         SET `contrasena` = ?, `debe_cambiar_clave` = ?
         WHERE `id` = ? AND `bss_id` = ?'
    );
    $stmt->bind_param('siii', $hash, $flag, $usuarioId, $bssId);
    $stmt->execute();
    $stmt->close();

    return true;
}

/**
 * Resetea la clave de un usuario y exige el cambio en el próximo acceso.
 */
function usuarios_resetear_clave(mysqli $db, int $bssId, int $usuarioId, string $nueva, ?int $actorId = null): bool
{
    $actual = _usuarios_fila_privada($db, $bssId, $usuarioId);
    if ($actual === null) {
        throw new RuntimeException('El usuario no pertenece a este negocio.');
    }

    if ($actorId !== null) {
        _usuarios_exigir_jerarquia($db, $bssId, $actual, $actorId, (string) $actual['nivel']);
    }

    $validacion = clave_validar($nueva, ['usuario' => (string) $actual['usuario']]);
    if (!$validacion['ok']) {
        throw new RuntimeException(implode(' ', $validacion['errores']));
    }

    $hash = password_hash($nueva, PASSWORD_DEFAULT);
    if ($hash === false) {
        throw new RuntimeException('No se pudo cifrar la contraseña.');
    }

    $flag = 1;
    $stmt = $db->prepare(
        'UPDATE `usuarios`
         SET `contrasena` = ?, `debe_cambiar_clave` = ?
         WHERE `id` = ? AND `bss_id` = ?'
    );
    $stmt->bind_param('siii', $hash, $flag, $usuarioId, $bssId);
    $stmt->execute();
    $stmt->close();

    return true;
}

/**
 * Invierte el estado del usuario (1 activo / 0 inactivo).
 */
function usuarios_alternar_estado(mysqli $db, int $bssId, int $usuarioId, ?int $actorId = null): bool
{
    $actual = _usuarios_fila_privada($db, $bssId, $usuarioId);
    if ($actual === null) {
        throw new RuntimeException('El usuario no pertenece a este negocio.');
    }

    $nuevoStatus = ((int) $actual['status'] === 1) ? 0 : 1;

    if ($actorId !== null) {
        _usuarios_exigir_jerarquia($db, $bssId, $actual, $actorId, (string) $actual['nivel']);
    }

    if ($actorId !== null && $actorId === $usuarioId && $nuevoStatus === 1) {
        throw new RuntimeException('No puede desactivar su propio usuario.');
    }

    if ($nuevoStatus === 1
        && (string) $actual['nivel'] === '1'
        && (int) $actual['status'] === 0
        && _usuarios_contar_admin_activos($db, $bssId) <= 1
    ) {
        throw new RuntimeException('El negocio debe conservar al menos un usuario de nivel 1 activo.');
    }

    $stmt = $db->prepare('UPDATE `usuarios` SET `status` = ? WHERE `id` = ? AND `bss_id` = ?');
    $stmt->bind_param('iii', $nuevoStatus, $usuarioId, $bssId);
    $stmt->execute();
    $stmt->close();

    return true;
}

/* ============================================================================
 * Utilidades internas
 * ==========================================================================*/

/**
 * Devuelve un entero positivo o null (para ids opcionales).
 */
function _usuarios_id_positivo(mixed $valor): ?int
{
    if (is_int($valor)) {
        return $valor > 0 ? $valor : null;
    }
    if (is_string($valor) && ctype_digit($valor)) {
        $numero = (int) $valor;
        return $numero > 0 ? $numero : null;
    }

    return null;
}

/**
 * Fila cruda del usuario, con la contraseña, para uso interno.
 *
 * @return array<string, mixed>|null
 */
function _usuarios_fila_privada(mysqli $db, int $bssId, int $usuarioId): ?array
{
    $stmt = $db->prepare(
        'SELECT `id`, `nombre`, `usuario`, `email`, `nivel`, `contrasena`, `status`,
                `bss_id`, `id_sucursal`, `rol_id`, `debe_cambiar_clave`
         FROM `usuarios`
         WHERE `id` = ? AND `bss_id` = ?
         LIMIT 1'
    );
    $stmt->bind_param('ii', $usuarioId, $bssId);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $fila;
}

/**
 * @param array<string, mixed> $fila
 * @return array<string, mixed>
 */
function _usuarios_normalizar_fila(array $fila): array
{
    $fila['id'] = (int) $fila['id'];
    $fila['status'] = (int) $fila['status'];
    $fila['bss_id'] = (int) $fila['bss_id'];
    $fila['id_sucursal'] = (int) $fila['id_sucursal'];
    $fila['rol_id'] = $fila['rol_id'] === null ? null : (int) $fila['rol_id'];
    $fila['debe_cambiar_clave'] = (int) $fila['debe_cambiar_clave'];

    return $fila;
}

/**
 * Valida y normaliza los datos no secretos de un usuario.
 *
 * @param array<string, mixed> $datos
 * @return array{datos: array<string, mixed>, errores: array<int, string>}
 */
function _usuarios_normalizar(mysqli $db, int $bssId, array $datos, ?int $excluirId): array
{
    $errores = [];

    $nombre = isset($datos['nombre']) && is_scalar($datos['nombre'])
        ? trim((string) $datos['nombre'])
        : '';
    if ($nombre === '') {
        $errores[] = 'El nombre es obligatorio.';
    } elseif (mb_strlen($nombre) > 40) {
        $errores[] = 'El nombre no puede superar los 40 caracteres.';
    }

    $usuario = isset($datos['usuario']) && is_scalar($datos['usuario'])
        ? trim((string) $datos['usuario'])
        : '';
    if ($usuario === '') {
        $errores[] = 'El usuario es obligatorio.';
    } else {
        $valido = true;
        if (mb_strlen($usuario) > 40) {
            $errores[] = 'El usuario no puede superar los 40 caracteres.';
            $valido = false;
        }
        if (preg_match('/\s/', $usuario)) {
            $errores[] = 'El usuario no puede contener espacios.';
            $valido = false;
        }
        if ($valido) {
            if ($excluirId === null) {
                $stmt = $db->prepare(
                    'SELECT `id` FROM `usuarios` WHERE `bss_id` = ? AND `usuario` = ? LIMIT 1'
                );
                $stmt->bind_param('is', $bssId, $usuario);
            } else {
                $stmt = $db->prepare(
                    'SELECT `id` FROM `usuarios`
                     WHERE `bss_id` = ? AND `usuario` = ? AND `id` <> ? LIMIT 1'
                );
                $stmt->bind_param('isi', $bssId, $usuario, $excluirId);
            }
            $stmt->execute();
            $existe = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($existe !== null) {
                $errores[] = 'Ya existe un usuario con ese nombre de usuario en este negocio.';
            }
        }
    }

    $email = isset($datos['email']) && is_scalar($datos['email'])
        ? trim((string) $datos['email'])
        : '';
    if ($email !== '') {
        if (mb_strlen($email) > 255) {
            $errores[] = 'El correo no puede superar los 255 caracteres.';
        } elseif (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errores[] = 'El correo electrónico no es válido.';
        }
    }

    $nivel = isset($datos['nivel']) ? trim((string) $datos['nivel']) : '';
    if (!in_array($nivel, ['1', '2'], true)) {
        $errores[] = 'El nivel debe ser 1 (administrador) o 2 (usuario).';
    }

    $rolId = _usuarios_id_positivo($datos['rol_id'] ?? null);
    $rolPresente = array_key_exists('rol_id', $datos)
        && $datos['rol_id'] !== null
        && $datos['rol_id'] !== '';

    if ($rolPresente && $rolId === null) {
        $errores[] = 'El rol seleccionado no es válido.';
    } elseif ($rolId === null) {
        if ($nivel === '2') {
            $errores[] = 'Debe seleccionar un rol para el usuario.';
        }
    } else {
        $stmt = $db->prepare(
            'SELECT `id` FROM `roles`
             WHERE `id` = ? AND `bss_id` = ? AND `activo` = 1
             LIMIT 1'
        );
        $stmt->bind_param('ii', $rolId, $bssId);
        $stmt->execute();
        $rol = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($rol === null) {
            $errores[] = 'El rol seleccionado no pertenece a este negocio o está inactivo.';
            $rolId = null;
        }
    }

    $idSucursal = _usuarios_id_positivo($datos['id_sucursal'] ?? null);
    if ($idSucursal === null) {
        $errores[] = 'La sucursal es obligatoria.';
    } else {
        $stmt = $db->prepare(
            'SELECT `id` FROM `sucursales` WHERE `id` = ? AND `bss_id` = ? LIMIT 1'
        );
        $stmt->bind_param('ii', $idSucursal, $bssId);
        $stmt->execute();
        $sucursal = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($sucursal === null) {
            $errores[] = 'La sucursal seleccionada no pertenece a este negocio.';
            $idSucursal = null;
        }
    }

    return [
        'datos' => [
            'nombre' => $nombre,
            'usuario' => $usuario,
            'email' => $email === '' ? null : $email,
            'nivel' => $nivel,
            'rol_id' => $rolId,
            'id_sucursal' => $idSucursal,
        ],
        'errores' => $errores,
    ];
}

/**
 * Errores de la contraseña recibida.
 *
 * @param array<string, mixed> $datos
 * @return array<int, string>
 */
function _usuarios_errores_clave(array $datos, string $usuario, bool $esCreacion): array
{
    $clave = '';
    if (array_key_exists('contrasena', $datos) && is_scalar($datos['contrasena'])) {
        $clave = (string) $datos['contrasena'];
    }

    if ($clave === '') {
        return $esCreacion ? ['La contraseña es obligatoria.'] : [];
    }

    $resultado = clave_validar($clave, ['usuario' => $usuario]);

    return $resultado['errores'];
}

/**
 * Cuenta los usuarios nivel 1 activos del negocio.
 */
function _usuarios_contar_admin_activos(mysqli $db, int $bssId): int
{    $stmt = $db->prepare(
        "SELECT COUNT(*) AS `total`
         FROM `usuarios`
         WHERE `bss_id` = ? AND `nivel` = '1' AND `status` = 0"
    );
    $stmt->bind_param('i', $bssId);
    $stmt->execute();
    $total = (int) $stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();

    return $total;
}

/**
 * Impide que un usuario que no es administrador gestione cuentas de nivel 1
 * (ascender a nivel 1, editar o resetear a un administrador).
 *
 * @param array<string, mixed> $objetivo
 */
function _usuarios_exigir_jerarquia(
    mysqli $db,
    int $bssId,
    array $objetivo,
    int $actorId,
    string $nivelNuevo
): void {
    $actor = _usuarios_fila_privada($db, $bssId, $actorId);

    if ($actor !== null && (string) $actor['nivel'] === '1') {
        return;
    }

    if ((string) $objetivo['nivel'] === '1' || $nivelNuevo === '1') {
        throw new RuntimeException('Solo un administrador puede gestionar cuentas de administrador.');
    }
}
