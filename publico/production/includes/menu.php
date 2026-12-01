<?php
ob_start();
?>

<nav id="navbar">
  <ul class="navbar-items flexbox-col">
    <li class="navbar-logo d-flex justify-content-between" style="padding-left: 12px;">
      <a href="inicio.php" class="navbar-item-inner brand-lockup" aria-label="JTA — Inicio">
        <img class="brand-mark" src='../../iseller_store/assets/img/brand/jta-isotipo.png' alt="JTA">
        <span class="brand-wordmark" aria-hidden="true"><span style="--i:0">J</span><span style="--i:1">T</span><span style="--i:2">A</span></span>
      </a>
      <a class="navbar-item-inner flexbox" id="menu_button"></a>
    </li>

    <?php
    require_once '../../configurar/configuracion.php';
    require_once '../../configurar/auth.php';

    // Consultar estado de tienda virtual y órdenes pendientes
    $bss_id = $_SESSION['bss_id'] ?? 0;

    $tiene_tienda = 0;
    $tienda_creada = false;
    $pendientes = 0;
    if ($bss_id > 0) {
      $stmtTienda = mysqli_prepare($conexion, "SELECT tiene_tienda_virtual, slug FROM negocio WHERE id = ?");
      if ($stmtTienda) {
        $stmtTienda->bind_param("i", $bss_id);
        $stmtTienda->execute();
        $resTienda = $stmtTienda->get_result();
        if ($rowTienda = $resTienda->fetch_assoc()) {
          $tiene_tienda = (int)$rowTienda['tiene_tienda_virtual'];
          // Con slug ya se creó la tienda alguna vez (aunque esté desactivada).
          $tienda_creada = trim((string)($rowTienda['slug'] ?? '')) !== '';
        }
        $stmtTienda->close();
      }
      if ($tiene_tienda) {
        $stmtPed = mysqli_prepare($conexion, "SELECT COUNT(*) AS total FROM tienda_ordenes WHERE bss_id = ? AND status = 1");
        if ($stmtPed) {
          $stmtPed->bind_param("i", $bss_id);
          $stmtPed->execute();
          $resPed = $stmtPed->get_result();
          if ($rowPed = $resPed->fetch_assoc()) {
            $pendientes = (int)$rowPed['total'];
          }
          $stmtPed->close();
        }
      }
    }

    $menu_list = [];

    $stmt = mysqli_prepare($conexion, "SELECT * FROM `menu` WHERE `visible` = 1");
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
      while ($row = $result->fetch_assoc()) {
        $cat_lower = strtolower($row['categoria'] ?? '');
        $is_tienda_cat = ($cat_lower === 'tienda virtual' || $cat_lower === 'tienda online');

        // Tienda activa: se muestran todos los subitems. Desactivada (pero ya
        // creada): solo Configuración, que es desde donde se reactiva.
        if ($is_tienda_cat && !$tiene_tienda) {
          if (!($tienda_creada && $row['dir'] === 'tienda_configuracion.php')) {
            continue;
          }
        }

        // Si no tiene enlace o es un permiso interno sin ruta de menú, no mostrar en el menú
        if (empty($row['dir']) || $row['dir'] === '#' || $row['nombre'] === 'Venta de productos al mayor') {
          continue;
        }

        // Visibilidad: nivel 1 ve todo; los demás se rigen por su rol (nuevo)
        // y, si no tienen rol, por los permisos legacy de la sesión.
        $esAdminMenu = ((int) ($_SESSION['nivel'] ?? 0) === 1);
        $puedeVerItem = $esAdminMenu;
        if (!$puedeVerItem && !empty($_SESSION['id']) && !empty($_SESSION['bss_id'])) {
            $puedeVerItem = auth_menu_permitido(
                $conexion,
                (int) $_SESSION['bss_id'],
                (int) $_SESSION['id'],
                $row
            );
        }
        if (!$puedeVerItem && $row['dir'] === 'tienda_planes_entrega.php'
            && in_array('tienda_pedidos.php', $_SESSION['permisos'] ?? [], true)) {
            $puedeVerItem = true;
        }
        $listar = $puedeVerItem;
        if ($listar) {
          $enlaceMenu = $row['dir'] ?? '#';
          $nombreMenu = $row['nombre'] ?? 'Sin nombre';

          $item = [
            "tipo"      => is_null($row['categoria']) ? 'item' : 'categoria',
            "categoria" => $row['categoria'],
            "icono"     => $row['icono'] ?? 'help-outline',
            "enlace"    => $enlaceMenu,
            "nombre"    => $nombreMenu,
            "sub-item"  => null
          ];

          if ($item['tipo'] === 'item') {
            $menu_list[$row['id']] = $item;
          } else {
            if (!isset($menu_list[$row['categoria']])) {
              $cat_icon = $row['icono'] ?? 'help-outline';
              if ($is_tienda_cat) {
                $cat_icon = 'bx bx-store';
              }
              $menu_list[$row['categoria']] = [
                "tipo"      => "categoria",
                "categoria" => $row['categoria'],
                "icono"     => $cat_icon,
                "sub-item"  => []
              ];
            }
            $menu_list[$row['categoria']]['sub-item'][] = [
              "enlace" => $enlaceMenu,
              "nombre" => $nombreMenu
            ];
          }
        }
      }
    }
    $stmt->close();

    // Si el negocio NO tiene tienda virtual y es admin (nivel 1), mostrar opción para crearla
    if (!$tiene_tienda && !$tienda_creada && $_SESSION["nivel"] == 1) {
      $menu_list['Tienda Online'] = [
        "tipo"      => "categoria",
        "categoria" => "Tienda Online",
        "icono"     => "bx bx-store",
        "sub-item"  => [
          [
            "enlace" => "tienda_onboarding.php",
            "nombre" => "Crear Mi Tienda"
          ]
        ]
      ];
    }

    function renderMenuIcon(string $icon, int $pendientes = 0, bool $is_tienda = false): string
    {
      $html = '';
      $icon = trim($icon);

      if (empty($icon)) {
        $html = '<ion-icon name="help-outline"></ion-icon>';
      } elseif (strpos($icon, 'bx') !== false) {
        $classes = $icon;
        if (strpos($classes, 'bx ') === false && strpos($classes, 'bxs ') === false && strpos($classes, 'bxl ') === false) {
          $classes = 'bx ' . $classes;
        }
        $html = '<i class="' . htmlspecialchars($classes) . '"></i>';
      } else {
        $html = '<ion-icon name="' . htmlspecialchars($icon) . '"></ion-icon>';
      }

      if ($is_tienda) {
        if ($pendientes > 0) {
          $html .= '<span class="menu-badge menu-badge-icon">' . (int)$pendientes . '</span>';
        } else {
          $html .= '<span class="tienda-star">&#9733;</span>';
        }
      }

      return $html;
    }

    function generarMenuAdaptado(array $menu_list, int $pendientes = 0): void
    {
      foreach ($menu_list as $item) {
        if ($item['tipo'] === 'item') {
          echo '<li class="navbar-item flexbox-left">';
          echo   '<a class="navbar-item-inner flexbox-left" href="' . htmlspecialchars($item['enlace']) . '">';
          echo     '<div class="navbar-item-inner-icon-wrapper flexbox">';
          echo       renderMenuIcon($item['icono']);
          echo     '</div>';
          echo     '<span class="link-text">' . htmlspecialchars($item['nombre']) . '</span>';
          echo   '</a>';
          echo '</li>';
        } else {
          $cat_lower = strtolower($item['categoria']);
          $is_tienda = ($cat_lower === 'tienda virtual' || $cat_lower === 'tienda online');

          echo '<li class="navbar-section">';
          echo   '<div class="navbar-section-head flexbox-left">';
          echo     '<div class="navbar-item-inner-icon-wrapper flexbox">';
          echo       renderMenuIcon($item['icono'], $pendientes, $is_tienda);
          echo     '</div>';
          echo     '<span class="link-text">' . htmlspecialchars($item['categoria']) . '</span>';
          echo   '</div>';
          echo   '<ul class="navbar-section-items">';
          foreach ($item['sub-item'] as $sub) {
            $badge = '';
            if ($is_tienda && $pendientes > 0 && strpos($sub['enlace'], 'tienda_pedidos.php') !== false) {
              $badge = ' <span class="menu-badge">' . (int)$pendientes . '</span>';
            }
            echo '<li><a href="' . htmlspecialchars($sub['enlace']) . '">' . htmlspecialchars($sub['nombre']) . $badge . '</a></li>';
          }
          echo   '</ul>';
          echo '</li>';
        }
      }
    }

    generarMenuAdaptado($menu_list, $pendientes);
    ?>
  </ul>
</nav>

<?php
$menu = ob_get_clean();
?>