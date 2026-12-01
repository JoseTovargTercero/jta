<?php
/**
 * Auditoría — consulta de solo lectura de las acciones registradas.
 *
 * Pantalla sin mutaciones: no crea, edita ni borra registros. Toda la
 * información se obtiene de db/auditoria_api.php (acción listar).
 */

require_once('includes/requires.php');
require_once('../../configurar/auth.php');
require_once('../../configurar/auditoria.php');

$bss_id = (int) $_SESSION['bss_id'];
$usuario_id = (int) $_SESSION['id'];

auth_exigir($conexion, $bss_id, $usuario_id, 'auditoria', 'ver', false);

$topnav = topnav();

/**
 * Escapa un valor para mostrarlo como texto en el HTML.
 */
function aud_html($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

// Entidades y acciones presentes en el negocio, para los selectores.
$entidadesAuditoria = [];
$stmtEntidades = $conexion->prepare(
    "SELECT DISTINCT `entidad`
     FROM `auditoria`
     WHERE `bss_id` = ? AND `entidad` <> ''
     ORDER BY `entidad` ASC"
);
if ($stmtEntidades) {
    $stmtEntidades->bind_param('i', $bss_id);
    $stmtEntidades->execute();
    $resEntidades = $stmtEntidades->get_result();
    while ($fila = $resEntidades->fetch_assoc()) {
        $entidadesAuditoria[] = (string) $fila['entidad'];
    }
    $stmtEntidades->close();
}

$accionesAuditoria = [];
$stmtAcciones = $conexion->prepare(
    "SELECT DISTINCT `accion`
     FROM `auditoria`
     WHERE `bss_id` = ? AND `accion` <> ''
     ORDER BY `accion` ASC"
);
if ($stmtAcciones) {
    $stmtAcciones->bind_param('i', $bss_id);
    $stmtAcciones->execute();
    $resAcciones = $stmtAcciones->get_result();
    while ($fila = $resAcciones->fetch_assoc()) {
        $accionesAuditoria[] = (string) $fila['accion'];
    }
    $stmtAcciones->close();
}

// Usuarios del negocio para el filtro y para resolver nombres en la tabla.
$usuariosAuditoria = [];
$stmtUsuarios = $conexion->prepare(
    "SELECT `id`, `nombre`
     FROM `usuarios`
     WHERE `bss_id` = ?
     ORDER BY `nombre` ASC, `id` ASC"
);
if ($stmtUsuarios) {
    $stmtUsuarios->bind_param('i', $bss_id);
    $stmtUsuarios->execute();
    $resUsuarios = $stmtUsuarios->get_result();
    while ($fila = $resUsuarios->fetch_assoc()) {
        $usuariosAuditoria[] = [
            'id' => (int) $fila['id'],
            'nombre' => trim((string) ($fila['nombre'] ?? '')),
        ];
    }
    $stmtUsuarios->close();
}
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <title>Auditoría — Seguridad</title>
    <?php require_once('includes/headers.php'); ?>
    <style>
        .aud-page {
            padding: 24px;
        }

        .aud-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
            margin-bottom: 22px;
        }

        .aud-header h2 {
            font-size: 1.35rem;
            font-weight: 600;
            color: var(--dash-text);
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 0;
        }

        .aud-header h2 i {
            color: var(--dash-mint);
        }

        .aud-header p {
            margin: 6px 0 0;
            font-size: 0.82rem;
            color: var(--dash-text-muted);
        }

        .aud-card {
            background: var(--dash-card);
            border: 1px solid var(--dash-border);
            border-radius: 12px;
            margin-bottom: 18px;
            overflow: hidden;
        }

        /* Filtros */
        .aud-filtros {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            align-items: flex-end;
            padding: 18px 20px;
        }

        .aud-campo {
            display: flex;
            flex-direction: column;
            gap: 6px;
            flex: 1 1 150px;
            min-width: 145px;
        }

        .aud-campo-q {
            flex: 2 1 230px;
        }

        .aud-campo label {
            margin: 0;
            font-size: 0.7rem;
            font-weight: 600;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            color: var(--dash-text-muted);
        }

        .aud-input,
        .aud-select {
            width: 100%;
            background: var(--dash-bg);
            border: 1px solid var(--dash-border);
            color: var(--dash-text);
            border-radius: 8px;
            padding: 8px 12px;
            font-size: 0.85rem;
            height: 38px;
        }

        .aud-select {
            appearance: none;
            -webkit-appearance: none;
            background-image: linear-gradient(45deg, transparent 50%, var(--dash-text-muted) 50%),
                linear-gradient(135deg, var(--dash-text-muted) 50%, transparent 50%);
            background-position: calc(100% - 18px) 16px, calc(100% - 13px) 16px;
            background-size: 5px 5px, 5px 5px;
            background-repeat: no-repeat;
            padding-right: 32px;
        }

        .aud-select option {
            background: var(--dash-card);
            color: var(--dash-text);
        }

        .aud-input:focus,
        .aud-select:focus {
            outline: none;
            border-color: var(--dash-mint);
            box-shadow: 0 0 0 3px var(--dash-mint-dim);
        }

        .aud-input::placeholder {
            color: var(--dash-text-muted);
            opacity: 0.7;
        }

        .aud-acciones {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            padding-bottom: 1px;
        }

        /* Tabla */
        .aud-tabla-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            padding: 16px 20px;
            border-bottom: 1px solid var(--dash-border);
        }

        .aud-tabla-head h3 {
            font-size: 0.9rem;
            font-weight: 600;
            color: var(--dash-text);
            margin: 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .aud-tabla-head h3 i {
            color: var(--dash-mint);
        }

        .aud-info {
            font-size: 0.78rem;
            color: var(--dash-text-muted);
        }

        .aud-table-wrap {
            overflow-x: auto;
        }

        .aud-table {
            width: 100%;
            border-collapse: collapse;
        }

        .aud-table thead th {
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

        .aud-table tbody td {
            padding: 12px 16px;
            border-bottom: 1px solid var(--dash-border);
            color: var(--dash-text);
            font-size: 0.84rem;
            vertical-align: middle;
        }

        .aud-table tbody tr:last-child td {
            border-bottom: none;
        }

        .aud-table tbody tr:hover {
            background: var(--dash-mint-glow);
        }

        .aud-fecha {
            white-space: nowrap;
        }

        .aud-num,
        .aud-ip {
            white-space: nowrap;
            font-variant-numeric: tabular-nums;
        }

        .aud-col-detalle {
            text-align: right;
        }

        .aud-table tbody td:last-child {
            text-align: right;
            white-space: nowrap;
        }

        .aud-badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 999px;
            border: 1px solid var(--dash-border);
            background: rgba(255, 255, 255, 0.03);
            color: var(--dash-text);
            font-size: 0.72rem;
            font-weight: 600;
            white-space: nowrap;
        }

        .aud-empty {
            text-align: center !important;
            padding: 42px 16px !important;
            color: var(--dash-text-muted) !important;
            font-size: 0.88rem !important;
        }

        .aud-error {
            color: var(--dash-danger) !important;
        }

        /* Paginación */
        .aud-pie {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            padding: 14px 20px;
            border-top: 1px solid var(--dash-border);
        }

        .aud-pagina-info {
            font-size: 0.78rem;
            color: var(--dash-text-muted);
        }

        .aud-paginacion {
            display: flex;
            gap: 8px;
        }

        /* Modal de detalle */
        .aud-modal {
            background: var(--dash-card);
            border: 1px solid var(--dash-border);
            border-radius: 12px;
            color: var(--dash-text);
        }

        .aud-modal .modal-header,
        .aud-modal .modal-footer {
            border-color: var(--dash-border);
        }

        .aud-modal .modal-title {
            font-size: 1rem;
            font-weight: 600;
            color: var(--dash-text);
        }

        .aud-modal .close {
            color: var(--dash-text);
            text-shadow: none;
            opacity: 0.65;
        }

        .aud-modal .close:hover,
        .aud-modal .close:focus {
            color: #fff;
            opacity: 1;
        }

        .aud-meta {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px 20px;
            margin-bottom: 20px;
        }

        .aud-meta-label {
            font-size: 0.68rem;
            font-weight: 600;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            color: var(--dash-text-muted);
            margin-bottom: 3px;
        }

        .aud-meta-valor {
            font-size: 0.86rem;
            color: var(--dash-text);
            overflow-wrap: anywhere;
        }

        .aud-detalle-titulo {
            font-size: 0.75rem;
            font-weight: 600;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            color: var(--dash-text-muted);
            margin: 0 0 8px;
        }

        .aud-pre {
            margin: 0 0 18px;
            padding: 12px 14px;
            max-height: 260px;
            overflow: auto;
            background: rgba(0, 0, 0, 0.28);
            border: 1px solid var(--dash-border);
            border-radius: 8px;
            color: var(--dash-text);
            font-size: 0.78rem;
            line-height: 1.5;
            white-space: pre;
        }

        @media (max-width: 767px) {
            .aud-page {
                padding: 16px;
            }

            .aud-campo,
            .aud-campo-q {
                flex: 1 1 100%;
            }

            .aud-meta {
                grid-template-columns: 1fr;
            }

            .aud-pie {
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
                <div class="aud-page">
                    <div class="aud-header">
                        <div>
                            <h2><i class="bi bi-shield-lock"></i> Auditoría</h2>
                            <p>Consulta de solo lectura de las acciones sensibles registradas en el negocio.</p>
                        </div>
                        <button type="button" class="btn btn-outline-secondary" id="btnRecargar">
                            <i class="bi bi-arrow-clockwise"></i> Actualizar
                        </button>
                    </div>

                    <div class="aud-card">
                        <form id="formFiltros" class="aud-filtros" autocomplete="off">
                            <div class="aud-campo">
                                <label for="filtroEntidad">Entidad</label>
                                <select id="filtroEntidad" name="entidad" class="aud-select">
                                    <option value="">Todas</option>
                                    <?php foreach ($entidadesAuditoria as $entidad): ?>
                                        <option value="<?php echo aud_html($entidad); ?>"><?php echo aud_html($entidad); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="aud-campo">
                                <label for="filtroAccion">Acción</label>
                                <select id="filtroAccion" name="accion" class="aud-select">
                                    <option value="">Todas</option>
                                    <?php foreach ($accionesAuditoria as $accion): ?>
                                        <option value="<?php echo aud_html($accion); ?>"><?php echo aud_html($accion); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="aud-campo">
                                <label for="filtroUsuario">Usuario</label>
                                <select id="filtroUsuario" name="usuario_id" class="aud-select">
                                    <option value="">Todos</option>
                                    <?php foreach ($usuariosAuditoria as $usuario): ?>
                                        <option value="<?php echo (int) $usuario['id']; ?>"
                                            data-nombre="<?php echo aud_html($usuario['nombre']); ?>">
                                            <?php echo $usuario['nombre'] !== '' ? aud_html($usuario['nombre']) : 'Usuario #' . (int) $usuario['id']; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="aud-campo">
                                <label for="filtroDesde">Desde</label>
                                <input type="date" id="filtroDesde" name="desde" class="aud-input">
                            </div>

                            <div class="aud-campo">
                                <label for="filtroHasta">Hasta</label>
                                <input type="date" id="filtroHasta" name="hasta" class="aud-input">
                            </div>

                            <div class="aud-campo aud-campo-q">
                                <label for="filtroQ">Búsqueda libre</label>
                                <input type="search" id="filtroQ" name="q" class="aud-input" maxlength="100"
                                    placeholder="Entidad o acción…">
                            </div>

                            <div class="aud-acciones">
                                <button type="submit" class="btn btn-success">
                                    <i class="bi bi-funnel"></i> Filtrar
                                </button>
                                <button type="button" class="btn btn-outline-secondary" id="btnLimpiar">
                                    <i class="bi bi-x-circle"></i> Limpiar
                                </button>
                            </div>
                        </form>
                    </div>

                    <div class="aud-card">
                        <div class="aud-tabla-head">
                            <h3><i class="bi bi-list-ul"></i> Registros</h3>
                            <span class="aud-info" id="infoRegistros" aria-live="polite"></span>
                        </div>

                        <div class="aud-table-wrap">
                            <table class="aud-table">
                                <thead>
                                    <tr>
                                        <th>Fecha y hora</th>
                                        <th>Usuario</th>
                                        <th>Acción</th>
                                        <th>Entidad</th>
                                        <th>ID</th>
                                        <th>IP</th>
                                        <th class="aud-col-detalle">Detalle</th>
                                    </tr>
                                </thead>
                                <tbody id="tablaAuditoria">
                                    <tr>
                                        <td colspan="7" class="aud-empty">Cargando registros…</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="aud-pie">
                            <span class="aud-pagina-info" id="infoPagina" aria-live="polite"></span>
                            <div class="aud-paginacion">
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

    <div class="modal fade" id="modalDetalle" tabindex="-1" role="dialog" aria-labelledby="modalDetalleTitulo"
        aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
            <div class="modal-content aud-modal">
                <div class="modal-header">
                    <h4 class="modal-title" id="modalDetalleTitulo">Detalle del registro</h4>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="aud-meta">
                        <div>
                            <div class="aud-meta-label">Registro</div>
                            <div class="aud-meta-valor" id="det-id">—</div>
                        </div>
                        <div>
                            <div class="aud-meta-label">Fecha y hora</div>
                            <div class="aud-meta-valor" id="det-fecha">—</div>
                        </div>
                        <div>
                            <div class="aud-meta-label">Usuario</div>
                            <div class="aud-meta-valor" id="det-usuario">—</div>
                        </div>
                        <div>
                            <div class="aud-meta-label">Acción</div>
                            <div class="aud-meta-valor" id="det-accion">—</div>
                        </div>
                        <div>
                            <div class="aud-meta-label">Entidad</div>
                            <div class="aud-meta-valor" id="det-entidad">—</div>
                        </div>
                        <div>
                            <div class="aud-meta-label">ID de la entidad</div>
                            <div class="aud-meta-valor" id="det-entidad-id">—</div>
                        </div>
                        <div>
                            <div class="aud-meta-label">IP</div>
                            <div class="aud-meta-valor" id="det-ip">—</div>
                        </div>
                        <div>
                            <div class="aud-meta-label">Navegador</div>
                            <div class="aud-meta-valor" id="det-user-agent">—</div>
                        </div>
                    </div>

                    <h5 class="aud-detalle-titulo">Antes</h5>
                    <pre class="aud-pre" id="det-antes">Sin datos</pre>

                    <h5 class="aud-detalle-titulo">Después</h5>
                    <pre class="aud-pre" id="det-despues">Sin datos</pre>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>

    <script src="../vendors/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        var API_AUDITORIA = 'db/auditoria_api.php';
        var POR_PAGINA = 50;
        var paginaActual = 1;
        var totalPaginas = 1;
        var totalRegistros = 0;
        var filasActuales = [];
        var usuariosNegocio = {};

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

        function formatearFechaHora(valor) {
            if (!valor) return '—';
            var texto = String(valor);
            // Formato MySQL: YYYY-MM-DD HH:MM:SS
            if (/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(texto)) {
                return texto.substring(8, 10) + '/' + texto.substring(5, 7) + '/' + texto.substring(0, 4) +
                    ' ' + texto.substring(11, 19);
            }
            return texto;
        }

        function textoODash(valor) {
            return (valor === null || valor === undefined || valor === '') ? '—' : String(valor);
        }

        function nombreUsuario(id) {
            if (id === null || id === undefined || id === '') return '—';
            var nombre = usuariosNegocio[String(id)];
            return nombre ? nombre : ('#' + id);
        }

        function jsonLegible(valor) {
            if (valor === null || valor === undefined) return 'Sin datos';
            if (Array.isArray(valor) && valor.length === 0) return 'Sin datos';
            if (typeof valor === 'object' && !Array.isArray(valor) && Object.keys(valor).length === 0) {
                return 'Sin datos';
            }
            try {
                return JSON.stringify(valor, null, 2);
            } catch (e) {
                return String(valor);
            }
        }

        function presentarError(mensaje) {
            document.getElementById('tablaAuditoria').innerHTML =
                '<tr><td colspan="7" class="aud-empty aud-error">' + escaparHtml(mensaje) + '</td></tr>';
            document.getElementById('infoRegistros').textContent = '';
            document.getElementById('infoPagina').textContent = '';
            document.getElementById('btnAnterior').disabled = true;
            document.getElementById('btnSiguiente').disabled = true;
            filasActuales = [];
        }

        function actualizarResumen() {
            var desde = totalRegistros === 0 ? 0 : ((paginaActual - 1) * POR_PAGINA) + 1;
            var hasta = Math.min(paginaActual * POR_PAGINA, totalRegistros);

            document.getElementById('infoRegistros').textContent = totalRegistros === 0
                ? 'Sin registros'
                : totalRegistros + (totalRegistros === 1 ? ' registro' : ' registros');

            document.getElementById('infoPagina').textContent = totalRegistros === 0
                ? ''
                : 'Mostrando ' + desde + '–' + hasta + ' de ' + totalRegistros +
                  ' · Página ' + paginaActual + ' de ' + totalPaginas;

            document.getElementById('btnAnterior').disabled = paginaActual <= 1;
            document.getElementById('btnSiguiente').disabled = paginaActual >= totalPaginas;
        }

        function pintarFilas(filas) {
            var tbody = document.getElementById('tablaAuditoria');

            if (!filas.length) {
                tbody.innerHTML = '<tr><td colspan="7" class="aud-empty">' +
                    '<i class="bi bi-inbox"></i> No hay registros con esos filtros.' +
                    '</td></tr>';
                return;
            }

            tbody.innerHTML = filas.map(function(fila, indice) {
                return '<tr>' +
                    '<td class="aud-fecha">' + escaparHtml(formatearFechaHora(fila.created_at)) + '</td>' +
                    '<td>' + escaparHtml(nombreUsuario(fila.usuario_id)) + '</td>' +
                    '<td><span class="aud-badge">' + escaparHtml(textoODash(fila.accion)) + '</span></td>' +
                    '<td>' + escaparHtml(textoODash(fila.entidad)) + '</td>' +
                    '<td class="aud-num">' + escaparHtml(textoODash(fila.entidad_id)) + '</td>' +
                    '<td class="aud-ip">' + escaparHtml(textoODash(fila.ip)) + '</td>' +
                    '<td>' +
                        '<button type="button" class="btn btn-outline-secondary btn-sm" data-indice="' + indice + '">' +
                            '<i class="bi bi-eye"></i> Ver detalle' +
                        '</button>' +
                    '</td>' +
                '</tr>';
            }).join('');
        }

        function abrirDetalle(fila) {
            document.getElementById('det-id').textContent = textoODash(fila.id);
            document.getElementById('det-fecha').textContent = formatearFechaHora(fila.created_at);
            document.getElementById('det-usuario').textContent = nombreUsuario(fila.usuario_id);
            document.getElementById('det-accion').textContent = textoODash(fila.accion);
            document.getElementById('det-entidad').textContent = textoODash(fila.entidad);
            document.getElementById('det-entidad-id').textContent = textoODash(fila.entidad_id);
            document.getElementById('det-ip').textContent = textoODash(fila.ip);
            document.getElementById('det-user-agent').textContent = textoODash(fila.user_agent);
            document.getElementById('det-antes').textContent = jsonLegible(fila.antes);
            document.getElementById('det-despues').textContent = jsonLegible(fila.despues);

            if (typeof jQuery !== 'undefined' && jQuery.fn && jQuery.fn.modal) {
                jQuery('#modalDetalle').modal('show');
            }
        }

        function filtrosActuales() {
            return {
                entidad: document.getElementById('filtroEntidad').value,
                accion: document.getElementById('filtroAccion').value,
                usuario_id: document.getElementById('filtroUsuario').value,
                desde: document.getElementById('filtroDesde').value,
                hasta: document.getElementById('filtroHasta').value,
                q: document.getElementById('filtroQ').value
            };
        }

        function cargarAuditoria(pagina) {
            paginaActual = Math.max(1, parseInt(pagina, 10) || 1);
            document.getElementById('tablaAuditoria').innerHTML =
                '<tr><td colspan="7" class="aud-empty">Cargando registros…</td></tr>';

            var filtros = filtrosActuales();
            var fd = new FormData();
            fd.append('action', 'listar');
            fd.append('pagina', String(paginaActual));

            Object.keys(filtros).forEach(function(clave) {
                var valor = String(filtros[clave] == null ? '' : filtros[clave]).trim();
                if (valor !== '') {
                    fd.append(clave, valor);
                }
            });

            fetch(API_AUDITORIA, {
                    method: 'POST',
                    body: fd
                })
                .then(function(res) {
                    return res.json().catch(function() {
                        throw new Error('El servidor devolvió una respuesta no válida.');
                    });
                })
                .then(function(resp) {
                    if (!resp.ok) {
                        throw new Error(resp.msg || 'No se pudo cargar la auditoría.');
                    }

                    var data = resp.data || {};
                    filasActuales = data.filas || [];
                    totalRegistros = parseInt(data.total, 10) || 0;
                    POR_PAGINA = parseInt(data.por_pagina, 10) || 50;
                    paginaActual = parseInt(data.pagina, 10) || 1;
                    totalPaginas = parseInt(data.paginas, 10) || 1;

                    pintarFilas(filasActuales);
                    actualizarResumen();
                })
                .catch(function(error) {
                    presentarError(error && error.message ? error.message : 'No se pudo cargar la auditoría.');
                });
        }

        document.getElementById('formFiltros').addEventListener('submit', function(evento) {
            evento.preventDefault();

            var desde = document.getElementById('filtroDesde').value;
            var hasta = document.getElementById('filtroHasta').value;
            if (desde !== '' && hasta !== '' && desde > hasta) {
                if (typeof Swal !== 'undefined' && typeof Swal.fire === 'function') {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Rango de fechas',
                        text: 'La fecha "Desde" no puede ser posterior a la fecha "Hasta".',
                        background: '#FFFFFF',
                        color: '#241A15',
                        confirmButtonColor: '#A30A12'
                    });
                } else {
                    alert('La fecha "Desde" no puede ser posterior a la fecha "Hasta".');
                }
                return;
            }

            cargarAuditoria(1);
        });

        document.getElementById('btnLimpiar').addEventListener('click', function() {
            document.getElementById('formFiltros').reset();
            cargarAuditoria(1);
        });

        document.getElementById('btnRecargar').addEventListener('click', function() {
            cargarAuditoria(paginaActual);
        });

        document.getElementById('btnAnterior').addEventListener('click', function() {
            if (paginaActual > 1) {
                cargarAuditoria(paginaActual - 1);
            }
        });

        document.getElementById('btnSiguiente').addEventListener('click', function() {
            if (paginaActual < totalPaginas) {
                cargarAuditoria(paginaActual + 1);
            }
        });

        document.getElementById('tablaAuditoria').addEventListener('click', function(evento) {
            var boton = evento.target.closest ? evento.target.closest('button[data-indice]') : null;
            if (!boton) return;

            var indice = parseInt(boton.getAttribute('data-indice'), 10);
            if (isNaN(indice) || !filasActuales[indice]) return;

            abrirDetalle(filasActuales[indice]);
        });

        // Mapa id -> nombre para mostrar el usuario en la tabla.
        var opcionesUsuario = document.querySelectorAll('#filtroUsuario option');
        for (var i = 0; i < opcionesUsuario.length; i++) {
            var opcion = opcionesUsuario[i];
            if (opcion.value === '') continue;
            var nombre = opcion.getAttribute('data-nombre');
            usuariosNegocio[opcion.value] = nombre ? String(nombre).trim() : '';
        }

        cargarAuditoria(1);
    </script>
    <script>
        // Título en la barra superior, con el mismo formato que nombre_pagina.js.
        (function() {
            var contenedor = document.getElementById('nombre_pagina');
            if (!contenedor) return;
            contenedor.innerHTML = '<div class="mb-2">' +
                '<h3 class="mb-0" style="font-size:18px;color:var(--dash-text);font-weight:700;letter-spacing:-0.3px;">Auditoría</h3>' +
                '<p style="color:var(--dash-text-muted);margin-bottom:0;">Registro de acciones sensibles</p>' +
                '</div>';
        })();
    </script>
</body>

</html>
