<?php
/**
 * Pruebas de configurar/inventario_repo.php (integración sobre la base de pruebas).
 *
 * Cada caso parte de las tablas del dominio limpias y siembra sus propios
 * datos con SQL preparado.
 */

require_once JTA_ROOT . '/configurar/inventario_repo.php';

/**
 * Limpia el dominio y siembra un negocio con dos sucursales.
 *
 * @return array{0: mysqli, 1: int, 2: int, 3: int} [db, bss, sucursal Centro, sucursal Norte]
 */
function inv_preparar(): array
{
    test_reset(
        'negocio',
        'sucursales',
        'productos',
        'stock',
        'producto_variaciones',
        'variacion_stock',
        'stock_movimientos',
        'stock_alertas'
    );

    $db = test_db();
    $bss = test_seed_negocio(1);
    $centro = test_seed_sucursal($bss, 'Centro');
    $norte = test_seed_sucursal($bss, 'Norte');

    return [$db, $bss, $centro, $norte];
}

function inv_producto(
    mysqli $db,
    int $bss,
    string $nombre,
    ?string $codigo = null,
    ?string $codigoBarras = null
): int {
    $stmt = $db->prepare(
        'INSERT INTO `productos` (`nombre`, `codigo`, `codigo_barras`, `bss_id`)
         VALUES (?, ?, ?, ?)'
    );
    $stmt->bind_param('sssi', $nombre, $codigo, $codigoBarras, $bss);
    $stmt->execute();
    $id = (int) $db->insert_id;
    $stmt->close();

    return $id;
}

function inv_stock(
    mysqli $db,
    int $bss,
    int $producto,
    int $sucursal,
    float $stock,
    ?float $minimo = null
): int {
    $stockTexto = (string) $stock;
    $stmt = $db->prepare(
        'INSERT INTO `stock` (`id_producto`, `id_sucursal`, `bss_id`, `stock`, `stock_minimo`, `visible_venta`)
         VALUES (?, ?, ?, ?, ?, 1)'
    );
    $stmt->bind_param('iiisd', $producto, $sucursal, $bss, $stockTexto, $minimo);
    $stmt->execute();
    $id = (int) $db->insert_id;
    $stmt->close();

    return $id;
}

function inv_actualizar_stock(
    mysqli $db,
    int $bss,
    int $producto,
    int $sucursal,
    float $stock
): void {
    $stockTexto = (string) $stock;
    $stmt = $db->prepare(
        'UPDATE `stock` SET `stock` = ?
         WHERE `bss_id` = ? AND `id_producto` = ? AND `id_sucursal` = ?'
    );
    $stmt->bind_param('siii', $stockTexto, $bss, $producto, $sucursal);
    $stmt->execute();
    $stmt->close();
}

