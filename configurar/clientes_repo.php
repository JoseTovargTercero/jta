<?php
/**
 * Repositorio de consulta de clientes (solo lectura).
 *
 * Reglas:
 *   - Todo se filtra por bss_id: un cliente de otro negocio es inexistente.
 *   - La relación con las ventas es `orden.cliente` = cédula del cliente como
 *     texto, dentro del mismo negocio. No hay FK.
 *   - Las órdenes con status 3 (descuento/ajuste de stock) no cuentan como
 *     compra ni suman al total gastado. El status 4 (venta al mayor) sí es una
 *     venta real y se contabiliza.
 *   - `orden.total_price` es varchar y puede venir vacío o con comas: se
 *     normaliza con REPLACE + CAST y se protege con COALESCE.
 *
 * Sin sesiones, sin cabeceras y sin HTML.
 */

/**
 * Lista los clientes del negocio con sus métricas de compra.
 *
 * Filtros admitidos:
 *   - q:            texto libre sobre nombre, cédula o teléfono.
 *   - sucursal_id:  sucursal a la que pertenece el cliente.
 *   - con_compras:  true para devolver solo clientes con compras válidas.
 *
 * @param array<string, mixed> $filtros
 * @return array<int, array<string, mixed>>
 */
function clientes_listar(mysqli $db, int $bssId, array $filtros = []): array
{
    $filtros = _clientes_filtros($filtros);

    [$sqlFiltros, $tiposFiltros, $paramsFiltros] = _clientes_sql_filtros($filtros, 'c');

    $sql = _clientes_sql_base() . $sqlFiltros;
    if ($filtros['con_compras']) {
        $sql .= ' AND COALESCE(`o`.`compras_count`, 0) > 0';
    }
    $sql .= ' ORDER BY `total_gastado` DESC, `c`.`nombre` ASC LIMIT 300';

    $tipos = 'ii' . $tiposFiltros;
    $params = array_merge([$bssId, $bssId], $paramsFiltros);

    $stmt = $db->prepare($sql);
    $stmt->bind_param($tipos, ...$params);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return array_map('_clientes_normalizar_fila', $filas);
}

/**
 * Devuelve un cliente del negocio con sus métricas, o null si no existe
 * o pertenece a otro negocio.
 *
 * @return array<string, mixed>|null
 */
function clientes_obtener(mysqli $db, int $bssId, int $clienteId): ?array
{
    if ($clienteId <= 0) {
        return null;
    }

    $sql = _clientes_sql_base() . ' AND `c`.`id` = ? LIMIT 1';

    $stmt = $db->prepare($sql);
    $stmt->bind_param('iii', $bssId, $bssId, $clienteId);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($fila === null) {
        return null;
    }

    return _clientes_normalizar_fila($fila);
}

/**
 * Últimas órdenes de un cliente del negocio.
 *
 * Incluye todos los estados, también los ajustes (status 3): es historial, no métrica de compra.
 * El límite se acota al rango 1..200; por defecto 50.
 *
 * @return array<int, array<string, mixed>>
 */
