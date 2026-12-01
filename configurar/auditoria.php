<?php
/**
 * Núcleo de auditoría de acciones sensibles (Fase 0).
 *
 * Todo se guarda en la tabla `auditoria` y siempre filtrado por negocio.
 * No arranca sesión, no envía cabeceras y no produce HTML: es una librería.
 *
 * Convenciones:
 * - Los secretos se sustituyen por '[redactado]' antes de serializar.
 * - Si no hay `bss_id` disponible, `auditar()` no inserta y devuelve false.
 * - Un fallo de `json_encode()` deja el campo en NULL; nunca rompe la llamada.
 */

/**
 * Convierte un valor de sesión, petición o filtro en entero, o null si no lo es.
 */
function auditoria_entero(mixed $valor): ?int
{
    if (is_int($valor)) {
        return $valor;
    }
    if (is_string($valor) && preg_match('/^-?\d+$/', trim($valor)) === 1) {
        return (int) trim($valor);
    }
    return null;
}

/**
 * Recorta un texto al máximo que admite su columna sin partir caracteres UTF-8.
 */
function auditoria_recortar(?string $valor, int $maximo): ?string
{
    if ($valor === null) {
        return null;
    }
    if (function_exists('mb_substr')) {
        return mb_substr($valor, 0, $maximo, 'UTF-8');
    }
    return substr($valor, 0, $maximo);
}

/**
 * Normaliza una clave para compararla con la lista de secretos.
 */
function auditoria_clave_normalizada(string $clave): string
{
    $clave = trim($clave);
    if (function_exists('mb_strtolower')) {
        return mb_strtolower($clave, 'UTF-8');
    }
    return strtolower($clave);
}

/**
 * Sustituye recursivamente los valores de claves sensibles por '[redactado]'.
 *
 * @param array $datos Datos originales (no se modifican).
 * @return array Copia con los secretos redactados.
 */
function auditoria_redactar(array $datos): array
{
    static $sensibles = null;
    if ($sensibles === null) {
        $sensibles = array_flip([
            'contrasena',
            'contraseña',
            'password',
            'pass',
            'clave',
            'token',
            'csrf_token',
            'secret',
            'api_key',
            'apikey',
            'authorization',
            'refresh_token',
        ]);
    }

    $limpio = [];
    foreach ($datos as $clave => $valor) {
        if (is_string($clave) && isset($sensibles[auditoria_clave_normalizada($clave)])) {
            $limpio[$clave] = '[redactado]';
            continue;
        }
        $limpio[$clave] = is_array($valor) ? auditoria_redactar($valor) : $valor;
    }
    return $limpio;
}

/**
 * Calcula las diferencias entre dos estados.
 *
 * Devuelve solo los campos que cambian con la forma
 * ['campo' => ['antes' => x, 'despues' => y]]. Las claves ausentes valen null.
 * Los escalares se comparan con === y los arrays con ==.
 *
 * @return array<string|int, array{antes: mixed, despues: mixed}>
 */
function auditoria_diff(array $antes, array $despues): array
{
    $claves = $antes + $despues; // unión conservando el orden del estado anterior
    $diff = [];

    foreach (array_keys($claves) as $clave) {
        $existeAntes = array_key_exists($clave, $antes);
        $existeDespues = array_key_exists($clave, $despues);
        $valorAntes = $existeAntes ? $antes[$clave] : null;
        $valorDespues = $existeDespues ? $despues[$clave] : null;

        if (!$existeAntes || !$existeDespues) {
            $cambio = true;
        } elseif (is_array($valorAntes) || is_array($valorDespues)) {
            $cambio = $valorAntes != $valorDespues;
        } else {
            $cambio = $valorAntes !== $valorDespues;
        }

        if ($cambio) {
            $diff[$clave] = ['antes' => $valorAntes, 'despues' => $valorDespues];
        }
    }

    return $diff;
}

/**
 * Serializa un estado ya redactado. Devuelve null si el JSON falla.
 */
