<?php
/**
 * Pantalla de usuarios del panel.
 *
 * - Requiere el permiso `usuarios.ver` para entrar.
 * - Los listados, altas, ediciones y reseteos de clave pasan por
 *   db/usuarios_api.php, que aplica permisos, CSRF y auditoría.
 * - Convención del sistema: status = 0 es ACTIVO; status = 1 es INACTIVO.
 */

require_once('includes/requires.php');

require_once('../../configurar/auth.php');
require_once('../../configurar/csrf.php');
require_once('../../configurar/auditoria.php');
require_once('../../configurar/usuarios_repo.php');
require_once('../../configurar/roles_repo.php');

$bss_id = (int) $_SESSION['bss_id'];
$usuario_id = (int) $_SESSION['id'];

auth_exigir($conexion, $bss_id, $usuario_id, 'usuarios', 'ver', false);

$topnav = topnav();

$puede_crear = auth_puede($conexion, $bss_id, $usuario_id, 'usuarios', 'crear');
$puede_editar = auth_puede($conexion, $bss_id, $usuario_id, 'usuarios', 'editar');
$puede_reset = auth_puede($conexion, $bss_id, $usuario_id, 'usuarios', 'reset');

$roles_disponibles = roles_listar($conexion, $bss_id, true);

// Sucursales del negocio: los selects se renderizan con PHP y el JS no los
// reconstruye (una sola fuente de opciones durante la vida de la página).
$sucursales = [];
$stmtSucursales = $conexion->prepare(
    'SELECT `id`, `nombre`, `principal`
     FROM `sucursales`
     WHERE `bss_id` = ?
     ORDER BY `principal` DESC, `nombre` ASC'
);
if ($stmtSucursales) {
    $stmtSucursales->bind_param('i', $bss_id);
    $stmtSucursales->execute();
    $resSucursales = $stmtSucursales->get_result();
    if ($resSucursales) {
        while ($filaSucursal = $resSucursales->fetch_assoc()) {
            $sucursales[] = $filaSucursal;
        }
    }
    $stmtSucursales->close();
}

$sucursal_sesion = (int) ($_SESSION['sucursal'] ?? 0);

