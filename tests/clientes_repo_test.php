<?php
/**
 * Pruebas de configurar/clientes_repo.php (integración sobre la base de pruebas).
 *
 * Cada caso limpia el dominio y siembra dos sucursales del negocio 1 y el
 * negocio 2 (vacío) para comprobar el aislamiento.
 */

require_once JTA_ROOT . '/configurar/clientes_repo.php';

/**
 * Deja las tablas del dominio limpias y siembra los negocios y sucursales.
 *
 * @return array{0: mysqli, 1: int, 2: int}
 */
function clientes_prueba_preparar(): array
{
    test_reset('negocio', 'sucursales', 'clientes', 'orden', 'orden_articulos', 'productos', 'stock');
    test_seed_negocio(1);
    test_seed_negocio(2);

    $db = test_db();
    $centro = test_seed_sucursal(1, 'Sucursal Centro');
    $norte = test_seed_sucursal(1, 'Sucursal Norte');

    return [$db, $centro, $norte];
}

/**
 * Inserta un cliente y devuelve su id.
 */
function clientes_prueba_cliente(
    mysqli $db,
    int $bssId,
    int $cedula,
    string $nombre,
    ?string $telefono,
    ?int $sucursalId
): int {
    $stmt = $db->prepare(
        'INSERT INTO `clientes` (`cedula`, `nombre`, `telefono`, `bss_id`, `sucursal_id`)
         VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('issii', $cedula, $nombre, $telefono, $bssId, $sucursalId);
    $stmt->execute();
    $id = (int) $db->insert_id;
    $stmt->close();

    return $id;
}

/**
 * Genera un id_pedido único para cada orden sembrada.
 */
function clientes_prueba_pedido(): string
{
    $GLOBALS['clientes_prueba_seq'] = (int) ($GLOBALS['clientes_prueba_seq'] ?? 0) + 1;

    return 'PED-CLI-' . str_pad((string) $GLOBALS['clientes_prueba_seq'], 6, '0', STR_PAD_LEFT);
}

/**
 * Inserta una orden del cliente (cédula como texto) y devuelve su id.
 */
function clientes_prueba_orden(
    mysqli $db,
    int $bssId,
    ?int $sucursalId,
    int $cedula,
    string $total,
    int $status = 1,
    ?string $fecha = null,
    string $created = '2026-01-01 10:00:00'
): int {
    $idPedido = clientes_prueba_pedido();
    $cliente = (string) $cedula;

    $stmt = $db->prepare(
        'INSERT INTO `orden`
            (`status`, `total_price`, `created`, `fecha`, `cliente`, `id_sucursal`, `bss_id`, `id_pedido`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('issssiis', $status, $total, $created, $fecha, $cliente, $sucursalId, $bssId, $idPedido);
    $stmt->execute();
    $id = (int) $db->insert_id;
    $stmt->close();

    return $id;
}

/**
 * Inserta una línea de artículo de una orden.
 */
function clientes_prueba_articulo(mysqli $db, int $ordenId, int $bssId, ?int $sucursalId, string $cantidad = '1'): void
{
    $productoId = 1;
    $precio = '10';

    $stmt = $db->prepare(
        'INSERT INTO `orden_articulos`
            (`order_id`, `product_id`, `quantity`, `precio`, `id_sucursal`, `bss_id`)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('iissii', $ordenId, $productoId, $cantidad, $precio, $sucursalId, $bssId);
    $stmt->execute();
    $stmt->close();
}

test('clientes: listar devuelve métricas, sucursal y última compra', function (): void {
    [$db, $centro, $norte] = clientes_prueba_preparar();

    clientes_prueba_cliente($db, 1, 11111111, 'Ana Pérez', '04141234567', $centro);
    clientes_prueba_cliente($db, 1, 22222222, 'Beto Ruiz', '04249876543', $norte);

    clientes_prueba_orden($db, 1, $centro, 11111111, '100.50', 1, '2026-01-10');
    clientes_prueba_orden($db, 1, $norte, 11111111, '49,50', 1, '2026-01-15');

    $filas = clientes_listar($db, 1);
    assert_count(2, $filas);

    assert_same('Ana Pérez', $filas[0]['nombre']);
    assert_same(11111111, $filas[0]['cedula']);
    assert_same('04141234567', $filas[0]['telefono']);
    assert_same($centro, $filas[0]['sucursal_id']);
    assert_same('Sucursal Centro', $filas[0]['sucursal_nombre']);
    assert_same(2, $filas[0]['compras_count']);
    assert_same(150.0, $filas[0]['total_gastado']);
    assert_same('2026-01-15', $filas[0]['ultima_compra']);

    assert_same('Beto Ruiz', $filas[1]['nombre']);
    assert_same(0, $filas[1]['compras_count']);
    assert_same(0.0, $filas[1]['total_gastado']);
    assert_null($filas[1]['ultima_compra']);
});

test('clientes: las órdenes status 3 no cuentan como compra ni suman', function (): void {
    [$db, $centro] = clientes_prueba_preparar();

    clientes_prueba_cliente($db, 1, 33333333, 'Carla Ajustes', '04140000000', $centro);
    clientes_prueba_orden($db, 1, $centro, 33333333, '80.00', 1, '2026-01-05');
    clientes_prueba_orden($db, 1, $centro, 33333333, '999.00', 3, '2026-01-06');
    clientes_prueba_orden($db, 1, $centro, 33333333, '20.00', 2, '2026-01-07');
    clientes_prueba_orden($db, 1, $centro, 33333333, '35.50', 4, '2026-01-08');

    $filas = clientes_listar($db, 1);
    assert_count(1, $filas);
    assert_same(3, $filas[0]['compras_count'], 'la orden status 3 queda fuera del conteo');
    assert_same(135.5, $filas[0]['total_gastado'], 'la orden status 3 no suma, pero la 4 (mayor) sí');
    assert_same('2026-01-08', $filas[0]['ultima_compra'], 'la última compra válida es la venta al mayor');

    $soloAjustes = clientes_prueba_cliente($db, 1, 44444444, 'Diego Sin Compra', null, $centro);
    assert_true($soloAjustes > 0);
    clientes_prueba_orden($db, 1, $centro, 44444444, '500.00', 3, '2026-01-08');

    $filas = clientes_listar($db, 1);
    $diego = null;
    foreach ($filas as $fila) {
        if ($fila['cedula'] === 44444444) {
            $diego = $fila;
        }
    }
    assert_not_null($diego);
    assert_same(0, $diego['compras_count']);
    assert_same(0.0, $diego['total_gastado']);
});

test('clientes: el cliente sin compras aparece con cero', function (): void {
    [$db, $centro] = clientes_prueba_preparar();

    $id = clientes_prueba_cliente($db, 1, 55555555, 'Elena Nueva', '04141112233', $centro);

    $fila = clientes_obtener($db, 1, $id);

    assert_not_null($fila);
    assert_same(0, $fila['compras_count']);
    assert_same(0.0, $fila['total_gastado']);
    assert_null($fila['ultima_compra']);
    assert_same($centro, $fila['sucursal_id']);
    assert_same('Sucursal Centro', $fila['sucursal_nombre']);
});

test('clientes: filtro con_compras excluye a quien no ha comprado', function (): void {
    [$db, $centro] = clientes_prueba_preparar();

    clientes_prueba_cliente($db, 1, 66666666, 'Con Compra', '04140000001', $centro);
    clientes_prueba_cliente($db, 1, 77777777, 'Sin Compra', '04140000002', $centro);
    clientes_prueba_orden($db, 1, $centro, 66666666, '25.00', 1, '2026-01-02');

    $conCompras = clientes_listar($db, 1, ['con_compras' => true]);
    assert_count(1, $conCompras);
    assert_same(66666666, $conCompras[0]['cedula']);

    $todos = clientes_listar($db, 1, ['con_compras' => false]);
    assert_count(2, $todos);
});

test('clientes: búsqueda por nombre (sin distinguir mayúsculas)', function (): void {
    [$db, $centro] = clientes_prueba_preparar();

    clientes_prueba_cliente($db, 1, 10000001, 'Ana Pérez', '04140000101', $centro);
    clientes_prueba_cliente($db, 1, 10000002, 'Beatriz Gómez', '04140000102', $centro);

    $filas = clientes_listar($db, 1, ['q' => 'ana']);
    assert_count(1, $filas);
    assert_same('Ana Pérez', $filas[0]['nombre']);

    assert_count(0, clientes_listar($db, 1, ['q' => 'zzzz']));
});

test('clientes: búsqueda por cédula parcial', function (): void {
    [$db, $centro] = clientes_prueba_preparar();

    clientes_prueba_cliente($db, 1, 12345678, 'Félix Cédula', '04140000201', $centro);
    clientes_prueba_cliente($db, 1, 87654321, 'Gabriela Otra', '04140000202', $centro);

    $filas = clientes_listar($db, 1, ['q' => '3456']);
    assert_count(1, $filas);
    assert_same(12345678, $filas[0]['cedula']);
});

test('clientes: búsqueda por teléfono parcial', function (): void {
    [$db, $centro] = clientes_prueba_preparar();

    clientes_prueba_cliente($db, 1, 20000001, 'Hugo Teléfono', '0414-555-9876', $centro);
    clientes_prueba_cliente($db, 1, 20000002, 'Iris Otro', '0424-111-0000', $centro);

    $filas = clientes_listar($db, 1, ['q' => '9876']);
    assert_count(1, $filas);
    assert_same('Hugo Teléfono', $filas[0]['nombre']);
});

test('clientes: filtro por sucursal', function (): void {
    [$db, $centro, $norte] = clientes_prueba_preparar();

    clientes_prueba_cliente($db, 1, 30000001, 'Juan Centro', '04140000301', $centro);
    clientes_prueba_cliente($db, 1, 30000002, 'Karla Norte', '04140000302', $norte);

    $filas = clientes_listar($db, 1, ['sucursal_id' => $centro]);
    assert_count(1, $filas);
    assert_same('Juan Centro', $filas[0]['nombre']);
    assert_same($centro, $filas[0]['sucursal_id']);

    $filas = clientes_listar($db, 1, ['sucursal_id' => $norte]);
    assert_count(1, $filas);
    assert_same('Karla Norte', $filas[0]['nombre']);
});

test('clientes: ordena por total gastado descendente y nombre ascendente', function (): void {
    [$db, $centro] = clientes_prueba_preparar();

    clientes_prueba_cliente($db, 1, 40000001, 'Zeta', '04140000401', $centro);
    clientes_prueba_cliente($db, 1, 40000002, 'Alfa', '04140000402', $centro);
    clientes_prueba_cliente($db, 1, 40000003, 'Beta', '04140000403', $centro);

    clientes_prueba_orden($db, 1, $centro, 40000001, '500.00', 1, '2026-01-01');
    clientes_prueba_orden($db, 1, $centro, 40000002, '500.00', 1, '2026-01-01');
    clientes_prueba_orden($db, 1, $centro, 40000003, '100.00', 1, '2026-01-01');

    $filas = clientes_listar($db, 1);
    assert_count(3, $filas);
    assert_same('Alfa', $filas[0]['nombre']);
    assert_same('Zeta', $filas[1]['nombre']);
    assert_same('Beta', $filas[2]['nombre']);
});

test('clientes: listar corta en 300 resultados', function (): void {
    [$db, $centro] = clientes_prueba_preparar();

    $stmt = $db->prepare(
        'INSERT INTO `clientes` (`cedula`, `nombre`, `telefono`, `bss_id`, `sucursal_id`)
         VALUES (?, ?, ?, 1, ?)'
    );
    for ($i = 1; $i <= 305; $i++) {
        $cedula = 50000000 + $i;
        $nombre = 'Cliente ' . str_pad((string) $i, 3, '0', STR_PAD_LEFT);
        $telefono = '0414' . str_pad((string) $i, 7, '0', STR_PAD_LEFT);
        $stmt->bind_param('issi', $cedula, $nombre, $telefono, $centro);
        $stmt->execute();
    }
    $stmt->close();

    $filas = clientes_listar($db, 1);
    assert_count(300, $filas);
    assert_same('Cliente 001', $filas[0]['nombre']);
    assert_same('Cliente 300', $filas[299]['nombre']);
});

test('clientes: obtener un cliente y rechazar el de otro negocio', function (): void {
    [$db, $centro] = clientes_prueba_preparar();

    $id = clientes_prueba_cliente($db, 1, 60000001, 'Laura Propia', '04140000601', $centro);
    clientes_prueba_orden($db, 1, $centro, 60000001, '70.00', 1, '2026-01-03');

    $fila = clientes_obtener($db, 1, $id);
    assert_not_null($fila);
    assert_same($id, $fila['id']);
    assert_same('Laura Propia', $fila['nombre']);
    assert_same(1, $fila['compras_count']);
    assert_same(70.0, $fila['total_gastado']);

    assert_null(clientes_obtener($db, 2, $id));
    assert_null(clientes_obtener($db, 1, 999999));
    assert_null(clientes_obtener($db, 1, 0));
});

test('clientes: historial ordenado con cantidad de artículos y sucursal', function (): void {
    [$db, $centro, $norte] = clientes_prueba_preparar();

    $id = clientes_prueba_cliente($db, 1, 70000001, 'Marta Historial', '04140000701', $centro);

    $vieja = clientes_prueba_orden($db, 1, $centro, 70000001, '10.00', 1, '2026-01-10');
    $recienteA = clientes_prueba_orden($db, 1, $norte, 70000001, '20.00', 2, '2026-01-20');
    $recienteB = clientes_prueba_orden($db, 1, $centro, 70000001, '30.00', 4, null, '2026-02-01 08:00:00');

    clientes_prueba_articulo($db, $vieja, 1, $centro, '1');
    clientes_prueba_articulo($db, $recienteA, 1, $norte, '2.500');
    clientes_prueba_articulo($db, $recienteA, 1, $norte, '1');
    clientes_prueba_articulo($db, $recienteB, 1, $centro, '3');
    clientes_prueba_articulo($db, $recienteB, 1, $centro, '1');
    clientes_prueba_articulo($db, $recienteB, 1, $centro, '2');

    // Ruido: orden de otro cliente y orden de la misma cédula en otro negocio.
    clientes_prueba_orden($db, 1, $centro, 70000002, '999.00', 1, '2026-03-01');
    clientes_prueba_orden($db, 2, $centro, 70000001, '999.00', 1, '2026-03-02');

    $filas = clientes_historial($db, 1, $id);
    assert_count(3, $filas);

    assert_same($recienteB, $filas[0]['id'], 'la fecha sin dato usa created');
    assert_same('2026-02-01 08:00:00', $filas[0]['fecha']);
    assert_same(4, $filas[0]['status']);
    assert_same(30.0, $filas[0]['total']);
    assert_same(3, $filas[0]['articulos']);
    assert_same('Sucursal Centro', $filas[0]['sucursal_nombre']);

    assert_same($recienteA, $filas[1]['id'], 'misma fecha: gana el id mayor');
    assert_same(2, $filas[1]['articulos']);
    assert_same(2, $filas[1]['status']);
    assert_same('Sucursal Norte', $filas[1]['sucursal_nombre']);

    assert_same($vieja, $filas[2]['id']);
    assert_same(1, $filas[2]['articulos']);
    assert_same('2026-01-10', $filas[2]['fecha']);
    assert_true($filas[2]['id_pedido'] !== '');
});

test('clientes: historial acota el límite y vacía para otro negocio', function (): void {
    [$db, $centro] = clientes_prueba_preparar();

    $id = clientes_prueba_cliente($db, 1, 80000001, 'Nora Límite', '04140000801', $centro);
    $ids = [];
    for ($i = 1; $i <= 5; $i++) {
        $ids[] = clientes_prueba_orden($db, 1, $centro, 80000001, (string) $i, 1, '2026-01-0' . $i);
    }

    $dos = clientes_historial($db, 1, $id, 2);
    assert_count(2, $dos);
    assert_same($ids[4], $dos[0]['id']);
    assert_same($ids[3], $dos[1]['id']);

    assert_count(1, clientes_historial($db, 1, $id, 0));
    assert_count(5, clientes_historial($db, 1, $id, 999));

    assert_count(0, clientes_historial($db, 2, $id));
    assert_count(0, clientes_historial($db, 1, 999999));
});

test('clientes: resumen cuadra con los datos sembrados', function (): void {
    [$db, $centro] = clientes_prueba_preparar();

    clientes_prueba_cliente($db, 1, 90000001, 'Olga Uno', '04140000901', $centro);
    clientes_prueba_cliente($db, 1, 90000002, 'Pablo Dos', '04140000902', $centro);
    clientes_prueba_cliente($db, 1, 90000003, 'Quena Tres', '04140000903', $centro);

    clientes_prueba_orden($db, 1, $centro, 90000001, '100.00', 1, '2026-01-01');
    clientes_prueba_orden($db, 1, $centro, 90000001, '50.00', 1, '2026-01-02');
    clientes_prueba_orden($db, 1, $centro, 90000002, '50.00', 2, '2026-01-03');
    clientes_prueba_orden($db, 1, $centro, 90000001, '999.00', 3, '2026-01-04');

    $resumen = clientes_resumen($db, 1);

    assert_key('total_clientes', $resumen);
    assert_key('clientes_con_compras', $resumen);
    assert_key('clientes_sin_compras', $resumen);
    assert_key('total_facturado', $resumen);
    assert_key('ticket_promedio', $resumen);

    assert_same(3, $resumen['total_clientes']);
    assert_same(2, $resumen['clientes_con_compras']);
    assert_same(1, $resumen['clientes_sin_compras']);
    assert_same(3, $resumen['total_ordenes'], 'la orden status 3 no es una compra');
    assert_same(200.0, $resumen['total_facturado']);
    assert_same(66.67, $resumen['ticket_promedio']);
});

test('clientes: resumen respeta los filtros q, sucursal y con_compras', function (): void {
    [$db, $centro, $norte] = clientes_prueba_preparar();

    clientes_prueba_cliente($db, 1, 91000001, 'Rosa Centro', '04140001001', $centro);
    clientes_prueba_cliente($db, 1, 91000002, 'Sergio Norte', '04140001002', $norte);
    clientes_prueba_cliente($db, 1, 91000003, 'Tania Centro', '04140001003', $centro);
    clientes_prueba_orden($db, 1, $centro, 91000001, '400.00', 1, '2026-01-01');
    clientes_prueba_orden($db, 1, $norte, 91000002, '60.00', 1, '2026-01-02');

    $soloCompras = clientes_resumen($db, 1, ['con_compras' => true]);
    assert_same(2, $soloCompras['total_clientes']);
    assert_same(0, $soloCompras['clientes_sin_compras']);
    assert_same(460.0, $soloCompras['total_facturado']);
    assert_same(230.0, $soloCompras['ticket_promedio']);

    $centroResumen = clientes_resumen($db, 1, ['sucursal_id' => $centro]);
    assert_same(2, $centroResumen['total_clientes']);
    assert_same(1, $centroResumen['clientes_con_compras']);
    assert_same(1, $centroResumen['clientes_sin_compras']);
    assert_same(400.0, $centroResumen['total_facturado']);

    $porNombre = clientes_resumen($db, 1, ['q' => 'Tania']);
    assert_same(1, $porNombre['total_clientes']);
    assert_same(0, $porNombre['clientes_con_compras']);
    assert_same(0.0, $porNombre['total_facturado']);
    assert_same(0.0, $porNombre['ticket_promedio']);

    $vacio = clientes_resumen($db, 1, ['q' => 'Inexistente']);
    assert_same(0, $vacio['total_clientes']);
    assert_same(0.0, $vacio['total_facturado']);
    assert_same(0.0, $vacio['ticket_promedio']);
});

test('clientes: aislamiento total por negocio', function (): void {
    [$db, $centro] = clientes_prueba_preparar();

    $idUno = clientes_prueba_cliente($db, 1, 92000001, 'Cliente Negocio Uno', '04140001101', $centro);
    $idDos = clientes_prueba_cliente($db, 2, 92000001, 'Cliente Negocio Dos', '04140001102', $centro);

    clientes_prueba_orden($db, 1, $centro, 92000001, '100.00', 1, '2026-01-05');
    clientes_prueba_orden($db, 2, $centro, 92000001, '300.00', 1, '2026-01-06');

    $uno = clientes_listar($db, 1);
    assert_count(1, $uno);
    assert_same($idUno, $uno[0]['id']);
    assert_same(1, $uno[0]['compras_count']);
    assert_same(100.0, $uno[0]['total_gastado']);

    $dos = clientes_listar($db, 2);
    assert_count(1, $dos);
    assert_same($idDos, $dos[0]['id']);
    assert_same(1, $dos[0]['compras_count']);
    assert_same(300.0, $dos[0]['total_gastado']);

    $resumenDos = clientes_resumen($db, 2);
    assert_same(1, $resumenDos['total_clientes']);
    assert_same(300.0, $resumenDos['total_facturado']);

    assert_count(1, clientes_historial($db, 1, $idUno));
    assert_count(0, clientes_historial($db, 1, $idDos));
    assert_null(clientes_obtener($db, 2, $idUno));
    assert_null(clientes_obtener($db, 1, $idDos));
});

test('clientes: total_price vacío o con coma se convierte a número', function (): void {
    [$db, $centro] = clientes_prueba_preparar();

    $id = clientes_prueba_cliente($db, 1, 93000001, 'Tomás Precios', '04140001201', $centro);
    clientes_prueba_orden($db, 1, $centro, 93000001, '12,50', 1, '2026-01-01');
    clientes_prueba_orden($db, 1, $centro, 93000001, '7.25', 1, '2026-01-02');
    clientes_prueba_orden($db, 1, $centro, 93000001, '', 1, '2026-01-03');

    $fila = clientes_obtener($db, 1, $id);
    assert_same(3, $fila['compras_count']);
    assert_same(19.75, $fila['total_gastado']);

    $resumen = clientes_resumen($db, 1);
    assert_same(19.75, $resumen['total_facturado']);
    assert_same(6.58, $resumen['ticket_promedio'], '19.75 / 3 redondeado a dos decimales');
});
