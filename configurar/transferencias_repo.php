<?php
/**
 * Repositorio de transferencias de stock entre sucursales.
 *
 * Reglas:
 *   - Todo se filtra por bss_id: una transferencia de otro negocio es inexistente.
 *   - La cabecera y sus ítems se escriben en una sola transacción.
 *   - Recibir mueve stock y registra kardex dentro de la misma transacción en la
 *     que se marca la transferencia como RECIBIDA.
 *   - Los estados válidos son SOLICITADA, APROBADA, RECIBIDA y ANULADA.
 *
 * Sin sesiones, sin cabeceras y sin HTML.
 */

require_once __DIR__ . '/stock_kardex.php';

/**
 * Estados válidos de una transferencia.
 *
 * @return array<int, string>
 */
function transferencias_estados(): array
{
    return ['SOLICITADA', 'APROBADA', 'RECIBIDA', 'ANULADA'];
}

/**
 * Lista las transferencias de un negocio.
 *
 * Filtros admitidos: estado, origen_sucursal_id, destino_sucursal_id,
 * desde, hasta y q (busca en notas).
 *
 * @param array<string, mixed> $filtros
 * @return array<int, array<string, mixed>>
 */
function transferencias_listar(mysqli $db, int $bssId, array $filtros = []): array
{
    if ($bssId <= 0) {
        return [];
    }

    $where = ['t.`bss_id` = ?'];
    $tipos = 'i';
    $valores = [$bssId];

    $estado = isset($filtros['estado']) ? strtoupper(trim((string) $filtros['estado'])) : '';
    if ($estado !== '' && in_array($estado, transferencias_estados(), true)) {
        $where[] = 't.`estado` = ?';
        $tipos .= 's';
        $valores[] = $estado;
    }

    foreach (['origen_sucursal_id', 'destino_sucursal_id'] as $campo) {
        $sucursalId = isset($filtros[$campo]) ? (int) $filtros[$campo] : 0;
        if ($sucursalId > 0) {
            $where[] = 't.`' . $campo . '` = ?';
            $tipos .= 'i';
            $valores[] = $sucursalId;
        }
    }

    $desde = isset($filtros['desde']) ? trim((string) $filtros['desde']) : '';
    if ($desde !== '') {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde) === 1) {
            $desde .= ' 00:00:00';
        }
        $where[] = 't.`creado` >= ?';
        $tipos .= 's';
        $valores[] = $desde;
    }

    $hasta = isset($filtros['hasta']) ? trim((string) $filtros['hasta']) : '';
    if ($hasta !== '') {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta) === 1) {
            $hasta .= ' 23:59:59';
        }
        $where[] = 't.`creado` <= ?';
        $tipos .= 's';
        $valores[] = $hasta;
    }

    $q = isset($filtros['q']) ? trim((string) $filtros['q']) : '';
    if ($q !== '') {
        $where[] = 't.`notas` LIKE ?';
        $tipos .= 's';
        $valores[] = '%' . $q . '%';
    }

    $sql = 'SELECT t.`id`, t.`bss_id`, t.`origen_sucursal_id`, t.`destino_sucursal_id`,
                   t.`estado`, t.`solicitado_por`, t.`aprobado_por`, t.`recibido_por`,
                   t.`notas`, t.`creado`, t.`actualizado`,
                   o.`nombre` AS `origen_nombre`,
                   d.`nombre` AS `destino_nombre`,
                   COALESCE(i.`item_count`, 0) AS `item_count`,
                   COALESCE(i.`total_unidades`, 0) AS `total_unidades`
            FROM `transferencias_stock` t
            LEFT JOIN `sucursales` o
                   ON o.`id` = t.`origen_sucursal_id` AND o.`bss_id` = t.`bss_id`
            LEFT JOIN `sucursales` d
                   ON d.`id` = t.`destino_sucursal_id` AND d.`bss_id` = t.`bss_id`
            LEFT JOIN (
                SELECT `transferencia_id`,
                       COUNT(*) AS `item_count`,
                       SUM(`cantidad`) AS `total_unidades`
                FROM `transferencia_items`
                GROUP BY `transferencia_id`
            ) i ON i.`transferencia_id` = t.`id`
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY t.`creado` DESC, t.`id` DESC';

    $stmt = $db->prepare($sql);

    // bind_param exige referencias; se mantienen vivas hasta cerrar la sentencia.
    $referencias = [];
    $referencias[] = $tipos;
    foreach (array_keys($valores) as $indice) {
        $referencias[] = &$valores[$indice];
    }
    call_user_func_array([$stmt, 'bind_param'], $referencias);

    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return array_map('_transferencias_normalizar_listado', $filas);
}

