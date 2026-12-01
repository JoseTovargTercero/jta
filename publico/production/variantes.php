<?php
/**
 * Pantalla de variantes de un producto (talla/color) con stock por sucursal.
 *
 * - Requiere `catalogo.ver` para entrar.
 * - El listado se renderiza en servidor; los modales de alta/edición, stock y
 *   baja hablan con db/variantes_api.php, que aplica permisos, CSRF y auditoría.
 * - `?producto=ID` elige el producto. Sin producto se muestra el selector.
 */

require_once('includes/requires.php');
require_once('../../configurar/auth.php');
require_once('../../configurar/csrf.php');
require_once('../../configurar/auditoria.php');
require_once('../../configurar/variantes_repo.php');
require_once('../../configurar/stock_kardex.php');

$bss_id     = (int) $_SESSION['bss_id'];
$usuario_id = (int) $_SESSION['id'];

auth_exigir($conexion, $bss_id, $usuario_id, 'catalogo', 'ver', false);

$puede_crear    = auth_puede($conexion, $bss_id, $usuario_id, 'catalogo', 'crear');
$puede_editar   = auth_puede($conexion, $bss_id, $usuario_id, 'catalogo', 'editar');
$puede_eliminar = auth_puede($conexion, $bss_id, $usuario_id, 'catalogo', 'eliminar');
$puede_stock    = auth_puede($conexion, $bss_id, $usuario_id, 'stock', 'editar');

$topnav = topnav();

// Escapado único para todo lo que se imprime.
$e = static fn(mixed $valor): string => htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');

// Números con hasta 4 decimales y sin ceros sobrantes.
$nf = static function (?float $numero): string {
    if ($numero === null) {
        return '—';
    }
    $texto = number_format($numero, 4, ',', '.');
    $texto = rtrim($texto, '0');
    $texto = rtrim($texto, ',');

    return $texto === '' ? '0' : $texto;
};

/* --------------------------------------------------------------------------
 * Selector de productos (máximo 500 del negocio).
 * ------------------------------------------------------------------------ */
$productos = [];
$stmtProductos = $conexion->prepare(
    'SELECT `id`, `nombre`, `codigo`, `codigo_barras`
       FROM `productos`
      WHERE `bss_id` = ?
      ORDER BY `nombre` ASC, `id` ASC
      LIMIT 500'
);
if ($stmtProductos) {
    $stmtProductos->bind_param('i', $bss_id);
    $stmtProductos->execute();
    $resProductos = $stmtProductos->get_result();
    if ($resProductos) {
        while ($filaProducto = $resProductos->fetch_assoc()) {
            $productos[] = $filaProducto;
        }
    }
    $stmtProductos->close();
}

$producto_id = isset($_GET['producto']) && is_scalar($_GET['producto'])
    ? (int) $_GET['producto']
    : 0;
$producto = null;
$aviso = '';

if ($producto_id > 0) {
    $stmtElegido = $conexion->prepare(
        'SELECT `id`, `nombre`, `codigo`, `codigo_barras`
           FROM `productos`
          WHERE `id` = ? AND `bss_id` = ?
          LIMIT 1'
    );
    if ($stmtElegido) {
        $stmtElegido->bind_param('ii', $producto_id, $bss_id);
        $stmtElegido->execute();
        $resElegido = $stmtElegido->get_result();
        $producto = $resElegido ? $resElegido->fetch_assoc() : null;
        $stmtElegido->close();
    }

    if ($producto === null) {
        $aviso = 'El producto solicitado no existe o no pertenece a este negocio.';
        $producto_id = 0;
    }
}

/* --------------------------------------------------------------------------
 * Datos del producto elegido.
 * ------------------------------------------------------------------------ */
$variantes = [];
$sucursales = [];

if ($producto !== null) {
    $variantes = variantes_listar($conexion, $bss_id, $producto_id, false);

    $stmtSucursales = $conexion->prepare(
        'SELECT `id`, `nombre`, `principal`
           FROM `sucursales`
          WHERE `bss_id` = ?
          ORDER BY `principal` DESC, `nombre` ASC, `id` ASC'
    );
    if ($stmtSucursales) {
        $stmtSucursales->bind_param('i', $bss_id);
        $stmtSucursales->execute();
        $resSucursales = $stmtSucursales->get_result();
        if ($resSucursales) {
            while ($filaSucursal = $resSucursales->fetch_assoc()) {
                $sucursales[] = [
                    'id' => (int) $filaSucursal['id'],
                    'nombre' => (string) $filaSucursal['nombre'],
                    'principal' => (int) $filaSucursal['principal'],
                ];
            }
        }
        $stmtSucursales->close();
    }
}

$banderasJson = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
    | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;
$jsonVariantes = json_encode($variantes, $banderasJson);
$jsonSucursales = json_encode($sucursales, $banderasJson);

$nombreProducto = $producto !== null
    ? trim((string) ($producto['nombre'] ?? ''))
    : '';
