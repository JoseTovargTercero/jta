<?php
require_once('includes/requires.php');
require_once('../../configurar/auth.php');
require_once('../../configurar/csrf.php');
require_once('../../configurar/auditoria.php');
require_once('../../configurar/transferencias_repo.php');

$topnav = topnav();

$bss_id     = (int) $_SESSION['bss_id'];
$usuario_id = (int) $_SESSION['id'];

auth_exigir($conexion, $bss_id, $usuario_id, 'stock', 'ver', false);

$puede_transferir = auth_puede($conexion, $bss_id, $usuario_id, 'stock', 'transferir');
$sucursalSesion   = (int) ($_SESSION['sucursal'] ?? 0);
$estados          = transferencias_estados();
$etiquetasEstado  = [
    'SOLICITADA' => 'Solicitada',
    'APROBADA'   => 'Aprobada',
    'RECIBIDA'   => 'Recibida',
    'ANULADA'    => 'Anulada',
];

$sucursales = [];
$stmtSucursales = $conexion->prepare(
    'SELECT `id`, `nombre`
     FROM `sucursales`
     WHERE `bss_id` = ?
     ORDER BY `principal` DESC, `nombre` ASC, `id` ASC'
);
if ($stmtSucursales) {
    $stmtSucursales->bind_param('i', $bss_id);
    $stmtSucursales->execute();
    $sucursales = $stmtSucursales->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmtSucursales->close();
}

/**
 * Escapa un valor para HTML o atributos.
 */