function auditoria_json(?array $datos): ?string
{
    if ($datos === null) {
        return null;
    }
    $json = @json_encode(
        auditoria_redactar($datos),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    return $json === false ? null : $json;
}

/**
 * Decodifica un campo JSON de auditoría a array, o null si no es válido.
 */
function auditoria_decodificar(?string $json): ?array
{
    if ($json === null || $json === '') {
        return null;
    }
    $datos = json_decode($json, true);
    return is_array($datos) ? $datos : null;
}

/**
 * Registra una acción sensible.
 *
 * El negocio, el usuario, la IP y el user agent salen de la sesión y del
 * servidor, pero `$extra` puede sobrescribirlos de forma explícita con las
 * claves bss_id, usuario_id, ip y user_agent.
 *
 * @return bool true si se insertó la fila; false si no había bss_id o falló.
 */
function auditar(
    mysqli $db,
    string $entidad,
    ?int $entidadId,
    string $accion,
    ?array $antes = null,
    ?array $despues = null,
    array $extra = []
): bool {
    $bssId = array_key_exists('bss_id', $extra)
        ? auditoria_entero($extra['bss_id'])
        : auditoria_entero($_SESSION['bss_id'] ?? null);
    if ($bssId === null || $bssId <= 0) {
        return false;
    }

    if (array_key_exists('usuario_id', $extra)) {
        $usuarioId = auditoria_entero($extra['usuario_id']);
    } else {
        $usuarioId = auditoria_entero($_SESSION['id'] ?? $_SESSION['usuario_id'] ?? null);
    }

    if (array_key_exists('ip', $extra)) {
        $ip = $extra['ip'] === null ? null : (string) $extra['ip'];
    } else {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : null;
    }

    if (array_key_exists('user_agent', $extra)) {
        $userAgent = $extra['user_agent'] === null ? null : (string) $extra['user_agent'];
    } else {
        $userAgent = isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : null;
    }

    $entidadGuardar = auditoria_recortar($entidad, 60) ?? '';
    $accionGuardar = auditoria_recortar($accion, 30) ?? '';
    $ipGuardar = auditoria_recortar($ip, 45);
    $userAgentGuardar = auditoria_recortar($userAgent, 255);

    $antesJson = auditoria_json($antes);
    $despuesJson = auditoria_json($despues);

    $sql = 'INSERT INTO `auditoria`
                (`bss_id`, `usuario_id`, `accion`, `entidad`, `entidad_id`,
                 `antes_json`, `despues_json`, `ip`, `user_agent`)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)';

    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        return false;
    }

    $stmt->bind_param(
        'iississss',
        $bssId,
        $usuarioId,
        $accionGuardar,
        $entidadGuardar,
        $entidadId,
        $antesJson,
        $despuesJson,
        $ipGuardar,
        $userAgentGuardar
    );

    $ok = $stmt->execute();
    $stmt->close();

    return $ok === true;
}

/**
 * Indica si una fecha de filtro tiene el formato Y-m-d y existe en el calendario.
 */
function auditoria_fecha_valida(string $fecha): bool
{
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha, $partes) !== 1) {
        return false;
    }
    return checkdate((int) $partes[2], (int) $partes[3], (int) $partes[1]);
}

/**
 * Construye la cláusula WHERE compartida por `auditoria_listar()` y `auditoria_contar()`.
 *
 * @return array{sql: string, tipos: string, valores: array<int, mixed>}
 */
