<?php
/**
 * Pruebas del registro no bloqueante de ventas y de su integración con los
 * helpers de stock del carrito (iseller_store/core/combos.php).
 */

require_once JTA_ROOT . '/configurar/stock_ventas.php';
require_once JTA_ROOT . '/iseller_store/core/combos.php';

/**
 * @return array{0: mysqli, 1: int, 2: int, 3: int}
 */
function ventas_prueba_preparar(float $stockInicial = 10.0): array
{
    test_reset('negocio', 'sucursales', 'productos', 'stock', 'producto_variaciones', 'variacion_stock', 'stock_movimientos', 'combo_items');

    $db = test_db();
    $bss = test_seed_negocio(1);
    $sucursal = test_seed_sucursal($bss, 'Centro');

    $nombre = 'Producto venta';
    $codigo = 'VT-' . random_int(1000, 9999);
    $stmt = $db->prepare('INSERT INTO `productos` (`nombre`, `codigo`, `bss_id`) VALUES (?, ?, ?)');
    $stmt->bind_param('ssi', $nombre, $codigo, $bss);
    $stmt->execute();
    $producto = (int) $db->insert_id;
    $stmt->close();

    $stock = (string) $stockInicial;
    $stmt = $db->prepare(
        'INSERT INTO `stock` (`id_producto`, `id_sucursal`, `bss_id`, `stock`, `visible_venta`)
         VALUES (?, ?, ?, ?, 1)'
    );
    $stmt->bind_param('iiis', $producto, $sucursal, $bss, $stock);
    $stmt->execute();
    $stmt->close();

    return [$db, $bss, $sucursal, $producto];
}

function ventas_prueba_movimientos(mysqli $db, int $bss, int $producto): array
{
    $stmt = $db->prepare(
        'SELECT tipo, cantidad, stock_anterior, stock_nuevo, referencia_tipo, referencia_id, notas
         FROM stock_movimientos
         WHERE bss_id = ? AND producto_id = ?
         ORDER BY id ASC'
    );
    $stmt->bind_param('ii', $bss, $producto);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $filas;
}

test('ventas: registra una salida con saldos anterior y nuevo', function (): void {
    [$db, $bss, $sucursal, $producto] = ventas_prueba_preparar(10);

    venta_kardex_registrar($db, $bss, $sucursal, $producto, 10, 7, 'VENTA', [
        'referencia_tipo' => 'orden',
        'referencia_id' => 55,
        'notas' => 'Venta POS',
    ]);

    $movimientos = ventas_prueba_movimientos($db, $bss, $producto);
    assert_count(1, $movimientos);
    assert_same('VENTA', $movimientos[0]['tipo']);
    assert_same(-3.0, (float) $movimientos[0]['cantidad']);
    assert_same(10.0, (float) $movimientos[0]['stock_anterior']);
    assert_same(7.0, (float) $movimientos[0]['stock_nuevo']);
    assert_same('orden', $movimientos[0]['referencia_tipo']);
    assert_same(55, (int) $movimientos[0]['referencia_id']);
    assert_same('Venta POS', $movimientos[0]['notas']);
});

test('ventas: un delta cero no registra nada', function (): void {
    [$db, $bss, $sucursal, $producto] = ventas_prueba_preparar(10);

    venta_kardex_registrar($db, $bss, $sucursal, $producto, 10, 10, 'VENTA');

    assert_count(0, ventas_prueba_movimientos($db, $bss, $producto));
});

test('ventas: por id de stock resuelve el producto y reconstruye el saldo', function (): void {
    [$db, $bss, $sucursal, $producto] = ventas_prueba_preparar(10);

    $stmt = $db->prepare('SELECT id FROM stock WHERE id_producto = ? AND bss_id = ? LIMIT 1');
    $stmt->bind_param('ii', $producto, $bss);
    $stmt->execute();
    $stockId = (int) $stmt->get_result()->fetch_assoc()['id'];
    $stmt->close();

    // Simula que la venta ya descontó 4: la fila queda en 6.
    $db->query('UPDATE stock SET stock = 6 WHERE id = ' . $stockId);

    venta_kardex_stock_id($db, $bss, $sucursal, $stockId, -4, 'VENTA');

    $movimientos = ventas_prueba_movimientos($db, $bss, $producto);
    assert_count(1, $movimientos);
    assert_same(-4.0, (float) $movimientos[0]['cantidad']);
    assert_same(10.0, (float) $movimientos[0]['stock_anterior']);
    assert_same(6.0, (float) $movimientos[0]['stock_nuevo']);
});