/**
 * Devuelve una transferencia del negocio con sus ítems.
 *
 * @return array<string, mixed>|null
 */
function transferencias_obtener(mysqli $db, int $bssId, int $id): ?array
{
    if ($bssId <= 0 || $id <= 0) {
        return null;
    }

    $stmt = $db->prepare(
        'SELECT t.`id`, t.`bss_id`, t.`origen_sucursal_id`, t.`destino_sucursal_id`,
                t.`estado`, t.`solicitado_por`, t.`aprobado_por`, t.`recibido_por`,
                t.`notas`, t.`creado`, t.`actualizado`,
                o.`nombre` AS `origen_nombre`,
                d.`nombre` AS `destino_nombre`
         FROM `transferencias_stock` t
         LEFT JOIN `sucursales` o
                ON o.`id` = t.`origen_sucursal_id` AND o.`bss_id` = t.`bss_id`
         LEFT JOIN `sucursales` d
                ON d.`id` = t.`destino_sucursal_id` AND d.`bss_id` = t.`bss_id`
         WHERE t.`id` = ? AND t.`bss_id` = ?
         LIMIT 1'
    );
    $stmt->bind_param('ii', $id, $bssId);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($fila === null) {
        return null;
    }

    $fila = _transferencias_normalizar_cabecera($fila);
    $items = _transferencias_items($db, $bssId, $id);

    $total = 0.0;
    foreach ($items as $item) {
        $total += (float) $item['cantidad'];
    }

    $fila['items'] = $items;
    $fila['item_count'] = count($items);
    $fila['total_unidades'] = round($total, 4);

    return $fila;
}

/**
 * Crea una transferencia en estado SOLICITADA y devuelve su id.
 *
 * @param array<int, array<string, mixed>> $items
 */
function transferencias_crear(
    mysqli $db,
    int $bssId,
    int $origen,
    int $destino,
    array $items,
    ?int $usuarioId = null,
    string $notas = ''
): int {
    if ($bssId <= 0) {
        throw new RuntimeException('El negocio de la transferencia es obligatorio.');
    }
    if ($origen <= 0 || $destino <= 0) {
        throw new RuntimeException('La sucursal de origen y la de destino son obligatorias.');
    }
    if ($origen === $destino) {
        throw new RuntimeException('El origen y el destino de la transferencia deben ser distintos.');
    }

    _transferencias_exigir_sucursal($db, $bssId, $origen, 'origen');
    _transferencias_exigir_sucursal($db, $bssId, $destino, 'destino');

    $items = _transferencias_normalizar_items($db, $bssId, $items);

    $notas = trim($notas);
    if (mb_strlen($notas) > 255) {
        $notas = mb_substr($notas, 0, 255);
    }
    $solicitante = $usuarioId !== null && $usuarioId > 0 ? $usuarioId : null;

    $db->begin_transaction();
    try {
        $stmt = $db->prepare(
            'INSERT INTO `transferencias_stock`
                (`bss_id`, `origen_sucursal_id`, `destino_sucursal_id`, `estado`,
                 `solicitado_por`, `notas`)
             VALUES (?, ?, ?, "SOLICITADA", ?, ?)'
        );
        $stmt->bind_param('iiiss', $bssId, $origen, $destino, $solicitante, $notas);
        $stmt->execute();
        $id = (int) $db->insert_id;
        $stmt->close();

        if ($id <= 0) {
            throw new RuntimeException('No se pudo crear la transferencia.');
        }

        $stmt = $db->prepare(
            'INSERT INTO `transferencia_items`
                (`transferencia_id`, `producto_id`, `variacion_id`, `cantidad`)
             VALUES (?, ?, ?, ?)'
        );
        foreach ($items as $item) {
            $productoId = (int) $item['producto_id'];
            $variacionId = (int) $item['variacion_id'];
            $cantidad = (float) $item['cantidad'];
            $stmt->bind_param('iiid', $id, $productoId, $variacionId, $cantidad);
            $stmt->execute();
        }
        $stmt->close();

        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        if ($e instanceof RuntimeException) {
            throw $e;
        }
        throw new RuntimeException('No se pudo crear la transferencia.');
    }

    return $id;
}

