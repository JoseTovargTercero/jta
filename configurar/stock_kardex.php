<?php
/**
 * Núcleo del kardex de inventario.
 *
 * Convenciones:
 *   - `cantidad` se guarda CON SIGNO: negativa para salidas, positiva para entradas.
 *     Así SUM(cantidad) reconstruye el saldo de los movimientos registrados.
 *   - `stock_anterior` y `stock_nuevo` reflejan el saldo real después del ajuste.
 *   - Un movimiento de producto y uno de variante son espacios distintos:
 *     el producto usa `stock.stock` y la variante usa `variacion_stock.stock`.
 *   - Por defecto el stock no baja de cero; se puede permitir con la opción
 *     `permitir_negativo`.
 *   - Los movimientos de variante llevan también `producto_id` para reportes.
 *
 * Este archivo no inicia sesión ni emite salida. Todas las funciones reciben
 * la conexión y filtran por bss_id.
 */

/**
 * Tipos de movimiento válidos.
 *
 * @return array<int, string>
 */
function kardex_tipos(): array
{
    return [
        'ENTRADA',
        'SALIDA',
        'AJUSTE',
        'RESERVA',
        'LIBERACION',
        'VENTA',
        'DEVOLUCION',
        'TRANSFERENCIA',
        'MERMA',
    ];
}

/**
 * Inserta un movimiento en el kardex.
 *
 * Campos obligatorios: bss_id, sucursal_id, tipo, cantidad.
 * Al menos uno de producto_id o variacion_id.
 *
 * @param array<string, mixed> $mov
 */
