<?php
/**
 * Kardex — movimientos de inventario y cuadre de una sucursal.
 *
 * Pantalla de solo lectura: el listado paginado (50 por página) y el cuadre
 * se obtienen de db/kardex_api.php.
 */

require_once('includes/requires.php');
require_once('../../configurar/auth.php');
require_once('../../configurar/inventario_repo.php');
require_once('../../configurar/stock_kardex.php');

$bss_id = (int) $_SESSION['bss_id'];
$usuario_id = (int) $_SESSION['id'];

auth_exigir($conexion, $bss_id, $usuario_id, 'stock', 'ver', false);

$topnav = topnav();

/**
 * Escapa un valor para mostrarlo como texto en el HTML.
 */
function kardex_esc(mixed $valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

// Sucursales del negocio para los filtros y el cuadre.
$kxSucursales = [];
$stmtSucursales = $conexion->prepare(
    'SELECT `id`, `nombre`
     FROM `sucursales`
     WHERE `bss_id` = ?
     ORDER BY `principal` DESC, `nombre` ASC, `id` ASC'
);
if ($stmtSucursales) {
    $stmtSucursales->bind_param('i', $bss_id);
    $stmtSucursales->execute();
    $resSucursales = $stmtSucursales->get_result();
    while ($fila = $resSucursales->fetch_assoc()) {
        $kxSucursales[] = [
            'id' => (int) $fila['id'],
            'nombre' => trim((string) ($fila['nombre'] ?? '')),
        ];
    }
    $stmtSucursales->close();
}

$kxTipos = kardex_tipos();
$kxSucursalSesion = (int) ($_SESSION['sucursal'] ?? 0);

$kxCuadreSucursal = $kxSucursalSesion;
if ($kxCuadreSucursal <= 0 && $kxSucursales !== []) {
    $kxCuadreSucursal = (int) $kxSucursales[0]['id'];
}
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <title>Kardex — Inventario</title>
    <?php require_once('includes/headers.php'); ?>
    <style>
        .kx-page {
            padding: 24px;
        }

        .kx-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
            margin-bottom: 22px;
        }

        .kx-header h2 {
            font-size: 1.35rem;
            font-weight: 600;
            color: var(--dash-text);
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 0;
        }

        .kx-header h2 i {
            color: var(--dash-mint);
        }

        .kx-header p {
            margin: 6px 0 0;
            font-size: 0.82rem;
            color: var(--dash-text-muted);
            max-width: 640px;
        }

        .kx-alerta {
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

        .kx-alerta-exito {
            background: rgba(34, 150, 90, 0.1);
            border-color: rgba(34, 150, 90, 0.3);
            color: #1c7c4c;
        }

        .kx-alerta-error {
            background: rgba(179, 38, 30, 0.08);
            border-color: rgba(179, 38, 30, 0.3);
            color: var(--dash-danger, #B3261E);
        }

        .kx-card {
            background: var(--dash-card);
            border: 1px solid var(--dash-border);
            border-radius: 12px;
            margin-bottom: 18px;
            overflow: hidden;
        }

        .kx-filtros {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            align-items: flex-end;
            padding: 18px 20px;
        }

        .kx-campo {
            display: flex;
            flex-direction: column;
            gap: 6px;
            flex: 1 1 150px;
            min-width: 140px;
        }

        .kx-campo-q {
            flex: 1.5 1 200px;
        }

        .kx-campo label {
            margin: 0;
            font-size: 0.7rem;
            font-weight: 600;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            color: var(--dash-text-muted);
        }

        .kx-input,
        .kx-select {
            width: 100%;
            background: var(--dash-bg);
            border: 1px solid var(--dash-border);
            color: var(--dash-text);
            border-radius: 8px;
            padding: 8px 12px;
            font-size: 0.85rem;
            height: 38px;
        }

        .kx-select {
            appearance: none;
            -webkit-appearance: none;
            background-image: linear-gradient(45deg, transparent 50%, var(--dash-text-muted) 50%),
                linear-gradient(135deg, var(--dash-text-muted) 50%, transparent 50%);
            background-position: calc(100% - 18px) 16px, calc(100% - 13px) 16px;
            background-size: 5px 5px, 5px 5px;
            background-repeat: no-repeat;
            padding-right: 32px;
        }

        .kx-select option {
            background: var(--dash-card);
            color: var(--dash-text);
        }

        .kx-input:focus,
        .kx-select:focus {
            outline: none;
            border-color: var(--dash-mint);
            box-shadow: 0 0 0 3px var(--dash-mint-dim);
        }

        .kx-input::placeholder {
            color: var(--dash-text-muted);
            opacity: 0.7;
        }

        .kx-acciones {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            padding-bottom: 1px;
        }

        .kx-tabla-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            padding: 16px 20px;
            border-bottom: 1px solid var(--dash-border);
        }

        .kx-tabla-head h3 {
            font-size: 0.9rem;
            font-weight: 600;
            color: var(--dash-text);
            margin: 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .kx-tabla-head h3 i {
            color: var(--dash-mint);
        }

        .kx-nota-head {
            font-size: 0.76rem;
            color: var(--dash-text-muted);
        }

        .kx-info {
            font-size: 0.78rem;
            color: var(--dash-text-muted);
        }

        .kx-table-wrap {
            overflow-x: auto;
        }

        .kx-table {
            width: 100%;
            border-collapse: collapse;
        }

        .kx-table thead th {
            background: rgba(255, 255, 255, 0.02);
            border-bottom: 1px solid var(--dash-border);
            color: var(--dash-text-muted);
            font-size: 0.68rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            padding: 11px 14px;
            white-space: nowrap;
            text-align: left;
        }

        .kx-table tbody td {
            padding: 11px 14px;
            border-bottom: 1px solid var(--dash-border);
            color: var(--dash-text);
            font-size: 0.83rem;
            vertical-align: middle;
        }

        .kx-table tbody tr:last-child td {
            border-bottom: none;
        }

        .kx-table tbody tr:hover {
            background: var(--dash-mint-glow);
        }

        .kx-fecha,
        .kx-num {
            white-space: nowrap;
            font-variant-numeric: tabular-nums;
        }

        .kx-producto {
            font-weight: 600;
            min-width: 150px;
            overflow-wrap: anywhere;
        }

        .kx-muted {
            color: var(--dash-text-muted);
        }

        .kx-tipo {
            display: inline-block;
            padding: 3px 9px;
            border-radius: 999px;
            border: 1px solid var(--dash-border);
            background: rgba(255, 255, 255, 0.03);
            color: var(--dash-text);
            font-size: 0.68rem;
            font-weight: 700;
            letter-spacing: 0.03em;
            white-space: nowrap;
        }

        .kx-tipo-entrada,
        .kx-tipo-devolucion {
            background: rgba(34, 150, 90, 0.12);
            border-color: rgba(34, 150, 90, 0.28);
            color: #1c7c4c;
        }

        .kx-tipo-salida,
        .kx-tipo-venta,
        .kx-tipo-merma {
            background: rgba(179, 38, 30, 0.1);
            border-color: rgba(179, 38, 30, 0.25);
            color: var(--dash-danger, #B3261E);
        }

        .kx-tipo-ajuste {
            background: rgba(214, 140, 0, 0.14);
            border-color: rgba(214, 140, 0, 0.3);
            color: #a56500;
        }

        .kx-tipo-transferencia,
        .kx-tipo-reserva,
        .kx-tipo-liberacion {
            background: rgba(38, 108, 179, 0.1);
            border-color: rgba(38, 108, 179, 0.25);
            color: #266cb3;
        }

        .kx-positivo {
            color: #1c7c4c;
            font-weight: 700;
            white-space: nowrap;
        }

        .kx-negativo {
            color: var(--dash-danger, #B3261E);
            font-weight: 700;
            white-space: nowrap;
        }

        .kx-cero {
            color: var(--dash-text-muted);
            white-space: nowrap;
        }

        .kx-notas {
            display: inline-block;
            max-width: 220px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            vertical-align: middle;
            color: var(--dash-text-muted);
        }

        .kx-empty {
            text-align: center !important;
            padding: 42px 16px !important;
            color: var(--dash-text-muted) !important;
            font-size: 0.88rem !important;
        }

        .kx-empty i {
            display: block;
            font-size: 1.8rem;
            opacity: 0.45;
            margin-bottom: 8px;
        }

        .kx-pie {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            padding: 14px 20px;
            border-top: 1px solid var(--dash-border);
        }

        .kx-pagina-info {
            font-size: 0.78rem;
            color: var(--dash-text-muted);
        }

        .kx-paginacion {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .kx-pagina-actual {
            font-size: 0.78rem;
            color: var(--dash-text-muted);
            white-space: nowrap;
        }

        /* Cuadre */
        .kx-cuadre-controles {
            display: flex;
            align-items: flex-end;
            gap: 12px;
            flex-wrap: wrap;
            padding: 18px 20px 0;
        }

        .kx-cuadre-controles .kx-campo {
            flex: 0 1 260px;
        }

        .kx-resumen {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            padding: 18px 20px 4px;
        }

        .kx-stat {
            background: var(--dash-bg);
            border: 1px solid var(--dash-border);
            border-radius: 10px;
            padding: 12px 14px;
        }

        .kx-stat-label {
            display: block;
            font-size: 0.68rem;
            font-weight: 600;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            color: var(--dash-text-muted);
            margin-bottom: 3px;
        }

        .kx-stat-valor {
            font-size: 1.2rem;
            font-weight: 700;
            color: var(--dash-text);
            line-height: 1.15;
        }

        .kx-cuadre-tabla {
            padding-top: 14px;
        }

        @media (max-width: 767px) {
            .kx-page {
                padding: 16px;
            }

            .kx-campo,
            .kx-campo-q {
                flex: 1 1 100%;
            }

            .kx-resumen {
                grid-template-columns: 1fr;
            }

            .kx-pie {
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
                <div class="kx-page">
                    <div class="kx-header">
                        <div>
                            <h2><i class="bi bi-arrow-left-right"></i> Kardex</h2>
                            <p>Historial de entradas, salidas y ajustes de inventario del negocio. Consulta de solo lectura.</p>
                        </div>
                        <button type="button" class="btn btn-outline-secondary" id="btnActualizarKardex">
                            <i class="bi bi-arrow-clockwise"></i> Actualizar
                        </button>
                    </div>

                    <div id="kxMensaje" class="kx-alerta" role="status" aria-live="polite"></div>

                    <div class="kx-card">
                        <form id="formKardex" class="kx-filtros" autocomplete="off">
                            <div class="kx-campo">
                                <label for="kxSucursal">Sucursal</label>
                                <select id="kxSucursal" name="sucursal_id" class="kx-select">
                                    <option value="">Todas</option>
                                    <?php foreach ($kxSucursales as $kxSucursal): ?>
                                        <option value="<?php echo (int) $kxSucursal['id']; ?>"
                                            <?php echo ((int) $kxSucursal['id'] === $kxSucursalSesion) ? 'selected' : ''; ?>>
                                            <?php echo kardex_esc($kxSucursal['nombre'] !== '' ? $kxSucursal['nombre'] : 'Sucursal #' . (int) $kxSucursal['id']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="kx-campo kx-campo-q">
                                <label for="kxQ">Producto</label>
                                <input type="search" id="kxQ" name="q" class="kx-input" maxlength="100"
                                    placeholder="Nombre del producto…">
                            </div>

                            <div class="kx-campo">
                                <label for="kxTipo">Tipo</label>
                                <select id="kxTipo" name="tipo" class="kx-select">
                                    <option value="">Todos</option>
                                    <?php foreach ($kxTipos as $kxTipo): ?>
                                        <option value="<?php echo kardex_esc($kxTipo); ?>">
                                            <?php echo kardex_esc(ucfirst(strtolower($kxTipo))); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="kx-campo">
                                <label for="kxDesde">Desde</label>
                                <input type="date" id="kxDesde" name="desde" class="kx-input">
                            </div>

                            <div class="kx-campo">
                                <label for="kxHasta">Hasta</label>
                                <input type="date" id="kxHasta" name="hasta" class="kx-input">
                            </div>

                            <div class="kx-campo">
                                <label for="kxReferencia">Referencia</label>
                                <input type="search" id="kxReferencia" name="referencia" class="kx-input" maxlength="30"
                                    placeholder="Tipo o ID…">
                            </div>

                            <div class="kx-acciones">
                                <button type="submit" class="btn btn-success">
                                    <i class="bi bi-funnel"></i> Filtrar
                                </button>
                                <button type="button" class="btn btn-outline-secondary" id="btnLimpiarKardex">
                                    <i class="bi bi-x-circle"></i> Limpiar
                                </button>
                            </div>
                        </form>
                    </div>

                    <div class="kx-card">
                        <div class="kx-tabla-head">
                            <h3><i class="bi bi-list-ul"></i> Movimientos</h3>
                            <span class="kx-info" id="kxInfoMovimientos" aria-live="polite">Cargando…</span>
                        </div>

                        <div class="kx-table-wrap">
                            <table class="kx-table">
                                <thead>
                                    <tr>
                                        <th>Fecha</th>
                                        <th>Producto</th>
                                        <th>Variante</th>
                                        <th>Sucursal</th>
                                        <th>Tipo</th>
                                        <th>Cantidad</th>
                                        <th>Stock anterior</th>
                                        <th>Stock nuevo</th>
                                        <th>Usuario</th>
                                        <th>Referencia</th>
                                        <th>Notas</th>
                                    </tr>
                                </thead>
                                <tbody id="kxTablaMovimientos">
                                    <tr>
                                        <td colspan="11" class="kx-empty">
                                            <i class="bi bi-hourglass-split"></i> Cargando movimientos…
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="kx-pie">
                            <span class="kx-pagina-info" id="kxInfoPagina" aria-live="polite"></span>
                            <div class="kx-paginacion">
                                <button type="button" class="btn btn-outline-secondary btn-sm" id="kxAnterior" disabled>
                                    <i class="bi bi-chevron-left"></i> Anterior
                                </button>
                                <span class="kx-pagina-actual" id="kxPaginaActual">Página 1 de 1</span>
                                <button type="button" class="btn btn-outline-secondary btn-sm" id="kxSiguiente" disabled>
                                    Siguiente <i class="bi bi-chevron-right"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="kx-card">
                        <div class="kx-tabla-head">
                            <h3><i class="bi bi-clipboard-check"></i> Cuadre de inventario</h3>
                            <span class="kx-nota-head">Stock actual contra la suma de movimientos sin variante.</span>
                        </div>

                        <div class="kx-cuadre-controles">
                            <div class="kx-campo">
                                <label for="kxCuadreSucursal">Sucursal</label>
                                <select id="kxCuadreSucursal" class="kx-select">
                                    <?php if ($kxSucursales === []): ?>
                                        <option value="">Sin sucursales</option>
                                    <?php else: ?>
                                        <?php foreach ($kxSucursales as $kxSucursal): ?>
                                            <option value="<?php echo (int) $kxSucursal['id']; ?>"
                                                <?php echo ((int) $kxSucursal['id'] === $kxCuadreSucursal) ? 'selected' : ''; ?>>
                                                <?php echo kardex_esc($kxSucursal['nombre'] !== '' ? $kxSucursal['nombre'] : 'Sucursal #' . (int) $kxSucursal['id']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </select>
                            </div>
                            <button type="button" class="btn btn-outline-secondary" id="btnCuadre" style="margin-bottom: 1px;">
                                <i class="bi bi-calculator"></i> Ejecutar cuadre
                            </button>
                        </div>

                        <div class="kx-resumen">
                            <div class="kx-stat">
                                <span class="kx-stat-label">Productos evaluados</span>
                                <div class="kx-stat-valor" id="kxCuadreProductos">0</div>
                            </div>
                            <div class="kx-stat">
                                <span class="kx-stat-label">Con diferencia</span>
                                <div class="kx-stat-valor" id="kxCuadreDiferencias">0</div>
                            </div>
                            <div class="kx-stat">
                                <span class="kx-stat-label">Diferencia total</span>
                                <div class="kx-stat-valor" id="kxCuadreTotal">0</div>
                            </div>
                        </div>

                        <div class="kx-table-wrap kx-cuadre-tabla">
                            <table class="kx-table">
                                <thead>
                                    <tr>
                                        <th>Producto</th>
                                        <th>Stock</th>
                                        <th>Movimientos</th>
                                        <th>Diferencia</th>
                                    </tr>
                                </thead>
                                <tbody id="kxTablaCuadre">
                                    <tr>
                                        <td colspan="4" class="kx-empty">
                                            <i class="bi bi-clipboard-data"></i> Ejecuta el cuadre para comparar el stock con el kardex.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        var API_KARDEX = 'db/kardex_api.php';
        var KX_POR_PAGINA = 50;
        var kxPaginaActual = 1;
        var kxTotalPaginas = 1;
        var kxTotalMovimientos = 0;

        function kxEsc(texto) {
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

        function kxFormato(valor) {
            var numero = Number(valor);
            if (!isFinite(numero)) return '—';
            return numero.toLocaleString('es-VE', {
                minimumFractionDigits: 0,
                maximumFractionDigits: 4
            });
        }

        function kxFormatoNulo(valor) {
            if (valor === null || valor === undefined || valor === '') return '—';
            return kxFormato(valor);
        }

        function kxFecha(valor) {
            if (!valor) return '—';
            var texto = String(valor);
            if (/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(texto)) {
                return texto.substring(8, 10) + '/' + texto.substring(5, 7) + '/' + texto.substring(0, 4) +
                    ' ' + texto.substring(11, 16);
            }
            return texto;
        }

        function kxMensaje(tipo, texto) {
            var caja = document.getElementById('kxMensaje');
            if (!caja) return;
            caja.className = 'kx-alerta ' + (tipo === 'exito' ? 'kx-alerta-exito' : 'kx-alerta-error');
            caja.textContent = String(texto == null ? '' : texto);
            caja.style.display = 'flex';

            if (kxMensaje._temporizador) {
                clearTimeout(kxMensaje._temporizador);
                kxMensaje._temporizador = null;
            }
            if (tipo === 'exito') {
                kxMensaje._temporizador = setTimeout(function() {
                    caja.style.display = 'none';
                }, 6000);
            }
        }

        function kxPedir(action, datos) {
            var params = new URLSearchParams();
            params.set('action', action);
            Object.keys(datos || {}).forEach(function(clave) {
                var valor = datos[clave];
                if (valor !== undefined && valor !== null && String(valor) !== '') {
                    params.set(clave, String(valor));
                }
            });

            return fetch(API_KARDEX + '?' + params.toString(), {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json'
                }
            }).then(function(res) {
                return res.text().then(function(texto) {
                    var data = null;
                    try {
                        data = JSON.parse(texto);
                    } catch (e) {
                        data = null;
                    }

                    if (!res.ok || !data || data.ok !== true) {
                        var msg = (data && data.msg) ? data.msg : 'No se pudo consultar el kardex (HTTP ' + res.status + ').';
                        throw new Error(msg);
                    }
                    return data;
                });
            });
        }

        function kxReferencia(fila) {
            var tipo = fila.referencia_tipo ? String(fila.referencia_tipo) : '';
            var id = (fila.referencia_id === null || fila.referencia_id === undefined) ? '' : String(fila.referencia_id);
            if (tipo !== '' && id !== '') return tipo + ' #' + id;
            if (tipo !== '') return tipo;
            if (id !== '') return '#' + id;
            return '—';
        }

        function kxCantidad(valor) {
            var numero = Number(valor);
            if (!isFinite(numero)) return '<span class="kx-cero">—</span>';
            var clase = numero > 0 ? 'kx-positivo' : (numero < 0 ? 'kx-negativo' : 'kx-cero');
            var signo = numero > 0 ? '+' : '';
            return '<span class="' + clase + '">' + signo + kxFormato(numero) + '</span>';
        }

        function kxPintarMovimientos(filas) {
            var tbody = document.getElementById('kxTablaMovimientos');
            if (!filas.length) {
                tbody.innerHTML = '<tr><td colspan="11" class="kx-empty">' +
                    '<i class="bi bi-inbox"></i> No hay movimientos con los filtros actuales.</td></tr>';
                return;
            }

            tbody.innerHTML = filas.map(function(fila) {
                var tipo = String(fila.tipo || '');
                var claseTipo = tipo.toLowerCase().replace(/[^a-z_]/g, '');
                var referencia = kxReferencia(fila);
                var notas = fila.notas ? String(fila.notas) : '';

                return '<tr>' +
                    '<td class="kx-fecha">' + kxEsc(kxFecha(fila.creado)) + '</td>' +
                    '<td class="kx-producto">' + kxEsc(fila.producto || '—') + '</td>' +
                    '<td>' + kxEsc(fila.variante || '—') + '</td>' +
                    '<td>' + kxEsc(fila.sucursal || '—') + '</td>' +
                    '<td><span class="kx-tipo kx-tipo-' + claseTipo + '">' + kxEsc(tipo) + '</span></td>' +
                    '<td class="kx-num">' + kxCantidad(fila.cantidad) + '</td>' +
                    '<td class="kx-num">' + kxFormatoNulo(fila.stock_anterior) + '</td>' +
                    '<td class="kx-num">' + kxFormatoNulo(fila.stock_nuevo) + '</td>' +
                    '<td>' + kxEsc(fila.usuario || '—') + '</td>' +
                    '<td>' + kxEsc(referencia) + '</td>' +
                    '<td>' + (notas !== ''
                        ? '<span class="kx-notas" title="' + kxEsc(notas) + '">' + kxEsc(notas) + '</span>'
                        : '<span class="kx-muted">—</span>') + '</td>' +
                    '</tr>';
            }).join('');
        }

        function kxActualizarPaginacion() {
            var desde = kxTotalMovimientos === 0 ? 0 : ((kxPaginaActual - 1) * KX_POR_PAGINA) + 1;
            var hasta = Math.min(kxPaginaActual * KX_POR_PAGINA, kxTotalMovimientos);

            document.getElementById('kxInfoPagina').textContent = kxTotalMovimientos === 0
                ? 'Sin movimientos'
                : 'Mostrando ' + desde + '–' + hasta + ' de ' + kxTotalMovimientos + ' movimiento(s)';
            document.getElementById('kxPaginaActual').textContent =
                'Página ' + kxPaginaActual + ' de ' + kxTotalPaginas;

            document.getElementById('kxAnterior').disabled = kxPaginaActual <= 1;
            document.getElementById('kxSiguiente').disabled = kxPaginaActual >= kxTotalPaginas;
        }

        function kxFiltrosFormulario() {
            return {
                sucursal_id: document.getElementById('kxSucursal').value,
                q: document.getElementById('kxQ').value.trim(),
                tipo: document.getElementById('kxTipo').value,
                desde: document.getElementById('kxDesde').value,
                hasta: document.getElementById('kxHasta').value,
                referencia: document.getElementById('kxReferencia').value.trim()
            };
        }

        function kxCargar(pagina) {
            if (!isFinite(pagina) || pagina < 1) pagina = 1;

            var datos = kxFiltrosFormulario();
            datos.pagina = pagina;

            var tbody = document.getElementById('kxTablaMovimientos');
            document.getElementById('kxAnterior').disabled = true;
            document.getElementById('kxSiguiente').disabled = true;
            document.getElementById('kxInfoMovimientos').textContent = 'Cargando…';
            tbody.innerHTML = '<tr><td colspan="11" class="kx-empty">' +
                '<i class="bi bi-hourglass-split"></i> Cargando movimientos…</td></tr>';

            kxPedir('listar', datos).then(function(res) {
                var data = res.data || {};
                kxPaginaActual = parseInt(data.pagina, 10) || 1;
                kxTotalPaginas = parseInt(data.paginas, 10) || 1;
                kxTotalMovimientos = parseInt(data.total, 10) || 0;

                var filas = Array.isArray(data.filas) ? data.filas : [];
                kxPintarMovimientos(filas);
                kxActualizarPaginacion();

                document.getElementById('kxInfoMovimientos').textContent =
                    kxTotalMovimientos === 0
                    ? 'Sin registros'
                    : kxTotalMovimientos + ' movimiento(s) registrados';
                kxMensaje('exito', res.msg || 'Kardex actualizado.');
            }).catch(function(err) {
                kxPaginaActual = 1;
                kxTotalPaginas = 1;
                kxTotalMovimientos = 0;
                tbody.innerHTML = '<tr><td colspan="11" class="kx-empty">' +
                    '<i class="bi bi-exclamation-triangle"></i> No se pudieron cargar los movimientos.</td></tr>';
                document.getElementById('kxInfoMovimientos').textContent = 'Error';
                kxActualizarPaginacion();
                kxMensaje('error', (err && err.message) ? err.message : 'No se pudo consultar el kardex.');
            });
        }

        function kxPintarCuadre(filas, resumen) {
            var tbody = document.getElementById('kxTablaCuadre');

            document.getElementById('kxCuadreProductos').textContent =
                String(parseInt(resumen && resumen.productos, 10) || 0);
            document.getElementById('kxCuadreDiferencias').textContent =
                String(parseInt(resumen && resumen.con_diferencia, 10) || 0);
            document.getElementById('kxCuadreTotal').textContent =
                kxFormato((resumen && resumen.diferencia_total !== undefined) ? resumen.diferencia_total : 0);

            if (!filas.length) {
                tbody.innerHTML = '<tr><td colspan="4" class="kx-empty">' +
                    '<i class="bi bi-check2-circle"></i> Sin diferencias: el stock coincide con el kardex.</td></tr>';
                return;
            }

            tbody.innerHTML = filas.map(function(fila) {
                var diferencia = Number(fila.diferencia) || 0;
                var clase = diferencia > 0 ? 'kx-positivo' : (diferencia < 0 ? 'kx-negativo' : 'kx-cero');
                var signo = diferencia > 0 ? '+' : '';

                return '<tr>' +
                    '<td class="kx-producto">' + kxEsc(fila.producto || '—') + '</td>' +
                    '<td class="kx-num">' + kxFormatoNulo(fila.stock) + '</td>' +
                    '<td class="kx-num">' + kxFormatoNulo(fila.movimientos) + '</td>' +
                    '<td class="kx-num"><span class="' + clase + '">' + signo + kxFormato(diferencia) + '</span></td>' +
                    '</tr>';
            }).join('');
        }

        function kxCuadre() {
            var select = document.getElementById('kxCuadreSucursal');
            var sucursal = select ? select.value : '';
            if (!sucursal) {
                kxMensaje('error', 'Selecciona una sucursal para ejecutar el cuadre.');
                return;
            }

            var boton = document.getElementById('btnCuadre');
            var tbody = document.getElementById('kxTablaCuadre');
            if (boton) boton.disabled = true;
            if (tbody) {
                tbody.innerHTML = '<tr><td colspan="4" class="kx-empty">' +
                    '<i class="bi bi-hourglass-split"></i> Calculando cuadre…</td></tr>';
            }

            kxPedir('cuadre', {
                sucursal_id: sucursal
            }).then(function(res) {
                var data = res.data || {};
                kxPintarCuadre(
                    Array.isArray(data.filas) ? data.filas : [],
                    data.resumen || {}
                );
                kxMensaje('exito', res.msg || 'Cuadre calculado.');
            }).catch(function(err) {
                kxPintarCuadre([], {});
                kxMensaje('error', (err && err.message) ? err.message : 'No se pudo calcular el cuadre.');
            }).finally(function() {
                if (boton) boton.disabled = false;
            });
        }

        document.getElementById('formKardex').addEventListener('submit', function(e) {
            e.preventDefault();
            kxCargar(1);
        });

        document.getElementById('btnActualizarKardex').addEventListener('click', function() {
            kxCargar(kxPaginaActual);
        });

        document.getElementById('btnLimpiarKardex').addEventListener('click', function() {
            document.getElementById('formKardex').reset();
            document.getElementById('kxSucursal').value = '';
            document.getElementById('kxQ').value = '';
            document.getElementById('kxTipo').value = '';
            document.getElementById('kxDesde').value = '';
            document.getElementById('kxHasta').value = '';
            document.getElementById('kxReferencia').value = '';
            kxCargar(1);
        });

        document.getElementById('kxAnterior').addEventListener('click', function() {
            if (kxPaginaActual > 1) kxCargar(kxPaginaActual - 1);
        });

        document.getElementById('kxSiguiente').addEventListener('click', function() {
            if (kxPaginaActual < kxTotalPaginas) kxCargar(kxPaginaActual + 1);
        });

        document.getElementById('btnCuadre').addEventListener('click', kxCuadre);

        (function() {
            var cont = document.getElementById('nombre_pagina');
            if (!cont) return;
            cont.innerHTML = '<div class="mb-2">' +
                '<h3 style="font-size:18px;color:var(--dash-text);font-weight:700;letter-spacing:-0.3px;margin:0;">Kardex</h3>' +
                '<p style="color:var(--dash-text-muted);margin:0;font-size:13px;">Movimientos y cuadre de inventario</p>' +
                '</div>';
        })();

        kxCargar(1);
    </script>
</body>

</html>