if ($nombreProducto === '') {
    $nombreProducto = 'Producto #' . $producto_id;
}
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <title>Variantes — JTA</title>
    <?php require_once('includes/headers.php'); ?>
    <style>
        .variantes-page {
            padding: 24px;
            max-width: 1400px;
        }

        .variantes-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }

        .variantes-header h2 {
            font-size: 1.35rem;
            font-weight: 600;
            color: var(--dash-text);
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 0;
        }

        .variantes-header h2 i {
            color: var(--dash-mint);
        }

        .variantes-header p {
            margin: 6px 0 0;
            font-size: 0.82rem;
            color: var(--dash-text-muted);
            max-width: 680px;
        }

        .variantes-card {
            background: var(--dash-card);
            border: 1px solid var(--dash-border);
            border-radius: 14px;
            padding: 20px 22px;
            margin-bottom: 20px;
        }

        .variantes-card-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 16px;
        }

        .variantes-card-head h3 {
            font-size: 0.95rem;
            font-weight: 600;
            color: var(--dash-text);
            margin: 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .variantes-card-head h3 i {
            color: var(--dash-mint);
        }

        .variantes-conteo {
            font-size: 0.72rem;
            font-weight: 600;
            color: var(--dash-mint);
            background: rgba(163, 10, 18, 0.08);
            border-radius: 99px;
            padding: 3px 10px;
        }

        .variantes-selector {
            display: flex;
            align-items: flex-end;
            gap: 12px;
            flex-wrap: wrap;
        }

        .variantes-selector .variantes-field {
            flex: 1 1 320px;
            margin-bottom: 0;
        }

        .variantes-tabla-wrap {
            overflow-x: auto;
        }

        .variantes-tabla {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.83rem;
        }

        .variantes-tabla th {
            text-align: left;
            padding: 0 10px 10px;
            color: var(--dash-text-muted);
            font-size: 0.7rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            border-bottom: 1px solid var(--dash-border);
            white-space: nowrap;
        }

        .variantes-tabla td {
            padding: 12px 10px;
            border-bottom: 1px solid var(--dash-border);
            color: var(--dash-text);
            vertical-align: top;
        }

        .variantes-tabla tr:last-child td {
            border-bottom: none;
        }

        .variantes-fuerte {
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        .variantes-muted {
            color: var(--dash-text-muted);
            font-size: 0.76rem;
        }

        .variantes-stock-total {
            font-weight: 600;
            white-space: nowrap;
        }

        .variantes-desglose {
            list-style: none;
            margin: 6px 0 0;
            padding: 0;
            font-size: 0.73rem;
            color: var(--dash-text-muted);
            display: grid;
            gap: 2px;
            min-width: 150px;
        }

        .variantes-desglose li {
            display: flex;
            justify-content: space-between;
            gap: 12px;
        }

        .variantes-desglose-nombre {
            overflow-wrap: anywhere;
        }

        .variantes-cero {
            color: var(--dash-danger, #B3261E);
            font-weight: 600;
        }

        .variantes-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 10px;
            border-radius: 99px;
            font-size: 0.7rem;
            font-weight: 600;
            white-space: nowrap;
        }

        .variantes-badge.activo {
            background: rgba(34, 150, 90, 0.12);
            color: #1c7c4c;
        }

        .variantes-badge.inactivo {
            background: rgba(179, 38, 30, 0.1);
            color: var(--dash-danger, #B3261E);
        }

        .variantes-acciones {
            display: flex;
            gap: 6px;
            flex-wrap: wrap;
        }

        .variantes-acciones .btn {
            white-space: nowrap;
        }

        .variantes-empty {
            text-align: center;
            padding: 34px 16px;
            color: var(--dash-text-muted);
            font-size: 0.84rem;
        }

        .variantes-empty i {
            display: block;
            font-size: 1.8rem;
            opacity: 0.45;
            margin-bottom: 8px;
        }

        .variantes-hint {
            margin: 14px 0 0;
            font-size: 0.75rem;
            color: var(--dash-text-muted);
            display: flex;
            align-items: flex-start;
            gap: 6px;
        }

        .variantes-hint i {
            color: var(--dash-mint);
            margin-top: 1px;
        }

        .variantes-aviso {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            padding: 12px 16px;
            border-radius: 10px;
            font-size: 0.83rem;
            font-weight: 500;
            margin-bottom: 18px;
            border: 1px solid rgba(179, 38, 30, 0.3);
            background: rgba(179, 38, 30, 0.08);
            color: var(--dash-danger, #B3261E);
            overflow-wrap: anywhere;
        }

        .variantes-alerta {
            display: none;
            align-items: flex-start;
            gap: 8px;
            padding: 12px 16px;
            border-radius: 10px;
            font-size: 0.83rem;
            font-weight: 500;
            margin-bottom: 18px;
            border: 1px solid transparent;
            overflow-wrap: anywhere;
        }

        .variantes-alerta-exito {
            background: rgba(34, 150, 90, 0.1);
            border-color: rgba(34, 150, 90, 0.3);
            color: #1c7c4c;
        }

        .variantes-alerta-error {
            background: rgba(179, 38, 30, 0.08);
            border-color: rgba(179, 38, 30, 0.3);
            color: var(--dash-danger, #B3261E);
        }

        /* Modales */
        .variantes-modal-overlay {
            position: fixed;
            inset: 0;
            background: rgba(20, 14, 10, 0.55);
            display: none;
            align-items: flex-start;
            justify-content: center;
            padding: 24px 16px;
            z-index: 1080;
            overflow-y: auto;
        }

        .variantes-modal-overlay.abierto {
            display: flex;
        }

        .variantes-modal {
            width: 100%;
            max-width: 660px;
            margin: auto;
            background: var(--dash-card);
            border: 1px solid var(--dash-border);
            border-radius: 14px;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.3);
            color: var(--dash-text);
        }

        .variantes-modal-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            padding: 20px 24px;
            border-bottom: 1px solid var(--dash-border);
        }

        .variantes-modal-head h3 {
            font-size: 1.05rem;
            font-weight: 600;
            margin: 0;
            color: var(--dash-text);
        }

        .variantes-modal-head p {
            margin: 4px 0 0;
            font-size: 0.76rem;
            color: var(--dash-text-muted);
        }

        .variantes-cerrar {
            border: none;
            background: transparent;
            color: var(--dash-text-muted);
            font-size: 1.5rem;
            line-height: 1;
            cursor: pointer;
            padding: 0 4px;
        }

        .variantes-cerrar:hover {
            color: var(--dash-mint);
        }

        .variantes-modal-body {
            padding: 22px 24px;
        }

        .variantes-modal-foot {
            display: flex;
            justify-content: flex-end;
            gap: 8px;
            padding: 16px 24px;
            border-top: 1px solid var(--dash-border);
        }

        .variantes-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0 16px;
        }

        .variantes-field {
            display: flex;
            flex-direction: column;
            gap: 6px;
            margin-bottom: 16px;
        }

        .variantes-field > label {
            font-size: 0.72rem;
            font-weight: 600;
            color: var(--dash-text-muted);
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .variantes-input {
            width: 100%;
            background: var(--dash-bg);
            border: 1px solid var(--dash-border);
            color: var(--dash-text);
            border-radius: 8px;
            padding: 10px 13px;
            font-size: 0.88rem;
            font-family: inherit;
        }

        .variantes-input:focus {
            outline: none;
            border-color: var(--dash-mint);
            box-shadow: 0 0 0 3px rgba(163, 10, 18, 0.12);
        }

        .variantes-switch-row {
            display: flex;
            align-items: center;
            min-height: 40px;
        }

        .variantes-switch {
            position: relative;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
            user-select: none;
            font-size: 0.84rem;
            font-weight: 500;
            color: var(--dash-text);
            text-transform: none;
            letter-spacing: 0;
        }

        .variantes-switch input {
            position: absolute;
            opacity: 0;
            width: 0;
            height: 0;
        }

        .variantes-switch-track {
            position: relative;
            width: 42px;
            height: 24px;
            border-radius: 999px;
            background: var(--dash-border);
            transition: background 0.2s ease;
            flex-shrink: 0;
        }

        .variantes-switch-track::after {
            content: '';
            position: absolute;
            top: 3px;
            left: 3px;
            width: 18px;
            height: 18px;
            border-radius: 50%;
            background: #fff;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.25);
            transition: transform 0.2s ease;
        }

        .variantes-switch input:checked + .variantes-switch-track {
            background: var(--dash-mint);
        }

        .variantes-switch input:checked + .variantes-switch-track::after {
            transform: translateX(18px);
        }

        .variantes-stock-lista {
            display: grid;
            gap: 10px;
        }

        .variantes-stock-row {
            display: grid;
            grid-template-columns: minmax(140px, 1fr) 130px auto;
            align-items: center;
            gap: 10px;
            padding: 10px 12px;
            border: 1px solid var(--dash-border);
            border-radius: 10px;
            background: var(--dash-bg);
        }

        .variantes-stock-info {
            display: flex;
            flex-direction: column;
            gap: 2px;
            overflow-wrap: anywhere;
        }

        .variantes-stock-nombre {
            font-size: 0.85rem;
            font-weight: 600;
            color: var(--dash-text);
        }

        .variantes-stock-row .variantes-input {
            padding: 8px 10px;
            text-align: right;
        }

        body.variantes-modal-abierto {
            overflow: hidden;
        }

        @media (max-width: 720px) {
            .variantes-page {
                padding: 16px;
            }

            .variantes-grid {
                grid-template-columns: 1fr;
            }

            .variantes-stock-row {
                grid-template-columns: 1fr;
            }

            .variantes-card {
                padding: 16px;
            }
        }
    </style>
</head>

<body class="nav-md">
    <div class="container body">
        <div class="main_container">
            <?php echo $menu ?>
            <?php echo $topnav ?>

            <div class="right_col" role="main">
                <div class="variantes-page">
                    <div class="variantes-header">
                        <div>
                            <h2><i class="bi bi-collection"></i> Variantes</h2>
                            <p>Tallas, colores, código de barras, precio diferencial y stock por sucursal de cada producto.</p>
                        </div>
                        <?php if ($producto !== null): ?>
                            <a href="productos.php" class="btn btn-outline-secondary btn-sm">
                                <i class="bi bi-arrow-left"></i> Volver a productos
                            </a>
                        <?php endif; ?>
                    </div>

                    <div id="variantesMensaje" class="variantes-alerta" role="status" aria-live="polite"></div>

                    <?php if ($aviso !== ''): ?>
                        <div class="variantes-aviso" role="alert">
                            <i class="bi bi-exclamation-triangle"></i>
                            <span><?php echo $e($aviso); ?></span>
                        </div>
                    <?php endif; ?>

                    <?php if ($producto === null): ?>
                        <div class="variantes-card">
                            <div class="variantes-card-head">
                                <h3><i class="bi bi-search"></i> Elige un producto</h3>
                                <span class="variantes-muted"><?php echo count($productos); ?> producto(s) disponible(s)</span>
                            </div>

                            <?php if ($productos === []): ?>
                                <div class="variantes-empty">
                                    <i class="bi bi-box-seam"></i>
                                    No hay productos registrados en este negocio.
                                    <?php if ($puede_crear): ?>
                                        <div style="margin-top:12px;">
                                            <a href="nuevoProducto.php" class="btn btn-success btn-sm">
                                                <i class="bi bi-plus-lg"></i> Crear producto
                                            </a>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <form method="get" action="variantes.php" class="variantes-selector">
                                    <div class="variantes-field">
                                        <label for="productoSelect">Producto</label>
                                        <select name="producto" id="productoSelect" class="variantes-input" required>
                                            <option value="">Selecciona un producto…</option>
                                            <?php foreach ($productos as $filaProducto): ?>
                                                <?php
                                                $nombreFila = trim((string) ($filaProducto['nombre'] ?? ''));
                                                if ($nombreFila === '') {
                                                    $nombreFila = 'Producto #' . (int) $filaProducto['id'];
                                                }
                                                $codigoFila = trim((string) ($filaProducto['codigo'] ?? ''));
                                                ?>
                                                <option value="<?php echo (int) $filaProducto['id']; ?>">
                                                    <?php echo $e($nombreFila); ?><?php if ($codigoFila !== ''): ?> — <?php echo $e($codigoFila); ?><?php endif; ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <button type="submit" class="btn btn-success">
                                        <i class="bi bi-search"></i> Ver variantes
                                    </button>
                                </form>
                                <p class="variantes-hint">
                                    <i class="bi bi-info-circle"></i>
                                    Selecciona un producto para gestionar sus tallas, colores y el stock de cada sucursal.
                                </p>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="variantes-card">
                            <div class="variantes-card-head">
                                <div>
                                    <h3><i class="bi bi-box-seam"></i> <?php echo $e($nombreProducto); ?></h3>
                                    <p class="variantes-muted" style="margin:4px 0 0;">
                                        <?php if (trim((string) ($producto['codigo'] ?? '')) !== ''): ?>
                                            Código: <?php echo $e($producto['codigo']); ?>
                                        <?php endif; ?>
                                        <?php if (trim((string) ($producto['codigo_barras'] ?? '')) !== ''): ?>
                                            · Código de barras: <?php echo $e($producto['codigo_barras']); ?>
                                        <?php endif; ?>
                                        · <?php echo count($variantes); ?> variante(s)
                                    </p>
                                </div>
                                <?php if ($puede_crear): ?>
                                    <button type="button" class="btn btn-success" onclick="abrirVariante(0)">
                                        <i class="bi bi-plus-lg"></i> Nueva variante
                                    </button>
                                <?php endif; ?>
                            </div>

                            <div class="variantes-tabla-wrap">
                                <table class="variantes-tabla">
                                    <thead>
                                        <tr>
                                            <th>Talla</th>
                                            <th>Color</th>
                                            <th>Código de barras</th>
                                            <th>Precio ajuste</th>
                                            <th>Stock mínimo</th>
                                            <th>Stock por sucursal</th>
                                            <th>Estado</th>
                                            <th>Acciones</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if ($variantes === []): ?>
                                            <tr>
                                                <td colspan="8" class="variantes-empty">
                                                    <i class="bi bi-collection"></i>
                                                    Este producto aún no tiene variantes.
                                                    <?php if ($puede_crear): ?>
                                                        Crea la primera con “Nueva variante”.
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($variantes as $variante): ?>
                                                <?php
                                                $variacionId = (int) $variante['id'];
                                                $activa = (int) $variante['activo'] === 1;
                                                $precioAjuste = (float) $variante['precio_ajuste'];
                                                $precioTexto = ($precioAjuste > 0 ? '+' : '')
                                                    . number_format($precioAjuste, 2, ',', '.');
                                                $acciones = '';

                                                if ($puede_editar) {
                                                    $acciones .= '<button type="button" class="btn btn-outline-secondary btn-sm" onclick="abrirVariante(' . $variacionId . ')"><i class="bi bi-pencil"></i> Editar</button>';
                                                }
                                                if ($puede_stock) {
                                                    $acciones .= '<button type="button" class="btn btn-outline-secondary btn-sm" onclick="abrirStock(' . $variacionId . ')"><i class="bi bi-boxes"></i> Stock</button>';
                                                }
                                                if ($puede_eliminar) {
                                                    $acciones .= '<button type="button" class="btn btn-outline-danger btn-sm" onclick="eliminarVariante(' . $variacionId . ')"><i class="bi bi-trash"></i> Eliminar</button>';
                                                }
                                                if ($acciones === '') {
                                                    $acciones = '<span class="variantes-muted">Solo lectura</span>';
                                                }
                                                ?>
                                                <tr>
                                                    <td class="variantes-fuerte">
                                                        <?php echo $variante['talla'] !== null ? $e($variante['talla']) : '<span class="variantes-muted">—</span>'; ?>
                                                    </td>
                                                    <td>
                                                        <?php echo $variante['color'] !== null ? $e($variante['color']) : '<span class="variantes-muted">—</span>'; ?>
                                                    </td>
                                                    <td>
                                                        <?php echo $variante['codigo_barras'] !== null ? $e($variante['codigo_barras']) : '<span class="variantes-muted">Sin código</span>'; ?>
                                                    </td>
                                                    <td class="variantes-fuerte"><?php echo $e($precioTexto); ?></td>
                                                    <td>
                                                        <?php echo $variante['stock_minimo'] === null
                                                            ? '<span class="variantes-muted">—</span>'
                                                            : $e($nf((float) $variante['stock_minimo'])); ?>
                                                    </td>
                                                    <td>
                                                        <div class="variantes-stock-total"><?php echo $e($nf((float) $variante['stock_total'])); ?></div>
                                                        <?php if (!empty($variante['stock_sucursales'])): ?>
                                                            <ul class="variantes-desglose">
                                                                <?php foreach ($variante['stock_sucursales'] as $stockSucursal): ?>
                                                                    <li>
                                                                        <span class="variantes-desglose-nombre"><?php echo $e($stockSucursal['nombre']); ?></span>
                                                                        <span class="<?php echo ((float) $stockSucursal['stock']) <= 0 ? 'variantes-cero' : ''; ?>">
                                                                            <?php echo $e($nf((float) $stockSucursal['stock'])); ?>
                                                                        </span>
                                                                    </li>
                                                                <?php endforeach; ?>
                                                            </ul>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <span class="variantes-badge <?php echo $activa ? 'activo' : 'inactivo'; ?>">
                                                            <?php echo $activa ? 'Activa' : 'Inactiva'; ?>
                                                        </span>
                                                    </td>
                                                    <td><div class="variantes-acciones"><?php echo $acciones; ?></div></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>

                            <p class="variantes-hint">
                                <i class="bi bi-info-circle"></i>
                                El precio de ajuste se suma al precio del producto: negativo descuenta y positivo recarga.
                                Al eliminar una variante con stock o movimientos se conserva como inactiva para no romper el kardex.
                            </p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="variantes-modal-overlay" id="modalVariante" aria-hidden="true">
        <div class="variantes-modal" role="dialog" aria-modal="true" aria-labelledby="modalVarianteTitulo">
            <div class="variantes-modal-head">
                <div>
                    <h3 id="modalVarianteTitulo">Nueva variante</h3>
                    <p id="modalVarianteSub">Indica al menos una talla o un color.</p>
                </div>
                <button type="button" class="variantes-cerrar" onclick="cerrarVariante()" aria-label="Cerrar">&times;</button>
            </div>

            <form id="formVariante" autocomplete="off">
                <div class="variantes-modal-body">
                    <input type="hidden" id="varianteId" value="0">
                    <input type="hidden" id="varianteProducto" value="<?php echo (int) $producto_id; ?>">

                    <div class="variantes-grid">
                        <div class="variantes-field">
                            <label for="varianteTalla">Talla</label>
                            <input type="text" id="varianteTalla" class="variantes-input" maxlength="50" placeholder="Ej: M">
                        </div>
                        <div class="variantes-field">
                            <label for="varianteColor">Color</label>
                            <input type="text" id="varianteColor" class="variantes-input" maxlength="50" placeholder="Ej: Rojo">
                        </div>
                    </div>

                    <div class="variantes-field">
                        <label for="varianteCodigo">Código de barras</label>
                        <input type="text" id="varianteCodigo" class="variantes-input" maxlength="255" placeholder="Opcional; único en el negocio">
                        <span id="varianteCodigoHint" class="variantes-muted">Vacío: la variante se guarda sin código.</span>
                    </div>

                    <div class="variantes-grid">
                        <div class="variantes-field">
                            <label for="variantePrecio">Precio de ajuste</label>
                            <input type="number" step="0.01" id="variantePrecio" class="variantes-input" value="0" placeholder="0.00">
                            <span class="variantes-muted">Negativo descuenta; positivo recarga.</span>
                        </div>
                        <div class="variantes-field">
                            <label for="varianteMinimo">Stock mínimo</label>
                            <input type="number" step="0.01" min="0" id="varianteMinimo" class="variantes-input" placeholder="Opcional">
                            <span class="variantes-muted">Umbral de alerta por variante.</span>
                        </div>
                    </div>

                    <div class="variantes-field">
                        <label for="varianteFoto">Foto (URL)</label>
                        <input type="text" id="varianteFoto" class="variantes-input" maxlength="255" placeholder="Opcional">
                    </div>

                    <div class="variantes-field">
                        <label for="varianteActivo">Estado</label>
                        <div class="variantes-switch-row">
                            <label class="variantes-switch" for="varianteActivo">
                                <input type="checkbox" id="varianteActivo" checked>
                                <span class="variantes-switch-track"></span>
                                <span id="varianteActivoTexto">Activa</span>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="variantes-modal-foot">
                    <button type="button" class="btn btn-outline-secondary" onclick="cerrarVariante()">Cancelar</button>
                    <button type="submit" class="btn btn-success" id="btnGuardarVariante">
                        <i class="bi bi-check2"></i> Guardar variante
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="variantes-modal-overlay" id="modalStock" aria-hidden="true">
        <div class="variantes-modal" role="dialog" aria-modal="true" aria-labelledby="modalStockTitulo">
            <div class="variantes-modal-head">
                <div>
                    <h3 id="modalStockTitulo">Stock por sucursal</h3>
                    <p>Ajusta el saldo real de la variante en cada sucursal. Queda registrado en el kardex.</p>
                </div>
                <button type="button" class="variantes-cerrar" onclick="cerrarStock()" aria-label="Cerrar">&times;</button>
            </div>

            <div class="variantes-modal-body">
                <input type="hidden" id="stockVariacionId" value="0">
                <div class="variantes-stock-lista" id="stockSucursales">
                    <p class="variantes-muted">Elige una variante para ver su stock.</p>
                </div>
            </div>

            <div class="variantes-modal-foot">
                <button type="button" class="btn btn-outline-secondary" onclick="cerrarStock()">Cerrar</button>
            </div>
        </div>
    </div>

    <script>
        var API_VARIANTES = 'db/variantes_api.php';
        var CSRF_TOKEN = <?php echo json_encode(csrf_token()); ?>;
        var PRODUCTO_ID = <?php echo (int) $producto_id; ?>;
        var VARIANTES = <?php echo $jsonVariantes === false ? '[]' : $jsonVariantes; ?>;
        var SUCURSALES = <?php echo $jsonSucursales === false ? '[]' : $jsonSucursales; ?>;
        var PUEDE_CREAR = <?php echo $puede_crear ? 'true' : 'false'; ?>;
        var PUEDE_EDITAR = <?php echo $puede_editar ? 'true' : 'false'; ?>;
        var STOCK_ID = 0;

        function escaparHtml(texto) {
            return String(texto == null ? '' : texto).replace(/[&<>"']/g, function(c) {
                return {
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#39;'
                } [c];
            });
        }

        function mostrarMensaje(tipo, texto) {
            var caja = document.getElementById('variantesMensaje');
            if (!caja) return;
            caja.className = 'variantes-alerta ' + (tipo === 'exito' ? 'variantes-alerta-exito' : 'variantes-alerta-error');
            caja.textContent = String(texto == null ? '' : texto);
            caja.style.display = 'flex';
        }

        function interpretarRespuesta(res) {
            return res.text().then(function(texto) {
                var data = null;
                try {
                    data = JSON.parse(texto);
                } catch (e) {
                    data = null;
                }
                if (!res.ok || !data || data.ok !== true) {
                    var msg = (data && data.msg) ? data.msg : 'No se pudo completar la operación (HTTP ' + res.status + ').';
                    throw new Error(msg);
                }
                return data;
            });
        }

        // Único punto de comunicación con el endpoint.
        function pedir(action, datos) {
            var fd = new FormData();
            fd.append('action', action);
            fd.append('csrf_token', CSRF_TOKEN);

            if (datos && typeof datos === 'object') {
                Object.keys(datos).forEach(function(clave) {
                    var valor = datos[clave];
                    if (valor !== undefined && valor !== null) {
                        fd.append(clave, valor);
                    }
                });
            }

            return fetch(API_VARIANTES, {
                method: 'POST',
                body: fd,
                credentials: 'same-origin',
                headers: {
                    'X-CSRF-Token': CSRF_TOKEN
                }
            }).then(interpretarRespuesta).catch(function(err) {
                mostrarMensaje('error', (err && err.message) ? err.message : 'No se pudo conectar con el servidor.');
                throw err;
            });
        }

        function pedirGet(parametros) {
            var qs = new URLSearchParams(parametros).toString();
            return fetch(API_VARIANTES + '?' + qs, {
                method: 'GET',
                credentials: 'same-origin'
            }).then(interpretarRespuesta).catch(function(err) {
                mostrarMensaje('error', (err && err.message) ? err.message : 'No se pudo conectar con el servidor.');
                throw err;
            });
        }

        function buscarVariante(id) {
            for (var i = 0; i < VARIANTES.length; i++) {
                if (parseInt(VARIANTES[i].id, 10) === parseInt(id, 10)) return VARIANTES[i];
            }
            return null;
        }

        function etiquetaVariante(v) {
            var partes = [];
            if (v.talla) partes.push('Talla ' + v.talla);
            if (v.color) partes.push('Color ' + v.color);
            var base = partes.length ? partes.join(' / ') : 'Variante #' + v.id;
            return v.codigo_barras ? base + ' · ' + v.codigo_barras : base;
        }

        function formatearNumero(valor) {
            var numero = Number(valor);
            if (!isFinite(numero)) return '0';
            return numero.toLocaleString('es-VE', { maximumFractionDigits: 4 });
        }

        function abrirModal(id) {
            var overlay = document.getElementById(id);
            if (!overlay) return;
            overlay.classList.add('abierto');
            overlay.setAttribute('aria-hidden', 'false');
            document.body.classList.add('variantes-modal-abierto');
        }

        function cerrarModal(id) {
            var overlay = document.getElementById(id);
            if (!overlay || !overlay.classList.contains('abierto')) return;
            overlay.classList.remove('abierto');
            overlay.setAttribute('aria-hidden', 'true');
            if (!document.querySelector('.variantes-modal-overlay.abierto')) {
                document.body.classList.remove('variantes-modal-abierto');
            }
        }

        function actualizarTextoActivo() {
            var activo = document.getElementById('varianteActivo').checked;
            document.getElementById('varianteActivoTexto').textContent = activo ? 'Activa' : 'Inactiva';
        }

        function abrirVariante(id) {
            id = parseInt(id, 10) || 0;
            if (id > 0 && !PUEDE_EDITAR) return;
            if (id === 0 && !PUEDE_CREAR) return;

            var variante = id > 0 ? buscarVariante(id) : null;
            if (id > 0 && !variante) {
                mostrarMensaje('error', 'No se encontró la variante seleccionada.');
                return;
            }

            document.getElementById('formVariante').reset();
            document.getElementById('varianteId').value = variante ? String(variante.id) : '0';
            document.getElementById('varianteProducto').value = String(PRODUCTO_ID);
            document.getElementById('varianteTalla').value = variante && variante.talla ? variante.talla : '';
            document.getElementById('varianteColor').value = variante && variante.color ? variante.color : '';
            document.getElementById('varianteCodigo').value = variante && variante.codigo_barras ? variante.codigo_barras : '';
            document.getElementById('variantePrecio').value = variante ? String(Number(variante.precio_ajuste) || 0) : '0';
            document.getElementById('varianteMinimo').value = variante && variante.stock_minimo !== null && variante.stock_minimo !== undefined
                ? String(Number(variante.stock_minimo))
                : '';
            document.getElementById('varianteFoto').value = variante && variante.foto_url ? variante.foto_url : '';
            document.getElementById('varianteActivo').checked = variante ? parseInt(variante.activo, 10) === 1 : true;
            actualizarTextoActivo();

            var hint = document.getElementById('varianteCodigoHint');
            hint.className = 'variantes-muted';
            hint.style.color = '';
            hint.textContent = 'Vacío: la variante se guarda sin código.';

            document.getElementById('modalVarianteTitulo').textContent = variante ? 'Editar variante' : 'Nueva variante';
            document.getElementById('modalVarianteSub').textContent = variante
                ? 'Actualiza los datos de la variante.'
                : 'Indica al menos una talla o un color.';
            document.getElementById('btnGuardarVariante').disabled = false;

            abrirModal('modalVariante');
            setTimeout(function() {
                document.getElementById('varianteTalla').focus();
            }, 50);
        }

        function cerrarVariante() {
            cerrarModal('modalVariante');
            document.getElementById('btnGuardarVariante').disabled = false;
        }

        function abrirStock(id) {
            id = parseInt(id, 10) || 0;
            var variante = buscarVariante(id);
            if (!variante) {
                mostrarMensaje('error', 'No se encontró la variante seleccionada.');
                return;
            }

            STOCK_ID = id;
            document.getElementById('stockVariacionId').value = String(id);
            document.getElementById('modalStockTitulo').textContent = 'Stock · ' + etiquetaVariante(variante);

            var mapa = {};
            (variante.stock_sucursales || []).forEach(function(fila) {
                mapa[parseInt(fila.sucursal_id, 10)] = fila;
            });

            var cont = document.getElementById('stockSucursales');
            if (!SUCURSALES.length) {
                cont.innerHTML = '<p class="variantes-muted">Este negocio no tiene sucursales registradas.</p>';
            } else {
                cont.innerHTML = SUCURSALES.map(function(sucursal) {
                    var sucursalId = parseInt(sucursal.id, 10);
                    var dato = mapa[sucursalId] || { stock: 0, stock_minimo: null };
                    var actual = Number(dato.stock);
                    if (!isFinite(actual)) actual = 0;
                    var minimo = dato.stock_minimo !== null && dato.stock_minimo !== undefined
                        ? '<span class="variantes-muted">Mínimo: ' + escaparHtml(formatearNumero(dato.stock_minimo)) + '</span>'
                        : '<span class="variantes-muted">Sin mínimo</span>';

                    return '<div class="variantes-stock-row">' +
                        '<div class="variantes-stock-info">' +
                        '<span class="variantes-stock-nombre">' + escaparHtml(sucursal.nombre) + '</span>' +
                        minimo +
                        '</div>' +
                        '<input type="number" min="0" step="0.0001" class="variantes-input" data-sucursal="' + sucursalId + '" value="' + escaparHtml(String(actual)) + '" aria-label="Stock en ' + escaparHtml(sucursal.nombre) + '">' +
                        '<button type="button" class="btn btn-success btn-sm" onclick="guardarStock(' + sucursalId + ', this)"><i class="bi bi-check2"></i> Guardar</button>' +
                        '</div>';
                }).join('');
            }

            abrirModal('modalStock');
        }

        function cerrarStock() {
            cerrarModal('modalStock');
        }

        function guardarStock(sucursalId, boton) {
            var input = document.querySelector('#stockSucursales input[data-sucursal="' + parseInt(sucursalId, 10) + '"]');
            if (!input) return;

            var valor = String(input.value || '').trim().replace(',', '.');
            if (valor === '' || isNaN(Number(valor))) {
                mostrarMensaje('error', 'El stock de la sucursal debe ser un número.');
                input.focus();
                return;
            }

            boton.disabled = true;
            pedir('stock', {
                variacion_id: STOCK_ID,
                sucursal_id: sucursalId,
                stock: valor
            }).then(function(res) {
                var dato = res.data || {};
                mostrarMensaje('exito', (res.msg || 'Stock actualizado.') + ' Saldo: ' + formatearNumero(dato.stock_nuevo));
                setTimeout(function() {
                    window.location.reload();
                }, 900);
            }).catch(function() {
                // pedir() ya mostró el motivo.
            }).finally(function() {
                boton.disabled = false;
            });
        }

        function eliminarVariante(id) {
            id = parseInt(id, 10) || 0;
            var variante = buscarVariante(id);
            if (!variante) {
                mostrarMensaje('error', 'No se encontró la variante seleccionada.');
                return;
            }

            var etiqueta = etiquetaVariante(variante);
            var ejecutar = function() {
                pedir('eliminar', { id: id }).then(function(res) {
                    mostrarMensaje('exito', res.msg || 'Variante eliminada.');
                    setTimeout(function() {
                        window.location.reload();
                    }, 1200);
                }).catch(function() {
                    // pedir() ya mostró el motivo.
                });
            };

            if (typeof Swal === 'undefined') {
                if (confirm('¿Eliminar la variante ' + etiqueta + '? Si tiene stock o movimientos se conservará como inactiva.')) {
                    ejecutar();
                }
                return;
            }

            Swal.fire({
                icon: 'warning',
                title: '¿Eliminar variante?',
                text: 'Se eliminará ' + etiqueta + '. Si tiene stock o movimientos, se conservará como inactiva para no romper el kardex.',
                showCancelButton: true,
                confirmButtonText: 'Sí, eliminar',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#B3261E',
                background: '#FFFFFF',
                color: '#241A15'
            }).then(function(resultado) {
                if (resultado.isConfirmed) ejecutar();
            });
        }

        document.getElementById('formVariante').addEventListener('submit', function(e) {
            e.preventDefault();

            var id = parseInt(document.getElementById('varianteId').value, 10) || 0;
            if (id > 0 && !PUEDE_EDITAR) return;
            if (id === 0 && !PUEDE_CREAR) return;

            var talla = document.getElementById('varianteTalla').value.trim();
            var color = document.getElementById('varianteColor').value.trim();
            if (talla === '' && color === '') {
                mostrarMensaje('error', 'Indica al menos una talla o un color.');
                document.getElementById('varianteTalla').focus();
                return;
            }

            var datos = {
                producto_id: PRODUCTO_ID,
                talla: talla,
                color: color,
                codigo_barras: document.getElementById('varianteCodigo').value.trim(),
                precio_ajuste: document.getElementById('variantePrecio').value.trim(),
                stock_minimo: document.getElementById('varianteMinimo').value.trim(),
                foto_url: document.getElementById('varianteFoto').value.trim(),
                activo: document.getElementById('varianteActivo').checked ? 1 : 0
            };
            if (id > 0) datos.id = id;

            var boton = document.getElementById('btnGuardarVariante');
            boton.disabled = true;

            pedir('guardar', datos).then(function(res) {
                mostrarMensaje('exito', res.msg || 'Variante guardada.');
                cerrarVariante();
                setTimeout(function() {
                    window.location.reload();
                }, 800);
            }).catch(function() {
                // pedir() ya mostró el motivo.
            }).finally(function() {
                boton.disabled = false;
            });
        });

        document.getElementById('varianteCodigo').addEventListener('blur', function() {
            var codigo = this.value.trim();
            var hint = document.getElementById('varianteCodigoHint');
            if (codigo === '') {
                hint.className = 'variantes-muted';
                hint.style.color = '';
                hint.textContent = 'Vacío: la variante se guarda sin código.';
                return;
            }

            var id = parseInt(document.getElementById('varianteId').value, 10) || 0;
            pedirGet({
                action: 'codigo_libre',
                codigo: codigo,
                excluir_variacion_id: id > 0 ? id : ''
            }).then(function(res) {
                var libre = !!(res.data && res.data.libre);
                hint.className = 'variantes-muted';
                hint.textContent = libre
                    ? 'Código disponible.'
                    : 'Este código ya está en uso en el negocio.';
                hint.style.color = libre ? '' : 'var(--dash-danger, #B3261E)';
            }).catch(function() {
                hint.className = 'variantes-muted';
                hint.style.color = '';
                hint.textContent = 'No se pudo comprobar el código; se validará al guardar.';
            });
        });

        document.getElementById('varianteActivo').addEventListener('change', actualizarTextoActivo);

        document.getElementById('modalVariante').addEventListener('click', function(e) {
            if (e.target === this) cerrarVariante();
        });
        document.getElementById('modalStock').addEventListener('click', function(e) {
            if (e.target === this) cerrarStock();
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                cerrarVariante();
                cerrarStock();
            }
        });

        (function() {
            var cont = document.getElementById('nombre_pagina');
            if (!cont) return;
            cont.innerHTML = '<div class="mb-2">' +
                '<h3 style="font-size:18px;color:var(--dash-text);font-weight:700;letter-spacing:-0.3px;margin:0;">Variantes</h3>' +
                '<p style="color:var(--dash-text-muted);margin:0;font-size:13px;">Tallas, colores y stock por sucursal</p>' +
                '</div>';
        })();
    </script>
</body>

</html>
