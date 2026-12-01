<?php
/**
 * Clientes — consulta de solo lectura de la cartera y del historial de compras.
 *
 * Pantalla sin mutaciones: no crea, edita ni borra clientes. Los datos se
 * obtienen del repositorio en el primer render (resumen) y de
 * db/clientes_api.php para filtros, tabla e historial.
 */

require_once('includes/requires.php');
require_once('../../configurar/auth.php');
require_once('../../configurar/clientes_repo.php');

$bss_id = (int) $_SESSION['bss_id'];
$usuario_id = (int) $_SESSION['id'];

auth_exigir($conexion, $bss_id, $usuario_id, 'clientes', 'ver', false);

$topnav = topnav();
$conexion->set_charset('utf8mb4');

/**
 * Escapa un valor para mostrarlo como texto en el HTML.
 */
function clientes_html(mixed $valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

// Sucursales del negocio para el filtro.
$sucursalesClientes = [];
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
    while ($fila = $resSucursales->fetch_assoc()) {
        $sucursalesClientes[] = [
            'id' => (int) $fila['id'],
            'nombre' => trim((string) ($fila['nombre'] ?? '')),
        ];
    }
    $stmtSucursales->close();
}

// Resumen inicial (sin filtros). La API lo recalcula al filtrar.
$resumenClientes = [
    'total_clientes' => 0,
    'clientes_con_compras' => 0,
    'clientes_sin_compras' => 0,
    'total_facturado' => 0.0,
    'ticket_promedio' => 0.0,
];
try {
    $resumenClientes = clientes_resumen($conexion, $bss_id);
} catch (Throwable $e) {
    error_log('clientes.php: ' . $e->getMessage());
}

