<?php
header('Content-Type: application/json; charset=utf-8');

// Inicialización
include 'la-carta.php';
$cart = new Cart;

require_once('configuracion.php');
require_once('session.php');
require_once(__DIR__ . '/auth.php');
$__bssAuth = (int) ($_SESSION['bss_id'] ?? 0);
$__idAuth = (int) ($_SESSION['id'] ?? 0);
auth_exigir_endpoint($conexion, $__bssAuth, $__idAuth, 'ventas', 'crear');

require("_tasas_cambio.php");
require_once("_canal.php");
require_once(__DIR__ . '/stock_ventas.php');


$query = "SELECT * FROM configuracion WHERE bss_id = $bss_id";
$search = $conexion->query($query);
if ($search->num_rows > 0) {
    while ($rowT = $search->fetch_assoc()) {
        $registro_clientes = $rowT['registro_clientes'];
    }
}




$desscontado = '';

$id_sucursal = $_SESSION["sucursal"];
$bss_id = $_SESSION["bss_id"];

// Obtener configuración del sistema

// Funciones auxiliares
function diaSemana($fecha)
{
    return date('N', strtotime($fecha));
}

function semanaAno($fecha)
{
    return date('W', strtotime($fecha));
}

// Validar acción
if (isset($_REQUEST['action']) && !empty($_REQUEST['action'])) {
    $action = $_REQUEST['action'];

    switch ($action) {
        case 'enviarPedidos':
            procesarCarritos();
            break;

        case 'logErrorVenta':
            logErrorVenta();
            break;
        case 'verificarExistenciaPedido':
            verificarExistenciaPedido();
            break;

        default:
            echo json_encode(['status' => false, 'data' => 'No se ha especificado una acción']);
    }
} else {
    echo json_encode(['status' => false, 'data' => 'No se ha especificado una acción']);
}

// -----------------------------------------------------------
// FUNCIONES
// -----------------------------------------------------------

function verificarExistenciaPedido()
{
    global $conexion;
    header('Content-Type: application/json; charset=utf-8');

    // Recibimos el ID único que viene desde IndexedDB
    $pedido_id = $_REQUEST['pedido_id'] ?? '';

    if (empty($pedido_id)) {
        echo json_encode(['existe' => false, 'error' => 'ID de pedido no proporcionado']);
        exit;
    }

    $stmt = $conexion->prepare("SELECT COUNT(*) AS total FROM orden WHERE id_pedido = ?");

    if ($stmt) {
        $stmt->bind_param("s", $pedido_id);
        $stmt->execute();
        $resultado = $stmt->get_result()->fetch_assoc();

        // Si el conteo es mayor a 0, significa que el pedido ya está seguro en la BD
        if ($resultado && $resultado['total'] > 0) {
            echo json_encode(['existe' => true]);
        } else {
            echo json_encode(['existe' => false]);
        }
        $stmt->close();
    } else {
        echo json_encode(['existe' => false, 'error' => $conexion->error]);
    }
    exit;
}


function logErrorVenta()
{
    global $conexion;
    $pedido = $_REQUEST['pedido'] ?? '';
    $errorMsg = $_REQUEST['error'] ?? '';
    $bss_id = $_SESSION["bss_id"];
    $sucursal_id = $_SESSION["sucursal"];


    $stmt = $conexion->prepare("INSERT INTO errores_ventas (venta, error_msg, bss_id, sucursal_id) VALUES (?, ?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param("ssii", $pedido, $errorMsg, $bss_id, $sucursal_id);
        $stmt->execute();
        echo json_encode(['status' => true]);
    } else {
        echo json_encode(['status' => false, 'error' => $conexion->error]);
    }
}

