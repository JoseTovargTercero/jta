<?php
require_once('includes/requires.php');
require_once('../../configurar/auth.php');
require_once('../../configurar/inventario_repo.php');

$topnav = topnav();

$bss_id     = (int) $_SESSION['bss_id'];
$usuario_id = (int) $_SESSION['id'];
$nombre     = (string) ($_SESSION['nombre'] ?? 'Usuario');

$puedeVentas    = auth_puede($conexion, $bss_id, $usuario_id, 'ventas', 'ver');
$puedePedidos   = auth_puede($conexion, $bss_id, $usuario_id, 'pedidos', 'ver');
$puedeStock     = auth_puede($conexion, $bss_id, $usuario_id, 'stock', 'ver');
$puedeCatalogo  = auth_puede($conexion, $bss_id, $usuario_id, 'catalogo', 'ver');
$puedeClientes  = auth_puede($conexion, $bss_id, $usuario_id, 'clientes', 'ver');
$puedeReportes  = auth_puede($conexion, $bss_id, $usuario_id, 'reportes', 'ver');
$puedeUsuarios  = auth_puede($conexion, $bss_id, $usuario_id, 'usuarios', 'ver');
$puedeRoles     = auth_puede($conexion, $bss_id, $usuario_id, 'roles', 'ver');
$puedeConfig    = auth_puede($conexion, $bss_id, $usuario_id, 'configuracion', 'ver');

/**
 * Ejecuta una consulta preparada y devuelve la primera fila (o null).
 *
 * @param array<int, mixed> $parametros
 * @return array<string, mixed>|null
 */
function inicio_fila(mysqli $db, string $sql, string $tipos, array $parametros): ?array
{
    $stmt = $db->prepare($sql);
    if (!$stmt) {
        return null;
    }
    if ($tipos !== '') {
        $stmt->bind_param($tipos, ...$parametros);
    }
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $fila ?: null;
}

function inicio_dinero(float $valor): string
{
    return number_format($valor, 2, ',', '.');
}

$hoy        = date('Y-m-d');
$mesActual  = date('Y-m');
$hoyTexto   = date('d/m/Y');
$posHoy     = ['c' => 0, 't' => 0.0];
$webHoy     = ['c' => 0, 't' => 0.0];
$posMes     = ['c' => 0, 't' => 0.0];
$webMes     = ['c' => 0, 't' => 0.0];
$pendientes = 0;
$criticos   = [];
$clientes   = 0;
$productos  = 0;
$usuarios   = 0;
$ultimos    = [];

if ($puedeVentas) {
    $fila = inicio_fila(
        $conexion,
        "SELECT COUNT(*) AS c, COALESCE(SUM(CAST(REPLACE(NULLIF(total_price, ''), ',', '.') AS DECIMAL(15,2))), 0) AS t
         FROM `orden`
         WHERE bss_id = ? AND fecha = ? AND (status IS NULL OR status <> 3)",
        'is',
        [$bss_id, $hoy]
    );
    $posHoy = ['c' => (int) ($fila['c'] ?? 0), 't' => (float) ($fila['t'] ?? 0)];

    $fila = inicio_fila(
        $conexion,
        "SELECT COUNT(*) AS c, COALESCE(SUM(CAST(REPLACE(NULLIF(total_price, ''), ',', '.') AS DECIMAL(15,2))), 0) AS t
         FROM `tienda_ordenes`
         WHERE bss_id = ? AND created >= CURDATE() AND created < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
           AND status <> 5",
        'i',
        [$bss_id]
    );
    $webHoy = ['c' => (int) ($fila['c'] ?? 0), 't' => (float) ($fila['t'] ?? 0)];

    $fila = inicio_fila(
        $conexion,
        "SELECT COUNT(*) AS c, COALESCE(SUM(CAST(REPLACE(NULLIF(total_price, ''), ',', '.') AS DECIMAL(15,2))), 0) AS t
         FROM `orden`
         WHERE bss_id = ? AND fecha LIKE ? AND (status IS NULL OR status <> 3)",
        'is',
        [$bss_id, $mesActual . '-%']
    );
    $posMes = ['c' => (int) ($fila['c'] ?? 0), 't' => (float) ($fila['t'] ?? 0)];

    $fila = inicio_fila(
        $conexion,
        "SELECT COUNT(*) AS c, COALESCE(SUM(CAST(REPLACE(NULLIF(total_price, ''), ',', '.') AS DECIMAL(15,2))), 0) AS t
         FROM `tienda_ordenes`
         WHERE bss_id = ? AND YEAR(created) = YEAR(CURDATE()) AND MONTH(created) = MONTH(CURDATE())
           AND status <> 5",
        'i',
        [$bss_id]
    );
    $webMes = ['c' => (int) ($fila['c'] ?? 0), 't' => (float) ($fila['t'] ?? 0)];
}