/**
 * Aprueba una transferencia SOLICITADA.
 *
 * Es idempotente: aprobar una transferencia ya aprobada devuelve true sin
 * cambiar al aprobador original.
 */
function transferencias_aprobar(mysqli $db, int $bssId, int $id, int $usuarioId): bool
{
    $db->begin_transaction();
    try {
        $fila = _transferencias_bloquear($db, $bssId, $id);

        if ((string) $fila['estado'] === 'APROBADA') {
            $db->commit();
            return true;
        }
        if ((string) $fila['estado'] !== 'SOLICITADA') {
            throw new RuntimeException('La transferencia no se puede aprobar en estado ' . $fila['estado'] . '.');
        }

        $aprobador = $usuarioId > 0 ? $usuarioId : null;
        $stmt = $db->prepare(
            'UPDATE `transferencias_stock`
             SET `estado` = "APROBADA", `aprobado_por` = ?
             WHERE `id` = ? AND `bss_id` = ? AND `estado` = "SOLICITADA"'
        );
        $stmt->bind_param('iii', $aprobador, $id, $bssId);
        $stmt->execute();
        $stmt->close();

        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        if ($e instanceof RuntimeException) {
            throw $e;
        }
        throw new RuntimeException('No se pudo aprobar la transferencia.');
    }

    return true;
}

/**
 * Recibe una transferencia APROBADA, moviendo stock entre sucursales.
 *
 * Es idempotente: recibir una transferencia ya recibida devuelve true sin
 * volver a mover stock.
 */
function transferencias_recibir(mysqli $db, int $bssId, int $id, int $usuarioId): bool
{
    $db->begin_transaction();
    try {
        $fila = _transferencias_bloquear($db, $bssId, $id);

        if ((string) $fila['estado'] === 'RECIBIDA') {
            $db->commit();
            return true;
        }
        if ((string) $fila['estado'] !== 'APROBADA') {
            throw new RuntimeException('La transferencia debe estar aprobada antes de recibirse.');
        }

        $stmt = $db->prepare(
            'SELECT `id`, `bss_id`, `origen_sucursal_id`, `destino_sucursal_id`
             FROM `transferencias_stock`
             WHERE `id` = ? AND `bss_id` = ?
             LIMIT 1'
        );
        $stmt->bind_param('ii', $id, $bssId);
        $stmt->execute();
        $cabecera = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($cabecera === null) {
            throw new RuntimeException('La transferencia no existe en este negocio.');
        }

        $origen = (int) $cabecera['origen_sucursal_id'];
        $destino = (int) $cabecera['destino_sucursal_id'];
        $items = _transferencias_items($db, $bssId, $id);

        if ($items === []) {
            throw new RuntimeException('La transferencia no tiene ítems para recibir.');
        }

        // Verificación completa antes de mover: si falta stock, no se mueve nada.
        foreach ($items as $item) {
            $productoId = (int) $item['producto_id'];
            $variacionId = (int) $item['variacion_id'];
            $cantidad = (float) $item['cantidad'];

            if ($variacionId > 0) {
                $saldo = kardex_saldo_variante($db, $bssId, $variacionId, $origen);
                if ($saldo + 0.00005 < $cantidad) {
                    throw new RuntimeException(
                        'Stock insuficiente de la variación #' . $variacionId
                        . ' en la sucursal de origen.'
                    );
                }
            } else {
                $saldo = kardex_saldo_producto($db, $bssId, $productoId, $origen);
                if ($saldo + 0.00005 < $cantidad) {
                    throw new RuntimeException(
                        'Stock insuficiente del producto #' . $productoId
                        . ' en la sucursal de origen.'
                    );
                }
            }
        }

        $usuarioMovimiento = $usuarioId > 0 ? $usuarioId : null;
        $opciones = [
            'gestionar_transaccion' => false,
            'referencia_tipo' => 'transferencia',
            'referencia_id' => $id,
            'usuario_id' => $usuarioMovimiento,
            'notas' => 'Transferencia #' . $id,
        ];

        foreach ($items as $item) {
            $productoId = (int) $item['producto_id'];
            $variacionId = (int) $item['variacion_id'];
            $cantidad = (float) $item['cantidad'];

            if ($variacionId > 0) {
                $salida = kardex_mover_variante($db, $bssId, $origen, $variacionId, -$cantidad, 'TRANSFERENCIA', $opciones);
                $entrada = kardex_mover_variante($db, $bssId, $destino, $variacionId, $cantidad, 'TRANSFERENCIA', $opciones);
            } else {
                $salida = kardex_mover_producto($db, $bssId, $origen, $productoId, -$cantidad, 'TRANSFERENCIA', $opciones);
                $entrada = kardex_mover_producto($db, $bssId, $destino, $productoId, $cantidad, 'TRANSFERENCIA', $opciones);
            }

        }

        $receptor = $usuarioId > 0 ? $usuarioId : null;
        $stmt = $db->prepare(
            'UPDATE `transferencias_stock`
             SET `estado` = "RECIBIDA", `recibido_por` = ?
             WHERE `id` = ? AND `bss_id` = ? AND `estado` = "APROBADA"'
        );
        $stmt->bind_param('iii', $receptor, $id, $bssId);
        $stmt->execute();
        $stmt->close();

        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        if ($e instanceof RuntimeException) {
            throw $e;
        }
        throw new RuntimeException('No se pudo recibir la transferencia.');
    }

    return true;
}

