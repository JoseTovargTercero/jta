<?php
require_once('configuracion.php');
require_once('session.php');
require_once(__DIR__ . '/auth.php');
$__bssAuth = (int) ($_SESSION['bss_id'] ?? 0);
$__idAuth = (int) ($_SESSION['id'] ?? 0);
auth_exigir_endpoint($conexion, $__bssAuth, $__idAuth, 'stock', 'editar');

require_once('_validador_campos.php');
require_once(__DIR__ . '/stock_kardex.php');

header('Content-Type: application/json');

$response = ['success' => false, 'message' => ''];

$campos_requeridos = ['producto'];
if ($_SESSION["nivel"] == 1) {
    array_push($campos_requeridos, 'sucursal');
}
$validador = new ValidadorCampos($campos_requeridos, 'POST');
$validador->validar();

if ($_POST["cantidad_stock"] == '') {
    $response['message'] = 'La cantidad de stock no puede estar vacía.';
    echo json_encode($response);
    exit;
}


$id            = trim($_POST['producto']);
$cantidad_stock        = floatval($_POST['cantidad_stock']);
$sucursal      = $_SESSION["nivel"] == 1 ? trim($_POST['sucursal']) : $_SESSION["sucursal"];
$bss_id        = $_SESSION["bss_id"];

// Obtener producto actual
$stmt = $conexion->prepare("SELECT S.stock, P.nombre FROM stock AS S 
LEFT JOIN productos AS P ON P.id = S.id_producto 
WHERE id_producto=? AND id_sucursal=? AND S.bss_id=?");
$stmt->bind_param("iii", $id, $sucursal, $bss_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $response['message'] = 'Producto no encontrado.';
    echo json_encode($response);
    exit;
}

$filaStock = $result->fetch_assoc();
$stmt->close();

// El ajuste se registra en el kardex y actualiza el stock en una transacción.
$anterior = (float) ($filaStock['stock'] ?? 0);
try {
    $movimiento = kardex_mover_producto(
        $conexion,
        (int) $bss_id,
        (int) $sucursal,
        (int) $id,
        $cantidad_stock - $anterior,
        'AJUSTE',
        [
            'usuario_id' => (int) ($_SESSION['id'] ?? 0),
            'referencia_tipo' => 'ajuste_manual',
            'notas' => 'Ajuste manual de stock',
        ]
    );
} catch (Throwable $e) {
    $response['message'] = $e->getMessage();
    echo json_encode($response);
    exit;
}

$response['success'] = true;
$response['message'] = 'Producto actualizado y registrado exitosamente.';
$response['anterior'] = $movimiento['anterior'];
$response['nuevo'] = $movimiento['nuevo'];
$response['movimiento_id'] = $movimiento['movimiento_id'];
echo json_encode($response);