function procesarCarritos()
{
    $pedidos = $_REQUEST['pedidos'];
    global $conexion;
    // recorre pedidos, cada pedido es un carrito. que posee un 'metodoPago', despacho (puede se placeOrder o placeOrderCredito), y un array de productos
    $pedidos = json_decode($pedidos, true);
    if (empty($pedidos)) {
        echo json_encode(['status' => false, 'data' => 'No hay pedidos para procesar']);
        return;
    }

    $errores = [];
    $ordenIds = [];

    // Inicializar array de órdenes procesadas en sesión si no existe
    if (!isset($_SESSION['processed_orders'])) {
        $_SESSION['processed_orders'] = [];
    }

    foreach ($pedidos as $pedido) {
        $idPedido = $pedido['id'];

        // Verificar si el pedido ya fue procesado
        if (in_array($idPedido, $_SESSION['processed_orders'])) {
            // Ya fue procesado, se ignora pero no se reporta como error para que el cliente limpie la cola
            continue;
        }

        $metodoPago = str_replace('option', '', $pedido['metodoPago']);

        $valorFinalBs = $pedido['valorFinalBs'];
        $valorFinalCop = $pedido['valorFinalCop'];
        $despacho = $pedido['despacho'];
        $productos = $pedido['productos'];
        $idPedido = $pedido['id'];
        $cliente = $pedido['datosCliente'] ?? []; // Cliente puede ser un array vacío si no se proporciona información
        $pagosFraccionados = $pedido['pagosFraccionados'] ?? null; // Desglose del pago fraccionado (tipoPago 8)
        $fechaVentaPedido = $pedido['fechaVenta'] ?? null; // Fecha real de la venta (también si se sincroniza offline después)

        if (empty($productos)) {
            $errores[] = "El pedido con método de pago '$metodoPago' no tiene productos.";
            continue;
        }

        // Crear un nuevo carrito
        $cart = new Cart;

        // Agregar productos al carrito
        foreach ($productos as $producto) {
            agregarAlCarrito($cart, $producto);
        }

        // Procesar la orden según el método de pago
        $tipoVeta = ($despacho == '2' ? 'credito' : 'contado'); // Credito/contado

        $respuesta = procesarOrden(
            $conexion,
            $cart,
            $tipoVeta,
            $despacho,
            $metodoPago,
            $valorFinalBs,
            $valorFinalCop,
            $cliente,
            $idPedido,
            $pagosFraccionados,
            $fechaVentaPedido
        );
        if (!$respuesta['status']) {
            $errores[$idPedido] = $respuesta['data'];
        } else {
            // Marcar como procesado exitosamente
            $_SESSION['processed_orders'][] = $idPedido;
            if (!empty($respuesta['order_id'])) {
                $ordenIds[] = $respuesta['order_id'];
            }

            // Limitar el tamaño del historial para ahorrar memoria (últimos 50)
            if (count($_SESSION['processed_orders']) > 50) {
                array_shift($_SESSION['processed_orders']);
            }
        }

        $cart->destroy();
    }
    if (empty($errores)) {
        echo json_encode(['status' => true, 'data' => 'Venta guardada correctamente.', 'ids' => $ordenIds]);
    } else {
        echo json_encode(['status' => false, 'data' => $errores]);
    }
}



function agregarAlCarrito($cart, $producto)
{
    $mayor = $producto['mayor'] == 'undefined' ? '0' : ($producto['mayor'] ?? 0);

    $itemData = [
        'id' => $producto['id'],
        'name' => $producto['name'],
        'price_C' => $producto['price_C'],
        'price_C_Bs' => $producto['price_C_Bs'],
        'price_C_Cop' => $producto['price_C_Cop'],
        'price' => floatval($producto['price']),
        'pricePeso' => floatval($producto['pricePeso']),
        'priceBolivar' => floatval($producto['priceBolivar']),
        'qty' => $producto['qty'],
        'mayor' => $mayor,
        'cantidadPaca' => $producto['cantidadPaca']
    ];

    $cart->insert($itemData);
}


function es_venta_mayor($cart)
{
    $result = false;

    foreach ($cart->contents() as $item) {
        if ($item['mayor'] == '1') {
            $result = true;
        }
    }
    return $result;
}

/* * Procesa la orden de compra, ya sea al contado o a crédito.
 * @param object $conexion Conexión a la base de datos.
 * @param object $cart Objeto del carrito de compras.
 * @param string $tipoVenta Tipo de venta ( 1 es venta normal. 2 es credito, 3 es descuento, 4 es venta al mayor ).
 * @param int $compraTipo Tipo de compra (1 para detal, 2 para mayor).
 * @param int $pagoTipo Tipo de pago (Punto, biopago, pesos, etc).
 * @param float $precioBs Precio en bolívares.
 * @param float $precioCop Precio en pesos colombianos.
 */