/**
 * Anula una transferencia SOLICITADA o APROBADA sin revertir stock.
 */
function transferencias_anular(mysqli $db, int $bssId, int $id, int $usuarioId): bool
{
    $db->begin_transaction();
    try {
        $fila = _transferencias_bloquear($db, $bssId, $id);
        $estado = (string) $fila['estado'];

        if ($estado === 'RECIBIDA') {
            throw new RuntimeException('Una transferencia recibida no se puede anular.');
        }
        if ($estado === 'ANULADA') {
            throw new RuntimeException('La transferencia ya está anulada.');
        }
        if ($estado !== 'SOLICITADA' && $estado !== 'APROBADA') {
            throw new RuntimeException('La transferencia no se puede anular en estado ' . $estado . '.');
        }

        $stmt = $db->prepare(
            'UPDATE `transferencias_stock`
             SET `estado` = "ANULADA"
             WHERE `id` = ? AND `bss_id` = ? AND `estado` IN ("SOLICITADA", "APROBADA")'
        );
        $stmt->bind_param('ii', $id, $bssId);
        $stmt->execute();
        $stmt->close();

        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        if ($e instanceof RuntimeException) {
            throw $e;
        }
        throw new RuntimeException('No se pudo anular la transferencia.');
    }

    return true;
}

/* ============================================================================
 * Utilidades internas
 * ==========================================================================*/

/**
 * Bloquea la cabecera para una mutación de estado y la devuelve.
 *
 * @return array<string, mixed>
 */
function _transferencias_bloquear(mysqli $db, int $bssId, int $id): array
{
    if ($bssId <= 0 || $id <= 0) {
        throw new RuntimeException('La transferencia no existe en este negocio.');
    }

    $stmt = $db->prepare(
        'SELECT `id`, `estado`
         FROM `transferencias_stock`
         WHERE `id` = ? AND `bss_id` = ?
         LIMIT 1
         FOR UPDATE'
    );
    $stmt->bind_param('ii', $id, $bssId);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($fila === null) {
        throw new RuntimeException('La transferencia no existe en este negocio.');
    }

    return $fila;
}

/**
 * Comprueba que una sucursal pertenezca al negocio.
 */
function _transferencias_exigir_sucursal(mysqli $db, int $bssId, int $sucursalId, string $rol): void
{
    $stmt = $db->prepare(
        'SELECT `id` FROM `sucursales` WHERE `id` = ? AND `bss_id` = ? LIMIT 1'
    );
    $stmt->bind_param('ii', $sucursalId, $bssId);
    $stmt->execute();
    $existe = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($existe === null) {
        throw new RuntimeException('La sucursal de ' . $rol . ' no pertenece a este negocio.');
    }
}

/**
 * Normaliza, fusiona y valida los ítems de una transferencia.
 *
 * @param array<int, mixed> $items
 * @return array<int, array{producto_id: int, variacion_id: int, cantidad: float}>
 */
