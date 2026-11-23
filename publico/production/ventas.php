<?php
require_once('includes/requires.php');

if (empty($_SESSION['sucursal']) && !empty($_SESSION['bss_id']) && isset($conexion)) {
    $stmtSucAuto = $conexion->prepare("SELECT id FROM sucursales WHERE bss_id = ?");
    if ($stmtSucAuto) {
        $bssIdVal = (int)$_SESSION['bss_id'];
        $stmtSucAuto->bind_param("i", $bssIdVal);
        $stmtSucAuto->execute();
        $resSucAuto = $stmtSucAuto->get_result();
        if ($resSucAuto && $resSucAuto->num_rows === 1) {
            $rowSucAuto = $resSucAuto->fetch_assoc();
            $_SESSION['sucursal'] = (int)$rowSucAuto['id'];
        }
        $stmtSucAuto->close();
    }
}

if (empty($_SESSION['sucursal']) || $_SESSION['sucursal'] == null) {
    define('PAGINA_INICIO', 'seleccion_sucursal.php');
    header('Location: ' . PAGINA_INICIO);
    exit;
}
$nivelUsuario = $_SESSION['nivel'];
$nombreUsuario = $_SESSION['nombre'];
$usuario_id = $_SESSION['id'];
$bss_id = $_SESSION['bss_id'];
$sucursal = $_SESSION['sucursal'];
$sucursal_nombre = '';







$query = "SELECT * FROM configuracion WHERE bss_id = $bss_id";
$search = $conexion->query($query);
if ($search->num_rows > 0) {
    while ($rowT = $search->fetch_assoc()) {
        $tickets = $rowT['tickets'];
        $ticketsFijo = $rowT['bs_ticket'];
        $registro_clientes = $rowT['registro_clientes'];
    }
}



$sql = "SELECT UPPER(nombre) AS nombre FROM sucursales WHERE id = ? AND bss_id = ?";


if ($stmt = $conexion->prepare($sql)) {
    $stmt->bind_param("ii", $sucursal, $bss_id);
    $stmt->execute();
    $stmt->bind_result($sucursal_nombre);

    if ($stmt->fetch()) {
    }

    $stmt->close();
}



require("../../configurar/_calculadrora_precios.php");
$calculadora = new CalculadoraPrecios($pesoDolar, $peso_bolivar, $dolarBolivar, $bolivar_peso, $bcv, $data_monedas);

$topnav = topnav();

include '../../configurar/la-carta.php';
$cart = new Cart;


$_SESSION["ventas"] = "activa";
if (@$_SESSION["dist_ventas"] == "activa") {
    unset($_SESSION["dist_ventas"]);
    $cart->destroy();
}



// Comprobar permiso para venta de productos al mayor
$puede_vender_al_mayor = false;
if ($_SESSION['nivel'] == 1) {
    $puede_vender_al_mayor = true;
} else {
    // Si es empleado, verificar si tiene el permiso asignado
    $stmtPermMayor = $conexion->prepare("
        SELECT 1 FROM users_permisos up
        INNER JOIN menu m ON m.id = up.id_item_menu
        WHERE up.id_user = ? AND m.nombre = 'Venta de productos al mayor'
        LIMIT 1
    ");
    if ($stmtPermMayor) {
        $stmtPermMayor->bind_param("i", $usuario_id);
        $stmtPermMayor->execute();
        $resPermMayor = $stmtPermMayor->get_result();
        if ($resPermMayor && $resPermMayor->num_rows > 0) {
            $puede_vender_al_mayor = true;
        }
        $stmtPermMayor->close();
    }
}

// Modo del buscador: por defecto al mayor. Solo el administrador o quien tenga
// el permiso "Venta de productos al mayor" puede cambiarlo.
$modo_mayor = false;
if ($puede_vender_al_mayor) {
    $modo_mayor = !isset($_SESSION['pos_modo_mayor']) || (bool)$_SESSION['pos_modo_mayor'];
}

// Pre-cargar items de combos para el negocio y sucursal actual
$combos_mapa = [];
$stmtCombos = $conexion->prepare("
    SELECT 
        ci.combo_producto_id,
        ci.producto_id,
        ci.cantidad,
        p.nombre,
        p.origen,
        p.precio_compra,
        p.cantidad_unidades,
        p.mayor,
        COALESCE(s.porcentaje, p.porcentaje, 0) AS porcentaje,
        COALESCE(s.stock, 0) AS stock_hijo
    FROM combo_items ci
    INNER JOIN productos p ON p.id = ci.producto_id
    LEFT JOIN stock s ON s.id_producto = p.id AND s.id_sucursal = ? AND s.bss_id = ?
    WHERE ci.bss_id = ?
");
if ($stmtCombos) {
    $stmtCombos->bind_param("iii", $sucursal, $bss_id, $bss_id);
    $stmtCombos->execute();
    $resCombos = $stmtCombos->get_result();
    while ($rowC = $resCombos->fetch_assoc()) {
        $cid = (int)$rowC['combo_producto_id'];
        $qtyC = (float)$rowC['cantidad'];
        $stkH = (float)$rowC['stock_hijo'];
        $armables = $qtyC > 0 ? (int)floor($stkH / $qtyC) : 0;

        if (!isset($combos_mapa[$cid])) {
            $combos_mapa[$cid] = [
                'stock_disponible' => $armables,
                'items' => []
            ];
        } else {
            if ($armables < $combos_mapa[$cid]['stock_disponible']) {
                $combos_mapa[$cid]['stock_disponible'] = $armables;
            }
        }
        $combos_mapa[$cid]['items'][] = [
            'nombre' => $rowC['nombre'],
            'cantidad' => $qtyC,
            'producto' => [
                'cantidad_unidades' => $rowC['cantidad_unidades'],
                'origen' => $rowC['origen'],
                'precio_compra' => $rowC['precio_compra'],
                'porcentaje' => $rowC['porcentaje'],
                'mayor' => $rowC['mayor']
            ]
        ];
    }
    $stmtCombos->close();
}

$sql = "SELECT 
            p.cantidad_unidades,
            p.origen,
            p.precio_compra,
            s.porcentaje,
            p.nombre,
            p.precio_compra,
            p.cantidad_unidades,
            p.mayor,
            p.es_combo,
            p.id,
            s.stock,
            p.codigo_barras,
            p.unidad,
            p.modo_control,
            pp.modo_control AS padre_modo,
            l.kg_restante AS kg_res,
            lself.kg_restante AS kg_res_propio,
            np.foto_url
        FROM productos p
        INNER JOIN stock s ON p.id = s.id_producto
        LEFT JOIN negocio_productos np ON np.producto_id = p.id AND np.negocio_id = ?
        LEFT JOIN productos pp ON pp.id = p.id_producto_relacionado AND pp.mayor = 0
        LEFT JOIN lotes l ON l.padre_id = pp.id AND l.id_sucursal = s.id_sucursal
             AND l.bss_id = s.bss_id AND l.estado = 'ABIERTO'
        LEFT JOIN lotes lself ON lself.padre_id = p.id AND lself.id_sucursal = s.id_sucursal
             AND lself.bss_id = s.bss_id AND lself.estado = 'ABIERTO'
        WHERE p.activo = 0
        AND s.id_sucursal = ?
        AND s.bss_id = ?
        AND s.visible_venta = 1";

if (!$puede_vender_al_mayor) {
    $sql .= " AND (p.mayor IS NULL OR p.mayor != '1')";
}

$stmt = $conexion->prepare($sql);
$stmt->bind_param("iii", $bss_id, $sucursal, $bss_id);
$stmt->execute();
$result = $stmt->get_result();

$data = [];
$codigos = [];
$productos_por_id = [];

// Imágenes disponibles: una sola lectura de directorios al iniciar (evita 404 en consola).
// ventas.php está en publico/production/, así que iseller_store queda 2 niveles arriba.
$imgRoot = __DIR__ . '/../../iseller_store';
$listarArchivos = function ($dir) {
    $set = [];
    if (is_dir($dir)) {
        foreach ((array) @scandir($dir) as $f) {
            if ($f !== '.' && $f !== '..') $set[$f] = true;
        }
    }
    return $set;
};
$setOptimized = $listarArchivos($imgRoot . '/assets/img/stock/optimized');
$setStock     = $listarArchivos($imgRoot . '/assets/img/stock');
$setTienda    = $listarArchivos($imgRoot . '/assets/img/tiendas/' . (int) $bss_id);

if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $nombre = strtoupper($row["nombre"]);
        $nombre = preg_replace('/[^A-Za-z0-9\s]/', '', $nombre);
        $precios = $calculadora->calcularPrecios($row);
        $codigo = trim($row['codigo_barras']);

        // Formatear nombre
        /* PRODUCTOS PARA LA BUSQUEDA */

        $mayor = floatval($row['mayor']);
        // Al mayor se vende la paca completa: el costo es el del paquete, no el unitario
        // (si no, la ganancia de esas ventas sale multiplicada por cantidad_unidades).
        $valorUnidad = $mayor == 1
            ? (float) $row['precio_compra']
            : (float) $row['precio_compra'] / (float) $row['cantidad_unidades'];

        // Resolver UNA sola ruta de imagen que exista en disco (o vacío).
        $fotoUrl = trim($row['foto_url'] ?? '');
        $imgRef = '';
        if ($fotoUrl !== '' && isset($setTienda[basename($fotoUrl)])) {
            $imgRef = $fotoUrl; // foto subida por el negocio
        } elseif (isset($setOptimized[$row['id'] . '.webp'])) {
            $imgRef = 'assets/img/stock/optimized/' . $row['id'] . '.webp';
        } elseif (isset($setStock[$row['id'] . '.png'])) {
            $imgRef = 'assets/img/stock/' . $row['id'] . '.png';
        }

        $esCombo = (int)($row['es_combo'] ?? 0);
        $padreCanal = (string)($row['padre_modo'] ?? '') === 'CANAL';
        $selfCanal = (string)($row['modo_control'] ?? 'NORMAL') === 'CANAL';
        $esCanal = $padreCanal || $selfCanal;
        $kgRes = $padreCanal ? (float)($row['kg_res'] ?? 0) : (float)($row['kg_res_propio'] ?? 0);

        if ($esCombo === 1 && isset($combos_mapa[$row['id']])) {
            $stockProducto = $combos_mapa[$row['id']]['stock_disponible'];
        } elseif ($esCanal) {
            $empaque = max(1.0, (float)$row['cantidad_unidades']);
            $stockProducto = $mayor == 1 ? floor($kgRes / $empaque) : $kgRes;
        } else {
            $stockProducto = $row['stock'];
        }
        $comboItemsProd = ($esCombo === 1 && isset($combos_mapa[$row['id']]))
            ? $combos_mapa[$row['id']]['items']
            : [];

        // Un combo mixto se vende por la suma exacta de lo que el POS muestra
        // por cada producto hijo, para que no difiera de venderlos por separado.
        if ($esCombo === 1 && isset($combos_mapa[$row['id']]) && strtolower(trim((string)($row['origen'] ?? ''))) === 'm') {
            $sumDolar = 0.0;
            $sumBs = 0.0;
            $sumPeso = 0.0;
            foreach ($combos_mapa[$row['id']]['items'] as $ci) {
                if (!isset($ci['producto'])) continue;
                $preciosHijo = $calculadora->calcularPrecios($ci['producto']);
                $qtyHijo = (float)$ci['cantidad'];
                $sumDolar += (float)$preciosHijo['precio_venta_dolar'] * $qtyHijo;
                $sumBs += (float)$preciosHijo['precio_venta_bs'] * $qtyHijo;
                $sumPeso += (float)$preciosHijo['precio_venta_peso'] * $qtyHijo;
            }
            if ($sumDolar > 0) {
                $precios['precio_venta_dolar'] = round($sumDolar, 2);
                $precios['precio_venta_bs'] = round($sumBs, 2);
                $precios['precio_venta_peso'] = round($sumPeso, 2);
            }
        }

        $productos_por_id[$row['id']] = [
            'id' => $row['id'],
            'stock' => $stockProducto,
            'porcentaje' => $row['porcentaje'],
            'nombre' => $row['nombre'],
            'cantidad_unidades' => $row['cantidad_unidades'],
            'codigo' => $row['codigo_barras'],
            'foto' => $imgRef,
            'mayor' => $mayor,
            'es_combo' => $esCombo,
            'combo_items' => $comboItemsProd,
            'origen' => $row['origen'], // 'v' venezolano / 'c' colombiano (para conversión por producto)
            "precio_dolar_visible" => $precios['precio_venta_dolar'], // Precio de Venta
            "precio_peso_visible" => $precios['precio_venta_peso'], // Precio de Venta
            "precio_bs_visible" => $precios['precio_venta_bs'], // Precio de Venta
            'price_C' => $valorUnidad, // precio de compra
            'price_C_Bs' => $valorUnidad * $dolarBolivar, // precio de compra
            'price_C_Cop' => $valorUnidad * $pesoDolar, // precio de compra
            'cantidadPaca' => $row['cantidad_unidades'],
            'unidad' => $mayor == 1 ? 'UND' : ($row['unidad'] ?? 'UND'),
            'paso' => ($mayor != 1 && ($row['unidad'] ?? 'UND') === 'KG') ? 0.01 : 1,
            'modo_control' => $esCanal ? 'CANAL' : 'NORMAL'
        ];
        /* PRODUCTOS PARA LA BUSQUEDA */



        //  PARA LA BUSQUEDA POR CODIGO DE BARRA  
        // Quien puede vender al mayor también puede escanear sus códigos; el modo
        // del buscador decide cuáles se muestran.
        if (strlen($codigo) > 5 && ($puede_vender_al_mayor || $row['mayor'] != '1')) {


            $data["$codigo"] = [
                'id' => $row['id'],
                'stock' => $stockProducto,
                'codigo' => trim($codigo),
                'nombre' => $nombre,
                'foto' => $imgRef,
                'precio_dolar_visible' => $precios['precio_venta_dolar'],
                'precio_peso_visible' => $precios['precio_venta_peso'],
                'precio_bs_visible' => $precios['precio_venta_bs'],
                'mayor' => $row['mayor'],
                'es_combo' => $esCombo,
                'combo_items' => $comboItemsProd,
                'unidad' => $mayor == 1 ? 'UND' : ($row['unidad'] ?? 'UND'),
                'paso' => ($mayor != 1 && ($row['unidad'] ?? 'UND') === 'KG') ? 0.01 : 1,
                'modo_control' => $esCanal ? 'CANAL' : 'NORMAL',
            ];

            $codigos[] = $codigo;
        }
    }
}

$stmt->close();


// ── Ranking: 9 productos más vendidos de la sucursal (últimas 100 ventas válidas) ──
require_once(__DIR__ . '/includes/top_vendidos.php');
$top_vendidos_ids = calcular_top_vendidos($conexion, $sucursal);


// Obtener clientes
$clientes = [];
$sql = "SELECT cedula, nombre, telefono FROM clientes WHERE bss_id = ?";
$stmt = $conexion->prepare($sql);
$stmt->bind_param("i", $bss_id);

if ($stmt->execute()) {
    $result = $stmt->get_result();
    while ($cliente = $result->fetch_assoc()) {
        $clientes[$cliente['cedula']] = [
            $cliente['nombre'],
            $cliente['telefono']
        ];
    }
}
$stmt->close();

?>




<!DOCTYPE html>
<html lang='es'>

<head>

    <title>Ventas</title>
    <?php require_once('includes/headers.php'); ?>
    <link rel="stylesheet" href="theme.css">
    <!-- Sin defer: el script inline del POS usa Fuse y Dexie en el parseo,
         y los scripts con defer se ejecutan después (Fuse is not defined). -->
    <script src="../vendors/fuse/fuse.min.js"></script>
    <script src="../vendors/dexie/dexie.min.js"></script>
    <script src="../vendors/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
</head>