function clientes_historial(mysqli $db, int $bssId, int $clienteId, int $limite = 50): array
{
    if ($clienteId <= 0) {
        return [];
    }

    $cedula = _clientes_cedula($db, $bssId, $clienteId);
    if ($cedula === null) {
        return [];
    }

    $limite = max(1, min(200, $limite));

    $sql = 'SELECT `o`.`id`,
                   COALESCE(NULLIF(`o`.`fecha`, \'\'), `o`.`created`) AS `fecha`,
                   `o`.`id_pedido`,
                   `o`.`status`,
                   COALESCE(CAST(REPLACE(NULLIF(`o`.`total_price`, \'\'), \',\', \'.\') AS DECIMAL(15,2)), 0) AS `total`,
                   COALESCE(`a`.`articulos`, 0) AS `articulos`,
                   `o`.`id_sucursal`,
                   `s`.`nombre` AS `sucursal_nombre`
            FROM `orden` `o`
            LEFT JOIN (
                SELECT `order_id`, `bss_id`, COUNT(*) AS `articulos`
                FROM `orden_articulos`
                GROUP BY `order_id`, `bss_id`
            ) `a` ON `a`.`order_id` = `o`.`id` AND `a`.`bss_id` = `o`.`bss_id`
            LEFT JOIN `sucursales` `s`
                   ON `s`.`id` = `o`.`id_sucursal` AND `s`.`bss_id` = `o`.`bss_id`
            WHERE `o`.`bss_id` = ? AND `o`.`cliente` = ?
            ORDER BY `fecha` DESC, `o`.`id` DESC
            LIMIT ?';

    $stmt = $db->prepare($sql);
    $stmt->bind_param('isi', $bssId, $cedula, $limite);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return array_map('_clientes_normalizar_orden', $filas);
}

/**
 * Resumen de la cartera de clientes con los mismos filtros de `clientes_listar`.
 *
 * @param array<string, mixed> $filtros
 * @return array<string, int|float>
 */
function clientes_resumen(mysqli $db, int $bssId, array $filtros = []): array
{
    $filtros = _clientes_filtros($filtros);

    [$sqlFiltros, $tiposFiltros, $paramsFiltros] = _clientes_sql_filtros($filtros, 'c');

    $sqlClientes = 'SELECT COUNT(*) AS `total_clientes`,
                           COALESCE(SUM(CASE WHEN COALESCE(`o`.`compras_count`, 0) > 0 THEN 1 ELSE 0 END), 0) AS `clientes_con_compras`
                    FROM `clientes` `c`
                    ' . _clientes_sql_join_ordenes() . '
                    WHERE `c`.`bss_id` = ?' . $sqlFiltros;
    if ($filtros['con_compras']) {
        $sqlClientes .= ' AND COALESCE(`o`.`compras_count`, 0) > 0';
    }

    $stmt = $db->prepare($sqlClientes);
    $tipos = 'ii' . $tiposFiltros;
    $params = array_merge([$bssId, $bssId], $paramsFiltros);
    $stmt->bind_param($tipos, ...$params);
    $stmt->execute();
    $conteos = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $sqlFacturado = 'SELECT COUNT(*) AS `total_ordenes`,
                            COALESCE(SUM(COALESCE(CAST(REPLACE(NULLIF(`o`.`total_price`, \'\'), \',\', \'.\') AS DECIMAL(15,2)), 0)), 0) AS `total_facturado`
                     FROM `orden` `o`
                     WHERE `o`.`bss_id` = ?
                       AND (`o`.`status` IS NULL OR `o`.`status` <> 3)
                       AND `o`.`cliente` IS NOT NULL AND `o`.`cliente` <> \'\'
                       AND EXISTS (
                           SELECT 1
                           FROM `clientes` `c`
                           WHERE `c`.`bss_id` = `o`.`bss_id`
                             AND CAST(`c`.`cedula` AS CHAR) = `o`.`cliente`' . $sqlFiltros . '
                       )';

    $stmt = $db->prepare($sqlFacturado);
    $tipos = 'i' . $tiposFiltros;
    $params = array_merge([$bssId], $paramsFiltros);
    $stmt->bind_param($tipos, ...$params);
    $stmt->execute();
    $facturacion = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $totalClientes = (int) $conteos['total_clientes'];
    $conCompras = (int) $conteos['clientes_con_compras'];
    $totalOrdenes = (int) $facturacion['total_ordenes'];
    $totalFacturado = (float) $facturacion['total_facturado'];

    return [
        'total_clientes' => $totalClientes,
        'clientes_con_compras' => $conCompras,
        'clientes_sin_compras' => max(0, $totalClientes - $conCompras),
        'total_ordenes' => $totalOrdenes,
        'total_facturado' => $totalFacturado,
        'ticket_promedio' => $totalOrdenes > 0 ? round($totalFacturado / $totalOrdenes, 2) : 0.0,
    ];
}

/* ============================================================================
 * Utilidades internas
 * ==========================================================================*/

/**
 * SELECT base de cliente + sucursal + métricas. Termina en `WHERE c.bss_id = ?`
 * (primer y segundo parámetro, en ese orden: subconsulta y cliente).
 */
function _clientes_sql_base(): string
{
    return 'SELECT `c`.`id`,
                   `c`.`cedula`,
                   `c`.`nombre`,
                   `c`.`telefono`,
                   `c`.`sucursal_id`,
                   `s`.`nombre` AS `sucursal_nombre`,
                   COALESCE(`o`.`compras_count`, 0) AS `compras_count`,
                   COALESCE(`o`.`total_gastado`, 0) AS `total_gastado`,
                   `o`.`ultima_compra` AS `ultima_compra`
            FROM `clientes` `c`
            LEFT JOIN `sucursales` `s`
                   ON `s`.`id` = `c`.`sucursal_id` AND `s`.`bss_id` = `c`.`bss_id`
            ' . _clientes_sql_join_ordenes() . '
            WHERE `c`.`bss_id` = ?';
}

/**
 * LEFT JOIN con las métricas de compra agregadas por cédula.
 * Contiene un parámetro: el bss_id de las órdenes.
 */
function _clientes_sql_join_ordenes(): string
{
    return 'LEFT JOIN (
                SELECT `o2`.`cliente` AS `cedula_txt`,
                       COUNT(*) AS `compras_count`,
                       SUM(COALESCE(CAST(REPLACE(NULLIF(`o2`.`total_price`, \'\'), \',\', \'.\') AS DECIMAL(15,2)), 0)) AS `total_gastado`,
                       MAX(COALESCE(NULLIF(`o2`.`fecha`, \'\'), `o2`.`created`)) AS `ultima_compra`
                FROM `orden` `o2`
                WHERE `o2`.`bss_id` = ?
                  AND (`o2`.`status` IS NULL OR `o2`.`status` <> 3)
                  AND `o2`.`cliente` IS NOT NULL AND `o2`.`cliente` <> \'\'
                GROUP BY `o2`.`cliente`
            ) `o` ON `o`.`cedula_txt` = CAST(`c`.`cedula` AS CHAR)';
}

/**
 * Normaliza y valida los filtros de entrada.
 *
 * @param array<string, mixed> $filtros
 * @return array{q: string, sucursal_id: int|null, con_compras: bool}
 */
function _clientes_filtros(array $filtros): array
{
    $q = '';
    if (isset($filtros['q']) && is_scalar($filtros['q'])) {
        $q = trim((string) $filtros['q']);
    }

    $sucursalId = null;
    if (isset($filtros['sucursal_id']) && $filtros['sucursal_id'] !== '' && $filtros['sucursal_id'] !== null) {
        $sucursalId = (int) $filtros['sucursal_id'];
        if ($sucursalId <= 0) {
            $sucursalId = null;
        }
    }

    return [
        'q' => $q,
        'sucursal_id' => $sucursalId,
        'con_compras' => !empty($filtros['con_compras']),
    ];
}

/**
 * Construye el fragmento WHERE de filtros sobre el alias indicado.
 *
 * @param array{q: string, sucursal_id: int|null, con_compras: bool} $filtros
 * @return array{0: string, 1: string, 2: array<int, mixed>}
 */
function _clientes_sql_filtros(array $filtros, string $alias): array
{
    $sql = '';
    $tipos = '';
    $params = [];

    if ($filtros['q'] !== '') {
        $patron = '%' . $filtros['q'] . '%';
        $sql .= " AND (`$alias`.`nombre` LIKE ?"
            . " OR CAST(`$alias`.`cedula` AS CHAR) LIKE ?"
            . " OR `$alias`.`telefono` LIKE ?)";
        $tipos .= 'sss';
        $params[] = $patron;
        $params[] = $patron;
        $params[] = $patron;
    }

    if ($filtros['sucursal_id'] !== null) {
        $sql .= " AND `$alias`.`sucursal_id` = ?";
        $tipos .= 'i';
        $params[] = $filtros['sucursal_id'];
    }

    return [$sql, $tipos, $params];
}

/**
 * Cédula del cliente como texto, o null si no pertenece al negocio.
 */
function _clientes_cedula(mysqli $db, int $bssId, int $clienteId): ?string
{
    $stmt = $db->prepare(
        'SELECT `cedula` FROM `clientes` WHERE `id` = ? AND `bss_id` = ? LIMIT 1'
    );
    $stmt->bind_param('ii', $clienteId, $bssId);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($fila === null || $fila['cedula'] === null) {
        return null;
    }

    return (string) $fila['cedula'];
}

/**
 * @param array<string, mixed> $fila
 * @return array<string, mixed>
 */
function _clientes_normalizar_fila(array $fila): array
{
    $fila['id'] = (int) $fila['id'];
    $fila['cedula'] = (int) $fila['cedula'];
    $fila['telefono'] = $fila['telefono'] === null ? null : (string) $fila['telefono'];
    $fila['sucursal_id'] = $fila['sucursal_id'] === null ? null : (int) $fila['sucursal_id'];
    $fila['sucursal_nombre'] = $fila['sucursal_nombre'] === null ? null : (string) $fila['sucursal_nombre'];
    $fila['compras_count'] = (int) $fila['compras_count'];
    $fila['total_gastado'] = (float) $fila['total_gastado'];
    $fila['ultima_compra'] = $fila['ultima_compra'] === null ? null : (string) $fila['ultima_compra'];

    return $fila;
}

/**
 * @param array<string, mixed> $fila
 * @return array<string, mixed>
 */
function _clientes_normalizar_orden(array $fila): array
{
    $fila['id'] = (int) $fila['id'];
    $fila['fecha'] = $fila['fecha'] === null ? null : (string) $fila['fecha'];
    $fila['id_pedido'] = $fila['id_pedido'] === null ? null : (string) $fila['id_pedido'];
    $fila['status'] = $fila['status'] === null ? null : (int) $fila['status'];
    $fila['total'] = (float) $fila['total'];
    $fila['articulos'] = (int) $fila['articulos'];
    $fila['id_sucursal'] = $fila['id_sucursal'] === null ? null : (int) $fila['id_sucursal'];
    $fila['sucursal_nombre'] = $fila['sucursal_nombre'] === null ? null : (string) $fila['sucursal_nombre'];

    return $fila;
}