function _transferencias_normalizar_items(mysqli $db, int $bssId, array $items): array
{
    if ($items === []) {
        throw new RuntimeException('La transferencia debe tener al menos un ítem.');
    }

    $fusionados = [];
    foreach ($items as $item) {
        if (!is_array($item)) {
            throw new RuntimeException('Cada ítem de la transferencia debe ser un arreglo.');
        }

        $productoId = (int) ($item['producto_id'] ?? 0);
        $variacionId = (int) ($item['variacion_id'] ?? 0);
        $cantidad = kardex_numero($item['cantidad'] ?? null);

        if ($productoId <= 0) {
            throw new RuntimeException('Cada ítem debe indicar un producto válido.');
        }
        if ($variacionId < 0) {
            throw new RuntimeException('La variación del ítem no es válida.');
        }
        if ($cantidad === null || $cantidad <= 0) {
            throw new RuntimeException('La cantidad de cada ítem debe ser mayor que cero.');
        }

        $cantidad = round($cantidad, 4);
        if ($cantidad <= 0) {
            throw new RuntimeException('La cantidad de cada ítem debe ser mayor que cero.');
        }

        $clave = $productoId . ':' . $variacionId;
        if (isset($fusionados[$clave])) {
            $fusionados[$clave]['cantidad'] = round($fusionados[$clave]['cantidad'] + $cantidad, 4);
        } else {
            $fusionados[$clave] = [
                'producto_id' => $productoId,
                'variacion_id' => $variacionId,
                'cantidad' => $cantidad,
            ];
        }
    }

    foreach ($fusionados as $item) {
        $productoId = (int) $item['producto_id'];
        $variacionId = (int) $item['variacion_id'];

        $stmt = $db->prepare(
            'SELECT `id` FROM `productos` WHERE `id` = ? AND `bss_id` = ? LIMIT 1'
        );
        $stmt->bind_param('ii', $productoId, $bssId);
        $stmt->execute();
        $producto = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($producto === null) {
            throw new RuntimeException('El producto #' . $productoId . ' no pertenece a este negocio.');
        }

        if ($variacionId > 0) {
            $stmt = $db->prepare(
                'SELECT `id`
                 FROM `producto_variaciones`
                 WHERE `id` = ? AND `producto_id` = ? AND `bss_id` = ?
                 LIMIT 1'
            );
            $stmt->bind_param('iii', $variacionId, $productoId, $bssId);
            $stmt->execute();
            $variacion = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($variacion === null) {
                throw new RuntimeException(
                    'La variación #' . $variacionId . ' no pertenece al producto indicado en este negocio.'
                );
            }
        }
    }

    return array_values($fusionados);
}

/**
 * Devuelve los ítems de una transferencia con datos del producto y la variante.
 *
 * @return array<int, array<string, mixed>>
 */
function _transferencias_items(mysqli $db, int $bssId, int $id): array
{
    $stmt = $db->prepare(
        'SELECT i.`id`, i.`producto_id`, i.`variacion_id`, i.`cantidad`,
                p.`nombre` AS `producto_nombre`,
                v.`talla`, v.`color`
         FROM `transferencia_items` i
         LEFT JOIN `productos` p
                ON p.`id` = i.`producto_id` AND p.`bss_id` = ?
         LEFT JOIN `producto_variaciones` v
                ON v.`id` = i.`variacion_id` AND v.`bss_id` = ?
         WHERE i.`transferencia_id` = ?
         ORDER BY i.`id` ASC'
    );
    $stmt->bind_param('iii', $bssId, $bssId, $id);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($filas as $indice => $fila) {
        $filas[$indice]['id'] = (int) $fila['id'];
        $filas[$indice]['producto_id'] = (int) $fila['producto_id'];
        $filas[$indice]['variacion_id'] = (int) $fila['variacion_id'];
        $filas[$indice]['cantidad'] = (float) $fila['cantidad'];
    }

    return $filas;
}

/**
 * Normaliza la cabecera devuelta por transferencias_obtener.
 *
 * @param array<string, mixed> $fila
 * @return array<string, mixed>
 */
function _transferencias_normalizar_cabecera(array $fila): array
{
    $fila['id'] = (int) $fila['id'];
    $fila['bss_id'] = (int) $fila['bss_id'];
    $fila['origen_sucursal_id'] = (int) $fila['origen_sucursal_id'];
    $fila['destino_sucursal_id'] = (int) $fila['destino_sucursal_id'];

    foreach (['solicitado_por', 'aprobado_por', 'recibido_por'] as $campo) {
        $fila[$campo] = isset($fila[$campo]) && $fila[$campo] !== null ? (int) $fila[$campo] : null;
    }

    return $fila;
}

/**
 * Normaliza una fila del listado.
 *
 * @param array<string, mixed> $fila
 * @return array<string, mixed>
 */
function _transferencias_normalizar_listado(array $fila): array
{
    $fila = _transferencias_normalizar_cabecera($fila);
    $fila['item_count'] = (int) $fila['item_count'];
    $fila['total_unidades'] = round((float) $fila['total_unidades'], 4);

    return $fila;
}