<style>
    :root {
        --dash-bg: #FAF6ED;
        --dash-card: #FFFFFF;
        --dash-border: #E7DFD2;
        --dash-mint: #A30A12;
        --dash-mint-dim: rgba(163, 10, 18, 0.12);
        --dash-text: #241A15;
        --dash-text-muted: #6A5A4C;
        --dash-danger: #B3261E;
        --dash-info: #C79838;
    }

    .right_col {
        background: var(--dash-bg);
        min-height: 100vh;
        padding: 24px 28px !important;
    }

    .x_title {
        border-bottom: 1px solid var(--dash-border) !important;
        padding-bottom: 14px !important;
    }

    .x_title h2 {
        color: var(--dash-text) !important;
        font-size: 15px !important;
        font-weight: 600 !important;
    }

    .x_title .text-danger {
        color: var(--dash-danger) !important;
    }

    .caja-cerrada-container {
        border-radius: 12px;
        padding: 2rem;
        text-align: center;
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
        max-width: 400px;
        margin: 20px auto;
        border: 1px solid var(--dash-border);
        background: var(--dash-card);
        font-family: 'Segoe UI', Roboto, sans-serif;
    }

    .caja-cerrada-container h2 {
        color: var(--dash-text);
        margin-bottom: 1.5rem;
        font-size: 1.8rem;
        font-weight: 600;
    }

    .btn-primary {
        background: linear-gradient(135deg, #A30A12, #7B070D);
        color: white;
        border: none;
        padding: 0.8rem 1.5rem;
        font-size: 1rem;
        font-weight: 600;
        border-radius: 8px;
        cursor: pointer;
        transition: all 0.2s ease;
        box-shadow: 0 3px 12px rgba(163, 10, 18, 0.25);
    }

    .btn-primary:hover {
        transform: translateY(-1px);
        box-shadow: 0 6px 20px rgba(163, 10, 18, 0.35);
        background: linear-gradient(135deg, #A30A12, #7B070D);
        color: white;
    }

    .btn-primary:active {
        transform: scale(0.98);
    }

    .btn-secondary {
        color: var(--dash-text-muted) !important;
        background-color: var(--dash-border) !important;
        border: none !important;
        border-radius: 8px !important;
        padding: 7px 18px !important;
        font-size: 13px !important;
    }

    /* Pie del modal de despacho: Cancelar, Atrás y Continuar del mismo tamaño */
    #modalDespacho .modal-footer {
        padding-top: 15px !important;
    }

    #modalDespacho .modal-footer .btn {
        padding: 7px 18px !important;
        font-size: 13px !important;
        border-radius: 8px !important;
        min-width: 110px;
    }

    #modalDespacho #btnNotaEntrega {
        margin-left: 0 !important;
    }

    .btn-success {
        background: linear-gradient(135deg, #A30A12, #7B070D) !important;
        border: none !important;
        border-radius: 8px !important;
        color: #fff !important;
        font-weight: 600 !important;
        font-size: 12px !important;
        padding: 7px 16px !important;
        box-shadow: 0 2px 8px rgba(163, 10, 18, 0.2) !important;
        transition: all 0.2s ease !important;
    }

    .btn-success:hover {
        transform: translateY(-1px) !important;
        box-shadow: 0 4px 14px rgba(163, 10, 18, 0.35) !important;
    }

    .btn-dark {
        background: rgba(36, 26, 21, 0.04) !important;
        border: 1px solid var(--dash-border) !important;
        border-radius: 8px !important;
        color: var(--dash-text) !important;
        font-weight: 600 !important;
        font-size: 12px !important;
        padding: 8px 16px !important;
        transition: all 0.2s ease !important;
    }

    .btn-dark:hover {
        background: rgba(36, 26, 21, 0.06) !important;
        border-color: var(--dash-mint) !important;
        color: var(--dash-mint) !important;
    }

    .btn-danger {
        background: rgba(179, 38, 30, 0.15) !important;
        border: 1px solid rgba(179, 38, 30, 0.3) !important;
        border-radius: 8px !important;
        color: var(--dash-danger) !important;
        font-weight: 600 !important;
        transition: all 0.2s ease !important;
    }

    .btn-danger:hover {
        background: rgba(179, 38, 30, 0.25) !important;
    }

    .btn-outline-secondary {
        background: transparent !important;
        border: 1px solid var(--dash-border) !important;
        border-radius: 8px !important;
        color: var(--dash-text-muted) !important;
    }

    .btn-outline-secondary:hover {
        border-color: var(--dash-text-muted) !important;
        color: var(--dash-text) !important;
        background: rgba(36, 26, 21, 0.03) !important;
    }

    .btn-outline-success {
        background: transparent !important;
        border: 1px solid rgba(163, 10, 18, 0.3) !important;
        border-radius: 8px !important;
        color: var(--dash-mint) !important;
    }

    .btn-outline-success:hover {
        background: rgba(163, 10, 18, 0.1) !important;
        border-color: var(--dash-mint) !important;
    }

    .btn-outline-danger {
        background: transparent !important;
        border: 1px solid rgba(179, 38, 30, 0.3) !important;
        border-radius: 8px !important;
        color: var(--dash-danger) !important;
    }

    .btn-outline-danger:hover {
        background: rgba(179, 38, 30, 0.1) !important;
        border-color: var(--dash-danger) !important;
    }

    /* Centrado del icono dentro de los botones de acción del carrito */
    .btn-outline-success,
    .btn-outline-secondary,
    .btn-outline-danger {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        line-height: 1;
    }

    .modal-cierre-seccion {
        font-size: 0.85rem;
        font-weight: 700;
        color: var(--dash-text);
        margin: 16px 0 8px;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .section-card {
        border: 1px solid var(--dash-border);
        border-radius: 10px;
        padding: 15px;
        margin-bottom: 12px;
        background: var(--dash-bg);
    }

    .section-card.cash {
        border-left: 4px solid var(--dash-mint);
    }

    .section-card.digital {
        border-left: 4px solid var(--dash-info);
    }

    .section-card.fondo {
        border-left: 4px solid #f5b45b;
        background: rgba(245, 180, 91, 0.06);
    }

    .cierre-label {
        font-size: 0.7rem;
        font-weight: 600;
        color: var(--dash-text-muted);
        margin-bottom: 3px;
        letter-spacing: 0.3px;
    }

    .input-group-text {
        min-width: 52px;
        justify-content: center;
        font-weight: 600;
        background: var(--dash-bg);
        color: var(--dash-text-muted);
        border-color: var(--dash-border);
    }

    .form-control {
        background: var(--dash-bg) !important;
        border: 1px solid var(--dash-border) !important;
        color: var(--dash-text) !important;
        border-radius: 8px !important;
        font-size: 13px !important;
    }

    .form-control:focus {
        border-color: var(--dash-mint) !important;
        box-shadow: 0 0 0 2px rgba(163, 10, 18, 0.15) !important;
    }

    select.form-control {
        background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%238892a0' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M2 5l6 6 6-6'/%3e%3c/svg%3e") !important;
        background-repeat: no-repeat !important;
        background-position: right 0.75rem center !important;
        background-size: 16px 12px !important;
        -webkit-appearance: none !important;
        -moz-appearance: none !important;
        appearance: none !important;
    }

    .scroll-area {
        max-height: 70vh;
        overflow-y: auto;
        padding-right: 6px;
    }

    .swal2-container {
        z-index: 99999;
    }

    .precio {
        font-size: 1rem;
    }

    .item {
        padding: 5px;
        border-bottom: 1px solid var(--dash-border);
    }

    .hide {
        display: none !important;
    }

    .loader {
        width: 48px;
        height: 6px;
        display: block;
        margin: auto;
        position: relative;
        border-radius: 4px;
        color: #FFF;
        box-sizing: border-box;
        animation: animloader 0.6s linear infinite;
    }

    @keyframes animloader {
        0% {
            box-shadow: -10px 20px, 10px 35px, 0px 50px
        }

        25% {
            box-shadow: 0px 20px, 0px 35px, 10px 50px
        }

        50% {
            box-shadow: 10px 20px, -10px 35px, 0px 50px
        }

        75% {
            box-shadow: 0px 20px, 0px 35px, -10px 50px
        }

        100% {
            box-shadow: -10px 20px, 10px 35px, 0px 50px
        }
    }

    .contenedor-loader {
        z-index: 99999;
        background-color: #0000006b;
        height: 100%;
        width: 100%;
        place-items: center;
        display: grid;
        position: fixed;
    }

    .dgrid-center {
        display: grid;
        place-items: center;
    }

    .responsi {
        height: 80%;
        overflow-y: auto;
    }

    .responsi::-webkit-scrollbar {
        height: 7px;
        width: 7px;
        background: transparent;
        margin-bottom: 15px;
    }

    .responsi::-webkit-scrollbar-thumb {
        background: var(--dash-mint);
        border-radius: 5px;
    }

    .table thead th {
        vertical-align: bottom;
        border-bottom: 1px solid var(--dash-border) !important;
        color: var(--dash-text-muted);
        font-weight: 600;
        font-size: 12px;
        text-transform: uppercase;
        letter-spacing: 0.3px;
    }

    .table td,
    .table th {
        padding: 8px 6px !important;
        vertical-align: middle;
        color: var(--dash-text);
        border-color: var(--dash-border) !important;
    }

    .table-striped tbody tr:nth-of-type(odd) {
        background: rgba(255, 255, 255, 0.02) !important;
    }

    .table-striped tbody tr:hover {
        background: rgba(163, 10, 18, 0.04) !important;
    }

    .input-td {
        text-align: center;
        border-radius: 5px;
        max-width: 50px;
        min-height: 25px;
        background: var(--dash-bg) !important;
        color: var(--dash-text) !important;
        border: 1px solid var(--dash-border) !important;
    }

    #result-escaner {
        width: -webkit-fill-available;
    }

    #tabla_resultado_codigo_producto td:nth-child(1) {
        display: grid;
        place-items: center;
    }

    .text-total {
        font-size: 1rem;
        font-weight: bold;
    }

    .text-muted {
        color: var(--dash-text-muted) !important;
    }

    .text-danger {
        color: var(--dash-danger) !important;
    }

    .text-success {
        color: var(--dash-mint) !important;
    }

    .text-info {
        color: var(--dash-info) !important;
    }

    .cart {
        height: 100%;
        display: flex;
        flex-direction: column;
        place-content: space-between;
    }

    .btn-group-sm>.btn,
    .btn-sm {
        font-size: 0.64rem !important;
        padding: .20rem .34rem;
    }

    .totales-pendiente {
        gap: 5px;
    }

    /* Alerta de pedidos web: campanita compacta que se expande al pasar el mouse.
       Absoluta para no desplazar el <ul> de pestañas; al expandirse se superpone a él. */
    .pedidos-web-alert {
        gap: 8px;
        border-radius: 10px;
        padding: 8px 12px;
        border: 1px solid rgba(245, 180, 91, 0.35);
        background: var(--dash-card);
        color: #f5b45b;
        overflow: hidden;
        max-width: 46px;
        white-space: nowrap;
        position: absolute;
        left: 0;
        top: 50%;
        transform: translateY(-50%);
        z-index: 20;
        cursor: pointer;
        transition: max-width 0.35s ease;
    }

    .pedidos-web-alert .pedidos-web-icon {
        font-size: 20px;
        flex: 0 0 auto;
        transform-origin: top center;
        animation: campanita 1.4s ease-in-out infinite;
    }

    .pedidos-web-alert .pedidos-web-texto {
        flex: 0 0 auto;
        opacity: 0;
        transition: opacity 0.2s ease;
    }

    .pedidos-web-alert:hover {
        max-width: 480px;
    }

    .pedidos-web-alert:hover .pedidos-web-icon {
        animation: none;
    }

    .pedidos-web-alert:hover .pedidos-web-texto {
        opacity: 1;
    }

    /* Sacudida tipo campanita mientras está compacta */
    @keyframes campanita {

        0%,
        100% {
            transform: rotate(0deg);
        }

        10% {
            transform: rotate(16deg);
        }

        20% {
            transform: rotate(-14deg);
        }

        30% {
            transform: rotate(11deg);
        }

        40% {
            transform: rotate(-8deg);
        }

        50% {
            transform: rotate(5deg);
        }

        60% {
            transform: rotate(-3deg);
        }

        70% {
            transform: rotate(0deg);
        }
    }

    /* En pantallas sin hover (táctil) siempre visible */
    @media (hover: none) {
        .pedidos-web-alert {
            max-width: 480px;
        }

        .pedidos-web-alert .pedidos-web-texto {
            opacity: 1;
        }

        .pedidos-web-alert .pedidos-web-icon {
            animation: none;
        }
    }

    /* ═══ Responsive: WebView de la app (teléfono / pantalla táctil) ═══ */

    @media (max-width: 991px) {
        .right_col {
            padding: 16px 14px !important;
        }
    }

    @media (max-width: 640px) {
        .right_col {
            padding: 14px 12px !important;
        }
    }

    /* La campanita de pedidos web era absolute y se pisaba con las pestañas.
       En pantalla angosta (o táctil, donde no hay hover) pasa a ser una banda
       encima de las pestañas, a todo el ancho. */
    @media (max-width: 768px), (hover: none) {
        #control-tabs {
            flex-direction: column;
            align-items: stretch;
        }

        .pedidos-web-alert {
            position: static;
            transform: none;
            order: -1;
            max-width: none;
            width: 100%;
            padding: 10px 14px;
            white-space: normal;
            justify-content: center;
        }

        .pedidos-web-alert .pedidos-web-texto,
        .pedidos-web-alert:hover .pedidos-web-texto {
            opacity: 1;
        }

        .pedidos-web-alert .pedidos-web-icon,
        .pedidos-web-alert:hover .pedidos-web-icon {
            animation: none;
        }
    }

    /* Pestañas deslizables en el teléfono (antes se partían en dos filas) */
    @media (max-width: 640px) {
        #myTab {
            flex-wrap: nowrap;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            scrollbar-width: none;
            padding-bottom: 2px;
        }

        #myTab::-webkit-scrollbar {
            display: none;
        }

        #myTab .nav-item {
            flex: 0 0 auto;
        }

        #myTab .nav-link {
            white-space: nowrap;
        }
    }

    /* Modal dark theme */
    .modal-content {
        background: var(--dash-card) !important;
        border: 1px solid var(--dash-border) !important;
        border-radius: 14px !important;
    }

    .modal-header {
        border-bottom: 1px solid var(--dash-border) !important;
    }

    .modal-header .modal-title {
        color: var(--dash-text) !important;
        font-weight: 600 !important;
    }

    .modal-header .close {
        color: var(--dash-text) !important;
        opacity: 0.8;
        text-shadow: none;
        font-size: 1.5rem;
        line-height: 1;
        padding: 0;
        margin: 0;
    }

    .modal-header .close:hover {
        color: var(--dash-mint) !important;
        opacity: 1;
    }

    .modal-body {
        color: var(--dash-text);
    }

    .modal-footer {
        border-top: 1px solid var(--dash-border) !important;
    }

    .modal-body label {
        color: var(--dash-text-muted);
        font-weight: 600;
        font-size: 13px;
    }

    .modal-body small.text-muted,
    .modal-body .text-muted {
        color: var(--dash-text-muted) !important;
    }

    /* Dashboard-style filter buttons (replaces old btn-dark buttons in botones-container) */
    .botones-container .btn-dark {
        background: rgba(36, 26, 21, 0.04) !important;
        border: 1px solid var(--dash-border) !important;
        border-radius: 8px !important;
        color: var(--dash-text) !important;
        font-weight: 600 !important;
        font-size: 12px !important;
        padding: 10px 12px !important;
        transition: all 0.2s ease !important;
        text-transform: uppercase;
        letter-spacing: 0.3px;
    }

    .botones-container .btn-dark:hover {
        background: rgba(163, 10, 18, 0.1) !important;
        border-color: var(--dash-mint) !important;
        color: var(--dash-mint) !important;
    }

    .botones-container .btn-danger {
        background: rgba(179, 38, 30, 0.12) !important;
        border: 1px solid rgba(179, 38, 30, 0.25) !important;
        border-radius: 8px !important;
        color: var(--dash-danger) !important;
        font-weight: 600 !important;
        font-size: 12px !important;
        padding: 10px 12px !important;
        text-transform: uppercase;
        letter-spacing: 0.3px;
        transition: all 0.2s ease !important;
    }

    .botones-container .btn-danger:hover {
        background: rgba(179, 38, 30, 0.2) !important;
    }

    #btn-vender {
        background: linear-gradient(135deg, var(--dash-mint), #7B070D) !important;
        border: none !important;
        border-radius: 8px !important;
        color: #fff !important;
        font-weight: 700 !important;
        font-size: 13px !important;
        padding: 10px 16px !important;
        box-shadow: 0 3px 12px rgba(163, 10, 18, 0.25) !important;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        transition: all 0.2s ease !important;
    }

    #btn-vender:hover {
        transform: translateY(-2px) !important;
        box-shadow: 0 6px 20px rgba(163, 10, 18, 0.4) !important;
    }

    /* Nav tabs dark theme */
    .nav-tabs {
        border-bottom: 1px solid var(--dash-border) !important;
    }

    .nav-tabs .nav-link {
        color: var(--dash-text-muted) !important;
        border: none !important;
        border-radius: 0 !important;
        font-weight: 600 !important;
        font-size: 13px !important;
        padding: 10px 16px !important;
        transition: all 0.2s ease !important;
        position: relative;
    }

    .nav-tabs .nav-link:hover {
        color: var(--dash-text) !important;
        background: rgba(255, 255, 255, 0.03) !important;
    }

    .nav-tabs .nav-link.active {
        color: var(--dash-mint) !important;
        background: transparent !important;
        border-bottom: 2px solid var(--dash-mint) !important;
    }

    /* Links in dark mode */
    a {
        transition: color 0.2s ease;
    }

    a:hover {
        color: var(--dash-mint) !important;
    }

    /* Dropdown menu dark */
    .dropdown-menu {
        background: var(--dash-card) !important;
        border: 1px solid var(--dash-border) !important;
        border-radius: 10px !important;
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.3) !important;
    }

    .dropdown-item {
        color: var(--dash-text) !important;
        transition: all 0.15s ease !important;
    }

    .dropdown-item:hover {
        background: rgba(163, 10, 18, 0.08) !important;
        color: var(--dash-mint) !important;
    }


    /* Badge dark */
    .badge {
        background: rgba(36, 26, 21, 0.04) !important;
        color: var(--dash-text-muted) !important;
        font-weight: 600 !important;
        padding: 4px 10px !important;
        border-radius: 6px !important;
    }

    /* Badge info / success / danger overrides */
    .badge.bg-info {
        background: rgba(199, 152, 56, 0.15) !important;
        color: var(--dash-info) !important;
    }

    .badge.bg-success {
        background: rgba(163, 10, 18, 0.15) !important;
        color: var(--dash-mint) !important;
    }

    .badge.bg-danger {
        background: rgba(179, 38, 30, 0.15) !important;
        color: var(--dash-danger) !important;
    }

    .badge.bg-warning {
        background: rgba(245, 180, 91, 0.15) !important;
        color: #f5b45b !important;
    }

    .table .btn.btn-sm.btn-success {
        padding: 4px 10px !important;
        font-size: 11px !important;
    }

    .badge-subtle-success {
        background: rgba(163, 10, 18, 0.12) !important;
        color: var(--dash-mint) !important;
        border: none !important;
        font-weight: 600 !important;
        padding: 4px 10px !important;
        border-radius: 6px !important;
        font-size: 11px !important;
    }

    /* Button group fix: join buttons as a single visual unit */
    .btn-group .btn-success {
        border: none !important;
        border-radius: 0 !important;
    }

    .btn-group>.btn-success:first-child {
        border-radius: 8px 0 0 8px !important;
    }

    .btn-group>.btn-group:last-child>.btn-success:first-child {
        border-radius: 0 8px 8px 0 !important;
    }

    .btn-group>.btn-group:first-child>.btn-success:first-child {
        border-radius: 8px 0 0 8px !important;
    }

    /* Divider line between grouped buttons */
    .btn-group>.btn-success+.btn-success,
    .btn-group>.btn-success+.btn-group>.btn-success:first-child,
    .btn-group>.btn-group+.btn-success {
        border-left: 1px solid rgba(0, 0, 0, 0.2) !important;
    }

    .cart-empty-state {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        padding: 60px 20px;
        color: var(--dash-text-muted);
    }

    .cart-empty-state ion-icon {
        font-size: 56px;
        margin-bottom: 16px;
        opacity: 0.4;
    }

    .cart-empty-state p {
        margin: 0;
        text-align: center;
        font-size: 14px;
        line-height: 1.6;
        color: var(--dash-text-muted);
    }

    .cart-empty-state p b {
        color: var(--dash-mint);
        font-weight: 700;
    }

    /* Botones de caja (Búsqueda / Cerrar caja) en una sola línea */
    .acciones-caja {
        display: flex;
        flex-direction: row;
        align-items: center;
        gap: 8px;
    }

    .acciones-caja .btn,
    .acciones-caja .modo-mayor-switch {
        height: 32px !important;
        margin: 0 !important;
        padding: 0 16px !important;
        font-size: 12px !important;
        line-height: 1;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    /* Botón de modo de venta (mayor / detal) con check */
    .modo-mayor-switch {
        position: relative;
        gap: 8px;
        border: 1px solid var(--dash-border);
        border-radius: 8px;
        background: rgba(36, 26, 21, 0.04);
        color: var(--dash-text-muted);
        font-weight: 600;
        cursor: pointer;
        user-select: none;
        white-space: nowrap;
        transition: border-color 0.2s ease, color 0.2s ease;
    }

    .modo-mayor-switch:hover {
        border-color: var(--dash-mint);
        color: var(--dash-mint);
    }

    .modo-mayor-switch input {
        position: absolute;
        opacity: 0;
        width: 1px;
        height: 1px;
        margin: 0;
        pointer-events: none;
    }

    .modo-mayor-check {
        width: 16px;
        height: 16px;
        flex: 0 0 16px;
        border: 1.5px solid var(--dash-text-muted);
        border-radius: 4px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: transparent;
        transition: background 0.15s ease, border-color 0.15s ease;
    }

    .modo-mayor-check::after {
        content: "";
        width: 8px;
        height: 4px;
        border-left: 2px solid #fff;
        border-bottom: 2px solid #fff;
        margin-top: -2px;
        transform: rotate(-45deg) scale(0);
        transition: transform 0.15s ease;
    }

    .modo-mayor-switch:hover .modo-mayor-check {
        border-color: var(--dash-mint);
    }

    .modo-mayor-switch input:checked+.modo-mayor-check {
        background: var(--dash-mint);
        border-color: var(--dash-mint);
    }

    .modo-mayor-switch input:checked+.modo-mayor-check::after {
        transform: rotate(-45deg) scale(1);
    }

    .modo-mayor-switch input:checked~.modo-mayor-texto {
        color: var(--dash-mint);
    }

    .modo-mayor-switch input:focus-visible+.modo-mayor-check {
        outline: 2px solid var(--dash-mint);
        outline-offset: 2px;
    }

    @media (max-width: 576px) {
        .acciones-caja {
            flex-direction: column;
            align-items: stretch;
        }
    }

    /* Miniaturas de productos en resultados de búsqueda */
    .pos-thumb {
        width: 48px;
        height: 48px;
        object-fit: contain;
        display: block;
        border-radius: 8px;
        background: rgba(36, 26, 21, 0.03);
        border: 1px solid var(--dash-border);
        margin-right: 15px;
    }

    /* Imágenes muy verticales: rellenan la miniatura sin deformarse */
    .pos-thumb--cover {
        object-fit: cover;
    }

    /* Grilla de los 9 productos más vendidos (buscador vacío) */
    #posTopVendidos {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
        gap: 10px;
        margin-bottom: 12px;
    }

    .pos-top-item {
        display: flex;
        align-items: center;
        gap: 10px;
        width: 100%;
        padding: 8px 10px;
        border: 1px solid var(--dash-border);
        border-radius: 10px;
        background: rgba(255, 255, 255, 0.03);
        color: inherit;
        text-align: left;
        cursor: pointer;
    }

    .pos-top-item:hover {
        border-color: var(--dash-mint, #6faf7a);
    }

    .pos-top-num {
        flex: 0 0 auto;
        width: 26px;
        height: 26px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 6px;
        background: var(--dash-mint, #6faf7a);
        color: #fff;
        font-weight: 700;
        font-size: 13px;
    }

    .pos-top-nombre {
        flex: 1 1 auto;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        font-size: 14px;
    }

    .pos-top-precio {
        flex: 0 0 auto;
        font-weight: 600;
        font-size: 13px;
        color: var(--dash-success, #2fb344);
    }

    .pos-top-vacio {
        grid-column: 1 / -1;
        color: #6A5A4C;
        font-size: 14px;
        padding: 10px 2px;
    }

    #tabla_resultado_codigo_producto td.thumb-cell {
        width: 48px;
        padding: 4px !important;
    }

    /* Botón del ojo: invisible, cubre la miniatura; al hacer clic abre el modal */
    .pos-thumb-btn {
        position: relative;
        display: inline-block;
        padding: 0;
        border: 0;
        background: transparent;
        line-height: 0;
        cursor: pointer;
    }

    .pos-thumb-btn>i {
        display: none;
        /* el botón no se ve */
    }

    .pos-thumb-btn:focus-visible {
        outline: 2px solid var(--dash-mint, #6faf7a);
        outline-offset: 2px;
        border-radius: 8px;
    }

    /* Modal de fotografía de producto */
    #modalImagen {
        z-index: 10050 !important;
    }

    /* Bootstrap pone el backdrop (1050) bajo el modal (1055); aquí el backdrop
       sube a 10040 para tapar el buscador (#modal-container, z-index 9999), así
       que el modal debe subir por encima de él. */
    .modal {
        z-index: 10045 !important;
    }

    .modal-backdrop {
        z-index: 10040 !important;
    }

    .modal-img-wrap {
        position: relative;
        min-height: 240px;
        display: flex;
        align-items: center;
        justify-content: center;
        background: rgba(255, 255, 255, 0.03);
        border: 1px solid var(--dash-border);
        border-radius: 10px;
        overflow: hidden;
    }

    .modal-img {
        max-width: 100%;
        max-height: 55vh;
        object-fit: contain;
    }

    .modal-img-estado {
        color: var(--dash-text-muted);
        font-size: 13px;
        padding: 40px 20px;
        text-align: center;
    }

    /* ═══ Wizard del despacho (paso 1 / paso 2) ═══ */
    .wizard-steps {
        display: flex;
        align-items: center;
        gap: 10px;
        margin-bottom: 14px;
        padding: 8px 10px;
        border: 1px solid var(--dash-border);
        border-radius: 10px;
        background: rgba(255, 255, 255, .02);
    }

    .wizard-step {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 10px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .4px;
        color: var(--dash-text-muted);
        white-space: nowrap;
    }

    .wizard-step span {
        width: 22px;
        height: 22px;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 11px;
        border: 1px solid var(--dash-border);
        background: var(--dash-bg);
        color: var(--dash-text-muted);
    }

    .wizard-step.active {
        color: var(--dash-mint);
    }

    .wizard-step.active span {
        background: var(--dash-mint);
        border-color: var(--dash-mint);
        color: #fff;
    }

    .wizard-step.done span {
        border-color: var(--dash-mint);
        color: var(--dash-mint);
    }

    .wizard-line {
        flex: 1 1 auto;
        height: 1px;
        background: var(--dash-border);
    }

    /* ═══ Pago fraccionado ═══ */
    #seccionFraccionado {
        border: 1px solid var(--dash-border);
        border-radius: 12px;
        background: rgba(255, 255, 255, .02);
        padding: 12px 14px 10px;
        margin-top: 6px;
    }

    .frac-head {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        padding-bottom: 10px;
        border-bottom: 1px solid var(--dash-border);
        margin-bottom: 10px;
    }

    .frac-head-title {
        display: flex;
        align-items: center;
        gap: 6px;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .5px;
        color: var(--dash-text-muted);
    }

    .frac-head-title ion-icon {
        font-size: 15px;
        color: var(--dash-mint);
    }

    .frac-falta {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
    }

    .frac-pill {
        display: inline-flex;
        align-items: baseline;
        gap: 5px;
        padding: 4px 9px;
        border-radius: 7px;
        border: 1px solid var(--dash-border);
        background: var(--dash-bg);
        font-variant-numeric: tabular-nums;
    }

    .frac-pill small {
        font-size: 9px;
        font-weight: 700;
        letter-spacing: .4px;
        color: var(--dash-text-muted);
    }

    .frac-pill b {
        font-size: 13px;
        color: var(--dash-text);
    }

    .frac-pill--cop b { color: var(--dash-info); }
    .frac-pill--bs b  { color: var(--dash-danger); }
    .frac-pill--usd b { color: var(--dash-mint); }

    .frac-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 8px 12px;
    }

    .frac-row {
        display: flex;
        flex-direction: column;
        gap: 3px;
        min-width: 0;
    }

    .frac-row label {
        font-size: 10px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .3px;
        color: var(--dash-text-muted);
        margin: 0;
    }

    .frac-field {
        display: flex;
        align-items: center;
        border: 1px solid var(--dash-border);
        border-radius: 8px;
        background: var(--dash-bg);
        overflow: hidden;
    }

    .frac-field > span {
        flex: 0 0 auto;
        width: 38px;
        text-align: center;
        font-size: 10px;
        font-weight: 700;
        color: var(--dash-text-muted);
        border-right: 1px solid var(--dash-border);
        padding: 6px 0;
    }

    .frac-field input {
        flex: 1 1 auto;
        min-width: 0;
        border: 0 !important;
        background: transparent !important;
        color: var(--dash-text) !important;
        font-size: 13px !important;
        padding: 6px 9px !important;
        border-radius: 0 !important;
        box-shadow: none !important;
    }

    /* Botón "completar restante" pegado a la derecha, dentro del mismo campo */
    .frac-fill {
        flex: 0 0 auto;
        align-self: stretch;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 30px;
        padding: 0;
        border: 0;
        border-left: 1px solid var(--dash-border);
        background: rgba(163, 10, 18, .1);
        color: var(--dash-mint);
        font-size: 15px;
        line-height: 1;
        cursor: pointer;
    }

    .frac-fill:hover {
        background: rgba(163, 10, 18, .22);
    }

    .frac-fill:disabled {
        color: var(--dash-text-muted);
        background: transparent;
        opacity: .45;
        cursor: default;
    }

    .frac-field:focus-within {
        border-color: var(--dash-mint);
        box-shadow: 0 0 0 2px rgba(163, 10, 18, .12);
    }

    .frac-foot {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        margin-top: 10px;
        padding-top: 9px;
        border-top: 1px solid var(--dash-border);
    }

    .frac-estado {
        font-size: 12px;
        font-weight: 600;
        color: var(--dash-text-muted);
    }

    .frac-estado.ok { color: var(--dash-mint); }
    .frac-estado.aviso { color: #f5b45b; }
    .frac-estado.exceso { color: var(--dash-info); }

    @media (max-width: 576px) {
        .frac-grid {
            grid-template-columns: 1fr;
        }

        .frac-head {
            align-items: flex-start;
            flex-direction: column;
        }
    }
</style>
<div class="contenedor-loader" id="cargando">
    <span class="loader"></span>
</div>

<body class='nav-md'>

    <style>
        .section-scanner {
            position: fixed;
            inset: 0;
            z-index: 999;
            background-color: rgba(0, 0, 0, 0.55);
            display: flex;
            justify-content: center;
            align-items: center;
            backdrop-filter: blur(3px);
            transition: opacity 0.3s ease;
        }

        .section-scanner.hide {
            opacity: 0;
            pointer-events: none;
        }

        #result-escaner {
            position: relative;
            background: var(--dash-card, #FFFFFF);
            padding: 20px;
            border-radius: 12px;
            min-width: 300px;
            max-width: 50%;
            min-height: 150px;
            box-shadow: 0px 4px 12px rgba(0, 0, 0, 0.4);
            color: var(--dash-text, #241A15);
            animation: modalFadeIn 0.3s ease;
        }

        #result-escaner .btn-close {
            position: absolute;
            top: 10px;
            right: 10px;
            background: none;
            border: none;
            color: var(--dash-text-muted, #6A5A4C);
            font-size: 20px;
            cursor: pointer;
            transition: color 0.2s ease;
        }

        #result-escaner .btn-close:hover {
            color: var(--dash-text, #241A15);
        }

        @keyframes modalFadeIn {
            from {
                transform: translateY(-20px);
                opacity: 0;
            }

            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .scan-product {
            display: flex;
            flex-direction: column;
            gap: 12px;
            padding: 15px;
            border-radius: 10px;
            color: var(--dash-text, #241A15);
        }

        .scan-product-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 1.1rem;
            font-weight: 600;
        }

        .scan-stock {
            font-size: 0.9rem;
            color: var(--dash-text-muted, #6A5A4C);
        }

        .scan-prices {
            display: flex;
            gap: 15px;
            font-weight: bold;
            font-size: 1rem;
        }

        .scan-price-usd {
            color: var(--dash-mint, #A30A12);
        }

        .scan-price-cop {
            color: var(--dash-info, #C79838);
        }

        .scan-price-bs {
            color: var(--dash-danger, #B3261E);
        }

        .scan-controls {
            display: flex;
            gap: 10px;
            align-items: center;
        }

        .scan-quantity {
            width: 70px;
            text-align: center;
            border-radius: 6px;
            border: 1px solid var(--dash-border, #E7DFD2);
            padding: 6px 8px;
            font-size: 1rem;
            background: var(--dash-bg, #FAF6ED);
            color: var(--dash-text, #241A15);
        }

        .scan-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 8px 14px;
            border-radius: 8px;
            border: none;
            cursor: pointer;
            font-size: 1.2rem;
            font-weight: 600;
            transition: all 0.2s ease;
        }

        .scan-btn.add {
            background: linear-gradient(135deg, var(--dash-mint, #A30A12), #7B070D);
            color: white;
            box-shadow: 0 2px 8px rgba(163, 10, 18, 0.2);
        }

        .scan-btn.add:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 14px rgba(163, 10, 18, 0.35);
        }

        .scan-btn.remove {
            background: rgba(179, 38, 30, 0.15);
            color: var(--dash-danger, #B3261E);
            border: 1px solid rgba(179, 38, 30, 0.3);
        }

        .scan-btn.remove:hover {
            background: rgba(179, 38, 30, 0.25);
        }

        /* En el teléfono el aviso del escáner ocupa el ancho disponible
           (antes: min-width 300px con max-width 50%, que se contradecían) */
        @media (max-width: 576px) {
            #result-escaner {
                min-width: 0;
                width: calc(100% - 24px);
                max-width: 420px;
            }
        }
    </style>

    <section class="d-flex section-scanner hide" id="section-scanner">
        <div id="result-escaner"> </div>
    </section>

    <script>
        function cerrarScanner() {
            document.getElementById('section-scanner').classList.add('hide');
            document.getElementById('result-escaner').innerHTML = ''; // Limpiar el contenido del escáner
        }
        // al precionar la tecla escape se cierra el scanner
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                cerrarScanner();
            }
        });
    </script>


    <div class='container body'>
        <div class='main_container'>
            <?php echo $menu ?>

            <!-- top navigation -->
            <?php echo $topnav ?>
            <!-- /top navigation -->
            <div class="right_col h-100" role='main'>

                <script>
                    function checkPedidosWeb() {
                        fetch('db/tienda_pendientes.php?_=' + Date.now())
                            .then(r => r.json())
                            .then(d => {
                                const n = d.pendientes || 0;
                                document.getElementById('alert-pedidos-web').style.display = n > 0 ? 'flex' : 'none';
                                document.getElementById('pedidos-web-num').textContent = n;
                            })
                            .catch(() => {});
                    }
                    checkPedidosWeb();
                    setInterval(checkPedidosWeb, 120000);
                </script>


                <div class="d-flex mb-3" id="control-tabs" style="position: relative; justify-content: center;">
                    <div class="align-items-center pedidos-web-alert" id="alert-pedidos-web" style="display:none;">
                        <ion-icon name="notifications-outline" class="pedidos-web-icon"></ion-icon>
                        <span class="pedidos-web-texto">Existe <b id="pedidos-web-num">0</b> compra(s) web pendiente(s) sin procesar.</span>
                    </div>
                    <div class="pt-1">
                        <ul class="nav nav-tabs" id="myTab" role="tablist">
                            <li class="nav-item" role="presentation">
                                <button class="nav-link active" id="home-tab" data-toggle="tab"
                                    data-target="#home" type="button" role="tab" aria-controls="home"
                                    aria-selected="true">Carrito activo</button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="profile-tab" data-toggle="tab" data-target="#profile"
                                    type="button" role="tab" aria-controls="profile" aria-selected="false">No guardados
                                    <span id="cantidad-no-enviada"></span> </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="contact-tab" data-toggle="tab" data-target="#contact"
                                    type="button" role="tab" aria-controls="contact" aria-selected="false">Reservados
                                    <span id="cantidad-reservados"></span></button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="enviados-tab" data-toggle="tab" data-target="#enviados"
                                    type="button" role="tab" aria-controls="enviados" aria-selected="false">Enviados
                                    <span id="cantidad-enviados"></span></button>
                            </li>
                        </ul>

                    </div>
                </div>


                <style>
                    .text-dark {
                        color: var(--dash-text) !important;
                    }

                    .item-reservado {
                        background-color: rgba(36, 26, 21, 0.03);
                        border: 1px dashed var(--dash-border);
                        border-radius: 8px;
                    }

                    .avatar {
                        background: rgba(36, 26, 21, 0.04);
                        padding: 7px;
                        font-size: 25px;
                        width: 45px;
                        height: 45px;
                        text-align: center;
                        border-radius: 50%;
                        color: var(--dash-text-muted);
                    }

                    .item-reservado-header {
                        display: flex;
                        gap: 5px;
                    }

                    .btn-list-item {
                        flex-direction: column
                    }

                    .botones-container {
                        display: grid;
                        gap: 10px;
                        grid-template-columns: repeat(3, 1fr);
                    }

                    .botones-container .error-internet {
                        grid-column: 1 / -1;
                    }

                    .btn-info {
                        background: rgba(199, 152, 56, 0.15) !important;
                        border: 1px solid rgba(199, 152, 56, 0.3) !important;
                        border-radius: 8px !important;
                        color: var(--dash-info) !important;
                        font-weight: 600 !important;
                        font-size: 13px !important;
                    }

                    @media (max-width: 992px) {
                        .botones-container {
                            grid-template-columns: repeat(2, 1fr);
                        }
                    }

                    @media (max-width: 576px) {
                        .botones-container {
                            grid-template-columns: 1fr;
                        }
                    }

                    .alert-danger {
                        color: var(--dash-danger);
                        background-color: rgba(179, 38, 30, 0.1);
                        border-color: rgba(179, 38, 30, 0.2);
                    }
                </style>




                <div class="row" id="myTabContent">
                    <div class="tab-pane col-lg-12  show active" id="home" role="tabpanel"
                        aria-labelledby="home-tab">
                        <div class="x_panel" style="min-height: 70vh">
                            <div class="x_title d-flex justify-content-between">
                                <div class="d-flex flex-column">
                                    <h2>Carrito del cliente</h2>
                                    <span><b>SUCURSAL: </b><span id="sucursal_nombre">
                                </div>
                                <div class="acciones-caja">
                                    <?php if ($puede_vender_al_mayor): ?>
                                        <label class="modo-mayor-switch" id="modo-mayor-label" for="modo-mayor-toggle"
                                            title="<?= $modo_mayor ? 'El buscador muestra solo productos al mayor' : 'El buscador muestra solo productos al detal' ?>">
                                            <input type="checkbox" id="modo-mayor-toggle" <?= $modo_mayor ? 'checked' : '' ?>>
                                            <span class="modo-mayor-check" aria-hidden="true"></span>
                                            <span class="modo-mayor-texto" id="modo-mayor-texto"><?= $modo_mayor ? 'PRODUCTOS AL MAYOR' : 'PRODUCTOS AL DETAL' ?></span>
                                        </label>
                                    <?php endif; ?>
                                    <button class="btn btn-sm btn-success" style="height: min-content" id="open-modal">
                                        (B) BÚSQUEDA</button>
                                </div>
                            </div>
                            <div class="x_content cart">
                                <div>
                                    <div class="table-container" style="overflow: auto">
                                        <table class="table table-striped table-hover" id="tabla-carrito">
                                            <thead style="min-width:100%; ">
                                                <tr>
                                                    <th class="column-title">Cant.</th>
                                                    <th class="column-title">Producto</th>
                                                    <th class="column-title">Peso</th>
                                                    <th class="column-title">BS</th>
                                                    <th class="column-title">Dolares</th>
                                                    <th class="column-title">Acciones</th>
                                                </tr>
                                            </thead>
                                            <tbody>

                                            </tbody>
                                            <tfoot></tfoot>

                                        </table>

                                        <div class="cart-empty-state" id="cart-empty-state">
                                            <ion-icon name="cart-outline"></ion-icon>
                                            <p>Aun no hay productos en el carrito <br> Agrega <b>(b)</b> productos para comenzar</p>
                                        </div>

                                    </div>





                                    <div style=" bottom: 0; flex-wrap: wrap-reverse;"
                                        class="pt-3 botones-container hide w-100" id="botones_acciones">


                                        <?php

                                        // Mostrar botón de descuento según permisos
                                        if (!empty($_SESSION['permisos'][12]) || $_SESSION["nivel"] == 1) {
                                            echo '<a onclick="confirmarDescuento()" class="btn btn-dark text-white" style="cursor: pointer">DESCONTAR PRODUCTOS</a>';
                                        }

                                        ?>


                                        <button class="btn btn-dark" id="btn-reservar">RESERVAR CARRITO</button>
                                        <button class="btn btn-dark" id="calcularVuelto">(C) CALCULAR CAMBIO</button>
                                        <button id="btn-vender" class="btn btn-dark" style="color:white;">(V)
                                            VENDER</button>
                                        <a onclick="vaciarCarritoJs()" class="btn btn-danger "
                                            style="color:white; cursor: pointer">DESTRUIR CARRITO</a>



                                        <div class="error-internet">

                                            <div class="alert alert-danger hide" id="alert-internet" role="alert"
                                                style="display: flex;gap: 5px;">
                                                <ion-icon style="font-size: 20px ;" name="warning-outline"></ion-icon>
                                                <span>
                                                    En estos momentos no tiene conexion a internet, las ventas se
                                                    guardaran en su dispositivo y se enviarán cuando vuelva a tener
                                                    conexión.
                                                </span>
                                            </div>
                                        </div>
                                    </div>

                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="tab-pane  col-lg-12 " id="profile" role="tabpanel" aria-labelledby="profile-tab">
                        <div class="x_panel" style="min-height: 60vh">
                            <div class="x_title d-flex justify-content-between">
                                <h2>No guardados</h2>
                            </div>
                            <div class="x_content cart">
                                <ul class="p-0" id="ul-productos-sin-enviar">

                                </ul>
                            </div>
                        </div>
                    </div>
                    <div class="tab-pane  col-lg-12" id="enviados" role="tabpanel" aria-labelledby="enviados-tab">

                        <div class="x_panel" style="min-height: 60vh">
                            <div class="x_title d-flex justify-content-between">
                                <h2>Enviados</h2>
                                <button class="btn btn-sm btn-success" onclick="exportarEnviadosExcel()" style="height:min-content;font-size:11px;"><ion-icon name="download-outline" style="margin-right:4px;font-size:13px;"></ion-icon> Exportar Excel</button>
                            </div>
                            <div class="x_content cart">

                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Id Registro</th>
                                            <th>Monto</th>
                                            <th>Moneda</th>
                                            <th>Tipopago</th>
                                            <th>Respuesta</th>
                                            <th>Status</th>
                                            <th>Usuario</th>
                                        </tr>
                                    </thead>
                                    <tbody id="table-productos-enviados">

                                    </tbody>
                                </table>
                            </div>
                        </div>


                    </div>
                    <div class="tab-pane  col-lg-12" id="contact" role="tabpanel" aria-labelledby="contact-tab">

                        <div class="x_panel" style="min-height: 60vh">
                            <div class="x_title d-flex justify-content-between">
                                <div>
                                    <h2>Reservados</h2>
                                </div>
                            </div>
                            <div class="x_content cart">
                                <ul class="p-0" id="ul-productos-reservados">

                                </ul>
                            </div>
                        </div>


                    </div>
                </div>


                <div class="row">


                    <div class="col-lg-12 mt-3 ">
                        <div class="x_panel" style="padding-bottom: 30px;">
                            <div class="x_title">
                                <h2 style="font-size: 15px; font-weight: bold">Ultimas ventas realizadas</h2>
                                <div class="clearfix"></div>
                            </div>
                            <div class="x_content ">
                                <div class="">
                                    <table class="table table-striped w-100">
                                        <thead style="font-size: medium;">
                                            <tr>
                                                <th class='column-title'>Fecha</th>
                                                <th class='column-title'>Monto</th>
                                                <th class='column-title'>Detalles</th>
                                                <th style="padding: 10px !important; text-align: center"
                                                    class='column-title'>Ticket</th>
                                                <th style="width: 7%; padding: 10px !important" class='column-title'>
                                                    Eliminar</th>
                                            </tr>
                                        </thead>
                                        <tbody id='tabla_ventas'>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>

            </div>


            <?php require('../assets/templates/modal.html'); ?>

            <!-- Modal Crédito -->
            <div class="modal fade" id="modalDespacho" tabindex="-1" aria-labelledby="modalDespachoLabel"
                aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="modalDespachoLabel">Información del despacho</h5>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                        <div class="modal-body">

                            <input type="text" id="tipo_despacho" value="1" hidden>

                            <!-- Indicador de pasos: sólo se muestra en pago fraccionado -->
                            <div id="wizardDespacho" class="wizard-steps d-none">
                                <div class="wizard-step active" data-step="1"><span>1</span> Despacho</div>
                                <div class="wizard-line"></div>
                                <div class="wizard-step" data-step="2"><span>2</span> Fracciones</div>
                            </div>

                            <div id="pasoDespacho1">
                            <section id="resumenVenta" class="mb-3">
                                <div class="border-0">
                                    <div class="card-body p-0">
                                        <div class="d-flex align-items-center mb-2">
                                            <p class="fw-semibold mr-2" style="font-size:14px;">Resumen del despacho</p>
                                            <p class="badge  ml-2" id="resumenTipoDespacho" style="font-size:11px;">VENTA</p>
                                        </div>
                                        <div class="row g-1 text-center">
                                            <div class="col-4">
                                                <div class="rounded p-2" style="background:rgba(199, 152, 56,0.12);">
                                                    <small class="d-block text-muted" style="font-size:10px;line-height:1;">PESOS</small>
                                                    <span class="fw-bold" style="color:var(--dash-info);font-size:15px;" id="resumenPesos">0</span>
                                                </div>
                                            </div>
                                            <div class="col-4">
                                                <div class="rounded p-2" style="background:rgba(179, 38, 30,0.12);">
                                                    <small class="d-block text-muted" style="font-size:10px;line-height:1;">BOLÍVARES</small>
                                                    <span class="fw-bold" style="color:var(--dash-danger);font-size:15px;" id="resumenBolivares">0,00</span>
                                                </div>
                                            </div>
                                            <div class="col-4">
                                                <div class="rounded p-2" style="background:rgba(163, 10, 18,0.12);">
                                                    <small class="d-block text-muted" style="font-size:10px;line-height:1;">DÓLARES</small>
                                                    <span class="fw-bold" style="color:var(--dash-mint);font-size:15px;" id="resumenDolares">$0,00</span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </section>

                            <section id="tipoPago">
                                <div class="mb-3">
                                    <label class="pb-0" for="metodoPago">Metodo de pago</label>
                                    <br>
                                    <small class="text-muted">(1) Punto, (2) BioPago, (3) Pesos, (4) Efectivo, (5)
                                        Pago Movil, (6) Transferencia, (7) Dólares, (8) Fraccionado.</small>
                                    <select id="metodoPago" class="form-control">
                                        <option value="">Seleccione</option>
                                        <option value="option1">(1) Punto</option>
                                        <option value="option7">(2) BioPago</option>
                                        <option value="option6">(3) Pesos</option>
                                        <option value="option4">(4) Efectivo</option>
                                        <option value="option2">(5) Pago Movil</option>
                                        <option value="option3">(6) Transferencia</option>
                                        <option value="option5">(7) Dólares</option>
                                        <option value="option8">(8) Fraccionado</option>
                                    </select>
                                </div>

                                <!-- División del pago entre varios medios -->
                                <div id="seccionFraccionado" class="d-none">
                                    <div class="frac-head">
                                        <div class="frac-head-title">
                                            <ion-icon name="git-compare-outline"></ion-icon>
                                            <span>Falta por pagar</span>
                                        </div>
                                        <div class="frac-falta">
                                            <span class="frac-pill frac-pill--cop"><small>COP</small><b id="fracFaltaCop">0</b></span>
                                            <span class="frac-pill frac-pill--bs"><small>Bs</small><b id="fracFaltaBs">0,00</b></span>
                                            <span class="frac-pill frac-pill--usd"><small>USD</small><b id="fracFaltaUsd">$0,00</b></span>
                                        </div>
                                    </div>

                                    <div class="frac-grid">
                                        <div class="frac-row">
                                            <label for="frac_punto">Punto</label>
                                            <div class="frac-field"><span>Bs</span>
                                                <input type="number" min="0" step="0.01" id="frac_punto" data-frac="punto" placeholder="0,00">
                                            </div>
                                        </div>
                                        <div class="frac-row">
                                            <label for="frac_bioPago">BioPago</label>
                                            <div class="frac-field"><span>Bs</span>
                                                <input type="number" min="0" step="0.01" id="frac_bioPago" data-frac="bioPago" placeholder="0,00">
                                            </div>
                                        </div>
                                        <div class="frac-row">
                                            <label for="frac_pagoMovil">Pago Móvil</label>
                                            <div class="frac-field"><span>Bs</span>
                                                <input type="number" min="0" step="0.01" id="frac_pagoMovil" data-frac="pagoMovil" placeholder="0,00">
                                            </div>
                                        </div>
                                        <div class="frac-row">
                                            <label for="frac_transferencia">Transferencia</label>
                                            <div class="frac-field"><span>Bs</span>
                                                <input type="number" min="0" step="0.01" id="frac_transferencia" data-frac="transferencia" placeholder="0,00">
                                            </div>
                                        </div>
                                        <div class="frac-row">
                                            <label for="frac_efectivo">Efectivo Bs</label>
                                            <div class="frac-field"><span>Bs</span>
                                                <input type="number" min="0" step="0.01" id="frac_efectivo" data-frac="efectivo" placeholder="0,00">
                                            </div>
                                        </div>
                                        <div class="frac-row">
                                            <label for="frac_dolares">Dólares</label>
                                            <div class="frac-field"><span>USD</span>
                                                <input type="number" min="0" step="0.01" id="frac_dolares" data-frac="dolares" placeholder="0,00">
                                            </div>
                                        </div>
                                        <div class="frac-row">
                                            <label for="frac_pesos">Pesos</label>
                                            <div class="frac-field"><span>COP</span>
                                                <input type="number" min="0" step="1" id="frac_pesos" data-frac="pesos" placeholder="0">
                                            </div>
                                        </div>
                                    </div>

                                    <div class="frac-foot">
                                        <span id="fracEstado" class="frac-estado"></span>
                                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="resetFraccionadoMontos()">Limpiar</button>
                                    </div>
                                </div>
                            </section>

                            <section id="datos_cliente">
                                <div class="mb-3">
                                    <label for="cedulaClienteModal">Cedula del cliente</label>
                                    <input type="number" id="cedulaClienteModal" class="form-control"
                                        placeholder="Cedula del cliente">
                                </div>
                                <div class="mb-3">
                                    <label for="nombreClienteModal">Nombre del cliente</label>
                                    <input type="text" id="nombreClienteModal" class="form-control"
                                        placeholder="Nombre del cliente">
                                </div>
                                <div class="mb-3">
                                    <label for="telefonoClienteModal">Telefono del cliente</label>
                                    <input type="text" id="telefonoClienteModal" class="form-control"
                                        placeholder="Telefono del cliente" maxlength="11" minlength="11">
                                </div>
                            </section>
                            </div><!-- /pasoDespacho1 -->

                            <!-- Paso 2: las fracciones se inyectan aquí por JS -->
                            <div id="pasoDespacho2" class="d-none"></div>

                            <div class="modal-footer p-0 mt-2">
                                <button type="button" class="btn btn-secondary"
                                    data-dismiss="modal" id="btnCancelarDespacho">Cancelar</button>
                                <button type="button" class="btn btn-info"
                                    id="btnNotaEntrega">Nota de entrega</button>
                                <button type="button" class="btn btn-secondary d-none"
                                    id="btnAtrasDespacho">Atrás</button>
                                <button type="button" class="btn btn-primary"
                                    id="btnConfirmarDespacho">Continuar</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal fotografía del producto -->
        <div class="modal fade" id="modalImagen" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="modalImgNombre"></h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body text-center">
                        <div class="modal-img-wrap">
                            <img id="modalImgImagen" class="modal-img d-none" alt="">
                            <div id="modalImgEstado" class="modal-img-estado">Cargando imagen…</div>
                        </div>
                        <div class="mt-3 d-flex justify-content-center gap-3 flex-wrap">
                            <span class="text-total text-success" id="modalImgPrecio"></span>
                            <span class="text-total text-info" id="modalImgPrecioPeso"></span>
                            <span class="text-total text-danger" id="modalImgPrecioBs"></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- jQuery -->
        <script src="../vendors/jquery/dist/jquery.min.js"></script>
        <!-- Bootstrap -->
        <script src="../vendors/fastclick/lib/fastclick.js"></script>
        <script src="../vendors/nprogress/nprogress.js"></script>
        <script src="../build/js/custom.js"></script>
        <script src="../build/js/modal.js"></script>
        <script src="js/nombre_pagina.js"></script>
        <!-- FastClick -->
        <script>
            const base_url = '../../configurar/';
            const sucursal_n = <?php echo json_encode($sucursal_nombre) ?>;
            const sucursal_i = <?php echo json_encode($sucursal) ?>;
            const nivelUsuario = <?php echo json_encode($nivelUsuario) ?>;
            const registro_clientes = <?php echo json_encode($registro_clientes) ?>;


            const configuraciones = {
                tickets: <?php echo json_encode($tickets) ?>,
                ticketsFijo: <?php echo json_encode($ticketsFijo) ?>
            }


            // Obtener clientes
            const clientes = <?php echo json_encode($clientes, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;


            // Ocultar loader
            $(document).ready(function() {
                document.getElementById("cargando").style.display = "none";
            });

            var productos = <?php echo json_encode($data); ?>;
            var productos_por_id = <?php echo json_encode($productos_por_id); ?>;
            var codigos = []

            let modoMayor = <?php echo json_encode((bool)$modo_mayor); ?>;
            const esProductoDelModo = p => (String(p.mayor) === '1') === modoMayor;

            // Tasas para recalcular pesos y bolívares cuando se aplica un precio
            // especial en dólares a un producto al mayor.
            const tasasCalculo = {
                pesoDolar: <?php echo json_encode((float)$pesoDolar); ?>,
                pesoBolivar: <?php echo json_encode((float)$peso_bolivar); ?>,
                dolarBolivar: <?php echo json_encode((float)$dolarBolivar); ?>,
                bolivarPeso: <?php echo json_encode((float)$bolivar_peso); ?>,
                bcv: <?php echo json_encode((float)$bcv); ?>,
                precioDolarVisible: <?php echo json_encode(is_array($data_monedas) && isset($data_monedas['precio_dolar_visible'])); ?>,
                precioPesoVisible: <?php echo json_encode(is_array($data_monedas) && isset($data_monedas['precio_peso_visible'])); ?>
            };

            // Precios especiales aplicados en esta pantalla: id -> { usd, peso, bs }.
            const preciosEspeciales = {};

            function limpiarPreciosEspeciales() {
                Object.keys(preciosEspeciales).forEach(function(id) {
                    delete preciosEspeciales[id];
                });
            }

            function redondearPeso(valor) {
                if (!isFinite(valor) || valor <= 0) return 0;
                if (valor < 100) return 100;
                const residuo = valor % 100;
                return residuo >= 50 ? Math.ceil(valor / 100) * 100 : Math.floor(valor / 100) * 100;
            }

            // Mismos cálculos de CalculadoraPrecios, pero partiendo de un precio
            // de venta en dólares fijado a mano.
            function calcularPreciosDesdeUsd(producto, usd) {
                const precioUsd = Math.round(Number(usd) * 100) / 100;
                const t = tasasCalculo;
                if (!t || t.pesoBolivar <= 0 || t.bcv <= 0) {
                    return { usd: precioUsd, peso: 0, bs: 0 };
                }

                const precioPesoVenta = redondearPeso(precioUsd * t.pesoDolar);
                const origen = String(producto.origen || 'v');
                let precioBsVenta;
                if (origen === 'c') {
                    precioBsVenta = (precioPesoVenta / t.pesoBolivar) / 1000;
                } else if (origen === 'm') {
                    precioBsVenta = precioUsd * t.bcv;
                } else {
                    precioBsVenta = precioUsd * t.dolarBolivar;
                }

                const precioBolivarPeso = redondearPeso((precioBsVenta * t.bolivarPeso) * 1000);
                const peso = (t.precioPesoVisible || origen === 'c') ? precioPesoVenta : precioBolivarPeso;

                return {
                    usd: precioUsd,
                    peso: peso,
                    bs: Math.round(precioBsVenta * 100) / 100
                };
            }

            /* buscador de productos */
            const codigos_indexados = Object.values(productos);
            const productos_indexados = Object.values(productos_por_id);

            // Instanciar Fuse con configuración mínima y precisa
            const fuse = new Fuse(productos_indexados, {
                keys: ['nombre'], // Puedes incluir 'codigo' si deseas buscar también por él
                threshold: 0.28, // 0.1 puede ser demasiado estricto para nombres incompletos
                ignoreLocation: true, // Permite coincidencias en cualquier parte del string
                includeScore: false, // No necesitas el score si solo devuelves los ítems
                useExtendedSearch: false // Acelera búsqueda si no usas operadores especiales
            });


            const fuseCodigos = new Fuse(codigos_indexados, {
                keys: ['codigo'], // Puedes incluir 'codigo' si deseas buscar también por él
                threshold: 0, // 0.1 puede ser demasiado estricto para nombres incompletos
                ignoreLocation: false, // Permite coincidencias en cualquier parte del string
                includeScore: false, // No necesitas el score si solo devuelves los ítems
                useExtendedSearch: true // Acelera búsqueda si no usas operadores especiales
            });

            // Función de búsqueda rápida y limpia. El modo activo decide si se
            // muestran productos al mayor o al detal.
            const buscarConFuse = termino => fuse.search(`=${termino}`).map(r => r.item).filter(esProductoDelModo);
            const buscarCodigoFuse = codigo => fuseCodigos.search(codigo).map(r => r.item).filter(esProductoDelModo);

            /* buscador de productos */




            const metodosPago = {
                'option1': 'Punto',
                'option2': 'Pago Móvil',
                'option3': 'Transferencia',
                'option4': 'Efectivo',
                'option5': 'Dólares',
                'option6': 'Pesos',
                'option7': 'BioPago',
                'option8': 'Fraccionado'
            };


            // lista de ventas
            function cargarUltimasOrdenes() {
                fetch(base_url + 'ultimas_ventas.php')
                    .then(response => response.json())
                    .then(data => {
                        const tabla = document.getElementById('tabla_ventas');
                        tabla.innerHTML = ''; // Limpiar antes de insertar

                        let contador = 1;

                        data.forEach(orden => {
                            const row = document.createElement('tr');
                            row.innerHTML = `
                                    <td> 
                                    ${orden.pagoPor} 
                                    <small>(${orden.tipoVenta})</small>
                                    <br>
                                    <small class="text-muted">${orden.fecha}</small></td>
                                    <td>$${orden.total}</td>
                                    <td><a href="detallesVenta.php?id=${orden.id}">Detalles</a></td>
                                    <td style="text-align: center">
                                    <div class="btn-group" role="group" aria-label="Button group with nested dropdown">
                                        <button type="button" class="btn btn-sm btn-success" onclick="print(${orden.id})">
                                            <i class="line icon-printer"></i>
                                        </button>
                                        <div class="btn-group" role="group">
                                            <button id="btnGroupDrop1" type="button" class="btn btn-sm btn-success dropdown-toggle" data-toggle="dropdown" aria-expanded="false">
                                            </button>
                                            <ul class="dropdown-menu" aria-labelledby="btnGroupDrop1">
                                            <li><a class="dropdown-item" onclick="print(${orden.id}, 'USD')">Imprimir en dolares</a></li>
                                            <li><a class="dropdown-item" onclick="print(${orden.id}, 'COP')">Imprimir en pesos</a></li>
                                            <li><a class="dropdown-item" onclick="print(${orden.id}, 'BS')">Imprimir en bolivares</a></li>
                                            </ul>
                                        </div>
                                        </div>    
                                    </td>

                                    <td style="text-align: center"><a class="btn btn-danger btn-sm" style="cursor: pointer; color: white" title="Deshacer compra" onclick="confirm(${orden.id})"><i class="line icon-reload"></i></a></td>
                                `;
                            tabla.appendChild(row);
                        });
                    })
                    .catch(error => {
                        console.error('Error al cargar órdenes:', error);
                    });
            }

            // Llamar cuando cargue la página
            document.addEventListener('DOMContentLoaded', cargarUltimasOrdenes);


            function print(id, moneda = 'default') {
                $('#cargando').show();

                $.ajax({
                        url: base_url + 'contenido_ticket.php',
                        type: 'POST',
                        data: {
                            id: id,
                            moneda: moneda
                        },
                        dataType: 'html'
                    })
                    .done(function(result) {
                        const fecha = new Date().toLocaleString('es-VE', {
                            year: 'numeric',
                            month: '2-digit',
                            day: '2-digit',
                            hour: '2-digit',
                            minute: '2-digit',
                            hour12: true
                        });

                        const contenido = `
                            <html>
                            <head>
                                <title>Ticket</title>
                                <style>
                                 * {
                                        box-sizing: border-box;
                                    }

                                    body {
                                        font-family: Arial, sans-serif;
                                        font-size: 11px !important;
                                        margin: 0;
                                        padding: 0;
                                        max-width: 44mm
                                    }


                                    .centrado {
                                        text-align: center;
                                    }

                                      @media print {
                                    @page {
                                        size: 44mm auto;
                                        margin: 0;
                                    }

                                    body, html {
                                        margin: 0;
                                        padding: 0;
                                    }

                                    #ticket {
                                        page-break-after: avoid;
                                    }
                                }

                                 table {
                                    width: 100%; /* Usa 100% en lugar de 58mm para que no exceda su contenedor */
                                    border-collapse: collapse;
                                    table-layout: fixed; /* Asegura que las columnas se ajusten */
                                    
                                }

                                th, td {
                                    text-align: left;
                                    padding: 2px 0;
                                }

                                .line {
                                    border-top: 1px dashed #000;
                                    margin: 5px 0;
                                }

                                </style>
                            </head>
                              <body>
                                <div class="ticket" id="ticket">
                                    <p class="centrado">
                        <img src="images/sucursal_logo/${sucursal_i}.png" height="50px" onerror="this.parentNode.removeChild(this)">
                                    <br>
                                    <br>
                                        ${sucursal_n}
                                        <br>
                                        ${fecha}<br>
                                        <strong></strong><br>
                                        <small>* Nota de entrega</small>
                                    </p>
                                    ${result}
                                    <div class="line"></div>
                                    <p class="centrado" style="font-size: 10px;">¡GRACIAS POR SU COMPRA!</p>
                                    <div class="line"></div>
                                </div>
                              </body>
                            </html>
                        `;

                        const ventana = window.open('', '_blank', 'width=600,height=600');
                        ventana.document.open();
                        ventana.document.write(contenido);
                        ventana.document.close();

                        ventana.onload = function() {
                            ventana.print();
                            ventana.close();
                        };

                        $('#cargando').hide();
                    })
                    .fail(function(xhr, status, error) {
                        console.error('Error al cargar el ticket:', error);
                        $('#cargando').hide();
                        alert('Hubo un error al generar el ticket. Intente nuevamente.');
                    });
            }

            function confirmar_e_imprimir(nuevoPedido, moneda = 'default') {
                // La configuración del negocio manda: si la impresión de tickets está
                // desactivada no se pregunta nada, venga la llamada de donde venga.
                if (Number(configuraciones.tickets) !== 1) return;

                // 1. Limpiar si existía algún modal nativo previo abierto por error
                $('#modal-impresion-nativo').remove();

                // 2. Crear la estructura del modal nativo con estilos en línea (estilo SweetAlert)
                const modalHTML = `
        <dialog id="modal-impresion-nativo" style="
            border: 1px solid var(--dash-border, #E7DFD2);
            border-radius: 14px;
            box-shadow: 0 8px 32px rgba(0,0,0,0.4);
            padding: 24px;
            width: 90%;
            max-width: 420px;
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            text-align: center;
            background: var(--dash-card, #FFFFFF);
            color: var(--dash-text, #241A15);
        ">
            <div style="
                width: 5rem;
                height: 5rem;
                border: .25rem solid rgba(163, 10, 18, 0.3);
                border-radius: 50%;
                color: var(--dash-mint, #A30A12);
                font-size: 3.75rem;
                line-height: 5rem;
                margin: 1.25rem auto;
                text-align: center;
                user-select: none;
            ">?</div>

            <h2 style="color: var(--dash-text, #241A15); font-size: 1.5rem; margin: 0 0 0.5rem 0; font-weight: 600;">¿Deseas imprimir el ticket?</h2>
            <p style="color: var(--dash-text-muted, #6A5A4C); font-size: 1.125rem; margin: 0 0 1.5rem 0;">Se generará la nota de entrega para el pedido #${nuevoPedido.id}</p>
            
            <div style="display: flex; justify-content: center; gap: 10px;">
                <button id="btn-cancelar-nativo" style="
                    background: rgba(179, 38, 30, 0.15); color: var(--dash-danger, #B3261E); border: 1px solid rgba(179, 38, 30, 0.3); 
                    padding: 10px 24px; font-size: 1rem; border-radius: 8px; 
                    cursor: pointer; font-weight: 600;
                ">No, cancelar</button>
                
                <button id="btn-confirmar-nativo" style="
                    background: linear-gradient(135deg, var(--dash-mint, #A30A12), #7B070D); color: white; border: none; 
                    padding: 10px 24px; font-size: 1rem; border-radius: 8px; 
                    cursor: pointer; font-weight: 600; box-shadow: 0 2px 8px rgba(163, 10, 18, 0.25);
                ">Sí, imprimir</button>
            </div>
        </dialog>
    `;

                // 3. Inyectar en el body
                $('body').append(modalHTML);
                const dialog = document.getElementById('modal-impresion-nativo');

                // 4. Mostrar el modal nativo (showModal bloquea la interacción con el fondo)
                dialog.showModal();

                // 5. Asignar eventos a los botones usando jQuery
                $('#btn-confirmar-nativo').on('click', function() {
                    imprimir_desde_front(nuevoPedido, moneda);
                    dialog.close();
                    $('#modal-impresion-nativo').remove(); // Limpieza del DOM
                });

                $('#btn-cancelar-nativo').on('click', function() {
                    dialog.close();
                    $('#modal-impresion-nativo').remove(); // Limpieza del DOM
                });
            }




            function imprimir_desde_front(nuevoPedido, moneda = 'default') {
                // 1. redondearCentena() está definida más abajo (mismo criterio que PHP)

                // 2. Determinar la moneda de texto inicial según el tipo de pago (metodoPago)
                let monedaTexto = '';
                let tipopago = String(nuevoPedido.metodoPago);

                if (moneda === 'default') {
                    switch (tipopago) {
                        case '5':
                            monedaTexto = 'USD';
                            break;
                        case '6':
                            monedaTexto = 'COP';
                            break;
                        default:
                            monedaTexto = 'BS';
                            break;
                    }
                } else {
                    monedaTexto = moneda;
                }

                // 3. Comenzar a armar el HTML de la tabla
                let resultHtml = `
                <table>
                    <thead>
                    <tr>
                        <th style='font-size: 11px; width: 15%; word-wrap: break-word;'>#</th>
                        <th style='font-size: 11px; width: 60%; word-wrap: break-word;'>Producto</th>
                        <th style='font-size: 11px; width: 25%;'>${monedaTexto}</th>
                    </tr>
                    </thead>
                    <tbody>`;

                let totalPrice = 0;

                // 4. Recorrer los productos del carrito (nuevoPedido.productos)
                const productosArray = Object.values(nuevoPedido.productos);

                productosArray.forEach(articulo => {
                    let cantidad = articulo.qty;
                    let precio = 0;
                    let etiquetaMoneda = '';

                    if (moneda === 'default') {
                        switch (tipopago) {
                            case '5':
                                precio = articulo.price * cantidad; // price es dolarventa_p
                                etiquetaMoneda = '<small>$</small>';
                                break;
                            case '6':
                                precio = redondearCentena(articulo.pricePeso * cantidad); // pricePeso es pesoventa_p
                                etiquetaMoneda = '<small>COP</small>';
                                break;
                            default:
                                precio = articulo.priceBolivar * cantidad; // priceBolivar es bolivarventa_p
                                etiquetaMoneda = '<small>BS</small>';
                                break;
                        }
                    } else {
                        switch (moneda) {
                            case 'USD':
                                precio = articulo.price * cantidad;
                                etiquetaMoneda = '<small>$</small>';
                                break;
                            case 'COP':
                                precio = redondearCentena(articulo.pricePeso * cantidad);
                                etiquetaMoneda = '<small>COP</small>';
                                break;
                            default:
                                precio = articulo.priceBolivar * cantidad;
                                etiquetaMoneda = '<small>BS</small>';
                                break;
                        }
                    }

                    totalPrice += precio;

                    // Formatear número al estilo es-VE o es-CL para usar '.' en miles y ',' en decimales
                    let precioFormateado = new Intl.NumberFormat('es-VE', {
                        minimumFractionDigits: 2,
                        maximumFractionDigits: 2
                    }).format(precio);

                    resultHtml += `
                <tr>
                    <td style='font-size: 11px; width: 15%; word-wrap: break-word;'>${cantidad}</td>
                    <td style='font-size: 11px; width: 60%; word-wrap: break-word;'>${articulo.name}</td>
                    <td style='font-size: 11px; width: 25%;'>${precioFormateado}</td>
                </tr>`;
                });

                let totalFormateado = new Intl.NumberFormat('es-VE', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                }).format(totalPrice);

                resultHtml += `</tbody></table>`;
                resultHtml += `<br><div>Total: ${totalFormateado} ${monedaTexto === 'USD' ? '<small>$</small>' : monedaTexto === 'COP' ? '<small>COP</small>' : '<small>BS</small>'}</div>`;

                // 5. Estructurar e Inyectar en la nueva ventana para proceder a la impresión física
                const fecha = new Date().toLocaleString('es-VE', {
                    year: 'numeric',
                    month: '2-digit',
                    day: '2-digit',
                    hour: '2-digit',
                    minute: '2-digit',
                    hour12: true
                });

                // Nota: Las variables sucursal_i y sucursal_n deben ser globales o estar accesibles en tu script
                const contenido = `
                <html>
                <head>
                    <title>Ticket</title>
                    <style>
                        * { box-sizing: border-box; }
                        body {
                            font-family: Arial, sans-serif;
                            font-size: 11px !important;
                            margin: 0; padding: 0;
                            max-width: 44mm;
                        }
                        .centrado { text-align: center; }
                        @media print {
                            @page { size: 44mm auto; margin: 0; }
                            body, html { margin: 0; padding: 0; }
                            #ticket { page-break-after: avoid; }
                        }
                        table {
                            width: 100%;
                            border-collapse: collapse;
                            table-layout: fixed;
                        }
                        th, td { text-align: left; padding: 2px 0; }
                        .line { border-top: 1px dashed #000; margin: 5px 0; }
                    </style>
                </head>
                <body>
                    <div class="ticket" id="ticket">
                        <p class="centrado">
                            <img src="images/sucursal_logo/${typeof sucursal_i !== 'undefined' ? sucursal_i : 1}.png" height="50px" onerror="this.parentNode.removeChild(this)">
                            <br><br>
                            ${typeof sucursal_n !== 'undefined' ? sucursal_n : 'MI TIENDA'}
                            <br>
                            ${fecha}<br>
                            <small>* Nota de entrega</small>
                        </p>
                        ${resultHtml}
                        <div class="line"></div>
                        <p class="centrado" style="font-size: 10px;">¡GRACIAS POR SU COMPRA!</p>
                        <div class="line"></div>
                    </div>
                </body>
                </html>`;

                const ventana = window.open('', '_blank', 'width=600,height=600');
                ventana.document.open();
                ventana.document.write(contenido);
                ventana.document.close();

                ventana.onload = function() {
                    ventana.print();
                    if (ventana.matchMedia) {
                        const mediaQuery = ventana.matchMedia('print');
                        mediaQuery.addEventListener('change', function mqListener(evt) {
                            if (!evt.matches) {
                                mediaQuery.removeEventListener('change', mqListener);
                                ventana.close();
                            }
                        });
                    } else {
                        setTimeout(() => ventana.close(), 1000);
                    }
                };
            }





            // Obtener listado de tasas a mostrar
            var tasasMostrar

            function cargarTasasMostrar() {
                fetch(base_url + 'tasas_mostradas.php?accion=obtener')
                    .then(res => res.json())
                    .then(res => {

                        if (res.status === 'success') {
                            tasasMostrar = res.data;
                        } else {
                            Swal.fire("Error", res.message, "error");
                        }
                    })
                    .catch(error => {
                        // Mostrar el error en consola para debugeo
                        console.error("Error al obtener las tasas:", error);
                        Swal.fire("Error", "Error al obtener las tasas.", "error");
                    });
            }

            cargarTasasMostrar();
            // Obtener listado de tasas a mostrar


            var total_pesos = 0;
            var total_dolares = 0;
            var total_bolivares = 0;


            let modalDespacho = null;

            function confirmarVenta(tipo = 'venta') {
                // 1. Reglas comunes ───────────────────────────────────────────────
                if (!carritoActivo || Object.keys(carritoActivo).length === 0) {
                    return false;
                }
                $('button').blur(); // quitar focus de botones

                const cliente_section = document.getElementById('datos_cliente');
                const metodo_pago_section = document.getElementById('tipoPago');
                const tipo_despacho = document.getElementById('tipo_despacho');
                const esCredito = (tipo === 'credito');

                resetFraccionado();
                btnConfirmarDespacho.disabled = false;

                if (!modalDespacho) {
                    modalDespacho = new bootstrap.Modal(document.getElementById('modalDespacho'));
                }


                /*if ($('#result-escaner').find('.btn-add-to-car').length > 0) {
                    Swal.fire({
                        title: 'Atención',
                        html: 'Hay un producto en la cola de ventas, agréguelo al carrito o descártelo antes de continuar',
                        icon: 'warning',
                        confirmButtonText: 'OK',
                        confirmButtonColor: '#32d7c0',
                    });
                    return;
                }*/


                document.getElementById('cedulaClienteModal').value = '';
                document.getElementById('nombreClienteModal').value = '';
                document.getElementById('telefonoClienteModal').value = '';

                if (esCredito) {
                    setTimeout(() => document.getElementById('cedulaClienteModal').focus(), 500);

                    cliente_section.classList.remove('d-none'); // muestra la seccion de datos del cliente
                    metodo_pago_section.classList.add('d-none'); // oculta la seccion tipo de pago
                    tipo_despacho.value = '2';

                } else {
                    document.getElementById('metodoPago').value = '';
                    //    setTimeout(() => document.getElementById('metodoPago').focus(), 500);
                    metodo_pago_section.classList.remove('d-none'); // muestra la seccion de tipo de pago
                    tipo_despacho.value = '1';


                    if (registro_clientes == 1) {
                        cliente_section.classList.remove('d-none'); // Muestra la vista de datos del cliente al momento de vender si la configuracion esta activada
                    } else {
                        cliente_section.classList.add('d-none'); // Oculta la vista de datos del cliente al momento de vender si la configuracion esta desactivada
                    }
                }


                document.getElementById('resumenPesos').textContent = formatearMiles(total_pesos);
                document.getElementById('resumenBolivares').textContent = formatNumber(total_bolivares) + ' Bs';
                document.getElementById('resumenDolares').textContent = '$' + formatNumber(total_dolares);
                document.getElementById('resumenTipoDespacho').textContent = esCredito ? 'CRÉDITO' : 'VENTA';
                document.getElementById('resumenTipoDespacho').className = 'badge ms-auto ' + (esCredito ? 'bg-warning' : 'bg-success');

                modalDespacho.show();

            }

            function abrirNotaEntrega() {
                if (!carritoActivo || Object.keys(carritoActivo).length === 0) {
                    Swal.fire('Carrito vacío', 'Agrega productos antes de generar la nota de entrega.', 'warning');
                    return;
                }

                Swal.fire({
                    title: 'Nota de entrega',
                    text: 'Selecciona la moneda con la que se mostrarán los precios.',
                    input: 'select',
                    inputOptions: {
                        USD: 'Dólares (USD)',
                        COP: 'Pesos (COP)',
                        BS: 'Bolívares (BS)'
                    },
                    inputPlaceholder: 'Selecciona una moneda',
                    showCancelButton: true,
                    confirmButtonText: 'Generar PDF',
                    cancelButtonText: 'Cancelar',
                    confirmButtonColor: '#A30A12',
                    background: '#FFFFFF',
                    color: '#241A15',
                    inputValidator: value => !value ? 'Selecciona una moneda.' : null,
                    didOpen: () => {
                        const select = Swal.getInput();
                        if (select) {
                            // Evita que el lector de códigos capture el teclado; Enter confirma.
                            select.addEventListener('keydown', e => {
                                if (e.key === 'Escape') return;
                                e.stopPropagation();
                                if (e.key === 'Enter') {
                                    e.preventDefault();
                                    Swal.clickConfirm();
                                }
                            });
                            select.addEventListener('keyup', e => {
                                if (e.key !== 'Escape') e.stopPropagation();
                            });
                        }
                    }
                }).then(result => {
                    if (result.isConfirmed) {
                        generarNotaEntrega(result.value);
                    }
                });
            }

            function generarNotaEntrega(moneda) {
                const cliente = document.getElementById('nombreClienteModal').value.trim();
                const productos = Object.values(carritoActivo).map(function(p) {
                    return {
                        name: p.name,
                        qty: p.qty,
                        // Estos precios ya incluyen cualquier precio especial aplicado.
                        price: p.price,
                        pricePeso: p.pricePeso,
                        priceBolivar: p.priceBolivar
                    };
                });

                if (productos.length === 0) {
                    Swal.fire('Carrito vacío', 'No hay productos para la nota de entrega.', 'warning');
                    return;
                }

                // Formulario con target _blank: el PDF se abre en otra pestaña
                // y también se puede visualizar desde el móvil.
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = 'nota_entrega.php';
                form.target = '_blank';
                form.style.display = 'none';

                const agregar = (nombre, valor) => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = nombre;
                    input.value = valor;
                    form.appendChild(input);
                };

                agregar('cliente', cliente);
                agregar('moneda', moneda);
                agregar('sucursal', sucursal_n || '');
                agregar('productos', JSON.stringify(productos));

                document.body.appendChild(form);
                form.submit();
                setTimeout(() => form.remove(), 1000);
            }

            const btnNotaEntrega = document.getElementById('btnNotaEntrega');
            if (btnNotaEntrega) {
                btnNotaEntrega.addEventListener('click', abrirNotaEntrega);
            }

            function indicadorCampoVacio(campo_id, campo_nombre) {
                console.log(campo_id)
                const campo = document.getElementById(campo_id).value;
                if (campo == '') {
                    Swal.fire('Error', `Por favor, ingrese el campo ${campo_nombre} para continuar.`, 'error');
                    return false;
                }
                return true;
            }


            const btnConfirmarDespacho = document.getElementById('btnConfirmarDespacho');


            document.addEventListener('DOMContentLoaded', () => {

                const tipo_despacho = document.getElementById('tipo_despacho');
                const selectPago = document.getElementById('metodoPago');
                const cedulaClienteModal = document.getElementById('cedulaClienteModal');
                const nombreClienteModal = document.getElementById('nombreClienteModal');
                const telefonoClienteModal = document.getElementById('telefonoClienteModal');

                document.getElementById('nombreClienteModal').addEventListener('keydown', (e) => {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        btnConfirmarDespacho.click();
                    }
                }); // Enivar el formulario cuando se presiona enter en el input del nombre

                document.getElementById('metodoPago').addEventListener('keydown', (e) => {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                    }
                }); // Enivar el formulario cuando se presiona enter en el select de pago

                // Mover el panel de fracciones al paso 2 del wizard
                const paso2 = document.getElementById('pasoDespacho2');
                const panelFrac = document.getElementById('seccionFraccionado');
                if (paso2 && panelFrac) {
                    paso2.appendChild(panelFrac);
                    panelFrac.classList.remove('d-none');
                }

                // Botón dentro de cada monto para completar lo que falta en esa moneda
                if (panelFrac) {
                    const etiquetaMoneda = { bs: 'Bs', usd: 'USD', cop: 'COP' };
                    panelFrac.querySelectorAll('input[data-frac]').forEach(inp => {
                        const moneda = METODOS_FRACCIONADO[inp.dataset.frac].moneda;
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'frac-fill';
                        btn.dataset.fracFill = inp.dataset.frac;
                        btn.title = 'Completar el restante en ' + etiquetaMoneda[moneda];
                        btn.setAttribute('aria-label', btn.title);
                        btn.innerHTML = '<ion-icon name="add-outline"></ion-icon>';
                        inp.parentElement.appendChild(btn);
                    });
                }

                // Pago fraccionado: el wizard sólo aplica a este método
                document.getElementById('metodoPago').addEventListener('change', function() {
                    const esFrac = this.value === 'option8';
                    const wizard = document.getElementById('wizardDespacho');
                    if (wizard) wizard.classList.toggle('d-none', !esFrac);
                    if (esFrac) {
                        resetFraccionadoMontos(); // limpia montos si se cambió de método
                        irPasoDespacho(1);        // las fracciones se piden al Continuar
                        actualizarFraccionadoUI();
                    }
                });

                const btnAtrasDespacho = document.getElementById('btnAtrasDespacho');
                if (btnAtrasDespacho) {
                    btnAtrasDespacho.addEventListener('click', () => irPasoDespacho(1));
                }

                const modalDespachoEl = document.getElementById('modalDespacho');
                if (modalDespachoEl) {
                    modalDespachoEl.addEventListener('hidden.bs.modal', function() {
                        const wizard = document.getElementById('wizardDespacho');
                        if (wizard) wizard.classList.add('d-none');
                        irPasoDespacho(1);
                    });
                }

                const seccionFrac = document.getElementById('seccionFraccionado');
                if (seccionFrac) {
                    seccionFrac.addEventListener('input', actualizarFraccionadoUI);
                    seccionFrac.addEventListener('click', function(e) {
                        const btn = e.target.closest('.frac-fill');
                        if (btn) completarFraccionado(btn.dataset.fracFill);
                    });
                    // El lector de códigos escucha keydown en document; aquí se aísla.
                    seccionFrac.addEventListener('keydown', function(e) {
                        e.stopPropagation();
                        if (e.key === 'Enter') e.preventDefault();
                    });
                }

                if (btnConfirmarDespacho) {
                    btnConfirmarDespacho.addEventListener('click', () => {
                        // En el paso 2 se confirma el desglose
                        if (pasoDespachoActual === 2) {
                            btnConfirmarDespacho.disabled = true;
                            confirmarFraccionado();
                            return;
                        }

                        btnConfirmarDespacho.disabled = true;
                        const despacho = tipo_despacho.value
                        despacho == '2' ? validarCredito() : validarVenta();
                    });
                }





                function validarCredito() {
                    const cedula = cedulaClienteModal.value.trim()
                    const nombre = nombreClienteModal.value.trim()
                    const telefo = telefonoClienteModal.value.trim()

                    const campos = [
                        ['cedulaClienteModal', 'Cedula'],
                        ['nombreClienteModal', 'Nombre'],
                        ['telefonoClienteModal', 'Telefono']
                    ];

                    for (const [campo, nombreCampo] of campos) {
                        const result = indicadorCampoVacio(campo, nombreCampo);

                        if (!result) {
                            return; // Detiene la ejecución completa de la función donde se encuentre este código
                        }
                    }
                    // Verificas los datos

                    if (modalDespacho) modalDespacho.hide(); // Ocultas el modal
                    procesarPedido('0', 2, {
                        nombre: nombre,
                        cedula: cedula,
                        telefono: telefo
                    }); // envias el pedido
                } // Valida los datos del credito


                function validarVenta() {
                    let cedula = '';
                    let nombre = '';
                    let telefo = '';

                    if (registro_clientes == 1) {
                        cedula = cedulaClienteModal.value.trim()
                        nombre = nombreClienteModal.value.trim()
                        telefo = telefonoClienteModal.value.trim()

                        const campos = [
                            ['cedulaClienteModal', 'Cedula'],
                            ['nombreClienteModal', 'Nombre'],
                            ['telefonoClienteModal', 'Telefono']
                        ];

                        for (const [campo, nombreCampo] of campos) {
                            const result = indicadorCampoVacio(campo, nombreCampo);
                            if (!result) {
                                console.log('es un error 2 ')
                                return; // Detiene la ejecución completa de la función donde se encuentre este código
                            }
                        }
                        // Verificas los datos
                    }

                    if (selectPago.value == '') {
                        Swal.fire('Error', 'Por favor, selecciona un método de pago', 'error');
                        btnConfirmarDespacho.disabled = false;
                        return;
                    }

                    if (selectPago.value === 'option8') {
                        // Los datos del despacho ya están completos: se pasa al paso de fracciones
                        irPasoDespacho(2);
                        return;
                    }

                    if (modalDespacho) modalDespacho.hide();
                    procesarPedido(selectPago.value, 1, {
                        nombre: nombre,
                        cedula: cedula,
                        telefono: telefo
                    });
                } // Valida los datos de la venta

                // Paso 2: valida el desglose y confirma la venta
                function confirmarFraccionado() {
                    const r = calcularFraccionado();
                    const hayMonto = Object.values(r.pagos).some(v => Number(v) > 0);

                    if (!hayMonto) {
                        Swal.fire('Error', 'Ingrese al menos un monto para el pago fraccionado', 'error');
                        btnConfirmarDespacho.disabled = false;
                        return;
                    }
                    if (!r.saldado) {
                        Swal.fire('Pago incompleto', `Aún falta por cubrir: ${resumenFaltante()}`, 'warning');
                        btnConfirmarDespacho.disabled = false;
                        return;
                    }

                    if (modalDespacho) modalDespacho.hide();
                    const wizard = document.getElementById('wizardDespacho');
                    if (wizard) wizard.classList.add('d-none');
                    procesarPedido('option8', 1, {
                        nombre: nombreClienteModal.value.trim(),
                        cedula: cedulaClienteModal.value.trim(),
                        telefono: telefonoClienteModal.value.trim()
                    });
                }

                // Auto-consulta de datos del cliente por cédula
                const inputCedula = document.getElementById('cedulaClienteModal');
                const inputTelefono = document.getElementById('telefonoClienteModal');

                if (inputCedula) {
                    inputCedula.addEventListener('keyup', function() {
                        const cedula = this.value.trim();
                        if (cedula.length >= 6) {

                            if (clientes[cedula]) {
                                nombreClienteModal.value = clientes[cedula][0];
                                inputTelefono.value = clientes[cedula][1];
                            }
                        }
                    });

                    inputCedula.addEventListener('keydown', (e) => {
                        if (e.key === 'Enter') {
                            e.preventDefault();
                            nombreClienteModal.focus();
                        }
                    });
                }

            });

























            function calcularVuelto() {
                if (!carritoActivo || Object.keys(carritoActivo).length === 0) {
                    return false;
                }

                total_pesos = String(total_pesos).replace(',', '');

                let handleEnterKey;

                Swal.fire({
                    title: 'Indique la cantidad recibida',
                    html: `<input type="number" id="cantidadRecibida" class="swal2-input" placeholder="Cantidad recibida">`,
                    confirmButtonText: 'Calcular vuelto',
                    confirmButtonColor: '#32d7c0',
                    didOpen: () => {
                        const input = document.getElementById('cantidadRecibida');
                        input.focus();

                        handleEnterKey = (e) => {
                            if (e.key === 'Enter') {
                                e.preventDefault();
                                Swal.clickConfirm();
                            }
                        };

                        input.addEventListener('keydown', handleEnterKey);
                    },
                    willClose: () => {
                        const input = document.getElementById('cantidadRecibida');
                        if (input && handleEnterKey) {
                            input.removeEventListener('keydown', handleEnterKey);
                        }
                    },
                    preConfirm: () => {
                        const cantidadRecibida = parseFloat(document.getElementById('cantidadRecibida').value);
                        if (isNaN(cantidadRecibida) || cantidadRecibida <= 0) {
                            Swal.showValidationMessage('Por favor, ingresa una cantidad válida');
                        }
                        return {
                            cantidadRecibida
                        };
                    }
                }).then((result) => {
                    if (result.isConfirmed) {
                        // Aquí ya el primer Swal se cerró y el listener fue removido

                        const {
                            cantidadRecibida
                        } = result.value;

                        let vueltoPesos = cantidadRecibida - parseInt(total_pesos);
                        let vueltoDolares = cantidadRecibida - total_dolares;
                        let vueltoBolivares = cantidadRecibida - total_bolivares;

                        // Ahora mostramos el segundo Swal sin que el Enter anterior lo cierre
                        setTimeout(() => {
                            Swal.fire({
                                title: 'Vuelto calculado',
                                html: `
                                            <p><strong class="text-total text-info">Pesos:</strong> <span style="font-size: 18px">${formatNumber(vueltoPesos.toFixed(2))}</span></p>
                                            <p><strong class="text-total text-danger">Dólares:</strong> <span style="font-size: 18px">${formatNumber(vueltoDolares.toFixed(2))}</span></p>
                                            <p><strong class="text-total text-success">Bolívares:</strong> <span style="font-size: 18px">${formatNumber(vueltoBolivares.toFixed(2))}</span></p>
                                        `,
                                confirmButtonText: 'Cerrar',
                                confirmButtonColor: '#32d7c0',
                                allowEscapeKey: true // Habilita cerrar con ESC
                            });
                        }, 50);
                    }
                });
            }



            document.getElementById('calcularVuelto').addEventListener('click', calcularVuelto)

            let modo = 2

            // Suiche mayor/detal: cambia el filtro del buscador y guarda la
            // elección en la sesión del usuario.
            const toggleModoMayor = document.getElementById('modo-mayor-toggle');
            if (toggleModoMayor) {
                toggleModoMayor.addEventListener('change', async function() {
                    modoMayor = this.checked;

                    const texto = document.getElementById('modo-mayor-texto');
                    const label = document.getElementById('modo-mayor-label');
                    if (texto) texto.textContent = modoMayor ? 'PRODUCTOS AL MAYOR' : 'PRODUCTOS AL DETAL';
                    if (label) {
                        label.title = modoMayor ?
                            'El buscador muestra solo productos al mayor' :
                            'El buscador muestra solo productos al detal';
                    }

                    const buscador = document.getElementById('search');
                    if (buscador && buscador.value.trim() !== '') {
                        $(buscador).trigger('keyup');
                    } else {
                        mostrarGridSiVacio();
                    }

                    try {
                        await fetch('guardar_modo_mayor.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/x-www-form-urlencoded'
                            },
                            body: new URLSearchParams({
                                modo: modoMayor ? '1' : '0'
                            })
                        });
                    } catch (e) {
                        // La preferencia queda aplicada en esta pantalla; se reintenta al cambiar de nuevo.
                    }
                });
            }

            // Abrir el modal
            openModalButton.addEventListener("click", () => {
                modo = 1
                mostrarGridSiVacio();
            });

            // Cerrar el modal al hacer clic en el botón de cerrar o en el overlay
            closeModalButton.addEventListener("click", () => {
                modo = 2
                ocultarGrid();
            });

            modalOverlay.addEventListener("click", () => {
                modo = 2
                ocultarGrid();
            });



            document.addEventListener('click', function(event) {
                if (event.target.closest('.btn-add-to-car') && !event.target.closest('.no-send')) {
                    $('#search').val('')
                    document.getElementById("search").focus();
                    modo = 2
                }


                if (event.target.closest('.delete-scan')) {
                    document.getElementById('result-escaner').innerHTML = '';
                    $('.section-scanner').addClass('hide')
                }

            });

            let ultimo_escaneado = 0



            // Se usa para el modo lector
            function buscarProducto(lectura, modo) {
                const codigo = parseFloat(lectura.trim().replace(/[^0-9]/g, '')); // Eliminar caracteres no numéricos
                console.log(String(codigo))

                const resultado = buscarCodigoFuse(String(codigo));

                console.log(resultado)

                if (resultado.length == 0) {
                    Alerta.toast('error', 'El producto no existe, agrégalo de forma manual.')
                    return
                } else {
                    const datos = productos[lectura.trim()];
                    const especial = preciosEspeciales[datos.id];
                    const precioD = especial ? especial.usd : datos.precio_dolar_visible;
                    const precioP = especial ? especial.peso : datos.precio_peso_visible;
                    const precioB = especial ? especial.bs : datos.precio_bs_visible;
                    $('.section-scanner').removeClass('hide');

                    // Construir solo las tasas visibles según tasasMostrar
                    $("#result-escaner").html(`
                <div class="scan-product">
                    <div class="scan-product-header">
                        <span><b>${datos.nombre}</b></span>
                        <span class="scan-stock">${datos.stock} ${datos.unidad === 'KG' ? 'kg' : 'und'} en stock</span>
                    </div>

                    <div class="scan-prices">
                        <span class="scan-price-usd">$${formatNumber(precioD)}</span>
                        <span class="scan-price-cop">${formatearMiles(precioP)} P</span>
                        <span class="scan-price-bs">${formatNumber(recortarADosDecimales(precioB))} Bs</span>
                    </div>

                    <div class="scan-controls">
                        <input type="number" id="cantidad-scan" class="scan-quantity cantidad-scan" 
                            data-cantidad-id="${datos.id}" value="1" step="${datos.paso || 1}">

                        <button class="scan-btn add btn-add-to-car no-send" 
                            id="btn_${datos.id}"
                            data-add-id="${datos.id}"
                            data-codigo="${datos.codigo}"
                            data-P_D="${precioD}"
                            data-P_P="${precioP}"
                            data-P_B="${precioB}"
                            data-mayor="${datos.mayor}"
                            data-cantidad_por_mayor="${datos.cantidadPaca}">
                            <i class="bx bx-cart-add"></i>
                        </button>

                        <button class="scan-btn remove delete-scan">
                            <i class="bx bx-cart-download"></i>
                        </button>
                    </div>
                </div>
            `);

                    setTimeout(() => {
                        $(`#btn_${datos.id}`).removeClass('no-send');
                    }, 900);
                    ultimo_escaneado = datos.id;
                }

            }




            function verProductosCombo(id) {
                const prod = productos_por_id[id] || carritoActivo[id];
                const items = (prod && Array.isArray(prod.combo_items)) ? prod.combo_items : [];
                const nombreCombo = prod ? (prod.nombre || prod.name || 'Combo') : 'Combo';

                if (!items.length) {
                    Swal.fire({
                        title: nombreCombo,
                        text: 'No se encontraron productos asociados a este combo.',
                        icon: 'info',
                        confirmButtonColor: '#A30A12'
                    });
                    return;
                }

                const listaHtml = items.map(it => `
                    <div style="display:flex;justify-content:space-between;align-items:center;padding:8px 12px;border-bottom:1px solid rgba(255,255,255,0.07);font-size:13.5px;">
                        <span style="text-align:left;font-weight:500;">${it.nombre}</span>
                        <span class="badge bg-success" style="font-size:12px;">x${it.cantidad}</span>
                    </div>
                `).join('');

                Swal.fire({
                    title: `<span style="font-size:16px;">Contenido: ${nombreCombo}</span>`,
                    html: `<div style="border:1px solid #E7DFD2;border-radius:10px;overflow:hidden;margin-top:8px;">${listaHtml}</div>`,
                    confirmButtonText: 'Cerrar',
                    confirmButtonColor: '#A30A12',
                    background: '#FFFFFF',
                    color: '#241A15'
                });
            }

            function representarResultado(resultado) {
                $("#tabla_resultado_codigo_producto").html('')
                if (!Array.isArray(resultado)) return;

                resultado.forEach(item => {
                    const esCombo = Number(item.es_combo) === 1;
                    const especial = preciosEspeciales[item.id];
                    const precioD = especial ? especial.usd : item.precio_dolar_visible;
                    const precioP = especial ? especial.peso : item.precio_peso_visible;
                    const precioB = especial ? especial.bs : item.precio_bs_visible;

                    // mayor llega como número desde productos_por_id; comparar como texto
                    const rest = (String(item.mayor) === '1' ?
                        '<span style="margin: 5px;" class="fw-medium text-decoration-none me-2 badge badge-subtle-success">Mayor</span>' :
                        (esCombo ? `<span class="badge bg-info me-1">Combo</span> ${item.stock}` : `${item.stock} ${item.unidad === 'KG' ? 'kg' : 'und'}`));

                    const btnVerCombo = esCombo ? `
                        <button type="button" class="btn btn-sm btn-outline-secondary ms-2" onclick="verProductosCombo('${item.id}')" title="Ver productos del combo">
                            <ion-icon name="layers-outline" style="font-size:13px;vertical-align:middle;"></ion-icon> Ver combo
                        </button>
                    ` : '';

                    const btnPrecio = (modoMayor && String(item.mayor) === '1') ? `
                        <button type="button" class="btn btn-sm btn-outline-secondary ms-2 btn-precio-especial"
                            data-pid="${item.id}" title="Modificar precio de venta">
                            <ion-icon name="pricetag-outline" style="font-size:13px;vertical-align:middle;"></ion-icon> Precio
                        </button>
                    ` : '';

                    const marcaEspecial = especial ? '<span class="badge bg-info ms-1">Especial</span>' : '';

                    $("#tabla_resultado_codigo_producto").append(`
                        <tr>
                            <td class="thumb-cell text-center">
                                <button type="button" class="pos-thumb-btn btn-ver-foto" data-pid="${item.id}" title="Ver fotografía">
                                    <img class="pos-thumb" alt="" src="${IMG_PLACEHOLDER}" data-pid="${item.id}">
                                    <i class="fa fa-eye"></i>
                                </button>
                            </td>
                            <td style="padding-left:15px !important; font-size: 15px;"><span>${item.nombre}</span>${marcaEspecial}${btnVerCombo}${btnPrecio}</td>
                            <td>${rest}</td>
                            <td style="place-content: center" class="text-center text-total text-success">
                                <span>${formatNumber(precioD)}$</span>
                            </td>
                            <td style="place-content: center" class="text-center text-total text-info">
                                <span>${formatearMiles(precioP)} Cop</span>
                            </td>
                            <td style="place-content: center" class="text-center text-total text-danger">
                                <span>${formatNumber(recortarADosDecimales(precioB))} Bs</span>
                            </td>
                            <td class="text-center">
                                <input 
                                    data-nombre='${item.nombre}' 
                                    data-precios='${precioP}/${precioD}/${precioB}' 
                                    type="number" 
                                    style="width: 70px; text-align: center;" 
                                    class="form-control-sm cantidad-input" 
                                    data-cantidad-id="${item.id}" 
                                    value="1">
                            </td>
                            <td style="place-content: center" class="text-center">
                                <button class="btn btn-sm btn-success btn-add-to-car" 
                                    data-add-id="${item.id}"
                                    data-codigo="${item.codigo || ''}"
                                    data-P_D="${precioD}"
                                    data-P_P="${precioP}"
                                    data-P_B="${precioB}"
                                    data-mayor="${item.mayor}"
                                    data-cantidad_por_mayor="${item.cantidadPaca}">
                                    <i class="fa fa-shopping-cart"></i>
                                </button>
                            </td>
                        </tr>
                    `);
                });

                // Carga diferida y en caché de las miniaturas ya renderizadas
                $("#tabla_resultado_codigo_producto .pos-thumb").each(function() {
                    const prod = productos_por_id[this.dataset.pid];
                    if (prod) cargarMiniatura(this, prod);
                });
            }

            // Precio especial solo para productos al mayor: se parte del precio de
            // venta en dólares y se recalculan pesos y bolívares con las tasas del día.
            function abrirModificadorPrecio(id) {
                const prod = productos_por_id[id];
                if (!prod || String(prod.mayor) !== '1') return;

                const compra = Number(prod.price_C) || 0;
                const actual = preciosEspeciales[id] || {
                    usd: Number(prod.precio_dolar_visible),
                    peso: Number(prod.precio_peso_visible),
                    bs: Number(prod.precio_bs_visible)
                };
                const minUsd = compra > 0 ? compra.toFixed(2) : '0.01';
                const usdTexto = n => Number(n).toFixed(2);

                Swal.fire({
                    title: 'Precio especial',
                    html: `
                        <div style="text-align:left;font-size:13px;">
                            <div style="font-weight:600;margin-bottom:4px;">${prod.nombre}</div>
                            <div style="color:#6A5A4C;margin-bottom:12px;">
                                Precio de compra: $${usdTexto(compra)} · Venta actual: $${usdTexto(actual.usd)}
                            </div>
                            <label for="precio-especial-usd" style="display:block;margin-bottom:4px;">Precio de venta en dólares</label>
                            <input id="precio-especial-usd" type="number" min="${minUsd}" step="0.01"
                                value="${usdTexto(actual.usd)}" class="swal2-input" style="width:100%;margin:0;">
                            <div id="precio-especial-error" style="color:#B3261E;font-size:12px;margin-top:6px;min-height:16px;"></div>
                            <div id="precio-especial-calc" style="margin-top:8px;padding:10px;border:1px solid #E7DFD2;border-radius:8px;background:#FAF6ED;"></div>
                        </div>`,
                    showCancelButton: true,
                    confirmButtonText: 'Aplicar precio',
                    cancelButtonText: 'Cancelar',
                    confirmButtonColor: '#A30A12',
                    background: '#FFFFFF',
                    color: '#241A15',
                    didOpen: () => {
                        const input = document.getElementById('precio-especial-usd');
                        const error = document.getElementById('precio-especial-error');
                        const calc = document.getElementById('precio-especial-calc');

                        const pintar = () => {
                            const usd = parseFloat(input.value);
                            if (!isFinite(usd) || usd <= 0) {
                                error.textContent = 'Escribe un precio válido.';
                                calc.innerHTML = '';
                                return;
                            }
                            if (compra > 0 && usd < compra) {
                                error.textContent = 'No puede ser menor al precio de compra ($' + usdTexto(compra) + ').';
                                calc.innerHTML = '';
                                return;
                            }

                            error.textContent = '';
                            const p = calcularPreciosDesdeUsd(prod, usd);
                            calc.innerHTML = `
                                <div style="display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;">
                                    <span class="text-success">$${usdTexto(p.usd)}</span>
                                    <span class="text-info">${formatearMiles(p.peso)} COP</span>
                                    <span class="text-danger">${formatNumber(recortarADosDecimales(p.bs))} Bs</span>
                                </div>`;
                        };

                        // Evita que el lector de códigos y los atajos del POS capturen el tecleo.
                        // Escape se deja pasar para que SweetAlert pueda cerrar el modal.
                        input.addEventListener('keydown', e => {
                            if (e.key !== 'Escape') e.stopPropagation();
                        });
                        input.addEventListener('keyup', e => {
                            if (e.key !== 'Escape') e.stopPropagation();
                        });
                        input.addEventListener('input', pintar);
                        input.addEventListener('keydown', e => {
                            if (e.key === 'Enter') {
                                e.preventDefault();
                                Swal.clickConfirm();
                            }
                        });
                        input.focus();
                        input.select();
                        pintar();
                    },
                    preConfirm: () => {
                        const input = document.getElementById('precio-especial-usd');
                        const usd = parseFloat(input.value);
                        if (!isFinite(usd) || usd <= 0) {
                            Swal.showValidationMessage('Escribe un precio válido.');
                            return false;
                        }
                        if (compra > 0 && usd < compra) {
                            Swal.showValidationMessage('El precio no puede ser menor al de compra ($' + usdTexto(compra) + ').');
                            return false;
                        }
                        return { usd: usd };
                    }
                }).then(result => {
                    if (!result.isConfirmed) return;

                    const precio = calcularPreciosDesdeUsd(prod, result.value.usd);
                    preciosEspeciales[id] = precio;

                    // Si el producto ya está en el carrito, se actualiza para que la
                    // venta registre el precio rebajado.
                    if (carritoActivo[id]) {
                        carritoActivo[id].price = precio.usd;
                        carritoActivo[id].pricePeso = precio.peso;
                        carritoActivo[id].priceBolivar = precio.bs;
                        db.carritoActivo.put(carritoActivo[id]).then(() => actualizarCarritoJs());
                    }

                    // Se repinta solo la lista actual; el precio especial sigue visible
                    // hasta agregar el producto o volver a buscar.
                    const buscador = document.getElementById('search');
                    if (buscador && buscador.value.trim() !== '') {
                        representarResultado(buscarConFuse(buscador.value));
                    }
                    Alerta.toast('success', 'Precio especial aplicado.');
                });
            }

            $(document).on('click', '.btn-precio-especial', function(e) {
                e.preventDefault();
                e.stopPropagation();
                abrirModificadorPrecio(String(this.dataset.pid));
            });


            // ── Grilla: 9 productos más vendidos de la sucursal (cálculo del servidor) ──
            // El ranking se resuelve en PHP y se reutiliza el catálogo ya cargado (nombre y precios).
            const topVendidosTodos = <?php echo json_encode($top_vendidos_ids); ?>
                .map(function(id) {
                    return productos_por_id[id];
                })
                .filter(Boolean);

            let topVendidosVisibles = [];

            function renderTopVendidos() {
                const cont = document.getElementById('posTopVendidos');
                if (!cont) return;
                topVendidosVisibles = topVendidosTodos.filter(esProductoDelModo).slice(0, 9);
                if (!topVendidosVisibles.length) {
                    cont.innerHTML = '<div class="pos-top-vacio">Aún no hay ventas suficientes para mostrar los más vendidos.</div>';
                } else {
                    cont.innerHTML = topVendidosVisibles.map(function(p, i) {
                        return `<button type="button" class="pos-top-item" data-idx="${i}">
                            <span class="pos-top-num">${i + 1}</span>
                            <span class="pos-top-nombre">${p.nombre}</span>
                            <span class="pos-top-precio">$${formatNumber(p.precio_dolar_visible)}</span>
                        </button>`;
                    }).join('');
                }
                cont.classList.remove('d-none');
            }

            // Muestra la grilla solo si el buscador está vacío; si no, la oculta.
            function mostrarGridSiVacio() {
                const cont = document.getElementById('posTopVendidos');
                if (!cont) return;
                const s = document.getElementById('search');
                if (s && s.value.trim() === '') {
                    $("#tabla_resultado_codigo_producto").html('');
                    renderTopVendidos();
                } else {
                    cont.classList.add('d-none');
                }
            }

            function ocultarGrid() {
                const cont = document.getElementById('posTopVendidos');
                if (cont) cont.classList.add('d-none');
            }

            // Atajos 1-9: con el modal abierto, la grilla visible y el buscador vacío, el número
            // escribe el nombre EXACTO del producto y deja que Fuse haga la búsqueda normal.
            document.addEventListener('keydown', function(event) {
                if (event.key < '1' || event.key > '9') return;
                if (event.ctrlKey || event.metaKey || event.altKey) return;
                const modal = document.querySelector('#modal-container');
                const cont = document.getElementById('posTopVendidos');
                const search = document.getElementById('search');
                if (!modal || !modal.classList.contains('active') || !cont || !search) return;
                if (cont.classList.contains('d-none')) return;
                // No interceptar si otro campo editable (cantidad, cédula, etc.) tiene el foco.
                const ae = document.activeElement;
                if (ae && ae !== search && (ae.tagName === 'INPUT' || ae.tagName === 'TEXTAREA' || ae.tagName === 'SELECT' || ae.isContentEditable)) return;
                const prod = topVendidosVisibles[Number(event.key) - 1];
                if (!prod) return;
                event.preventDefault();
                search.value = prod.nombre;
                $(search).trigger('keyup');
            });

            // Clic en la grilla = mismo comportamiento que pulsar su número.
            $(document).on('click', '.pos-top-item', function(e) {
                e.preventDefault();
                const p = topVendidosVisibles[Number(this.dataset.idx)];
                if (!p) return;
                const search = document.getElementById('search');
                search.value = p.nombre;
                $(search).trigger('keyup');
            });

            // Refresca el ranking tras registrar ventas (1 sola petición; sin conexión conserva el actual).
            async function refrescarTopVendidos() {
                if (!navigator.onLine) return;
                try {
                    const res = await fetch('top_vendidos.php', {
                        cache: 'no-store'
                    });
                    const data = await res.json();
                    if (data && data.ok && Array.isArray(data.ids)) {
                        const nuevos = data.ids.map(function(id) {
                            return productos_por_id[id];
                        }).filter(Boolean);
                        topVendidosTodos.length = 0;
                        Array.prototype.push.apply(topVendidosTodos, nuevos);
                        if (!$('#posTopVendidos').hasClass('d-none')) renderTopVendidos();
                    }
                } catch (e) {
                    /* silencioso: no debe romper la venta */
                }
            }





            // Enter para escaneo
            document.addEventListener('keyup', function(event) {
                $('button').blur();
                if (modo == 2 && ultimo_escaneado != 0 && event.key == 'Enter') {
                    $('#btn_' + ultimo_escaneado).click();
                }
            });
            // Enter para escaneo





            document.addEventListener('keyup', function(event) {
                if (event.target.closest('.cantidad-input') && !event.target.closest('.cantidad-scan')) {
                    const input = event.target.closest('.cantidad-input');

                    const cantidad = input.value;
                    const nombre = input.getAttribute('data-nombre');

                    let precio_dolar = parseFloat(input.getAttribute('data-precios').split('/')[1]);
                    let precio_peso = parseFloat(input.getAttribute('data-precios').split('/')[0]);
                    let precio_bs = parseFloat(input.getAttribute('data-precios').split('/')[2]);

                    precio_peso = Math.round(precio_peso / 100) * 100

                    const modal_footer = document.getElementById('modal-footer')
                    modal_footer.classList.remove('hide')


                    let carrito_total_pesos = total_pesos + (precio_peso * cantidad);
                    let carrito_total_dolar = total_dolares + (precio_dolar * cantidad);
                    let carrito_total_bolivar = total_bolivares + (precio_bs * cantidad);


                    modal_footer.innerHTML = `
                           <div class="d-flex" style='gap: 15px;'>
                         <div class="me-2 vista_precio">TOTAL CARRITO: </div>
                        <div class="me-2 vista_precio text-success">$${recortarADosDecimales(carrito_total_dolar)}</div>
                        <div class="me-2 vista_precio text-info">${formatNumber(formatPeso(carrito_total_pesos))} Cop</div>
                        <div class="me-2 vista_precio text-danger">${formatNumber(recortarADosDecimales(carrito_total_bolivar))} Bs</div>
                        </div>

                        <div class="d-flex" style='gap: 15px;'>
                         <div class="me-2 vista_precio">${nombre}</div>
                        <div class="me-2 vista_precio text-success">$${recortarADosDecimales(precio_dolar * cantidad)}</div>
                        <div class="me-2 vista_precio text-info">${formatNumber(precio_peso * cantidad)} Cop</div>
                        <div class="me-2 vista_precio text-danger">${formatNumber(recortarADosDecimales(precio_bs * cantidad))} Bs</div>
                        </div>
                        `
                }
            })


            $(document).on('keyup', '#search', function() {
                // Al recargar los resultados, cualquier precio especial vuelve al normal.
                limpiarPreciosEspeciales();
                var nombreProducto = $(this).val();
                if (nombreProducto.trim() === '') {
                    // Buscador vacío: mostrar grilla de más vendidos y limpiar resultados
                    mostrarGridSiVacio();
                    $("#tabla_resultado_codigo_producto").html('');
                    const modal_footer = document.getElementById('modal-footer')
                    modal_footer.innerHTML = ''
                    modal_footer.classList.add('hide')
                    return;
                }

                ocultarGrid();
                if (nombreProducto.length > 2) {

                    let resultados = buscarConFuse(nombreProducto)
                    representarResultado(resultados)


                } else {
                    // vacia la tabla
                    $("#tabla_resultado_codigo_producto").html('');
                    const modal_footer = document.getElementById('modal-footer')
                    modal_footer.innerHTML = ''
                    modal_footer.classList.add('hide')
                }
            });




            // * IndexedBD //
            // Inicializar base IndexedDB con Dexie
            const db = new Dexie("POS_DB");

            // Definir estructura
            // Misma versión y stores que la tienda (index.php/checkout.php): si no,
            // el POS y la tienda se rompen entre sí con VersionError.
            db.version(2).stores({
                carritoActivo: 'id', // clave primaria será el id del producto
                carritosVenta: 'id', // para ventas ya procesadas
                carritosReservados: 'id', // para reservados
                cart_meta: 'id'
            });

            async function abrirDbCarrito() {
                try {
                    await db.open();
                } catch (err) {
                    if (err.name !== 'VersionError') throw err;
                    await Dexie.delete('POS_DB');
                    await db.open();
                }
            }

            // Caché de imágenes en una base APARTE: no toca POS_DB (compartida con la tienda,
            // que la declara en versión 2) y queda separada del carrito/ventas transaccionales.
            const dbImagenes = new Dexie("POS_IMAGENES_DB");
            dbImagenes.version(1).stores({
                imagenes: 'id' // { id, url, blob, ts } clave = id estable del producto
            });
            // * IndexedBD //


            // ── Imágenes de productos: miniaturas y modal ──────────────────
            // Referencias únicamente; las imágenes se descargan bajo demanda.
            const IMG_BASE = '/iseller_store/';
            const IMG_PLACEHOLDER = 'data:image/svg+xml;utf8,' + encodeURIComponent(
                '<svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#6A5A4C" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>'
            );
            const imgUrlCache = new Map(); // id -> objectURL (reutiliza y evita repetir descargas)
            const imgSinImagen = new Set(); // ids sin imagen para no reintentar en la sesión

            // El servidor ya resolvió UNA ruta existente (o vacío), así que no se prueban
            // candidatos y no se generan 404 en consola.
            function candidatosImagen(prod) {
                return prod.foto ? [IMG_BASE + prod.foto] : [];
            }

            // Devuelve un objectURL desde la caché local o descargándolo (y guardándolo). Nunca lanza.
            async function obtenerImagenProducto(prod) {
                const id = String(prod.id);
                if (imgUrlCache.has(id)) return imgUrlCache.get(id);
                if (imgSinImagen.has(id)) return null;

                const candidatos = candidatosImagen(prod);
                if (!candidatos.length) return null;

                // 1) Caché local → sigue funcionando sin conexión
                try {
                    const guardada = await dbImagenes.imagenes.get(id);
                    if (guardada && guardada.blob && candidatos.includes(guardada.url)) {
                        const url = URL.createObjectURL(guardada.blob);
                        imgUrlCache.set(id, url);
                        return url;
                    }
                } catch (e) {
                    /* IndexedDB no disponible */
                }

                // 2) Red → guarda blob localmente (no bloquea la interfaz)
                for (const url of candidatos) {
                    try {
                        const res = await fetch(url, {
                            cache: 'force-cache'
                        });
                        if (!res.ok) continue;
                        const blob = await res.blob();
                        if (!blob.type.startsWith('image/')) continue;
                        const objUrl = URL.createObjectURL(blob);
                        imgUrlCache.set(id, objUrl);
                        // ponytail: caché best-effort; si falla por cuota se ignora sin romper el POS
                        if (blob.size <= 1500000) {
                            dbImagenes.imagenes.put({
                                id: id,
                                url: url,
                                blob: blob,
                                ts: Date.now()
                            }).catch(() => {});
                        }
                        return objUrl;
                    } catch (e) {
                        // sin conexión o error de red: probar el siguiente candidato
                    }
                }

                // Solo marcar como "sin imagen" si estamos en línea (un fallo offline se reintenta luego)
                if (navigator.onLine) imgSinImagen.add(id);
                return null;
            }

            function cargarMiniatura(imgEl, prod) {
                obtenerImagenProducto(prod).then(function(url) {
                    if (!imgEl.isConnected) return;
                    if (url) {
                        // ponytail: umbral fijo; ajustar si alguna foto vertical se recorta de más
                        imgEl.onload = function() {
                            const w = imgEl.naturalWidth,
                                h = imgEl.naturalHeight;
                            imgEl.classList.toggle('pos-thumb--cover', !!(w && h && (w / h) < 0.75));
                        };
                    }
                    imgEl.src = url || IMG_PLACEHOLDER;
                });
            }

            // Modal de fotografía (única instancia, sin duplicar listeners)
            let modalImagen = null;
            let imgModalToken = 0;

            function abrirModalImagen(pid) {
                const prod = productos_por_id[pid];
                if (!prod) return;
                const token = ++imgModalToken;

                document.getElementById('modalImgNombre').textContent = prod.nombre;
                document.getElementById('modalImgPrecio').textContent = '$' + formatNumber(prod.precio_dolar_visible);
                document.getElementById('modalImgPrecioPeso').textContent = formatearMiles(formatPeso(prod.precio_peso_visible)) + ' Cop';
                document.getElementById('modalImgPrecioBs').textContent = formatNumber(recortarADosDecimales(prod.precio_bs_visible)) + ' Bs';

                const imgEl = document.getElementById('modalImgImagen');
                const estadoEl = document.getElementById('modalImgEstado');
                imgEl.classList.add('d-none');
                imgEl.removeAttribute('src');
                estadoEl.textContent = 'Cargando imagen…';
                estadoEl.classList.remove('d-none');

                if (!modalImagen) modalImagen = new bootstrap.Modal(document.getElementById('modalImagen'));
                modalImagen.show();

                obtenerImagenProducto(prod).then(function(url) {
                    if (token !== imgModalToken) return; // evita condiciones de carrera
                    if (url) {
                        imgEl.src = url;
                        imgEl.classList.remove('d-none');
                        estadoEl.classList.add('d-none');
                    } else {
                        estadoEl.textContent = navigator.onLine ?
                            'Este producto no tiene fotografía.' :
                            'Fotografía no disponible sin conexión.';
                    }
                });
            }

            // Listener delegado: uno solo para todas las filas (no se duplica al re-renderizar)
            $(document).on('click', '.btn-ver-foto', function(e) {
                e.preventDefault();
                e.stopPropagation();
                abrirModalImagen(String(this.dataset.pid));
            });


            let carritoActivo = {};

            // Cargar carrito activo desde IndexedDB al iniciar
            (async function cargarCarritoInicial() {
                await abrirDbCarrito();
                const items = await db.carritoActivo.toArray();
                carritoActivo = items.reduce((obj, item) => {
                    obj[item.id] = item;
                    return obj;
                }, {});
                actualizarCarritoJs();
            })();

            async function actualizarCarritoActivo() {
                const items = await db.carritoActivo.toArray();
                carritoActivo = items.reduce((obj, item) => {
                    obj[item.id] = item;
                    return obj;
                }, {});
                actualizarCarritoJs();
            }


            // REVISADO
            async function addtocarJS(id, dolarventa_p, pesoventa_p, bolivarventa_p, mayor, cantidad_por_mayor, cantidad_scann = null) {
                const inputCantidad = document.querySelector(`input[data-cantidad-id="${id}"]`);
                let cant = inputCantidad ? parseFloat(inputCantidad.value) : 1;


                // verifica que cantidad_scann sea un numero
                if (isNaN(cant) || cant <= 0) {
                    Alerta.toast('error', 'Cantidad inválida. Debe ser un número mayor a 0.');
                    return;
                }


                if (cantidad_scann != null) cant = parseFloat(cantidad_scann);

                if (!productos_por_id[id]) {
                    console.error(`Producto con ID ${id} no encontrado.`);
                    return;
                }
                const idPedido = id.toString(); // Asegurarse de que el ID sea una cadena

                const producto = productos_por_id[idPedido];

                if (carritoActivo[idPedido]) {
                    carritoActivo[idPedido].qty += cant;
                    const especial = preciosEspeciales[idPedido];
                    if (especial) {
                        carritoActivo[idPedido].price = especial.usd;
                        carritoActivo[idPedido].pricePeso = especial.peso;
                        carritoActivo[idPedido].priceBolivar = especial.bs;
                    }
                } else {
                    carritoActivo[idPedido] = {
                        id: idPedido,
                        name: producto.nombre,
                        price_C: parseFloat(producto.price_C),
                        price_C_Bs: parseFloat(producto.price_C_Bs),
                        price_C_Cop: parseFloat(producto.price_C_Cop),
                        price: parseFloat(dolarventa_p),
                        pricePeso: parseFloat(pesoventa_p),
                        priceBolivar: parseFloat(bolivarventa_p),
                        qty: cant,
                        mayor: mayor,
                        cantidadPaca: cantidad_por_mayor,
                        es_combo: producto.es_combo || 0,
                        combo_items: producto.combo_items || [],
                        paso: Number(producto.paso) || 1,
                        origen: producto.origen || 'v'
                    };
                }

                if (carritoActivo[idPedido].qty == 0) {
                    await db.carritoActivo.delete(idPedido);
                } else {
                    await db.carritoActivo.put(carritoActivo[idPedido]);
                }

                // El precio especial ya quedó congelado en el carrito: se descarta.
                delete preciosEspeciales[idPedido];

                $("#tabla_resultado_codigo_producto").html('');
                actualizarCarritoJs();
                $("#search").val('');
            }

            function vaciarCarritoJs() {
                if (!carritoActivo || Object.keys(carritoActivo).length === 0) {
                    return false;
                }
                Swal.fire({
                    title: '¿Estás seguro?',
                    text: "Esta acción vaciará tu carrito.",
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Sí, vaciar',
                    cancelButtonText: 'Cancelar'
                }).then(async (result) => {
                    if (result.isConfirmed) {
                        await db.carritoActivo.clear();
                        carritoActivo = {};
                        actualizarCarritoJs();
                        Alerta.toast('success', 'Carrito vaciado correctamente');
                    }
                });
            }


            async function actualizarCarritoJs() {

                $("#tabla-carrito tbody").html('');
                $("#tabla-carrito tfoot").html('');

                // Para sumar o restar unidades a un producto específico

                total_pesos = total_dolares = total_bolivares = 0;


                const items = Object.values(carritoActivo);

                if (items.length > 0) {
                    items.forEach(element => {
                        let subtotalPeso = element.pricePeso * element.qty;
                        let subtotalBolivar = element.priceBolivar * element.qty;
                        let subtotalDolar = element.price * element.qty;
                        subtotalPeso = Math.round(subtotalPeso);

                        const prodCat = productos_por_id[element.id];
                        const esComboItem = (Number(element.es_combo) === 1) || (prodCat && Number(prodCat.es_combo) === 1);
                        const btnVerComboCarrito = esComboItem ? `
                            <button class="btn btn-sm btn-outline-secondary" onclick="verProductosCombo('${element.id}')" title="Ver productos del combo">
                                <ion-icon style="font-size: 12px" name="layers-outline"></ion-icon>
                            </button>
                        ` : '';

                        $("#tabla-carrito tbody").append(`
                        <tr>
                            <td class="ac-c">${element.qty}</td>
                            <td class="ac-c">${element.name} ${esComboItem ? '<span class="badge bg-info ms-1">Combo</span>' : ''}</td>
                            <td class="ac-c">${formatearMiles(subtotalPeso)} Cop</td>
                            <td class="ac-c">${formatNumber(subtotalBolivar)} Bs</td>
                            <td class="ac-c">$${formatNumber(subtotalDolar)}</td>
                            <td class="ac-c">
                                ${btnVerComboCarrito}
                                <button class="btn btn-sm btn-outline-success" onclick="actualizarProductosCantidad('${element.id}', 'sumar')"><ion-icon style="font-size: 12px" name="arrow-up"></ion-icon></button>
                                <button class="btn btn-sm btn-outline-secondary" onclick="actualizarProductosCantidad('${element.id}', 'restar')"><ion-icon style="font-size: 12px" name="arrow-down"></ion-icon></button>
                                <button class="btn btn-sm btn-outline-danger" onclick="quitarProductoJs('${element.id}')"><ion-icon style="font-size: 12px"  name="trash-outline"></ion-icon></button>
                            </td>
                        </tr>
                    `);

                        total_pesos += subtotalPeso;
                        total_dolares += subtotalDolar;
                        total_bolivares += subtotalBolivar;
                    });
                    // elimina los decimales de total_pesos
                    total_pesos = Math.round(total_pesos);

                    $("#tabla-carrito tfoot").html(`
                    <tr>
                        <td></td>
                        <td><b>TOTAL:</b></td>
                        <td class="text-info">${formatearMiles(total_pesos)} Cop</td>
                        <td class="text-danger">${formatNumber(total_bolivares)} Bs</td>
                        <td class="text-success">$${formatNumber(total_dolares)}</td>
                        <td></td>
                    </tr>
                    `);

                    $('#botones_acciones').removeClass('hide');
                    $('#tabla-carrito').show();
                    $('#cart-empty-state').hide();
                } else {
                    $('#botones_acciones').addClass('hide');
                    $('#tabla-carrito').hide();
                    $('#cart-empty-state').show();
                }
            }

            // Para sumar o restar unidades a un producto específico
            async function actualizarProductosCantidad(id, accion) {
                if (id && accion) {
                    if (carritoActivo[id]) {
                        const paso = Number(carritoActivo[id].paso) || 1;
                        if (accion === 'sumar') {
                            carritoActivo[id].qty = Number(carritoActivo[id].qty) + paso;
                            await db.carritoActivo.put(carritoActivo[id]);
                        } else if (accion === 'restar') {
                            carritoActivo[id].qty = Number(carritoActivo[id].qty) - paso;
                            if (carritoActivo[id].qty <= 0.0001) {
                                delete carritoActivo[id]; // también quitar de memoria
                                await deleteFromIndexedDB('carritoActivo', id);
                            } else {
                                await db.carritoActivo.put(carritoActivo[id]);
                            }
                        }
                        actualizarCarritoJs();
                    }
                }
            }

            // Eliminar un producto del carrito
            async function quitarProductoJs(id) {
                await deleteFromIndexedDB('carritoActivo', id);
                await actualizarCarritoActivo()
            }
            // Eliminar un producto del carrito




            // ======================
            // FORMATEO DE NÚMEROS
            // ======================
            function formatNumber(num) {
                return parseFloat(num).toLocaleString('es-VE', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                });
            }

            // ======================
            // PAGO FRACCIONADO (varios medios)
            // ======================
            function _r2(n) {
                return Math.round((Number(n) + Number.EPSILON) * 100) / 100;
            }

            // Redondeo de pesos a la centena más cercana (mismo criterio que CalculadoraPrecios::formatPeso()).
            function redondearCentena(numero) {
                let resto = numero % 100;
                if (resto >= 50) {
                    return Math.ceil(numero / 100) * 100;
                } else {
                    return Math.floor(numero / 100) * 100;
                }
            }

            const METODOS_FRACCIONADO = {
                punto: { moneda: 'bs' },
                bioPago: { moneda: 'bs' },
                pagoMovil: { moneda: 'bs' },
                transferencia: { moneda: 'bs' },
                efectivo: { moneda: 'bs' },
                dolares: { moneda: 'usd' },
                pesos: { moneda: 'cop' }
            };

            function leerPagosFraccionados() {
                const out = {};
                Object.keys(METODOS_FRACCIONADO).forEach(k => {
                    const el = document.getElementById('frac_' + k);
                    out[k] = el ? (parseFloat(el.value) || 0) : 0;
                });
                return out;
            }

            /**
             * Calcula la cobertura del carrito: cada moneda con su propio total es un
             * precio completo, así que un pago cubre la fracción que representa en ella.
             */
            function calcularFraccionado() {
                const pagos = leerPagosFraccionados();

                // Totales del carrito en cada moneda. Cada una es un precio completo del
                // carrito (el cliente puede pagar todo en Bs, todo en COP o todo en USD).
                const totales = { usd: 0, cop: 0, bs: 0 };
                Object.values(carritoActivo).forEach(p => {
                    const qty = Number(p.qty) || 0;
                    totales.usd += (Number(p.price) || 0) * qty;
                    totales.cop += (Number(p.pricePeso) || 0) * qty;
                    totales.bs += (Number(p.priceBolivar) || 0) * qty;
                });

                // Cobertura: cada pago cubre la fracción que representa dentro del total de
                // su propia moneda. Convertir entre monedas con la tasa actual fallaba porque
                // los precios del carrito pueden ser snapshots de tasas anteriores: al pagar
                // "lo que faltaba" seguía apareciendo un faltante.
                const pagosPorMoneda = { usd: 0, cop: 0, bs: 0 };
                Object.keys(METODOS_FRACCIONADO).forEach(k => {
                    pagosPorMoneda[METODOS_FRACCIONADO[k].moneda] += Number(pagos[k]) || 0;
                });

                let cobertura = 0;
                ['usd', 'cop', 'bs'].forEach(m => {
                    if (totales[m] > 0) cobertura += pagosPorMoneda[m] / totales[m];
                });

                const falta = Math.max(0, 1 - cobertura);
                const saldado = falta * totales.usd <= 0.02;

                let restante = { usd: 0, cop: 0, bs: 0 };
                if (!saldado) {
                    restante.usd = _r2(falta * totales.usd);
                    restante.cop = Math.max(0, redondearCentena(falta * totales.cop));
                    restante.bs = _r2(falta * totales.bs);
                }

                // Vuelto: si el carrito ya está cubierto, el exceso se atribuye a una sola
                // moneda (la de mayor fracción sobrante) para no duplicar el vuelto.
                // shortcut: sin orden de pago real, en sobrepagos combinados el vuelto puede
                // atribuirse a otra moneda; basta para devolver el monto total.
                const exceso = { usd: 0, cop: 0, bs: 0 };
                if (cobertura > 1) {
                    let elegida = null;
                    let mejorFraccion = 0;
                    ['cop', 'bs', 'usd'].forEach(m => {
                        if (totales[m] <= 0) return;
                        const otros = Math.min(1, cobertura - (pagosPorMoneda[m] / totales[m]));
                        const requerido = (1 - otros) * totales[m];
                        const sobrante = pagosPorMoneda[m] - requerido;
                        if (sobrante <= 0) return;
                        const fraccion = sobrante / totales[m];
                        if (fraccion > mejorFraccion) {
                            mejorFraccion = fraccion;
                            elegida = { moneda: m, monto: sobrante };
                        }
                    });
                    if (elegida) exceso[elegida.moneda] = elegida.monto;
                }
                exceso.usd = _r2(exceso.usd);
                exceso.cop = Math.round(exceso.cop);
                exceso.bs = _r2(exceso.bs);

                return {
                    pagos,
                    saldado,
                    restante,
                    exceso
                };
            }

            // Vuelto: se descuenta del efectivo de la misma moneda antes de guardar,
            // para que el cierre de caja cuadre con lo que realmente queda en caja.
            // shortcut: solo se devuelve vuelto desde métodos en efectivo (no por punto/tarjeta);
            // si el sobrante supera lo ingresado en efectivo, el resto queda como diferencia en el cierre.
            function pagosFraccionadosNetos() {
                const r = calcularFraccionado();
                const neto = { ...r.pagos };
                const orden = {
                    bs: ['efectivo'],
                    usd: ['dolares'],
                    cop: ['pesos']
                };
                ['usd', 'cop', 'bs'].forEach(m => {
                    let ex = Number(r.exceso[m]) || 0;
                    const minimo = (m === 'cop') ? 1 : 0.01;
                    if (ex < minimo) return;
                    for (const k of orden[m]) {
                        if (ex < minimo) break;
                        const actual = Number(neto[k]) || 0;
                        const quitar = Math.min(actual, ex);
                        neto[k] = _r2(actual - quitar);
                        ex -= quitar;
                    }
                });
                return neto;
            }

            function textoVuelto(exceso) {
                const partes = [];
                if (exceso.usd > 0.01) partes.push('$' + formatNumber(exceso.usd));
                if (exceso.cop > 1) partes.push(formatearMiles(exceso.cop) + ' COP');
                if (exceso.bs > 0.05) partes.push(formatNumber(exceso.bs) + ' Bs');
                return partes.join(' · ');
            }

            function actualizarFraccionadoUI() {
                if (!document.getElementById('seccionFraccionado')) return;
                const r = calcularFraccionado();

                document.getElementById('fracFaltaCop').textContent = formatearMiles(r.restante.cop);
                document.getElementById('fracFaltaBs').textContent = formatNumber(r.restante.bs);
                document.getElementById('fracFaltaUsd').textContent = '$' + formatNumber(r.restante.usd);

                document.querySelectorAll('#seccionFraccionado .frac-fill').forEach(btn => {
                    const def = METODOS_FRACCIONADO[btn.dataset.fracFill];
                    if (!def) return;
                    const min = def.moneda === 'cop' ? 1 : 0.01;
                    btn.disabled = (Number(r.restante[def.moneda]) || 0) < min;
                });

                const estado = document.getElementById('fracEstado');
                const vuelto = textoVuelto(r.exceso);

                if (r.saldado && vuelto) {
                    estado.textContent = 'Cuenta cubierta · Vuelto: ' + vuelto;
                    estado.className = 'frac-estado exceso';
                } else if (r.saldado) {
                    estado.textContent = 'Cuenta cubierta';
                    estado.className = 'frac-estado ok';
                } else {
                    estado.textContent = 'Falta por cubrir la cuenta';
                    estado.className = 'frac-estado aviso';
                }
            }

            let pasoDespachoActual = 1;

            // Alterna entre el paso 1 (despacho) y el paso 2 (fracciones).
            function irPasoDespacho(paso) {
                pasoDespachoActual = (paso === 2) ? 2 : 1;

                const p1 = document.getElementById('pasoDespacho1');
                const p2 = document.getElementById('pasoDespacho2');
                const atras = document.getElementById('btnAtrasDespacho');
                const cancelar = document.getElementById('btnCancelarDespacho');
                const confirmar = document.getElementById('btnConfirmarDespacho');
                const wizard = document.getElementById('wizardDespacho');

                if (p1) p1.classList.toggle('d-none', pasoDespachoActual === 2);
                if (p2) p2.classList.toggle('d-none', pasoDespachoActual !== 2);
                if (atras) atras.classList.toggle('d-none', pasoDespachoActual !== 2);
                if (cancelar) cancelar.classList.toggle('d-none', pasoDespachoActual === 2);
                if (confirmar) {
                    confirmar.textContent = pasoDespachoActual === 2 ? 'Confirmar venta' : 'Continuar';
                    confirmar.disabled = false;
                }
                if (wizard) {
                    wizard.querySelectorAll('.wizard-step').forEach(s => {
                        const n = Number(s.dataset.step);
                        s.classList.toggle('active', n === pasoDespachoActual);
                        s.classList.toggle('done', n < pasoDespachoActual);
                    });
                }
                if (pasoDespachoActual === 2) {
                    actualizarFraccionadoUI();
                    const primero = document.querySelector('#pasoDespacho2 input');
                    if (primero) primero.focus();
                }
            }

            function resetFraccionado() {
                const sec = document.getElementById('seccionFraccionado');
                if (sec) sec.querySelectorAll('input').forEach(i => i.value = '');
                const wizard = document.getElementById('wizardDespacho');
                if (wizard) wizard.classList.add('d-none');
                irPasoDespacho(1);
            }

            function resetFraccionadoMontos() {
                const sec = document.getElementById('seccionFraccionado');
                if (!sec) return;
                sec.querySelectorAll('input').forEach(i => i.value = '');
                actualizarFraccionadoUI();
            }

            // Suma al monto del input lo que falta por cubrir en su moneda.
            function completarFraccionado(clave) {
                const def = METODOS_FRACCIONADO[clave];
                const input = document.getElementById('frac_' + clave);
                if (!def || !input) return;

                const falta = Number(calcularFraccionado().restante[def.moneda]) || 0;
                const min = def.moneda === 'cop' ? 1 : 0.01;
                if (falta < min) return;

                input.value = _r2((parseFloat(input.value) || 0) + falta);
                actualizarFraccionadoUI();
                input.focus();
            }

            function resumenFaltante() {
                const r = calcularFraccionado().restante;
                return `${formatearMiles(r.cop)} COP · ${formatNumber(r.bs)} Bs · $${formatNumber(r.usd)}`;
            }

            // ======================
            // PROCESAR PEDIDO (VENTA)
            // ======================
            async function procesarPedido(metodoPago, despacho, cliente = {
                nombre: '',
                cedula: '',
                telefono: ''
            }) {
                if (!carritoActivo || Object.keys(carritoActivo).length === 0) {
                    console.warn("No hay carrito activo para procesar.");
                    return false;
                }

                // proceso extra de verificar que no existan duplicados

                const idPedido = String(Date.now()) + '-' + Math.floor(Math.random() * 10000);
                const tsPedido = parseInt(String(idPedido).split('-')[0], 10);
                const fechaPedido = new Date(tsPedido);
                const pad2 = n => String(n).padStart(2, '0');
                const fechaVenta = `${fechaPedido.getFullYear()}-${pad2(fechaPedido.getMonth() + 1)}-${pad2(fechaPedido.getDate())} ${pad2(fechaPedido.getHours())}:${pad2(fechaPedido.getMinutes())}:${pad2(fechaPedido.getSeconds())}`;
                const datosCliente = {
                    nombre: cliente.nombre || "",
                    cedula: cliente.cedula || "",
                    telefono: cliente.telefono || ""
                };

                let valorFinalBs = 0;
                let valorFinalCop = 0;
                let valorFinalVenta = 0;

                for (let k in carritoActivo) {
                    if (carritoActivo.hasOwnProperty(k)) {
                        let prod = carritoActivo[k];
                        console.log('PRODU' + prod)
                        // aquí asumo que quieres precio * cantidad
                        valorFinalVenta += prod.price * (prod.qty ?? 1);
                        valorFinalBs += prod.priceBolivar * (prod.qty ?? 1);
                        valorFinalCop += prod.pricePeso * (prod.qty ?? 1);
                    }
                }
                console.log("ValorFinalVenta:", valorFinalBs);
                console.log("ValorFinalVenta:", valorFinalCop);


                let nuevoPedido = {
                    id: idPedido,
                    fechaVenta,
                    metodoPago,
                    despacho, // 1= Venta normal, 2= crédito, 3= descuento
                    valorFinalVenta,
                    valorFinalBs,
                    valorFinalCop,
                    datosCliente,
                    productos: carritoActivo,
                    status: 'sin enviar',
                    respuesta: 'ndp',
                    usuario_id: "<?php echo $usuario_id ?>",
                    usuario_nombre: "<?php echo $nombreUsuario ?>"
                };

                if (metodoPago === 'option8') {
                    nuevoPedido.pagosFraccionados = pagosFraccionadosNetos();
                }

                // =========================================================================
                // 2. ¡AQUÍ LO LLAMAS! - VALIDACIÓN ANTES DE GUARDAR
                // =========================================================================
                const verificacion = validarEstructuraVenta(nuevoPedido);
                if (!verificacion.valido) {
                    console.error("Pedido rechazado por estructura inválida:", verificacion.error);
                    Alerta.toast('error', `Error al armar venta: ${verificacion.error}`);
                    return false; // Frenamos por completo y no limpiamos el carrito de la pantalla
                }



                // Guardar en IndexedDB
                try {
                    await db.carritosVenta.put(nuevoPedido);
                    //  console.log(`Pedido ${idPedido} guardado en IndexedDB`);


                    // Limpiar carrito activo
                    carritoActivo = {};
                    await db.carritoActivo.clear();

                    $("#tabla-carrito tbody").html('');
                    $("#tabla-carrito tfoot").html('');

                    // Solicitar impresion solo si tickets está habilitado
                    if (Number(configuraciones.tickets) === 1) {
                        confirmar_e_imprimir(nuevoPedido, 'BS')
                    }

                    // Llamar función de envío (puede sincronizar cuando haya internet)
                    enviarPedidosProcesados();
                    return true;


                } catch (e) {
                    console.error("Error guardando en IndexedDB, ", e);
                }


            }

            document.getElementById('btn-vender').addEventListener('click', function() {
                confirmarVenta('venta');
            });


            // ======================
            // GUARDAR CARRITO RESERVADO
            // ======================
            async function reservarCarrito() {
                if (!carritoActivo || Object.keys(carritoActivo).length === 0) {
                    console.warn("No hay carrito activo para procesar.");
                    return false;
                }

                Swal.fire({
                    title: 'Identifique el carrito para reservar',
                    html: `<input id="cliente" class="form-control" placeholder="Identificador (puede ser el nombre del cliente)">`,
                    confirmButtonText: 'Continuar',
                    confirmButtonColor: '#32d7c0',
                    customClass: {
                        popup: 'swal-metodo-pago'
                    },
                    didOpen: () => Swal.getConfirmButton().setAttribute('id', 'btnVender'),
                    preConfirm: () => {
                        const nombre = document.getElementById('cliente').value.trim();
                        if (!nombre) Swal.showValidationMessage('Por favor, ingresa el identificador del carrito');
                        return nombre;
                    }
                }).then(async (result) => {
                    if (!result.isConfirmed) return;

                    const cliente = result.value;
                    const idPedido = String(Date.now()) + '-' + Math.floor(Math.random() * 10000);

                    let nuevoPedidoReservado = {
                        cliente,
                        id: idPedido,
                        productos: carritoActivo
                    };

                    // Guardar en IndexedDB
                    try {
                        await db.carritosReservados.put(nuevoPedidoReservado);
                        console.log(`Carrito reservado ${idPedido} guardado en IndexedDB`);
                    } catch (e) {
                        console.error("Error guardando en IndexedDB:", e);
                    }
                    await db.carritoActivo.clear();
                    carritoActivo = {};

                    $("#tabla-carrito tbody").html('');
                    $("#tabla-carrito tfoot").html('');
                    Alerta.toast('success', 'Carrito reservado correctamente');

                    actualizarProductosReservados();
                });
            }

            document.getElementById('btn-reservar').addEventListener('click', function() {
                reservarCarrito();
            });

            // ======================
            // ENVIAR PEDIDOS PROCESADOS
            // ======================
            /**
             * Valida de forma estricta que el pedido cumpla con la estructura exacta
             * y tipos de datos que el backend PHP espera recibir.
             * * @param {Object} pedido - El objeto del carrito/pedido a validar.
             * @returns {Object} { valido: boolean, error: string|null }
             */
            function validarEstructuraVenta(pedido) {
                if (!pedido || typeof pedido !== 'object') {
                    return {
                        valido: false,
                        error: "El formato del pedido no es un objeto válido."
                    };
                }

                // 1. VALIDACIÓN DE CAMPOS DE LA ORDEN PRINCIPAL
                if (!pedido.id) {
                    return {
                        valido: false,
                        error: "Falta el ID único del pedido (id)."
                    };
                }
                if (!pedido.metodoPago || typeof pedido.metodoPago !== 'string') {
                    return {
                        valido: false,
                        error: `Pedido [ID: ${pedido.id}]: El 'metodoPago' es obligatorio y debe ser texto.`
                    };
                }
                if (!pedido.despacho) {
                    return {
                        valido: false,
                        error: `Pedido [ID: ${pedido.id}]: El campo 'despacho' es obligatorio.`
                    };
                }

                // Desglose obligatorio cuando el pago es fraccionado
                if (pedido.metodoPago === 'option8') {
                    const pf = pedido.pagosFraccionados;
                    if (!pf || typeof pf !== 'object') {
                        return {
                            valido: false,
                            error: `Pedido [ID: ${pedido.id}]: Falta el desglose 'pagosFraccionados'.`
                        };
                    }
                    const claves = ['punto', 'bioPago', 'pagoMovil', 'transferencia', 'efectivo', 'dolares', 'pesos'];
                    let positivo = false;
                    for (const k of claves) {
                        const v = Number(pf[k] ?? 0);
                        if (!isFinite(v) || v < 0) {
                            return {
                                valido: false,
                                error: `Pedido [ID: ${pedido.id}]: Monto fraccionado inválido en '${k}'.`
                            };
                        }
                        if (v > 0) positivo = true;
                    }
                    if (!positivo) {
                        return {
                            valido: false,
                            error: `Pedido [ID: ${pedido.id}]: El pago fraccionado no tiene montos.`
                        };
                    }
                }

                // Validar que los montos finales existan y sean numéricos
                if (pedido.valorFinalBs === undefined || pedido.valorFinalBs === null || isNaN(Number(pedido.valorFinalBs))) {
                    return {
                        valido: false,
                        error: `Pedido [ID: ${pedido.id}]: 'valorFinalBs' es inválido o no numérico.`
                    };
                }
                if (pedido.valorFinalCop === undefined || pedido.valorFinalCop === null || isNaN(Number(pedido.valorFinalCop))) {
                    return {
                        valido: false,
                        error: `Pedido [ID: ${pedido.id}]: 'valorFinalCop' es inválido o no numérico.`
                    };
                }

                // 2. VALIDACIÓN ESTRICTA DE PRODUCTOS
                // Convierte el objeto indexado (carritoActivo) o un array a una lista iterable
                const listaProductos = Array.isArray(pedido.productos) ?
                    pedido.productos :
                    Object.values(pedido.productos || {});

                if (listaProductos.length === 0) {
                    return {
                        valido: false,
                        error: `Pedido [ID: ${pedido.id}]: El listado de 'productos' está vacío o no es válido.`
                    };
                }

                for (let i = 0; i < listaProductos.length; i++) {
                    const prod = listaProductos[i];
                    const path = `Pedido [ID: ${pedido.id}] -> Producto [Index: ${i}]`;

                    if (!prod.id) return {
                        valido: false,
                        error: `${path}: Falta el 'id' del producto.`
                    };
                    if (!prod.name) return {
                        valido: false,
                        error: `${path}: Falta el 'name' (nombre) del producto.`
                    };

                    // Validar cantidad
                    if (prod.qty === undefined || prod.qty === null || isNaN(Number(prod.qty)) || Number(prod.qty) <= 0) {
                        return {
                            valido: false,
                            error: `${path}: La cantidad 'qty' debe ser un número mayor a cero.`
                        };
                    }

                    // Mapeo de los precios requeridos por la función agregarAlCarrito() en el backend
                    const preciosRequeridos = ['price_C', 'price_C_Bs', 'price_C_Cop', 'price', 'pricePeso', 'priceBolivar'];

                    for (let precio of preciosRequeridos) {
                        if (prod[precio] === undefined || prod[precio] === null || isNaN(Number(prod[precio]))) {
                            return {
                                valido: false,
                                error: `${path}: El campo de precio '${precio}' es obligatorio y debe ser numérico.`
                            };
                        }
                    }

                    // Validación especial para ventas al Mayor (El back evalúa si es igual a '1')
                    if (prod.mayor === '1' || prod.mayor === 1) {
                        if (prod.cantidadPaca === undefined || prod.cantidadPaca === null || isNaN(Number(prod.cantidadPaca))) {
                            return {
                                valido: false,
                                error: `${path}: Está marcado como venta al mayor, pero 'cantidadPaca' es inválido o no existe.`
                            };
                        }
                    }
                }

                // 3. VALIDACIÓN DE DATOS DE CLIENTE (Crítico si despacho == '2' (Crédito))
                const datosCliente = pedido.datosCliente || {};

                if (pedido.despacho === '2' || pedido.despacho === 2) {
                    if (!datosCliente.cedula || String(datosCliente.cedula).trim() === '') {
                        return {
                            valido: false,
                            error: `Pedido [ID: ${pedido.id}]: La cédula del cliente es obligatoria para ventas a crédito.`
                        };
                    }
                    if (!datosCliente.nombre || String(datosCliente.nombre).trim() === '') {
                        return {
                            valido: false,
                            error: `Pedido [ID: ${pedido.id}]: El nombre del cliente es obligatorio para ventas a crédito.`
                        };
                    }
                }

                return {
                    valido: true,
                    error: null
                };
            }
            async function enviarPedidosProcesados() {
                let pedidosIndexedDB = await db.carritosVenta.toArray();
                let pendientes = pedidosIndexedDB.filter(p => p.status === 'sin enviar');

                if (pendientes.length === 0) {
                    return;
                }

                comprobarConexion(async function(hayInternet) {
                    if (!hayInternet) {
                        Alerta.toast('warning', 'No hay conexión a internet. Las ventas se guardarán localmente.');
                        btnConfirmarDespacho.disabled = false;
                        actualizarProductosSinEnviar();
                        return;
                    }

                    let exitos = 0;
                    let fallos = 0;

                    for (let pedido of pendientes) {
                        try {
                            let response = await enviarUnPedido(pedido);

                            if (response.status) {
                                let verificadoEnBD = await validacionDeVentasAsincrona(pedido);

                                if (verificadoEnBD) {
                                    pedido.status = 'enviado';
                                    pedido.respuesta = JSON.stringify(response);
                                    await db.carritosVenta.put(pedido);
                                    exitos++;
                                } else {
                                    console.error(`El servidor dijo "éxito" pero el pedido ID ${pedido.id} NO se encontró en la BD.`);
                                    Alerta.toast('error', `Error de consistencia en pedido ${pedido.id}. Se mantendrá local.`);
                                    fallos++;
                                }
                            } else {
                                console.error(`Error en pedido ID ${pedido.id}:`, response.data);
                                Alerta.toast('error', `Error en pedido ${pedido.id}: ${response.data}`);
                                fallos++;
                            }
                        } catch (error) {
                            console.error(`Error crítico de red/servidor en pedido ${pedido.id}:`, error);
                            fallos++;
                            break;
                        }
                    }

                    if (exitos > 0 && fallos === 0) {
                        Alerta.toast('success', 'Todos los pedidos se sincronizaron y verificaron correctamente.');
                    } else if (exitos > 0 && fallos > 0) {
                        Alerta.toast('warning', `Sincronización parcial: ${exitos} verificados, ${fallos} retenidos o fallidos.`);
                    }

                    // Si el tutorial está activo y en paso 3 (ventas), intentar avanzarlo
                    if (exitos > 0 && typeof window.tutorialAvanzar === 'function') {
                        setTimeout(function() {
                            window.tutorialAvanzar();
                        }, 1200);
                    }

                    // Actualizar el ranking de más vendidos si se registraron ventas
                    if (exitos > 0) refrescarTopVendidos();

                    actualizarProductosSinEnviar();
                    actualizarProductosEnviados();
                    btnConfirmarDespacho.disabled = false;
                    cargarUltimasOrdenes();
                });
            }
            // NUEVA FUNCIÓN DE VALIDACIÓN ASÍNCRONA
            async function validacionDeVentasAsincrona(pedido) {
                try {
                    const respuesta = await fetch(base_url + 'accion_carta.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded'
                        },
                        body: new URLSearchParams({
                            action: 'verificarExistenciaPedido',
                            pedido_id: pedido.id // Enviamos el ID único que identifica este pedido en tu sistema
                        })
                    });

                    if (!respuesta.ok) return false;

                    const resultado = await respuesta.json();

                    // Retorna estrictamente true o false dependiendo de la respuesta real del backend
                    return resultado.existe === true;

                } catch (error) {
                    console.error(`Fallo la verificación de seguridad para el pedido ${pedido.id}:`, error);
                    // Ante cualquier duda o caída de red en este punto, devolvemos false para proteger los datos
                    return false;
                }
            }






            // Función auxiliar para aislar la petición fetch de un solo pedido
            async function enviarUnPedido(pedido) {
                // Nota: Ahora mandamos el objeto pedido directamente en un array, 
                // así no tienes que cambiar drásticamente tu PHP, seguirá recibiendo un array de 1 elemento.
                let respuesta = await fetch(base_url + 'accion_carta.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded'
                    },
                    body: new URLSearchParams({
                        action: 'enviarPedidos',
                        pedidos: JSON.stringify([pedido]), // Lo envolvemos en un array [ ]
                    }),
                });

                let texto = await respuesta.text();
                return JSON.parse(texto);
            }

            // ======================
            // MOSTRAR CARRITOS RESERVADOS
            // ======================
            async function actualizarProductosReservados() {
                document.getElementById('ul-productos-reservados').innerHTML = '';
                document.getElementById('cantidad-reservados').innerHTML = '';

                // Leer desde IndexedDB
                let items = await db.carritosReservados.toArray();
                items = items.reverse();

                if (items.length > 0) {
                    document.getElementById('cantidad-reservados').innerHTML = `<span class="badge bg-warning">${items.length}</span>`;
                    items.forEach(element => {
                        const fecha = new Date(parseInt(element.id));
                        const fechaEspañol = fecha.toLocaleDateString('es-VE', {
                            weekday: 'long',
                            year: 'numeric',
                            month: 'long',
                            day: 'numeric',
                            hour: '2-digit',
                            minute: '2-digit',
                            hour12: true
                        });
                        const cliente = element.cliente || 'Cliente no especificado';

                        let productosHTML = '';
                        let totalPesos = 0;
                        let totalDolares = 0;
                        let totalBolivares = 0;
                        Object.values(element.productos).forEach(prod => {
                            productosHTML += `<span class="badge" style="background:rgba(163, 10, 18,0.12);color:var(--dash-mint);">${prod.name} (x${prod.qty})</span> `;
                            totalPesos += prod.pricePeso * prod.qty;
                            totalDolares += prod.price * prod.qty;
                            totalBolivares += prod.priceBolivar * prod.qty;
                        });

                        let html = `
                <li class="list-none item-reservado mb-2">
                    <div class="item-reservado-header p-3">
                        <div class="avatar">
                            <ion-icon name="briefcase-outline"></ion-icon>
                        </div>
                        <div>
                            <p class="m-0 p-0">${cliente}</p>
                            <small>${fechaEspañol}</small>
                        </div>
                    </div>
                    <div class="item-reservado-body pl-4 pb-3 row" >
                        <div class="d-flex justify-content-between flex-column col-lg-9">
                            <div>${productosHTML}</div>
                            <div class="d-flex mt-2 totales-pendiente">
                                <p>TOTALES:</p>
                                <p class="text-info">${formatNumber(totalPesos)} P</p>
                                <p class="text-danger">${formatNumber(totalBolivares)} Bs</p>
                                <p class="text-success">$${formatNumber(totalDolares)}</p>
                            </div>
                        </div>
                        <div class="btn-list-item text-center d-flex pr-4 col-lg-3 text-end">
                            <button class="btn btn-success" onclick="retomarCarrito('${element.id}')">Retomar carrito</button>
                            <button class="btn btn-danger" onclick="eliminarCarritoReservado('${element.id}')">Eliminar</button>
                        </div>
                    </div>
                </li>
            `;
                        document.getElementById('ul-productos-reservados').innerHTML += html;
                    });
                }
            }

            // ─── Exportar Enviados a Excel ───
            async function exportarEnviadosExcel() {
                items = await getAllFromIndexedDB('carritosVenta');
                const inicioHoy = new Date();
                inicioHoy.setHours(0, 0, 0, 0);
                const finHoy = new Date();
                finHoy.setHours(23, 59, 59, 999);
                items = items.filter(p => {
                    if (p.status !== 'enviado') return false;
                    const ts = parseInt(String(p.id).split('-')[0]);
                    if (isNaN(ts)) return false;
                    const fecha = new Date(ts);
                    return fecha >= inicioHoy && fecha <= finHoy;
                });

                if (items.length === 0) {
                    Alerta.toast('warning', 'No hay datos para exportar.');
                    return;
                }

                let metodosPago = {
                    option1: '(1) Punto',
                    option2: '(5) Pago Movil',
                    option3: '(6) Transferencia',
                    option4: '(4) Efectivo',
                    option5: '(7) Dólares',
                    option6: '(3) Pesos',
                    option7: '(2) BioPago',
                    option8: '(8) Fraccionado'
                };

                function formatNumber(n) {
                    return Number(n).toLocaleString('es-VE', {
                        minimumFractionDigits: 2,
                        maximumFractionDigits: 2
                    });
                }

                function formatearMiles(n) {
                    return Number(n).toLocaleString('es-CO', {
                        minimumFractionDigits: 0,
                        maximumFractionDigits: 0
                    });
                }

                let csv = '\uFEFF';
                csv += 'Id Registro,Monto,Moneda,Tipopago,Respuesta,Status,Usuario\n';

                items.forEach(element => {
                    const metodoPago = element.metodoPago;
                    let totalPesos = 0,
                        totalDolares = 0,
                        totalBolivares = 0;

                    Object.values(element.productos || {}).forEach(prod => {
                        totalPesos += prod.pricePeso * prod.qty;
                        totalDolares += prod.price * prod.qty;
                        totalBolivares += prod.priceBolivar * prod.qty;
                    });

                    let monedas = {
                        option1: 'Bs',
                        option2: 'Bs',
                        option3: 'Bs',
                        option4: 'Bs',
                        option5: 'Usd',
                        option6: 'Cop',
                        option7: 'Bs',
                        option8: 'Usd'
                    };
                    let moneda = monedas[metodoPago] || 'Bs';
                    let monto;
                    switch (moneda) {
                        case 'Bs':
                            monto = formatNumber(totalBolivares);
                            break;
                        case 'Cop':
                            monto = formatearMiles(totalPesos);
                            break;
                        case 'Usd':
                            monto = '$ ' + formatNumber(totalDolares);
                            break;
                    }

                    let respuesta = JSON.parse(element.respuesta || '{}');
                    let respStr = (respuesta.data || '') + ' - ' + (respuesta.ids || []);
                    let statusStr = respuesta.status === true ? 'OK' : 'ERROR';

                    let idReg = '#';
                    let tipoPago = metodosPago[metodoPago] ?? 'PENDIENTE';
                    let usuario = element.usuario_nombre || '';

                    csv += `${idReg},${monto},${moneda},${tipoPago},"${respStr.replace(/"/g,'""')}",${statusStr},${usuario}\n`;
                });

                const blob = new Blob([csv], {
                    type: 'text/csv;charset=utf-8;'
                });
                const link = document.createElement('a');
                link.href = URL.createObjectURL(blob);
                link.download = 'enviados_' + new Date().toISOString().slice(0, 10) + '.csv';
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                URL.revokeObjectURL(link.href);
            }

            // ======================
            // SINCRONIZACIÓN AUTOMÁTICA
            // ======================

            // Inicializar al cargar
            actualizarProductosReservados();
            actualizarProductosEnviados();
            enviarPedidosProcesados();


            //here

            async function deleteFromIndexedDB(storeName, id) {
                try {
                    await db.table(storeName).delete(String(id));
                    console.log(`Registro con ID ${id} eliminado de ${storeName}`);
                } catch (err) {
                    console.error(`Error eliminando de ${storeName}`, err);
                }
            }

            // Obtiene un registro por clave primaria
            async function getFromIndexedDB(storeName, id) {
                try {
                    return await db.table(storeName).get(String(id)); // forzar string
                } catch (error) {
                    console.error(`Error obteniendo registro de ${storeName}`, error);
                    return null;
                }
            }

            // Obtiene todos los registros de un store
            async function getAllFromIndexedDB(storeName) {
                try {
                    return await db.table(storeName).toArray();
                } catch (error) {
                    console.error(`Error obteniendo todos los registros de ${storeName}`, error);
                    return [];
                }
            }


            // RETOMAR CARRITO RESERVADO
            async function retomarCarrito(carritoId) {
                try {
                    const key = String(carritoId);
                    const carritoData = await getFromIndexedDB('carritosReservados', key);

                    if (!carritoData) {
                        Alerta.toast('error', 'Carrito reservado no encontrado');
                        return;
                    }

                    // 1) Limpiar store de carrito activo en IndexedDB
                    await db.carritoActivo.clear();

                    // 2) Reconstruir carritoActivo en memoria y preparar puts
                    carritoActivo = {}; // reset en memoria
                    const entries = Object.entries(carritoData.productos || {}); // [ [id, prod], ... ]

                    const puts = entries.map(([prodId, prod]) => {
                        const idStr = String(prod.id ?? prodId); // asegurar string consistente
                        const record = {
                            ...prod,
                            id: idStr,
                            qty: Number(prod.qty) || 1
                        };
                        // actualizar memoria
                        carritoActivo[idStr] = record;
                        // devolver la promesa put (no await aquí)
                        return db.carritoActivo.put(record);
                    });

                    // 3) Esperar que terminen todas las operaciones de guardado
                    await Promise.all(puts);

                    // 4) Borrar el carrito reservado
                    await deleteFromIndexedDB('carritosReservados', key);

                    // Opcional: debug (quita en producción)
                    console.log('carritoActivo (en memoria) después de retomar:', carritoActivo);
                    console.log('Contenido de db.carritoActivo:', await db.carritoActivo.toArray());

                    // 5) Actualizar la UI solo ahora que la memoria y la DB están listas
                    await actualizarCarritoJs();

                    // 6) Actualizar lista de reservados y UI general
                    await actualizarProductosReservados();
                    Alerta.toast('success', 'Carrito retomado correctamente');
                    document.getElementById('home-tab')?.click();

                } catch (error) {
                    console.error("Error al retomar carrito:", error);
                    Alerta.toast('error', 'Error al retomar carrito.');
                }
            }





            // ELIMINAR CARRITO RESERVADO
            async function eliminarCarritoReservado(carritoId) {
                Swal.fire({
                    title: '¿Estás seguro?',
                    text: "Esta acción eliminará el carrito reservado.",
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Sí, eliminar',
                    cancelButtonText: 'Cancelar'
                }).then(async (result) => {
                    if (result.isConfirmed) {
                        await deleteFromIndexedDB('carritosReservados', carritoId);

                        actualizarProductosReservados();
                        Alerta.toast('success', 'Carrito eliminado correctamente');
                    }
                });
            }
            // ELIMINAR CARRITO RESERVADO


            // MOSTRAR PRODUCTOS ENVIADOS
            async function actualizarProductosEnviados() {
                document.getElementById('table-productos-enviados').innerHTML = '';
                document.getElementById('cantidad-enviados').innerHTML = '';

                items = await getAllFromIndexedDB('carritosVenta');
                const inicioHoy = new Date();
                inicioHoy.setHours(0, 0, 0, 0);
                const finHoy = new Date();
                finHoy.setHours(23, 59, 59, 999);
                items = items.filter(p => {
                    if (p.status !== 'enviado') return false;
                    const ts = parseInt(String(p.id).split('-')[0]);
                    if (isNaN(ts)) return false;
                    const fecha = new Date(ts);
                    return fecha >= inicioHoy && fecha <= finHoy;
                });
                items.reverse();
                let totalesBs = 0;
                let totalesCop = 0;
                let totalesUsd = 0;

                if (items.length > 0) {
                    document.getElementById('cantidad-enviados').innerHTML = `<span class="badge bg-info">${items.length}</span>`;

                    items.forEach(element => {
                        const fecha = new Date(parseInt(element.id));
                        const fechaHoy = new Date();
                        // comparar fechas antes de proceder



                        const fechaEspañol = fecha.toLocaleDateString('es-VE', {
                            weekday: 'long',
                            year: 'numeric',
                            month: 'long',
                            day: 'numeric'
                        });

                        const metodoPago = element.metodoPago;
                        let productosHTML = '';
                        let totalPesos = 0,
                            totalDolares = 0,
                            totalBolivares = 0;

                        Object.values(element.productos || {}).forEach(prod => {
                            productosHTML += `<span class="badge" style="background:rgba(163, 10, 18,0.12);color:var(--dash-mint);">${prod.name} (x${prod.qty})</span> `;
                            totalPesos += prod.pricePeso * prod.qty;
                            totalDolares += prod.price * prod.qty;
                            totalBolivares += prod.priceBolivar * prod.qty;
                        });


                        let tipoVenta = {
                            1: 'Venta',
                            2: 'Crédito',
                            3: 'Descuento'
                        }

                        let monedas = {
                            option1: 'Bs',
                            option2: 'Bs',
                            option3: 'Bs',
                            option4: 'Bs',
                            option5: 'Usd',
                            option6: 'Cop',
                            option7: 'Bs',
                            option8: 'Usd'
                        }
                        let moneda = monedas[metodoPago];
                        let monto;

                        switch (moneda) {
                            case 'Bs':
                                monto = formatNumber(totalBolivares);
                                totalesBs += totalBolivares;
                                break;
                            case 'Cop':
                                monto = formatearMiles(totalPesos);
                                totalesCop += totalPesos;
                                break;
                            case 'Usd':
                                monto = formatNumber(totalDolares);
                                totalesUsd += totalDolares;
                                break;
                        }
                        let respuesta = JSON.parse(element.respuesta)
                        let result = respuesta.status == true ? '<span class="badge bg-success">OK</span>' : '<span class="badge bg-danger">ERROR</span>'

                        let html = `
                        <tr>
                                <td>ID.BD#${respuesta.ids}</td>
                                <td>${monto}</td>
                                <td>${moneda}</td>
                                <td>${metodosPago[metodoPago] ?? 'PENDIENTE'}</b></td>
                                <td><small>${respuesta.data}</small></td>
                                <td>${result}</td>
                                <td>${element.usuario_nombre}</td>
                        </tr>
                        `;
                        document.getElementById('table-productos-enviados').innerHTML += html;
                    });


                    document.getElementById('table-productos-enviados').innerHTML += `
                    <tr>
                        <td></td>
                        <td></td>
                        <td></td>
                        <td>TOTALES:</td>
                        <td>${formatNumber(totalesBs)} Bs</td>
                        <td>${formatearMiles(totalesCop)} Cop</b></td>
                        <td>$ ${formatNumber(totalesUsd)}</td>
                    </tr>
                    `;

                } else {
                    document.getElementById('table-productos-enviados').innerHTML = '<tr><td colspa="5">No hay pedidos enviados aún.</td></tr>';
                }
            }

            // MOSTRAR PRODUCTOS SIN ENVIAR
            async function actualizarProductosSinEnviar() {
                document.getElementById('ul-productos-sin-enviar').innerHTML = '';
                document.getElementById('cantidad-no-enviada').innerHTML = '';

                items = await getAllFromIndexedDB('carritosVenta');
                items = items.filter(p => p.status === 'sin enviar');
                items.reverse();

                if (items.length > 0) {
                    document.getElementById('cantidad-no-enviada').innerHTML = `<span class="badge bg-danger">${items.length}</span>`;

                    items.forEach(element => {
                        const fecha = new Date(parseInt(element.id));
                        const fechaEspañol = fecha.toLocaleDateString('es-VE', {
                            weekday: 'long',
                            year: 'numeric',
                            month: 'long',
                            day: 'numeric',
                            hour: '2-digit',
                            minute: '2-digit',
                            hour12: true
                        });

                        const metodoPago = element.metodoPago;
                        let productosHTML = '';
                        let totalPesos = 0,
                            totalDolares = 0,
                            totalBolivares = 0;

                        Object.values(element.productos || {}).forEach(prod => {
                            productosHTML += `<span class="badge" style="background:rgba(163, 10, 18,0.12);color:var(--dash-mint);">${prod.name} (x${prod.qty})</span> `;
                            totalPesos += prod.pricePeso * prod.qty;
                            totalDolares += prod.price * prod.qty;
                            totalBolivares += prod.priceBolivar * prod.qty;
                        });

                        let tipoVenta = {
                            1: 'Venta',
                            2: 'Crédito',
                            3: 'Descuento'
                        }

                        let html = `
                <li class="list-none item-reservado mb-2">
                    <div class="item-reservado-header p-3">
                        <div class="avatar"><ion-icon name="briefcase-outline"></ion-icon></div>
                        <div>
                            <p class="m-0 p-0">${fechaEspañol}</p>
                            <small>Método de pago: <b class="text-success">${metodosPago[metodoPago] ?? 'PENDIENTE'}</b> - (${tipoVenta[element.despacho]})</small> 
                        </div>
                    </div>
                    <div class="item-reservado-body pl-4 pb-3 row">
                        <div class="d-flex justify-content-between flex-column col-lg-9">
                            <div>${productosHTML}</div>
                            <div class="d-flex mt-2 totales-pendiente">
                                <p>TOTALES:</p>
                                <p class="text-info">${formatearMiles(totalPesos)} P</p>
                                <p class="text-danger">${formatNumber(totalBolivares)} Bs</p>
                                <p class="text-success">$${formatNumber(totalDolares)}</p>
                            </div>
                        </div>
                        <div class="hide btn-list-item text-center d-flex pr-4 col-lg-3 text-end">
                            <button class="btn btn-success">Modificar</button>
                            <button class="btn btn-secondary">Cancelar envío</button>
                        </div>
                    </div>
                </li>
            `;
                        document.getElementById('ul-productos-sin-enviar').innerHTML += html;
                    });
                } else {
                    document.getElementById('ul-productos-sin-enviar').innerHTML = '<div class="p-4 text-center" style="color:var(--dash-text-muted);">No hay pedidos pendientes.</div>';
                }
            }
            // MOSTRAR PRODUCTOS SIN ENVIAR


            // Verificar la conexion
            function comprobarConexion(callback) {



                async function verificar() {
                    try {
                        // Intentar una solicitud ligera para comprobar conexión
                        await fetch("https://www.google.com/favicon.ico?_=" + Date.now(), {
                            method: "HEAD",
                            mode: "no-cors",
                            cache: "no-store"
                        });

                        // Hay conexión
                        // quitarAviso();
                        document.getElementById('alert-internet').classList.add('hide');
                        callback(true);
                    } catch (e) {
                        // No hay conexión
                        document.getElementById('alert-internet').classList.remove('hide');

                        callback(false);
                        setTimeout(verificar, 20000); // Reintentar en 20 segundos
                    }
                }

                verificar();
            }






            document.addEventListener('click', function(event) {
                if (event.target.closest('.btn-add-to-car') && !event.target.closest('.no-send')) {
                    let id_p = event.target.closest('.btn-add-to-car').getAttribute('data-add-id');

                    let dolarventa_p = event.target.closest('.btn-add-to-car').getAttribute('data-P_D')
                    let pesoventa_p = event.target.closest('.btn-add-to-car').getAttribute('data-P_P')
                    let bolivarventa_p = event.target.closest('.btn-add-to-car').getAttribute('data-P_B')
                    let mayor = event.target.closest('.btn-add-to-car').getAttribute('data-mayor')
                    let cantidad_por_mayor = event.target.closest('.btn-add-to-car').getAttribute('data-cantidad_por_mayor')
                    let cantidad_scan = $('#cantidad-scan').val()

                    $('#result-escaner').html('')
                    $('#search').val('')
                    $('.section-scanner').addClass('hide')


                    addtocarJS(id_p, dolarventa_p, pesoventa_p, bolivarventa_p, mayor, cantidad_por_mayor, cantidad_scan);

                    // ocultar footer del modal
                    const modal_footer = document.getElementById('modal-footer')
                    modal_footer.classList.add('hide')
                }
            });


            let barcode = "";
            let lastKeyTime = Date.now();

            document.addEventListener("keydown", function(event) {

                const currentTime = Date.now();

                // Si el tiempo entre dos teclas es mayor a 100ms, se considera que no es un escaneo
                if (currentTime - lastKeyTime > 100) {
                    barcode = ""; // Reiniciar el código de barras si el tiempo es mayor
                }

                // Si la tecla es "Enter", significa que se ha terminado de escanear
                if (event.key === "Enter") {
                    if (barcode.length > 0) {
                        if (modo == 1) {
                            alert('activa el modo escaner')
                        } else {
                            // buscarProducto(barcode.replace(/Shift/g, ""), 2);
                            buscarProducto(barcode.trim(), 2);
                        }
                    }
                    barcode = ""; // Reiniciar el código de barras
                } else {
                    // Si es cualquier otra tecla, añadirla al código de barras
                    barcode += event.key;
                }

                lastKeyTime = currentTime; // Actualizar el tiempo de la última tecla presionada



            });




            function confirm(id) {
                Swal.fire({
                    title: 'Esta seguro?',
                    html: 'Se eliminara la venta ¿desea continuar?',
                    icon: 'question',
                    confirmButtonText: 'Continuar',
                    cancelButtonText: 'Cancelar',
                    confirmButtonColor: '#32d7c0',
                    showCancelButton: true,
                }).then((result) => {
                    if (result.isConfirmed) {
                        eliminarVenta(id)
                    }
                })
            }


            function eliminarVenta(id) {
                $.ajax({
                        url: base_url + 'deleteVentaAjax.php',
                        type: 'POST',
                        dataType: 'html',
                        data: {
                            id: id
                        },
                    })
                    .done(function(resultado1) {
                        cargarUltimasOrdenes()
                    })
            }


            //todo

            function confirmarDescuento() {
                if (!carritoActivo || Object.keys(carritoActivo).length === 0) {
                    return false;
                }
                Swal.fire({
                    title: 'Esta seguro?',
                    html: 'Se descontaran productos del almacen ¿desea continuar?',
                    icon: 'question',
                    confirmButtonText: 'Continuar',
                    cancelButtonText: 'Cancelar',
                    confirmButtonColor: '#32d7c0',
                    showCancelButton: true,
                }).then((result) => {
                    if (result.isConfirmed) {
                        procesarPedido('0', 3);
                    }
                })
            }


            // Control de funciones desde el teclado
            let lastKey = null;
            let actionTimeout = null;

            // Lógica separada para ejecutar la acción según la tecla
            function ejecutarAccion(key) {
                const modal = document.querySelector('#modal-container');
                const modalDespacho = document.querySelector('#modalDespacho');
                const btnConfirmarDesp = document.getElementById('btnConfirmarDespacho');
                // obten el swal fire con clase swal-metodo-pago
                const swalFire = document.querySelector('.swal-metodo-pago');


                if (!modal.classList.contains('active') && !modalDespacho.classList.contains('show') && !swalFire) {
                    switch (key) {
                        case 'b':
                            document.getElementById('home-tab')?.click();

                            openModalButton.click();
                            document.getElementById("search").focus();
                            document.getElementById("search").value = "";
                            mostrarGridSiVacio();

                            break;
                        case 'v':
                            confirmarVenta();
                            break;
                        case 'c':
                            document.getElementById('calcularVuelto').click();
                            break;
                        case '+':
                            if ($('#result-escaner').find('.btn-add-to-car').length > 0) {
                                const cantidad = $('#cantidad-scan').val()
                                const cantidadActual = parseInt(cantidad) + 1
                                $('#cantidad-scan').val(cantidadActual)
                            }
                            break;
                        case '-':
                            if ($('#result-escaner').find('.btn-add-to-car').length > 0) {

                                const cantidad = $('#cantidad-scan').val()
                                const cantidadActual = parseInt(cantidad) - 1
                                if (cantidadActual > 0) {
                                    $('#cantidad-scan').val(cantidadActual)
                                }
                            }
                            break;



                    }
                } else if (key === 'escape') {
                    closeModalButton.click();
                    document.getElementById("section-scanner").classList.add('hide');
                }

                // No seguir si algun input esta focus
                const focusedElement = document.activeElement;
                if (focusedElement.tagName === 'INPUT' || focusedElement.tagName === 'SELECT') {
                    return;
                }

                if (modalDespacho.classList.contains('show')) {
                    const select = document.getElementById('metodoPago');
                    const btnVender = document.getElementById('btnVender');

                    const opciones = {
                        '1': 'option1',
                        '2': 'option7',
                        '3': 'option6',
                        '4': 'option4',
                        '5': 'option2',
                        '6': 'option3',
                        '7': 'option5',
                        '8': 'option8',
                    };

                    if (opciones[key]) {
                        select.value = opciones[key];
                        select.dispatchEvent(new Event('change'));
                        // En fraccionado el listener del select ya enfoca el primer monto
                        if (opciones[key] !== 'option8') {
                            document.getElementById('cedulaClienteModal').focus()
                        }
                    }

                    if (key == 'enter') {
                        btnConfirmarDespacho.click();
                        // Enbiar la venta por el enter
                    }
                }
            }

            document.addEventListener('keyup', function(event) {
                const key = event.key.toLowerCase();

                const allowedKeys = ['+', '-', 'b', 'v', 'c', 'escape', 'enter', '1', '2', '3', '4', '5', '6', '7', '8'];



                if (!allowedKeys.includes(key)) return; // Ignorar teclas no relevantes

                if (key === lastKey) {
                    // Reinicia el timeout si es la misma tecla
                    clearTimeout(actionTimeout);
                    actionTimeout = setTimeout(() => {
                        ejecutarAccion(key);
                        lastKey = null;
                    }, 100);
                } else {
                    // Tecla distinta: cancelar cualquier acción pendiente
                    clearTimeout(actionTimeout);
                    lastKey = key;
                    actionTimeout = setTimeout(() => {
                        ejecutarAccion(key);
                        lastKey = null;
                    }, 100);
                }
            });
            // Control de funciones desde el teclado



            function agregarNombreSucursal(sucursal_n) {


                const div = document.getElementById('sucursal_nombre');
                const element = (nv == 1 ? 'a' : 'span');

                const a = document.createElement(element);
                a.href = (nv == 1 ? 'seleccion_sucursal.php' : '');
                a.textContent = sucursal_n;

                div.appendChild(a);
            }

            const nv = <?php echo json_encode($_SESSION["nivel"]) ?>

            agregarNombreSucursal(sucursal_n)


            setInterval(() => {
                fetch("mantener_sesion.php");
            }, 5 * 60 * 1000); // cada 5 minutos
        </script>
</body>

</html>