if ($puedePedidos) {
    $fila = inicio_fila(
        $conexion,
        "SELECT COUNT(*) AS c FROM `tienda_ordenes` WHERE bss_id = ? AND status = 1",
        'i',
        [$bss_id]
    );
    $pendientes = (int) ($fila['c'] ?? 0);

    $stmt = $conexion->prepare(
        "SELECT id, cliente, total_price, created, status
         FROM `tienda_ordenes`
         WHERE bss_id = ?
         ORDER BY created DESC, id DESC
         LIMIT 5"
    );
    if ($stmt) {
        $stmt->bind_param('i', $bss_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($fila = $res->fetch_assoc()) {
            $ultimos[] = $fila;
        }
        $stmt->close();
    }
}

if ($puedeStock) {
    $criticos = inventario_stock_critico($conexion, $bss_id, ['limite' => 500]);
}

if ($puedeClientes) {
    $fila = inicio_fila($conexion, "SELECT COUNT(*) AS c FROM `clientes` WHERE bss_id = ?", 'i', [$bss_id]);
    $clientes = (int) ($fila['c'] ?? 0);
}

if ($puedeCatalogo) {
    $fila = inicio_fila($conexion, "SELECT COUNT(*) AS c FROM `productos` WHERE bss_id = ?", 'i', [$bss_id]);
    $productos = (int) ($fila['c'] ?? 0);
}

if ($puedeUsuarios) {
    $fila = inicio_fila($conexion, "SELECT COUNT(*) AS c FROM `usuarios` WHERE bss_id = ?", 'i', [$bss_id]);
    $usuarios = (int) ($fila['c'] ?? 0);
}

$ventasHoy = $posHoy['t'] + $webHoy['t'];
$ventasHoyCantidad = $posHoy['c'] + $webHoy['c'];
$ventasMes = $posMes['t'] + $webMes['t'];
$ventasMesCantidad = $posMes['c'] + $webMes['c'];
$criticosTotal = count($criticos);
$agotadosTotal = 0;
foreach ($criticos as $filaCritica) {
    if (($filaCritica['estado'] ?? '') === 'AGOTADO') {
        $agotadosTotal++;
    }
}

$etiquetasEstado = [
    1 => 'Pendiente',
    2 => 'En preparación',
    3 => 'Enviado',
    4 => 'Entregado',
    5 => 'Rechazado',
    6 => 'Enviado',
];
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <title>Inicio — JTA</title>
    <?php require_once('includes/headers.php'); ?>
    <style>
        .inicio-page { padding: 24px; max-width: 1180px; }
        .inicio-head { margin-bottom: 22px; }
        .inicio-head h2 { font-size: 1.45rem; font-weight: 600; color: var(--dash-text); margin: 0 0 4px; }
        .inicio-head p { color: var(--dash-text-muted); margin: 0; font-size: 0.9rem; }
        .inicio-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 16px; margin-bottom: 26px; }
        .inicio-card {
            background: var(--dash-card); border: 1px solid var(--dash-border); border-radius: 14px;
            padding: 18px 20px; display: flex; flex-direction: column; gap: 6px; min-height: 108px;
        }
        .inicio-card .label { font-size: 0.78rem; text-transform: uppercase; letter-spacing: .04em; color: var(--dash-text-muted); }
        .inicio-card .value { font-size: 1.65rem; font-weight: 700; color: var(--dash-text); line-height: 1.1; }
        .inicio-card .hint { font-size: 0.8rem; color: var(--dash-text-muted); }
        .inicio-card.alerta { border-color: #e0a83a; }
        .inicio-card.peligro { border-color: #e05a6a; }
        .inicio-section { margin-bottom: 26px; }
        .inicio-section h3 { font-size: 1rem; font-weight: 600; color: var(--dash-text); margin: 0 0 12px; }
        .inicio-accesos { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 12px; }
        .inicio-acceso {
            display: flex; align-items: center; gap: 10px; padding: 13px 15px; border-radius: 12px;
            background: var(--dash-card); border: 1px solid var(--dash-border); color: var(--dash-text);
            text-decoration: none; font-size: 0.9rem; transition: border-color .15s ease, transform .15s ease;
        }
        .inicio-acceso:hover { border-color: var(--dash-mint); color: var(--dash-text); transform: translateY(-1px); }
        .inicio-acceso ion-icon { font-size: 20px; color: var(--dash-mint); flex-shrink: 0; }
        .inicio-tabla { width: 100%; border-collapse: collapse; }
        .inicio-tabla th, .inicio-tabla td { padding: 10px 12px; border-bottom: 1px solid var(--dash-border); font-size: 0.86rem; color: var(--dash-text); text-align: left; }
        .inicio-tabla th { color: var(--dash-text-muted); font-weight: 600; font-size: 0.76rem; text-transform: uppercase; letter-spacing: .03em; }
        .inicio-vacio { color: var(--dash-text-muted); font-size: 0.88rem; padding: 14px 0; }
        .inicio-badge { padding: 2px 8px; border-radius: 999px; font-size: 0.74rem; border: 1px solid var(--dash-border); }
    </style>
</head>

<body class="nav-md">
    <div class="container body">
        <div class="main_container">
            <?php echo $menu; ?>
            <?php echo $topnav; ?>
            <div class="right_col" role="main">
                <div class="inicio-page">

                    <div class="inicio-head">
                        <h2>Hola, <?php echo htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8'); ?></h2>
                        <p>Resumen del negocio · <?php echo htmlspecialchars($hoyTexto, ENT_QUOTES, 'UTF-8'); ?></p>
                    </div>

                    <div class="inicio-grid">
                        <?php if ($puedeVentas): ?>
                            <div class="inicio-card">
                                <span class="label">Ventas de hoy</span>
                                <span class="value">$<?php echo inicio_dinero($ventasHoy); ?></span>
                                <span class="hint"><?php echo (int) $ventasHoyCantidad; ?> venta(s) POS + web</span>
                            </div>
                            <div class="inicio-card">
                                <span class="label">Ventas del mes</span>
                                <span class="value">$<?php echo inicio_dinero($ventasMes); ?></span>
                                <span class="hint"><?php echo (int) $ventasMesCantidad; ?> venta(s) acumuladas</span>
                            </div>
                        <?php endif; ?>

                        <?php if ($puedePedidos): ?>
                            <div class="inicio-card <?php echo $pendientes > 0 ? 'alerta' : ''; ?>">
                                <span class="label">Pedidos pendientes</span>
                                <span class="value"><?php echo (int) $pendientes; ?></span>
                                <span class="hint">Pedidos web por atender</span>
                            </div>
                        <?php endif; ?>

                        <?php if ($puedeStock): ?>
                            <div class="inicio-card <?php echo $agotadosTotal > 0 ? 'peligro' : ($criticosTotal > 0 ? 'alerta' : ''); ?>">
                                <span class="label">Stock crítico</span>
                                <span class="value"><?php echo (int) $criticosTotal; ?></span>
                                <span class="hint"><?php echo (int) $agotadosTotal; ?> agotado(s)</span>
                            </div>
                        <?php endif; ?>

                        <?php if ($puedeClientes): ?>
                            <div class="inicio-card">
                                <span class="label">Clientes</span>
                                <span class="value"><?php echo (int) $clientes; ?></span>
                                <span class="hint">Registrados en el negocio</span>
                            </div>
                        <?php endif; ?>

                        <?php if ($puedeCatalogo): ?>
                            <div class="inicio-card">
                                <span class="label">Productos</span>
                                <span class="value"><?php echo (int) $productos; ?></span>
                                <span class="hint">En el catálogo</span>
                            </div>
                        <?php endif; ?>

                        <?php if ($puedeUsuarios): ?>
                            <div class="inicio-card">
                                <span class="label">Usuarios</span>
                                <span class="value"><?php echo (int) $usuarios; ?></span>
                                <span class="hint">Con acceso al panel</span>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="inicio-section">
                        <h3>Accesos rápidos</h3>
                        <div class="inicio-accesos">
                            <?php if ($puedeCatalogo): ?>
                                <a class="inicio-acceso" href="productos.php"><ion-icon name="pricetags-outline"></ion-icon> Productos</a>
                                <a class="inicio-acceso" href="categorias.php"><ion-icon name="folder-open-outline"></ion-icon> Categorías</a>
                            <?php endif; ?>
                            <?php if ($puedeStock): ?>
                                <a class="inicio-acceso" href="stock_critico.php"><ion-icon name="alert-circle-outline"></ion-icon> Stock crítico</a>
                                <a class="inicio-acceso" href="kardex.php"><ion-icon name="swap-horizontal-outline"></ion-icon> Kardex</a>
                                <a class="inicio-acceso" href="transferencias.php"><ion-icon name="repeat-outline"></ion-icon> Transferencias</a>
                            <?php endif; ?>
                            <?php if ($puedePedidos): ?>
                                <a class="inicio-acceso" href="tienda_pedidos.php"><ion-icon name="bag-check-outline"></ion-icon> Pedidos web</a>
                            <?php endif; ?>
                            <?php if ($puedeClientes): ?>
                                <a class="inicio-acceso" href="clientes.php"><ion-icon name="person-outline"></ion-icon> Clientes</a>
                            <?php endif; ?>
                            <?php if ($puedeVentas): ?>
                                <a class="inicio-acceso" href="listaVentas.php"><ion-icon name="receipt-outline"></ion-icon> Ventas del día</a>
                                <a class="inicio-acceso" href="listaVentas_mes.php"><ion-icon name="calendar-number-outline"></ion-icon> Ventas del mes</a>
                            <?php endif; ?>
                            <?php if ($puedeReportes): ?>
                                <a class="inicio-acceso" href="../build/pdf/reporteDia.php"><ion-icon name="document-text-outline"></ion-icon> Cierre de jornada</a>
                            <?php endif; ?>
                            <?php if ($puedeUsuarios): ?>
                                <a class="inicio-acceso" href="usuarios.php"><ion-icon name="people-outline"></ion-icon> Usuarios</a>
                            <?php endif; ?>
                            <?php if ($puedeRoles): ?>
                                <a class="inicio-acceso" href="roles.php"><ion-icon name="shield-checkmark-outline"></ion-icon> Roles</a>
                            <?php endif; ?>
                            <?php if ($puedeConfig): ?>
                                <a class="inicio-acceso" href="configuracion.php"><ion-icon name="settings-outline"></ion-icon> Configuración</a>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ($puedePedidos): ?>
                        <div class="inicio-section">
                            <h3>Últimos pedidos web</h3>
                            <?php if ($ultimos === []): ?>
                                <p class="inicio-vacio">Todavía no hay pedidos web.</p>
                            <?php else: ?>
                                <table class="inicio-tabla">
                                    <thead>
                                        <tr>
                                            <th>Pedido</th>
                                            <th>Cliente</th>
                                            <th>Estado</th>
                                            <th>Total</th>
                                            <th>Fecha</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($ultimos as $pedido): ?>
                                            <tr>
                                                <td>#<?php echo (int) $pedido['id']; ?></td>
                                                <td><?php echo htmlspecialchars((string) ($pedido['cliente'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?></td>
                                                <td><span class="inicio-badge"><?php echo htmlspecialchars($etiquetasEstado[(int) $pedido['status']] ?? '—', ENT_QUOTES, 'UTF-8'); ?></span></td>
                                                <td>$<?php echo inicio_dinero((float) str_replace(',', '.', (string) ($pedido['total_price'] ?? 0))); ?></td>
                                                <td><?php echo htmlspecialchars((string) ($pedido['created'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                </div>
            </div>
        </div>
    </div>
</body>

</html>
