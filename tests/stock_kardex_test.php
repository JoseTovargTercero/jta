<?php
/**
 * Pruebas del núcleo de kardex (configurar/stock_kardex.php).
 */

require_once JTA_ROOT . '/configurar/stock_kardex.php';

/**
 * Prepara negocio, sucursal y producto con stock inicial.
 *
 * @return array{0: mysqli, 1: int, 2: int, 3: int}
 */
function kardex_prueba_preparar(float $stockInicial = 10.0): array
{
    test_reset('negocio', 'sucursales', 'productos', 'stock', 'producto_variaciones', 'variacion_stock', 'stock_movimientos', 'stock_alertas');

    $db = test_db();
    $bss = test_seed_negocio(1);
    $sucursal = test_seed_sucursal($bss, 'Centro');

    $nombre = 'Producto kardex';
    $codigo = 'KX-' . random_int(1000, 9999);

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

function kardex_prueba_variante(mysqli $db, int $bss, int $producto, string $talla = 'M', string $color = 'Rojo'): int
{
    $codigo = 'VAR-' . random_int(1000, 9999);
    $stmt = $db->prepare(
        'INSERT INTO `producto_variaciones` (`producto_id`, `bss_id`, `talla`, `color`, `codigo_barras`)
         VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('iisss', $producto, $bss, $talla, $color, $codigo);
    $stmt->execute();
    $id = (int) $db->insert_id;
    $stmt->close();

    return $id;
}

test('kardex: expone los nueve tipos de movimiento', function (): void {
    $tipos = kardex_tipos();
    assert_count(9, $tipos);
    foreach (['ENTRADA', 'SALIDA', 'AJUSTE', 'VENTA', 'DEVOLUCION', 'TRANSFERENCIA'] as $tipo) {
        assert_true(in_array($tipo, $tipos, true), 'falta el tipo ' . $tipo);
    }
});

test('kardex: registra un movimiento y lo suma', function (): void {
    [$db, $bss, $sucursal, $producto] = kardex_prueba_preparar(10);

    $id = kardex_registrar($db, [
        'bss_id' => $bss,
        'sucursal_id' => $sucursal,
        'producto_id' => $producto,
        'tipo' => 'ENTRADA',
        'cantidad' => 10,
        'stock_anterior' => 10,
        'stock_nuevo' => 20,
        'referencia_tipo' => 'prueba',
        'referencia_id' => 7,
        'notas' => 'carga inicial',
    ]);

    assert_true($id > 0);
    assert_same(10.0, kardex_suma_producto($db, $bss, $producto, $sucursal));

    $stmt = $db->prepare(
        'SELECT notas, referencia_tipo, referencia_id, tipo, cantidad
         FROM stock_movimientos WHERE id = ?'
    );
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    assert_same('carga inicial', $fila['notas'], 'las notas deben guardarse como texto');
    assert_same('prueba', $fila['referencia_tipo']);
    assert_same(7, (int) $fila['referencia_id']);
    assert_same('ENTRADA', $fila['tipo']);
    assert_same(10.0, (float) $fila['cantidad']);
});

test('kardex: mover producto actualiza stock y kardex', function (): void {
    [$db, $bss, $sucursal, $producto] = kardex_prueba_preparar(10);

    $resultado = kardex_mover_producto($db, $bss, $sucursal, $producto, 5, 'ENTRADA', ['notas' => 'compra']);

    assert_same(10.0, $resultado['anterior']);
    assert_same(15.0, $resultado['nuevo']);
    assert_true($resultado['movimiento_id'] > 0);
    assert_same(15.0, kardex_saldo_producto($db, $bss, $producto, $sucursal));
    assert_same(5.0, kardex_suma_producto($db, $bss, $producto, $sucursal));
});

test('kardex: una salida mayor al stock se limita a cero', function (): void {
    [$db, $bss, $sucursal, $producto] = kardex_prueba_preparar(10);

    $resultado = kardex_mover_producto($db, $bss, $sucursal, $producto, -25, 'VENTA');

    assert_same(0.0, $resultado['nuevo']);
    assert_same(0.0, kardex_saldo_producto($db, $bss, $producto, $sucursal));
    assert_same(-10.0, kardex_suma_producto($db, $bss, $producto, $sucursal));
});

test('kardex: se puede permitir stock negativo con la opción', function (): void {
    [$db, $bss, $sucursal, $producto] = kardex_prueba_preparar(10);

    $resultado = kardex_mover_producto($db, $bss, $sucursal, $producto, -25, 'VENTA', [
        'permitir_negativo' => true,
    ]);

    assert_same(-15.0, $resultado['nuevo']);
    assert_same(-15.0, kardex_saldo_producto($db, $bss, $producto, $sucursal));
});

test('kardex: un delta cero no genera movimiento', function (): void {
    [$db, $bss, $sucursal, $producto] = kardex_prueba_preparar(10);

    $resultado = kardex_mover_producto($db, $bss, $sucursal, $producto, 0, 'AJUSTE');

    assert_same(0, $resultado['movimiento_id']);
    assert_same(0.0, kardex_suma_producto($db, $bss, $producto, $sucursal));
});

test('kardex: mover variante crea su fila de stock y registra producto', function (): void {
    [$db, $bss, $sucursal, $producto] = kardex_prueba_preparar(10);
    $variacion = kardex_prueba_variante($db, $bss, $producto);

    $resultado = kardex_mover_variante($db, $bss, $sucursal, $variacion, 3, 'ENTRADA');

    assert_same(0.0, $resultado['anterior']);
    assert_same(3.0, $resultado['nuevo']);
    assert_same($producto, $resultado['producto_id']);
    assert_same(3.0, kardex_saldo_variante($db, $bss, $variacion, $sucursal));

    $stmt = $db->prepare('SELECT producto_id, variacion_id, cantidad FROM stock_movimientos WHERE id = ?');
    $id = $resultado['movimiento_id'];
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    assert_same($producto, (int) $fila['producto_id']);
    assert_same($variacion, (int) $fila['variacion_id']);
    assert_same(3.0, (float) $fila['cantidad']);
});

test('kardex: la variante tampoco baja de cero por defecto', function (): void {
    [$db, $bss, $sucursal, $producto] = kardex_prueba_preparar(10);
    $variacion = kardex_prueba_variante($db, $bss, $producto);

    kardex_mover_variante($db, $bss, $sucursal, $variacion, 2, 'ENTRADA');
    $resultado = kardex_mover_variante($db, $bss, $sucursal, $variacion, -9, 'VENTA');

    assert_same(0.0, $resultado['nuevo']);
    assert_same(0.0, kardex_saldo_variante($db, $bss, $variacion, $sucursal));
});

test('kardex: mover un producto sin stock en la sucursal falla y no deja rastro', function (): void {
    [$db, $bss, $sucursal, $producto] = kardex_prueba_preparar(10);

    assert_throws(
        fn() => kardex_mover_producto($db, $bss, $sucursal + 999, $producto, 1, 'AJUSTE'),
        RuntimeException::class
    );
    assert_same(0.0, kardex_suma_producto($db, $bss, $producto, $sucursal));
});

test('kardex: rechaza bss o tipo inválidos', function (): void {
    [$db, $bss, $sucursal, $producto] = kardex_prueba_preparar(10);

    assert_throws(fn() => kardex_registrar($db, [
        'bss_id' => $bss,
        'sucursal_id' => $sucursal,
        'producto_id' => $producto,
        'tipo' => 'INVENTADO',
        'cantidad' => 1,
    ]), RuntimeException::class);

    assert_throws(fn() => kardex_registrar($db, [
        'bss_id' => 0,
        'sucursal_id' => $sucursal,
        'producto_id' => $producto,
        'tipo' => 'ENTRADA',
        'cantidad' => 1,
    ]), RuntimeException::class);
});

test('kardex: el cuadre refleja la diferencia con el saldo inicial', function (): void {
    [$db, $bss, $sucursal, $producto] = kardex_prueba_preparar(10);

    $cuadre = kardex_cuadre_producto($db, $bss, $producto, $sucursal);
    assert_same(10.0, $cuadre['stock']);
    assert_same(0.0, $cuadre['movimientos']);
    assert_same(10.0, $cuadre['diferencia']);

    kardex_registrar($db, [
        'bss_id' => $bss,
        'sucursal_id' => $sucursal,
        'producto_id' => $producto,
        'tipo' => 'ENTRADA',
        'cantidad' => 10,
        'stock_anterior' => 0,
        'stock_nuevo' => 10,
    ]);

    $cuadre = kardex_cuadre_producto($db, $bss, $producto, $sucursal);
    assert_same(0.0, $cuadre['diferencia']);
});

test('kardex: aísla los movimientos por negocio', function (): void {
    [$db, $bss, $sucursal, $producto] = kardex_prueba_preparar(10);
    test_seed_negocio(2);

    assert_throws(
        fn() => kardex_mover_producto($db, 2, $sucursal, $producto, 1, 'AJUSTE'),
        RuntimeException::class
    );
});
