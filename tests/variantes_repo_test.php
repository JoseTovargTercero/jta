<?php
/**
 * Pruebas de configurar/variantes_repo.php (integración sobre la base de pruebas).
 *
 * Cada caso parte de un negocio, una sucursal y un producto propios para no
 * depender del orden de ejecución.
 */

require_once JTA_ROOT . '/configurar/variantes_repo.php';

/**
 * Crea un producto de prueba y devuelve su id.
 */
function variantes_prueba_producto(
    mysqli $db,
    int $bssId,
    ?string $codigoBarras = null,
    string $nombre = 'Producto de variantes'
): int {
    $codigo = 'P-' . random_int(10000, 99999);

    $stmt = $db->prepare(
        'INSERT INTO `productos` (`nombre`, `codigo`, `codigo_barras`, `bss_id`)
         VALUES (?, ?, ?, ?)'
    );
    $stmt->bind_param('sssi', $nombre, $codigo, $codigoBarras, $bssId);
    $stmt->execute();
    $id = (int) $db->insert_id;
    $stmt->close();

    return $id;
}

/**
 * Limpia las tablas del dominio y siembra negocio, sucursal y producto.
 *
 * @return array{0: mysqli, 1: int, 2: int}
 */
function variantes_prueba_preparar(): array
{
    test_reset(
        'negocio',
        'sucursales',
        'productos',
        'stock',
        'producto_variaciones',
        'variacion_stock',
        'stock_movimientos'
    );
    test_seed_negocio(1);

    $db = test_db();
    $sucursal = test_seed_sucursal(1, 'Centro');
    $producto = variantes_prueba_producto($db, 1);

    return [$db, $sucursal, $producto];
}

/**
 * Inserta una fila de stock de variante (sin pasar por el kardex).
 */
