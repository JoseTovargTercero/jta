<?php
/**
 * Pruebas del repositorio de transferencias de stock
 * (configurar/transferencias_repo.php).
 */

require_once JTA_ROOT . '/configurar/transferencias_repo.php';

/**
 * Deja limpias todas las tablas que usa la prueba.
 */
function transferencias_prueba_reset(): void
{
    test_reset(
        'negocio',
        'sucursales',
        'productos',
        'stock',
        'producto_variaciones',
        'variacion_stock',
        'stock_movimientos',
        'transferencias_stock',
        'transferencia_items'
    );
}

/**
 * Prepara un negocio con dos sucursales.
 *
 * @return array{0: mysqli, 1: int, 2: int, 3: int}
 */
function transferencias_prueba_negocio(int $bssId = 1): array
{
    $db = test_db();
    test_seed_negocio($bssId);
    $origen = test_seed_sucursal($bssId, 'Origen ' . $bssId);
    $destino = test_seed_sucursal($bssId, 'Destino ' . $bssId);

    return [$db, $bssId, $origen, $destino];
}

/**
 * Crea un producto del negocio y devuelve su id.
 */
function transferencias_prueba_producto(
    mysqli $db,
    int $bssId,
    string $nombre = 'Producto de transferencia'
): int {
    $codigo = 'TR-' . random_int(100000, 999999);
    $stmt = $db->prepare(
        'INSERT INTO `productos` (`nombre`, `codigo`, `bss_id`) VALUES (?, ?, ?)'
    );
    $stmt->bind_param('ssi', $nombre, $codigo, $bssId);
    $stmt->execute();
    $id = (int) $db->insert_id;
    $stmt->close();

    return $id;
}

/**
 * Carga stock de un producto en una sucursal.
 */
function transferencias_prueba_stock(
    mysqli $db,
    int $bssId,
    int $productoId,
    int $sucursalId,
    float $cantidad
): void {
    $stock = (string) $cantidad;
    $stmt = $db->prepare(
        'INSERT INTO `stock` (`id_producto`, `id_sucursal`, `bss_id`, `stock`, `visible_venta`)
         VALUES (?, ?, ?, ?, 1)'
    );
    $stmt->bind_param('iiis', $productoId, $sucursalId, $bssId, $stock);
    $stmt->execute();
    $stmt->close();
}

/**
 * Crea una variante del producto y devuelve su id.
 */
