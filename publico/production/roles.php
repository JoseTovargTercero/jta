<?php
require_once('includes/requires.php');
require_once('../../configurar/auth.php');
require_once('../../configurar/csrf.php');
require_once('../../configurar/auditoria.php');
require_once('../../configurar/roles_repo.php');

$topnav = topnav();

$bss_id     = (int) $_SESSION['bss_id'];
$usuario_id = (int) $_SESSION['id'];

auth_exigir($conexion, $bss_id, $usuario_id, 'roles', 'ver', false);

$puede_editar = auth_puede($conexion, $bss_id, $usuario_id, 'roles', 'editar');
$catalogo     = auth_catalogo();

// Etiquetas legibles para los módulos del catálogo.
$etiquetasModulo = [
    'usuarios'      => 'Usuarios',
    'roles'         => 'Roles y permisos',
    'auditoria'     => 'Auditoría',
    'ventas'        => 'Ventas',
    'catalogo'      => 'Catálogo',
    'stock'         => 'Inventario',
    'pedidos'       => 'Pedidos',
    'clientes'      => 'Clientes',
    'pagos'         => 'Pagos',
    'facturacion'   => 'Facturación',
    'envios'        => 'Envíos',
    'promociones'   => 'Promociones',
    'reportes'      => 'Reportes',
    'configuracion' => 'Configuración',
];

/**
 * Escapa un valor para insertarlo en HTML o en un atributo.
 */
