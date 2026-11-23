<?php

function topnav()
{
    global $conexion;

    $nombre   = $_SESSION['nombre'] ?? 'Usuario';
    $inicial  = mb_strtoupper(mb_substr($nombre, 0, 1));
    $tipoUser = ($_SESSION['nivel'] == '1') ? 'Administrador' : 'Empleado';
    $bss_id   = $_SESSION['bss_id'] ?? 0;

    ob_start();

?>
    <script src='../assets/qrious.js' defer></script>
    <script src='../assets/qrcode.min.js' defer></script>

    <div class='top_nav' style="display: flex;">
        <div class='nav_menu'>

            <nav class='nav d-flex justify-content-between align-items-center' style="width: 100%;">
                <div class="left-nav-section d-flex align-items-center">
                    <a id="mobile_menu_toggle" class="mobile-menu-toggle">
                        <ion-icon name="menu-outline"></ion-icon>
                    </a>
                    <div class="text-white page-title" id="nombre_pagina">
                    </div>
                </div>

                </div>

                <div class="nav-user-dropdown d-flex align-items-center gap-3">
                    <div class="dropdown" id="notif-dropdown">
                        <a class="notif-toggle" id="notif-toggle-btn" style="cursor:pointer; position:relative; color:var(--dash-text,#e8edf2); font-size:22px;">
                            <ion-icon name="notifications-outline"></ion-icon>
                            <span class="notif-badge" id="notif-badge" style="display:none; position:absolute; top:-1px; right:-1px; background:#ef5a6f; color:#fff; font-size:10px; font-weight:700; border-radius:50%; min-width:18px; height:18px; line-height:18px; text-align:center; padding:0 4px;"></span>
                        </a>
                        <div class="notif-panel" id="notif-panel" style="display:none; position:absolute; right:0; top:100%; width:340px; max-height:420px; overflow-y:auto; border:1px solid var(--dash-border,#2e353e); border-radius:12px; background:var(--dash-card,#181b22); box-shadow:0 8px 24px rgba(0,0,0,.3); z-index:99999; margin-top:6px;">
                            <div class="d-flex justify-content-between align-items-center px-3 py-2" style="border-bottom:1px solid var(--dash-border,#2e353e);">
                                <strong style="color:var(--dash-text,#e8edf2); font-size:14px;">Notificaciones</strong>
                                <a href="#" id="notif-mark-all" style="font-size:12px; color:var(--dash-mint,#2dd4a0); text-decoration:none;">Marcar todo leído</a>
                            </div>
                            <div id="notif-list"></div>
                            <div id="notif-empty" class="text-center py-4" style="color:var(--dash-text-muted,#8892a0); display:none;">
                                <ion-icon name="notifications-off-outline" style="font-size:32px; opacity:0.4;"></ion-icon>
                                <p class="mt-2 mb-0" style="font-size:13px;">Sin notificaciones</p>
                            </div>
                        </div>
                    </div>
                    <div class="dropdown" id="user-dropdown">
                        <a class="user-toggle" id="user-toggle-btn" style="cursor:pointer;">
                            <span class="user-info">
                                <span class="user-name"><?php echo htmlspecialchars($nombre) ?></span>
                            </span>
                            <span class="user-avatar"><?php echo $inicial ?></span>
                            <ion-icon name="chevron-down-outline" class="user-chevron"></ion-icon>
                        </a>
                        <div class="dropdown-menu dropdown-menu-right" id="user-menu" style="display:none; right:0; left:auto;">
                            <div class="dropdown-header">
                                <span class="user-avatar-sm"><?php echo $inicial ?></span>
                                <div>
                                    <strong><?php echo htmlspecialchars($nombre) ?></strong>
                                    <small><?php echo $tipoUser ?></small>
                                </div>
                            </div>
                            <div class="dropdown-divider"></div>
                            <a class="dropdown-item" href="../../login/salir.php">
                                <ion-icon name="log-out-outline"></ion-icon> Cerrar sesión
                            </a>
                        </div>
                    </div>
                </div>
            </nav>
        </div>
    </div>

        <script>
        // Notificaciones in-app + user dropdown (vanilla, no Bootstrap conflict)
        (function() {
            const badge = document.getElementById('notif-badge');
            const list = document.getElementById('notif-list');
            const empty = document.getElementById('notif-empty');
            const markAll = document.getElementById('notif-mark-all');
            const notifBtn = document.getElementById('notif-toggle-btn');
            const notifPanel = document.getElementById('notif-panel');
            const userBtn = document.getElementById('user-toggle-btn');
            const userMenu = document.getElementById('user-menu');
            const userChevron = userBtn ? userBtn.querySelector('.user-chevron') : null;

            function closeAll() {
                if (notifPanel) notifPanel.style.display = 'none';
                if (userMenu) userMenu.style.display = 'none';
                if (userChevron) userChevron.style.transform = '';
            }

            if (notifBtn && notifPanel) {
                notifBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    var open = notifPanel.style.display !== 'none';
                    closeAll();
                    if (!open) notifPanel.style.display = 'block';
                });
            }

            if (userBtn && userMenu) {
                userBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    var open = userMenu.style.display !== 'none';
                    closeAll();
                    if (!open) {
                        userMenu.style.display = 'block';
                        if (userChevron) userChevron.style.transform = 'rotate(180deg)';
                    }
                });
            }

            document.addEventListener('click', function(e) {
                closeAll();
            });

            function timeAgo(segundos) {
                // La antigüedad la calcula MySQL: no depende de la zona horaria del navegador.
                const s = Math.max(0, Math.floor(Number(segundos) || 0));
                if (s < 60) return 'ahora';
                if (s < 3600) return Math.floor(s / 60) + 'm';
                if (s < 86400) return Math.floor(s / 3600) + 'h';
                return Math.floor(s / 86400) + 'd';
            }

            function iconClass(tipo) {
                if (tipo === 'compra') return 'compra';
                if (tipo === 'stock') return 'stock';
                if (tipo === 'chat') return 'chat';
                return 'sistema';
            }

            function iconName(tipo) {
                if (tipo === 'compra') return 'cart-outline';
                if (tipo === 'stock') return 'alert-circle-outline';
                if (tipo === 'chat') return 'chatbubble-ellipses-outline';
                return 'information-circle-outline';
            }

            function render(data, count) {
                badge.style.display = count > 0 ? 'inline-block' : 'none';
                badge.textContent = count > 99 ? '99+' : count;
                list.innerHTML = '';
                if (!data || data.length === 0) {
                    empty.style.display = 'block';
                    return;
                }
                empty.style.display = 'none';
                data.forEach(function(n) {
                    const div = document.createElement('div');
                    div.className = 'notif-item' + (n.leida == 0 ? ' unread' : '');
                    div.innerHTML =
                        '<div class="notif-icon ' + iconClass(n.tipo) + '"><ion-icon name="' + iconName(n.tipo) + '"></ion-icon></div>' +
                        '<div class="notif-body">' +
                        '<div class="notif-title">' + escHtml(n.titulo) + '</div>' +
                        '<div class="notif-text">' + escHtml(n.cuerpo) + '</div>' +
                        '</div>' +
                        '<div class="notif-time">' + timeAgo(n.segundos) + '</div>' +
                        (n.leida == 0 ? '<div class="notif-dot"></div>' : '');
                    div.addEventListener('click', function() {
                        if (n.leida == 0) {
                            fetch('db/notificaciones_api.php', {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/x-www-form-urlencoded'
                                },
                                body: 'action=marcar_leida&id=' + n.id
                            });
                        }
                        if (n.tipo === 'compra') {
                            window.location.href = 'tienda_pedidos.php';
                        } else if (n.tipo === 'chat') {
                            window.location.href = 'tienda_chat.php';
                        }
                    });
                    list.appendChild(div);
                });
            }

            function escHtml(s) {
                const d = document.createElement('div');
                d.textContent = s;
                return d.innerHTML;
            }

            function fetchNotifs() {
                // Polling cada 30s en segundo plano: no debe abrir el loader global
                (window.fetchSilencioso || window.fetch)('db/notificaciones_api.php?action=listar&limite=10')
                    .then(function(r) {
                        return r.json()
                    })
                    .then(function(r) {
                        if (r.ok) render(r.data, r.no_leidas);
                    })
                    .catch(function() {});
            }

            fetchNotifs();
            polling = setInterval(fetchNotifs, 30000);

            if (markAll) {
                markAll.addEventListener('click', function(e) {
                    e.preventDefault();
                    fetch('db/notificaciones_api.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/x-www-form-urlencoded'
                            },
                            body: 'action=marcar_todas'
                        })
                        .then(function(r) {
                            return r.json()
                        })
                        .then(function() {
                            fetchNotifs();
                        });
                });
            }
        })();
    </script>
    <script>
        // Custom mobile menu logic
        document.addEventListener("DOMContentLoaded", function() {
            var toggleBtn = document.getElementById('mobile_menu_toggle');
            var navbar = document.getElementById('navbar');

            if (toggleBtn && navbar) {
                // Create overlay
                var overlay = document.createElement('div');
                overlay.className = 'mobile-menu-overlay';
                document.body.appendChild(overlay);

                function toggleMenu() {
                    var open = navbar.classList.toggle('open');
                    overlay.classList.toggle('active', open);
                }

                toggleBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    toggleMenu();
                });

                overlay.addEventListener('click', function() {
                    toggleMenu();
                });
            }
        });
    </script>
<?php
    return ob_get_clean();
}
?>