function kardex_registrar(mysqli $db, array $mov): int
{
    $bssId = (int) ($mov['bss_id'] ?? 0);
    $sucursalId = (int) ($mov['sucursal_id'] ?? 0);
    $tipo = strtoupper(trim((string) ($mov['tipo'] ?? '')));
    $productoId = (int) ($mov['producto_id'] ?? 0);
    $variacionId = (int) ($mov['variacion_id'] ?? 0);

    if ($bssId <= 0 || $sucursalId <= 0) {
        throw new RuntimeException('El negocio y la sucursal del movimiento son obligatorios.');
    }
    if (!in_array($tipo, kardex_tipos(), true)) {
        throw new RuntimeException('Tipo de movimiento de stock no válido.');
    }
    if ($productoId <= 0 && $variacionId <= 0) {
        throw new RuntimeException('El movimiento debe indicar un producto o una variación.');
    }

    $cantidad = kardex_numero($mov['cantidad'] ?? null);
    if ($cantidad === null || abs($cantidad) < 0.00005) {
        throw new RuntimeException('La cantidad del movimiento no puede ser cero.');
    }

    $anterior = array_key_exists('stock_anterior', $mov) ? kardex_numero($mov['stock_anterior']) : null;
    $nuevo = array_key_exists('stock_nuevo', $mov) ? kardex_numero($mov['stock_nuevo']) : null;

    $refTipo = kardex_texto($mov['referencia_tipo'] ?? null, 30);
    $refId = isset($mov['referencia_id']) && (int) $mov['referencia_id'] > 0 ? (int) $mov['referencia_id'] : null;
    $usuarioId = isset($mov['usuario_id']) && (int) $mov['usuario_id'] > 0 ? (int) $mov['usuario_id'] : null;
    $notas = kardex_texto($mov['notas'] ?? null, 255);

    $productoVal = $productoId > 0 ? $productoId : null;
    $variacionVal = $variacionId > 0 ? $variacionId : null;

    $stmt = $db->prepare(
        'INSERT INTO `stock_movimientos`
            (`bss_id`, `sucursal_id`, `producto_id`, `variacion_id`, `tipo`, `cantidad`,
             `stock_anterior`, `stock_nuevo`, `referencia_tipo`, `referencia_id`,
             `usuario_id`, `notas`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param(
        'iiiisdddsiis',
        $bssId,
        $sucursalId,
        $productoVal,
        $variacionVal,
        $tipo,
        $cantidad,
        $anterior,
        $nuevo,
        $refTipo,
        $refId,
        $usuarioId,
        $notas
    );
    $stmt->execute();
    $id = (int) $db->insert_id;
    $stmt->close();

    if ($id <= 0) {
        throw new RuntimeException('No se pudo registrar el movimiento de stock.');
    }

    return $id;
}

/**
 * Mueve el stock de un producto (producto sin variante) y registra el kardex.
 *
 * @param array<string, mixed> $opciones permitir_negativo, gestionar_transaccion,
 *                                       referencia_tipo, referencia_id, usuario_id, notas
 * @return array{anterior: float, nuevo: float, movimiento_id: int}
 */
function kardex_mover_producto(
    mysqli $db,
    int $bssId,
    int $sucursalId,
    int $productoId,
    float $delta,
    string $tipo,
    array $opciones = []
): array {
    if ($bssId <= 0 || $sucursalId <= 0 || $productoId <= 0) {
        throw new RuntimeException('Datos incompletos para mover el stock del producto.');
    }
    if (abs($delta) < 0.00005) {
        $saldo = kardex_saldo_producto($db, $bssId, $productoId, $sucursalId);

        return ['anterior' => $saldo, 'nuevo' => $saldo, 'movimiento_id' => 0];
    }

    $gestionar = !array_key_exists('gestionar_transaccion', $opciones) || (bool) $opciones['gestionar_transaccion'];
    if ($gestionar) {
        $db->begin_transaction();
    }

    try {
        $stmt = $db->prepare(
            "SELECT `id`, CAST(COALESCE(NULLIF(`stock`, ''), '0') AS DECIMAL(15,4)) AS `stock`
             FROM `stock`
             WHERE `id_producto` = ? AND `id_sucursal` = ? AND `bss_id` = ?
             ORDER BY `id` ASC
             LIMIT 1
             FOR UPDATE"
        );
        $stmt->bind_param('iii', $productoId, $sucursalId, $bssId);
        $stmt->execute();
        $fila = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($fila === null) {
            throw new RuntimeException('No hay registro de stock para el producto en esa sucursal.');
        }

        $anterior = (float) $fila['stock'];
        $nuevo = $anterior + $delta;

        if ($nuevo < 0 && empty($opciones['permitir_negativo'])) {
            $nuevo = 0.0;
        }

        $aplicado = $nuevo - $anterior;

        $stmt = $db->prepare(
            'UPDATE `stock` SET `stock` = ? WHERE `id` = ? AND `bss_id` = ?'
        );
        $stockId = (int) $fila['id'];
        $stmt->bind_param('dii', $nuevo, $stockId, $bssId);
        $stmt->execute();
        $stmt->close();

        $movimientoId = kardex_registrar($db, [
            'bss_id' => $bssId,
            'sucursal_id' => $sucursalId,
            'producto_id' => $productoId,
            'tipo' => $tipo,
            'cantidad' => $aplicado,
            'stock_anterior' => $anterior,
            'stock_nuevo' => $nuevo,
            'referencia_tipo' => $opciones['referencia_tipo'] ?? null,
            'referencia_id' => $opciones['referencia_id'] ?? null,
            'usuario_id' => $opciones['usuario_id'] ?? null,
            'notas' => $opciones['notas'] ?? null,
        ]);

        if ($gestionar) {
            $db->commit();
        }
    } catch (Throwable $e) {
        if ($gestionar) {
            $db->rollback();
        }
        throw $e;
    }

    return ['anterior' => $anterior, 'nuevo' => $nuevo, 'movimiento_id' => $movimientoId];
}

/**
 * Mueve el stock de una variante y registra el kardex.
 *
 * @param array<string, mixed> $opciones mismas opciones que kardex_mover_producto
 * @return array{anterior: float, nuevo: float, movimiento_id: int, producto_id: int}
 */
function kardex_mover_variante(
    mysqli $db,
    int $bssId,
    int $sucursalId,
    int $variacionId,
    float $delta,
    string $tipo,
    array $opciones = []
): array {
    if ($bssId <= 0 || $sucursalId <= 0 || $variacionId <= 0) {
        throw new RuntimeException('Datos incompletos para mover el stock de la variación.');
    }

    $stmt = $db->prepare(
        'SELECT `producto_id` FROM `producto_variaciones` WHERE `id` = ? AND `bss_id` = ? LIMIT 1'
    );
    $stmt->bind_param('ii', $variacionId, $bssId);
    $stmt->execute();
    $variacion = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($variacion === null) {
        throw new RuntimeException('La variación no pertenece a este negocio.');
    }
    $productoId = (int) $variacion['producto_id'];

    if (abs($delta) < 0.00005) {
        $saldo = kardex_saldo_variante($db, $bssId, $variacionId, $sucursalId);

        return ['anterior' => $saldo, 'nuevo' => $saldo, 'movimiento_id' => 0, 'producto_id' => $productoId];
    }

    $gestionar = !array_key_exists('gestionar_transaccion', $opciones) || (bool) $opciones['gestionar_transaccion'];
    if ($gestionar) {
        $db->begin_transaction();
    }

    try {
        // Garantiza que exista la fila de stock de la variante antes de bloquearla.
        $stmt = $db->prepare(
            'INSERT INTO `variacion_stock` (`variacion_id`, `sucursal_id`, `bss_id`, `stock`)
             VALUES (?, ?, ?, 0)
             ON DUPLICATE KEY UPDATE `variacion_id` = `variacion_id`'
        );
        $stmt->bind_param('iii', $variacionId, $sucursalId, $bssId);
        $stmt->execute();
        $stmt->close();

        $stmt = $db->prepare(
            'SELECT `id`, `stock` FROM `variacion_stock`
             WHERE `variacion_id` = ? AND `sucursal_id` = ? AND `bss_id` = ?
             LIMIT 1
             FOR UPDATE'
        );
        $stmt->bind_param('iii', $variacionId, $sucursalId, $bssId);
        $stmt->execute();
        $fila = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($fila === null) {
            throw new RuntimeException('No se pudo bloquear el stock de la variación.');
        }

        $anterior = (float) $fila['stock'];
        $nuevo = $anterior + $delta;

        if ($nuevo < 0 && empty($opciones['permitir_negativo'])) {
            $nuevo = 0.0;
        }

        $aplicado = $nuevo - $anterior;

        $stmt = $db->prepare(
            'UPDATE `variacion_stock` SET `stock` = ? WHERE `id` = ? AND `bss_id` = ?'
        );
        $filaId = (int) $fila['id'];
        $stmt->bind_param('dii', $nuevo, $filaId, $bssId);
        $stmt->execute();
        $stmt->close();

        $movimientoId = kardex_registrar($db, [
            'bss_id' => $bssId,
            'sucursal_id' => $sucursalId,
            'producto_id' => $productoId,
            'variacion_id' => $variacionId,
            'tipo' => $tipo,
            'cantidad' => $aplicado,
            'stock_anterior' => $anterior,
            'stock_nuevo' => $nuevo,
            'referencia_tipo' => $opciones['referencia_tipo'] ?? null,
            'referencia_id' => $opciones['referencia_id'] ?? null,
            'usuario_id' => $opciones['usuario_id'] ?? null,
            'notas' => $opciones['notas'] ?? null,
        ]);

        if ($gestionar) {
            $db->commit();
        }
    } catch (Throwable $e) {
        if ($gestionar) {
            $db->rollback();
        }
        throw $e;
    }

    return [
        'anterior' => $anterior,
        'nuevo' => $nuevo,
        'movimiento_id' => $movimientoId,
        'producto_id' => $productoId,
    ];
}

/**
 * Saldo actual de un producto en una sucursal.
 */
function kardex_saldo_producto(mysqli $db, int $bssId, int $productoId, int $sucursalId): float
{
    $stmt = $db->prepare(
        "SELECT CAST(COALESCE(NULLIF(`stock`, ''), '0') AS DECIMAL(15,4)) AS `stock`
         FROM `stock`
         WHERE `id_producto` = ? AND `id_sucursal` = ? AND `bss_id` = ?
         ORDER BY `id` ASC
         LIMIT 1"
    );
    $stmt->bind_param('iii', $productoId, $sucursalId, $bssId);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $fila === null ? 0.0 : (float) $fila['stock'];
}

/**
 * Saldo actual de una variante en una sucursal.
 */
function kardex_saldo_variante(mysqli $db, int $bssId, int $variacionId, int $sucursalId): float
{
    $stmt = $db->prepare(
        'SELECT `stock` FROM `variacion_stock`
         WHERE `variacion_id` = ? AND `sucursal_id` = ? AND `bss_id` = ?
         LIMIT 1'
    );
    $stmt->bind_param('iii', $variacionId, $sucursalId, $bssId);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $fila === null ? 0.0 : (float) $fila['stock'];
}

/**
 * Suma de movimientos registrados de un producto (sin contar variantes).
 */
function kardex_suma_producto(mysqli $db, int $bssId, int $productoId, int $sucursalId): float
{
    $stmt = $db->prepare(
        'SELECT COALESCE(SUM(`cantidad`), 0) AS `total`
         FROM `stock_movimientos`
         WHERE `bss_id` = ? AND `sucursal_id` = ? AND `producto_id` = ?
           AND (`variacion_id` IS NULL OR `variacion_id` = 0)'
    );
    $stmt->bind_param('iii', $bssId, $sucursalId, $productoId);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return (float) ($fila['total'] ?? 0);
}

/**
 * Compara el stock actual con la suma del kardex.
 *
 * @return array{stock: float, movimientos: float, diferencia: float}
 */
function kardex_cuadre_producto(mysqli $db, int $bssId, int $productoId, int $sucursalId): array
{
    $stock = kardex_saldo_producto($db, $bssId, $productoId, $sucursalId);
    $movimientos = kardex_suma_producto($db, $bssId, $productoId, $sucursalId);

    return [
        'stock' => $stock,
        'movimientos' => $movimientos,
        'diferencia' => round($stock - $movimientos, 4),
    ];
}

/**
 * Convierte un valor a número o null.
 */
function kardex_numero(mixed $valor): ?float
{
    if (is_int($valor) || is_float($valor)) {
        return (float) $valor;
    }
    if (is_string($valor)) {
        $valor = trim(str_replace(',', '.', $valor));
        if ($valor === '' || !is_numeric($valor)) {
            return null;
        }

        return (float) $valor;
    }

    return null;
}

/**
 * Recorta un texto opcional a la longitud de columna.
 */
function kardex_texto(mixed $valor, int $maximo): ?string
{
    if ($valor === null) {
        return null;
    }
    $texto = trim((string) $valor);
    if ($texto === '') {
        return null;
    }

    return mb_substr($texto, 0, $maximo);
}