function transferencias_esc(mixed $valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <title>Transferencias — JTA</title>
    <?php require_once('includes/headers.php'); ?>
    <style>
        .transf-page {
            padding: 24px;
            max-width: 1320px;
        }

        .transf-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
            margin-bottom: 22px;
        }

        .transf-header h2 {
            font-size: 1.35rem;
            font-weight: 600;
            color: var(--dash-text);
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 0;
        }

        .transf-header h2 i {
            color: var(--dash-mint);
        }

        .transf-header p {
            margin: 6px 0 0;
            font-size: 0.82rem;
            color: var(--dash-text-muted);
            max-width: 720px;
        }

        .transf-alerta {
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

        .transf-alerta-exito {
            background: rgba(34, 150, 90, 0.1);
            border-color: rgba(34, 150, 90, 0.3);
            color: #1c7c4c;
        }

        .transf-alerta-error {
            background: rgba(179, 38, 30, 0.08);
            border-color: rgba(179, 38, 30, 0.3);
            color: var(--dash-danger, #B3261E);
        }

        .transf-card {
            background: var(--dash-card);
            border: 1px solid var(--dash-border);
            border-radius: 14px;
            padding: 20px 22px;
            margin-bottom: 20px;
        }

        .transf-card-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 16px;
            flex-wrap: wrap;
        }

        .transf-card-head h3 {
            font-size: 0.95rem;
            font-weight: 600;
            color: var(--dash-text);
            margin: 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .transf-card-head h3 i {
            color: var(--dash-mint);
        }

        .transf-conteo {
            font-size: 0.72rem;
            font-weight: 600;
            color: var(--dash-mint);
            background: rgba(163, 10, 18, 0.08);
            border-radius: 99px;
            padding: 3px 10px;
        }

        .transf-filtros {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
            gap: 12px;
            align-items: end;
        }

        .transf-field {
            display: flex;
            flex-direction: column;
            gap: 6px;
            margin-bottom: 14px;
        }

        .transf-field > label {
            font-size: 0.72rem;
            font-weight: 600;
            color: var(--dash-text-muted);
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .transf-field .req {
            color: var(--dash-mint);
        }

        .transf-input,
        .transf-select,
        .transf-textarea {
            width: 100%;
            background: var(--dash-bg);
            border: 1px solid var(--dash-border);
            color: var(--dash-text);
            border-radius: 8px;
            padding: 9px 12px;
            font-size: 0.86rem;
            font-family: inherit;
        }

        .transf-select {
            min-height: 38px;
        }

        .transf-input:focus,
        .transf-select:focus,
        .transf-textarea:focus {
            outline: none;
            border-color: var(--dash-mint);
            box-shadow: 0 0 0 3px rgba(163, 10, 18, 0.12);
        }

        .transf-textarea {
            resize: vertical;
            min-height: 64px;
        }

        .transf-filtros-botones {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-bottom: 14px;
        }

        .transf-table-wrap {
            overflow-x: auto;
        }

        .transf-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.82rem;
        }

        .transf-table th {
            text-align: left;
            padding: 0 12px 10px;
            color: var(--dash-text-muted);
            font-size: 0.68rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            border-bottom: 1px solid var(--dash-border);
            white-space: nowrap;
        }

        .transf-table td {
            padding: 12px;
            border-bottom: 1px solid var(--dash-border);
            color: var(--dash-text);
            vertical-align: middle;
        }

        .transf-table tr:last-child td {
            border-bottom: none;
        }

        .transf-numero {
            font-weight: 700;
            white-space: nowrap;
        }

        .transf-notas {
            display: block;
            color: var(--dash-text-muted);
            font-size: 0.72rem;
            max-width: 250px;
            margin-top: 3px;
            overflow-wrap: anywhere;
        }

        .transf-sucursal {
            display: block;
            max-width: 190px;
            overflow-wrap: anywhere;
        }

        .transf-flecha {
            color: var(--dash-mint);
            margin-right: 4px;
        }

        .transf-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 10px;
            border-radius: 99px;
            font-size: 0.7rem;
            font-weight: 700;
            white-space: nowrap;
        }

        .transf-badge.solicitada {
            background: rgba(191, 122, 8, 0.13);
            color: #9a6507;
        }

        .transf-badge.aprobada {
            background: rgba(25, 98, 182, 0.12);
            color: #165c9f;
        }

        .transf-badge.recibida {
            background: rgba(34, 150, 90, 0.12);
            color: #1c7c4c;
        }

        .transf-badge.anulada {
            background: rgba(120, 120, 120, 0.14);
            color: #6b625c;
        }

        .transf-acciones {
            display: flex;
            gap: 6px;
            flex-wrap: wrap;
        }

        .transf-acciones .btn {
            white-space: nowrap;
        }

        .transf-empty {
            text-align: center;
            padding: 34px 16px;
            color: var(--dash-text-muted);
            font-size: 0.84rem;
        }

        .transf-empty i {
            display: block;
            font-size: 1.8rem;
            opacity: 0.45;
            margin-bottom: 8px;
        }

        .transf-hint {
            margin: 14px 0 0;
            font-size: 0.75rem;
            color: var(--dash-text-muted);
            display: flex;
            align-items: flex-start;
            gap: 6px;
        }

        .transf-hint i {
            color: var(--dash-mint);
            margin-top: 1px;
        }

        .transf-modal-overlay {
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

        .transf-modal-overlay.abierto {
            display: flex;
        }

        .transf-modal {
            width: 100%;
            max-width: 780px;
            margin: auto;
            background: var(--dash-card);
            border: 1px solid var(--dash-border);
            border-radius: 14px;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.3);
            color: var(--dash-text);
        }

        .transf-modal.ancho {
            max-width: 940px;
        }

        .transf-modal-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            padding: 18px 22px;
            border-bottom: 1px solid var(--dash-border);
        }

        .transf-modal-head h3 {
            font-size: 1.02rem;
            font-weight: 600;
            margin: 0;
            color: var(--dash-text);
        }

        .transf-modal-head p {
            margin: 4px 0 0;
            font-size: 0.75rem;
            color: var(--dash-text-muted);
        }

        .transf-cerrar {
            border: none;
            background: transparent;
            color: var(--dash-text-muted);
            font-size: 1.5rem;
            line-height: 1;
            cursor: pointer;
            padding: 0 4px;
        }

        .transf-cerrar:hover {
            color: var(--dash-mint);
        }

        .transf-modal-body {
            padding: 20px 22px;
        }

        .transf-modal-foot {
            display: flex;
            justify-content: flex-end;
            gap: 8px;
            padding: 14px 22px;
            border-top: 1px solid var(--dash-border);
            flex-wrap: wrap;
        }

        .transf-form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px;
        }

        .transf-buscador {
            position: relative;
        }

        .transf-resultados {
            display: none;
            position: absolute;
            top: calc(100% + 4px);
            left: 0;
            right: 0;
            max-height: 230px;
            overflow-y: auto;
            background: var(--dash-card);
            border: 1px solid var(--dash-border);
            border-radius: 10px;
            box-shadow: 0 12px 28px rgba(0, 0, 0, 0.22);
            z-index: 20;
        }

        .transf-resultado {
            display: block;
            width: 100%;
            text-align: left;
            border: none;
            border-bottom: 1px solid var(--dash-border);
            background: transparent;
            color: var(--dash-text);
            padding: 9px 12px;
            cursor: pointer;
            font-size: 0.83rem;
        }

        .transf-resultado:last-child {
            border-bottom: none;
        }

        .transf-resultado:hover {
            background: rgba(163, 10, 18, 0.07);
        }

        .transf-resultado small {
            display: block;
            color: var(--dash-text-muted);
            font-size: 0.71rem;
            margin-top: 2px;
        }

        .transf-resultado-vacio {
            padding: 12px;
            font-size: 0.8rem;
            color: var(--dash-text-muted);
        }

        .transf-sel-producto {
            display: none;
            align-items: center;
            gap: 8px;
            margin: 0 0 12px;
            padding: 9px 12px;
            border-radius: 9px;
            background: rgba(34, 150, 90, 0.09);
            border: 1px solid rgba(34, 150, 90, 0.25);
            color: #1c7c4c;
            font-size: 0.82rem;
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        .transf-constructor {
            border-top: 1px solid var(--dash-border);
            margin-top: 4px;
            padding-top: 16px;
        }

        .transf-constructor h4 {
            font-size: 0.84rem;
            font-weight: 700;
            margin: 0 0 4px;
            color: var(--dash-text);
        }

        .transf-constructor p {
            margin: 0 0 14px;
            font-size: 0.74rem;
            color: var(--dash-text-muted);
        }

        .transf-agregar-grid {
            display: grid;
            grid-template-columns: minmax(150px, 1fr) 130px auto;
            gap: 10px;
            align-items: end;
        }

        .transf-items-wrap {
            overflow-x: auto;
            margin-top: 14px;
        }

        .transf-items-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.8rem;
        }

        .transf-items-table th,
        .transf-items-table td {
            padding: 8px 10px;
            border-bottom: 1px solid var(--dash-border);
            text-align: left;
        }

        .transf-items-table th {
            color: var(--dash-text-muted);
            font-size: 0.67rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            white-space: nowrap;
        }

        .transf-items-table td {
            color: var(--dash-text);
            vertical-align: middle;
        }

        .transf-items-vacio {
            text-align: center;
            color: var(--dash-text-muted);
            padding: 18px 10px !important;
        }

        .transf-quitar {
            border: none;
            background: transparent;
            color: var(--dash-danger, #B3261E);
            cursor: pointer;
            font-size: 1rem;
            padding: 2px 5px;
        }

        .transf-ver-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
            gap: 12px;
            margin-bottom: 18px;
        }

        .transf-ver-dato {
            background: var(--dash-bg);
            border: 1px solid var(--dash-border);
            border-radius: 9px;
            padding: 10px 12px;
            min-width: 0;
        }

        .transf-ver-dato span {
            display: block;
            font-size: 0.66rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--dash-text-muted);
            margin-bottom: 4px;
        }

        .transf-ver-dato strong {
            display: block;
            font-size: 0.84rem;
            color: var(--dash-text);
            overflow-wrap: anywhere;
        }

        .transf-ver-notas {
            white-space: pre-line;
            overflow-wrap: anywhere;
        }

        .transf-ver-total {
            margin: 12px 0 0;
            text-align: right;
            font-size: 0.82rem;
            color: var(--dash-text-muted);
        }

        .transf-ver-total strong {
            color: var(--dash-text);
        }

        body.transf-modal-abierto {
            overflow: hidden;
        }

        @media (max-width: 760px) {
            .transf-page {
                padding: 16px;
            }

            .transf-card {
                padding: 16px;
            }

            .transf-form-grid,
            .transf-agregar-grid {
                grid-template-columns: 1fr;
            }

            .transf-table th:nth-child(7),
            .transf-table td:nth-child(7) {
                display: none;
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
                <div class="transf-page">
                    <div class="transf-header">
                        <div>
                            <h2><i class="bi bi-arrow-left-right"></i> Transferencias de stock</h2>
                            <p>Solicita, aprueba y recibe mercadería entre sucursales del negocio. Al recibir se descuenta del origen y se suma al destino.</p>
                        </div>
                        <?php if ($puede_transferir): ?>
                            <button type="button" class="btn btn-success" onclick="transfAbrirNueva()">
                                <i class="bi bi-plus-lg"></i> Nueva transferencia
                            </button>
                        <?php endif; ?>
                    </div>

                    <div id="transfMensaje" class="transf-alerta" role="status" aria-live="polite"></div>

                    <div class="transf-card">
                        <div class="transf-card-head">
                            <h3><i class="bi bi-funnel"></i> Filtros</h3>
                        </div>
                        <form id="formFiltrosTransferencias" autocomplete="off">
                            <div class="transf-filtros">
                                <div class="transf-field">
                                    <label for="filtroEstado">Estado</label>
                                    <select id="filtroEstado" class="transf-select">
                                        <option value="">Todos</option>
                                        <?php foreach ($estados as $estado): ?>
                                            <option value="<?php echo transferencias_esc($estado); ?>"><?php echo transferencias_esc($etiquetasEstado[$estado] ?? $estado); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="transf-field">
                                    <label for="filtroOrigen">Sucursal origen</label>
                                    <select id="filtroOrigen" class="transf-select">
                                        <option value="">Todas</option>
                                        <?php foreach ($sucursales as $sucursal): ?>
                                            <option value="<?php echo (int) $sucursal['id']; ?>"><?php echo transferencias_esc($sucursal['nombre']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="transf-field">
                                    <label for="filtroDestino">Sucursal destino</label>
                                    <select id="filtroDestino" class="transf-select">
                                        <option value="">Todas</option>
                                        <?php foreach ($sucursales as $sucursal): ?>
                                            <option value="<?php echo (int) $sucursal['id']; ?>"><?php echo transferencias_esc($sucursal['nombre']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="transf-field">
                                    <label for="filtroTexto">Texto</label>
                                    <input type="search" id="filtroTexto" class="transf-input" maxlength="100" placeholder="Buscar en notas…">
                                </div>
                            </div>
                            <div class="transf-filtros-botones">
                                <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-search"></i> Filtrar</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" id="transfLimpiarFiltros"><i class="bi bi-x-circle"></i> Limpiar</button>
                            </div>
                        </form>
                    </div>

                    <div class="transf-card">
                        <div class="transf-card-head">
                            <h3><i class="bi bi-list-ul"></i> Transferencias <span class="transf-conteo" id="transfConteo">0</span></h3>
                            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="transfCargar()">
                                <i class="bi bi-arrow-clockwise"></i> Actualizar
                            </button>
                        </div>
                        <div class="transf-table-wrap">
                            <table class="transf-table">
                                <thead>
                                    <tr>
                                        <th>Número</th>
                                        <th>Origen</th>
                                        <th>Destino</th>
                                        <th>Estado</th>
                                        <th>Ítems</th>
                                        <th>Unidades</th>
                                        <th>Fecha</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody id="transfTbody">
                                    <tr>
                                        <td colspan="8" class="transf-empty"><i class="bi bi-hourglass-split"></i> Cargando transferencias…</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <p class="transf-hint">
                            <i class="bi bi-info-circle"></i>
                            El stock solo se mueve al recibir una transferencia aprobada. Anular una transferencia recibida no está permitido en esta versión.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php if ($puede_transferir): ?>
        <div class="transf-modal-overlay" id="transfModalNueva" aria-hidden="true">
            <div class="transf-modal ancho" role="dialog" aria-modal="true" aria-labelledby="transfNuevaTitulo">
                <div class="transf-modal-head">
                    <div>
                        <h3 id="transfNuevaTitulo">Nueva transferencia</h3>
                        <p>Se crea en estado Solicitada. Después deberá aprobarse y recibirse.</p>
                    </div>
                    <button type="button" class="transf-cerrar" onclick="transfCerrarNueva()" aria-label="Cerrar">&times;</button>
                </div>

                <form id="formTransferencia" autocomplete="off">
                    <div class="transf-modal-body">
                        <div class="transf-form-grid">
                            <div class="transf-field">
                                <label for="transfOrigen">Sucursal origen <span class="req">*</span></label>
                                <select id="transfOrigen" class="transf-select" required>
                                    <option value="">Selecciona el origen</option>
                                    <?php foreach ($sucursales as $sucursal): ?>
                                        <option value="<?php echo (int) $sucursal['id']; ?>"<?php echo ((int) $sucursal['id'] === $sucursalSesion) ? ' selected' : ''; ?>><?php echo transferencias_esc($sucursal['nombre']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="transf-field">
                                <label for="transfDestino">Sucursal destino <span class="req">*</span></label>
                                <select id="transfDestino" class="transf-select" required>
                                    <option value="">Selecciona el destino</option>
                                    <?php foreach ($sucursales as $sucursal): ?>
                                        <option value="<?php echo (int) $sucursal['id']; ?>"><?php echo transferencias_esc($sucursal['nombre']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="transf-field">
                            <label for="transfNotas">Notas</label>
                            <textarea id="transfNotas" class="transf-textarea" maxlength="255" rows="2" placeholder="Motivo o referencia de la transferencia (opcional)"></textarea>
                        </div>

                        <div class="transf-constructor">
                            <h4>Ítems de la transferencia</h4>
                            <p>Busca un producto, elige la variante si aplica, indica la cantidad y agrégalo.</p>

                            <div class="transf-field transf-buscador">
                                <label for="transfProductoBusqueda">Producto <span class="req">*</span></label>
                                <input type="search" id="transfProductoBusqueda" class="transf-input" placeholder="Escribe el nombre o código de barras…" autocomplete="off">
                                <div class="transf-resultados" id="transfProductosResultados"></div>
                            </div>

                            <div class="transf-sel-producto" id="transfProductoSelWrap">
                                <i class="bi bi-check2-circle"></i>
                                <span id="transfProductoSel"></span>
                            </div>

                            <div class="transf-agregar-grid">
                                <div class="transf-field" id="transfVarianteWrap" style="display:none;">
                                    <label for="transfVariante">Variante</label>
                                    <select id="transfVariante" class="transf-select"></select>
                                </div>
                                <div class="transf-field">
                                    <label for="transfCantidad">Cantidad <span class="req">*</span></label>
                                    <input type="number" id="transfCantidad" class="transf-input" min="0.0001" step="0.0001" value="1">
                                </div>
                                <div class="transf-field">
                                    <label>&nbsp;</label>
                                    <button type="button" class="btn btn-outline-secondary" onclick="transfAgregarItem()">
                                        <i class="bi bi-plus-lg"></i> Agregar
                                    </button>
                                </div>
                            </div>

                            <div class="transf-items-wrap">
                                <table class="transf-items-table">
                                    <thead>
                                        <tr>
                                            <th>Producto</th>
                                            <th>Variante</th>
                                            <th>Cantidad</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody id="transfItemsTbody">
                                        <tr>
                                            <td colspan="4" class="transf-items-vacio">Aún no hay ítems agregados.</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="transf-modal-foot">
                        <button type="button" class="btn btn-outline-secondary" onclick="transfCerrarNueva()">Cancelar</button>
                        <button type="submit" class="btn btn-success" id="transfBtnCrear">
                            <i class="bi bi-check2"></i> Crear transferencia
                        </button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <div class="transf-modal-overlay" id="transfModalVer" aria-hidden="true">
        <div class="transf-modal ancho" role="dialog" aria-modal="true" aria-labelledby="transfVerTitulo">
            <div class="transf-modal-head">
                <div>
                    <h3 id="transfVerTitulo">Transferencia</h3>
                    <p>Detalle de la cabecera y sus ítems.</p>
                </div>
                <button type="button" class="transf-cerrar" onclick="transfCerrarVer()" aria-label="Cerrar">&times;</button>
            </div>
            <div class="transf-modal-body" id="transfVerContenido">
                <div class="transf-empty"><i class="bi bi-hourglass-split"></i> Cargando detalle…</div>
            </div>
            <div class="transf-modal-foot">
                <button type="button" class="btn btn-outline-secondary" onclick="transfCerrarVer()">Cerrar</button>
            </div>
        </div>
    </div>

    <script>
        var API_TRANSFERENCIAS = 'db/transferencias_api.php';
        var CSRF_TOKEN = <?php echo json_encode(csrf_token()); ?>;
        var PUEDE_TRANSFERIR = <?php echo $puede_transferir ? 'true' : 'false'; ?>;
        var TRANSFERENCIAS = [];
        var ITEMS_TRANSFERENCIA = [];
        var PRODUCTO_ACTUAL = null;
        var PRODUCTOS_BUSQUEDA = [];
        var VARIANTES_ACTUALES = [];
        var BUSQUEDA_TIMER = null;

        function transfEscapar(texto) {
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

        function transfMensaje(tipo, texto) {
            var caja = document.getElementById('transfMensaje');
            if (!caja) return;

            caja.className = 'transf-alerta ' + (tipo === 'exito' ? 'transf-alerta-exito' : 'transf-alerta-error');
            caja.textContent = String(texto == null ? '' : texto);
            caja.style.display = 'flex';

            if (transfMensaje._temporizador) {
                clearTimeout(transfMensaje._temporizador);
                transfMensaje._temporizador = null;
            }
            if (tipo === 'exito') {
                transfMensaje._temporizador = setTimeout(function() {
                    caja.style.display = 'none';
                }, 7000);
            }
        }

        function transfPedir(action, datos, metodo) {
            metodo = (metodo || 'GET').toUpperCase();
            var url = API_TRANSFERENCIAS;
            var opciones = {
                method: metodo,
                credentials: 'same-origin',
                headers: {
                    'X-CSRF-Token': CSRF_TOKEN
                }
            };

            if (metodo === 'GET') {
                var params = new URLSearchParams();
                params.append('action', action);
                Object.keys(datos || {}).forEach(function(clave) {
                    var valor = datos[clave];
                    if (valor !== undefined && valor !== null) {
                        params.append(clave, valor);
                    }
                });
                url += '?' + params.toString();
            } else {
                var fd = new FormData();
                fd.append('action', action);
                fd.append('csrf_token', CSRF_TOKEN);
                Object.keys(datos || {}).forEach(function(clave) {
                    var valor = datos[clave];
                    if (valor !== undefined && valor !== null) {
                        fd.append(clave, valor);
                    }
                });
                opciones.body = fd;
            }

            return fetch(url, opciones).then(function(res) {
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
            }).catch(function(err) {
                transfMensaje('error', (err && err.message) ? err.message : 'No se pudo conectar con el servidor.');
                throw err;
            });
        }

        function transfFecha(valor) {
            if (!valor) return '—';
            var texto = String(valor).replace('T', ' ');
            return texto.length >= 16 ? texto.substring(0, 16) : texto;
        }

        function transfCantidad(valor) {
            var numero = parseFloat(valor);
            if (!isFinite(numero)) return '0';
            return numero.toLocaleString('es-ES', {
                maximumFractionDigits: 4
            });
        }

        function transfBadge(estado) {
            var mapa = {
                SOLICITADA: ['solicitada', 'Solicitada'],
                APROBADA: ['aprobada', 'Aprobada'],
                RECIBIDA: ['recibida', 'Recibida'],
                ANULADA: ['anulada', 'Anulada']
            };
            var item = mapa[estado] || ['anulada', estado || '—'];
            return '<span class="transf-badge ' + item[0] + '">' + transfEscapar(item[1]) + '</span>';
        }

        function transfBuscar(id) {
            var buscado = parseInt(id, 10) || 0;
            for (var i = 0; i < TRANSFERENCIAS.length; i++) {
                if (parseInt(TRANSFERENCIAS[i].id, 10) === buscado) return TRANSFERENCIAS[i];
            }
            return null;
        }

        function transfPintarListado(filas) {
            var tbody = document.getElementById('transfTbody');
            var conteo = document.getElementById('transfConteo');
            if (conteo) conteo.textContent = String(filas.length);

            if (!tbody) return;

            if (!filas.length) {
                tbody.innerHTML = '<tr><td colspan="8" class="transf-empty"><i class="bi bi-inboxes"></i> No hay transferencias con los filtros seleccionados.</td></tr>';
                return;
            }

            tbody.innerHTML = filas.map(function(t) {
                var id = parseInt(t.id, 10) || 0;
                var estado = String(t.estado || '');
                var acciones = '<button type="button" class="btn btn-outline-secondary btn-sm" onclick="transfVer(' + id + ')"><i class="bi bi-eye"></i> Ver</button>';

                if (PUEDE_TRANSFERIR) {
                    if (estado === 'SOLICITADA') {
                        acciones += '<button type="button" class="btn btn-success btn-sm" onclick="transfAccion(' + id + ', \'aprobar\')"><i class="bi bi-check2-circle"></i> Aprobar</button>';
                    }
                    if (estado === 'APROBADA') {
                        acciones += '<button type="button" class="btn btn-primary btn-sm" onclick="transfAccion(' + id + ', \'recibir\')"><i class="bi bi-box-arrow-in-down"></i> Recibir</button>';
                    }
                    if (estado === 'SOLICITADA' || estado === 'APROBADA') {
                        acciones += '<button type="button" class="btn btn-outline-danger btn-sm" onclick="transfAccion(' + id + ', \'anular\')"><i class="bi bi-x-circle"></i> Anular</button>';
                    }
                }

                var notas = t.notas ? '<span class="transf-notas">' + transfEscapar(t.notas) + '</span>' : '';

                return '<tr>' +
                    '<td><span class="transf-numero">#' + id + '</span>' + notas + '</td>' +
                    '<td><span class="transf-sucursal">' + transfEscapar(t.origen_nombre || '—') + '</span></td>' +
                    '<td><span class="transf-sucursal"><i class="bi bi-arrow-right transf-flecha"></i>' + transfEscapar(t.destino_nombre || '—') + '</span></td>' +
                    '<td>' + transfBadge(estado) + '</td>' +
                    '<td class="transf-num">' + (parseInt(t.item_count, 10) || 0) + '</td>' +
                    '<td class="transf-num">' + transfCantidad(t.total_unidades) + '</td>' +
                    '<td>' + transfEscapar(transfFecha(t.creado)) + '</td>' +
                    '<td><div class="transf-acciones">' + acciones + '</div></td>' +
                    '</tr>';
            }).join('');
        }

        function transfCargar() {
            var tbody = document.getElementById('transfTbody');
            if (tbody) {
                tbody.innerHTML = '<tr><td colspan="8" class="transf-empty"><i class="bi bi-hourglass-split"></i> Cargando transferencias…</td></tr>';
            }

            var filtros = {
                estado: document.getElementById('filtroEstado').value,
                origen: document.getElementById('filtroOrigen').value,
                destino: document.getElementById('filtroDestino').value,
                q: document.getElementById('filtroTexto').value.trim()
            };

            transfPedir('listar', filtros, 'GET').then(function(res) {
                var data = res.data || {};
                TRANSFERENCIAS = Array.isArray(data.filas) ? data.filas : [];
                transfPintarListado(TRANSFERENCIAS);
            }).catch(function() {
                if (tbody) {
                    tbody.innerHTML = '<tr><td colspan="8" class="transf-empty"><i class="bi bi-exclamation-triangle"></i> No se pudieron cargar las transferencias.</td></tr>';
                }
            });
        }

        function transfSincronizarBody() {
            var abierto = document.querySelector('.transf-modal-overlay.abierto');
            document.body.classList.toggle('transf-modal-abierto', !!abierto);
        }

        function transfLimpiarConstructor() {
            ITEMS_TRANSFERENCIA = [];
            PRODUCTO_ACTUAL = null;
            PRODUCTOS_BUSQUEDA = [];
            VARIANTES_ACTUALES = [];
            if (BUSQUEDA_TIMER) {
                clearTimeout(BUSQUEDA_TIMER);
                BUSQUEDA_TIMER = null;
            }

            var busqueda = document.getElementById('transfProductoBusqueda');
            if (busqueda) busqueda.value = '';
            var resultados = document.getElementById('transfProductosResultados');
            if (resultados) {
                resultados.innerHTML = '';
                resultados.style.display = 'none';
            }
            var selWrap = document.getElementById('transfProductoSelWrap');
            if (selWrap) selWrap.style.display = 'none';
            var varianteWrap = document.getElementById('transfVarianteWrap');
            if (varianteWrap) varianteWrap.style.display = 'none';
            var variante = document.getElementById('transfVariante');
            if (variante) variante.innerHTML = '';
            var cantidad = document.getElementById('transfCantidad');
            if (cantidad) cantidad.value = '1';
            transfPintarItems();
        }

        function transfAbrirNueva() {
            if (!PUEDE_TRANSFERIR) return;

            var form = document.getElementById('formTransferencia');
            if (!form) return;
            form.reset();
            transfLimpiarConstructor();

            var overlay = document.getElementById('transfModalNueva');
            overlay.classList.add('abierto');
            overlay.setAttribute('aria-hidden', 'false');
            transfSincronizarBody();

            setTimeout(function() {
                var campo = document.getElementById('transfProductoBusqueda');
                if (campo) campo.focus();
            }, 50);
        }

        function transfCerrarNueva() {
            var overlay = document.getElementById('transfModalNueva');
            if (!overlay) return;
            overlay.classList.remove('abierto');
            overlay.setAttribute('aria-hidden', 'true');
            transfSincronizarBody();
            var boton = document.getElementById('transfBtnCrear');
            if (boton) boton.disabled = false;
        }

        function transfAbrirVer() {
            var overlay = document.getElementById('transfModalVer');
            overlay.classList.add('abierto');
            overlay.setAttribute('aria-hidden', 'false');
            transfSincronizarBody();
        }

        function transfCerrarVer() {
            var overlay = document.getElementById('transfModalVer');
            if (!overlay) return;
            overlay.classList.remove('abierto');
            overlay.setAttribute('aria-hidden', 'true');
            transfSincronizarBody();
        }

        function transfPintarResultados(productos) {
            var caja = document.getElementById('transfProductosResultados');
            if (!caja) return;

            if (!productos.length) {
                caja.innerHTML = '<div class="transf-resultado-vacio">Sin coincidencias.</div>';
                caja.style.display = 'block';
                return;
            }

            caja.innerHTML = productos.map(function(p) {
                var id = parseInt(p.id, 10) || 0;
                var codigo = p.codigo_barras ? '<small>Código: ' + transfEscapar(p.codigo_barras) + '</small>' : '';
                return '<button type="button" class="transf-resultado" onclick="transfElegirProducto(' + id + ')">' +
                    transfEscapar(p.nombre || ('Producto #' + id)) + codigo +
                    '</button>';
            }).join('');
            caja.style.display = 'block';
        }

        function transfBuscarProductos() {
            var campo = document.getElementById('transfProductoBusqueda');
            if (!campo) return;
            var q = campo.value.trim();
            if (q === '') {
                PRODUCTOS_BUSQUEDA = [];
                var caja = document.getElementById('transfProductosResultados');
                if (caja) {
                    caja.innerHTML = '';
                    caja.style.display = 'none';
                }
                return;
            }

            transfPedir('buscar_productos', {
                q: q
            }, 'GET').then(function(res) {
                var data = res.data || {};
                PRODUCTOS_BUSQUEDA = Array.isArray(data.productos) ? data.productos : [];
                transfPintarResultados(PRODUCTOS_BUSQUEDA);
            }).catch(function() {
                // transfPedir ya mostró el motivo.
            });
        }

        function transfEtiquetaVariante(variante) {
            var partes = [];
            if (variante.talla) partes.push('Talla ' + variante.talla);
            if (variante.color) partes.push('Color ' + variante.color);
            if (!partes.length) partes.push('Variante #' + variante.id);
            if (variante.codigo_barras) partes.push('Cód. ' + variante.codigo_barras);
            return partes.join(' · ');
        }

        function transfElegirProducto(id) {
            var producto = null;
            var buscado = parseInt(id, 10) || 0;
            for (var i = 0; i < PRODUCTOS_BUSQUEDA.length; i++) {
                if (parseInt(PRODUCTOS_BUSQUEDA[i].id, 10) === buscado) {
                    producto = PRODUCTOS_BUSQUEDA[i];
                    break;
                }
            }
            if (!producto) return;

            PRODUCTO_ACTUAL = producto;
            VARIANTES_ACTUALES = [];

            var nombre = producto.nombre || ('Producto #' + buscado);
            document.getElementById('transfProductoBusqueda').value = nombre;
            document.getElementById('transfProductoSel').textContent = 'Producto seleccionado: ' + nombre;
            document.getElementById('transfProductoSelWrap').style.display = 'flex';

            var caja = document.getElementById('transfProductosResultados');
            caja.innerHTML = '';
            caja.style.display = 'none';

            var wrap = document.getElementById('transfVarianteWrap');
            var select = document.getElementById('transfVariante');
            wrap.style.display = 'none';
            select.innerHTML = '';

            transfPedir('variantes', {
                producto_id: buscado
            }, 'GET').then(function(res) {
                if (!PRODUCTO_ACTUAL || parseInt(PRODUCTO_ACTUAL.id, 10) !== buscado) return;

                var data = res.data || {};
                VARIANTES_ACTUALES = Array.isArray(data.variantes) ? data.variantes : [];

                var html = '<option value="0">Producto base (sin variante)</option>';
                VARIANTES_ACTUALES.forEach(function(variante) {
                    var idVariante = parseInt(variante.id, 10) || 0;
                    if (idVariante <= 0) return;
                    html += '<option value="' + idVariante + '">' + transfEscapar(transfEtiquetaVariante(variante)) + '</option>';
                });
                select.innerHTML = html;

                if (VARIANTES_ACTUALES.length) {
                    wrap.style.display = 'flex';
                }
            }).catch(function() {
                // Sin variantes disponibles se mantiene el producto base.
            });
        }

        function transfPintarItems() {
            var tbody = document.getElementById('transfItemsTbody');
            if (!tbody) return;

            if (!ITEMS_TRANSFERENCIA.length) {
                tbody.innerHTML = '<tr><td colspan="4" class="transf-items-vacio">Aún no hay ítems agregados.</td></tr>';
                return;
            }

            tbody.innerHTML = ITEMS_TRANSFERENCIA.map(function(item, indice) {
                return '<tr>' +
                    '<td>' + transfEscapar(item.producto_nombre) + '</td>' +
                    '<td>' + transfEscapar(item.variante_texto) + '</td>' +
                    '<td class="transf-num">' + transfCantidad(item.cantidad) + '</td>' +
                    '<td><button type="button" class="transf-quitar" title="Quitar ítem" onclick="transfQuitarItem(' + indice + ')"><i class="bi bi-trash"></i></button></td>' +
                    '</tr>';
            }).join('');
        }

        function transfAgregarItem() {
            if (!PRODUCTO_ACTUAL) {
                transfMensaje('error', 'Selecciona un producto antes de agregar el ítem.');
                return;
            }

            var campoCantidad = document.getElementById('transfCantidad');
            var cantidad = parseFloat(String(campoCantidad.value).replace(',', '.'));
            if (!isFinite(cantidad) || cantidad <= 0) {
                transfMensaje('error', 'La cantidad debe ser mayor que cero.');
                campoCantidad.focus();
                return;
            }
            cantidad = Math.round(cantidad * 10000) / 10000;

            var selectVariante = document.getElementById('transfVariante');
            var variacionId = parseInt(selectVariante.value, 10) || 0;
            var varianteTexto = 'Sin variante';
            if (variacionId > 0) {
                for (var i = 0; i < VARIANTES_ACTUALES.length; i++) {
                    if (parseInt(VARIANTES_ACTUALES[i].id, 10) === variacionId) {
                        varianteTexto = transfEtiquetaVariante(VARIANTES_ACTUALES[i]);
                        break;
                    }
                }
            }

            var productoId = parseInt(PRODUCTO_ACTUAL.id, 10) || 0;
            var existente = null;
            for (var j = 0; j < ITEMS_TRANSFERENCIA.length; j++) {
                if (parseInt(ITEMS_TRANSFERENCIA[j].producto_id, 10) === productoId &&
                    parseInt(ITEMS_TRANSFERENCIA[j].variacion_id, 10) === variacionId) {
                    existente = ITEMS_TRANSFERENCIA[j];
                    break;
                }
            }

            if (existente) {
                existente.cantidad = Math.round((existente.cantidad + cantidad) * 10000) / 10000;
            } else {
                ITEMS_TRANSFERENCIA.push({
                    producto_id: productoId,
                    variacion_id: variacionId,
                    cantidad: cantidad,
                    producto_nombre: PRODUCTO_ACTUAL.nombre || ('Producto #' + productoId),
                    variante_texto: varianteTexto
                });
            }

            transfPintarItems();

            PRODUCTO_ACTUAL = null;
            VARIANTES_ACTUALES = [];
            document.getElementById('transfProductoBusqueda').value = '';
            document.getElementById('transfProductoSelWrap').style.display = 'none';
            var wrap = document.getElementById('transfVarianteWrap');
            if (wrap) wrap.style.display = 'none';
            var select = document.getElementById('transfVariante');
            if (select) select.innerHTML = '';
            campoCantidad.value = '1';
            document.getElementById('transfProductoBusqueda').focus();
        }

        function transfQuitarItem(indice) {
            var posicion = parseInt(indice, 10);
            if (!isFinite(posicion) || posicion < 0 || posicion >= ITEMS_TRANSFERENCIA.length) return;
            ITEMS_TRANSFERENCIA.splice(posicion, 1);
            transfPintarItems();
        }

        function transfVer(id) {
            transfPedir('obtener', {
                id: parseInt(id, 10) || 0
            }, 'GET').then(function(res) {
                var data = res.data || {};
                var t = data.transferencia;
                if (!t) throw new Error('No se encontró la transferencia.');

                var items = Array.isArray(t.items) ? t.items : [];
                var filas = items.map(function(item) {
                    var variante = [];
                    if (item.talla) variante.push('Talla ' + item.talla);
                    if (item.color) variante.push('Color ' + item.color);
                    if ((parseInt(item.variacion_id, 10) || 0) > 0 && !variante.length) {
                        variante.push('Variante #' + item.variacion_id);
                    }
                    return '<tr>' +
                        '<td>' + transfEscapar(item.producto_nombre || ('Producto #' + item.producto_id)) + '</td>' +
                        '<td>' + transfEscapar(variante.length ? variante.join(' · ') : 'Sin variante') + '</td>' +
                        '<td class="transf-num">' + transfCantidad(item.cantidad) + '</td>' +
                        '</tr>';
                }).join('');

                var contenido = '<div class="transf-ver-grid">' +
                    '<div class="transf-ver-dato"><span>Número</span><strong>#' + (parseInt(t.id, 10) || 0) + '</strong></div>' +
                    '<div class="transf-ver-dato"><span>Estado</span><strong>' + transfBadge(t.estado) + '</strong></div>' +
                    '<div class="transf-ver-dato"><span>Origen</span><strong>' + transfEscapar(t.origen_nombre || '—') + '</strong></div>' +
                    '<div class="transf-ver-dato"><span>Destino</span><strong>' + transfEscapar(t.destino_nombre || '—') + '</strong></div>' +
                    '<div class="transf-ver-dato"><span>Creada</span><strong>' + transfEscapar(transfFecha(t.creado)) + '</strong></div>' +
                    '<div class="transf-ver-dato"><span>Solicitada por</span><strong>' + (t.solicitado_por ? 'Usuario #' + parseInt(t.solicitado_por, 10) : '—') + '</strong></div>' +
                    '<div class="transf-ver-dato"><span>Aprobada por</span><strong>' + (t.aprobado_por ? 'Usuario #' + parseInt(t.aprobado_por, 10) : '—') + '</strong></div>' +
                    '<div class="transf-ver-dato"><span>Recibida por</span><strong>' + (t.recibido_por ? 'Usuario #' + parseInt(t.recibido_por, 10) : '—') + '</strong></div>' +
                    '<div class="transf-ver-dato"><span>Notas</span><strong class="transf-ver-notas">' + transfEscapar(t.notas || '—') + '</strong></div>' +
                    '</div>' +
                    '<div class="transf-items-wrap">' +
                    '<table class="transf-items-table">' +
                    '<thead><tr><th>Producto</th><th>Variante</th><th>Cantidad</th></tr></thead>' +
                    '<tbody>' + (filas || '<tr><td colspan="3" class="transf-items-vacio">Sin ítems.</td></tr>') + '</tbody>' +
                    '</table>' +
                    '</div>' +
                    '<p class="transf-ver-total">Total de unidades: <strong>' + transfCantidad(t.total_unidades) + '</strong></p>';

                document.getElementById('transfVerTitulo').textContent = 'Transferencia #' + (parseInt(t.id, 10) || 0);
                document.getElementById('transfVerContenido').innerHTML = contenido;
                transfAbrirVer();
            }).catch(function() {
                // transfPedir ya mostró el motivo.
            });
        }

        function transfAccion(id, accion) {
            var t = transfBuscar(id);
            if (!t) {
                transfMensaje('error', 'No se encontró la transferencia seleccionada.');
                return;
            }

            var titulos = {
                aprobar: '¿Aprobar transferencia?',
                recibir: '¿Recibir transferencia?',
                anular: '¿Anular transferencia?'
            };
            var textos = {
                aprobar: 'Se aprobará la transferencia #' + id + '. Aún no se moverá stock.',
                recibir: 'Se moverá el stock del origen al destino y la transferencia quedará recibida.',
                anular: 'La transferencia #' + id + ' quedará anulada y no se moverá stock.'
            };

            var ejecutar = function() {
                transfPedir(accion, {
                    id: parseInt(id, 10) || 0
                }, 'POST').then(function(res) {
                    transfMensaje('exito', res.msg || 'Transferencia actualizada.');
                    transfCargar();
                }).catch(function() {
                    // transfPedir ya mostró el motivo.
                });
            };

            if (typeof Swal === 'undefined') {
                if (confirm(textos[accion] || ('¿Continuar con la acción sobre la transferencia #' + id + '?'))) {
                    ejecutar();
                }
                return;
            }

            Swal.fire({
                icon: accion === 'anular' ? 'warning' : 'question',
                title: titulos[accion] || 'Confirmar acción',
                text: textos[accion] || '',
                showCancelButton: true,
                confirmButtonText: 'Sí, continuar',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: accion === 'anular' ? '#B3261E' : '#0d6efd',
                background: '#FFFFFF',
                color: '#241A15'
            }).then(function(resultado) {
                if (resultado.isConfirmed) ejecutar();
            });
        }

        document.getElementById('formFiltrosTransferencias').addEventListener('submit', function(e) {
            e.preventDefault();
            transfCargar();
        });

        document.getElementById('transfLimpiarFiltros').addEventListener('click', function() {
            document.getElementById('formFiltrosTransferencias').reset();
            transfCargar();
        });

        var campoBusqueda = document.getElementById('transfProductoBusqueda');
        if (campoBusqueda) {
            campoBusqueda.addEventListener('input', function() {
                if (BUSQUEDA_TIMER) clearTimeout(BUSQUEDA_TIMER);
                BUSQUEDA_TIMER = setTimeout(transfBuscarProductos, 300);
            });
        }

        var formTransferencia = document.getElementById('formTransferencia');
        if (formTransferencia) {
            formTransferencia.addEventListener('submit', function(e) {
                e.preventDefault();
                if (!PUEDE_TRANSFERIR) return;

                var origen = parseInt(document.getElementById('transfOrigen').value, 10) || 0;
                var destino = parseInt(document.getElementById('transfDestino').value, 10) || 0;
                var notas = document.getElementById('transfNotas').value.trim();

                if (origen <= 0 || destino <= 0) {
                    transfMensaje('error', 'Selecciona la sucursal de origen y la de destino.');
                    return;
                }
                if (origen === destino) {
                    transfMensaje('error', 'El origen y el destino deben ser distintos.');
                    return;
                }
                if (!ITEMS_TRANSFERENCIA.length) {
                    transfMensaje('error', 'Agrega al menos un ítem a la transferencia.');
                    return;
                }
                if (notas.length > 255) {
                    transfMensaje('error', 'Las notas no pueden superar los 255 caracteres.');
                    return;
                }

                var items = ITEMS_TRANSFERENCIA.map(function(item) {
                    return {
                        producto_id: parseInt(item.producto_id, 10) || 0,
                        variacion_id: parseInt(item.variacion_id, 10) || 0,
                        cantidad: item.cantidad
                    };
                });

                var boton = document.getElementById('transfBtnCrear');
                boton.disabled = true;

                transfPedir('crear', {
                    origen: origen,
                    destino: destino,
                    notas: notas,
                    items: JSON.stringify(items)
                }, 'POST').then(function(res) {
                    transfMensaje('exito', res.msg || 'Transferencia creada.');
                    transfCerrarNueva();
                    transfCargar();
                }).catch(function() {
                    // transfPedir ya mostró el motivo.
                }).finally(function() {
                    boton.disabled = false;
                });
            });
        }

        var modalNueva = document.getElementById('transfModalNueva');
        if (modalNueva) {
            modalNueva.addEventListener('click', function(e) {
                if (e.target === this) transfCerrarNueva();
            });
        }

        document.getElementById('transfModalVer').addEventListener('click', function(e) {
            if (e.target === this) transfCerrarVer();
        });

        document.addEventListener('keydown', function(e) {
            if (e.key !== 'Escape') return;
            transfCerrarVer();
            transfCerrarNueva();
        });

        (function() {
            var cont = document.getElementById('nombre_pagina');
            if (!cont) return;
            cont.innerHTML = '<div class="mb-2">' +
                '<h3 style="font-size:18px;color:var(--dash-text);font-weight:700;letter-spacing:-0.3px;margin:0;">Transferencias de stock</h3>' +
                '<p style="color:var(--dash-text-muted);margin:0;font-size:13px;">Movimientos entre sucursales</p>' +
                '</div>';
        })();

        transfCargar();
    </script>
</body>

</html>