function roles_esc(mixed $valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <title>Roles y permisos — JTA</title>
    <?php require_once('includes/headers.php'); ?>
    <style>
        .roles-page {
            padding: 24px;
            max-width: 1200px;
        }

        .roles-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
            margin-bottom: 22px;
        }

        .roles-header h2 {
            font-size: 1.35rem;
            font-weight: 600;
            color: var(--dash-text);
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 0;
        }

        .roles-header h2 i {
            color: var(--dash-mint);
        }

        .roles-header p {
            margin: 6px 0 0;
            font-size: 0.82rem;
            color: var(--dash-text-muted);
            max-width: 640px;
        }

        .roles-card {
            background: var(--dash-card);
            border: 1px solid var(--dash-border);
            border-radius: 14px;
            padding: 20px 22px;
            margin-bottom: 20px;
        }

        .roles-card-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 16px;
        }

        .roles-card-head h3 {
            font-size: 0.95rem;
            font-weight: 600;
            color: var(--dash-text);
            margin: 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .roles-card-head h3 i {
            color: var(--dash-mint);
        }

        .roles-conteo {
            font-size: 0.72rem;
            font-weight: 600;
            color: var(--dash-mint);
            background: rgba(163, 10, 18, 0.08);
            border-radius: 99px;
            padding: 3px 10px;
        }

        .roles-table-wrap {
            overflow-x: auto;
        }

        .roles-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.83rem;
        }

        .roles-table th {
            text-align: left;
            padding: 0 12px 10px;
            color: var(--dash-text-muted);
            font-size: 0.7rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            border-bottom: 1px solid var(--dash-border);
            white-space: nowrap;
        }

        .roles-table td {
            padding: 13px 12px;
            border-bottom: 1px solid var(--dash-border);
            color: var(--dash-text);
            vertical-align: middle;
        }

        .roles-table tr:last-child td {
            border-bottom: none;
        }

        .roles-nombre {
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        .roles-desc {
            color: var(--dash-text-muted);
            max-width: 360px;
            overflow-wrap: anywhere;
        }

        .roles-num {
            white-space: nowrap;
            color: var(--dash-text-muted);
        }

        .roles-num i {
            color: var(--dash-mint);
            margin-right: 3px;
        }

        .roles-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 10px;
            border-radius: 99px;
            font-size: 0.7rem;
            font-weight: 600;
            white-space: nowrap;
        }

        .roles-badge.activo {
            background: rgba(34, 150, 90, 0.12);
            color: #1c7c4c;
        }

        .roles-badge.inactivo {
            background: rgba(179, 38, 30, 0.1);
            color: var(--dash-danger, #B3261E);
        }

        .roles-badge.sistema {
            background: rgba(163, 10, 18, 0.09);
            color: var(--dash-mint);
            margin-left: 6px;
            font-size: 0.65rem;
            padding: 3px 9px;
        }

        .roles-acciones {
            display: flex;
            gap: 6px;
            flex-wrap: wrap;
        }

        .roles-acciones .btn {
            white-space: nowrap;
        }

        .roles-muted {
            color: var(--dash-text-muted);
            font-size: 0.76rem;
        }

        .roles-empty {
            text-align: center;
            padding: 34px 16px;
            color: var(--dash-text-muted);
            font-size: 0.84rem;
        }

        .roles-empty i {
            display: block;
            font-size: 1.8rem;
            opacity: 0.45;
            margin-bottom: 8px;
        }

        .roles-hint {
            margin: 14px 0 0;
            font-size: 0.75rem;
            color: var(--dash-text-muted);
            display: flex;
            align-items: flex-start;
            gap: 6px;
        }

        .roles-hint i {
            color: var(--dash-mint);
            margin-top: 1px;
        }

        .roles-alerta {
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

        .roles-alerta-exito {
            background: rgba(34, 150, 90, 0.1);
            border-color: rgba(34, 150, 90, 0.3);
            color: #1c7c4c;
        }

        .roles-alerta-error {
            background: rgba(179, 38, 30, 0.08);
            border-color: rgba(179, 38, 30, 0.3);
            color: var(--dash-danger, #B3261E);
        }

        /* Modal */
        .roles-modal-overlay {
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

        .roles-modal-overlay.abierto {
            display: flex;
        }

        .roles-modal {
            width: 100%;
            max-width: 920px;
            margin: auto;
            background: var(--dash-card);
            border: 1px solid var(--dash-border);
            border-radius: 14px;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.3);
            color: var(--dash-text);
        }

        .roles-modal-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            padding: 20px 24px;
            border-bottom: 1px solid var(--dash-border);
        }

        .roles-modal-head h3 {
            font-size: 1.05rem;
            font-weight: 600;
            margin: 0;
            color: var(--dash-text);
        }

        .roles-modal-head p {
            margin: 4px 0 0;
            font-size: 0.76rem;
            color: var(--dash-text-muted);
        }

        .roles-cerrar {
            border: none;
            background: transparent;
            color: var(--dash-text-muted);
            font-size: 1.5rem;
            line-height: 1;
            cursor: pointer;
            padding: 0 4px;
        }

        .roles-cerrar:hover {
            color: var(--dash-mint);
        }

        .roles-modal-body {
            padding: 22px 24px;
        }

        .roles-modal-foot {
            display: flex;
            justify-content: flex-end;
            gap: 8px;
            padding: 16px 24px;
            border-top: 1px solid var(--dash-border);
        }

        .roles-form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }

        .roles-field {
            display: flex;
            flex-direction: column;
            gap: 6px;
            margin-bottom: 16px;
        }

        .roles-field > label {
            font-size: 0.72rem;
            font-weight: 600;
            color: var(--dash-text-muted);
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .roles-field .req {
            color: var(--dash-mint);
        }

        .roles-input,
        .roles-textarea {
            width: 100%;
            background: var(--dash-bg);
            border: 1px solid var(--dash-border);
            color: var(--dash-text);
            border-radius: 8px;
            padding: 10px 13px;
            font-size: 0.88rem;
            font-family: inherit;
        }

        .roles-input:focus,
        .roles-textarea:focus {
            outline: none;
            border-color: var(--dash-mint);
            box-shadow: 0 0 0 3px rgba(163, 10, 18, 0.12);
        }

        .roles-textarea {
            resize: vertical;
            min-height: 62px;
        }

        .roles-switch-row {
            display: flex;
            align-items: center;
            min-height: 40px;
        }

        .roles-switch {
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

        .roles-switch input {
            position: absolute;
            opacity: 0;
            width: 0;
            height: 0;
        }

        .roles-switch-track {
            position: relative;
            width: 42px;
            height: 24px;
            border-radius: 999px;
            background: var(--dash-border);
            transition: background 0.2s ease;
            flex-shrink: 0;
        }

        .roles-switch-track::after {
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

        .roles-switch input:checked + .roles-switch-track {
            background: var(--dash-mint);
        }

        .roles-switch input:checked + .roles-switch-track::after {
            transform: translateX(18px);
        }

        .roles-switch input:focus-visible + .roles-switch-track {
            box-shadow: 0 0 0 3px rgba(163, 10, 18, 0.18);
        }

        .roles-perm-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
            border-top: 1px solid var(--dash-border);
            padding-top: 18px;
            margin-bottom: 14px;
        }

        .roles-perm-head h4 {
            font-size: 0.86rem;
            font-weight: 600;
            margin: 0;
            color: var(--dash-text);
        }

        .roles-perm-head p {
            margin: 4px 0 0;
            font-size: 0.75rem;
            color: var(--dash-text-muted);
        }

        .roles-perm-botones {
            display: flex;
            gap: 6px;
            flex-wrap: wrap;
        }

        .roles-perm-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 12px;
        }

        .roles-perm-modulo {
            background: var(--dash-bg);
            border: 1px solid var(--dash-border);
            border-radius: 10px;
            padding: 12px 14px;
        }

        .roles-perm-modulo.completo {
            border-color: rgba(163, 10, 18, 0.35);
            box-shadow: inset 0 0 0 1px rgba(163, 10, 18, 0.12);
        }

        .roles-perm-modulo-titulo {
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 0 0 8px;
            font-size: 0.8rem;
            font-weight: 700;
            color: var(--dash-text);
            cursor: pointer;
        }

        .roles-perm-acciones {
            display: flex;
            flex-wrap: wrap;
            gap: 6px 14px;
        }

        .roles-check {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 0.78rem;
            color: var(--dash-text);
            cursor: pointer;
            margin: 0;
        }

        .roles-check input,
        .roles-perm-modulo-titulo input {
            accent-color: var(--dash-mint);
            width: 15px;
            height: 15px;
            margin: 0;
            cursor: pointer;
            flex-shrink: 0;
        }

        body.roles-modal-abierto {
            overflow: hidden;
        }

        @media (max-width: 720px) {
            .roles-page {
                padding: 16px;
            }

            .roles-form-grid {
                grid-template-columns: 1fr;
            }

            .roles-table th:nth-child(3),
            .roles-table td:nth-child(3) {
                display: none;
            }

            .roles-card {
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
                <div class="roles-page">
                    <div class="roles-header">
                        <div>
                            <h2><i class="bi bi-shield-lock"></i> Roles y permisos</h2>
                            <p>Define qué puede hacer cada rol del negocio. Los permisos se aplican a la siguiente petición de los usuarios asignados.</p>
                        </div>
                        <?php if ($puede_editar): ?>
                            <button type="button" class="btn btn-success" onclick="abrirModal(0)">
                                <i class="bi bi-plus-lg"></i> Nuevo rol
                            </button>
                        <?php endif; ?>
                    </div>

                    <div id="rolesMensaje" class="roles-alerta" role="status" aria-live="polite"></div>

                    <div class="roles-card">
                        <div class="roles-card-head">
                            <h3><i class="bi bi-people"></i> Roles del negocio <span class="roles-conteo" id="rolesConteo">0</span></h3>
                            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="cargarRoles()">
                                <i class="bi bi-arrow-clockwise"></i> Actualizar
                            </button>
                        </div>
                        <div class="roles-table-wrap">
                            <table class="roles-table">
                                <thead>
                                    <tr>
                                        <th>Rol</th>
                                        <th>Descripción</th>
                                        <th>Usuarios asignados</th>
                                        <th>Estado</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody id="rolesTbody">
                                    <tr>
                                        <td colspan="5" class="roles-empty"><i class="bi bi-hourglass-split"></i> Cargando roles…</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <p class="roles-hint">
                            <i class="bi bi-info-circle"></i>
                            El rol <strong>Sistema</strong> concede todos los permisos y no se puede editar ni eliminar. Un rol inactivo no concede acceso a sus usuarios.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="roles-modal-overlay" id="modalRol" aria-hidden="true">
        <div class="roles-modal" role="dialog" aria-modal="true" aria-labelledby="modalRolTitulo">
            <div class="roles-modal-head">
                <div>
                    <h3 id="modalRolTitulo">Nuevo rol</h3>
                    <p id="modalRolSub">Crea un rol y marca las acciones permitidas.</p>
                </div>
                <button type="button" class="roles-cerrar" onclick="cerrarModal()" aria-label="Cerrar">&times;</button>
            </div>

            <form id="formRol" autocomplete="off">
                <div class="roles-modal-body">
                    <input type="hidden" id="rolId" value="0">

                    <div class="roles-form-grid">
                        <div class="roles-field">
                            <label for="rolNombre">Nombre <span class="req">*</span></label>
                            <input type="text" id="rolNombre" class="roles-input" maxlength="60" required placeholder="Ej: Cajero">
                        </div>
                        <div class="roles-field">
                            <label for="rolActivo">Estado</label>
                            <div class="roles-switch-row">
                                <label class="roles-switch" for="rolActivo">
                                    <input type="checkbox" id="rolActivo" checked>
                                    <span class="roles-switch-track"></span>
                                    <span id="rolActivoTexto">Activo</span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="roles-field">
                        <label for="rolDescripcion">Descripción</label>
                        <textarea id="rolDescripcion" class="roles-textarea" maxlength="255" rows="2" placeholder="Para qué sirve este rol (opcional)"></textarea>
                    </div>

                    <div class="roles-perm-head">
                        <div>
                            <h4>Permisos por módulo</h4>
                            <p>Marca las acciones que puede realizar este rol. “Ver” suele ser necesario para entrar al módulo.</p>
                        </div>
                        <div class="roles-perm-botones">
                            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="marcarTodos(true)">Seleccionar todo</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="marcarTodos(false)">Limpiar</button>
                        </div>
                    </div>

                    <div class="roles-perm-grid" id="matrizPermisos">
                        <?php foreach ($catalogo as $modulo => $acciones): ?>
                            <?php $etiquetaModulo = $etiquetasModulo[$modulo] ?? ucfirst(str_replace('_', ' ', (string) $modulo)); ?>
                            <div class="roles-perm-modulo" data-modulo="<?php echo roles_esc($modulo); ?>">
                                <label class="roles-perm-modulo-titulo">
                                    <input type="checkbox" class="roles-perm-toggle" data-modulo="<?php echo roles_esc($modulo); ?>">
                                    <span><?php echo roles_esc($etiquetaModulo); ?></span>
                                </label>
                                <div class="roles-perm-acciones">
                                    <?php foreach ($acciones as $accion => $etiquetaAccion): ?>
                                        <label class="roles-check">
                                            <input type="checkbox" name="permisos[]" value="<?php echo roles_esc($modulo . '.' . $accion); ?>" data-modulo="<?php echo roles_esc($modulo); ?>">
                                            <span><?php echo roles_esc($etiquetaAccion); ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="roles-modal-foot">
                    <button type="button" class="btn btn-outline-secondary" onclick="cerrarModal()">Cancelar</button>
                    <button type="submit" class="btn btn-success" id="btnGuardarRol">
                        <i class="bi bi-check2"></i> Guardar rol
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        var API_ROLES = 'db/roles_api.php';
        var CSRF_TOKEN = <?php echo json_encode(csrf_token()); ?>;
        var PUEDE_EDITAR = <?php echo $puede_editar ? 'true' : 'false'; ?>;
        var ROLES = [];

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
            var caja = document.getElementById('rolesMensaje');
            if (!caja) return;
            caja.className = 'roles-alerta ' + (tipo === 'exito' ? 'roles-alerta-exito' : 'roles-alerta-error');
            caja.textContent = String(texto == null ? '' : texto);
            caja.style.display = 'flex';

            if (mostrarMensaje._temporizador) {
                clearTimeout(mostrarMensaje._temporizador);
                mostrarMensaje._temporizador = null;
            }
            if (tipo === 'exito') {
                mostrarMensaje._temporizador = setTimeout(function() {
                    caja.style.display = 'none';
                }, 7000);
            }
        }

        // Único punto de comunicación con el endpoint.
        function pedir(action, datos) {
            var fd = new FormData();
            fd.append('action', action);
            fd.append('csrf_token', CSRF_TOKEN);

            if (datos && typeof datos === 'object') {
                Object.keys(datos).forEach(function(clave) {
                    var valor = datos[clave];
                    if (Array.isArray(valor)) {
                        valor.forEach(function(item) {
                            fd.append(clave + '[]', item);
                        });
                    } else if (valor !== undefined && valor !== null) {
                        fd.append(clave, valor);
                    }
                });
            }

            return fetch(API_ROLES, {
                method: 'POST',
                body: fd,
                credentials: 'same-origin',
                headers: {
                    'X-CSRF-Token': CSRF_TOKEN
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
                        var msg = (data && data.msg) ? data.msg : 'No se pudo completar la operación (HTTP ' + res.status + ').';
                        throw new Error(msg);
                    }
                    return data;
                });
            }).catch(function(err) {
                mostrarMensaje('error', (err && err.message) ? err.message : 'No se pudo conectar con el servidor.');
                throw err;
            });
        }

        function buscarRol(id) {
            for (var i = 0; i < ROLES.length; i++) {
                if (parseInt(ROLES[i].id, 10) === parseInt(id, 10)) return ROLES[i];
            }
            return null;
        }

        function pintarRoles(roles) {
            var tbody = document.getElementById('rolesTbody');
            var conteo = document.getElementById('rolesConteo');
            if (conteo) conteo.textContent = String(roles.length);

            if (!roles.length) {
                tbody.innerHTML = '<tr><td colspan="5" class="roles-empty"><i class="bi bi-shield"></i> Aún no hay roles. Crea el primero con “Nuevo rol”.</td></tr>';
                return;
            }

            tbody.innerHTML = roles.map(function(rol) {
                var id = parseInt(rol.id, 10) || 0;
                var esAdmin = parseInt(rol.es_admin, 10) === 1;
                var activo = parseInt(rol.activo, 10) === 1;
                var usuarios = parseInt(rol.usuarios_asignados, 10) || 0;
                var acciones = '';

                if (!PUEDE_EDITAR) {
                    acciones = '<span class="roles-muted">Solo lectura</span>';
                } else if (esAdmin) {
                    acciones =
                        '<button type="button" class="btn btn-outline-secondary btn-sm" disabled title="El rol del sistema no se puede editar"><i class="bi bi-pencil"></i> Editar</button>' +
                        '<button type="button" class="btn btn-outline-danger btn-sm" disabled title="El rol del sistema no se puede eliminar"><i class="bi bi-trash"></i> Eliminar</button>';
                } else {
                    acciones =
                        '<button type="button" class="btn btn-outline-secondary btn-sm" onclick="abrirModal(' + id + ')"><i class="bi bi-pencil"></i> Editar</button>' +
                        '<button type="button" class="btn btn-outline-danger btn-sm" onclick="eliminarRol(' + id + ')"><i class="bi bi-trash"></i> Eliminar</button>';
                }

                return '<tr>' +
                    '<td><span class="roles-nombre">' + escaparHtml(rol.nombre || 'Sin nombre') + '</span>' +
                    (esAdmin ? ' <span class="roles-badge sistema"><i class="bi bi-lock-fill"></i> Sistema</span>' : '') +
                    '</td>' +
                    '<td class="roles-desc">' + escaparHtml(rol.descripcion || '—') + '</td>' +
                    '<td class="roles-num"><i class="bi bi-person"></i> ' + usuarios + '</td>' +
                    '<td><span class="roles-badge ' + (activo ? 'activo' : 'inactivo') + '">' + (activo ? 'Activo' : 'Inactivo') + '</span></td>' +
                    '<td><div class="roles-acciones">' + acciones + '</div></td>' +
                    '</tr>';
            }).join('');
        }

        function cargarRoles() {
            var tbody = document.getElementById('rolesTbody');
            if (tbody) {
                tbody.innerHTML = '<tr><td colspan="5" class="roles-empty"><i class="bi bi-hourglass-split"></i> Cargando roles…</td></tr>';
            }

            pedir('listar').then(function(res) {
                var data = res.data || {};
                ROLES = Array.isArray(data.roles) ? data.roles : [];
                pintarRoles(ROLES);
            }).catch(function() {
                if (tbody) {
                    tbody.innerHTML = '<tr><td colspan="5" class="roles-empty"><i class="bi bi-exclamation-triangle"></i> No se pudieron cargar los roles.</td></tr>';
                }
            });
        }

        function actualizarTextoActivo() {
            var activo = document.getElementById('rolActivo').checked;
            document.getElementById('rolActivoTexto').textContent = activo ? 'Activo' : 'Inactivo';
        }

        function abrirModal(id) {
            if (!PUEDE_EDITAR) return;

            var rol = parseInt(id, 10) > 0 ? buscarRol(id) : null;
            if (parseInt(id, 10) > 0 && !rol) {
                mostrarMensaje('error', 'No se encontró el rol seleccionado.');
                return;
            }
            if (rol && parseInt(rol.es_admin, 10) === 1) {
                mostrarMensaje('error', 'El rol del sistema no se puede editar.');
                return;
            }

            document.getElementById('formRol').reset();
            document.getElementById('rolId').value = rol ? String(rol.id) : '0';
            document.getElementById('rolNombre').value = rol ? (rol.nombre || '') : '';
            document.getElementById('rolDescripcion').value = rol ? (rol.descripcion || '') : '';
            document.getElementById('rolActivo').checked = rol ? parseInt(rol.activo, 10) === 1 : true;
            actualizarTextoActivo();

            var permisos = (rol && rol.permisos && typeof rol.permisos === 'object') ? rol.permisos : {};
            document.querySelectorAll('#matrizPermisos input[name="permisos[]"]').forEach(function(chk) {
                chk.checked = Object.prototype.hasOwnProperty.call(permisos, chk.value);
            });
            sincronizarTogglesModulo();

            document.getElementById('modalRolTitulo').textContent = rol ? 'Editar rol' : 'Nuevo rol';
            document.getElementById('modalRolSub').textContent = rol
                ? 'Actualiza los datos y la matriz de permisos del rol.'
                : 'Crea un rol y marca las acciones permitidas.';
            document.getElementById('btnGuardarRol').disabled = false;

            var overlay = document.getElementById('modalRol');
            overlay.classList.add('abierto');
            overlay.setAttribute('aria-hidden', 'false');
            document.body.classList.add('roles-modal-abierto');

            setTimeout(function() {
                document.getElementById('rolNombre').focus();
            }, 50);
        }

        function cerrarModal() {
            var overlay = document.getElementById('modalRol');
            if (!overlay || !overlay.classList.contains('abierto')) return;
            overlay.classList.remove('abierto');
            overlay.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('roles-modal-abierto');
            document.getElementById('btnGuardarRol').disabled = false;
        }

        function obtenerPermisosSeleccionados() {
            var claves = [];
            document.querySelectorAll('#matrizPermisos input[name="permisos[]"]:checked').forEach(function(chk) {
                claves.push(chk.value);
            });
            return claves;
        }

        function sincronizarTogglesModulo() {
            document.querySelectorAll('#matrizPermisos .roles-perm-modulo').forEach(function(modulo) {
                var toggle = modulo.querySelector('.roles-perm-toggle');
                if (!toggle) return;

                var checks = modulo.querySelectorAll('input[name="permisos[]"]');
                var marcados = 0;
                checks.forEach(function(chk) {
                    if (chk.checked) marcados++;
                });

                toggle.checked = checks.length > 0 && marcados === checks.length;
                toggle.indeterminate = marcados > 0 && marcados < checks.length;
                modulo.classList.toggle('completo', checks.length > 0 && marcados === checks.length);
            });
        }

        function marcarTodos(estado) {
            document.querySelectorAll('#matrizPermisos input[name="permisos[]"]').forEach(function(chk) {
                chk.checked = estado;
            });
            sincronizarTogglesModulo();
        }

        function eliminarRol(id) {
            var rol = buscarRol(id);
            if (!rol) {
                mostrarMensaje('error', 'No se encontró el rol seleccionado.');
                return;
            }
            if (parseInt(rol.es_admin, 10) === 1) {
                mostrarMensaje('error', 'El rol del sistema no se puede eliminar.');
                return;
            }

            var ejecutar = function() {
                pedir('eliminar', {
                    id: parseInt(id, 10)
                }).then(function(res) {
                    mostrarMensaje('exito', res.msg || 'Rol eliminado.');
                    cargarRoles();
                }).catch(function() {
                    // pedir() ya mostró el motivo.
                });
            };

            if (typeof Swal === 'undefined') {
                if (confirm('¿Eliminar el rol "' + (rol.nombre || '') + '"? Esta acción no se puede deshacer.')) {
                    ejecutar();
                }
                return;
            }

            Swal.fire({
                icon: 'warning',
                title: '¿Eliminar rol?',
                text: 'Se eliminará el rol "' + (rol.nombre || '') + '" y su matriz de permisos. Esta acción no se puede deshacer.',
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

        document.addEventListener('change', function(e) {
            if (e.target && e.target.classList.contains('roles-perm-toggle')) {
                var modulo = e.target.getAttribute('data-modulo');
                document.querySelectorAll('#matrizPermisos input[name="permisos[]"]').forEach(function(chk) {
                    if (chk.getAttribute('data-modulo') === modulo) {
                        chk.checked = e.target.checked;
                    }
                });
                sincronizarTogglesModulo();
                return;
            }
            if (e.target && e.target.matches('#matrizPermisos input[name="permisos[]"]')) {
                sincronizarTogglesModulo();
            }
        });

        document.getElementById('formRol').addEventListener('submit', function(e) {
            e.preventDefault();
            if (!PUEDE_EDITAR) return;

            var boton = document.getElementById('btnGuardarRol');
            var id = parseInt(document.getElementById('rolId').value, 10) || 0;
            var nombre = document.getElementById('rolNombre').value.trim();
            var descripcion = document.getElementById('rolDescripcion').value.trim();
            var activo = document.getElementById('rolActivo').checked ? 1 : 0;

            if (nombre === '') {
                mostrarMensaje('error', 'El nombre del rol es obligatorio.');
                document.getElementById('rolNombre').focus();
                return;
            }
            if (nombre.length > 60) {
                mostrarMensaje('error', 'El nombre del rol no puede superar los 60 caracteres.');
                return;
            }
            if (descripcion.length > 255) {
                mostrarMensaje('error', 'La descripción no puede superar los 255 caracteres.');
                return;
            }

            boton.disabled = true;
            var datos = {
                nombre: nombre,
                descripcion: descripcion,
                activo: activo
            };
            if (id > 0) datos.id = id;

            pedir('guardar', datos).then(function(res) {
                var rolId = (res.data && res.data.id) ? parseInt(res.data.id, 10) : id;
                // Si el rol se acaba de crear, se conserva su id para que un
                // reintento actualice en vez de duplicar.
                document.getElementById('rolId').value = String(rolId);

                return pedir('permisos', {
                    rol_id: rolId,
                    permisos: obtenerPermisosSeleccionados()
                }).then(function(resPermisos) {
                    mostrarMensaje('exito', resPermisos.msg || res.msg || 'Rol guardado.');
                    cerrarModal();
                    cargarRoles();
                });
            }).catch(function() {
                // pedir() ya mostró el motivo. Si el rol llegó a crearse o
                // actualizarse, refrescamos la tabla sin cerrar el modal.
                if ((parseInt(document.getElementById('rolId').value, 10) || 0) > 0) {
                    cargarRoles();
                }
            }).finally(function() {
                boton.disabled = false;
            });
        });

        document.getElementById('rolActivo').addEventListener('change', actualizarTextoActivo);

        document.getElementById('modalRol').addEventListener('click', function(e) {
            if (e.target === this) cerrarModal();
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') cerrarModal();
        });

        (function() {
            var cont = document.getElementById('nombre_pagina');
            if (!cont) return;
            cont.innerHTML = '<div class="mb-2">' +
                '<h3 style="font-size:18px;color:var(--dash-text);font-weight:700;letter-spacing:-0.3px;margin:0;">Roles y permisos</h3>' +
                '<p style="color:var(--dash-text-muted);margin:0;font-size:13px;">Control de acceso del negocio</p>' +
                '</div>';
        })();

        cargarRoles();
    </script>
</body>

</html>