$e = static fn(mixed $valor): string => htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <title>Usuarios | Seguridad</title>
    <?php require_once('includes/headers.php'); ?>
    <style>
        .usuarios-page {
            padding: 24px;
            max-width: 1400px;
        }

        .usuarios-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
            margin-bottom: 22px;
        }

        .usuarios-header h2 {
            font-size: 1.35rem;
            font-weight: 600;
            color: var(--dash-text);
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 0;
        }

        .usuarios-header h2 i {
            color: var(--dash-mint);
        }

        .usuarios-header p {
            margin: 6px 0 0;
            font-size: 0.82rem;
            color: var(--dash-text-muted);
        }

        .usuarios-header-acciones {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .usuarios-card {
            background: var(--dash-card);
            border: 1px solid var(--dash-border);
            border-radius: 14px;
            padding: 20px;
            margin-bottom: 20px;
        }

        .usuarios-filtros {
            display: flex;
            align-items: flex-end;
            gap: 14px;
            flex-wrap: wrap;
        }

        .usuarios-campo {
            display: flex;
            flex-direction: column;
            gap: 6px;
            min-width: 170px;
        }

        .usuarios-campo-q {
            flex: 1 1 260px;
        }

        .usuarios-campo label {
            margin: 0;
        }

        .usuarios-campo .form-control {
            height: 40px;
            font-size: 0.88rem;
        }

        .usuarios-card-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 14px;
        }

        .usuarios-card-head h3 {
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 0;
            font-size: 0.95rem;
            font-weight: 600;
            color: var(--dash-text);
        }

        .usuarios-card-head h3 i {
            color: var(--dash-mint);
        }

        .usuarios-contador {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 24px;
            height: 22px;
            padding: 0 8px;
            border-radius: 99px;
            background: rgba(163, 10, 18, 0.1);
            color: var(--dash-mint);
            font-size: 0.72rem;
            font-weight: 700;
        }

        .usuarios-table-wrap {
            overflow-x: auto;
        }

        .usuarios-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.82rem;
        }

        .usuarios-table th {
            padding: 0 12px 10px;
            color: var(--dash-text-muted);
            font-size: 0.68rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            text-align: left;
            border-bottom: 1px solid var(--dash-border);
            white-space: nowrap;
        }

        .usuarios-table td {
            padding: 12px;
            color: var(--dash-text);
            border-bottom: 1px solid var(--dash-border);
            vertical-align: middle;
        }

        .usuarios-table tbody tr:last-child td {
            border-bottom: none;
        }

        .usuarios-table tbody tr:hover {
            background: rgba(163, 10, 18, 0.03);
        }

        .usuarios-nombre {
            font-weight: 600;
            white-space: nowrap;
        }

        .usuarios-sub {
            display: block;
            margin-top: 2px;
            font-size: 0.7rem;
            font-weight: 400;
            color: var(--dash-warning, #b26a00);
        }

        .usuarios-muted {
            color: var(--dash-text-muted);
        }

        .usuarios-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 99px;
            font-size: 0.7rem;
            font-weight: 600;
            white-space: nowrap;
        }

        .usuarios-badge::before {
            content: '';
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: currentColor;
        }

        .usuarios-badge.ok {
            background: rgba(60, 110, 82, 0.12);
            color: var(--jta-success, #3C6E52);
        }

        .usuarios-badge.off {
            background: rgba(179, 38, 30, 0.12);
            color: var(--jta-danger, #B3261E);
        }

        .usuarios-badge.admin {
            background: rgba(163, 10, 18, 0.1);
            color: var(--dash-mint);
        }

        .usuarios-badge.usuario {
            background: rgba(106, 90, 76, 0.1);
            color: var(--dash-text-muted);
        }

        .usuarios-acciones {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
            min-width: 210px;
        }

        .usuarios-acciones .btn {
            font-size: 0.72rem;
            padding: 5px 9px;
            white-space: nowrap;
        }

        .usuarios-empty {
            text-align: center;
            padding: 34px 18px !important;
            color: var(--dash-text-muted) !important;
            font-size: 0.85rem;
        }

        .usuarios-error-texto {
            color: var(--jta-danger, #B3261E) !important;
        }

        .usuarios-hint {
            display: flex;
            align-items: flex-start;
            gap: 6px;
            margin: 12px 0 0;
            font-size: 0.75rem;
            color: var(--dash-text-muted);
        }

        .usuarios-hint i {
            color: var(--dash-mint);
            margin-top: 2px;
        }

        .usuarios-clave-generada {
            margin-top: 10px;
            padding: 10px 12px;
            border-radius: 8px;
            background: #FFFFFF;
            border: 1px dashed var(--jta-danger, #B3261E);
            font-size: 1.05rem;
            letter-spacing: 0.06em;
            word-break: break-all;
        }

        .usuarios-clave-generada code {
            color: var(--jta-ink);
            font-size: 1.05rem;
            font-weight: 700;
        }

        .usuarios-modal .modal-body label {
            font-size: 0.78rem;
            margin-bottom: 4px;
        }

        .usuarios-modal .custom-control-label {
            font-size: 0.82rem;
        }

        .usuarios-modal .form-text {
            font-size: 0.73rem;
        }

        @media (max-width: 640px) {
            .usuarios-page {
                padding: 16px;
            }

            .usuarios-card {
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
                <div class="usuarios-page">
                    <div class="usuarios-header">
                        <div>
                            <h2><i class="bi bi-people"></i> Usuarios</h2>
                            <p>Administra el acceso al panel, el rol y la sucursal de cada persona del negocio.</p>
                        </div>
                        <div class="usuarios-header-acciones">
                            <button type="button" class="btn btn-outline-secondary" id="btnMiClave">
                                <i class="bi bi-key"></i> Mi contraseña
                            </button>
                            <?php if ($puede_crear): ?>
                                <button type="button" class="btn btn-success" id="btnNuevoUsuario">
                                    <i class="bi bi-plus-lg"></i> Nuevo usuario
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="usuarios-card">
                        <div class="usuarios-filtros">
                            <div class="usuarios-campo usuarios-campo-q">
                                <label for="filtroQ">Buscar</label>
                                <input
                                    type="text"
                                    id="filtroQ"
                                    class="form-control"
                                    placeholder="Nombre, usuario o correo"
                                    autocomplete="off">
                            </div>
                            <div class="usuarios-campo">
                                <label for="filtroRol">Rol</label>
                                <select id="filtroRol" class="form-control">
                                    <option value="">Todos</option>
                                    <?php foreach ($roles_disponibles as $rol): ?>
                                        <option value="<?php echo (int) $rol['id']; ?>">
                                            <?php echo $e($rol['nombre']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="usuarios-campo">
                                <label for="filtroEstado">Estado</label>
                                <select id="filtroEstado" class="form-control">
                                    <option value="">Todos</option>
                                    <option value="0">Activos</option>
                                    <option value="1">Inactivos</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="usuarios-card">
                        <div class="usuarios-card-head">
                            <h3>
                                <i class="bi bi-list-ul"></i> Listado
                                <span class="usuarios-contador" id="contadorUsuarios">0</span>
                            </h3>
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="btnRecargar">
                                <i class="bi bi-arrow-clockwise"></i> Actualizar
                            </button>
                        </div>
                        <div class="usuarios-table-wrap">
                            <table class="usuarios-table">
                                <thead>
                                    <tr>
                                        <th>Nombre</th>
                                        <th>Usuario</th>
                                        <th>Correo</th>
                                        <th>Nivel</th>
                                        <th>Rol</th>
                                        <th>Sucursal</th>
                                        <th>Estado</th>
                                        <th>Último acceso</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody id="tablaUsuarios">
                                    <tr>
                                        <td colspan="9" class="usuarios-empty">Cargando...</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <p class="usuarios-hint">
                            <i class="bi bi-info-circle"></i>
                            <span>«Activo» significa que la persona puede iniciar sesión. Los usuarios desactivados conservan su historial y sus registros.</span>
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Alta y edición -->
    <div class="modal fade usuarios-modal" id="modalUsuario" tabindex="-1" role="dialog" aria-labelledby="tituloModalUsuario" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
            <div class="modal-content">
                <form id="formUsuario" novalidate>
                    <div class="modal-header">
                        <h5 class="modal-title" id="tituloModalUsuario">Nuevo usuario</h5>
                        <button type="button" class="close" data-bs-dismiss="modal" aria-label="Cerrar">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-danger" id="errorUsuario" style="display:none;" role="alert"></div>
                        <input type="hidden" id="campoId" name="id" value="0">

                        <div class="form-group">
                            <label for="campoNombre">Nombre completo *</label>
                            <input type="text" id="campoNombre" name="nombre" class="form-control" maxlength="40" autocomplete="off">
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-6">
                                <label for="campoUsuario">Usuario *</label>
                                <input type="text" id="campoUsuario" name="usuario" class="form-control" maxlength="40" autocomplete="off" title="Sin espacios">
                            </div>
                            <div class="form-group col-md-6">
                                <label for="campoEmail">Correo</label>
                                <input type="email" id="campoEmail" name="email" class="form-control" maxlength="255" autocomplete="off">
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-6">
                                <label for="campoNivel">Nivel *</label>
                                <select id="campoNivel" name="nivel" class="form-control">
                                    <option value="1">Administrador (nivel 1)</option>
                                    <option value="2">Usuario (nivel 2)</option>
                                </select>
                                <small class="form-text text-muted">Los administradores tienen acceso total al panel.</small>
                            </div>
                            <div class="form-group col-md-6">
                                <label for="campoRol">Rol *</label>
                                <select id="campoRol" name="rol_id" class="form-control">
                                    <option value="">— Sin rol (solo administrador) —</option>
                                    <?php foreach ($roles_disponibles as $rol): ?>
                                        <option value="<?php echo (int) $rol['id']; ?>">
                                            <?php echo $e($rol['nombre']); ?><?php echo ((int) $rol['es_admin'] === 1) ? ' · acceso total' : ''; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="form-text text-muted" id="ayudaRol">Obligatorio para usuarios nivel 2.</small>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="campoSucursal">Sucursal *</label>
                            <select id="campoSucursal" name="id_sucursal" class="form-control">
                                <option value="">— Seleccione —</option>
                                <?php foreach ($sucursales as $sucursal): ?>
                                    <option value="<?php echo (int) $sucursal['id']; ?>">
                                        <?php echo $e($sucursal['nombre']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="campoClave">Contraseña <span id="ayudaClave">*</span></label>
                            <input type="password" id="campoClave" name="clave" class="form-control" minlength="8" maxlength="72" autocomplete="new-password">
                            <small class="form-text text-muted" id="notaClave">Mínimo 8 caracteres, al menos una letra y un dígito, sin espacios.</small>
                        </div>

                        <div class="custom-control custom-checkbox" id="grupoDebeCambiar" style="display:none;">
                            <input type="checkbox" class="custom-control-input" id="campoDebeCambiar" name="debe_cambiar_clave" value="1">
                            <label class="custom-control-label" for="campoDebeCambiar">Debe cambiar la clave en el próximo acceso</label>
                        </div>

                        <p class="usuarios-hint" id="notaAutoEdicion" style="display:none;">
                            <i class="bi bi-shield-lock"></i>
                            <span>No puede desactivar su propio usuario ni quitarse el nivel de administrador.</span>
                        </p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-success" id="btnGuardarUsuario">
                            <i class="bi bi-check2"></i> Guardar
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Restablecer clave -->
    <div class="modal fade usuarios-modal" id="modalReset" tabindex="-1" role="dialog" aria-labelledby="tituloModalReset" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <form id="formReset" novalidate>
                    <div class="modal-header">
                        <h5 class="modal-title" id="tituloModalReset">Restablecer clave</h5>
                        <button type="button" class="close" data-bs-dismiss="modal" aria-label="Cerrar">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-danger" id="errorReset" style="display:none;" role="alert"></div>
                        <input type="hidden" id="resetId" name="id" value="0">

                        <p class="mb-3">
                            Cuenta: <strong id="resetNombre"></strong>
                            <span class="usuarios-muted">(@<span id="resetUsuario"></span>)</span>
                        </p>

                        <div class="form-group">
                            <label for="campoResetClave">Nueva clave</label>
                            <div class="input-group">
                                <input type="text" id="campoResetClave" name="clave" class="form-control" minlength="8" maxlength="72" autocomplete="off" spellcheck="false">
                                <div class="input-group-append">
                                    <button type="button" class="btn btn-outline-secondary" id="btnGenerarClave">
                                        <i class="bi bi-shuffle"></i> Generar
                                    </button>
                                </div>
                            </div>
                            <small class="form-text text-muted">
                                Mínimo 8 caracteres, al menos una letra y un dígito, sin espacios.
                                El usuario deberá cambiarla en su próximo acceso. Si usa «Generar», la
                                clave se mostrará una sola vez: guárdela en ese momento.
                            </small>
                        </div>

                        <div class="alert alert-warning" id="avisoUnaVez" style="display:none;" role="alert">
                            <strong>Anote la clave ahora:</strong> se muestra una sola vez y no se podrá consultar después.
                            <div class="usuarios-clave-generada"><code id="claveGenerada"></code></div>
                        </div>

                        <p class="usuarios-hint">
                            <i class="bi bi-info-circle"></i>
                            <span>«Generar» crea una clave temporal y la aplica de inmediato, sin esperar al botón de restablecer.</span>
                        </p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
                        <button type="submit" class="btn btn-success" id="btnResetear">
                            <i class="bi bi-key"></i> Restablecer clave
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Mi contraseña -->
    <div class="modal fade usuarios-modal" id="modalPerfil" tabindex="-1" role="dialog" aria-labelledby="tituloModalPerfil" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <form id="formPerfil" novalidate>
                    <div class="modal-header">
                        <h5 class="modal-title" id="tituloModalPerfil">Cambiar mi contraseña</h5>
                        <button type="button" class="close" data-bs-dismiss="modal" aria-label="Cerrar">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-danger" id="errorPerfil" style="display:none;" role="alert"></div>

                        <div class="form-group">
                            <label for="perfilClave">Nueva contraseña</label>
                            <input type="password" id="perfilClave" class="form-control" minlength="8" maxlength="72" autocomplete="new-password">
                            <small class="form-text text-muted">Mínimo 8 caracteres, al menos una letra y un dígito, sin espacios.</small>
                        </div>
                        <div class="form-group mb-0">
                            <label for="perfilClave2">Repetir la nueva contraseña</label>
                            <input type="password" id="perfilClave2" class="form-control" minlength="8" maxlength="72" autocomplete="new-password">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-success" id="btnCambiarPerfil">
                            <i class="bi bi-check2-circle"></i> Cambiar mi contraseña
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Bootstrap 5 (modales) -->
    <script src="../vendors/bootstrap5/js/bootstrap.bundle.min.js"></script>
    <script>
        var API_USUARIOS = 'db/usuarios_api.php';
        var CSRF_TOKEN = <?php echo json_encode(csrf_token(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
        var USUARIO_SESION = <?php echo (int) $usuario_id; ?>;
        var SUCURSAL_SESION = <?php echo (int) $sucursal_sesion; ?>;
        var PUEDE_EDITAR = <?php echo $puede_editar ? 'true' : 'false'; ?>;
        var PUEDE_RESET = <?php echo $puede_reset ? 'true' : 'false'; ?>;
        var POLITICA = { minimo: 8, maximo: 72 };

        var USUARIOS = {};
        var peticionUsuarios = 0;
        var temporizadorBusqueda = null;
        var resetIdActual = 0;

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

        function aEntero(valor) {
            var numero = parseInt(valor, 10);
            return isNaN(numero) ? 0 : numero;
        }

        function formatearFechaHora(valor) {
            if (!valor) return '—';
            var texto = String(valor);
            var partes = texto.match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);
            if (!partes) return texto;
            return partes[3] + '/' + partes[2] + '/' + partes[1] + ' ' + partes[4] + ':' + partes[5];
        }

        function aviso(icono, titulo, texto) {
            if (typeof Swal === 'undefined') {
                alert(titulo + ': ' + texto);
                return;
            }
            Swal.fire({
                icon: icono,
                title: titulo,
                text: texto,
                background: '#FFFFFF',
                color: '#241A15',
                confirmButtonColor: '#A30A12'
            });
        }

        function confirmar(titulo, texto, textoBoton) {
            if (typeof Swal === 'undefined') {
                return Promise.resolve(window.confirm(titulo + '\n\n' + texto));
            }
            return Swal.fire({
                icon: 'warning',
                title: titulo,
                text: texto,
                showCancelButton: true,
                confirmButtonText: textoBoton || 'Sí, continuar',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#A30A12',
                cancelButtonColor: '#6A5A4C',
                background: '#FFFFFF',
                color: '#241A15',
                reverseButtons: true
            }).then(function(resultado) {
                return resultado.isConfirmed === true;
            });
        }

        function mostrarModal(id) {
            var modal = document.getElementById(id);
            if (!modal) return;
            if (window.bootstrap && window.bootstrap.Modal) {
                window.bootstrap.Modal.getOrCreateInstance(modal).show();
                return;
            }
            if (window.jQuery && window.jQuery.fn && window.jQuery.fn.modal) {
                window.jQuery(modal).modal('show');
                return;
            }
            modal.classList.add('show');
            modal.style.display = 'block';
        }

        function cerrarModal(id) {
            var modal = document.getElementById(id);
            if (!modal) return;
            if (window.bootstrap && window.bootstrap.Modal) {
                var instancia = window.bootstrap.Modal.getInstance(modal);
                if (instancia) instancia.hide();
                return;
            }
            if (window.jQuery && window.jQuery.fn && window.jQuery.fn.modal) {
                window.jQuery(modal).modal('hide');
                return;
            }
            modal.classList.remove('show');
            modal.style.display = 'none';
        }

        function mostrarAlerta(id, mensaje) {
            var caja = document.getElementById(id);
            if (!caja) return;
            if (!mensaje) {
                caja.textContent = '';
                caja.style.display = 'none';
                return;
            }
            caja.textContent = mensaje;
            caja.style.display = 'block';
        }

        function validarClave(clave) {
            var minimo = aEntero(POLITICA.minimo) || 8;
            var maximo = aEntero(POLITICA.maximo) || 72;

            if (!clave) {
                return 'La contraseña es obligatoria.';
            }
            if (clave.length < minimo) {
                return 'La contraseña debe tener al menos ' + minimo + ' caracteres.';
            }
            if (clave.length > maximo) {
                return 'La contraseña no puede superar los ' + maximo + ' caracteres.';
            }
            if (/\s/.test(clave)) {
                return 'La contraseña no puede contener espacios.';
            }
            if (!/\p{L}/u.test(clave)) {
                return 'La contraseña debe incluir al menos una letra.';
            }
            if (!/\d/.test(clave)) {
                return 'La contraseña debe incluir al menos un dígito.';
            }

            return '';
        }

        function leerRespuesta(res) {
            return res.text().then(function(texto) {
                var json = null;
                try {
                    json = JSON.parse(texto);
                } catch (error) {
                    json = null;
                }
                if (!json || typeof json !== 'object') {
                    throw new Error('El servidor devolvió una respuesta no válida.');
                }
                if (!json.ok) {
                    throw new Error(json.msg || 'No se pudo completar la operación.');
                }
                return json;
            });
        }

        function enviarApi(formData) {
            formData.append('csrf_token', CSRF_TOKEN);
            return fetch(API_USUARIOS, {
                method: 'POST',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            }).then(leerRespuesta);
        }

        function pedirApi(datos) {
            var formData = new FormData();
            Object.keys(datos).forEach(function(clave) {
                var valor = datos[clave];
                if (valor === undefined || valor === null) return;
                formData.append(clave, String(valor));
            });
            return enviarApi(formData);
        }

        function cargarUsuarios() {
            var tbody = document.getElementById('tablaUsuarios');
            var contador = document.getElementById('contadorUsuarios');
            var numeroPeticion = ++peticionUsuarios;

            tbody.innerHTML = '<tr><td colspan="9" class="usuarios-empty">Cargando...</td></tr>';

            pedirApi({
                action: 'listar',
                q: document.getElementById('filtroQ').value.trim(),
                rol_id: document.getElementById('filtroRol').value,
                status: document.getElementById('filtroEstado').value
            }).then(function(respuesta) {
                if (numeroPeticion !== peticionUsuarios) return;
                var data = respuesta.data || {};
                if (data.politica && data.politica.minimo) {
                    POLITICA = data.politica;
                }
                renderizarTabla(data.usuarios || []);
            }).catch(function(error) {
                if (numeroPeticion !== peticionUsuarios) return;
                contador.textContent = '0';
                USUARIOS = {};
                tbody.innerHTML = '<tr><td colspan="9" class="usuarios-empty usuarios-error-texto">' +
                    escaparHtml(error.message) + '</td></tr>';
            });
        }

        function renderizarTabla(filas) {
            var tbody = document.getElementById('tablaUsuarios');
            var contador = document.getElementById('contadorUsuarios');

            USUARIOS = {};
            contador.textContent = String(filas.length);

            if (!filas.length) {
                tbody.innerHTML = '<tr><td colspan="9" class="usuarios-empty">' +
                    'No hay usuarios que coincidan con el filtro.' +
                    '</td></tr>';
                return;
            }

            tbody.innerHTML = filas.map(function(usuario) {
                USUARIOS[String(usuario.id)] = usuario;
                return filaUsuario(usuario);
            }).join('');
        }

        function filaUsuario(usuario) {
            var id = aEntero(usuario.id);
            var activo = aEntero(usuario.status) === 0;
            var esAdmin = aEntero(usuario.nivel) === 1;
            var debeCambiar = aEntero(usuario.debe_cambiar_clave) === 1;

            var badgeNivel = '<span class="usuarios-badge ' + (esAdmin ? 'admin' : 'usuario') + '">' +
                (esAdmin ? 'Administrador' : 'Usuario') + '</span>';

            var badgeEstado = '<span class="usuarios-badge ' + (activo ? 'ok' : 'off') + '">' +
                (activo ? 'Activo' : 'Inactivo') + '</span>';

            var acciones = '';

            if (PUEDE_EDITAR) {
                acciones += '<button type="button" class="btn btn-outline-secondary btn-sm" ' +
                    'onclick="abrirEdicion(' + id + ')" title="Editar usuario">' +
                    '<i class="bi bi-pencil"></i> Editar</button>';
            }

            if (PUEDE_RESET) {
                acciones += '<button type="button" class="btn btn-outline-secondary btn-sm" ' +
                    'onclick="abrirReset(' + id + ')" title="Restablecer clave">' +
                    '<i class="bi bi-key"></i> Clave</button>';
            }

            if (PUEDE_EDITAR) {
                if (id === USUARIO_SESION) {
                    acciones += '<button type="button" class="btn btn-outline-danger btn-sm" disabled ' +
                        'title="No puede desactivar su propio usuario">' +
                        '<i class="bi bi-lock"></i> ' + (activo ? 'Desactivar' : 'Activar') + '</button>';
                } else {
                    acciones += '<button type="button" class="btn ' +
                        (activo ? 'btn-outline-danger' : 'btn-outline-success') + ' btn-sm" ' +
                        'onclick="alternarEstado(' + id + ')" ' +
                        'title="' + (activo ? 'Desactivar usuario' : 'Activar usuario') + '">' +
                        '<i class="bi ' + (activo ? 'bi-person-x' : 'bi-person-check') + '"></i> ' +
                        (activo ? 'Desactivar' : 'Activar') + '</button>';
                }
            }

            if (acciones === '') {
                acciones = '<span class="usuarios-muted">—</span>';
            }

            return '<tr>' +
                '<td><span class="usuarios-nombre">' + escaparHtml(usuario.nombre || '—') + '</span>' +
                (debeCambiar ? '<span class="usuarios-sub">Debe cambiar la clave</span>' : '') +
                '</td>' +
                '<td>' + escaparHtml(usuario.usuario || '—') + '</td>' +
                '<td>' + (usuario.email ? escaparHtml(usuario.email) : '<span class="usuarios-muted">—</span>') + '</td>' +
                '<td>' + badgeNivel + '</td>' +
                '<td>' + (usuario.rol_nombre ? escaparHtml(usuario.rol_nombre) : '<span class="usuarios-muted">Sin rol</span>') + '</td>' +
                '<td>' + (usuario.sucursal_nombre ? escaparHtml(usuario.sucursal_nombre) : '<span class="usuarios-muted">—</span>') + '</td>' +
                '<td>' + badgeEstado + '</td>' +
                '<td>' + escaparHtml(formatearFechaHora(usuario.ultimo_acceso)) + '</td>' +
                '<td><div class="usuarios-acciones">' + acciones + '</div></td>' +
                '</tr>';
        }

        function limpiarOpcionesTemporales() {
            document.querySelectorAll('#campoRol option[data-temporal="1"], #campoSucursal option[data-temporal="1"]')
                .forEach(function(opcion) {
                    opcion.remove();
                });
        }

        function sincronizarNivel() {
            var nivel = document.getElementById('campoNivel').value;
            var rol = document.getElementById('campoRol');
            var ayuda = document.getElementById('ayudaRol');

            rol.required = (nivel === '2');
            ayuda.textContent = (nivel === '2')
                ? 'Obligatorio para usuarios nivel 2.'
                : 'Opcional para administradores.';
        }

        function abrirNuevoUsuario() {
            var form = document.getElementById('formUsuario');
            form.reset();
            limpiarOpcionesTemporales();

            document.getElementById('campoId').value = '0';
            document.getElementById('tituloModalUsuario').textContent = 'Nuevo usuario';
            document.getElementById('campoNivel').value = '2';
            document.getElementById('campoRol').value = '';
            document.getElementById('campoDebeCambiar').checked = false;
            document.getElementById('grupoDebeCambiar').style.display = 'none';
            document.getElementById('notaAutoEdicion').style.display = 'none';

            var campoSucursal = document.getElementById('campoSucursal');
            campoSucursal.value = '';
            if (SUCURSAL_SESION > 0) {
                var opcionSesion = campoSucursal.querySelector('option[value="' + SUCURSAL_SESION + '"]');
                if (opcionSesion) campoSucursal.value = String(SUCURSAL_SESION);
            }

            var campoClave = document.getElementById('campoClave');
            campoClave.value = '';
            campoClave.required = true;
            document.getElementById('ayudaClave').textContent = '*';
            document.getElementById('notaClave').textContent =
                'Mínimo 8 caracteres, al menos una letra y un dígito, sin espacios.';

            mostrarAlerta('errorUsuario', '');
            sincronizarNivel();
            mostrarModal('modalUsuario');
        }

        function abrirEdicion(id) {
            pedirApi({ action: 'obtener', id: id }).then(function(respuesta) {
                var usuario = (respuesta.data && respuesta.data.usuario) ? respuesta.data.usuario : null;
                if (!usuario) {
                    aviso('error', 'No se pudo abrir', 'El usuario no está disponible.');
                    return;
                }

                var form = document.getElementById('formUsuario');
                form.reset();
                limpiarOpcionesTemporales();

                var idUsuario = aEntero(usuario.id);
                var esAdmin = aEntero(usuario.nivel) === 1;

                document.getElementById('campoId').value = String(idUsuario);
                document.getElementById('tituloModalUsuario').textContent = 'Editar usuario';
                document.getElementById('campoNombre').value = usuario.nombre || '';
                document.getElementById('campoUsuario').value = usuario.usuario || '';
                document.getElementById('campoEmail').value = usuario.email || '';
                document.getElementById('campoNivel').value = esAdmin ? '1' : '2';

                var rol = document.getElementById('campoRol');
                var rolId = aEntero(usuario.rol_id);
                if (rolId > 0 && !rol.querySelector('option[value="' + rolId + '"]')) {
                    // Rol inactivo o ya inexistente: se muestra para no cambiarlo
                    // en silencio; al guardar, el repo pedirá elegir uno activo.
                    var opcionRol = new Option((usuario.rol_nombre || 'Rol actual') + ' (no disponible)', String(rolId));
                    opcionRol.setAttribute('data-temporal', '1');
                    rol.add(opcionRol);
                }
                rol.value = rolId > 0 ? String(rolId) : '';

                var campoSucursal = document.getElementById('campoSucursal');
                var sucursalId = aEntero(usuario.id_sucursal);
                if (sucursalId > 0 && !campoSucursal.querySelector('option[value="' + sucursalId + '"]')) {
                    var opcionSucursal = new Option(usuario.sucursal_nombre || 'Sucursal actual', String(sucursalId));
                    opcionSucursal.setAttribute('data-temporal', '1');
                    campoSucursal.add(opcionSucursal);
                }
                campoSucursal.value = sucursalId > 0 ? String(sucursalId) : '';

                var campoClave = document.getElementById('campoClave');
                campoClave.value = '';
                campoClave.required = false;
                document.getElementById('ayudaClave').textContent = '(vacía = no cambiar)';
                document.getElementById('notaClave').textContent =
                    'Déjela vacía para conservar la contraseña actual. Si escribe una nueva, debe cumplir la política.';

                document.getElementById('grupoDebeCambiar').style.display = 'block';
                document.getElementById('campoDebeCambiar').checked =
                    aEntero(usuario.debe_cambiar_clave) === 1;
                document.getElementById('notaAutoEdicion').style.display =
                    (idUsuario === USUARIO_SESION) ? 'block' : 'none';

                mostrarAlerta('errorUsuario', '');
                sincronizarNivel();
                mostrarModal('modalUsuario');
            }).catch(function(error) {
                aviso('error', 'No se pudo abrir', error.message);
            });
        }

        function validarFormularioUsuario(esEdicion) {
            var nombre = document.getElementById('campoNombre').value.trim();
            var usuario = document.getElementById('campoUsuario').value.trim();
            var email = document.getElementById('campoEmail').value.trim();
            var nivel = document.getElementById('campoNivel').value;
            var rolId = document.getElementById('campoRol').value;
            var sucursalId = document.getElementById('campoSucursal').value;
            var clave = document.getElementById('campoClave').value;

            if (nombre === '') return 'El nombre es obligatorio.';
            if (nombre.length > 40) return 'El nombre no puede superar los 40 caracteres.';

            if (usuario === '') return 'El usuario es obligatorio.';
            if (usuario.length > 40) return 'El usuario no puede superar los 40 caracteres.';
            if (/\s/.test(usuario)) return 'El usuario no puede contener espacios.';

            if (email !== '' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                return 'El correo electrónico no es válido.';
            }

            if (nivel !== '1' && nivel !== '2') return 'Seleccione un nivel válido.';
            if (nivel === '2' && rolId === '') return 'Debe seleccionar un rol para el usuario.';
            if (sucursalId === '' || aEntero(sucursalId) <= 0) return 'La sucursal es obligatoria.';

            if (!esEdicion || clave !== '') {
                var errorClave = validarClave(clave);
                if (errorClave !== '') return errorClave;
            }

            return '';
        }

        function alternarEstado(id) {
            var usuario = USUARIOS[String(id)];
            if (!usuario) return;

            var activo = aEntero(usuario.status) === 0;
            var nombre = usuario.nombre || usuario.usuario || 'este usuario';
            var texto = activo
                ? 'No podrá iniciar sesión hasta que lo reactive. Sus registros se conservan.'
                : 'Podrá iniciar sesión de nuevo con sus credenciales actuales.';

            confirmar(
                activo ? '¿Desactivar usuario?' : '¿Activar usuario?',
                nombre + '. ' + texto,
                activo ? 'Sí, desactivar' : 'Sí, activar'
            ).then(function(confirmado) {
                if (!confirmado) return;

                pedirApi({ action: 'alternar', id: id }).then(function(respuesta) {
                    aviso('success', activo ? 'Usuario desactivado' : 'Usuario activado', respuesta.msg);
                    cargarUsuarios();
                }).catch(function(error) {
                    aviso('error', 'No se pudo cambiar el estado', error.message);
                });
            });
        }

        function abrirReset(id) {
            var usuario = USUARIOS[String(id)];
            if (!usuario) {
                aviso('error', 'No se pudo abrir', 'El usuario no está disponible.');
                return;
            }

            resetIdActual = aEntero(id);

            var form = document.getElementById('formReset');
            form.reset();
            document.getElementById('resetId').value = String(resetIdActual);
            document.getElementById('resetNombre').textContent = usuario.nombre || '—';
            document.getElementById('resetUsuario').textContent = usuario.usuario || '—';

            var campo = document.getElementById('campoResetClave');
            campo.value = '';
            campo.readOnly = false;

            var avisoClave = document.getElementById('avisoUnaVez');
            avisoClave.style.display = 'none';
            document.getElementById('claveGenerada').textContent = '';

            document.getElementById('btnResetear').style.display = 'inline-block';
            document.getElementById('btnResetear').disabled = false;
            document.getElementById('btnGenerarClave').disabled = false;

            mostrarAlerta('errorReset', '');
            mostrarModal('modalReset');
        }

        function generarClaveTemporal() {
            if (resetIdActual <= 0) return;

            var usuario = USUARIOS[String(resetIdActual)] || {};
            var nombre = usuario.nombre || usuario.usuario || 'este usuario';

            confirmar(
                '¿Generar clave temporal?',
                'Se generará y aplicará una clave nueva a ' + nombre +
                '. La clave se mostrará una sola vez.',
                'Sí, generar'
            ).then(function(confirmado) {
                if (!confirmado) return;

                var botonGenerar = document.getElementById('btnGenerarClave');
                var botonResetear = document.getElementById('btnResetear');
                botonGenerar.disabled = true;
                botonResetear.disabled = true;
                mostrarAlerta('errorReset', '');

                pedirApi({
                    action: 'reset_clave',
                    id: resetIdActual,
                    clave: '',
                    generar: '1'
                }).then(function(respuesta) {
                    var clave = (respuesta.data && respuesta.data.clave_temporal)
                        ? String(respuesta.data.clave_temporal)
                        : '';

                    var campo = document.getElementById('campoResetClave');
                    campo.value = clave;
                    campo.readOnly = true;

                    document.getElementById('claveGenerada').textContent = clave;
                    document.getElementById('avisoUnaVez').style.display = 'block';
                    document.getElementById('btnResetear').style.display = 'none';
                    botonGenerar.disabled = true;

                    cargarUsuarios();
                }).catch(function(error) {
                    botonGenerar.disabled = false;
                    botonResetear.disabled = false;
                    mostrarAlerta('errorReset', error.message);
                });
            });
        }

        function abrirPerfil() {
            document.getElementById('formPerfil').reset();
            mostrarAlerta('errorPerfil', '');
            mostrarModal('modalPerfil');
        }

        document.addEventListener('DOMContentLoaded', function() {
            // Filtros
            document.getElementById('filtroRol').addEventListener('change', cargarUsuarios);
            document.getElementById('filtroEstado').addEventListener('change', cargarUsuarios);
            document.getElementById('filtroQ').addEventListener('input', function() {
                clearTimeout(temporizadorBusqueda);
                temporizadorBusqueda = setTimeout(cargarUsuarios, 300);
            });
            document.getElementById('filtroQ').addEventListener('keydown', function(evento) {
                if (evento.key === 'Enter') {
                    evento.preventDefault();
                    clearTimeout(temporizadorBusqueda);
                    cargarUsuarios();
                }
            });
            document.getElementById('btnRecargar').addEventListener('click', cargarUsuarios);

            // Cabecera
            var btnNuevo = document.getElementById('btnNuevoUsuario');
            if (btnNuevo) btnNuevo.addEventListener('click', abrirNuevoUsuario);
            document.getElementById('btnMiClave').addEventListener('click', abrirPerfil);

            // Alta y edición
            document.getElementById('campoNivel').addEventListener('change', sincronizarNivel);

            document.getElementById('formUsuario').addEventListener('submit', function(evento) {
                evento.preventDefault();

                var esEdicion = aEntero(document.getElementById('campoId').value) > 0;
                var error = validarFormularioUsuario(esEdicion);
                if (error !== '') {
                    mostrarAlerta('errorUsuario', error);
                    return;
                }

                mostrarAlerta('errorUsuario', '');

                var formData = new FormData(document.getElementById('formUsuario'));
                formData.set('id', String(aEntero(document.getElementById('campoId').value)));
                formData.delete('debe_cambiar_clave');
                formData.append(
                    'debe_cambiar_clave',
                    document.getElementById('campoDebeCambiar').checked ? '1' : '0'
                );
                formData.append('action', 'guardar');

                var boton = document.getElementById('btnGuardarUsuario');
                boton.disabled = true;

                enviarApi(formData).then(function(respuesta) {
                    boton.disabled = false;
                    cerrarModal('modalUsuario');
                    aviso(
                        'success',
                        esEdicion ? 'Usuario actualizado' : 'Usuario creado',
                        respuesta.msg
                    );
                    cargarUsuarios();
                }).catch(function(err) {
                    boton.disabled = false;
                    mostrarAlerta('errorUsuario', err.message);
                });
            });

            // Restablecer clave
            document.getElementById('btnGenerarClave').addEventListener('click', generarClaveTemporal);

            document.getElementById('formReset').addEventListener('submit', function(evento) {
                evento.preventDefault();

                // Tras «Generar» la clave ya se aplicó y el campo queda de solo
                // lectura: un Enter accidental no debe repetir el reseteo.
                if (document.getElementById('campoResetClave').readOnly) {
                    return;
                }

                if (resetIdActual <= 0) {
                    mostrarAlerta('errorReset', 'Usuario inválido.');
                    return;
                }

                var clave = document.getElementById('campoResetClave').value;
                var error = validarClave(clave);
                if (error !== '') {
                    mostrarAlerta('errorReset', error);
                    return;
                }

                mostrarAlerta('errorReset', '');

                var usuario = USUARIOS[String(resetIdActual)] || {};
                var nombre = usuario.nombre || usuario.usuario || 'este usuario';

                confirmar(
                    '¿Restablecer clave?',
                    'La clave de ' + nombre + ' cambiará y deberá cambiarla en su próximo acceso.',
                    'Sí, restablecer'
                ).then(function(confirmado) {
                    if (!confirmado) return;

                    var boton = document.getElementById('btnResetear');
                    boton.disabled = true;

                    pedirApi({
                        action: 'reset_clave',
                        id: resetIdActual,
                        clave: clave
                    }).then(function(respuesta) {
                        boton.disabled = false;
                        cerrarModal('modalReset');
                        aviso('success', 'Clave restablecida', respuesta.msg);
                        cargarUsuarios();
                    }).catch(function(err) {
                        boton.disabled = false;
                        mostrarAlerta('errorReset', err.message);
                    });
                });
            });

            // Mi contraseña
            document.getElementById('formPerfil').addEventListener('submit', function(evento) {
                evento.preventDefault();

                var clave = document.getElementById('perfilClave').value;
                var clave2 = document.getElementById('perfilClave2').value;

                var error = validarClave(clave);
                if (error === '' && clave !== clave2) {
                    error = 'Las contraseñas no coinciden.';
                }
                if (error !== '') {
                    mostrarAlerta('errorPerfil', error);
                    return;
                }

                mostrarAlerta('errorPerfil', '');

                var boton = document.getElementById('btnCambiarPerfil');
                boton.disabled = true;

                pedirApi({ action: 'perfil_clave', clave: clave }).then(function(respuesta) {
                    boton.disabled = false;
                    cerrarModal('modalPerfil');
                    document.getElementById('formPerfil').reset();
                    aviso('success', 'Contraseña actualizada', respuesta.msg);
                    cargarUsuarios();
                }).catch(function(err) {
                    boton.disabled = false;
                    mostrarAlerta('errorPerfil', err.message);
                });
            });

            cargarUsuarios();
        });
    </script>
</body>

</html>
