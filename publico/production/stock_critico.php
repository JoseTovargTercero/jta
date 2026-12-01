<?php
/**
 * Stock crítico — productos y variantes por debajo de su umbral.
 *
 * Pantalla de solo lectura: la tabla y las tarjetas se cargan desde
 * db/stock_critico_api.php (acción listar), que también sincroniza las
 * alertas del negocio antes de responder.
 */

require_once('includes/requires.php');
require_once('../../configurar/auth.php');
require_once('../../configurar/inventario_repo.php');

$bss_id = (int) $_SESSION['bss_id'];
$usuario_id = (int) $_SESSION['id'];

auth_exigir($conexion, $bss_id, $usuario_id, 'stock', 'ver', false);

$topnav = topnav();

/**
 * Escapa un valor para mostrarlo como texto en el HTML.
 */
function stock_critico_esc(mixed $valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

// Sucursales del negocio para el filtro.
$scSucursales = [];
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
        $scSucursales[] = [
            'id' => (int) $fila['id'],
            'nombre' => trim((string) ($fila['nombre'] ?? '')),
        ];
    }
    $stmtSucursales->close();
}

$scSucursalSesion = (int) ($_SESSION['sucursal'] ?? 0);
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <title>Stock crítico — Inventario</title>
    <?php require_once('includes/headers.php'); ?>
    <style>
        .sc-page {
            padding: 24px;
        }

        .sc-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
            margin-bottom: 22px;
        }

        .sc-header h2 {
            font-size: 1.35rem;
            font-weight: 600;
            color: var(--dash-text);
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 0;
        }

        .sc-header h2 i {
            color: var(--dash-mint);
        }

        .sc-header p {
            margin: 6px 0 0;
            font-size: 0.82rem;
            color: var(--dash-text-muted);
            max-width: 640px;
        }

        .sc-alerta {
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

        .sc-alerta-exito {
            background: rgba(34, 150, 90, 0.1);
            border-color: rgba(34, 150, 90, 0.3);
            color: #1c7c4c;
        }

        .sc-alerta-error {
            background: rgba(179, 38, 30, 0.08);
            border-color: rgba(179, 38, 30, 0.3);
            color: var(--dash-danger, #B3261E);
        }

        .sc-resumen {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 18px;
        }

        .sc-stat {
            background: var(--dash-card);
            border: 1px solid var(--dash-border);
            border-radius: 12px;
            padding: 16px 18px;
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .sc-stat-icono {
            width: 42px;
            height: 42px;
            border-radius: 11px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            flex-shrink: 0;
        }

        .sc-stat-agotado .sc-stat-icono {
            background: rgba(179, 38, 30, 0.12);
            color: var(--dash-danger, #B3261E);
        }

        .sc-stat-critico .sc-stat-icono {
            background: rgba(214, 140, 0, 0.14);
            color: #b06d00;
        }

        .sc-stat-total .sc-stat-icono {
            background: rgba(163, 10, 18, 0.09);
            color: var(--dash-mint);
        }

        .sc-stat-label {
            display: block;
            font-size: 0.7rem;
            font-weight: 600;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            color: var(--dash-text-muted);
            margin-bottom: 2px;
        }

        .sc-stat-valor {
            font-size: 1.5rem;
            font-weight: 700;
            line-height: 1.1;
            color: var(--dash-text);
        }

        .sc-card {
            background: var(--dash-card);
            border: 1px solid var(--dash-border);
            border-radius: 12px;
            margin-bottom: 18px;
            overflow: hidden;
        }

        .sc-filtros {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            align-items: flex-end;
            padding: 18px 20px;
        }

        .sc-campo {
            display: flex;
            flex-direction: column;
            gap: 6px;
            flex: 1 1 160px;
            min-width: 150px;
        }

        .sc-campo-q {
            flex: 2 1 240px;
        }

        .sc-campo-check {
            flex: 0 0 auto;
            min-width: 140px;
            justify-content: flex-end;
        }

        .sc-campo > label:not(.sc-check) {
            margin: 0;
            font-size: 0.7rem;
            font-weight: 600;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            color: var(--dash-text-muted);
        }

        .sc-input,
        .sc-select {
            width: 100%;
            background: var(--dash-bg);
            border: 1px solid var(--dash-border);
            color: var(--dash-text);
            border-radius: 8px;
            padding: 8px 12px;
            font-size: 0.85rem;
            height: 38px;
        }

        .sc-select {
            appearance: none;
            -webkit-appearance: none;
            background-image: linear-gradient(45deg, transparent 50%, var(--dash-text-muted) 50%),
                linear-gradient(135deg, var(--dash-text-muted) 50%, transparent 50%);
            background-position: calc(100% - 18px) 16px, calc(100% - 13px) 16px;
            background-size: 5px 5px, 5px 5px;
            background-repeat: no-repeat;
            padding-right: 32px;
        }

        .sc-select option {
            background: var(--dash-card);
            color: var(--dash-text);
        }

        .sc-input:focus,
        .sc-select:focus {
            outline: none;
            border-color: var(--dash-mint);
            box-shadow: 0 0 0 3px var(--dash-mint-dim);
        }

        .sc-input::placeholder {
            color: var(--dash-text-muted);
            opacity: 0.7;
        }

        .sc-check {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin: 0;
            height: 38px;
            font-size: 0.84rem;
            font-weight: 500;
            color: var(--dash-text);
            text-transform: none;
            letter-spacing: 0;
            cursor: pointer;
            user-select: none;
        }

        .sc-check input {
            width: 16px;
            height: 16px;
            accent-color: var(--dash-mint);
            margin: 0;
            cursor: pointer;
        }

        .sc-acciones {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            padding-bottom: 1px;
        }

        .sc-tabla-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            padding: 16px 20px;
            border-bottom: 1px solid var(--dash-border);
        }

        .sc-tabla-head h3 {
            font-size: 0.9rem;
            font-weight: 600;
            color: var(--dash-text);
            margin: 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .sc-tabla-head h3 i {
            color: var(--dash-mint);
        }

        .sc-info {
            font-size: 0.78rem;
            color: var(--dash-text-muted);
        }

        .sc-table-wrap {
            overflow-x: auto;
        }

        .sc-table {
            width: 100%;
            border-collapse: collapse;
        }

        .sc-table thead th {
            background: rgba(255, 255, 255, 0.02);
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

        .sc-table tbody td {
            padding: 12px 16px;
            border-bottom: 1px solid var(--dash-border);
            color: var(--dash-text);
            font-size: 0.84rem;
            vertical-align: middle;
        }

        .sc-table tbody tr:last-child td {
            border-bottom: none;
        }

        .sc-table tbody tr:hover {
            background: var(--dash-mint-glow);
        }

        .sc-producto {
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        .sc-num {
            white-space: nowrap;
            font-variant-numeric: tabular-nums;
        }

        .sc-estado {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 0.7rem;
            font-weight: 700;
            letter-spacing: 0.03em;
            white-space: nowrap;
        }

        .sc-estado-agotado {
            background: rgba(179, 38, 30, 0.12);
            color: var(--dash-danger, #B3261E);
        }

        .sc-estado-critico {
            background: rgba(214, 140, 0, 0.15);
            color: #a56500;
        }

        .sc-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: currentColor;
            flex-shrink: 0;
        }

        .sc-origen {
            display: inline-block;
            padding: 3px 9px;
            border-radius: 999px;
            border: 1px solid var(--dash-border);
            background: rgba(255, 255, 255, 0.03);
            color: var(--dash-text-muted);
            font-size: 0.7rem;
            font-weight: 600;
            white-space: nowrap;
        }

        .sc-empty {
            text-align: center !important;
            padding: 42px 16px !important;
            color: var(--dash-text-muted) !important;
            font-size: 0.88rem !important;
        }

        .sc-empty i {
            display: block;
            font-size: 1.8rem;
            opacity: 0.45;
            margin-bottom: 8px;
        }

        @media (max-width: 767px) {
            .sc-page {
                padding: 16px;
            }

            .sc-resumen {
                grid-template-columns: 1fr;
            }

            .sc-campo,
            .sc-campo-q,
            .sc-campo-check {
                flex: 1 1 100%;
            }

            .sc-campo-check {
                justify-content: flex-start;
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
                <div class="sc-page">
                    <div class="sc-header">
                        <div>
                            <h2><i class="bi bi-exclamation-triangle"></i> Stock crítico</h2>
                            <p>Productos y variantes en o por debajo de su umbral. Al cargar, las alertas del negocio se sincronizan automáticamente.</p>
                        </div>
                        <button type="button" class="btn btn-outline-secondary" id="btnActualizar">
                            <i class="bi bi-arrow-clockwise"></i> Actualizar
                        </button>
                    </div>

                    <div id="scMensaje" class="sc-alerta" role="status" aria-live="polite"></div>

                    <div class="sc-resumen">
                        <div class="sc-stat sc-stat-agotado">
                            <div class="sc-stat-icono"><i class="bi bi-x-octagon"></i></div>
                            <div>
                                <span class="sc-stat-label">Agotados</span>
                                <div class="sc-stat-valor" id="statAgotados">0</div>
                            </div>
                        </div>
                        <div class="sc-stat sc-stat-critico">
                            <div class="sc-stat-icono"><i class="bi bi-exclamation-diamond"></i></div>
                            <div>
                                <span class="sc-stat-label">Críticos</span>
                                <div class="sc-stat-valor" id="statCriticos">0</div>
                            </div>
                        </div>
                        <div class="sc-stat sc-stat-total">
                            <div class="sc-stat-icono"><i class="bi bi-boxes"></i></div>
                            <div>
                                <span class="sc-stat-label">Total</span>
                                <div class="sc-stat-valor" id="statTotal">0</div>
                            </div>
                        </div>
                    </div>

                    <div class="sc-card">
                        <form id="formFiltros" class="sc-filtros" autocomplete="off">
                            <div class="sc-campo">
                                <label for="filtroSucursal">Sucursal</label>
                                <select id="filtroSucursal" name="sucursal_id" class="sc-select">
                                    <option value="">Todas</option>
                                    <?php foreach ($scSucursales as $scSucursal): ?>
                                        <option value="<?php echo (int) $scSucursal['id']; ?>"
                                            <?php echo ((int) $scSucursal['id'] === $scSucursalSesion) ? 'selected' : ''; ?>>
                                            <?php echo stock_critico_esc($scSucursal['nombre'] !== '' ? $scSucursal['nombre'] : 'Sucursal #' . (int) $scSucursal['id']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="sc-campo sc-campo-q">
                                <label for="filtroQ">Producto o código de barras</label>
                                <input type="search" id="filtroQ" name="q" class="sc-input" maxlength="100"
                                    placeholder="Nombre del producto o código…">
                            </div>

                            <div class="sc-campo sc-campo-check">
                                <label class="sc-check" for="filtroAgotados">
                                    <input type="checkbox" id="filtroAgotados" name="solo_agotados" value="1">
                                    <span>Solo agotados</span>
                                </label>
                            </div>

                            <div class="sc-acciones">
                                <button type="submit" class="btn btn-success">
                                    <i class="bi bi-funnel"></i> Filtrar
                                </button>
                                <button type="button" class="btn btn-outline-secondary" id="btnLimpiar">
                                    <i class="bi bi-x-circle"></i> Limpiar
                                </button>
                            </div>
                        </form>
                    </div>

                    <div class="sc-card">
                        <div class="sc-tabla-head">
                            <h3><i class="bi bi-list-ul"></i> Inventario bajo umbral</h3>
                            <span class="sc-info" id="infoStock" aria-live="polite">Cargando…</span>
                        </div>

                        <div class="sc-table-wrap">
                            <table class="sc-table">
                                <thead>
                                    <tr>
                                        <th>Producto</th>
                                        <th>Variante</th>
                                        <th>Sucursal</th>
                                        <th>Stock</th>
                                        <th>Mínimo</th>
                                        <th>Estado</th>
                                        <th>Origen</th>
                                    </tr>
                                </thead>
                                <tbody id="tablaStock">
                                    <tr>
                                        <td colspan="7" class="sc-empty">
                                            <i class="bi bi-hourglass-split"></i> Cargando stock crítico…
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
        var API_STOCK_CRITICO = 'db/stock_critico_api.php';

        function scEsc(texto) {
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

        function scFormatoCantidad(valor) {
            var numero = Number(valor);
            if (!isFinite(numero)) return '—';
            return numero.toLocaleString('es-VE', {
                minimumFractionDigits: 0,
                maximumFractionDigits: 4
            });
        }

        function scMensaje(tipo, texto) {
            var caja = document.getElementById('scMensaje');
            if (!caja) return;
            caja.className = 'sc-alerta ' + (tipo === 'exito' ? 'sc-alerta-exito' : 'sc-alerta-error');
            caja.textContent = String(texto == null ? '' : texto);
            caja.style.display = 'flex';

            if (scMensaje._temporizador) {
                clearTimeout(scMensaje._temporizador);
                scMensaje._temporizador = null;
            }
            if (tipo === 'exito') {
                scMensaje._temporizador = setTimeout(function() {
                    caja.style.display = 'none';
                }, 6000);
            }
        }

        function scPedir(datos) {
            var params = new URLSearchParams();
            params.set('action', 'listar');
            Object.keys(datos).forEach(function(clave) {
                var valor = datos[clave];
                if (valor !== undefined && valor !== null && String(valor) !== '') {
                    params.set(clave, String(valor));
                }
            });

            return fetch(API_STOCK_CRITICO + '?' + params.toString(), {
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
                        var msg = (data && data.msg) ? data.msg : 'No se pudo cargar el stock crítico (HTTP ' + res.status + ').';
                        throw new Error(msg);
                    }
                    return data;
                });
            });
        }

        function scPintar(filas) {
            var tbody = document.getElementById('tablaStock');
            var agotados = 0;
            var criticos = 0;

            filas.forEach(function(fila) {
                if (fila.estado === 'AGOTADO') {
                    agotados++;
                } else {
                    criticos++;
                }
            });

            document.getElementById('statAgotados').textContent = String(agotados);
            document.getElementById('statCriticos').textContent = String(criticos);
            document.getElementById('statTotal').textContent = String(filas.length);
            document.getElementById('infoStock').textContent = filas.length === 0
                ? 'Sin registros bajo el umbral'
                : 'Mostrando ' + filas.length + ' registro(s)';

            if (!filas.length) {
                tbody.innerHTML = '<tr><td colspan="7" class="sc-empty">' +
                    '<i class="bi bi-check2-circle"></i> No hay stock crítico con los filtros actuales.' +
                    '</td></tr>';
                return;
            }

            tbody.innerHTML = filas.map(function(fila) {
                var esAgotado = fila.estado === 'AGOTADO';
                var estadoClase = esAgotado ? 'agotado' : 'critico';
                var origen = fila.origen === 'variante' ? 'Variante' : 'Producto';
                var estado = esAgotado ? 'AGOTADO' : 'CRITICO';

                return '<tr>' +
                    '<td><span class="sc-producto">' + scEsc(fila.producto || 'Sin nombre') + '</span></td>' +
                    '<td>' + scEsc(fila.variante || '—') + '</td>' +
                    '<td>' + scEsc(fila.sucursal || '—') + '</td>' +
                    '<td class="sc-num">' + scFormatoCantidad(fila.stock) + '</td>' +
                    '<td class="sc-num">' + scFormatoCantidad(fila.minimo) + '</td>' +
                    '<td><span class="sc-estado sc-estado-' + estadoClase + '">' +
                    '<span class="sc-dot"></span>' + estado + '</span></td>' +
                    '<td><span class="sc-origen">' + origen + '</span></td>' +
                    '</tr>';
            }).join('');
        }

        function scCargar() {
            var boton = document.getElementById('btnActualizar');
            var tbody = document.getElementById('tablaStock');
            var datos = {
                sucursal_id: document.getElementById('filtroSucursal').value,
                solo_agotados: document.getElementById('filtroAgotados').checked ? 1 : 0,
                q: document.getElementById('filtroQ').value.trim()
            };

            if (boton) boton.disabled = true;
            if (tbody) {
                tbody.innerHTML = '<tr><td colspan="7" class="sc-empty">' +
                    '<i class="bi bi-hourglass-split"></i> Cargando stock crítico…</td></tr>';
            }

            scPedir(datos).then(function(res) {
                var data = res.data || {};
                scPintar(Array.isArray(data.filas) ? data.filas : []);
                scMensaje('exito', res.msg || 'Stock crítico actualizado.');
            }).catch(function(err) {
                scPintar([]);
                scMensaje('error', (err && err.message) ? err.message : 'No se pudo cargar el stock crítico.');
            }).finally(function() {
                if (boton) boton.disabled = false;
            });
        }

        document.getElementById('formFiltros').addEventListener('submit', function(e) {
            e.preventDefault();
            scCargar();
        });

        document.getElementById('btnActualizar').addEventListener('click', scCargar);

        document.getElementById('btnLimpiar').addEventListener('click', function() {
            document.getElementById('formFiltros').reset();
            document.getElementById('filtroSucursal').value = '';
            document.getElementById('filtroAgotados').checked = false;
            document.getElementById('filtroQ').value = '';
            scCargar();
        });

        (function() {
            var cont = document.getElementById('nombre_pagina');
            if (!cont) return;
            cont.innerHTML = '<div class="mb-2">' +
                '<h3 style="font-size:18px;color:var(--dash-text);font-weight:700;letter-spacing:-0.3px;margin:0;">Stock crítico</h3>' +
                '<p style="color:var(--dash-text-muted);margin:0;font-size:13px;">Inventario bajo el umbral</p>' +
                '</div>';
        })();

        scCargar();
    </script>
</body>

</html>