function transferencias_prueba_variante(
    mysqli $db,
    int $bssId,
    int $productoId,
    string $talla = 'M',
    string $color = 'Rojo'
): int {
    $codigo = 'VAR-' . random_int(100000, 999999);
    $stmt = $db->prepare(
        'INSERT INTO `producto_variaciones`
            (`producto_id`, `bss_id`, `talla`, `color`, `codigo_barras`)
         VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('iisss', $productoId, $bssId, $talla, $color, $codigo);
    $stmt->execute();
    $id = (int) $db->insert_id;
    $stmt->close();

    return $id;
}

/**
 * Carga stock de una variante en una sucursal.
 */
function transferencias_prueba_variante_stock(
    mysqli $db,
    int $bssId,
    int $variacionId,
    int $sucursalId,
    float $cantidad
): void {
    $stmt = $db->prepare(
        'INSERT INTO `variacion_stock` (`variacion_id`, `sucursal_id`, `bss_id`, `stock`)
         VALUES (?, ?, ?, ?)'
    );
    $stmt->bind_param('iiid', $variacionId, $sucursalId, $bssId, $cantidad);
    $stmt->execute();
    $stmt->close();
}

/**
 * Cuenta las transferencias existentes.
 */
function transferencias_prueba_cabeceras(mysqli $db): int
{
    $fila = $db->query('SELECT COUNT(*) AS `total` FROM `transferencias_stock`')->fetch_assoc();

    return (int) ($fila['total'] ?? 0);
}

/**
 * Movimientos de kardex generados por una transferencia.
 *
 * @return array<int, array<string, mixed>>
 */
function transferencias_prueba_movimientos(mysqli $db, int $bssId, int $id): array
{
    $stmt = $db->prepare(
        'SELECT `sucursal_id`, `producto_id`, `variacion_id`, `tipo`, `cantidad`,
                `referencia_tipo`, `referencia_id`, `usuario_id`, `notas`
         FROM `stock_movimientos`
         WHERE `bss_id` = ? AND `referencia_tipo` = "transferencia" AND `referencia_id` = ?
         ORDER BY `id` ASC'
    );
    $stmt->bind_param('ii', $bssId, $id);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $filas;
}

test('transferencias: crea una solicitud con productos', function (): void {
    transferencias_prueba_reset();
    [$db, $bss, $origen, $destino] = transferencias_prueba_negocio();
    $producto = transferencias_prueba_producto($db, $bss, 'Camisa');

    $id = transferencias_crear(
        $db,
        $bss,
        $origen,
        $destino,
        [['producto_id' => $producto, 'variacion_id' => 0, 'cantidad' => 3]],
        7,
        'Reposición'
    );

    assert_true($id > 0);

    $transferencia = transferencias_obtener($db, $bss, $id);
    assert_not_null($transferencia);
    assert_same('SOLICITADA', $transferencia['estado']);
    assert_same($origen, $transferencia['origen_sucursal_id']);
    assert_same($destino, $transferencia['destino_sucursal_id']);
    assert_same(7, $transferencia['solicitado_por']);
    assert_same('Reposición', $transferencia['notas']);
    assert_count(1, $transferencia['items']);
    assert_same($producto, $transferencia['items'][0]['producto_id']);
    assert_same(3.0, $transferencia['items'][0]['cantidad']);
});

test('transferencias: crea una solicitud con variante', function (): void {
    transferencias_prueba_reset();
    [$db, $bss, $origen, $destino] = transferencias_prueba_negocio();
    $producto = transferencias_prueba_producto($db, $bss, 'Pantalón');
    $variante = transferencias_prueba_variante($db, $bss, $producto, 'L', 'Azul');

    $id = transferencias_crear(
        $db,
        $bss,
        $origen,
        $destino,
        [['producto_id' => $producto, 'variacion_id' => $variante, 'cantidad' => 2.5]]
    );

    $transferencia = transferencias_obtener($db, $bss, $id);
    assert_not_null($transferencia);
    assert_count(1, $transferencia['items']);
    assert_same($variante, $transferencia['items'][0]['variacion_id']);
    assert_same('Pantalón', $transferencia['items'][0]['producto_nombre']);
    assert_same('L', $transferencia['items'][0]['talla']);
    assert_same('Azul', $transferencia['items'][0]['color']);
    assert_same(2.5, $transferencia['items'][0]['cantidad']);
});

test('transferencias: fusiona ítems duplicados sumando cantidades', function (): void {
    transferencias_prueba_reset();
    [$db, $bss, $origen, $destino] = transferencias_prueba_negocio();
    $producto = transferencias_prueba_producto($db, $bss, 'Camisa');

    $id = transferencias_crear(
        $db,
        $bss,
        $origen,
        $destino,
        [
            ['producto_id' => $producto, 'variacion_id' => 0, 'cantidad' => 1.25],
            ['producto_id' => $producto, 'variacion_id' => 0, 'cantidad' => 2.75],
        ]
    );

    $transferencia = transferencias_obtener($db, $bss, $id);
    assert_not_null($transferencia);
    assert_count(1, $transferencia['items']);
    assert_same(4.0, $transferencia['items'][0]['cantidad']);
    assert_same(1, $transferencia['item_count']);
    assert_same(4.0, $transferencia['total_unidades']);
});

test('transferencias: rechaza origen y destino iguales', function (): void {
    transferencias_prueba_reset();
    [$db, $bss, $origen] = transferencias_prueba_negocio();
    $producto = transferencias_prueba_producto($db, $bss);

    assert_throws(
        fn() => transferencias_crear(
            $db,
            $bss,
            $origen,
            $origen,
            [['producto_id' => $producto, 'variacion_id' => 0, 'cantidad' => 1]]
        ),
        RuntimeException::class
    );
    assert_same(0, transferencias_prueba_cabeceras($db));
});

test('transferencias: rechaza una sucursal de otro negocio', function (): void {
    transferencias_prueba_reset();
    [$db, $bss, $origen, $destino] = transferencias_prueba_negocio(1);
    [, , $origenAjeno, $destinoAjeno] = transferencias_prueba_negocio(2);
    $producto = transferencias_prueba_producto($db, $bss);

    assert_throws(
        fn() => transferencias_crear(
            $db,
            $bss,
            $origen,
            $destinoAjeno,
            [['producto_id' => $producto, 'variacion_id' => 0, 'cantidad' => 1]]
        ),
        RuntimeException::class
    );
    assert_throws(
        fn() => transferencias_crear(
            $db,
            $bss,
            $origenAjeno,
            $destino,
            [['producto_id' => $producto, 'variacion_id' => 0, 'cantidad' => 1]]
        ),
        RuntimeException::class
    );
    assert_same(0, transferencias_prueba_cabeceras($db));
});

test('transferencias: rechaza un producto de otro negocio', function (): void {
    transferencias_prueba_reset();
    [$db, $bss, $origen, $destino] = transferencias_prueba_negocio(1);
    transferencias_prueba_negocio(2);
    $productoAjeno = transferencias_prueba_producto($db, 2, 'Ajeno');

    assert_throws(
        fn() => transferencias_crear(
            $db,
            $bss,
            $origen,
            $destino,
            [['producto_id' => $productoAjeno, 'variacion_id' => 0, 'cantidad' => 1]]
        ),
        RuntimeException::class
    );
    assert_same(0, transferencias_prueba_cabeceras($db));
});

test('transferencias: rechaza una variante de otro producto', function (): void {
    transferencias_prueba_reset();
    [$db, $bss, $origen, $destino] = transferencias_prueba_negocio();
    $productoUno = transferencias_prueba_producto($db, $bss, 'Uno');
    $productoDos = transferencias_prueba_producto($db, $bss, 'Dos');
    $varianteDos = transferencias_prueba_variante($db, $bss, $productoDos);

    assert_throws(
        fn() => transferencias_crear(
            $db,
            $bss,
            $origen,
            $destino,
            [['producto_id' => $productoUno, 'variacion_id' => $varianteDos, 'cantidad' => 1]]
        ),
        RuntimeException::class
    );
    assert_same(0, transferencias_prueba_cabeceras($db));
});

test('transferencias: rechaza cantidades menores o iguales a cero', function (): void {
    transferencias_prueba_reset();
    [$db, $bss, $origen, $destino] = transferencias_prueba_negocio();
    $producto = transferencias_prueba_producto($db, $bss);

    foreach ([0, -2] as $cantidad) {
        assert_throws(
            fn() => transferencias_crear(
                $db,
                $bss,
                $origen,
                $destino,
                [['producto_id' => $producto, 'variacion_id' => 0, 'cantidad' => $cantidad]]
            ),
            RuntimeException::class
        );
    }

    assert_throws(
        fn() => transferencias_crear($db, $bss, $origen, $destino, []),
        RuntimeException::class
    );
    assert_same(0, transferencias_prueba_cabeceras($db));
});

test('transferencias: el listado incluye item_count y total_unidades', function (): void {
    transferencias_prueba_reset();
    [$db, $bss, $origen, $destino] = transferencias_prueba_negocio();
    $productoUno = transferencias_prueba_producto($db, $bss, 'Camisa');
    $productoDos = transferencias_prueba_producto($db, $bss, 'Pantalón');

    $id = transferencias_crear(
        $db,
        $bss,
        $origen,
        $destino,
        [
            ['producto_id' => $productoUno, 'variacion_id' => 0, 'cantidad' => 2],
            ['producto_id' => $productoDos, 'variacion_id' => 0, 'cantidad' => 1],
        ],
        null,
        'Primera transferencia'
    );

    $listado = transferencias_listar($db, $bss);
    assert_count(1, $listado);
    assert_same($id, $listado[0]['id']);
    assert_same(2, $listado[0]['item_count']);
    assert_same(3.0, $listado[0]['total_unidades']);
    assert_same('Origen 1', $listado[0]['origen_nombre']);
    assert_same('Destino 1', $listado[0]['destino_nombre']);
    assert_same('SOLICITADA', $listado[0]['estado']);
    assert_same('Primera transferencia', $listado[0]['notas']);
});

test('transferencias: obtener devuelve los ítems con producto, talla y color', function (): void {
    transferencias_prueba_reset();
    [$db, $bss, $origen, $destino] = transferencias_prueba_negocio();
    $productoUno = transferencias_prueba_producto($db, $bss, 'Camisa');
    $productoDos = transferencias_prueba_producto($db, $bss, 'Pantalón');
    $variante = transferencias_prueba_variante($db, $bss, $productoUno, 'S', 'Verde');

    $id = transferencias_crear(
        $db,
        $bss,
        $origen,
        $destino,
        [
            ['producto_id' => $productoUno, 'variacion_id' => $variante, 'cantidad' => 2],
            ['producto_id' => $productoDos, 'variacion_id' => 0, 'cantidad' => 1.5],
        ]
    );

    $transferencia = transferencias_obtener($db, $bss, $id);
    assert_not_null($transferencia);
    assert_same(2, $transferencia['item_count']);
    assert_same(3.5, $transferencia['total_unidades']);
    assert_count(2, $transferencia['items']);
    assert_same('Origen 1', $transferencia['origen_nombre']);
    assert_same('Destino 1', $transferencia['destino_nombre']);

    $primero = $transferencia['items'][0];
    assert_same('Camisa', $primero['producto_nombre']);
    assert_same($variante, $primero['variacion_id']);
    assert_same('S', $primero['talla']);
    assert_same('Verde', $primero['color']);
    assert_same(2.0, $primero['cantidad']);

    $segundo = $transferencia['items'][1];
    assert_same('Pantalón', $segundo['producto_nombre']);
    assert_same(0, $segundo['variacion_id']);
    assert_null($segundo['talla']);
    assert_null($segundo['color']);
});

test('transferencias: aprobar cambia el estado y registra al aprobador', function (): void {
    transferencias_prueba_reset();
    [$db, $bss, $origen, $destino] = transferencias_prueba_negocio();
    $producto = transferencias_prueba_producto($db, $bss);

    $id = transferencias_crear(
        $db,
        $bss,
        $origen,
        $destino,
        [['producto_id' => $producto, 'variacion_id' => 0, 'cantidad' => 1]]
    );

    assert_true(transferencias_aprobar($db, $bss, $id, 9));

    $transferencia = transferencias_obtener($db, $bss, $id);
    assert_not_null($transferencia);
    assert_same('APROBADA', $transferencia['estado']);
    assert_same(9, $transferencia['aprobado_por']);
});

test('transferencias: aprobar dos veces es idempotente', function (): void {
    transferencias_prueba_reset();
    [$db, $bss, $origen, $destino] = transferencias_prueba_negocio();
    $producto = transferencias_prueba_producto($db, $bss);

    $id = transferencias_crear(
        $db,
        $bss,
        $origen,
        $destino,
        [['producto_id' => $producto, 'variacion_id' => 0, 'cantidad' => 1]]
    );

    assert_true(transferencias_aprobar($db, $bss, $id, 9));
    assert_true(transferencias_aprobar($db, $bss, $id, 10));

    $transferencia = transferencias_obtener($db, $bss, $id);
    assert_not_null($transferencia);
    assert_same('APROBADA', $transferencia['estado']);
    assert_same(9, $transferencia['aprobado_por']);
});

test('transferencias: no se puede recibir sin aprobar', function (): void {
    transferencias_prueba_reset();
    [$db, $bss, $origen, $destino] = transferencias_prueba_negocio();
    $producto = transferencias_prueba_producto($db, $bss);
    transferencias_prueba_stock($db, $bss, $producto, $origen, 10);
    transferencias_prueba_stock($db, $bss, $producto, $destino, 1);

    $id = transferencias_crear(
        $db,
        $bss,
        $origen,
        $destino,
        [['producto_id' => $producto, 'variacion_id' => 0, 'cantidad' => 2]]
    );

    assert_throws(
        fn() => transferencias_recibir($db, $bss, $id, 3),
        RuntimeException::class
    );

    $transferencia = transferencias_obtener($db, $bss, $id);
    assert_not_null($transferencia);
    assert_same('SOLICITADA', $transferencia['estado']);
    assert_null($transferencia['recibido_por']);
    assert_same(10.0, kardex_saldo_producto($db, $bss, $producto, $origen));
    assert_same(1.0, kardex_saldo_producto($db, $bss, $producto, $destino));
    assert_count(0, transferencias_prueba_movimientos($db, $bss, $id));
});

test('transferencias: recibir mueve stock y deja dos movimientos TRANSFERENCIA', function (): void {
    transferencias_prueba_reset();
    [$db, $bss, $origen, $destino] = transferencias_prueba_negocio();
    $producto = transferencias_prueba_producto($db, $bss);
    transferencias_prueba_stock($db, $bss, $producto, $origen, 10);
    transferencias_prueba_stock($db, $bss, $producto, $destino, 2);

    $id = transferencias_crear(
        $db,
        $bss,
        $origen,
        $destino,
        [['producto_id' => $producto, 'variacion_id' => 0, 'cantidad' => 3]]
    );
    transferencias_aprobar($db, $bss, $id, 4);

    assert_true(transferencias_recibir($db, $bss, $id, 4));

    $transferencia = transferencias_obtener($db, $bss, $id);
    assert_not_null($transferencia);
    assert_same('RECIBIDA', $transferencia['estado']);
    assert_same(4, $transferencia['recibido_por']);
    assert_same(7.0, kardex_saldo_producto($db, $bss, $producto, $origen));
    assert_same(5.0, kardex_saldo_producto($db, $bss, $producto, $destino));

    $movimientos = transferencias_prueba_movimientos($db, $bss, $id);
    assert_count(2, $movimientos);

    $porSucursal = [];
    foreach ($movimientos as $movimiento) {
        $porSucursal[(int) $movimiento['sucursal_id']] = $movimiento;
    }

    assert_key($origen, $porSucursal);
    assert_key($destino, $porSucursal);
    assert_same(-3.0, (float) $porSucursal[$origen]['cantidad']);
    assert_same(3.0, (float) $porSucursal[$destino]['cantidad']);
    assert_same('TRANSFERENCIA', $porSucursal[$origen]['tipo']);
    assert_same('TRANSFERENCIA', $porSucursal[$destino]['tipo']);

    foreach ($porSucursal as $movimiento) {
        assert_same('transferencia', $movimiento['referencia_tipo']);
        assert_same($id, (int) $movimiento['referencia_id']);
        assert_same(4, (int) $movimiento['usuario_id']);
        assert_same('Transferencia #' . $id, $movimiento['notas']);
    }
});

test('transferencias: recibir mueve stock de una variante', function (): void {
    transferencias_prueba_reset();
    [$db, $bss, $origen, $destino] = transferencias_prueba_negocio();
    $producto = transferencias_prueba_producto($db, $bss, 'Camisa con talla');
    $variante = transferencias_prueba_variante($db, $bss, $producto, 'M', 'Negro');
    transferencias_prueba_variante_stock($db, $bss, $variante, $origen, 5);

    $id = transferencias_crear(
        $db,
        $bss,
        $origen,
        $destino,
        [['producto_id' => $producto, 'variacion_id' => $variante, 'cantidad' => 2]]
    );
    transferencias_aprobar($db, $bss, $id, 4);

    assert_true(transferencias_recibir($db, $bss, $id, 4));
    assert_same(3.0, kardex_saldo_variante($db, $bss, $variante, $origen));
    assert_same(2.0, kardex_saldo_variante($db, $bss, $variante, $destino));

    $movimientos = transferencias_prueba_movimientos($db, $bss, $id);
    assert_count(2, $movimientos);
    foreach ($movimientos as $movimiento) {
        assert_same($variante, (int) $movimiento['variacion_id']);
        assert_same($producto, (int) $movimiento['producto_id']);
        assert_same('TRANSFERENCIA', $movimiento['tipo']);
    }
});

test('transferencias: con stock insuficiente no mueve nada ni cambia el estado', function (): void {
    transferencias_prueba_reset();
    [$db, $bss, $origen, $destino] = transferencias_prueba_negocio();
    $productoUno = transferencias_prueba_producto($db, $bss, 'Con stock');
    $productoDos = transferencias_prueba_producto($db, $bss, 'Sin stock');

    transferencias_prueba_stock($db, $bss, $productoUno, $origen, 10);
    transferencias_prueba_stock($db, $bss, $productoUno, $destino, 0);
    transferencias_prueba_stock($db, $bss, $productoDos, $origen, 0);
    transferencias_prueba_stock($db, $bss, $productoDos, $destino, 0);

    $id = transferencias_crear(
        $db,
        $bss,
        $origen,
        $destino,
        [
            ['producto_id' => $productoUno, 'variacion_id' => 0, 'cantidad' => 3],
            ['producto_id' => $productoDos, 'variacion_id' => 0, 'cantidad' => 2],
        ]
    );
    transferencias_aprobar($db, $bss, $id, 4);

    assert_throws(
        fn() => transferencias_recibir($db, $bss, $id, 4),
        RuntimeException::class
    );

    $transferencia = transferencias_obtener($db, $bss, $id);
    assert_not_null($transferencia);
    assert_same('APROBADA', $transferencia['estado']);
    assert_same(10.0, kardex_saldo_producto($db, $bss, $productoUno, $origen));
    assert_same(0.0, kardex_saldo_producto($db, $bss, $productoUno, $destino));
    assert_same(0.0, kardex_saldo_producto($db, $bss, $productoDos, $origen));
    assert_same(0.0, kardex_saldo_producto($db, $bss, $productoDos, $destino));
    assert_count(0, transferencias_prueba_movimientos($db, $bss, $id));
});

test('transferencias: recibir dos veces no duplica el stock', function (): void {
    transferencias_prueba_reset();
    [$db, $bss, $origen, $destino] = transferencias_prueba_negocio();
    $producto = transferencias_prueba_producto($db, $bss);
    transferencias_prueba_stock($db, $bss, $producto, $origen, 10);
    transferencias_prueba_stock($db, $bss, $producto, $destino, 0);

    $id = transferencias_crear(
        $db,
        $bss,
        $origen,
        $destino,
        [['producto_id' => $producto, 'variacion_id' => 0, 'cantidad' => 4]]
    );
    transferencias_aprobar($db, $bss, $id, 4);

    assert_true(transferencias_recibir($db, $bss, $id, 4));
    assert_true(transferencias_recibir($db, $bss, $id, 4));

    assert_same(6.0, kardex_saldo_producto($db, $bss, $producto, $origen));
    assert_same(4.0, kardex_saldo_producto($db, $bss, $producto, $destino));
    assert_count(2, transferencias_prueba_movimientos($db, $bss, $id));

    $transferencia = transferencias_obtener($db, $bss, $id);
    assert_not_null($transferencia);
    assert_same('RECIBIDA', $transferencia['estado']);
});

test('transferencias: anular desde SOLICITADA', function (): void {
    transferencias_prueba_reset();
    [$db, $bss, $origen, $destino] = transferencias_prueba_negocio();
    $producto = transferencias_prueba_producto($db, $bss);

    $id = transferencias_crear(
        $db,
        $bss,
        $origen,
        $destino,
        [['producto_id' => $producto, 'variacion_id' => 0, 'cantidad' => 1]]
    );

    assert_true(transferencias_anular($db, $bss, $id, 5));

    $transferencia = transferencias_obtener($db, $bss, $id);
    assert_not_null($transferencia);
    assert_same('ANULADA', $transferencia['estado']);
    assert_null($transferencia['aprobado_por']);
    assert_count(0, transferencias_listar($db, $bss, ['estado' => 'SOLICITADA']));
});

test('transferencias: no se puede anular una transferencia recibida', function (): void {
    transferencias_prueba_reset();
    [$db, $bss, $origen, $destino] = transferencias_prueba_negocio();
    $producto = transferencias_prueba_producto($db, $bss);
    transferencias_prueba_stock($db, $bss, $producto, $origen, 10);
    transferencias_prueba_stock($db, $bss, $producto, $destino, 0);

    $id = transferencias_crear(
        $db,
        $bss,
        $origen,
        $destino,
        [['producto_id' => $producto, 'variacion_id' => 0, 'cantidad' => 2]]
    );
    transferencias_aprobar($db, $bss, $id, 4);
    transferencias_recibir($db, $bss, $id, 4);

    assert_throws(
        fn() => transferencias_anular($db, $bss, $id, 5),
        RuntimeException::class
    );

    $transferencia = transferencias_obtener($db, $bss, $id);
    assert_not_null($transferencia);
    assert_same('RECIBIDA', $transferencia['estado']);
    assert_same(8.0, kardex_saldo_producto($db, $bss, $producto, $origen));
    assert_same(2.0, kardex_saldo_producto($db, $bss, $producto, $destino));
    assert_count(2, transferencias_prueba_movimientos($db, $bss, $id));
});

test('transferencias: aísla las transferencias por negocio', function (): void {
    transferencias_prueba_reset();
    [$db, $bssUno] = transferencias_prueba_negocio(1);
    [, $bssDos, $origenDos, $destinoDos] = transferencias_prueba_negocio(2);
    $productoDos = transferencias_prueba_producto($db, $bssDos, 'Producto dos');

    $id = transferencias_crear(
        $db,
        $bssDos,
        $origenDos,
        $destinoDos,
        [['producto_id' => $productoDos, 'variacion_id' => 0, 'cantidad' => 1]],
        5
    );

    assert_null(transferencias_obtener($db, $bssUno, $id));
    assert_count(0, transferencias_listar($db, $bssUno));
    assert_count(1, transferencias_listar($db, $bssDos));
    assert_throws(
        fn() => transferencias_aprobar($db, $bssUno, $id, 1),
        RuntimeException::class
    );
    assert_throws(
        fn() => transferencias_recibir($db, $bssUno, $id, 1),
        RuntimeException::class
    );
    assert_throws(
        fn() => transferencias_anular($db, $bssUno, $id, 1),
        RuntimeException::class
    );

    $transferencia = transferencias_obtener($db, $bssDos, $id);
    assert_not_null($transferencia);
    assert_same('SOLICITADA', $transferencia['estado']);
    assert_same($bssDos, $transferencia['bss_id']);
});

test('transferencias: lista con filtros y orden por fecha descendente', function (): void {
    transferencias_prueba_reset();
    [$db, $bss, $origen, $destino] = transferencias_prueba_negocio();
    $producto = transferencias_prueba_producto($db, $bss);

    $primera = transferencias_crear(
        $db,
        $bss,
        $origen,
        $destino,
        [['producto_id' => $producto, 'variacion_id' => 0, 'cantidad' => 1]],
        null,
        'Reposición urgente'
    );
    $segunda = transferencias_crear(
        $db,
        $bss,
        $origen,
        $destino,
        [['producto_id' => $producto, 'variacion_id' => 0, 'cantidad' => 2]],
        null,
        'Traslado normal'
    );
    transferencias_aprobar($db, $bss, $segunda, 1);

    $stmt = $db->prepare('UPDATE `transferencias_stock` SET `creado` = ? WHERE `id` = ?');
    $fechaPrimera = '2020-05-01 09:00:00';
    $stmt->bind_param('si', $fechaPrimera, $primera);
    $stmt->execute();
    $fechaSegunda = '2024-05-01 09:00:00';
    $stmt->bind_param('si', $fechaSegunda, $segunda);
    $stmt->execute();
    $stmt->close();

    $todas = transferencias_listar($db, $bss);
    assert_count(2, $todas);
    assert_same([$segunda, $primera], array_column($todas, 'id'));

    $aprobadas = transferencias_listar($db, $bss, ['estado' => 'APROBADA']);
    assert_count(1, $aprobadas);
    assert_same($segunda, $aprobadas[0]['id']);

    $porOrigen = transferencias_listar($db, $bss, ['origen_sucursal_id' => $origen]);
    assert_count(2, $porOrigen);

    $porDestino = transferencias_listar($db, $bss, ['destino_sucursal_id' => $destino]);
    assert_count(2, $porDestino);

    $urgentes = transferencias_listar($db, $bss, ['q' => 'urgente']);
    assert_count(1, $urgentes);
    assert_same($primera, $urgentes[0]['id']);

    $desde = transferencias_listar($db, $bss, ['desde' => '2022-01-01']);
    assert_count(1, $desde);
    assert_same($segunda, $desde[0]['id']);

    $hasta = transferencias_listar($db, $bss, ['hasta' => '2021-01-01']);
    assert_count(1, $hasta);
    assert_same($primera, $hasta[0]['id']);
});