function variantes_prueba_fila_stock(
    mysqli $db,
    int $bssId,
    int $variacionId,
    int $sucursalId,
    float $stock,
    ?float $stockMinimo = null
): void {
    $stockTxt = number_format($stock, 4, '.', '');
    $minimoTxt = $stockMinimo === null ? null : number_format($stockMinimo, 4, '.', '');

    $stmt = $db->prepare(
        'INSERT INTO `variacion_stock` (`variacion_id`, `sucursal_id`, `bss_id`, `stock`, `stock_minimo`)
         VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('iiiss', $variacionId, $sucursalId, $bssId, $stockTxt, $minimoTxt);
    $stmt->execute();
    $stmt->close();
}

test('variantes: crear con talla y color aplica los valores por defecto', function (): void {
    [$db, , $producto] = variantes_prueba_preparar();

    $id = variantes_crear($db, 1, $producto, ['talla' => '  M  ', 'color' => ' Rojo ']);
    assert_true($id > 0);

    $variante = variantes_obtener($db, 1, $id);
    assert_not_null($variante);
    assert_same($id, $variante['id']);
    assert_same($producto, $variante['producto_id']);
    assert_same(1, $variante['bss_id']);
    assert_same('M', $variante['talla']);
    assert_same('Rojo', $variante['color']);
    assert_null($variante['codigo_barras']);
    assert_same(0.0, $variante['precio_ajuste']);
    assert_null($variante['stock_minimo']);
    assert_same(1, $variante['activo']);
    assert_same(0.0, $variante['stock_total']);

    $larga = variantes_crear($db, 1, $producto, ['talla' => str_repeat('A', 60)]);
    $filaLarga = variantes_obtener($db, 1, $larga);
    assert_not_null($filaLarga);
    assert_same(50, mb_strlen($filaLarga['talla']));
});

test('variantes: crear solo con color deja la talla en null', function (): void {
    [$db, , $producto] = variantes_prueba_preparar();

    $id = variantes_crear($db, 1, $producto, ['color' => 'Azul']);
    $variante = variantes_obtener($db, 1, $id);

    assert_not_null($variante);
    assert_null($variante['talla']);
    assert_same('Azul', $variante['color']);

    $soloTalla = variantes_crear($db, 1, $producto, ['talla' => 'XL']);
    $otra = variantes_obtener($db, 1, $soloTalla);
    assert_not_null($otra);
    assert_same('XL', $otra['talla']);
    assert_null($otra['color']);
});

test('variantes: rechaza crear sin talla ni color', function (): void {
    [$db, , $producto] = variantes_prueba_preparar();

    $vacia = assert_throws(
        fn() => variantes_crear($db, 1, $producto, ['talla' => '   ', 'color' => '']),
        RuntimeException::class
    );
    assert_contains('al menos', $vacia->getMessage());

    assert_throws(
        fn() => variantes_crear($db, 1, $producto, []),
        RuntimeException::class
    );

    assert_count(0, variantes_listar($db, 1, $producto));
});

test('variantes: rechaza una combinación de talla y color duplicada', function (): void {
    [$db, , $producto] = variantes_prueba_preparar();

    variantes_crear($db, 1, $producto, ['talla' => 'M', 'color' => 'Rojo']);

    $duplicada = assert_throws(
        fn() => variantes_crear($db, 1, $producto, ['talla' => ' M ', 'color' => ' Rojo ']),
        RuntimeException::class
    );
    assert_contains('Ya existe una variación', $duplicada->getMessage());

    // El índice de la tabla no cubre NULL: la comprobación en PHP debe hacerlo.
    variantes_crear($db, 1, $producto, ['talla' => 'L']);
    assert_throws(
        fn() => variantes_crear($db, 1, $producto, ['talla' => 'L']),
        RuntimeException::class
    );

    assert_count(2, variantes_listar($db, 1, $producto));
});

test('variantes: rechaza un código de barras usado por otra variante', function (): void {
    [$db, , $producto] = variantes_prueba_preparar();

    variantes_crear($db, 1, $producto, ['talla' => 'M', 'codigo_barras' => 'CB-100']);

    $error = assert_throws(
        fn() => variantes_crear($db, 1, $producto, ['talla' => 'L', 'codigo_barras' => 'CB-100']),
        RuntimeException::class
    );
    assert_contains('código de barras', $error->getMessage());
});

test('variantes: rechaza un código de barras usado por un producto', function (): void {
    [$db, , $producto] = variantes_prueba_preparar();
    variantes_prueba_producto($db, 1, 'PROD-777', 'Producto con código');

    assert_false(variantes_codigo_libre($db, 1, 'PROD-777'));

    $error = assert_throws(
        fn() => variantes_crear($db, 1, $producto, ['talla' => 'M', 'codigo_barras' => 'PROD-777']),
        RuntimeException::class
    );
    assert_contains('código de barras', $error->getMessage());
});

test('variantes: código libre distingue entre negocios y exclusiones', function (): void {
    [$db, , $producto] = variantes_prueba_preparar();
    test_seed_negocio(2);
    $productoAjeno = variantes_prueba_producto($db, 2, 'CB-AJENO', 'Producto del negocio 2');

    $id = variantes_crear($db, 1, $producto, ['talla' => 'M', 'codigo_barras' => 'CB-LIBRE']);

    assert_true(variantes_codigo_libre($db, 1, 'CB-NUEVO'));
    assert_false(variantes_codigo_libre($db, 1, 'CB-LIBRE'));
    assert_true(variantes_codigo_libre($db, 1, 'CB-LIBRE', $id));
    // Un código de otro negocio no bloquea al negocio actual.
    assert_true(variantes_codigo_libre($db, 1, 'CB-AJENO'));
    assert_false(variantes_codigo_libre($db, 2, 'CB-AJENO'));
    assert_true($productoAjeno > 0);
});

test('variantes: código de barras vacío se guarda como NULL', function (): void {
    [$db, , $producto] = variantes_prueba_preparar();

    $id = variantes_crear($db, 1, $producto, ['talla' => 'S', 'codigo_barras' => '   ']);

    $stmt = $db->prepare('SELECT `codigo_barras` FROM `producto_variaciones` WHERE `id` = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    assert_not_null($fila);
    assert_null($fila['codigo_barras']);

    $variante = variantes_obtener($db, 1, $id);
    assert_not_null($variante);
    assert_null($variante['codigo_barras']);
});

test('variantes: listar suma el stock total y filtra por activas', function (): void {
    [$db, $sucursal, $producto] = variantes_prueba_preparar();
    $norte = test_seed_sucursal(1, 'Norte');

    $rojo = variantes_crear($db, 1, $producto, ['talla' => 'M', 'color' => 'Rojo']);
    $azul = variantes_crear($db, 1, $producto, ['talla' => 'L', 'color' => 'Azul']);

    variantes_guardar_stock($db, 1, $rojo, $sucursal, 5);
    variantes_guardar_stock($db, 1, $rojo, $norte, 3);
    variantes_guardar_stock($db, 1, $azul, $sucursal, 2);

    $filas = variantes_listar($db, 1, $producto);
    assert_count(2, $filas);

    $porId = [];
    foreach ($filas as $fila) {
        $porId[$fila['id']] = $fila;
    }
    assert_same(8.0, $porId[$rojo]['stock_total']);
    assert_same(2.0, $porId[$azul]['stock_total']);

    // Orden talla, color: L/Azul va antes que M/Rojo.
    assert_same($azul, $filas[0]['id']);
    assert_same($rojo, $filas[1]['id']);

    variantes_actualizar($db, 1, $azul, ['activo' => 0]);
    assert_count(1, variantes_listar($db, 1, $producto, true));
    assert_count(2, variantes_listar($db, 1, $producto, false));
});

test('variantes: stock por sucursal incluye sucursales sin fila', function (): void {
    [$db, $sucursal, $producto] = variantes_prueba_preparar();
    $norte = test_seed_sucursal(1, 'Norte');

    $id = variantes_crear($db, 1, $producto, ['talla' => 'M']);
    variantes_guardar_stock($db, 1, $id, $sucursal, 4);

    $filas = variantes_stock_sucursales($db, 1, $id);
    assert_count(2, $filas);

    $porSucursal = [];
    foreach ($filas as $fila) {
        $porSucursal[$fila['sucursal_id']] = $fila;
    }

    assert_same(4.0, $porSucursal[$sucursal]['stock']);
    assert_same(1, $porSucursal[$sucursal]['tiene_fila']);

    assert_same(0.0, $porSucursal[$norte]['stock']);
    assert_null($porSucursal[$norte]['stock_minimo']);
    assert_same(0, $porSucursal[$norte]['tiene_fila']);
});

test('variantes: guardar stock registra un movimiento AJUSTE y actualiza el saldo', function (): void {
    [$db, $sucursal, $producto] = variantes_prueba_preparar();
    $id = variantes_crear($db, 1, $producto, ['talla' => 'M']);

    $movimiento = variantes_guardar_stock($db, 1, $id, $sucursal, 7.5, 42);

    assert_same(0.0, $movimiento['anterior']);
    assert_same(7.5, $movimiento['nuevo']);
    assert_true($movimiento['movimiento_id'] > 0);
    assert_same($producto, $movimiento['producto_id']);
    assert_same(7.5, kardex_saldo_variante($db, 1, $id, $sucursal));

    $stmt = $db->prepare(
        'SELECT `tipo`, `cantidad`, `stock_anterior`, `stock_nuevo`, `usuario_id`, `notas`
           FROM `stock_movimientos` WHERE `id` = ?'
    );
    $movId = $movimiento['movimiento_id'];
    $stmt->bind_param('i', $movId);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    assert_not_null($fila);
    assert_same('AJUSTE', $fila['tipo']);
    assert_same(7.5, (float) $fila['cantidad']);
    assert_same(0.0, (float) $fila['stock_anterior']);
    assert_same(7.5, (float) $fila['stock_nuevo']);
    assert_same(42, (int) $fila['usuario_id']);

    $segundo = variantes_guardar_stock($db, 1, $id, $sucursal, 3, 42);
    assert_same(7.5, $segundo['anterior']);
    assert_same(3.0, $segundo['nuevo']);
    assert_same(3.0, kardex_saldo_variante($db, 1, $id, $sucursal));

    $stmt = $db->prepare('SELECT COUNT(*) AS `total` FROM `stock_movimientos` WHERE `variacion_id` = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $total = (int) $stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();
    assert_same(2, $total);
});

test('variantes: guardar stock rechaza un negativo y no toca el saldo', function (): void {
    [$db, $sucursal, $producto] = variantes_prueba_preparar();
    $id = variantes_crear($db, 1, $producto, ['talla' => 'M']);
    variantes_guardar_stock($db, 1, $id, $sucursal, 2);

    $error = assert_throws(
        fn() => variantes_guardar_stock($db, 1, $id, $sucursal, -1),
        RuntimeException::class
    );
    assert_contains('negativo', $error->getMessage());
    assert_same(2.0, kardex_saldo_variante($db, 1, $id, $sucursal));

    $stmt = $db->prepare('SELECT COUNT(*) AS `total` FROM `stock_movimientos` WHERE `variacion_id` = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $total = (int) $stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();
    assert_same(1, $total);
});

test('variantes: actualizar acepta precio de ajuste negativo y stock mínimo', function (): void {
    [$db, , $producto] = variantes_prueba_preparar();
    $id = variantes_crear($db, 1, $producto, ['talla' => 'M', 'color' => 'Rojo']);

    assert_true(variantes_actualizar($db, 1, $id, [
        'precio_ajuste' => '-2,50',
        'stock_minimo' => 3,
    ]));

    $variante = variantes_obtener($db, 1, $id);
    assert_not_null($variante);
    assert_same(-2.5, $variante['precio_ajuste']);
    assert_same(3.0, $variante['stock_minimo']);

    assert_true(variantes_actualizar($db, 1, $id, ['talla' => 'G']));
    $variante = variantes_obtener($db, 1, $id);
    assert_not_null($variante);
    assert_same('G', $variante['talla']);
    assert_same('Rojo', $variante['color']);

    assert_throws(
        fn() => variantes_actualizar($db, 1, $id, ['stock_minimo' => -1]),
        RuntimeException::class
    );
    assert_throws(
        fn() => variantes_actualizar($db, 1, $id, ['precio_ajuste' => 'caro']),
        RuntimeException::class
    );
});

test('variantes: eliminar sin historial borra la fila y su stock', function (): void {
    [$db, $sucursal, $producto] = variantes_prueba_preparar();
    $id = variantes_crear($db, 1, $producto, ['talla' => 'M']);
    variantes_prueba_fila_stock($db, 1, $id, $sucursal, 0);

    assert_true(variantes_eliminar($db, 1, $id));
    assert_null(variantes_obtener($db, 1, $id));
    assert_count(0, variantes_listar($db, 1, $producto));

    $stmt = $db->prepare('SELECT COUNT(*) AS `total` FROM `variacion_stock` WHERE `variacion_id` = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $total = (int) $stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();
    assert_same(0, $total);
});

test('variantes: eliminar con stock hace baja lógica y conserva el kardex', function (): void {
    [$db, $sucursal, $producto] = variantes_prueba_preparar();
    $id = variantes_crear($db, 1, $producto, ['talla' => 'M']);
    variantes_guardar_stock($db, 1, $id, $sucursal, 4);

    assert_true(variantes_eliminar($db, 1, $id));

    $variante = variantes_obtener($db, 1, $id);
    assert_not_null($variante);
    assert_same(0, $variante['activo']);
    assert_same(4.0, $variante['stock_total']);
    assert_count(1, variantes_listar($db, 1, $producto, false));
    assert_count(0, variantes_listar($db, 1, $producto, true));

    $stmt = $db->prepare('SELECT COUNT(*) AS `total` FROM `stock_movimientos` WHERE `variacion_id` = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $total = (int) $stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();
    assert_same(1, $total);
});

test('variantes: aísla variantes y stock por negocio', function (): void {
    [$db, $sucursal, $producto] = variantes_prueba_preparar();
    test_seed_negocio(2);
    $sucursal2 = test_seed_sucursal(2, 'Agencia 2');
    $producto2 = variantes_prueba_producto($db, 2);

    $id = variantes_crear($db, 1, $producto, ['talla' => 'M']);
    $id2 = variantes_crear($db, 2, $producto2, ['talla' => 'M']);

    assert_null(variantes_obtener($db, 2, $id));
    assert_null(variantes_obtener($db, 1, $id2));

    assert_throws(
        fn() => variantes_actualizar($db, 2, $id, ['color' => 'Azul']),
        RuntimeException::class
    );
    assert_throws(
        fn() => variantes_eliminar($db, 2, $id),
        RuntimeException::class
    );
    assert_throws(
        fn() => variantes_stock_sucursales($db, 2, $id),
        RuntimeException::class
    );
    assert_throws(
        fn() => variantes_guardar_stock($db, 2, $id, $sucursal2, 1),
        RuntimeException::class
    );

    // La variante del negocio 2 no aparece en el listado del negocio 1.
    assert_count(1, variantes_listar($db, 1, $producto));
    assert_count(1, variantes_listar($db, 2, $producto2));
    assert_count(1, variantes_stock_sucursales($db, 1, $id));
    assert_count(1, variantes_stock_sucursales($db, 2, $id2));
});

test('variantes: rechaza un producto de otro negocio', function (): void {
    [$db, , $producto] = variantes_prueba_preparar();
    test_seed_negocio(2);
    $producto2 = variantes_prueba_producto($db, 2);

    $error = assert_throws(
        fn() => variantes_crear($db, 1, $producto2, ['talla' => 'M']),
        RuntimeException::class
    );
    assert_contains('no pertenece a este negocio', $error->getMessage());

    assert_throws(
        fn() => variantes_crear($db, 1, 999999, ['talla' => 'M']),
        RuntimeException::class
    );
    assert_throws(
        fn() => variantes_listar($db, 2, $producto),
        RuntimeException::class
    );
});