function inv_variante(
    mysqli $db,
    int $bss,
    int $producto,
    ?string $talla,
    ?string $color,
    ?string $codigoBarras = null,
    ?float $minimo = null
): int {
    $stmt = $db->prepare(
        'INSERT INTO `producto_variaciones`
            (`producto_id`, `bss_id`, `talla`, `color`, `codigo_barras`, `stock_minimo`)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('iisssd', $producto, $bss, $talla, $color, $codigoBarras, $minimo);
    $stmt->execute();
    $id = (int) $db->insert_id;
    $stmt->close();

    return $id;
}

function inv_variante_stock(
    mysqli $db,
    int $bss,
    int $variacion,
    int $sucursal,
    float $stock,
    ?float $minimo = null
): int {
    $stmt = $db->prepare(
        'INSERT INTO `variacion_stock`
            (`variacion_id`, `sucursal_id`, `bss_id`, `stock`, `stock_minimo`)
         VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('iiidd', $variacion, $sucursal, $bss, $stock, $minimo);
    $stmt->execute();
    $id = (int) $db->insert_id;
    $stmt->close();

    return $id;
}

function inv_usuario(mysqli $db, int $bss, int $sucursal, string $nombre = 'Ana Inventario'): int
{
    $usuario = 'inv_' . random_int(100000, 999999);
    $hash = password_hash('Clave2026', PASSWORD_DEFAULT);
    $nivel = '2';

    $stmt = $db->prepare(
        'INSERT INTO `usuarios`
            (`nombre`, `usuario`, `contrasena`, `bss_id`, `id_sucursal`, `nivel`, `status`)
         VALUES (?, ?, ?, ?, ?, ?, 1)'
    );
    $stmt->bind_param('sssiis', $nombre, $usuario, $hash, $bss, $sucursal, $nivel);
    $stmt->execute();
    $id = (int) $db->insert_id;
    $stmt->close();

    return $id;
}

/**
 * Inserta un movimiento con valores por defecto razonables.
 *
 * @param array<string, mixed> $mov
 */
function inv_movimiento(mysqli $db, array $mov): int
{
    $bss = (int) $mov['bss_id'];
    $sucursal = (int) $mov['sucursal_id'];
    $producto = (int) $mov['producto_id'];
    $variacion = isset($mov['variacion_id']) && (int) $mov['variacion_id'] > 0
        ? (int) $mov['variacion_id']
        : null;
    $tipo = (string) $mov['tipo'];
    $cantidad = (float) $mov['cantidad'];
    $anterior = array_key_exists('stock_anterior', $mov) && $mov['stock_anterior'] !== null
        ? (float) $mov['stock_anterior']
        : null;
    $nuevo = array_key_exists('stock_nuevo', $mov) && $mov['stock_nuevo'] !== null
        ? (float) $mov['stock_nuevo']
        : null;
    $refTipo = isset($mov['referencia_tipo']) ? (string) $mov['referencia_tipo'] : null;
    $refId = isset($mov['referencia_id']) ? (int) $mov['referencia_id'] : null;
    $usuario = isset($mov['usuario_id']) ? (int) $mov['usuario_id'] : null;
    $notas = isset($mov['notas']) ? (string) $mov['notas'] : null;
    $creado = isset($mov['creado']) && $mov['creado'] !== ''
        ? (string) $mov['creado']
        : date('Y-m-d H:i:s');

    $stmt = $db->prepare(
        'INSERT INTO `stock_movimientos`
            (`bss_id`, `sucursal_id`, `producto_id`, `variacion_id`, `tipo`, `cantidad`,
             `stock_anterior`, `stock_nuevo`, `referencia_tipo`, `referencia_id`,
             `usuario_id`, `notas`, `creado`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param(
        'iiiisdddsiiss',
        $bss,
        $sucursal,
        $producto,
        $variacion,
        $tipo,
        $cantidad,
        $anterior,
        $nuevo,
        $refTipo,
        $refId,
        $usuario,
        $notas,
        $creado
    );
    $stmt->execute();
    $id = (int) $db->insert_id;
    $stmt->close();

    return $id;
}

/**
 * @return array<string, mixed>|null
 */
function inv_alerta_fila(
    mysqli $db,
    int $bss,
    int $sucursal,
    int $producto,
    int $variacion = 0
): ?array {
    $stmt = $db->prepare(
        'SELECT `id`, `nivel`, `stock_actual`, `estado`, `creada_at`, `resuelta_at`
         FROM `stock_alertas`
         WHERE `bss_id` = ? AND `sucursal_id` = ? AND `producto_id` = ? AND `variacion_id` = ?
         LIMIT 1'
    );
    $stmt->bind_param('iiii', $bss, $sucursal, $producto, $variacion);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $fila === null ? null : $fila;
}

function inv_contar_alertas(mysqli $db, int $bss, ?string $estado = null): int
{
    if ($estado === null) {
        $stmt = $db->prepare('SELECT COUNT(*) AS `total` FROM `stock_alertas` WHERE `bss_id` = ?');
        $stmt->bind_param('i', $bss);
    } else {
        $stmt = $db->prepare(
            'SELECT COUNT(*) AS `total` FROM `stock_alertas` WHERE `bss_id` = ? AND `estado` = ?'
        );
        $stmt->bind_param('is', $bss, $estado);
    }
    $stmt->execute();
    $total = (int) $stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();

    return $total;
}

/* ============================================================================
 * Stock crítico
 * ==========================================================================*/

test('inventario: stock crítico detecta un producto bajo el umbral', function (): void {
    [$db, $bss, $sucursal] = inv_preparar();
    $producto = inv_producto($db, $bss, 'Camisa', 'CAM-01');
    inv_stock($db, $bss, $producto, $sucursal, 3);

    $filas = inventario_stock_critico($db, $bss);

    assert_count(1, $filas);
    $fila = $filas[0];
    assert_same('producto', $fila['origen']);
    assert_same($producto, $fila['producto_id']);
    assert_same(0, $fila['variacion_id']);
    assert_same('Camisa', $fila['producto']);
    assert_same('—', $fila['variante']);
    assert_same($sucursal, $fila['sucursal_id']);
    assert_same('Centro', $fila['sucursal']);
    assert_same(3.0, $fila['stock']);
    assert_same(10.0, $fila['minimo']);
    assert_same('CRITICO', $fila['estado']);
});

test('inventario: el umbral propio del producto manda sobre el de la sucursal', function (): void {
    [$db, $bss, $sucursal] = inv_preparar();

    $conUmbral = inv_producto($db, $bss, 'Con umbral');
    inv_stock($db, $bss, $conUmbral, $sucursal, 15, 20);

    $sinUmbral = inv_producto($db, $bss, 'Sin umbral');
    inv_stock($db, $bss, $sinUmbral, $sucursal, 15);

    $filas = inventario_stock_critico($db, $bss);

    assert_count(1, $filas);
    assert_same($conUmbral, $filas[0]['producto_id']);
    assert_same(15.0, $filas[0]['stock']);
    assert_same(20.0, $filas[0]['minimo']);
    assert_same('CRITICO', $filas[0]['estado']);
});

test('inventario: una variante bajo su umbral se reporta como variante', function (): void {
    [$db, $bss, $sucursal] = inv_preparar();
    $producto = inv_producto($db, $bss, 'Camiseta');
    inv_stock($db, $bss, $producto, $sucursal, 1);
    $variacion = inv_variante($db, $bss, $producto, 'M', 'Rojo', 'VAR-01', 5);
    inv_variante_stock($db, $bss, $variacion, $sucursal, 2);

    $filas = inventario_stock_critico($db, $bss);

    assert_count(1, $filas);
    $fila = $filas[0];
    assert_same('variante', $fila['origen']);
    assert_same($producto, $fila['producto_id']);
    assert_same($variacion, $fila['variacion_id']);
    assert_same('M / Rojo', $fila['variante']);
    assert_same(2.0, $fila['stock']);
    assert_same(5.0, $fila['minimo']);
    assert_same('CRITICO', $fila['estado']);
});

test('inventario: AGOTADO va antes que CRITICO y ordena por stock', function (): void {
    [$db, $bss, $sucursal] = inv_preparar();

    $cinco = inv_producto($db, $bss, 'Cinco');
    inv_stock($db, $bss, $cinco, $sucursal, 5);

    $cero = inv_producto($db, $bss, 'Cero');
    inv_stock($db, $bss, $cero, $sucursal, 0);

    $dos = inv_producto($db, $bss, 'Dos');
    inv_stock($db, $bss, $dos, $sucursal, 2);

    $filas = inventario_stock_critico($db, $bss);

    assert_count(3, $filas);
    assert_same($cero, $filas[0]['producto_id']);
    assert_same('AGOTADO', $filas[0]['estado']);
    assert_same($dos, $filas[1]['producto_id']);
    assert_same('CRITICO', $filas[1]['estado']);
    assert_same($cinco, $filas[2]['producto_id']);
    assert_same('CRITICO', $filas[2]['estado']);
});

test('inventario: filtra el stock crítico por sucursal', function (): void {
    [$db, $bss, $centro, $norte] = inv_preparar();
    $producto = inv_producto($db, $bss, 'Compartido');
    inv_stock($db, $bss, $producto, $centro, 5);
    inv_stock($db, $bss, $producto, $norte, 2);

    assert_count(2, inventario_stock_critico($db, $bss));

    $filas = inventario_stock_critico($db, $bss, ['sucursal_id' => $norte]);
    assert_count(1, $filas);
    assert_same($norte, $filas[0]['sucursal_id']);
    assert_same('Norte', $filas[0]['sucursal']);
    assert_same(2.0, $filas[0]['stock']);
});

test('inventario: el filtro solo_agotados deja únicamente stock cero', function (): void {
    [$db, $bss, $sucursal] = inv_preparar();

    $agotado = inv_producto($db, $bss, 'Agotado');
    inv_stock($db, $bss, $agotado, $sucursal, 0);

    $bajo = inv_producto($db, $bss, 'Bajo');
    inv_stock($db, $bss, $bajo, $sucursal, 4);

    assert_count(2, inventario_stock_critico($db, $bss));

    $filas = inventario_stock_critico($db, $bss, ['solo_agotados' => true]);
    assert_count(1, $filas);
    assert_same($agotado, $filas[0]['producto_id']);
    assert_same('AGOTADO', $filas[0]['estado']);
});

test('inventario: la búsqueda q cubre nombre y código de barras', function (): void {
    [$db, $bss, $sucursal] = inv_preparar();

    $camisa = inv_producto($db, $bss, 'Camisa azul', 'CAM-01', '7501001');
    inv_stock($db, $bss, $camisa, $sucursal, 2);

    $pantalon = inv_producto($db, $bss, 'Pantalon negro', 'PAN-01', '7502002');
    inv_stock($db, $bss, $pantalon, $sucursal, 2);

    $porNombre = inventario_stock_critico($db, $bss, ['q' => 'Camisa']);
    assert_count(1, $porNombre);
    assert_same($camisa, $porNombre[0]['producto_id']);

    $porBarras = inventario_stock_critico($db, $bss, ['q' => '7502']);
    assert_count(1, $porBarras);
    assert_same($pantalon, $porBarras[0]['producto_id']);

    assert_count(0, inventario_stock_critico($db, $bss, ['q' => 'no-existe']));
});

test('inventario: el límite del stock crítico se respeta y se acota', function (): void {
    [$db, $bss, $sucursal] = inv_preparar();

    foreach (['Uno', 'Dos', 'Tres'] as $nombre) {
        $producto = inv_producto($db, $bss, $nombre);
        inv_stock($db, $bss, $producto, $sucursal, 1);
    }

    assert_count(3, inventario_stock_critico($db, $bss));
    assert_count(2, inventario_stock_critico($db, $bss, ['limite' => 2]));
    assert_count(3, inventario_stock_critico($db, $bss, ['limite' => 999]));
    assert_count(3, inventario_stock_critico($db, $bss, ['limite' => 0]));
});

test('inventario: ignora filas de stock huérfanas', function (): void {
    [$db, $bss, $sucursal] = inv_preparar();

    $valido = inv_producto($db, $bss, 'Valido');
    inv_stock($db, $bss, $valido, $sucursal, 1);

    inv_stock($db, $bss, 999999, $sucursal, 1);
    inv_stock($db, $bss, $valido, 999999, 1);
    inv_variante_stock($db, $bss, 999999, $sucursal, 1);

    $filas = inventario_stock_critico($db, $bss);
    assert_count(1, $filas);
    assert_same($valido, $filas[0]['producto_id']);
});

/* ============================================================================
 * Alertas
 * ==========================================================================*/

test('inventario: una alerta se activa una sola vez', function (): void {
    [$db, $bss, $sucursal] = inv_preparar();
    $producto = inv_producto($db, $bss, 'Alerta unica');
    inv_stock($db, $bss, $producto, $sucursal, 0);

    $primera = inventario_alertas_sincronizar_todo($db, $bss);
    assert_same(1, $primera['activadas']);
    assert_same(0, $primera['resueltas']);

    $segunda = inventario_alertas_sincronizar_todo($db, $bss);
    assert_same(0, $segunda['activadas']);
    assert_same(0, $segunda['resueltas']);

    assert_same(1, inv_contar_alertas($db, $bss));
    $fila = inv_alerta_fila($db, $bss, $sucursal, $producto);
    assert_not_null($fila);
    assert_same('ACTIVA', $fila['estado']);
    assert_same('CRITICO', $fila['nivel']);
    assert_same(0.0, (float) $fila['stock_actual']);
    assert_null($fila['resuelta_at']);
});

test('inventario: la alerta se resuelve cuando sube el stock', function (): void {
    [$db, $bss, $sucursal] = inv_preparar();
    $producto = inv_producto($db, $bss, 'Se recupera');
    inv_stock($db, $bss, $producto, $sucursal, 1);

    inventario_alertas_sincronizar_todo($db, $bss);
    inv_actualizar_stock($db, $bss, $producto, $sucursal, 50);

    $resultado = inventario_alertas_sincronizar_todo($db, $bss);
    assert_same(0, $resultado['activadas']);
    assert_same(1, $resultado['resueltas']);

    $fila = inv_alerta_fila($db, $bss, $sucursal, $producto);
    assert_not_null($fila);
    assert_same('RESUELTA', $fila['estado']);
    assert_not_null($fila['resuelta_at']);

    assert_count(0, inventario_alertas_activas($db, $bss));
});

test('inventario: una alerta resuelta se reactiva al volver a bajar', function (): void {
    [$db, $bss, $sucursal] = inv_preparar();
    $producto = inv_producto($db, $bss, 'Reactivada');
    inv_stock($db, $bss, $producto, $sucursal, 1);

    inventario_alertas_sincronizar_todo($db, $bss);
    inv_actualizar_stock($db, $bss, $producto, $sucursal, 50);
    inventario_alertas_sincronizar_todo($db, $bss);
    inv_actualizar_stock($db, $bss, $producto, $sucursal, 1);

    $resultado = inventario_alertas_sincronizar_todo($db, $bss);
    assert_same(1, $resultado['activadas']);
    assert_same(0, $resultado['resueltas']);

    assert_same(1, inv_contar_alertas($db, $bss));
    $fila = inv_alerta_fila($db, $bss, $sucursal, $producto);
    assert_not_null($fila);
    assert_same('ACTIVA', $fila['estado']);
    assert_null($fila['resuelta_at']);
    assert_same('MINIMO', $fila['nivel']);
});

test('inventario: las alertas no cruzan negocios', function (): void {
    [$db, $bss, $sucursal] = inv_preparar();
    $producto = inv_producto($db, $bss, 'Propio');
    inv_stock($db, $bss, $producto, $sucursal, 0);

    test_seed_negocio(2);
    $sucursalAjena = test_seed_sucursal(2, 'Ajena');
    $productoAjeno = inv_producto($db, 2, 'Ajeno');
    inv_stock($db, 2, $productoAjeno, $sucursalAjena, 0);
    inv_movimiento($db, [
        'bss_id' => 2,
        'sucursal_id' => $sucursalAjena,
        'producto_id' => $productoAjeno,
        'tipo' => 'ENTRADA',
        'cantidad' => 1,
    ]);

    $criticos = inventario_stock_critico($db, $bss);
    assert_count(1, $criticos);
    assert_same($producto, $criticos[0]['producto_id']);

    inventario_alertas_sincronizar_todo($db, $bss);
    $activas = inventario_alertas_activas($db, $bss);
    assert_count(1, $activas);
    assert_same($producto, $activas[0]['producto_id']);
    assert_same(0, inv_contar_alertas($db, 2));

    assert_same(0, inventario_kardex_contar($db, $bss));
    assert_count(0, inventario_kardex_listar($db, $bss));
    assert_same(1, inventario_kardex_contar($db, 2));
});

test('inventario: alertas activas une producto, variante y sucursal y filtra', function (): void {
    [$db, $bss, $centro, $norte] = inv_preparar();

    $agotado = inv_producto($db, $bss, 'Agotado');
    inv_stock($db, $bss, $agotado, $centro, 0);

    $bajo = inv_producto($db, $bss, 'Bajo');
    inv_stock($db, $bss, $bajo, $norte, 5);

    inventario_alertas_sincronizar_todo($db, $bss);

    $activas = inventario_alertas_activas($db, $bss);
    assert_count(2, $activas);
    assert_same($agotado, $activas[0]['producto_id']);
    assert_same('CRITICO', $activas[0]['nivel']);
    assert_same('Centro', $activas[0]['sucursal']);
    assert_same('Agotado', $activas[0]['producto']);
    assert_same('—', $activas[0]['variante']);
    assert_same(0.0, $activas[0]['stock_actual']);
    assert_same('ACTIVA', $activas[0]['estado']);

    assert_same($bajo, $activas[1]['producto_id']);
    assert_same('MINIMO', $activas[1]['nivel']);
    assert_same('Norte', $activas[1]['sucursal']);

    $porSucursal = inventario_alertas_activas($db, $bss, ['sucursal_id' => $norte]);
    assert_count(1, $porSucursal);
    assert_same($bajo, $porSucursal[0]['producto_id']);

    $porNivel = inventario_alertas_activas($db, $bss, ['nivel' => 'CRITICO']);
    assert_count(1, $porNivel);
    assert_same($agotado, $porNivel[0]['producto_id']);

    $minusculas = inventario_alertas_activas($db, $bss, ['nivel' => 'minimo']);
    assert_count(1, $minusculas);
    assert_same($bajo, $minusculas[0]['producto_id']);

    $resuelto = inv_producto($db, $bss, 'Resuelto');
    $stmt = $db->prepare(
        "INSERT INTO `stock_alertas`
            (`bss_id`, `sucursal_id`, `producto_id`, `variacion_id`, `nivel`,
             `stock_actual`, `estado`, `resuelta_at`)
         VALUES (?, ?, ?, 0, 'MINIMO', 10, 'RESUELTA', NOW())"
    );
    $stmt->bind_param('iii', $bss, $centro, $resuelto);
    $stmt->execute();
    $stmt->close();

    assert_count(2, inventario_alertas_activas($db, $bss));
});

/* ============================================================================
 * Kardex
 * ==========================================================================*/

test('inventario: el kardex lista y filtra por tipo y fechas', function (): void {
    [$db, $bss, $sucursal] = inv_preparar();
    $producto = inv_producto($db, $bss, 'Camisa kardex', 'CAM-K');
    $usuario = inv_usuario($db, $bss, $sucursal, 'Ana Inventario');

    inv_movimiento($db, [
        'bss_id' => $bss,
        'sucursal_id' => $sucursal,
        'producto_id' => $producto,
        'tipo' => 'ENTRADA',
        'cantidad' => 10,
        'stock_anterior' => 0,
        'stock_nuevo' => 10,
        'creado' => '2026-01-10 09:00:00',
        'usuario_id' => $usuario,
    ]);
    inv_movimiento($db, [
        'bss_id' => $bss,
        'sucursal_id' => $sucursal,
        'producto_id' => $producto,
        'tipo' => 'VENTA',
        'cantidad' => -2,
        'stock_anterior' => 10,
        'stock_nuevo' => 8,
        'creado' => '2026-01-11 10:00:00',
    ]);
    inv_movimiento($db, [
        'bss_id' => $bss,
        'sucursal_id' => $sucursal,
        'producto_id' => $producto,
        'tipo' => 'AJUSTE',
        'cantidad' => 1,
        'stock_anterior' => 8,
        'stock_nuevo' => 9,
        'creado' => '2026-02-01 12:00:00',
    ]);

    $todas = inventario_kardex_listar($db, $bss);
    assert_count(3, $todas);
    assert_same('AJUSTE', $todas[0]['tipo']);
    assert_same('VENTA', $todas[1]['tipo']);
    assert_same('ENTRADA', $todas[2]['tipo']);
    assert_same('Camisa kardex', $todas[2]['producto']);
    assert_same('—', $todas[2]['variante']);
    assert_same('Centro', $todas[2]['sucursal']);
    assert_same('Ana Inventario', $todas[2]['usuario']);
    assert_same(10.0, $todas[2]['cantidad']);
    assert_same(0.0, $todas[2]['stock_anterior']);
    assert_same(10.0, $todas[2]['stock_nuevo']);

    $ventas = inventario_kardex_listar($db, $bss, ['tipo' => 'venta']);
    assert_count(1, $ventas);
    assert_same('VENTA', $ventas[0]['tipo']);
    assert_same(-2.0, $ventas[0]['cantidad']);

    $enero = inventario_kardex_listar($db, $bss, [
        'desde' => '2026-01-01',
        'hasta' => '2026-01-31',
    ]);
    assert_count(2, $enero);
    assert_same('VENTA', $enero[0]['tipo']);
    assert_same('ENTRADA', $enero[1]['tipo']);

    $invalidas = inventario_kardex_listar($db, $bss, [
        'desde' => '2026-13-40',
        'hasta' => 'no-es-fecha',
    ]);
    assert_count(3, $invalidas);
});

test('inventario: el conteo del kardex coincide con el listado', function (): void {
    [$db, $bss, $centro, $norte] = inv_preparar();
    $producto = inv_producto($db, $bss, 'Producto conteo');
    $otro = inv_producto($db, $bss, 'Otro producto');

    inv_movimiento($db, [
        'bss_id' => $bss,
        'sucursal_id' => $centro,
        'producto_id' => $producto,
        'tipo' => 'ENTRADA',
        'cantidad' => 5,
        'creado' => '2026-03-01 08:00:00',
    ]);
    inv_movimiento($db, [
        'bss_id' => $bss,
        'sucursal_id' => $centro,
        'producto_id' => $producto,
        'tipo' => 'VENTA',
        'cantidad' => -1,
        'creado' => '2026-03-02 08:00:00',
    ]);
    inv_movimiento($db, [
        'bss_id' => $bss,
        'sucursal_id' => $norte,
        'producto_id' => $otro,
        'tipo' => 'VENTA',
        'cantidad' => -3,
        'creado' => '2026-03-03 08:00:00',
    ]);
    inv_movimiento($db, [
        'bss_id' => $bss,
        'sucursal_id' => $norte,
        'producto_id' => $otro,
        'tipo' => 'ENTRADA',
        'cantidad' => 4,
        'creado' => '2026-03-04 08:00:00',
    ]);

    $todos = ['desde' => '2026-03-01', 'hasta' => '2026-03-31'];
    assert_same(4, inventario_kardex_contar($db, $bss, $todos));
    assert_count(4, inventario_kardex_listar($db, $bss, $todos));
    assert_true(is_int(inventario_kardex_contar($db, $bss, $todos)));

    $ventas = ['tipo' => 'VENTA'];
    assert_same(2, inventario_kardex_contar($db, $bss, $ventas));
    assert_count(2, inventario_kardex_listar($db, $bss, $ventas));

    $porProducto = ['q' => 'Producto conteo'];
    assert_same(2, inventario_kardex_contar($db, $bss, $porProducto));
    assert_count(2, inventario_kardex_listar($db, $bss, $porProducto));

    $porSucursal = ['sucursal_id' => $norte];
    assert_same(2, inventario_kardex_contar($db, $bss, $porSucursal));
    assert_count(2, inventario_kardex_listar($db, $bss, $porSucursal));

    $completo = inventario_kardex_listar($db, $bss, $todos);
    $pagina = inventario_kardex_listar($db, $bss, $todos, 2, 1);
    assert_count(2, $pagina);
    assert_same($completo[1]['id'], $pagina[0]['id']);
    assert_same($completo[2]['id'], $pagina[1]['id']);
});

test('inventario: el kardex filtra por producto, variación, referencia y usuario', function (): void {
    [$db, $bss, $sucursal] = inv_preparar();
    $producto = inv_producto($db, $bss, 'Camisa variante');
    $variacion = inv_variante($db, $bss, $producto, 'L', 'Azul', 'VAR-L');
    $usuario = inv_usuario($db, $bss, $sucursal, 'Luis Kardex');

    $entrada = inv_movimiento($db, [
        'bss_id' => $bss,
        'sucursal_id' => $sucursal,
        'producto_id' => $producto,
        'tipo' => 'ENTRADA',
        'cantidad' => 4,
        'stock_anterior' => 0,
        'stock_nuevo' => 4,
        'referencia_tipo' => 'compra',
        'referencia_id' => 5,
    ]);
    $venta = inv_movimiento($db, [
        'bss_id' => $bss,
        'sucursal_id' => $sucursal,
        'producto_id' => $producto,
        'variacion_id' => $variacion,
        'tipo' => 'VENTA',
        'cantidad' => -1,
        'stock_anterior' => 4,
        'stock_nuevo' => 3,
        'referencia_tipo' => 'orden',
        'referencia_id' => 77,
        'usuario_id' => $usuario,
    ]);

    $porProducto = inventario_kardex_listar($db, $bss, ['producto_id' => $producto]);
    assert_count(2, $porProducto);
    assert_same($venta, $porProducto[0]['id']);
    assert_same($entrada, $porProducto[1]['id']);

    $porVariacion = inventario_kardex_listar($db, $bss, ['variacion_id' => $variacion]);
    assert_count(1, $porVariacion);
    assert_same($venta, $porVariacion[0]['id']);
    assert_same('L / Azul', $porVariacion[0]['variante']);
    assert_same('Luis Kardex', $porVariacion[0]['usuario']);

    $porReferencia = inventario_kardex_listar($db, $bss, [
        'referencia_tipo' => 'orden',
        'referencia_id' => 77,
    ]);
    assert_count(1, $porReferencia);
    assert_same($venta, $porReferencia[0]['id']);

    $tipoInvalido = inventario_kardex_listar($db, $bss, ['tipo' => 'INVENTADO']);
    assert_count(2, $tipoInvalido);
});

/* ============================================================================
 * Cuadre
 * ==========================================================================*/

test('inventario: el cuadre detecta la diferencia y omite el producto cuadrado', function (): void {
    [$db, $bss, $sucursal] = inv_preparar();

    $descuadrado = inv_producto($db, $bss, 'Descuadrado');
    inv_stock($db, $bss, $descuadrado, $sucursal, 10);
    inv_movimiento($db, [
        'bss_id' => $bss,
        'sucursal_id' => $sucursal,
        'producto_id' => $descuadrado,
        'tipo' => 'ENTRADA',
        'cantidad' => 10,
    ]);
    inv_movimiento($db, [
        'bss_id' => $bss,
        'sucursal_id' => $sucursal,
        'producto_id' => $descuadrado,
        'tipo' => 'VENTA',
        'cantidad' => -3,
    ]);

    $variacion = inv_variante($db, $bss, $descuadrado, 'S', 'Verde', 'VAR-S');
    inv_movimiento($db, [
        'bss_id' => $bss,
        'sucursal_id' => $sucursal,
        'producto_id' => $descuadrado,
        'variacion_id' => $variacion,
        'tipo' => 'VENTA',
        'cantidad' => -100,
    ]);

    $cuadrado = inv_producto($db, $bss, 'Cuadrado');
    inv_stock($db, $bss, $cuadrado, $sucursal, 5);
    inv_movimiento($db, [
        'bss_id' => $bss,
        'sucursal_id' => $sucursal,
        'producto_id' => $cuadrado,
        'tipo' => 'ENTRADA',
        'cantidad' => 5,
    ]);

    $cuadre = inventario_cuadre($db, $bss, $sucursal);

    assert_count(1, $cuadre['filas']);
    $fila = $cuadre['filas'][0];
    assert_same($descuadrado, $fila['producto_id']);
    assert_same('Descuadrado', $fila['producto']);
    assert_same(10.0, $fila['stock']);
    assert_same(7.0, $fila['movimientos']);
    assert_same(3.0, $fila['diferencia']);

    assert_same(2, $cuadre['resumen']['productos']);
    assert_same(1, $cuadre['resumen']['con_diferencia']);
    assert_same(3.0, $cuadre['resumen']['diferencia_total']);
});

test('inventario: el resumen del cuadre suma la diferencia absoluta', function (): void {
    [$db, $bss, $sucursal] = inv_preparar();

    $positivo = inv_producto($db, $bss, 'Alfa');
    inv_stock($db, $bss, $positivo, $sucursal, 10);
    inv_movimiento($db, [
        'bss_id' => $bss,
        'sucursal_id' => $sucursal,
        'producto_id' => $positivo,
        'tipo' => 'AJUSTE',
        'cantidad' => 7,
    ]);

    $negativo = inv_producto($db, $bss, 'Beta');
    inv_stock($db, $bss, $negativo, $sucursal, 2);
    inv_movimiento($db, [
        'bss_id' => $bss,
        'sucursal_id' => $sucursal,
        'producto_id' => $negativo,
        'tipo' => 'AJUSTE',
        'cantidad' => 5,
    ]);

    $cuadrado = inv_producto($db, $bss, 'Gamma');
    inv_stock($db, $bss, $cuadrado, $sucursal, 5);
    inv_movimiento($db, [
        'bss_id' => $bss,
        'sucursal_id' => $sucursal,
        'producto_id' => $cuadrado,
        'tipo' => 'AJUSTE',
        'cantidad' => 5,
    ]);

    $cuadre = inventario_cuadre($db, $bss, $sucursal);
    assert_count(2, $cuadre['filas']);
    assert_same($positivo, $cuadre['filas'][0]['producto_id']);
    assert_same(3.0, $cuadre['filas'][0]['diferencia']);
    assert_same($negativo, $cuadre['filas'][1]['producto_id']);
    assert_same(-3.0, $cuadre['filas'][1]['diferencia']);
    assert_same(3, $cuadre['resumen']['productos']);
    assert_same(2, $cuadre['resumen']['con_diferencia']);
    assert_same(6.0, $cuadre['resumen']['diferencia_total']);

    $filtrado = inventario_cuadre($db, $bss, $sucursal, ['producto_id' => $negativo]);
    assert_count(1, $filtrado['filas']);
    assert_same(1, $filtrado['resumen']['productos']);
    assert_same(1, $filtrado['resumen']['con_diferencia']);
    assert_same(3.0, $filtrado['resumen']['diferencia_total']);

    $limitado = inventario_cuadre($db, $bss, $sucursal, ['limite' => 1]);
    assert_count(1, $limitado['filas']);
    assert_same(3, $limitado['resumen']['productos']);
    assert_same(2, $limitado['resumen']['con_diferencia']);
});

/* ============================================================================
 * Errores de datos
 * ==========================================================================*/

test('inventario: rechaza negocios y sucursales ajenos', function (): void {
    [$db, $bss, $sucursal] = inv_preparar();

    assert_throws(fn() => inventario_stock_critico($db, 0), RuntimeException::class);
    assert_throws(fn() => inventario_alertas_sincronizar_todo($db, 0), RuntimeException::class);
    assert_throws(fn() => inventario_alertas_activas($db, 0), RuntimeException::class);
    assert_throws(fn() => inventario_kardex_listar($db, 0), RuntimeException::class);
    assert_throws(fn() => inventario_kardex_contar($db, 0), RuntimeException::class);
    assert_throws(fn() => inventario_cuadre($db, $bss, 0), RuntimeException::class);

    test_seed_negocio(2);
    $ajena = test_seed_sucursal(2, 'Ajena');
    $error = assert_throws(
        fn() => inventario_cuadre($db, $bss, $ajena),
        RuntimeException::class
    );
    assert_contains('no pertenece', $error->getMessage());

    assert_same(0, inventario_kardex_contar($db, $bss, ['sucursal_id' => $sucursal]));
});
