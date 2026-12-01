<?php
require_once('configuracion.php');
require_once('session.php');
require_once(__DIR__ . '/auth.php');
$__bssAuth = (int) ($_SESSION['bss_id'] ?? 0);
$__idAuth = (int) ($_SESSION['id'] ?? 0);
auth_exigir_endpoint($conexion, $__bssAuth, $__idAuth, 'catalogo', 'editar');


header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['validate']) || $_SESSION['validate'] !== 'ok' || empty($_SESSION['bss_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Sesión no válida.']);
    exit;
}

$bssId = (int) $_SESSION['bss_id'];
$nivel = (int) ($_SESSION['nivel'] ?? 2);
if ($nivel !== 1) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Solo el administrador puede cambiar el seguimiento estricto.']);
    exit;
}

$productoId = (int) ($_POST['producto_id'] ?? 0);
$estricto = (int) ($_POST['estricto'] ?? 0) === 1 ? 1 : 0;

if ($productoId <= 0) {
    echo json_encode(['success' => false, 'message' => 'Producto no válido.']);
    exit;
}

$stmt = $conexion->prepare("UPDATE productos SET seguimiento_estricto = ? WHERE id = ? AND bss_id = ?");
$stmt->bind_param('iii', $estricto, $productoId, $bssId);
$stmt->execute();
$stmt->close();

echo json_encode(['success' => true, 'message' => $estricto ? 'Seguimiento estricto activado.' : 'Seguimiento estricto desactivado.', 'estricto' => $estricto]);