function procesarOrden($conexion, $cart, $tipo = 'contado', $tipoVenta = 1, $pagoTipo = 0, $precioBs = 0, $precioCop = 0, $cliente = ['nombre' => '', 'cedula' => '', 'telefono' => ''], $idPedido = null, $pagosFraccionados = null, $fechaVentaPedido = null)
{
    global $id_sucursal, $bss_id, $registro_clientes;

    if ($cart->total_items() <= 0 || empty($_SESSION['id'])) {
        echo json_encode(['status' => false, 'data' => 'No hay productos en el carrito']);
        return;
    }

    $conexion->begin_transaction();

    try {
        // Datos base
        $precioCopRaw = (float) ($precioCop ?? 0);
        $precioCop = formatPeso($precioCopRaw);

        // Fecha real de la venta: el POS la envía; si es un pedido viejo de offline
        // sin ese campo, se recupera del timestamp con el que se generó su id.
        $tsVenta = false;
        if (is_string($fechaVentaPedido) && trim($fechaVentaPedido) !== '') {
            $tsVenta = strtotime($fechaVentaPedido);
        }
        if (($tsVenta === false || $tsVenta <= 0) && !empty($idPedido) && preg_match('/^(\d{10,13})/', (string) $idPedido, $mId)) {
            $tsVenta = strlen($mId[1]) > 10 ? (int) ($mId[1] / 1000) : (int) $mId[1];
        }
        if ($tsVenta === false || $tsVenta <= 0) {
            $tsVenta = time();
        }
        // Reloj del dispositivo adelantado: no permitir fechas de venta futuras.
        if ($tsVenta > time() + 86400) {
            $tsVenta = time();
        }
        $createdVenta = date('Y-m-d H:i:s', $tsVenta);
        $fechaVenta = date('Y-m-d', $tsVenta);
        $mes = date('Y-m', $tsVenta);
        $ano = date('Y', $tsVenta);
        $semana = date('o-W', $tsVenta);
        $dia = date('N', $tsVenta);

        $valorFinalVenta = $cart->total();
        $compraTipo = 1; // Detal por defecto
        if ($tipo == 'credito') {
            $tipoVenta = 2;
        }

        // verifica el $cart, si hay algun producto al mayor, el statuV pasa a ser 4
        if (es_venta_mayor($cart)) {
            $compraTipo = 4; // Venta al mayor
            if ($tipo == 'credito') {
                $pagoTipo = 4;
            } else {
                $tipoVenta = 4;
            }
        }

        // Pago fraccionado: normaliza y valida el desglose antes de tocar la BD.
        // La cobertura se mide contra los mismos totales que usa el POS: cada
        // moneda con su total completo vale por el 100% del carrito.
        $pf = [];
        if ((string) $pagoTipo === '8') {
            if (!is_array($pagosFraccionados)) {
                throw new Exception('Falta el desglose del pago fraccionado.');
            }
            $clavesFraccion = ['punto', 'pagoMovil', 'transferencia', 'bioPago', 'efectivo', 'dolares', 'pesos'];
            $sumaBs = 0;
            $sumaCop = 0;
            $sumaUsd = 0;
            foreach ($clavesFraccion as $clave) {
                $valor = $pagosFraccionados[$clave] ?? 0;
                if (!is_numeric($valor) || !is_finite((float) $valor) || (float) $valor < 0) {
                    throw new Exception("Monto inválido en el pago fraccionado ($clave).");
                }
                $pf[$clave] = (float) $valor;
            }
            $sumaBs = $pf['punto'] + $pf['pagoMovil'] + $pf['transferencia'] + $pf['bioPago'] + $pf['efectivo'];
            $sumaCop = $pf['pesos'];
            $sumaUsd = $pf['dolares'];
            if (($sumaBs + $sumaCop + $sumaUsd) <= 0) {
                throw new Exception('El pago fraccionado no tiene montos.');
            }

            $totalBs = (float) $precioBs;
            $totalCop = $precioCopRaw;
            $totalUsd = (float) $valorFinalVenta;
            $cobertura = 0;
            if ($totalBs > 0) $cobertura += $sumaBs / $totalBs;
            if ($totalCop > 0) $cobertura += $sumaCop / $totalCop;
            if ($totalUsd > 0) $cobertura += $sumaUsd / $totalUsd;

            if ((1 - $cobertura) * $totalUsd > 0.02) {
                throw new Exception('El pago fraccionado no cubre el total de la venta.');
            }
        }

        $cedula = $cliente['cedula'];

        // Registra los datos del cliente si no existe

        if ($registro_clientes == 1 || $tipo === 'credito') {
            $query = "SELECT * FROM clientes WHERE cedula = ? AND bss_id = ?";
            $stmt = $conexion->prepare($query);
            $stmt->bind_param("si", $cliente['cedula'], $bss_id); // Fix: bss_id faltaba como segundo parámetro
            $stmt->execute();
            $result = $stmt->get_result();
            $stmt->close();

            if ($result->num_rows == 0) {
                // registra el nuevo cliente
                $query = "INSERT INTO clientes (nombre, cedula, telefono, bss_id, sucursal_id) VALUES (?, ?, ?, ?, ?)";
                $stmt = $conexion->prepare($query);
                $stmt->bind_param("ssssi", $cliente['nombre'], $cliente['cedula'], $cliente['telefono'], $bss_id, $id_sucursal);
                $stmt->execute();
                $stmt->close();
            }
        }

        // Idempotencia de sincronización: el id_pedido es único. Si el POS reintenta
        // un pedido offline que ya se guardó, se responde éxito sin duplicarlo.
        if (!empty($idPedido)) {
            $stmtDup = $conexion->prepare("SELECT id FROM orden WHERE id_pedido = ? LIMIT 1");
            if (!$stmtDup) {
                throw new Exception("Error al preparar la validación de duplicados: " . $conexion->error);
            }
            $stmtDup->bind_param("s", $idPedido);
            $stmtDup->execute();
            $duplicado = $stmtDup->get_result()->fetch_assoc();
            $stmtDup->close();
            if ($duplicado) {
                $conexion->rollback();
                $cart->destroy();
                return ['status' => true];
            }
        }

        // Registrar orden
        $stmt = $conexion->prepare("
        INSERT INTO orden (
            status, usuario, total_price, created, modified, fecha,
            semana, ano, total_price_bs, total_price_cop,  tipoPago,
            dia, id_sucursal, bss_id, id_pedido, cliente
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

        if (!$stmt) {
            throw new Exception("Error al preparar la consulta: " . $conexion->error);
        }

        $stmt->bind_param(
            "iissssssddsiiiss",
            $tipoVenta,
            $_SESSION['id'],
            $valorFinalVenta,
            $createdVenta,
            $fechaVenta,
            $mes,
            $semana,
            $ano,
            $precioBs,
            $precioCop,
            $pagoTipo,
            $dia,
            $id_sucursal,
            $bss_id,
            $idPedido,
            $cedula
        );

        if (!$stmt->execute()) {
            if ($conexion->errno == 1062) {
                // Ya se había sincronizado (id_pedido UNIQUE): se cierra sin duplicar.
                $stmt->close();
                $conexion->rollback();
                $cart->destroy();
                return ['status' => true];
            }
            $error = $stmt->error;
            $stmt->close();
            throw new Exception("Error al ejecutar la inserción en orden: " . $error);
        }

        $orderID = $stmt->insert_id;
        $stmt->close();

        if ($orderID <= 0) {
            throw new Exception("No se pudo obtener el ID de la orden insertada.");
        }


        // Guardar artículos


        // Preparar consulta de inserción para orden_articulos
        $insertStmt = $conexion->prepare(
            "INSERT INTO orden_articulos (
            order_id, product_id, quantity, precio, bolivar, peso,
            precio_venta_dolar, precio_venta_bs, precio_venta_cop, id_sucursal, bss_id
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );

        // Preparar consultas para stock
        $stmtStock = $conexion->prepare("SELECT stock, id_stock FROM stock WHERE id_producto = ? AND id_sucursal = ? AND bss_id = ? LIMIT 1");
        // para obtener la cantidad actual
        $updateStmt = $conexion->prepare("UPDATE stock SET stock = ? WHERE id_producto = ? AND id_sucursal = ? AND bss_id = ?");
        $updateStmtMayor = $conexion->prepare("UPDATE stock SET stock = ? WHERE id = ? AND id_sucursal = ? AND bss_id = ?");
        // para actualizar la cantidad actual
        $stmtStockParaMayor = $conexion->prepare("SELECT stock FROM stock WHERE id = ? AND id_sucursal = ? AND bss_id = ? LIMIT 1");
        // Consulta para productos que pertenecen a un combo
        $stmtComboItems = $conexion->prepare("SELECT producto_id, cantidad FROM combo_items WHERE combo_producto_id = ? AND bss_id = ?");


        foreach ($cart->contents() as $item) {

            // Ejecutar inserción del artículo de la orden
            $insertStmt->bind_param(
                "iiddddddddi",
                $orderID,
                $item['id'],
                $item['qty'],
                $item['price_C'],
                $item['price_C_Bs'],
                $item['price_C_Cop'],
                $item['price'],
                $item['priceBolivar'],
                $item['pricePeso'],
                $id_sucursal,
                $bss_id
            );
            // VALIDACIÓN AQUÍ:
            if (!$insertStmt->execute()) {
                throw new Exception("Error al insertar artículo de la orden: " . $insertStmt->error);
            }

            $consumo = canal_consumir(
                $conexion,
                (int) $item['id'],
                (int) $id_sucursal,
                (int) $bss_id,
                (float) $item['qty'],
                (int) $orderID,
                (int) ($_SESSION['id'] ?? 0)
            );
            if (!empty($consumo['error'])) {
                throw new Exception($consumo['error']);
            }
            if (($consumo['modo'] ?? 'NORMAL') === 'CANAL') {
                continue;
            }

            // Verificar si el producto vendido es un combo
            $esCombo = false;
            if ($stmtComboItems) {
                $idProdCombo = (int)$item['id'];
                $stmtComboItems->bind_param("ii", $idProdCombo, $bss_id);
                $stmtComboItems->execute();
                $resCombo = $stmtComboItems->get_result();
                if ($resCombo && $resCombo->num_rows > 0) {
                    $esCombo = true;
                    while ($hijo = $resCombo->fetch_assoc()) {
                        $idHijo = (int)$hijo['producto_id'];
                        $cantHijo = (float)$hijo['cantidad'] * (float)$item['qty'];

                        $consumoHijo = canal_consumir(
                            $conexion,
                            $idHijo,
                            (int) $id_sucursal,
                            (int) $bss_id,
                            $cantHijo,
                            (int) $orderID,
                            (int) ($_SESSION['id'] ?? 0)
                        );
                        if (!empty($consumoHijo['error'])) {
                            throw new Exception($consumoHijo['error']);
                        }
                        if (($consumoHijo['modo'] ?? 'NORMAL') === 'CANAL') {
                            continue;
                        }

                        $stmtStock->bind_param("iii", $idHijo, $id_sucursal, $bss_id);
                        if (!$stmtStock->execute()) {
                            throw new Exception("Error al consultar stock de producto del combo: " . $stmtStock->error);
                        }
                        $resStockHijo = $stmtStock->get_result()->fetch_assoc();
                        $stockNuevoHijo = max(0, (float)($resStockHijo['stock'] ?? 0) - $cantHijo);

                        $updateStmt->bind_param("siii", $stockNuevoHijo, $idHijo, $id_sucursal, $bss_id);
                        if (!$updateStmt->execute()) {
                            throw new Exception("Error al descontar stock de producto del combo: " . $updateStmt->error);
                        }

                        venta_kardex_registrar(
                            $conexion,
                            (int) $bss_id,
                            (int) $id_sucursal,
                            $idHijo,
                            (float) ($resStockHijo['stock'] ?? 0),
                            (float) $stockNuevoHijo,
                            'VENTA',
                            [
                                'referencia_tipo' => 'orden',
                                'referencia_id' => (int) $orderID,
                                'notas' => 'Venta POS (combo)',
                            ]
                        );
                    }
                }
            }

            if ($esCombo) {
                continue;
            }

            if ($item['mayor'] == '1') {

                $stmtStock->bind_param("iii", $item['id'], $id_sucursal, $bss_id);
                if (!$stmtStock->execute()) {
                    throw new Exception("Error al consultar stock mayor: " . $stmtStock->error);
                }
                $result = $stmtStock->get_result()->fetch_assoc();
                $id_stock = $result['id_stock'];



                $stmtStockParaMayor->bind_param("iii", $id_stock, $id_sucursal, $bss_id);
                if (!$stmtStockParaMayor->execute()) {
                    throw new Exception("Error al consultar stock real mayor: " . $stmtStockParaMayor->error);
                }
                $result = $stmtStockParaMayor->get_result()->fetch_assoc();
                $stockAnteriorMayor = (float) ($result['stock'] ?? 0);
                $descontadoMayor = (float) $item['qty'] * (float) $item['cantidadPaca'];
                $stock = max(0, $stockAnteriorMayor - $descontadoMayor);
                // se debe multiplicar por la cantidad


                $updateStmtMayor->bind_param("siii", $stock, $id_stock, $id_sucursal, $bss_id);
                if (!$updateStmtMayor->execute()) {
                    throw new Exception("Error al actualizar stock de mayor: " . $updateStmtMayor->error);
                }

                venta_kardex_stock_id(
                    $conexion,
                    (int) $bss_id,
                    (int) $id_sucursal,
                    (int) $id_stock,
                    -$descontadoMayor,
                    'VENTA',
                    [
                        'referencia_tipo' => 'orden',
                        'referencia_id' => (int) $orderID,
                        'notas' => 'Venta POS (al mayor)',
                    ]
                );
            } else {

                // Actualizar stock
                $stmtStock->bind_param("iii", $item['id'], $id_sucursal, $bss_id);
                if (!$stmtStock->execute()) {
                    throw new Exception("Error al consultar stock detal: " . $stmtStock->error);
                }
                $result = $stmtStock->get_result()->fetch_assoc();
                $stockAnteriorDetal = (float) ($result['stock'] ?? 0);
                $stock = max(0, $stockAnteriorDetal - (float) $item['qty']);


                $updateStmt->bind_param("siii", $stock, $item['id'], $id_sucursal, $bss_id);
                if (!$updateStmt->execute()) {
                    throw new Exception("Error al actualizar stock detal: " . $updateStmt->error);
                }

                venta_kardex_registrar(
                    $conexion,
                    (int) $bss_id,
                    (int) $id_sucursal,
                    (int) $item['id'],
                    $stockAnteriorDetal,
                    (float) $stock,
                    'VENTA',
                    [
                        'referencia_tipo' => 'orden',
                        'referencia_id' => (int) $orderID,
                        'notas' => 'Venta POS',
                    ]
                );
            }
        }

        // Cerrar todas las sentencias
        $insertStmt->close();
        $stmtStock->close();
        $updateStmt->close();
        $updateStmtMayor->close();
        if ($stmtComboItems) {
            $stmtComboItems->close();
        }

        // Guardar artículos



        // Si el pago es fraccionado, guardar el desglose por medio de pago
        if ($pagoTipo == '8' && !empty($pf)) {
            $fracPunto         = $pf['punto'];
            $fracPagoMovil     = $pf['pagoMovil'];
            $fracTransferencia = $pf['transferencia'];
            $fracBioPago       = $pf['bioPago'];
            $fracEfectivo      = $pf['efectivo'];
            $fracPesos         = $pf['pesos'];
            $fracDolares       = $pf['dolares'];

            $stmtFrac = $conexion->prepare("
                INSERT INTO fracciones (id_order, punto, pagoMovil, transferencia, bioPago, efectivo, pesos, dolares, id_sucursal, bss_id)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            if (!$stmtFrac) {
                throw new Exception("Error al preparar el desglose fraccionado: " . $conexion->error);
            }
            $stmtFrac->bind_param(
                "idddddddii",
                $orderID,
                $fracPunto,
                $fracPagoMovil,
                $fracTransferencia,
                $fracBioPago,
                $fracEfectivo,
                $fracPesos,
                $fracDolares,
                $id_sucursal,
                $bss_id
            );
            if (!$stmtFrac->execute()) {
                $errFrac = $stmtFrac->error;
                $stmtFrac->close();
                throw new Exception("Error al guardar el desglose fraccionado: " . $errFrac);
            }
            $stmtFrac->close();
        }

        $conexion->commit(); // Éxito

        $cart->destroy();

        return ['status' => true, 'order_id' => $orderID];
        echo json_encode(['status' => true, 'data' => $msg, 'id' => $orderID]);
    } catch (Exception $e) {
        $conexion->rollback();
        return ['status' => false, 'data' => 'Error al procesar la orden: ' . $e->getMessage()];
    }
}
