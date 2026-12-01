<?php
require_once('includes/requires.php');
require_once('../../configurar/auth.php');
require_once('../../configurar/csrf.php');
require_once('../../configurar/auditoria.php');
require_once('../../configurar/categorias_repo.php');

$topnav = topnav();

$bss_id     = (int) $_SESSION['bss_id'];
$usuario_id = (int) $_SESSION['id'];

auth_exigir($conexion, $bss_id, $usuario_id, 'catalogo', 'ver', false);

$puede_crear    = auth_puede($conexion, $bss_id, $usuario_id, 'catalogo', 'crear');
$puede_editar   = auth_puede($conexion, $bss_id, $usuario_id, 'catalogo', 'editar');
$puede_eliminar = auth_puede($conexion, $bss_id, $usuario_id, 'catalogo', 'eliminar');

/**
 * Escapa un valor para insertarlo en HTML o en un atributo.
 */
function cat_esc(mixed $valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <title>Categorías — JTA</title>
    <?php require_once('includes/headers.php'); ?>
    <style>
        .cat-page {
            padding: 24px;
            max-width: 1280px;
        }

        .cat-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
            margin-bottom: 22px;
        }

        .cat-header h2 {
            font-size: 1.35rem;
            font-weight: 600;
            color: var(--dash-text);
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 0;
        }

        .cat-header h2 i {
            color: var(--dash-mint);
        }

        .cat-header p {
            margin: 6px 0 0;
            font-size: 0.82rem;
            color: var(--dash-text-muted);
            max-width: 700px;
        }

        .cat-card {
            background: var(--dash-card);
            border: 1px solid var(--dash-border);
            border-radius: 14px;
            padding: 20px 22px;
            margin-bottom: 20px;
        }

        .cat-card-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 16px;
            flex-wrap: wrap;
        }

        .cat-card-head h3 {
            font-size: 0.95rem;
            font-weight: 600;
            color: var(--dash-text);
            margin: 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .cat-card-head h3 i {
            color: var(--dash-mint);
        }

        .cat-conteo {
            font-size: 0.72rem;
            font-weight: 600;
            color: var(--dash-mint);
            background: rgba(163, 10, 18, 0.08);
            border-radius: 99px;
            padding: 3px 10px;
        }

        .cat-table-wrap {
            overflow-x: auto;
        }

        .cat-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.83rem;
        }

        .cat-table th {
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

        .cat-table td {
            padding: 12px;
            border-bottom: 1px solid var(--dash-border);
            color: var(--dash-text);
            vertical-align: middle;
        }

        .cat-table tr:last-child td {
            border-bottom: none;
        }

        .cat-nombre {
            display: flex;
            align-items: center;
            gap: 7px;
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        .cat-nombre i {
            color: var(--dash-mint);
            flex-shrink: 0;
        }

        .cat-nombre.nivel-2 i,
        .cat-nombre.nivel-3 i {
            color: var(--dash-text-muted);
        }

        .cat-padre,
        .cat-grupo {
            color: var(--dash-text-muted);
            overflow-wrap: anywhere;
        }

        .cat-num {
            white-space: nowrap;
            color: var(--dash-text-muted);
        }

        .cat-num i {
            color: var(--dash-mint);
            margin-right: 3px;
        }

        .cat-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 10px;
            border-radius: 99px;
            font-size: 0.7rem;
            font-weight: 600;
            white-space: nowrap;
        }

        .cat-badge.activo {
            background: rgba(34, 150, 90, 0.12);
            color: #1c7c4c;
        }

        .cat-badge.inactivo {
            background: rgba(179, 38, 30, 0.1);
            color: var(--dash-danger, #B3261E);
        }

        .cat-acciones {
            display: flex;
            gap: 5px;
            flex-wrap: wrap;
            align-items: center;
        }

        .cat-acciones .btn {
            white-space: nowrap;
        }

        .cat-orden-botones {
            display: inline-flex;
            gap: 4px;
        }

        .cat-orden-botones .btn {
            padding: 3px 7px;
            line-height: 1;
        }

        .cat-muted {
            color: var(--dash-text-muted);
            font-size: 0.76rem;
        }

        .cat-empty {
            text-align: center;
            padding: 34px 16px;
            color: var(--dash-text-muted);
            font-size: 0.84rem;
        }

        .cat-empty i {
            display: block;
            font-size: 1.8rem;
            opacity: 0.45;
            margin-bottom: 8px;
        }

        .cat-hint {
            margin: 14px 0 0;
            font-size: 0.75rem;
            color: var(--dash-text-muted);
            display: flex;
            align-items: flex-start;
            gap: 6px;
        }

        .cat-hint i {
            color: var(--dash-mint);
            margin-top: 1px;
        }

        .cat-alerta {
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

        .cat-alerta-exito {
            background: rgba(34, 150, 90, 0.1);
            border-color: rgba(34, 150, 90, 0.3);
            color: #1c7c4c;
        }

        .cat-alerta-error {
            background: rgba(179, 38, 30, 0.08);
            border-color: rgba(179, 38, 30, 0.3);
            color: var(--dash-danger, #B3261E);
        }

        /* Modal */
        .cat-modal-overlay {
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

        .cat-modal-overlay.abierto {
            display: flex;
        }

        .cat-modal {
            width: 100%;
            max-width: 640px;
            margin: auto;
            background: var(--dash-card);
            border: 1px solid var(--dash-border);
            border-radius: 14px;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.3);
            color: var(--dash-text);
        }

        .cat-modal-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            padding: 20px 24px;
            border-bottom: 1px solid var(--dash-border);
        }

        .cat-modal-head h3 {
            font-size: 1.05rem;
            font-weight: 600;
            margin: 0;
            color: var(--dash-text);
        }

        .cat-modal-head p {
            margin: 4px 0 0;
            font-size: 0.76rem;
            color: var(--dash-text-muted);
        }

        .cat-cerrar {
            border: none;
            background: transparent;
            color: var(--dash-text-muted);
            font-size: 1.5rem;
            line-height: 1;
            cursor: pointer;
            padding: 0 4px;
        }

        .cat-cerrar:hover {
            color: var(--dash-mint);
        }

        .cat-modal-body {
            padding: 22px 24px;
        }

        .cat-modal-foot {
            display: flex;
            justify-content: flex-end;
            gap: 8px;
            padding: 16px 24px;
            border-top: 1px solid var(--dash-border);
        }

        .cat-form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }

        .cat-field {
            display: flex;
            flex-direction: column;
            gap: 6px;
            margin-bottom: 16px;
        }

        .cat-field > label {
            font-size: 0.72rem;
            font-weight: 600;
            color: var(--dash-text-muted);
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .cat-field .req {
            color: var(--dash-mint);
        }

        .cat-input,
        .cat-select {
            width: 100%;
            background: var(--dash-bg);
            border: 1px solid var(--dash-border);
            color: var(--dash-text);
            border-radius: 8px;
            padding: 10px 13px;
            font-size: 0.88rem;
            font-family: inherit;
        }

        .cat-input:focus,
        .cat-select:focus {
            outline: none;
            border-color: var(--dash-mint);
            box-shadow: 0 0 0 3px rgba(163, 10, 18, 0.12);
        }

        .cat-switch-row {
            display: flex;
            align-items: center;
            min-height: 40px;
        }

        .cat-switch {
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

        .cat-switch input {
            position: absolute;
            opacity: 0;
            width: 0;
            height: 0;
        }

        .cat-switch-track {
            position: relative;
            width: 42px;
            height: 24px;
            border-radius: 999px;
            background: var(--dash-border);
            transition: background 0.2s ease;
            flex-shrink: 0;
        }

        .cat-switch-track::after {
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

        .cat-switch input:checked + .cat-switch-track {
            background: var(--dash-mint);
        }

        .cat-switch input:checked + .cat-switch-track::after {
            transform: translateX(18px);
        }

        .cat-switch input:focus-visible + .cat-switch-track {
            box-shadow: 0 0 0 3px rgba(163, 10, 18, 0.18);
        }

        body.cat-modal-abierto {
            overflow: hidden;
        }

        @media (max-width: 760px) {
            .cat-page {
                padding: 16px;
            }

            .cat-form-grid {
                grid-template-columns: 1fr;
            }

            .cat-table th:nth-child(2),
            .cat-table td:nth-child(2),
            .cat-table th:nth-child(3),
            .cat-table td:nth-child(3) {
                display: none;
            }

            .cat-card {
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
                <div class="cat-page">
                    <div class="cat-header">
                        <div>
                            <h2><i class="bi bi-folder2-open"></i> Categorías</h2>
                            <p>Organiza el catálogo en hasta tres niveles. El orden aquí define cómo se muestran las categorías en la tienda y en los formularios de producto.</p>
                        </div>
                        <?php if ($puede_crear): ?>
                            <button type="button" class="btn btn-success" onclick="abrirModal(0)">
                                <i class="bi bi-plus-lg"></i> Nueva categoría
                            </button>
                        <?php endif; ?>
                    </div>

                    <div id="catMensaje" class="cat-alerta" role="status" aria-live="polite"></div>

                    <div class="cat-card">
                        <div class="cat-card-head">
                            <h3><i class="bi bi-diagram-3"></i> Árbol de categorías <span class="cat-conteo" id="catConteo">0</span></h3>
                            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="cargarCategorias()">
                                <i class="bi bi-arrow-clockwise"></i> Actualizar
                            </button>
                        </div>
                        <div class="cat-table-wrap">
                            <table class="cat-table">
                                <thead>
                                    <tr>
                                        <th>Categoría</th>
                                        <th>Padre</th>
                                        <th>Grupo</th>
                                        <th>Orden</th>
                                        <th>Productos</th>
                                        <th>Estado</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody id="catTbody">
                                    <tr>
                                        <td colspan="7" class="cat-empty"><i class="bi bi-hourglass-split"></i> Cargando categorías…</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <p class="cat-hint">
                            <i class="bi bi-info-circle"></i>
                            Las categorías con productos o subcategorías no se pueden eliminar: primero mueve o borra su contenido.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="cat-modal-overlay" id="modalCategoria" aria-hidden="true">
        <div class="cat-modal" role="dialog" aria-modal="true" aria-labelledby="modalCategoriaTitulo">
            <div class="cat-modal-head">
                <div>
                    <h3 id="modalCategoriaTitulo">Nueva categoría</h3>
                    <p id="modalCategoriaSub">Crea una categoría y ubícala en el árbol.</p>
                </div>
                <button type="button" class="cat-cerrar" onclick="cerrarModal()" aria-label="Cerrar">&times;</button>
            </div>

            <form id="formCategoria" autocomplete="off">
                <div class="cat-modal-body">
                    <input type="hidden" id="categoriaId" value="0">

                    <div class="cat-form-grid">
                        <div class="cat-field">
                            <label for="categoriaNombre">Nombre <span class="req">*</span></label>
                            <input type="text" id="categoriaNombre" class="cat-input" maxlength="150" required placeholder="Ej: Camisetas">
                        </div>
                        <div class="cat-field">
                            <label for="categoriaPadre">Categoría padre</label>
                            <select id="categoriaPadre" class="cat-select"></select>
                        </div>
                    </div>

                    <div class="cat-form-grid">
                        <div class="cat-field">
                            <label for="categoriaGrupo">Grupo</label>
                            <input type="text" id="categoriaGrupo" class="cat-input" maxlength="100" placeholder="Opcional, para agrupar en el selector">
                        </div>
                        <div class="cat-field">
                            <label for="categoriaOrden">Orden</label>
                            <input type="number" id="categoriaOrden" class="cat-input" step="1" value="0" placeholder="0">
                        </div>
                    </div>

                    <div class="cat-field">
                        <label for="categoriaActivo">Estado</label>
                        <div class="cat-switch-row">
                            <label class="cat-switch" for="categoriaActivo">
                                <input type="checkbox" id="categoriaActivo" checked>
                                <span class="cat-switch-track"></span>
                                <span id="categoriaActivoTexto">Activo</span>
                            </label>
                        </div>
                    </div>

                    <p class="cat-hint" style="margin-top:0;">
                        <i class="bi bi-link-45deg"></i>
                        El identificador para la URL se genera automáticamente a partir del nombre.
                    </p>
                </div>

                <div class="cat-modal-foot">
                    <button type="button" class="btn btn-outline-secondary" onclick="cerrarModal()">Cancelar</button>
                    <button type="submit" class="btn btn-success" id="btnGuardarCategoria">
                        <i class="bi bi-check2"></i> Guardar categoría
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        var API_CATEGORIAS = 'db/categorias_api.php';
        var CSRF_TOKEN = <?php echo json_encode(csrf_token()); ?>;
        var PUEDE_CREAR = <?php echo $puede_crear ? 'true' : 'false'; ?>;
        var PUEDE_EDITAR = <?php echo $puede_editar ? 'true' : 'false'; ?>;
        var PUEDE_ELIMINAR = <?php echo $puede_eliminar ? 'true' : 'false'; ?>;

        var NODO = {};
        var HIJOS = {};
        var PADRE_DE = {};
        var PROFUNDIDAD = {};
        var LISTA = [];
        var REORDENANDO = false;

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
            var caja = document.getElementById('catMensaje');
            if (!caja) return;
            caja.className = 'cat-alerta ' + (tipo === 'exito' ? 'cat-alerta-exito' : 'cat-alerta-error');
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

            return fetch(API_CATEGORIAS, {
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

        function indexarArbol(nodos, padreId, nivel) {
            if (!Array.isArray(nodos)) return;
            nodos.forEach(function(nodo) {
                var id = parseInt(nodo.id, 10) || 0;
                if (id <= 0) return;

                var clave = String(padreId || 0);
                if (!HIJOS[clave]) HIJOS[clave] = [];
                HIJOS[clave].push(id);

                nodo._nivel = nivel;
                NODO[id] = nodo;
                PADRE_DE[id] = padreId || 0;
                PROFUNDIDAD[id] = nivel;
                LISTA.push(nodo);

                indexarArbol(nodo.hijos || [], id, nivel + 1);
            });
        }

        function prepararArbol(arbol) {
            NODO = {};
            HIJOS = {};
            PADRE_DE = {};
            PROFUNDIDAD = {};
            LISTA = [];
            indexarArbol(arbol, 0, 1);
        }

        function posicionHermano(id) {
            var grupo = HIJOS[String(PADRE_DE[id] || 0)] || [];
            return {
                indice: grupo.indexOf(id),
                total: grupo.length
            };
        }

        function botonesAcciones(id) {
            if (!PUEDE_EDITAR) {
                return '<span class="cat-muted">Solo lectura</span>';
            }

            var pos = posicionHermano(id);
            var arriba = '<button type="button" class="btn btn-outline-secondary btn-sm" onclick="moverCategoria(' + id + ',-1)"' +
                (pos.indice <= 0 ? ' disabled title="Ya es el primero de su nivel"' : ' title="Subir"') +
                '><i class="bi bi-arrow-up"></i></button>';
            var abajo = '<button type="button" class="btn btn-outline-secondary btn-sm" onclick="moverCategoria(' + id + ',1)"' +
                (pos.indice < 0 || pos.indice >= pos.total - 1 ? ' disabled title="Ya es el último de su nivel"' : ' title="Bajar"') +
                '><i class="bi bi-arrow-down"></i></button>';
            var editar = '<button type="button" class="btn btn-outline-secondary btn-sm" onclick="abrirModal(' + id + ')" title="Editar"><i class="bi bi-pencil"></i> Editar</button>';
            var eliminar = '';
            if (PUEDE_ELIMINAR) {
                eliminar = '<button type="button" class="btn btn-outline-danger btn-sm" onclick="eliminarCategoria(' + id + ')" title="Eliminar"><i class="bi bi-trash"></i> Eliminar</button>';
            }

            return '<div class="cat-orden-botones">' + arriba + abajo + '</div>' + editar + eliminar;
        }

        function pintarCategorias(arbol) {
            prepararArbol(arbol);

            var tbody = document.getElementById('catTbody');
            var conteo = document.getElementById('catConteo');
            if (conteo) conteo.textContent = String(LISTA.length);

            if (!LISTA.length) {
                tbody.innerHTML = '<tr><td colspan="7" class="cat-empty"><i class="bi bi-folder2"></i> Aún no hay categorías. Crea la primera con “Nueva categoría”.</td></tr>';
                return;
            }

            tbody.innerHTML = LISTA.map(function(nodo) {
                var id = parseInt(nodo.id, 10) || 0;
                var nivel = PROFUNDIDAD[id] || 1;
                var orden = parseInt(nodo.orden, 10) || 0;
                var productos = parseInt(nodo.producto_count, 10) || 0;
                var activo = parseInt(nodo.activo, 10) === 1;
                var icono = nivel > 1 ? 'bi-arrow-return-right' : 'bi-folder2-open';
                var sangria = (nivel - 1) * 20;

                return '<tr>' +
                    '<td><div class="cat-nombre nivel-' + nivel + '" style="padding-left:' + sangria + 'px">' +
                    '<i class="bi ' + icono + '"></i><span>' + escaparHtml(nodo.nombre || 'Sin nombre') + '</span></div></td>' +
                    '<td class="cat-padre">' + escaparHtml(nodo.padre_nombre || '—') + '</td>' +
                    '<td class="cat-grupo">' + escaparHtml(nodo.grupo || '—') + '</td>' +
                    '<td class="cat-num">' + orden + '</td>' +
                    '<td class="cat-num"><i class="bi bi-box-seam"></i> ' + productos + '</td>' +
                    '<td><span class="cat-badge ' + (activo ? 'activo' : 'inactivo') + '">' + (activo ? 'Activo' : 'Inactivo') + '</span></td>' +
                    '<td><div class="cat-acciones">' + botonesAcciones(id) + '</div></td>' +
                    '</tr>';
            }).join('');
        }

        function cargarCategorias() {
            var tbody = document.getElementById('catTbody');
            if (tbody) {
                tbody.innerHTML = '<tr><td colspan="7" class="cat-empty"><i class="bi bi-hourglass-split"></i> Cargando categorías…</td></tr>';
            }

            pedir('listar').then(function(res) {
                var data = res.data || {};
                pintarCategorias(Array.isArray(data.arbol) ? data.arbol : []);
            }).catch(function() {
                if (tbody) {
                    tbody.innerHTML = '<tr><td colspan="7" class="cat-empty"><i class="bi bi-exclamation-triangle"></i> No se pudieron cargar las categorías.</td></tr>';
                }
            });
        }

        function idsDescendientes(id) {
            var excluidos = {};
            excluidos[id] = true;

            (function recorrer(actual) {
                var hijos = HIJOS[String(actual)] || [];
                hijos.forEach(function(hijoId) {
                    if (excluidos[hijoId]) return;
                    excluidos[hijoId] = true;
                    recorrer(hijoId);
                });
            })(id);

            return excluidos;
        }

        function pintarSelectPadres(categoriaId) {
            var select = document.getElementById('categoriaPadre');
            if (!select) return;

            select.innerHTML = '';

            var raiz = document.createElement('option');
            raiz.value = '0';
            raiz.textContent = '— Sin categoría padre (raíz) —';
            select.appendChild(raiz);

            var excluidos = parseInt(categoriaId, 10) > 0 ? idsDescendientes(parseInt(categoriaId, 10)) : {};

            LISTA.forEach(function(nodo) {
                var id = parseInt(nodo.id, 10) || 0;
                if (id <= 0 || excluidos[id]) return;

                var nivel = PROFUNDIDAD[id] || 1;
                var opcion = document.createElement('option');
                opcion.value = String(id);
                opcion.textContent = new Array(nivel).join('— ') + (nodo.nombre || '');
                select.appendChild(opcion);
            });
        }

        function actualizarTextoActivo() {
            var activo = document.getElementById('categoriaActivo').checked;
            document.getElementById('categoriaActivoTexto').textContent = activo ? 'Activo' : 'Inactivo';
        }

        function abrirModal(id) {
            id = parseInt(id, 10) || 0;
            if (id > 0 && !PUEDE_EDITAR) return;
            if (id === 0 && !PUEDE_CREAR) return;

            var nodo = id > 0 ? NODO[id] : null;
            if (id > 0 && !nodo) {
                mostrarMensaje('error', 'No se encontró la categoría seleccionada.');
                return;
            }

            document.getElementById('formCategoria').reset();
            document.getElementById('categoriaId').value = nodo ? String(nodo.id) : '0';
            document.getElementById('categoriaNombre').value = nodo ? (nodo.nombre || '') : '';
            document.getElementById('categoriaGrupo').value = nodo ? (nodo.grupo || '') : '';
            document.getElementById('categoriaOrden').value = nodo ? String(parseInt(nodo.orden, 10) || 0) : '0';
            document.getElementById('categoriaActivo').checked = nodo ? parseInt(nodo.activo, 10) === 1 : true;

            pintarSelectPadres(nodo ? parseInt(nodo.id, 10) : 0);
            document.getElementById('categoriaPadre').value = nodo && nodo.padre_id ? String(parseInt(nodo.padre_id, 10)) : '0';
            actualizarTextoActivo();

            document.getElementById('modalCategoriaTitulo').textContent = nodo ? 'Editar categoría' : 'Nueva categoría';
            document.getElementById('modalCategoriaSub').textContent = nodo
                ? 'Actualiza los datos de la categoría y su posición en el árbol.'
                : 'Crea una categoría y ubícala en el árbol.';
            document.getElementById('btnGuardarCategoria').disabled = false;

            var overlay = document.getElementById('modalCategoria');
            overlay.classList.add('abierto');
            overlay.setAttribute('aria-hidden', 'false');
            document.body.classList.add('cat-modal-abierto');

            setTimeout(function() {
                document.getElementById('categoriaNombre').focus();
            }, 50);
        }

        function cerrarModal() {
            var overlay = document.getElementById('modalCategoria');
            if (!overlay || !overlay.classList.contains('abierto')) return;
            overlay.classList.remove('abierto');
            overlay.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('cat-modal-abierto');
            document.getElementById('btnGuardarCategoria').disabled = false;
        }

        function moverCategoria(id, direccion) {
            if (!PUEDE_EDITAR || REORDENANDO) return;

            id = parseInt(id, 10) || 0;
            var padreKey = String(PADRE_DE[id] || 0);
            var grupo = (HIJOS[padreKey] || []).slice();
            var indice = grupo.indexOf(id);
            var destino = indice + direccion;

            if (indice < 0 || destino < 0 || destino >= grupo.length) return;

            var temporal = grupo[indice];
            grupo[indice] = grupo[destino];
            grupo[destino] = temporal;

            var orden = [];
            var visitados = {};
            (function recorrer(clave) {
                var ids = clave === padreKey ? grupo : (HIJOS[clave] || []);
                ids.forEach(function(hijoId) {
                    if (visitados[hijoId]) return;
                    visitados[hijoId] = true;
                    orden.push(hijoId);
                    recorrer(String(hijoId));
                });
            })('0');

            REORDENANDO = true;
            pedir('reordenar', {
                ids: orden
            }).then(function(res) {
                mostrarMensaje('exito', res.msg || 'Orden actualizado.');
                cargarCategorias();
            }).catch(function() {
                // pedir() ya mostró el motivo.
            }).finally(function() {
                REORDENANDO = false;
            });
        }

        function eliminarCategoria(id) {
            if (!PUEDE_ELIMINAR) return;

            var nodo = NODO[parseInt(id, 10)];
            if (!nodo) {
                mostrarMensaje('error', 'No se encontró la categoría seleccionada.');
                return;
            }

            var ejecutar = function() {
                pedir('eliminar', {
                    id: parseInt(id, 10)
                }).then(function(res) {
                    mostrarMensaje('exito', res.msg || 'Categoría eliminada.');
                    cargarCategorias();
                }).catch(function() {
                    // pedir() ya mostró el mensaje del backend (productos o hijas).
                });
            };

            if (typeof Swal === 'undefined') {
                if (confirm('¿Eliminar la categoría "' + (nodo.nombre || '') + '"? Esta acción no se puede deshacer.')) {
                    ejecutar();
                }
                return;
            }

            Swal.fire({
                icon: 'warning',
                title: '¿Eliminar categoría?',
                text: 'Se eliminará la categoría "' + (nodo.nombre || '') + '". No debe tener productos ni subcategorías.',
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

        document.getElementById('formCategoria').addEventListener('submit', function(e) {
            e.preventDefault();

            var id = parseInt(document.getElementById('categoriaId').value, 10) || 0;
            if ((id > 0 && !PUEDE_EDITAR) || (id === 0 && !PUEDE_CREAR)) return;

            var boton = document.getElementById('btnGuardarCategoria');
            var nombre = document.getElementById('categoriaNombre').value.trim();
            var grupo = document.getElementById('categoriaGrupo').value.trim();
            var padre = parseInt(document.getElementById('categoriaPadre').value, 10) || 0;
            var ordenTexto = document.getElementById('categoriaOrden').value.trim();
            var activo = document.getElementById('categoriaActivo').checked ? 1 : 0;

            if (nombre === '') {
                mostrarMensaje('error', 'El nombre de la categoría es obligatorio.');
                document.getElementById('categoriaNombre').focus();
                return;
            }
            if (nombre.length > 150) {
                mostrarMensaje('error', 'El nombre no puede superar los 150 caracteres.');
                return;
            }
            if (grupo.length > 100) {
                mostrarMensaje('error', 'El grupo no puede superar los 100 caracteres.');
                return;
            }
            if (ordenTexto === '') ordenTexto = '0';
            if (!/^-?\d+$/.test(ordenTexto)) {
                mostrarMensaje('error', 'El orden debe ser un número entero.');
                document.getElementById('categoriaOrden').focus();
                return;
            }

            var datos = {
                nombre: nombre,
                padre_id: padre,
                grupo: grupo,
                orden: parseInt(ordenTexto, 10),
                activo: activo
            };
            if (id > 0) datos.id = id;

            boton.disabled = true;
            pedir('guardar', datos).then(function(res) {
                mostrarMensaje('exito', res.msg || 'Categoría guardada.');
                cerrarModal();
                cargarCategorias();
            }).catch(function() {
                // pedir() ya mostró el motivo.
            }).finally(function() {
                boton.disabled = false;
            });
        });

        document.getElementById('categoriaActivo').addEventListener('change', actualizarTextoActivo);

        document.getElementById('modalCategoria').addEventListener('click', function(e) {
            if (e.target === this) cerrarModal();
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') cerrarModal();
        });

        (function() {
            var cont = document.getElementById('nombre_pagina');
            if (!cont) return;
            cont.innerHTML = '<div class="mb-2">' +
                '<h3 style="font-size:18px;color:var(--dash-text);font-weight:700;letter-spacing:-0.3px;margin:0;">Categorías</h3>' +
                '<p style="color:var(--dash-text-muted);margin:0;font-size:13px;">Organización del catálogo</p>' +
                '</div>';
        })();

        cargarCategorias();
    </script>
</body>

</html>