function auditoria_condiciones(int $bssId, array $filtros): array
{
    $partes = ['`bss_id` = ?'];
    $tipos = 'i';
    $valores = [$bssId];

    if (isset($filtros['entidad']) && is_string($filtros['entidad']) && $filtros['entidad'] !== '') {
        $partes[] = '`entidad` = ?';
        $tipos .= 's';
        $valores[] = $filtros['entidad'];
    }

    if (isset($filtros['entidad_id']) && $filtros['entidad_id'] !== '') {
        $entidadId = auditoria_entero($filtros['entidad_id']);
        if ($entidadId !== null) {
            $partes[] = '`entidad_id` = ?';
            $tipos .= 'i';
            $valores[] = $entidadId;
        }
    }

    if (isset($filtros['usuario_id']) && $filtros['usuario_id'] !== '') {
        $usuarioId = auditoria_entero($filtros['usuario_id']);
        if ($usuarioId !== null) {
            $partes[] = '`usuario_id` = ?';
            $tipos .= 'i';
            $valores[] = $usuarioId;
        }
    }

    if (isset($filtros['accion']) && is_string($filtros['accion']) && $filtros['accion'] !== '') {
        $partes[] = '`accion` = ?';
        $tipos .= 's';
        $valores[] = $filtros['accion'];
    }

    if (isset($filtros['desde']) && is_string($filtros['desde']) && auditoria_fecha_valida($filtros['desde'])) {
        $partes[] = '`created_at` >= ?';
        $tipos .= 's';
        $valores[] = $filtros['desde'] . ' 00:00:00';
    }

    if (isset($filtros['hasta']) && is_string($filtros['hasta']) && auditoria_fecha_valida($filtros['hasta'])) {
        $partes[] = '`created_at` <= ?';
        $tipos .= 's';
        $valores[] = $filtros['hasta'] . ' 23:59:59';
    }

    if (isset($filtros['q']) && is_string($filtros['q']) && trim($filtros['q']) !== '') {
        $busqueda = '%' . $filtros['q'] . '%';
        $partes[] = '(`entidad` LIKE ? OR `accion` LIKE ?)';
        $tipos .= 'ss';
        $valores[] = $busqueda;
        $valores[] = $busqueda;
    }

    return [
        'sql' => implode(' AND ', $partes),
        'tipos' => $tipos,
        'valores' => $valores,
    ];
}

/**
 * Lista registros de auditoría de un negocio.
 *
 * Filtros: entidad, entidad_id, usuario_id, accion, desde (Y-m-d),
 * hasta (Y-m-d) y q (LIKE sobre entidad y acción). Las fechas inválidas se
 * ignoran.
 *
 * @return array<int, array<string, mixed>> Filas con 'antes' y 'despues' decodificados.
 */
function auditoria_listar(
    mysqli $db,
    int $bssId,
    array $filtros = [],
    int $limite = 100,
    int $offset = 0
): array {
    $limite = max(1, min(500, $limite));
    $offset = max(0, $offset);

    $condiciones = auditoria_condiciones($bssId, $filtros);
    $sql = 'SELECT `id`, `bss_id`, `usuario_id`, `accion`, `entidad`, `entidad_id`,
                   `antes_json`, `despues_json`, `ip`, `user_agent`, `created_at`
            FROM `auditoria`
            WHERE ' . $condiciones['sql'] . '
            ORDER BY `created_at` DESC, `id` DESC
            LIMIT ? OFFSET ?';

    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        return [];
    }

    $tipos = $condiciones['tipos'] . 'ii';
    $valores = array_merge($condiciones['valores'], [$limite, $offset]);
    $stmt->bind_param($tipos, ...$valores);
    $stmt->execute();
    $resultado = $stmt->get_result();

    $filas = [];
    while (($fila = $resultado->fetch_assoc()) !== null) {
        $fila['antes'] = auditoria_decodificar($fila['antes_json'] ?? null);
        $fila['despues'] = auditoria_decodificar($fila['despues_json'] ?? null);
        $filas[] = $fila;
    }

    $stmt->close();
    return $filas;
}

/**
 * Cuenta registros de auditoría de un negocio con los mismos filtros que el listado.
 */
function auditoria_contar(mysqli $db, int $bssId, array $filtros = []): int
{
    $condiciones = auditoria_condiciones($bssId, $filtros);
    $sql = 'SELECT COUNT(*) AS `total` FROM `auditoria` WHERE ' . $condiciones['sql'];

    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        return 0;
    }

    $valores = $condiciones['valores'];
    $stmt->bind_param($condiciones['tipos'], ...$valores);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $fila === null ? 0 : (int) $fila['total'];
}