$totalesClientes = static function (float $valor): string {
    return number_format($valor, 2, ',', '.');
};
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <title>Clientes — JTA</title>
    <?php require_once('includes/headers.php'); ?>
    <style>
        .cli-page {
            padding: 24px;
            max-width: 1200px;
        }

        .cli-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
            margin-bottom: 22px;
        }

        .cli-header h2 {
            font-size: 1.35rem;
            font-weight: 600;
            color: var(--dash-text);
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 0;
        }

        .cli-header h2 i {
            color: var(--dash-mint);
        }

        .cli-header p {
            margin: 6px 0 0;
            font-size: 0.82rem;
            color: var(--dash-text-muted);
            max-width: 680px;
        }

        /* Tarjetas resumen */
        .cli-resumen {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(165px, 1fr));
            gap: 12px;
            margin-bottom: 20px;
        }

        .cli-resumen-card {
            background: var(--dash-card);
            border: 1px solid var(--dash-border);
            border-radius: 12px;
            padding: 14px 16px;
        }

        .cli-resumen-card span {
            display: block;
            font-size: 0.68rem;
            font-weight: 600;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            color: var(--dash-text-muted);
        }

        .cli-resumen-card strong {
            display: block;
            margin-top: 6px;
            font-size: 1.3rem;
            font-weight: 700;
            color: var(--dash-text);
            font-variant-numeric: tabular-nums;
        }

        .cli-resumen-card.destacado strong {
            color: var(--dash-mint);
        }

        .cli-card {
            background: var(--dash-card);
            border: 1px solid var(--dash-border);
            border-radius: 12px;
            margin-bottom: 18px;
        }

        /* Filtros */
        .cli-filtros {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            align-items: flex-end;
            padding: 18px 20px;
        }

        .cli-campo {
            display: flex;
            flex-direction: column;
            gap: 6px;
            flex: 1 1 160px;
            min-width: 150px;
        }

        .cli-campo-q {
            flex: 2 1 260px;
        }

        .cli-campo label {
            margin: 0;
            font-size: 0.7rem;
            font-weight: 600;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            color: var(--dash-text-muted);
        }

        .cli-input,
        .cli-select {
            width: 100%;
            background: var(--dash-bg);
            border: 1px solid var(--dash-border);
            color: var(--dash-text);
            border-radius: 8px;
            padding: 8px 12px;
            font-size: 0.85rem;
            height: 38px;
        }

        .cli-select {
            appearance: none;
            -webkit-appearance: none;
            padding-right: 32px;
        }

        .cli-select option {
            background: var(--dash-card);
            color: var(--dash-text);
        }

        .cli-input:focus,
        .cli-select:focus {
            outline: none;
            border-color: var(--dash-mint);
            box-shadow: 0 0 0 3px var(--dash-mint-dim);
        }

        .cli-input::placeholder {
            color: var(--dash-text-muted);
            opacity: 0.7;
        }

        .cli-campo-check {
            flex: 0 0 auto;
            min-width: 0;
            flex-direction: row;
            align-items: center;
            height: 38px;
        }

        .cli-check {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 0.83rem;
            font-weight: 500;
            color: var(--dash-text);
            margin: 0;
            cursor: pointer;
            user-select: none;
        }

        .cli-check input {
            accent-color: var(--dash-mint);
            width: 15px;
            height: 15px;
            margin: 0;
            cursor: pointer;
        }

        .cli-acciones {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            padding-bottom: 1px;
        }

        /* Tabla */
        .cli-tabla-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            padding: 16px 20px;
            border-bottom: 1px solid var(--dash-border);
        }

        .cli-tabla-head h3 {
            font-size: 0.9rem;
            font-weight: 600;
            color: var(--dash-text);
            margin: 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .cli-tabla-head h3 i {
            color: var(--dash-mint);
        }

        .cli-conteo {
            font-size: 0.72rem;
            font-weight: 600;
            color: var(--dash-mint);
            background: rgba(163, 10, 18, 0.08);
            border-radius: 99px;
            padding: 3px 10px;
        }

        .cli-info {
            font-size: 0.78rem;
            color: var(--dash-text-muted);
        }

        .cli-table-wrap {
            overflow-x: auto;
        }

        .cli-table {
            width: 100%;
            border-collapse: collapse;
        }

        .cli-table thead th {
            border-bottom: 1px solid var(--dash-border);
            color: var(--dash-text-muted);
            font-size: 0.7rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            padding: 11px 16px;
            white-space: nowrap;
            text-align: left;
        }

        .cli-table tbody td {
            padding: 12px 16px;
            border-bottom: 1px solid var(--dash-border);
            color: var(--dash-text);
            font-size: 0.84rem;
            vertical-align: middle;
        }

        .cli-table tbody tr:last-child td {
            border-bottom: none;
        }

        .cli-table tbody tr:hover {
            background: var(--dash-mint-glow);
        }

        .cli-table tbody td:last-child {
            text-align: right;
            white-space: nowrap;
        }

        .cli-nombre {
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        .cli-num {
            white-space: nowrap;
            font-variant-numeric: tabular-nums;
        }

        .cli-fecha {
            white-space: nowrap;
            color: var(--dash-text-muted);
        }

        .cli-empty {
            text-align: center !important;
            padding: 42px 16px !important;
            color: var(--dash-text-muted) !important;
            font-size: 0.88rem !important;
        }

        .cli-empty i {
            display: block;
            font-size: 1.8rem;
            opacity: 0.45;
            margin-bottom: 8px;
        }

        .cli-error {
            color: var(--dash-danger) !important;
        }

        /* Pie / paginación */
        .cli-pie {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            padding: 14px 20px;
            border-top: 1px solid var(--dash-border);
        }

        .cli-pagina-info {
            font-size: 0.78rem;
            color: var(--dash-text-muted);
        }

        .cli-paginacion {
            display: flex;
            gap: 8px;
        }

        /* Alerta */
        .cli-alerta {
            display: none;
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

        /* Modal de ficha */
        .cli-modal-overlay {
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

        .cli-modal-overlay.abierto {
            display: flex;
        }

        .cli-modal {
            width: 100%;
            max-width: 980px;
            margin: auto;
            background: var(--dash-card);
            border: 1px solid var(--dash-border);
            border-radius: 14px;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.3);
            color: var(--dash-text);
        }

        .cli-modal-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            padding: 20px 24px;
            border-bottom: 1px solid var(--dash-border);
        }

        .cli-modal-head h3 {
            font-size: 1.05rem;
            font-weight: 600;
            margin: 0;
            color: var(--dash-text);
            overflow-wrap: anywhere;
        }

        .cli-modal-head p {
            margin: 4px 0 0;
            font-size: 0.76rem;
            color: var(--dash-text-muted);
        }

        .cli-cerrar {
            border: none;
            background: transparent;
            color: var(--dash-text-muted);
            font-size: 1.5rem;
            line-height: 1;
            cursor: pointer;
            padding: 0 4px;
        }

        .cli-cerrar:hover {
            color: var(--dash-mint);
        }

        .cli-modal-body {
            padding: 22px 24px;
        }

        .cli-modal-foot {
            display: flex;
            justify-content: flex-end;
            gap: 8px;
            padding: 16px 24px;
            border-top: 1px solid var(--dash-border);
        }

        .cli-meta {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 14px 20px;
            margin-bottom: 22px;
        }

        .cli-meta-label {
            font-size: 0.68rem;
            font-weight: 600;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            color: var(--dash-text-muted);
            margin-bottom: 3px;
        }

        .cli-meta-valor {
            font-size: 0.86rem;
            color: var(--dash-text);
            overflow-wrap: anywhere;
        }

        .cli-hist-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            border-top: 1px solid var(--dash-border);
            padding-top: 18px;
            margin-bottom: 10px;
        }

        .cli-hist-head h4 {
            font-size: 0.86rem;
            font-weight: 600;
            margin: 0;
            color: var(--dash-text);
        }

        .cli-hist-table thead th {
            padding: 9px 12px;
        }

        .cli-hist-table tbody td {
            padding: 10px 12px;
            font-size: 0.8rem;
        }

        .cli-badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 999px;
            border: 1px solid var(--dash-border);
            background: rgba(255, 255, 255, 0.03);
            color: var(--dash-text);
            font-size: 0.7rem;
            font-weight: 600;
            white-space: nowrap;
        }

        .cli-badge.ajuste {
            background: rgba(179, 38, 30, 0.1);
            border-color: rgba(179, 38, 30, 0.3);
            color: var(--dash-danger, #B3261E);
        }

        .cli-badge.mayor {
            background: rgba(34, 150, 90, 0.12);
            border-color: rgba(34, 150, 90, 0.3);
            color: #1c7c4c;
        }

        body.cli-modal-abierto {
            overflow: hidden;
        }

        @media (max-width: 900px) {
            .cli-meta {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 720px) {
            .cli-page {
                padding: 16px;
            }

            .cli-meta {
                grid-template-columns: 1fr;
            }

            .cli-campo,
            .cli-campo-q,
            .cli-campo-check {
                flex: 1 1 100%;
            }

            .cli-table th:nth-child(3),
            .cli-table td:nth-child(3) {
                display: none;
            }

            .cli-pie {
                align-items: flex-start;
                flex-direction: column;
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
                <div class="cli-page">
                    <div class="cli-header">
                        <div>
                            <h2><i class="bi bi-people"></i> Clientes</h2>
                            <p>Consulta la cartera del negocio, sus compras y el historial de órdenes. Módulo de solo lectura.</p>
                        </div>
                        <button type="button" class="btn btn-outline-secondary" id="btnRecargar">
                            <i class="bi bi-arrow-clockwise"></i> Actualizar
                        </button>
                    </div>

                    <div class="cli-alerta" id="cliAlerta" role="alert" aria-live="polite"></div>

                    <div class="cli-resumen">
                        <div class="cli-resumen-card">
                            <span>Total clientes</span>
                            <strong id="resTotal"><?php echo (int) $resumenClientes['total_clientes']; ?></strong>
                        </div>
                        <div class="cli-resumen-card">
                            <span>Con compras</span>
                            <strong id="resConCompras"><?php echo (int) $resumenClientes['clientes_con_compras']; ?></strong>
                        </div>
                        <div class="cli-resumen-card">
                            <span>Sin compras</span>
                            <strong id="resSinCompras"><?php echo (int) $resumenClientes['clientes_sin_compras']; ?></strong>
                        </div>
                        <div class="cli-resumen-card destacado">
                            <span>Total facturado</span>
                            <strong id="resFacturado">$ <?php echo clientes_html($totalesClientes((float) $resumenClientes['total_facturado'])); ?></strong>
                        </div>
                        <div class="cli-resumen-card">
                            <span>Ticket promedio</span>
                            <strong id="resTicket">$ <?php echo clientes_html($totalesClientes((float) $resumenClientes['ticket_promedio'])); ?></strong>
                        </div>
                    </div>

                    <div class="cli-card">
                        <form id="formFiltros" class="cli-filtros" autocomplete="off">
                            <div class="cli-campo cli-campo-q">
                                <label for="filtroQ">Buscar</label>
                                <input type="search" id="filtroQ" name="q" class="cli-input" maxlength="100"
                                    placeholder="Nombre, cédula o teléfono…">
                            </div>

                            <div class="cli-campo">
                                <label for="filtroSucursal">Sucursal</label>
                                <select id="filtroSucursal" name="sucursal_id" class="cli-select">
                                    <option value="">Todas</option>
                                    <?php foreach ($sucursalesClientes as $sucursal): ?>
                                        <option value="<?php echo (int) $sucursal['id']; ?>">
                                            <?php echo $sucursal['nombre'] !== '' ? clientes_html($sucursal['nombre']) : 'Sucursal #' . (int) $sucursal['id']; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="cli-campo cli-campo-check">
                                <label class="cli-check" for="filtroConCompras">
                                    <input type="checkbox" id="filtroConCompras" name="con_compras" value="1">
                                    <span>Solo con compras</span>
                                </label>
                            </div>

                            <div class="cli-acciones">
                                <button type="submit" class="btn btn-success">
                                    <i class="bi bi-funnel"></i> Filtrar
                                </button>
                                <button type="button" class="btn btn-outline-secondary" id="btnLimpiar">
                                    <i class="bi bi-x-circle"></i> Limpiar
                                </button>
                            </div>
                        </form>
                    </div>

                    <div class="cli-card">
                        <div class="cli-tabla-head">
                            <h3><i class="bi bi-list-ul"></i> Cartera de clientes
                                <span class="cli-conteo" id="cliConteo">0</span>
                            </h3>
                            <span class="cli-info" id="infoRegistros" aria-live="polite"></span>
                        </div>

                        <div class="cli-table-wrap">
                            <table class="cli-table">
                                <thead>
                                    <tr>
                                        <th>Cédula</th>
                                        <th>Cliente</th>
                                        <th>Teléfono</th>
                                        <th>Sucursal</th>
                                        <th>Compras</th>
                                        <th>Total gastado</th>
                                        <th>Última compra</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody id="tablaClientes">
                                    <tr>
                                        <td colspan="8" class="cli-empty">Cargando clientes…</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="cli-pie">
                            <span class="cli-pagina-info" id="infoPagina" aria-live="polite"></span>
                            <div class="cli-paginacion">
                                <button type="button" class="btn btn-outline-secondary btn-sm" id="btnAnterior" disabled>
                                    <i class="bi bi-chevron-left"></i> Anterior
                                </button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" id="btnSiguiente" disabled>
                                    Siguiente <i class="bi bi-chevron-right"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="cli-modal-overlay" id="modalFicha" aria-hidden="true">
        <div class="cli-modal" role="dialog" aria-modal="true" aria-labelledby="fichaTitulo">
            <div class="cli-modal-head">
                <div>
                    <h3 id="fichaTitulo">Ficha del cliente</h3>
                    <p id="fichaSubtitulo">Cargando datos…</p>
                </div>
                <button type="button" class="cli-cerrar" onclick="cerrarFicha()" aria-label="Cerrar">&times;</button>
            </div>

            <div class="cli-modal-body">
                <div class="cli-meta">
                    <div>
                        <div class="cli-meta-label">Cédula</div>
                        <div class="cli-meta-valor" id="fichaCedula">—</div>
                    </div>
                    <div>
                        <div class="cli-meta-label">Nombre</div>
                        <div class="cli-meta-valor" id="fichaNombre">—</div>
                    </div>
                    <div>
                        <div class="cli-meta-label">Teléfono</div>
                        <div class="cli-meta-valor" id="fichaTelefono">—</div>
                    </div>
                    <div>
                        <div class="cli-meta-label">Sucursal</div>
                        <div class="cli-meta-valor" id="fichaSucursal">—</div>
                    </div>
                    <div>
                        <div class="cli-meta-label">Compras válidas</div>
                        <div class="cli-meta-valor" id="fichaCompras">—</div>
                    </div>
                    <div>
                        <div class="cli-meta-label">Total gastado</div>
                        <div class="cli-meta-valor" id="fichaTotal">—</div>
                    </div>
                    <div>
                        <div class="cli-meta-label">Última compra</div>
                        <div class="cli-meta-valor" id="fichaUltima">—</div>
                    </div>
                </div>

                <div class="cli-hist-head">
                    <h4><i class="bi bi-receipt"></i> Historial de órdenes</h4>
                    <span class="cli-info" id="fichaHistInfo" aria-live="polite"></span>
                </div>

                <div class="cli-table-wrap">
                    <table class="cli-table cli-hist-table">
                        <thead>
                            <tr>
                                <th>Orden</th>
                                <th>Fecha</th>
                                <th>ID pedido</th>
                                <th>Estado</th>
                                <th>Artículos</th>
                                <th>Total</th>
                                <th>Sucursal</th>
                            </tr>
                        </thead>
                        <tbody id="fichaHistorial">
                            <tr>
                                <td colspan="7" class="cli-empty">Cargando historial…</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="cli-modal-foot">
                <button type="button" class="btn btn-outline-secondary" onclick="cerrarFicha()">Cerrar</button>
            </div>
        </div>
    </div>

    <script>
        var API_CLIENTES = 'db/clientes_api.php';
        var FILAS = [];
        var PAGINA_TAM = 25;
        var paginaActual = 1;
        var truncado = false;
        var fichaSolicitada = 0;

        var ESTADOS = {
            1: 'Venta',
            2: 'Crédito',
            3: 'Ajuste de stock',
            4: 'Venta al mayor'
        };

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

        function textoODash(valor) {
            return (valor === null || valor === undefined || valor === '') ? '—' : String(valor);
        }

        function formatearNumero(valor) {
            var numero = Number(valor);
            if (!isFinite(numero)) numero = 0;
            try {
                return numero.toLocaleString('es-VE', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                });
            } catch (e) {
                return numero.toFixed(2);
            }
        }

        function formatearMoneda(valor) {
            return '$ ' + formatearNumero(valor);
        }

        function formatearFecha(valor) {
            if (!valor) return '—';
            var texto = String(valor);
            var partes = texto.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?/);
            if (!partes) return texto;
            var salida = partes[3] + '/' + partes[2] + '/' + partes[1];
            if (partes[4]) {
                salida += ' ' + partes[4] + ':' + partes[5] + (partes[6] ? ':' + partes[6] : '');
            }
            return salida;
        }

        function etiquetaEstado(estado) {
            if (estado === null || estado === undefined || estado === '') return 'Sin estado';
            var numero = parseInt(estado, 10);
            if (isNaN(numero)) return 'Estado ' + String(estado);
            return ESTADOS[numero] || ('Estado ' + numero);
        }

        function claseEstado(estado) {
            var numero = parseInt(estado, 10);
            if (numero === 3) return 'ajuste';
            if (numero === 4) return 'mayor';
            return '';
        }

        function mostrarAlerta(mensaje) {
            var caja = document.getElementById('cliAlerta');
            caja.textContent = textoODash(mensaje);
            caja.style.display = 'flex';
        }

        function ocultarAlerta() {
            document.getElementById('cliAlerta').style.display = 'none';
        }

        // Único punto de comunicación con el endpoint (solo lectura, sin CSRF).
        function pedir(action, datos) {
            var fd = new FormData();
            fd.append('action', action);

            if (datos && typeof datos === 'object') {
                Object.keys(datos).forEach(function(clave) {
                    var valor = datos[clave];
                    if (valor !== undefined && valor !== null) {
                        fd.append(clave, String(valor));
                    }
                });
            }

            return fetch(API_CLIENTES, {
                method: 'POST',
                body: fd,
                credentials: 'same-origin'
            }).then(function(res) {
                return res.text().then(function(texto) {
                    var data = null;
                    try {
                        data = JSON.parse(texto);
                    } catch (e) {
                        data = null;
                    }

                    if (!res.ok || !data || data.ok !== true) {
                        var msg = (data && data.msg) ? data.msg : 'No se pudo completar la solicitud (HTTP ' + res.status + ').';
                        throw new Error(msg);
                    }
                    return data;
                });
            });
        }

        function pintarResumen(resumen) {
            resumen = resumen || {};
            document.getElementById('resTotal').textContent = String(parseInt(resumen.total_clientes, 10) || 0);
            document.getElementById('resConCompras').textContent = String(parseInt(resumen.clientes_con_compras, 10) || 0);
            document.getElementById('resSinCompras').textContent = String(parseInt(resumen.clientes_sin_compras, 10) || 0);
            document.getElementById('resFacturado').textContent = formatearMoneda(resumen.total_facturado);
            document.getElementById('resTicket').textContent = formatearMoneda(resumen.ticket_promedio);
        }

        function pintarTabla() {
            var tbody = document.getElementById('tablaClientes');
            var total = FILAS.length;
            var paginas = Math.max(1, Math.ceil(total / PAGINA_TAM));

            if (paginaActual > paginas) paginaActual = paginas;
            var inicio = (paginaActual - 1) * PAGINA_TAM;
            var fin = Math.min(inicio + PAGINA_TAM, total);

            document.getElementById('cliConteo').textContent = String(total);
            document.getElementById('infoRegistros').textContent = total === 0
                ? 'Sin clientes'
                : total + (total === 1 ? ' cliente' : ' clientes') + (truncado ? ' (tope de 300)' : '');

            if (total === 0) {
                tbody.innerHTML = '<tr><td colspan="8" class="cli-empty">' +
                    '<i class="bi bi-person-x"></i> No hay clientes con esos filtros.' +
                    '</td></tr>';
            } else {
                tbody.innerHTML = FILAS.slice(inicio, fin).map(function(fila) {
                    var id = parseInt(fila.id, 10) || 0;
                    var compras = parseInt(fila.compras_count, 10) || 0;

                    return '<tr>' +
                        '<td class="cli-num">' + escaparHtml(fila.cedula) + '</td>' +
                        '<td><span class="cli-nombre">' + escaparHtml(textoODash(fila.nombre)) + '</span></td>' +
                        '<td>' + escaparHtml(textoODash(fila.telefono)) + '</td>' +
                        '<td>' + escaparHtml(textoODash(fila.sucursal_nombre)) + '</td>' +
                        '<td class="cli-num">' + compras + '</td>' +
                        '<td class="cli-num">' + escaparHtml(formatearMoneda(fila.total_gastado)) + '</td>' +
                        '<td class="cli-fecha">' + (fila.ultima_compra ? escaparHtml(formatearFecha(fila.ultima_compra)) : 'Sin compras') + '</td>' +
                        '<td><button type="button" class="btn btn-outline-secondary btn-sm" data-cliente="' + id + '">' +
                            '<i class="bi bi-eye"></i> Ver ficha' +
                        '</button></td>' +
                        '</tr>';
                }).join('');
            }

            document.getElementById('infoPagina').textContent = total > PAGINA_TAM
                ? 'Mostrando ' + (inicio + 1) + '–' + fin + ' de ' + total + ' · Página ' + paginaActual + ' de ' + paginas
                : '';
            document.getElementById('btnAnterior').disabled = paginaActual <= 1;
            document.getElementById('btnSiguiente').disabled = paginaActual >= paginas;
        }

        function cargarClientes() {
            var fd = new FormData();
            fd.append('action', 'listar');

            var q = document.getElementById('filtroQ').value.trim();
            if (q !== '') fd.append('q', q);

            var sucursal = document.getElementById('filtroSucursal').value;
            if (sucursal !== '') fd.append('sucursal_id', sucursal);

            if (document.getElementById('filtroConCompras').checked) {
                fd.append('con_compras', '1');
            }

            document.getElementById('tablaClientes').innerHTML =
                '<tr><td colspan="8" class="cli-empty">Cargando clientes…</td></tr>';

            fetch(API_CLIENTES, {
                    method: 'POST',
                    body: fd,
                    credentials: 'same-origin'
                })
                .then(function(res) {
                    return res.text().then(function(texto) {
                        var data = null;
                        try {
                            data = JSON.parse(texto);
                        } catch (e) {
                            data = null;
                        }
                        if (!res.ok || !data || data.ok !== true) {
                            throw new Error((data && data.msg) ? data.msg : 'No se pudieron cargar los clientes (HTTP ' + res.status + ').');
                        }
                        return data;
                    });
                })
                .then(function(respuesta) {
                    var data = respuesta.data || {};
                    FILAS = Array.isArray(data.filas) ? data.filas : [];
                    truncado = data.truncado === true;
                    paginaActual = 1;
                    ocultarAlerta();
                    pintarResumen(data.resumen);
                    pintarTabla();
                })
                .catch(function(error) {
                    FILAS = [];
                    truncado = false;
                    mostrarAlerta(error && error.message ? error.message : 'No se pudieron cargar los clientes.');
                    document.getElementById('cliConteo').textContent = '0';
                    document.getElementById('infoRegistros').textContent = '';
                    document.getElementById('infoPagina').textContent = '';
                    document.getElementById('tablaClientes').innerHTML =
                        '<tr><td colspan="8" class="cli-empty cli-error">' +
                        '<i class="bi bi-exclamation-triangle"></i> No se pudieron cargar los clientes.' +
                        '</td></tr>';
                    document.getElementById('btnAnterior').disabled = true;
                    document.getElementById('btnSiguiente').disabled = true;
                });
        }

        function pintarFicha(cliente, historial) {
            document.getElementById('fichaTitulo').textContent = textoODash(cliente.nombre);
            document.getElementById('fichaSubtitulo').textContent = 'Cédula ' + textoODash(cliente.cedula);
            document.getElementById('fichaCedula').textContent = textoODash(cliente.cedula);
            document.getElementById('fichaNombre').textContent = textoODash(cliente.nombre);
            document.getElementById('fichaTelefono').textContent = textoODash(cliente.telefono);
            document.getElementById('fichaSucursal').textContent = textoODash(cliente.sucursal_nombre);
            document.getElementById('fichaCompras').textContent = String(parseInt(cliente.compras_count, 10) || 0);
            document.getElementById('fichaTotal').textContent = formatearMoneda(cliente.total_gastado);
            document.getElementById('fichaUltima').textContent = cliente.ultima_compra
                ? formatearFecha(cliente.ultima_compra)
                : 'Sin compras';

            var tbody = document.getElementById('fichaHistorial');
            var filas = Array.isArray(historial) ? historial : [];

            document.getElementById('fichaHistInfo').textContent = filas.length === 0
                ? 'Sin órdenes'
                : filas.length + (filas.length === 1 ? ' orden' : ' órdenes');

            if (filas.length === 0) {
                tbody.innerHTML = '<tr><td colspan="7" class="cli-empty">' +
                    '<i class="bi bi-receipt-cutoff"></i> Este cliente aún no tiene órdenes registradas.' +
                    '</td></tr>';
                return;
            }

            tbody.innerHTML = filas.map(function(orden) {
                return '<tr>' +
                    '<td class="cli-num">#' + (parseInt(orden.id, 10) || 0) + '</td>' +
                    '<td class="cli-fecha">' + escaparHtml(formatearFecha(orden.fecha)) + '</td>' +
                    '<td>' + escaparHtml(textoODash(orden.id_pedido)) + '</td>' +
                    '<td><span class="cli-badge ' + claseEstado(orden.status) + '">' + escaparHtml(etiquetaEstado(orden.status)) + '</span></td>' +
                    '<td class="cli-num">' + (parseInt(orden.articulos, 10) || 0) + '</td>' +
                    '<td class="cli-num">' + escaparHtml(formatearMoneda(orden.total)) + '</td>' +
                    '<td>' + escaparHtml(textoODash(orden.sucursal_nombre)) + '</td>' +
                    '</tr>';
            }).join('');
        }

        function abrirFicha(id) {
            var clienteId = parseInt(id, 10) || 0;
            if (clienteId <= 0) return;

            var resumenFila = null;
            for (var i = 0; i < FILAS.length; i++) {
                if (parseInt(FILAS[i].id, 10) === clienteId) {
                    resumenFila = FILAS[i];
                    break;
                }
            }

            fichaSolicitada = clienteId;

            document.getElementById('fichaTitulo').textContent = resumenFila ? textoODash(resumenFila.nombre) : 'Ficha del cliente';
            document.getElementById('fichaSubtitulo').textContent = resumenFila ? 'Cédula ' + textoODash(resumenFila.cedula) : 'Cargando datos…';
            document.getElementById('fichaCedula').textContent = resumenFila ? textoODash(resumenFila.cedula) : '—';
            document.getElementById('fichaNombre').textContent = resumenFila ? textoODash(resumenFila.nombre) : '—';
            document.getElementById('fichaTelefono').textContent = resumenFila ? textoODash(resumenFila.telefono) : '—';
            document.getElementById('fichaSucursal').textContent = resumenFila ? textoODash(resumenFila.sucursal_nombre) : '—';
            document.getElementById('fichaCompras').textContent = resumenFila ? String(parseInt(resumenFila.compras_count, 10) || 0) : '—';
            document.getElementById('fichaTotal').textContent = resumenFila ? formatearMoneda(resumenFila.total_gastado) : '—';
            document.getElementById('fichaUltima').textContent = resumenFila && resumenFila.ultima_compra
                ? formatearFecha(resumenFila.ultima_compra)
                : '—';
            document.getElementById('fichaHistInfo').textContent = '';
            document.getElementById('fichaHistorial').innerHTML =
                '<tr><td colspan="7" class="cli-empty">Cargando historial…</td></tr>';

            var overlay = document.getElementById('modalFicha');
            overlay.classList.add('abierto');
            overlay.setAttribute('aria-hidden', 'false');
            document.body.classList.add('cli-modal-abierto');

            pedir('obtener', { id: clienteId }).then(function(respuesta) {
                if (fichaSolicitada !== clienteId) return;
                var data = respuesta.data || {};
                pintarFicha(data.cliente || {}, data.historial || []);
            }).catch(function(error) {
                if (fichaSolicitada !== clienteId) return;
                document.getElementById('fichaHistInfo').textContent = 'Error';
                document.getElementById('fichaHistorial').innerHTML =
                    '<tr><td colspan="7" class="cli-empty cli-error">' +
                    '<i class="bi bi-exclamation-triangle"></i> ' +
                    escaparHtml(error && error.message ? error.message : 'No se pudo cargar la ficha.') +
                    '</td></tr>';
            });
        }

        function cerrarFicha() {
            var overlay = document.getElementById('modalFicha');
            if (!overlay || !overlay.classList.contains('abierto')) return;
            overlay.classList.remove('abierto');
            overlay.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('cli-modal-abierto');
            fichaSolicitada = 0;
        }

        document.getElementById('formFiltros').addEventListener('submit', function(evento) {
            evento.preventDefault();
            cargarClientes();
        });

        document.getElementById('btnLimpiar').addEventListener('click', function() {
            document.getElementById('formFiltros').reset();
            cargarClientes();
        });

        document.getElementById('btnRecargar').addEventListener('click', function() {
            cargarClientes();
        });

        document.getElementById('btnAnterior').addEventListener('click', function() {
            if (paginaActual > 1) {
                paginaActual--;
                pintarTabla();
            }
        });

        document.getElementById('btnSiguiente').addEventListener('click', function() {
            var paginas = Math.max(1, Math.ceil(FILAS.length / PAGINA_TAM));
            if (paginaActual < paginas) {
                paginaActual++;
                pintarTabla();
            }
        });

        document.getElementById('tablaClientes').addEventListener('click', function(evento) {
            var boton = evento.target.closest ? evento.target.closest('button[data-cliente]') : null;
            if (!boton) return;
            abrirFicha(boton.getAttribute('data-cliente'));
        });

        document.getElementById('modalFicha').addEventListener('click', function(evento) {
            if (evento.target === this) cerrarFicha();
        });

        document.addEventListener('keydown', function(evento) {
            if (evento.key === 'Escape') cerrarFicha();
        });

        (function() {
            var cont = document.getElementById('nombre_pagina');
            if (!cont) return;
            cont.innerHTML = '<div class="mb-2">' +
                '<h3 style="font-size:18px;color:var(--dash-text);font-weight:700;letter-spacing:-0.3px;margin:0;">Clientes</h3>' +
                '<p style="color:var(--dash-text-muted);margin:0;font-size:13px;">Cartera, compras e historial</p>' +
                '</div>';
        })();

        cargarClientes();
    </script>
</body>

</html>
