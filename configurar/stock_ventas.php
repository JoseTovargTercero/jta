<?php
/**
 * Registro de kardex para las ventas y devoluciones.
 *
 * Estas funciones NO modifican el stock ni abortan la operación: asumen que el
 * flujo de venta ya actualizó la fila de `stock` y solo dejan constancia en el
 * kardex. Cualquier error se registra en el log y se ignora, para que un fallo
 * de auditoría nunca tumbe una venta.
 *
 * Todas las funciones respetan la transacción abierta por el llamador: insertan
 * el movimiento dentro de ella, de modo que si la venta se revierte, el
 * movimiento también.
 */

require_once __DIR__ . '/stock_kardex.php';

/**
 * Registra un movimiento a partir del saldo anterior y el nuevo.
 *
 * @param array<string, mixed> $opciones variacion_id, referencia_tipo,
 *                                       referencia_id, usuario_id, notas
 */
function venta_kardex_registrar(
    $db,
    int $bssId,
    int $sucursalId,
    int $productoId,
    float $anterior,
    float $nuevo,
    string $tipo,
    array $opciones = []
): void {
    if (!($db instanceof mysqli)) {
        return;
    }

    $delta = $nuevo - $anterior;

    if (abs($delta) < 0.00005 || $bssId <= 0 || $sucursalId <= 0 || $productoId <= 0) {
        return;
    }

    try {
        kardex_registrar($db, [
            'bss_id' => $bssId,
            'sucursal_id' => $sucursalId,
            'producto_id' => $productoId,
            'variacion_id' => $opciones['variacion_id'] ?? 0,
            'tipo' => $tipo,
            'cantidad' => $delta,
            'stock_anterior' => $anterior,
            'stock_nuevo' => $nuevo,
            'referencia_tipo' => $opciones['referencia_tipo'] ?? null,
            'referencia_id' => $opciones['referencia_id'] ?? null,
            'usuario_id' => $opciones['usuario_id'] ?? ($_SESSION['id'] ?? null),
            'notas' => $opciones['notas'] ?? null,
        ]);
    } catch (Throwable $e) {
        error_log('[kardex venta] producto ' . $productoId . ': ' . $e->getMessage());
    }
}

/**
 * Registra un movimiento sobre una fila concreta de `stock` (por id).
 *
 * Se usa cuando la venta descuenta el stock base de una paca (al mayor) o
 * cuando solo se conoce el `stock.id`. El saldo actual se lee después del
 * UPDATE y el anterior se reconstruye con el delta aplicado.
 *
 * @param float $delta variación aplicada: negativa si se descontó, positiva si se devolvió
 * @param array<string, mixed> $opciones
 */
function venta_kardex_stock_id(
    $db,
    int $bssId,
    int $sucursalId,
    int $stockId,
    float $delta,
    string $tipo,
    array $opciones = []
): void {
    if (!($db instanceof mysqli)) {
        return;
    }

    if (abs($delta) < 0.00005 || $bssId <= 0 || $sucursalId <= 0 || $stockId <= 0) {
        return;
    }

    try {
        $stmt = $db->prepare(
            "SELECT `id_producto`, CAST(COALESCE(NULLIF(`stock`, ''), '0') AS DECIMAL(15,4)) AS `stock`
             FROM `stock`
             WHERE `id` = ? AND `bss_id` = ? AND `id_sucursal` = ?
             LIMIT 1"
        );
        $stmt->bind_param('iii', $stockId, $bssId, $sucursalId);
        $stmt->execute();
        $fila = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($fila === null) {
            return;
        }

        $actual = (float) $fila['stock'];
        venta_kardex_registrar(
            $db,
            $bssId,
            $sucursalId,
            (int) $fila['id_producto'],
            $actual - $delta,
            $actual,
            $tipo,
            $opciones
        );
    } catch (Throwable $e) {
        error_log('[kardex venta] stock ' . $stockId . ': ' . $e->getMessage());
    }
}

/**
 * Registra un movimiento por producto y sucursal resolviendo la fila de stock.
 *
 * @param float $delta variación aplicada
 * @param array<string, mixed> $opciones
 */
function venta_kardex_delta(
    $db,
    int $bssId,
    int $sucursalId,
    int $productoId,
    float $delta,
    string $tipo,
    array $opciones = []
): void {
    if (!($db instanceof mysqli)) {
        return;
    }

    if (abs($delta) < 0.00005 || $bssId <= 0 || $sucursalId <= 0 || $productoId <= 0) {
        return;
    }

    try {
        $stmt = $db->prepare(
            "SELECT `id`, CAST(COALESCE(NULLIF(`stock`, ''), '0') AS DECIMAL(15,4)) AS `stock`
             FROM `stock`
             WHERE `id_producto` = ? AND `id_sucursal` = ? AND `bss_id` = ?
             ORDER BY `id` ASC
             LIMIT 1"
        );
        $stmt->bind_param('iii', $productoId, $sucursalId, $bssId);
        $stmt->execute();
        $fila = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($fila === null) {
            return;
        }

        $actual = (float) $fila['stock'];
        venta_kardex_registrar(
            $db,
            $bssId,
            $sucursalId,
            $productoId,
            $actual - $delta,
            $actual,
            $tipo,
            $opciones
        );
    } catch (Throwable $e) {
        error_log('[kardex venta] producto ' . $productoId . ': ' . $e->getMessage());
    }
}