test('ventas: por producto reconstruye el saldo tras una devolución', function (): void {
    [$db, $bss, $sucursal, $producto] = ventas_prueba_preparar(10);

    $db->query('UPDATE stock SET stock = 12 WHERE id_producto = ' . (int) $producto);

    venta_kardex_delta($db, $bss, $sucursal, $producto, 2, 'DEVOLUCION', [
        'referencia_tipo' => 'orden',
        'referencia_id' => 9,
    ]);

    $movimientos = ventas_prueba_movimientos($db, $bss, $producto);
    assert_count(1, $movimientos);
    assert_same('DEVOLUCION', $movimientos[0]['tipo']);
    assert_same(2.0, (float) $movimientos[0]['cantidad']);
    assert_same(10.0, (float) $movimientos[0]['stock_anterior']);
    assert_same(12.0, (float) $movimientos[0]['stock_nuevo']);
});

test('ventas: no lanza si el producto o la fila no existen', function (): void {
    [$db, $bss, $sucursal, $producto] = ventas_prueba_preparar(10);

    venta_kardex_stock_id($db, $bss, $sucursal, 999999, -1, 'VENTA');
    venta_kardex_delta($db, $bss, $sucursal, 999999, -1, 'VENTA');

    assert_count(0, ventas_prueba_movimientos($db, $bss, $producto));
});

test('ventas: no cruza negocios ni lanza', function (): void {
    [$db, $bss, $sucursal, $producto] = ventas_prueba_preparar(10);
    test_seed_negocio(2);

    venta_kardex_delta($db, 2, $sucursal, $producto, -1, 'VENTA');
    venta_kardex_registrar($db, 2, $sucursal, $producto, 10, 9, 'VENTA');

    assert_count(0, ventas_prueba_movimientos($db, 1, $producto));
});

test('ventas: guarda referencia de variante cuando se indica', function (): void {
    [$db, $bss, $sucursal, $producto] = ventas_prueba_preparar(10);

    $stmt = $db->prepare(
        'INSERT INTO producto_variaciones (producto_id, bss_id, talla, color, codigo_barras)
         VALUES (?, ?, "M", "Negro", ?)'
    );
    $codigo = 'VAR-VT-' . random_int(1000, 9999);
    $stmt->bind_param('iis', $producto, $bss, $codigo);
    $stmt->execute();
    $variacion = (int) $db->insert_id;
    $stmt->close();

    venta_kardex_registrar($db, $bss, $sucursal, $producto, 5, 3, 'VENTA', [
        'variacion_id' => $variacion,
    ]);

    $stmt = $db->prepare('SELECT variacion_id, cantidad FROM stock_movimientos WHERE producto_id = ? AND bss_id = ? LIMIT 1');
    $stmt->bind_param('ii', $producto, $bss);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    assert_same($variacion, (int) $fila['variacion_id']);
    assert_same(-2.0, (float) $fila['cantidad']);
});

test('ventas: integración con producto_stock_descontar y devolver', function (): void {
    [$db, $bss, $sucursal, $producto] = ventas_prueba_preparar(10);

    assert_true(producto_stock_descontar($db, $producto, $sucursal, $bss, 3));
    assert_same(7.0, kardex_saldo_producto($db, $bss, $producto, $sucursal));

    assert_true(producto_stock_devolver($db, $producto, $sucursal, $bss, 2));
    assert_same(9.0, kardex_saldo_producto($db, $bss, $producto, $sucursal));

    $movimientos = ventas_prueba_movimientos($db, $bss, $producto);
    assert_count(2, $movimientos);
    assert_same('VENTA', $movimientos[0]['tipo']);
    assert_same(-3.0, (float) $movimientos[0]['cantidad']);
    assert_same('DEVOLUCION', $movimientos[1]['tipo']);
    assert_same(2.0, (float) $movimientos[1]['cantidad']);
});

test('ventas: un fallo del kardex no impide descontar stock', function (): void {
    [$db, $bss, $sucursal, $producto] = ventas_prueba_preparar(10);

    // Redirigimos el log para no ensuciar la salida de la suite.
    $log = tempnam(sys_get_temp_dir(), 'jta_kardex_');
    $logAnterior = ini_set('error_log', $log);

    // Forzamos un tipo inválido para comprobar que el wrapper lo absorbe.
    venta_kardex_registrar($db, $bss, $sucursal, $producto, 10, 0, 'TIPO_INVALIDO');

    if ($logAnterior !== false) {
        ini_set('error_log', $logAnterior);
    }
    if (is_string($log) && is_file($log)) {
        @unlink($log);
    }

    assert_count(0, ventas_prueba_movimientos($db, $bss, $producto));
    assert_true(producto_stock_descontar($db, $producto, $sucursal, $bss, 1));
    assert_same(9.0, kardex_saldo_producto($db, $bss, $producto, $sucursal));
});
