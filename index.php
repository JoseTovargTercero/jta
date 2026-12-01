<?php
require_once('iseller_store/core/check_maintenance.php');
require_once('iseller_store/core/db.php');
require_once('iseller_store/core/session.php');
require_once('iseller_store/core/_tasas_cambio.php');
require_once('iseller_store/core/reputacion.php');
require_once('iseller_store/core/eslogan.php');
require_once('iseller_store/core/venezuela_geo.php');

// El texto de la tienda (eslogan, nombre, comunidad) es utf8mb4: con la conexión
// en utf8 (3 bytes) los emojis se mostrarían como "????".
$conexion->set_charset('utf8mb4');

$tienda_slug = $_GET['tienda_slug'] ?? null;
$es_tienda_individual = false;
$negocio_data = null;
$bss_id = null;
$sucursal = null;

// Lógica de enrutamiento basada en la URL (si no se usa .htaccess para pasar $_GET)
$request_uri = $_SERVER['REQUEST_URI'];
$path = trim((string) parse_url($request_uri, PHP_URL_PATH), '/');
// Quitar el subdirectorio del proyecto (ej: /iseller-tiendas.com en local) para quedarnos con el slug
$base_dir = trim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
if ($base_dir !== '' && ($path === $base_dir || strpos($path, $base_dir . '/') === 0)) {
    $path = ltrim(substr($path, strlen($base_dir)), '/');
}
// El nombre de la tienda vive en el directorio raíz: el primer segmento de la URL
$path = explode('/', $path)[0];
// Palabras clave que nunca son una tienda
$reservados = ['index.php', 'index', 'inventario'];
if (in_array(strtolower((string)$tienda_slug), $reservados, true)) {
    $tienda_slug = null;
}
// Evitar que lea archivos/directorios reales ('iseller_store', 'admin', etc.) o palabras clave
if (empty($tienda_slug) && $path !== '' && !in_array(strtolower($path), $reservados, true) && !is_dir(__DIR__ . '/' . $path) && !file_exists(__DIR__ . '/' . $path)) {
    $tienda_slug = $path;
}

// Tienda única: la portada siempre muestra la tienda activa.
if (empty($tienda_slug)) {
    $resUnica = $conexion->query("SELECT slug FROM negocio WHERE tiene_tienda_virtual = 1 AND estado = 'activo' ORDER BY id LIMIT 1");
    if ($resUnica && ($filaUnica = $resUnica->fetch_assoc())) {
        $tienda_slug = $filaUnica['slug'];
    }
}

if ($tienda_slug) {
    // Buscar el negocio en la base de datos unificada
    $stmtNegocio = $conexion->prepare("SELECT id, nombre, logo_url, portada_url, whatsapp, config_delivery, horarios, lat, lng, nombre_visible, eslogan, categoria, reputacion_total, reputacion_recomiendan, reputacion_pct, geo_estado, geo_municipio, direccion_tienda FROM negocio WHERE slug = ? AND tiene_tienda_virtual = 1 AND estado = 'activo'");
    if ($stmtNegocio) {
        $stmtNegocio->bind_param("s", $tienda_slug);
        $stmtNegocio->execute();
        $resNegocio = $stmtNegocio->get_result();
        if ($negocio_data = $resNegocio->fetch_assoc()) {
            $es_tienda_individual = true;
            $bss_id = $negocio_data['id']; // Usamos el ID del negocio como bss_id

            // Si la BD conserva una imagen que ya no existe en disco, no se
            // imprime su URL: evitamos el 404 y usamos el placeholder.
            foreach (['logo_url', 'portada_url'] as $imgKey) {
                if (!empty($negocio_data[$imgKey]) && !is_file(__DIR__ . '/iseller_store/' . ltrim($negocio_data[$imgKey], '/'))) {
                    $negocio_data[$imgKey] = '';
                }
            }
        }
        $stmtNegocio->close();
    }

    // Si se paso un slug pero no se encontro la tienda (o no esta activa/no tiene tienda virtual)
    if (!$es_tienda_individual) {
        http_response_code(404);
        $protocol404 = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
        $host404 = $_SERVER['HTTP_HOST'];
        $script_dir404 = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
        $base_url_404 = $protocol404 . '://' . $host404 . $script_dir404 . '/iseller_store/';
?>
        <!DOCTYPE html>
        <html lang="es">

        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Tienda no encontrada | iSeller</title>
            <base href="<?= $base_url_404 ?>">
            <link href="../publico/vendors/bootstrap5/css/bootstrap.min.css" rel="stylesheet">
            <link rel="stylesheet" href="../publico/vendors/bootstrap-icons/bootstrap-icons.min.css">
            <link rel="stylesheet" href="assets/css/global-styles.css">
        <link rel="stylesheet" href="assets/css/jta-brand.css">
            <style>
                body {
                    background: #f8f9fa;
                    min-height: 100vh;
                    display: flex;
                    flex-direction: column;
                }

                .not-found-hero {
                    flex: 1;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    padding: 120px 24px 80px;
                    text-align: center;
                }

                .not-found-icon {
                    width: 72px;
                    height: 72px;
                    margin: 0 auto 24px;
                    background: #fff;
                    border: 1px solid #E7DFD2;
                    border-radius: 20px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
                }

                .not-found-icon i {
                    font-size: 30px;
                    color: #8A7A6B;
                }

                .not-found-hero h1 {
                    font-size: 20px;
                    font-weight: 700;
                    color: #241A15;
                    margin-bottom: 8px;
                }

                .not-found-hero p {
                    font-size: 14px;
                    color: #6A5A4C;
                    max-width: 320px;
                    margin: 0 auto 28px;
                    line-height: 1.6;
                }

                .not-found-actions {
                    display: flex;
                    gap: 10px;
                    justify-content: center;
                    flex-wrap: wrap;
                }

                .not-found-actions .btn-primary {
                    background: linear-gradient(135deg, #C79838, #A5832A);
                    border: none;
                    border-radius: 10px;
                    padding: 10px 24px;
                    font-weight: 600;
                    font-size: 13px;
                    box-shadow: 0 2px 8px rgba(199, 152, 56, 0.25);
                    transition: all 0.3s cubic-bezier(0.22, 1, 0.36, 1);
                }

                .not-found-actions .btn-primary:hover {
                    transform: translateY(-1px);
                    box-shadow: 0 4px 14px rgba(199, 152, 56, 0.35);
                }

                .not-found-actions .btn-outline-secondary {
                    border-radius: 10px;
                    padding: 10px 24px;
                    font-weight: 600;
                    font-size: 13px;
                    transition: all 0.2s;
                }
            </style>
        </head>

        <body>
            <?php include 'iseller_store/includes/navbar.php'; ?>
            <div class="not-found-hero">
                <div>
                    <div class="not-found-icon">
                        <i class="bi bi-shop"></i>
                    </div>
                    <h1>Tienda no encontrada</h1>
                    <p>Lo sentimos, la tienda que estás buscando no existe, ha sido desactivada o su enlace es incorrecto.</p>
                    <div class="not-found-actions">
                        <a href="/" class="btn btn-primary">
                            <i class="bi bi-house-door me-1"></i> Ir al inicio
                        </a>
                        <a href="javascript:history.back()" class="btn btn-outline-secondary">
                            <i class="bi bi-arrow-left me-1"></i> Volver
                        </a>
                    </div>
                </div>
            </div>
            <script src="../publico/vendors/bootstrap5/js/bootstrap.bundle.min.js"></script>
            <script type="module" src="../publico/vendors/ionicons/ionicons.esm.js"></script>
            <script nomodule src="../publico/vendors/ionicons/ionicons.js"></script>
        </body>

        </html>
<?php
        exit;
    }
}

// Si no es tienda individual, usamos el bss_id predeterminado temporalmente o null para indicar global
if (!$es_tienda_individual) {
    $bss_id = 3; // Fallback for backwards compatibility with calculations if needed
}

// Última página pública visitada: registro.php vuelve aquí al terminar
$_SESSION['return_after_auth'] = $request_uri;

// OJO: no guardar $bss_id en la sesión desde la portada pública. El panel de la
// tienda (configurar/session.php) usa $_SESSION['bss_id'] y un visitante anónimo
// quedaría autenticado como dueño de la tienda.

require("iseller_store/core/_calculadrora_precios.php");
$calculadora = new CalculadoraPrecios($pesoDolar, $peso_bolivar, $dolarBolivar, $bolivar_peso, $bcv, $data_monedas);

include 'iseller_store/core/la-carta.php';
$cart = new Cart;

// Datos básicos del usuario (para la foto del navbar y direcciones por defecto)
$loyaltyData = [];
if (isLoggedIn()) {
    $uid = getUserId();
    $stmtLoyalty = $conexion_store->prepare("SELECT foto, nombre, telefono FROM tienda_usuarios WHERE id = ?");
    $stmtLoyalty->bind_param("i", $uid);
    $stmtLoyalty->execute();
    if ($rowLoyalty = $stmtLoyalty->get_result()->fetch_assoc()) {
        $loyaltyData = [
            'foto' => $rowLoyalty['foto'],
            'nombre' => $rowLoyalty['nombre'],
            'telefono' => $rowLoyalty['telefono']
        ];
    }
    $stmtLoyalty->close();
}

// --- FETCH STORE CONFIGURATION ---
$store_config = [
    'horario' => 'Lunes a Sábado: 8:00 AM - 12:30 PM / 3:00 PM - 9:00 PM<br>Domingos: 9:00 AM - 12:30 PM',
    'horario_delivery' => '8:00 AM - 11:30 AM / 2:00 PM - 6:00 PM',
    'direccion' => 'YolaMarket'
];

if ($es_tienda_individual) {
    $store_config['direccion'] = trim((string)($negocio_data['direccion_tienda'] ?? ''));
}
if ($es_tienda_individual && !empty($negocio_data['config_delivery'])) {
    $deliveryConf = json_decode($negocio_data['config_delivery'], true);
    if (isset($deliveryConf['tipo'])) {
        $store_config['horario_delivery'] = "Delivery: " . ucfirst($deliveryConf['tipo']) . " - Zonas: " . ucfirst($deliveryConf['zonas'] ?? 'municipio');
    }
}

// Eslogan bajo el nombre: el que configuró la tienda o el de su categoría
$tienda_slogan = '';
if ($es_tienda_individual) {
    $tienda_slogan = eslogan_mostrar($negocio_data['eslogan'] ?? '', $negocio_data['categoria'] ?? '');
}

// Favorito del cliente para esta tienda
$es_favorito = false;
if ($es_tienda_individual && isLoggedIn()) {
    require_once('iseller_store/core/favoritos.php');
    $es_favorito = es_favorito($conexion_store, (int)getUserId(), (int)$negocio_data['id']);
}

// Registro de métricas
require_once('iseller_store/core/metrics.php');
// registrarVisita($conexion_store);

// Tiendas destacadas para el marketplace (solo cuando no hay tienda individual)
$tiendas_destacadas = [];
if (!$es_tienda_individual) {
    $resTiendas = $conexion->query("
        SELECT n.id, n.nombre, n.nombre_visible, n.logo_url, n.portada_url, n.categoria, n.slug,
               (SELECT COUNT(*) FROM negocio_productos np
                WHERE np.negocio_id = n.id AND np.estado_publicacion = 1) AS total_productos
        FROM negocio n
        WHERE n.tiene_tienda_virtual = 1
          AND n.estado = 'activo'
          AND EXISTS (
              SELECT 1 FROM negocio_productos np
              WHERE np.negocio_id = n.id AND np.estado_publicacion = 1
          )
        ORDER BY total_productos DESC
    ");
    if ($resTiendas) {
        $tiendas_destacadas = $resTiendas->fetch_all(MYSQLI_ASSOC);
    }
}

// Grupos del marketplace: solo los que tienen productos publicados.
$grupos_home = [];
$grupo_activo = null;
$mayor_activo = false;
if (!$es_tienda_individual) {
    $resGruposHome = $conexion->query("
        SELECT c.grupo,
               COUNT(DISTINCT p.id) AS total_productos,
               SUBSTRING_INDEX(GROUP_CONCAT(np.foto_url ORDER BY (np.foto_url IS NOT NULL AND np.foto_url <> '') DESC, s.stock DESC, p.id DESC SEPARATOR '|'), '|', 1) AS foto_url,
               SUBSTRING_INDEX(GROUP_CONCAT(p.id ORDER BY (np.foto_url IS NOT NULL AND np.foto_url <> '') DESC, s.stock DESC, p.id DESC SEPARATOR ','), ',', 1) AS producto_id
        FROM categorias_producto c
        JOIN productos p ON p.categoria = c.id
        JOIN negocio_productos np ON np.producto_id = p.id
        JOIN negocio n ON n.id = np.negocio_id
        JOIN stock s ON s.id_producto = p.id AND s.bss_id = n.id AND (np.sucursal_id IS NULL OR s.id_sucursal = np.sucursal_id)
        WHERE np.estado_publicacion = 1
          AND p.activo = 0
          AND n.estado = 'activo'
          AND n.tiene_tienda_virtual = 1
          AND s.stock > 0
          AND c.grupo IS NOT NULL AND c.grupo <> ''
        GROUP BY c.grupo
        ORDER BY total_productos DESC, c.grupo ASC
    ");
    if ($resGruposHome) {
        $grupos_home = $resGruposHome->fetch_all(MYSQLI_ASSOC);
    }

    // Categoría especial "Al mayor": productos con al menos una paca cubierta.
    $resMayorHome = $conexion->query("
        SELECT COUNT(DISTINCT p.id) AS total
        FROM productos p
        INNER JOIN negocio_productos np ON np.producto_id = p.id AND np.estado_publicacion = 1
        INNER JOIN negocio n ON n.id = np.negocio_id
        INNER JOIN stock s ON s.id_producto = p.id AND s.bss_id = n.id
             AND (np.sucursal_id IS NULL OR s.id_sucursal = np.sucursal_id)
        LEFT JOIN stock sb ON sb.id = s.id_stock AND sb.id_sucursal = s.id_sucursal AND sb.bss_id = s.bss_id
        WHERE p.activo = 0 AND p.mayor = '1' AND p.cantidad_unidades > 0
          AND sb.stock >= p.cantidad_unidades
          AND n.estado = 'activo' AND n.tiene_tienda_virtual = 1
    ");
    $total_mayor_home = $resMayorHome ? (int)($resMayorHome->fetch_assoc()['total'] ?? 0) : 0;
    if ($total_mayor_home > 0) {
        array_unshift($grupos_home, [
            'grupo' => 'Al mayor',
            'total_productos' => $total_mayor_home,
            'foto_url' => '',
            'producto_id' => 0,
            'es_mayor' => true
        ]);
    }

    // Categoría especial "Combos": combos publicados aunque su stock se calcule
    // con las piezas base y su fila de stock esté en 0.
    $resCombosHome = $conexion->query("
        SELECT COUNT(DISTINCT p.id) AS total_productos,
               SUBSTRING_INDEX(GROUP_CONCAT(np.foto_url ORDER BY (np.foto_url IS NOT NULL AND np.foto_url <> '') DESC, p.id DESC SEPARATOR '|'), '|', 1) AS foto_url,
               SUBSTRING_INDEX(GROUP_CONCAT(p.id ORDER BY (np.foto_url IS NOT NULL AND np.foto_url <> '') DESC, p.id DESC SEPARATOR ','), ',', 1) AS producto_id
        FROM productos p
        INNER JOIN negocio_productos np ON np.producto_id = p.id AND np.estado_publicacion = 1
        INNER JOIN negocio n ON n.id = np.negocio_id
        WHERE p.activo = 0 AND p.es_combo = 1
          AND n.estado = 'activo' AND n.tiene_tienda_virtual = 1
    ");
    $comboHomeRow = $resCombosHome ? $resCombosHome->fetch_assoc() : null;
    $total_combos_home = (int)($comboHomeRow['total_productos'] ?? 0);
    if ($total_combos_home > 0) {
        $comboHome = [
            'grupo' => 'Combos',
            'total_productos' => $total_combos_home,
            'foto_url' => (string)($comboHomeRow['foto_url'] ?? ''),
            'producto_id' => (int)($comboHomeRow['producto_id'] ?? 0),
            'es_combos' => true
        ];

        // Colocarlo después de "Al mayor" (o al inicio si no existe).
        $indiceCombos = 0;
        foreach ($grupos_home as $i => $grupoHome) {
            if (!empty($grupoHome['es_mayor'])) {
                $indiceCombos = $i + 1;
                break;
            }
        }
        array_splice($grupos_home, $indiceCombos, 0, [$comboHome]);
    }

    $grupoGet = trim((string)($_GET['grupo'] ?? ''));
    if ($grupoGet !== '') {
        foreach ($grupos_home as $grupoHome) {
            if ($grupoHome['grupo'] === $grupoGet) {
                $grupo_activo = $grupoHome;
                break;
            }
        }
    }

    // La categoría "Al mayor" se activa con ?mayor=1.
    $mayor_activo = (($_GET['mayor'] ?? '') === '1');
    if ($mayor_activo) {
        foreach ($grupos_home as $grupoHome) {
            if (!empty($grupoHome['es_mayor'])) {
                $grupo_activo = $grupoHome;
                break;
            }
        }
    }
}

// Icono por grupo de categoría para las tarjetas del marketplace.
function home_categoria_icono(?string $grupo): string
{
    $iconos = [
        'Víveres y alimentos' => 'bi-basket',
        'Cárnicos y proteínas' => 'bi-egg-fried',
        'Charcutería y quesos' => 'bi-circle-square',
        'Lácteos y refrigerados' => 'bi-cup-straw',
        'Frutas, verduras y frescos' => 'bi-apple',
        'Bebidas' => 'bi-cup-straw',
        'Licores y bebidas alcohólicas' => 'bi-cup',
        'Congelados' => 'bi-snow',
        'Limpieza del hogar' => 'bi-droplet',
        'Higiene y cuidado personal' => 'bi-heart',
        'Bebés' => 'bi-emoji-smile',
        'Mascotas' => 'bi-heart',
        'Ferretería' => 'bi-tools',
        'Construcción y materiales' => 'bi-bricks',
        'Plomería' => 'bi-water',
        'Electricidad e iluminación' => 'bi-lightning-charge',
        'Hogar y cocina' => 'bi-house-door',
        'Electrónica y tecnología' => 'bi-phone',
        'Papelería y oficina' => 'bi-pencil',
        'Ropa y accesorios' => 'bi-bag',
        'Deportes y recreación' => 'bi-bicycle',
        'Automotriz y motocicletas' => 'bi-car-front',
        'Jardinería y agricultura' => 'bi-flower2',
        'Farmacia y bienestar' => 'bi-capsule',
        'Otras categorías' => 'bi-grid',
        'Al mayor' => 'bi-box-seam',
        'Combos' => 'bi-boxes',
    ];
    return $iconos[$grupo ?? ''] ?? 'bi-tag';
}

// Logos comprimidos para el listado de tiendas destacadas
require_once(__DIR__ . '/iseller_store/core/tienda_logo.php');

$repNivel = null;
$repReviews = [];
if ($es_tienda_individual && $negocio_data) {
    $repNivel = reputacion_nivel($negocio_data['reputacion_total'], $negocio_data['reputacion_pct']);

    $stmtRep = $conexion->prepare("
        SELECT v.recomienda, v.comentario, v.created_at, u.nombre
        FROM tienda_reputacion_votos v
        LEFT JOIN tienda_usuarios u ON u.id = v.usuario_id
        WHERE v.negocio_id = ? AND v.oculto = 0
          AND v.comentario IS NOT NULL AND v.comentario <> ''
        ORDER BY v.id DESC
        LIMIT 10
    ");
    $stmtRep->bind_param("i", $negocio_data['id']);
    $stmtRep->execute();
    $repReviews = $stmtRep->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmtRep->close();
}

// Tiendas cercanas: primero las del municipio del usuario (o el de su tienda),
// luego el resto de su estado. Sin ubicación de referencia no hay listado.
$tiendas_cercanas = ['municipio' => [], 'estado' => []];
$geo_cerca_estado = '';
$geo_cerca_municipio = '';

// Cliente logueado en la tienda: su ubicación manda.
if (isLoggedIn()) {
    $stmtGeoCerca = $conexion_store->prepare("SELECT geo_estado, geo_municipio FROM tienda_usuarios WHERE id = ? LIMIT 1");
    $uidCerca = (int)getUserId();
    $stmtGeoCerca->bind_param("i", $uidCerca);
    $stmtGeoCerca->execute();
    $geoUsuario = $stmtGeoCerca->get_result()->fetch_assoc();
    $stmtGeoCerca->close();
    if ($geoUsuario && !empty($geoUsuario['geo_estado']) && !empty($geoUsuario['geo_municipio'])) {
        $geo_cerca_estado = (string)$geoUsuario['geo_estado'];
        $geo_cerca_municipio = (string)$geoUsuario['geo_municipio'];
    }
}

// Dueño logueado en el panel (misma sesión PHP): usar la ubicación de su tienda.
if (($geo_cerca_estado === '' || $geo_cerca_municipio === '') && !empty($_SESSION['bss_id'])) {
    $stmtGeoTienda = $conexion->prepare("SELECT geo_estado, geo_municipio FROM negocio WHERE id = ? LIMIT 1");
    $bssCerca = (int)$_SESSION['bss_id'];
    $stmtGeoTienda->bind_param("i", $bssCerca);
    $stmtGeoTienda->execute();
    $geoTienda = $stmtGeoTienda->get_result()->fetch_assoc();
    $stmtGeoTienda->close();
    if ($geoTienda && !empty($geoTienda['geo_estado']) && !empty($geoTienda['geo_municipio'])) {
        $geo_cerca_estado = (string)$geoTienda['geo_estado'];
        $geo_cerca_municipio = (string)$geoTienda['geo_municipio'];
    }
}

if ($es_tienda_individual) {
    // Si nadie tiene ubicación, usar la de la tienda que se está viendo.
    if ($geo_cerca_estado === '' || $geo_cerca_municipio === '') {
        $geo_cerca_estado = (string)($negocio_data['geo_estado'] ?? '');
        $geo_cerca_municipio = (string)($negocio_data['geo_municipio'] ?? '');
    }
}

if ($geo_cerca_estado !== '' && $geo_cerca_municipio !== '') {
    $stmtCerca = $conexion->prepare("
        SELECT n.id, n.nombre, n.nombre_visible, n.logo_url, n.categoria, n.slug, n.geo_municipio
        FROM negocio n
        WHERE n.tiene_tienda_virtual = 1
          AND n.estado = 'activo'
          AND n.slug IS NOT NULL AND n.slug <> ''
          AND n.geo_estado = ?
          AND EXISTS (
              SELECT 1 FROM negocio_productos np
              WHERE np.negocio_id = n.id AND np.estado_publicacion = 1
          )
        ORDER BY (n.geo_municipio = ?) DESC, COALESCE(NULLIF(n.nombre_visible, ''), n.nombre)
    ");
    $stmtCerca->bind_param("ss", $geo_cerca_estado, $geo_cerca_municipio);
    $stmtCerca->execute();
    $resCerca = $stmtCerca->get_result();
    while ($filaCerca = $resCerca->fetch_assoc()) {
        if ($filaCerca['geo_municipio'] === $geo_cerca_municipio) {
            $tiendas_cercanas['municipio'][] = $filaCerca;
        } else {
            $tiendas_cercanas['estado'][] = $filaCerca;
        }
    }
    $stmtCerca->close();
}

$grupos_cercanos = [];
if ($tiendas_cercanas['municipio']) {
    $grupos_cercanos['Mismo municipio · ' . $geo_cerca_municipio] = $tiendas_cercanas['municipio'];
}
if ($tiendas_cercanas['estado']) {
    $grupos_cercanos['Mismo estado · ' . $geo_cerca_estado] = $tiendas_cercanas['estado'];
}

// Aviso de región en el perfil de una tienda: otro estado bloquea la compra;
// otro municipio dentro del mismo estado solo se informa.
$geo_tienda_estado = trim((string)($negocio_data['geo_estado'] ?? ''));
$geo_tienda_municipio = trim((string)($negocio_data['geo_municipio'] ?? ''));
$zona_tienda = $es_tienda_individual
    ? zona_tienda_respecto_usuario($negocio_data, $geo_cerca_estado, $geo_cerca_municipio)
    : 'ok';

?>

<!DOCTYPE html>
<html lang='es'>

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php
    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'];
    $script_dir = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
    $base_url = $protocol . '://' . $host . $script_dir . '/iseller_store/';
    ?>
    <base href="<?= $base_url ?>">
    <script>
        // La ruta de fotos y logos vive en la BD: si el archivo no existe, usamos el placeholder
        function imgFallback(img) {
            img.onerror = null;
            img.src = 'assets/img/no-images.png';
        }

        // En el grid, una foto rota se pinta igual que un producto sin imagen.
        function productImgError(img) {
            img.onerror = null;
            const wrapper = img.parentElement;
            if (!wrapper) return;
            wrapper.classList.add('no-img');
            wrapper.innerHTML = '<div class="no-img-inner"><i class="bi bi-box-seam"></i></div>';
        }
    </script>

    <title>JTA</title>

    <!-- SEO Básico -->
    <meta name="description" content="iSeller Store es un ecommerce donde puedes comprar productos en línea de forma segura, rápida y confiable. Descubre ofertas y paga fácilmente.">
    <meta name="keywords" content="ecommerce, tienda online, comprar en línea, iseller store, compras online, marketplace">
    <meta name="author" content="iSeller Store">
    <meta name="robots" content="index, follow">

    <!-- Open Graph -->
    <meta property="og:title" content="iSeller Store | Compra en línea fácil y seguro">
    <meta property="og:description" content="Compra fácil y seguro en iSeller Store. Regístrate y obtén $5 de regalo.">
    <meta property="og:type" content="website">
    <meta property="og:url" content="https://iseller-tiendas.com/">
    <meta property="og:image" content="https://iseller-tiendas.com/iseller_store/assets/img/og-image.jpg">

    <!-- Twitter Card -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="iSeller Store | Compra en línea fácil y seguro">
    <meta name="twitter:description" content="Ecommerce confiable para comprar productos en línea de forma rápida y segura.">
    <meta name="twitter:image" content="https://iseller-tiendas.com/iseller_store/assets/img/og-image.jpg">

    <!-- Favicon -->
    <link rel="icon" type="image/png" href="assets/img/brand/favicon-jta.png">
    <link rel="apple-touch-icon" href="assets/img/brand/favicon-jta.png">

    <!-- Bootstrap CSS -->
    <link href="../publico/vendors/bootstrap5/css/bootstrap.min.css" rel="stylesheet">

    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="../publico/vendors/bootstrap-icons/bootstrap-icons.min.css">




    <!-- Custom Styles -->
    <link rel="stylesheet" href="assets/css/global-styles.css">
<!-- Estilos de marca (inline: sin peticiones ni caché que invalidar) -->
    <style>
/* ============================================================
   JTA capa de marca
   Se carga después de global-styles.css y sobrescribe el tema
   genérico de iSeller. Paleta y tipografías salen del brandboard.
   ============================================================ */

@font-face {
    font-family: 'Klyra';
    src: url('assets/brand/fonts/klyra.otf') format('opentype');
    font-weight: 400;
    font-style: normal;
    font-display: swap;
}

@font-face {
    font-family: 'Poppins';
    src: url('assets/brand/fonts/Poppins-Medium.otf') format('opentype');
    font-weight: 400 500;
    font-style: normal;
    font-display: swap;
}

@font-face {
    font-family: 'Poppins';
    src: url('assets/brand/fonts/Poppins-Bold.ttf') format('truetype');
    font-weight: 600 700;
    font-style: normal;
    font-display: swap;
}

:root {
    --jta-red: #A30A12;
    --jta-red-deep: #7B070D;
    --jta-gold: #C79838;
    --jta-gold-deep: #A5832A;
    --jta-gold-soft: #E4C57F;
    --jta-cream: #FAF6ED;
    --jta-cream-deep: #F2EADB;
    --jta-ink: #241A15;
    --jta-ink-soft: #6A5A4C;
    --jta-line: #E7DFD2;

    /* Tokens de iSeller remapeados a la marca */
    --primary-color: var(--jta-red);
    --primary-dark: var(--jta-red-deep);
    --bg-color: #FFFFFF;
    --bg-secondary: var(--jta-cream);
    --text-primary: var(--jta-ink);
    --text-secondary: var(--jta-ink-soft);
    --disabled-color: #C9BFB0;
    --border-color: var(--jta-line);
    --success-color: #3C6E52;
    --danger-color: var(--jta-red);
    --warning-color: var(--jta-gold-deep);
    --info-color: #4A5C6A;

    /* Sombras difusas multicapa (Apple HIG / Awwwards craft) */
    --shadow-sm: 0 1px 3px rgba(36, 26, 21, .04), 0 1px 2px rgba(36, 26, 21, .06);
    --shadow-md: 0 6px 20px -4px rgba(36, 26, 21, .08), 0 2px 6px -1px rgba(36, 26, 21, .04);
    --shadow-lg: 0 16px 36px -8px rgba(36, 26, 21, .12), 0 4px 12px -2px rgba(36, 26, 21, .04);
    --shadow-glow-red: 0 10px 24px -6px rgba(163, 10, 18, 0.35);
    --shadow-glow-gold: 0 10px 24px -6px rgba(199, 152, 56, 0.30);
    --radius-sm: 6px;
    --radius-md: 10px;
    --radius-lg: 14px;
    --radius-pill: 999px;

    --font-brand: 'Klyra', Georgia, serif;
    --font-display: 'Poppins', system-ui, -apple-system, sans-serif;
    --font-body: 'Poppins', system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
}

/* ---------- Base ---------- */

body {
    font-family: var(--font-body);
    font-weight: 400;
    color: var(--jta-ink);
    background-color: var(--jta-cream);
    font-size: 15.5px;
    line-height: 1.6;
    -webkit-font-smoothing: antialiased;
    -moz-osx-font-smoothing: grayscale;
}

h1, h2, h3, h4, h5, h6 {
    font-family: var(--font-display);
    font-weight: 700;
    color: var(--jta-ink);
    letter-spacing: -0.02em;
    text-wrap: balance;
}

.brand-klyra {
    font-family: var(--font-brand);
    font-weight: 400;
}

/* El <body> trae .bg-light de Bootstrap (#f8f9fa): lo llevamos al crema de marca */
body.bg-light {
    background-color: var(--jta-cream) !important;
}

p {
    text-wrap: pretty;
}

a {
    color: var(--jta-red);
}

a:hover {
    color: var(--jta-red-deep);
}

::selection {
    background: var(--jta-gold-soft);
    color: var(--jta-ink);
}

:focus-visible {
    outline: 2px solid var(--jta-red);
    outline-offset: 2px;
}

* {
    scrollbar-color: var(--jta-gold) var(--jta-cream-deep);
    scrollbar-width: thin;
}

::-webkit-scrollbar {
    width: 10px;
    height: 10px;
}

::-webkit-scrollbar-track {
    background: var(--jta-cream-deep);
}

::-webkit-scrollbar-thumb {
    background: var(--jta-gold);
    border: 2px solid var(--jta-cream-deep);
    border-radius: 999px;
}

.text-primary {
    color: var(--jta-red) !important;
}

.text-success {
    color: #3C6E52 !important;
}

.bg-success {
    background-color: #3C6E52 !important;
}

.border-success {
    border-color: #3C6E52 !important;
}

/* ---------- Cabecera ---------- */

.navbar-custom {
    position: sticky;
    top: 0;
    z-index: 1040;
    display: block;
    padding: 0;
    background: rgba(250, 246, 237, 0.85);
    backdrop-filter: blur(20px) saturate(180%);
    -webkit-backdrop-filter: blur(20px) saturate(180%);
    border-bottom: 1px solid rgba(231, 223, 210, 0.7);
    box-shadow: 0 4px 20px -2px rgba(36, 26, 21, .04);
}

.jta-header {
    max-width: 1400px;
    margin: 0 auto;
    padding: 12px 24px;
    display: flex;
    align-items: center;
    gap: 24px;
}

.navbar-brand {
    margin: 0;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    border-radius: 8px;
}

.navbar-brand .brand-logo {
    width: auto;
    height: 52px;
    object-fit: contain;
    flex-shrink: 0;
}

.navbar-brand:focus-visible {
    outline: 2px solid var(--jta-red);
    outline-offset: 4px;
}

.jta-nav {
    display: flex;
    align-items: center;
    gap: 4px;
}

.jta-nav-link {
    padding: 8px 16px;
    border-radius: 999px;
    font-family: var(--font-body);
    font-size: .92rem;
    font-weight: 500;
    color: var(--jta-ink);
    text-decoration: none;
    white-space: nowrap;
    transition: all .2s cubic-bezier(0.16, 1, 0.3, 1);
}

.jta-nav-link:hover {
    color: var(--jta-red);
    background: rgba(163, 10, 18, 0.06);
    text-decoration: none;
}

.jta-nav-link.is-active {
    background: var(--jta-red);
    color: #FFFFFF !important;
    text-decoration: none;
    box-shadow: 0 2px 8px rgba(163, 10, 18, 0.25);
}

.jta-nav-ship {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    margin-left: 8px;
    padding-left: 18px;
    border-left: 1px solid var(--jta-line);
    font-family: var(--font-body);
    font-size: .82rem;
    font-weight: 500;
    color: var(--jta-ink-soft);
    white-space: nowrap;
}

.jta-nav-ship i {
    color: var(--jta-gold-deep);
    font-size: .95rem;
}

.jta-search {
    position: relative;
    margin-left: auto;
    display: flex;
    align-items: center;
    gap: 10px;
    flex: 0 1 320px;
    min-width: 170px;
    height: 44px;
    padding: 0 20px;
    border: 1px solid rgba(231, 223, 210, .9);
    border-radius: var(--radius-md);
    background: rgba(255, 255, 255, .78);
    box-shadow: 0 1px 2px rgba(36, 26, 21, .04);
    transition: border-color .2s ease, box-shadow .2s ease, background-color .2s ease;
}

.jta-search:hover {
    border-color: rgba(199, 152, 56, .55);
}

.jta-search > i {
    color: var(--jta-gold-deep);
    font-size: 1rem;
}

.jta-search .header-search-input {
    border: 0;
    background: transparent;
    padding: 0;
    height: 100%;
    width: 100%;
    font-size: .88rem;
    font-weight: 400;
    color: var(--jta-ink);
}

.jta-search .header-search-input::placeholder {
    color: #A29384;
    font-weight: 400;
}

.jta-search:focus-within {
    border-color: var(--jta-gold);
    background: #FFFFFF;
    box-shadow: none;
}

.jta-search .header-search-input:focus,
.jta-search .header-search-input:focus-visible,
.mobile-search-overlay .header-search-input:focus,
.mobile-search-overlay .header-search-input:focus-visible {
    outline: none;
    box-shadow: none;
}

.mobile-search-overlay .header-search-container:focus-within {
    box-shadow: none;
}

/* Dropdown de resultados del buscador */
.jta-search .search-results-container {
    left: auto;
    right: 0;
    width: min(420px, calc(100vw - 32px));
    margin: 8px 0 0;
    padding: 6px;
    border: 1px solid var(--jta-line);
    border-radius: 14px;
    background: #FFFFFF;
    box-shadow: 0 22px 55px -30px rgba(36, 26, 21, .45);
    max-height: 440px;
    overflow-y: auto;
    z-index: 1100;
}

.jta-search .search-results-container .list-group-item {
    padding: 10px 12px !important;
    border: 0 !important;
    border-bottom: 1px solid var(--jta-line) !important;
    border-radius: 0 !important;
    background: transparent;
}

.jta-search .search-results-container .list-group-item:last-child {
    border-bottom: 0 !important;
}

.jta-search .search-results-container .list-group-item:hover {
    background: #FAF6ED;
}

.jta-search .search-results-container .fw-semibold {
    font-size: .9rem;
    line-height: 1.3;
    color: var(--jta-ink);
}

.jta-search .search-results-container .text-muted {
    color: var(--jta-ink-soft) !important;
}

.jta-search .search-results-container .text-success {
    color: var(--jta-red) !important;
}

.jta-search .search-results-container .list-group-item .d-flex.align-items-center.gap-2 {
    flex-wrap: wrap;
    row-gap: 2px;
}

.jta-search .search-results-container .list-group-item .d-flex.gap-3.small {
    margin-top: 2px;
    gap: 12px !important;
    font-size: .8rem;
}

.header-actions {
    flex-shrink: 0;
}

.header-actions .btn-icon {
    width: 40px;
    height: 40px;
    border-radius: 10px;
    border: 0;
    background: transparent;
    color: var(--jta-ink);
}

.header-actions .btn-icon:hover {
    color: var(--jta-red);
    background: transparent;
}

.header-actions .btn-cart {
    border: 0;
    background: transparent;
    color: var(--jta-ink);
}

.header-actions .btn-cart:hover {
    background: transparent;
    color: var(--jta-red);
}

#cart-count {
    background: var(--jta-red) !important;
    font-size: .62rem;
    padding: .3em .5em;
    top: -2px !important;
    left: auto !important;
    right: -6px;
    transform: none !important;
}

/* En pantallas angostas quedan solo buscar, cuenta y carrito */
@media (max-width: 991px) {

    .btn-favorito-nav,
    #notif-dropdown,
    .header-actions > .btn-icon[data-bs-target="#modalUbicacion"] {
        display: none !important;
    }
}

.login-main {
    padding-top: 32px !important;
}

.pf-hero {
    padding-top: 24px !important;
}
/* ---------- Encabezados de sección ---------- */

.tiendas-section-header h2,
#productos h2 {
    font-family: var(--font-display);
    font-size: clamp(1.5rem, 2.6vw, 2.05rem);
    font-weight: 700;
    color: var(--jta-ink);
}

.tiendas-section-header p,
#productos p {
    color: var(--jta-ink-soft);
}

.tiendas-section-header p .text-primary {
    color: var(--jta-red) !important;
}

/* Filete dorado bajo el título de sección */
.tiendas-section-header h2::after {
    content: '';
    display: block;
    width: 56px;
    height: 2px;
    margin-top: .5rem;
    background: var(--jta-gold);
}

/* ---------- Tarjetas de producto ---------- */

.product-card {
    background: #FFFFFF;
    border: 1px solid var(--jta-line);
    border-radius: 14px;
    box-shadow: none;
    overflow: hidden;
    transition: border-color .2s ease, transform .2s ease;
}

.product-card:hover {
    border-color: var(--jta-gold);
    transform: translateY(-3px);
    box-shadow: var(--shadow-md);
}

.product-img-wrapper {
    background: var(--jta-cream);
}

.product-card:hover .product-img {
    transform: scale(1.04);
}

.product-title {
    font-family: var(--font-body);
    font-weight: 700;
    color: var(--jta-ink);
    font-size: .92rem;
}

.product-cat {
    color: var(--jta-ink-soft);
}

.product-cat i {
    color: var(--jta-gold-deep);
}

.price-main .price-dolar,
.price-dolar {
    color: var(--jta-red);
    font-family: var(--font-body);
    font-weight: 700;
}

.price-sub .price-bs,
.price-bs {
    color: var(--jta-ink-soft);
}

.product-mayor-badge {
    background: var(--jta-gold) !important;
    color: var(--jta-ink) !important;
    border-radius: 4px;
    font-weight: 700;
}

.badge-stock {
    background: var(--jta-cream-deep) !important;
    color: var(--jta-ink) !important;
}

.stock-text {
    color: var(--jta-ink-soft);
}

/* ---------- Botones y controles ---------- */

.btn-primary {
    background: var(--jta-red);
    border-color: var(--jta-red);
    border-radius: 8px;
    font-family: var(--font-body);
    font-weight: 700;
}

.btn-primary:hover,
.btn-primary:focus {
    background: var(--jta-red-deep);
    border-color: var(--jta-red-deep);
}

.not-found-actions .btn-primary {
    background: var(--jta-red) !important;
    box-shadow: var(--shadow-md);
}

.not-found-actions .btn-primary:hover {
    background: var(--jta-red-deep) !important;
    box-shadow: var(--shadow-lg);
}

.btn-success {
    background: var(--jta-gold) !important;
    border-color: var(--jta-gold) !important;
    color: var(--jta-ink) !important;
    font-weight: 700;
}

.btn-success:hover {
    background: var(--jta-gold-soft) !important;
    border-color: var(--jta-gold-soft) !important;
}

.btn-add,
.modal-btn-add {
    background: var(--jta-red);
    border: none;
    border-radius: 8px;
    color: #fff;
    font-family: var(--font-body);
    font-weight: 700;
}

.btn-add:hover,
.modal-btn-add:hover {
    background: var(--jta-red-deep);
    color: #fff;
}

/* Respuesta al presionar: el botón confirma que escuchó */
.btn-primary:active,
.btn-add:active,
.modal-btn-add:active,
.btn-success:active,
.btn-qty:active {
    transform: scale(.97);
}

.btn-primary,
.btn-add,
.modal-btn-add {
    transition: background-color 160ms ease-out, transform 160ms ease-out;
}

.btn-qty {
    background: var(--jta-cream);
    border: 1px solid var(--jta-line);
    color: var(--jta-ink);
    border-radius: 6px;
}

.btn-qty:hover {
    background: var(--jta-cream-deep);
    border-color: var(--jta-gold);
}

.btn-disabled {
    background: var(--disabled-color);
    border: none;
    color: #fff;
}

.btn-outline-secondary,
.btn-outline-dark {
    border-radius: 8px;
}

.form-control,
.form-select {
    border: 1px solid var(--jta-line);
    border-radius: 8px;
    font-family: var(--font-body);
    color: var(--jta-ink);
    background-color: #fff;
}

.form-control:focus,
.form-select:focus {
    border-color: var(--jta-gold);
    box-shadow: 0 0 0 3px rgba(199, 152, 56, .18);
}

/* ---------- Modales ---------- */

.modal-content {
    border-radius: 16px;
    border: 1px solid var(--jta-line);
}

.modal-header {
    border-bottom: 1px solid var(--jta-line);
}

.modal-footer {
    border-top: 1px solid var(--jta-line);
}

#modalCarrito .modal-content {
    border-radius: 16px;
}

#modalCarrito .modal-header {
    background: var(--jta-cream) !important;
}

#modalCarrito .modal-title {
    font-family: var(--font-display);
    font-weight: 700;
    color: var(--jta-ink);
}

.modal-product-title {
    font-family: var(--font-display);
    font-weight: 700;
}

.modal-product-price-main,
.modal-product-price-secondary {
    color: var(--jta-red);
}

.modal-section-title {
    font-family: var(--font-body);
    font-weight: 700;
    color: var(--jta-ink);
}

.modal-benefits-list li::before {
    color: var(--jta-gold-deep);
}

/* ---------- Reseñas ---------- */

.rep-reviews-wrap {
    position: relative;
    z-index: 2;
    background: var(--jta-cream);
    border-top: 1px solid var(--jta-line);
}

.rep-reviews-head h2 {
    font-family: var(--font-display);
    font-weight: 700;
}

.rep-review {
    background: #fff;
    border: 1px solid var(--jta-line);
    border-radius: 12px;
}

.rep-review-head .up {
    color: #3C6E52;
}

.rep-review-head .down {
    color: var(--jta-red);
}

/* ---------- CTA y pie ---------- */
.minimal-footer {
    position: relative;
    z-index: 2;
    background: var(--jta-cream-deep) !important;
    border-top: 1px solid var(--jta-line);
    color: var(--jta-ink-soft) !important;
}

.minimal-footer .minimal-footer-text {
    color: var(--jta-ink-soft) !important;
}

.chat-floating-button {
    color: #fff !important;
}

.minimal-footer strong {
    color: var(--jta-ink);
}

.minimal-footer-love i {
    color: var(--jta-red);
}

/* ---------- Acceso: login, registro, recuperar ---------- */

.login-brand h1 {
    font-family: var(--font-display);
    font-weight: 400 !important;
    color: var(--jta-ink) !important;
}

.login-brand h1 span {
    color: var(--jta-red) !important;
}

.login-main,
.login-wrap {
    background-color: var(--jta-cream);
}

.login-card {
    border-radius: 14px;
    border: 1px solid var(--jta-line) !important;
    box-shadow: var(--shadow-md) !important;
}

/* ---------- Mensajes ---------- */

.alert {
    border-radius: 10px;
    border-width: 1px;
}

/* ---------- Movimiento: un solo gesto ---------- */

@keyframes jta-rise {
    from {
        opacity: 0;
        transform: translateY(14px);
    }
    to {
        opacity: 1;
        transform: none;
    }
}

@media (prefers-reduced-motion: reduce) {
    *,
    *::before,
    *::after {
        animation-duration: .001ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: .001ms !important;
        scroll-behavior: auto !important;
    }
}

/* ---------- Loader de entrada ---------- */

.jta-loader {
    position: fixed;
    inset: 0;
    z-index: 10000;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 18px;
    background: var(--jta-cream);
    transition: opacity .35s ease, visibility .35s ease;
}

.jta-loader.is-hidden {
    opacity: 0;
    visibility: hidden;
}

/* Logo en SVG: cada pieza se va llenando en orden. */
.jta-loader-logo {
    width: clamp(88px, 15vw, 132px);
    height: auto;
    color: var(--jta-red);
}

.jta-loader-logo path {
    fill-opacity: .1;
    animation-name: jta-loader-fill;
    animation-timing-function: ease-in-out;
    animation-iteration-count: infinite;
    /* duracion + retardo = 1.9s: todas las piezas reinician a la vez */
    animation-duration: calc(1.9s - var(--i) * .09s);
    animation-delay: calc(var(--i) * .09s);
}

@keyframes jta-loader-fill {
    0% {
        fill-opacity: .1;
    }

    14% {
        fill-opacity: 1;
    }

    90% {
        fill-opacity: 1;
    }

    100% {
        fill-opacity: .1;
    }
}

@media (prefers-reduced-motion: reduce) {
    .jta-loader-logo path {
        animation: none;
        fill-opacity: 1;
    }
}

.jta-loader-text {
    margin: 0;
    font-family: var(--font-body);
    font-size: .72rem;
    font-weight: 700;
    letter-spacing: .28em;
    text-transform: uppercase;
    color: var(--jta-gold-deep);
}

/* ---------- Héroe de portada ---------- */

.jta-hero,
.mkt-hero {
    position: relative;
    /* 30% menos alto que 8 / 3 */
    aspect-ratio: 8 / 2.1;
    background-color: var(--jta-cream);
    background-image: url('assets/img/hero-modelo.webp');
    background-repeat: no-repeat;
    background-size: cover;
    background-position: left top;
}

/* El hero se queda quieto; la barra de categorías y el contenido suben encima. */
.jta-hero {
    position: sticky;
    top: var(--jta-header-h, 76px);
    z-index: 1;
}

/* La foto ya trae la retícula: se apagan los patrones decorativos */
.jta-hero::before,
.jta-hero::after {
    display: none;
}

.jta-hero::before,
.jta-hero::after {
    content: '';
    position: absolute;
    top: 0;
    bottom: 0;
    width: 190px;
    background-image: url('assets/img/brand/pattern-jta.svg');
    background-size: 120px 120px;
    opacity: .3;
    pointer-events: none;
}

.jta-hero::before {
    left: 0;
    -webkit-mask-image: linear-gradient(to right, #000, transparent);
    mask-image: linear-gradient(to right, #000, transparent);
}

.jta-hero::after {
    right: 0;
    -webkit-mask-image: linear-gradient(to left, #000, transparent);
    mask-image: linear-gradient(to left, #000, transparent);
}

.jta-hero-inner {
    position: relative;
    z-index: 1;
    /* Ocupa todo el hero para que el texto se centre en vertical */
    min-height: 100%;
    max-width: 1320px;
    margin: 0 auto;
    display: grid;
    grid-template-columns: 1.05fr .95fr;
    align-items: center;
    gap: 24px;
    padding: 16px 48px;
}

.jta-hero-copy {
    padding-bottom: 0;
    align-self: center;
}

.jta-hero-eyebrow {
    display: flex;
    align-items: center;
    gap: 14px;
    font-size: .78rem;
    font-weight: 700;
    letter-spacing: .28em;
    color: var(--jta-gold-deep);
    text-transform: uppercase;
    margin-bottom: 18px;
}

.jta-hero-eyebrow span {
    width: 62px;
    height: 1px;
    background: var(--jta-gold);
}

.jta-hero-title {
    font-family: var(--font-body);
    font-size: clamp(2rem, 4.6vw, 3.5rem);
    font-weight: 700;
    line-height: 1.06;
    letter-spacing: -.02em;
    color: #2B2B2B;
    margin: 0 0 16px;
}

.jta-hero-title span {
    display: block;
    color: var(--jta-red);
}

.jta-hero-sub {
    font-size: clamp(1rem, 1.6vw, 1.22rem);
    color: var(--jta-ink-soft);
    margin-bottom: 28px;
}

.jta-hero-actions {
    display: flex;
    align-items: center;
    gap: 18px;
    flex-wrap: wrap;
}

.jta-hero-rep {
    font-size: .82rem;
    font-weight: 600;
    color: var(--jta-ink-soft);
}

.jta-hero-rep i {
    color: var(--jta-gold-deep);
}

/* ---------- Barra de categorías (estilo Rori, identidad JTA) ---------- */

.jta-catbar {
    width: 100%;
    background: rgba(26, 26, 26, .5);
    -webkit-backdrop-filter: blur(4px);
    backdrop-filter: blur(4px);
    transition: all .3s ease;
    position: sticky;
    top: var(--jta-header-h, 76px);
    z-index: 30;
}

.jta-catbar-inner {
    max-width: 1320px;
    margin: 0 auto;
    padding: 0 16px;
    height: 40px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0;
    overflow-x: auto;
    white-space: nowrap;
    scrollbar-width: none;
}

.jta-catbar-inner::-webkit-scrollbar {
    display: none;
}

.jta-catbar-link {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    height: 32px;
    padding: 0 11px;
    border-radius: 6px;
    color: #FFFFFF;
    font-family: var(--font-body);
    font-size: .84rem;
    font-weight: 500;
    letter-spacing: .01em;
    text-decoration: none;
    white-space: nowrap;
    flex-shrink: 0;
    transition: background-color .18s ease, color .18s ease;
}

.jta-catbar-link:hover {
    color: #FFFFFF;
    background: rgba(255, 255, 255, .10);
}

.jta-catbar-link.is-active {
    color: #FFFFFF;
    background: rgba(255, 255, 255, .16);
}

@media (max-width: 1319.98px) {
    .jta-catbar-inner {
        justify-content: flex-start;
    }
}

@media (max-width: 767.98px) {
    .jta-catbar-inner {
        justify-content: flex-start;
        padding: 0 12px;
    }

    .jta-catbar-link {
        padding: 0 10px;
        font-size: .78rem;
    }
}

/* ---------- Encabezado de sección ---------- */

/* La grilla de productos comparte el ancho del héroe y las categorías */
.jta-products-bg {
    position: relative;
    z-index: 2;
    background: var(--jta-cream);
    min-height: calc(100vh - var(--jta-header-h, 76px) - 40px);
}

.products-container {
    position: relative;
    z-index: 2;
    max-width: 1320px !important;
    margin: 0 auto;
    background: var(--jta-cream);
}

.jta-section-head {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 18px;
    margin: 46px auto 30px;
    padding: 0 !important;
}

.jta-section-head h2 {
    margin: 0;
    font-family: var(--font-body);
    font-size: clamp(1.4rem, 2.4vw, 2rem);
    font-weight: 700;
    color: var(--jta-ink);
    white-space: nowrap;
}

.jta-section-head h2 span {
    color: var(--jta-red);
}

@media (max-width: 575.98px) {
    .jta-section-head {
        gap: 10px;
        margin: 34px auto 22px;
    }

    .jta-section-head h2 {
        font-size: 1.35rem;
        white-space: normal;
        text-align: center;
    }

    .jta-section-rule {
        display: none;
    }
}

.jta-section-rule {
    flex: 1;
    height: 1px;
    background: linear-gradient(to right, transparent, var(--jta-gold));
}

.jta-section-rule:nth-of-type(2) {
    background: linear-gradient(to left, transparent, var(--jta-gold));
}

.jta-see-all {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 8px 18px;
    border: 1px solid var(--jta-gold);
    border-radius: 999px;
    color: var(--jta-red);
    font-weight: 700;
    font-size: .85rem;
    text-decoration: none;
    white-space: nowrap;
}

.jta-see-all:hover {
    background: var(--jta-cream);
    color: var(--jta-red);
}

/* ---------- Barra de confianza ---------- */

.jta-trust {
    position: relative;
    z-index: 2;
    background: #fff;
    border-top: 1px solid var(--jta-line);
    border-bottom: 1px solid var(--jta-line);
    margin-top: 34px;
}

.jta-trust-inner {
    max-width: 1320px;
    margin: 0 auto;
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    padding: 20px 40px;
}

.jta-trust-item {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    font-size: .84rem;
    font-weight: 600;
    color: var(--jta-ink);
    line-height: 1.3;
}

.jta-trust-item i {
    font-size: 1.2rem;
    color: var(--jta-gold-deep);
    flex-shrink: 0;
}

.jta-trust-item + .jta-trust-item {
    border-left: 1px solid var(--jta-line);
}

/* ---------- Barra de filtros de la tienda ---------- */

.category-nav-wrapper {
    background: transparent;
    border: 0;
    padding: 0;
}

.category-nav-inner {
    max-width: 1320px !important;
    margin: 0 auto !important;
    padding: 0 48px 8px !important;
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 12px;
}

/* La barra superior ya filtra por categoría: el select queda como respaldo oculto. */
.category-select-zone {
    display: none !important;
    flex: 0 1 300px !important;
}

.category-select-zone .form-select {
    width: 100%;
}

.category-sort-zone .form-select {
    min-width: 170px !important;
    height: 40px !important;
}

.category-nav-wrapper .form-select,
.category-nav-wrapper .form-control {
    height: 40px;
    border-radius: 999px !important;
    border: 1px solid var(--jta-line);
    background-color: #fff;
    font-size: .85rem;
    font-weight: 600;
    color: var(--jta-ink);
}

.category-nav-wrapper label,
.category-nav-wrapper .text-muted {
    font-size: .82rem !important;
}

.category-nav-wrapper .form-select:focus {
    border-color: var(--jta-gold);
    box-shadow: 0 0 0 3px rgba(199, 152, 56, .16);
}

/* ---------- Grilla de productos: limpia, con aire ---------- */

#products-grid {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 26px;
    align-items: stretch;
}

.product-card {
    display: flex;
    flex-direction: column;
    height: 100%;
    background: #FFFFFF;
    border: 0;
    border-radius: 14px;
    overflow: hidden;
    box-shadow: 0 1px 2px rgba(36, 26, 21, .04), 0 18px 34px -28px rgba(36, 26, 21, .28);
    transition: transform .25s cubic-bezier(.16, 1, .3, 1), box-shadow .25s ease;
}

.product-card:hover {
    border-color: transparent;
    transform: translateY(-3px);
    box-shadow: 0 2px 4px rgba(36, 26, 21, .05), 0 22px 40px -26px rgba(36, 26, 21, .32);
}

.product-card .product-img-wrapper {
    position: relative;
    padding-top: 0;
    aspect-ratio: 4 / 5;
    background: #FFFFFF;
    background-image: none;
}

.product-card .product-img {
    object-fit: cover;
    object-position: center;
}

.product-card:hover .product-img {
    transform: scale(1.03);
}

.product-card .product-body {
    display: block;
    flex: 1 1 auto;
    padding: 14px 16px 6px;
}

.product-card .product-title {
    font-family: var(--font-body);
    font-size: .9rem;
    font-weight: 500;
    line-height: 1.35;
    color: var(--jta-ink);
    margin: 0;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    white-space: normal;
}

/* La ficha queda con nombre y precio; el resto vive en el modal. */
.product-card .product-cat,
.product-card .stock-text {
    display: none !important;
}

.product-card .price-container {
    margin: 0 16px 18px;
    padding: 0;
    text-align: left;
}

.product-card .price-main {
    font-size: 1.15rem;
    line-height: 1.2;
}

.product-card .price-main .price-dolar,
.product-card .price-dolar {
    font-size: 1.15rem;
    font-weight: 700;
    color: var(--jta-red);
}

.product-card .price-sub {
    margin-top: 2px;
}

.product-card .price-sub .price-bs,
.product-card .price-bs {
    font-size: .74rem;
    font-weight: 500;
    color: var(--jta-ink-soft);
}

.product-stock-badge {
    position: absolute;
    top: 12px;
    right: 12px;
    z-index: 2;
    padding: 4px 9px;
    border-radius: 999px;
    background: rgba(36, 26, 21, .82);
    color: #fff;
    font-size: .68rem;
    font-weight: 600;
    letter-spacing: .02em;
}

.product-card.is-agotado .product-img {
    opacity: .55;
}

.product-card.is-agotado .product-title {
    color: var(--jta-ink-soft);
}

.product-card .product-mayor-badge {
    top: 12px;
    left: 12px;
}

/* En la grilla la cantidad se ajusta desde la ficha del producto */
.product-card .quantity-control,
.product-card .card-actions {
    display: none;
}

@media (max-width: 1279.98px) {
    #products-grid {
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 22px;
    }
}

@media (max-width: 991.98px) {
    #products-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 18px;
    }
}

@media (max-width: 767.98px) {
    #products-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 14px;
    }
}

@media (max-width: 575.98px) {
    #products-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
    }

    .product-card {
        flex-direction: column !important;
        padding: 0 !important;
    }

    .product-card .product-img-wrapper {
        display: block !important;
        width: 100% !important;
        height: auto !important;
        padding-top: 0 !important;
        aspect-ratio: 4 / 5;
        border-radius: 14px 14px 0 0 !important;
    }

    .product-card .product-body {
        width: 100% !important;
        padding: 10px 12px 4px !important;
    }

    .product-card .product-title {
        font-size: .82rem !important;
    }

    .product-card .price-container {
        margin: 0 12px 12px !important;
    }

    .product-card .price-main .price-dolar,
    .product-card .price-dolar {
        font-size: 1rem !important;
    }

    .product-card .price-sub .price-bs,
    .product-card .price-bs {
        font-size: .68rem !important;
    }
}
/* ---------- Móvil ---------- */

/* En pantalla táctil el hover se queda pegado después del tap */
@media (hover: none) {

    .product-card:hover,
    .home-cats .home-cat-card:hover,
    .tienda-chip:hover {
        transform: none;
        box-shadow: none;
        border-color: var(--jta-line);
    }
}

@media (max-width: 1279px) {

    .jta-nav-link {
        display: none;
    }

    .jta-nav-ship {
        margin-left: 0;
        padding-left: 0;
        border-left: 0;
    }
}

@media (max-width: 768px) {

    .jta-nav {
        display: none;
    }
}

@media (max-width: 991px) {

    .jta-header {
        padding: 10px 14px;
        gap: 12px;
    }

    .jta-search {
        flex: 1 1 auto;
        min-width: 0;
    }
}

@media (max-width: 991px) {

    .jta-hero,
    .mkt-hero {
        background-image:
            linear-gradient(180deg,
                rgba(250, 246, 237, .97) 0%,
                rgba(250, 246, 237, .92) 46%,
                rgba(250, 246, 237, .45) 72%,
                rgba(250, 246, 237, .1) 100%),
            url('assets/img/hero-modelo.webp');
        background-position: center, 72% center;
    }
}

@media (max-width: 768px) {

    .store-cover {
        min-height: 280px;
        height: auto;
    }

    .store-cover-content {
        padding: 1.5rem 1.25rem;
        gap: 1rem;
        flex-wrap: wrap;
    }

    .store-logo-img,
    .store-logo-placeholder {
        width: 76px;
        height: 76px;
    }

    .store-title {
        font-size: 1.7rem;
    }

    .jta-hero-inner {
        grid-template-columns: 1fr;
        padding: 26px 20px 0;
    }

    .jta-hero-copy {
        padding-bottom: 8px;
    }

    .jta-hero::before,
    .jta-hero::after {
        width: 90px;
        opacity: .14;
    }

    .jta-section-head {
        padding: 0 20px;
        gap: 12px;
    }

    .jta-section-rule {
        display: none;
    }

    .jta-see-all {
        margin-left: auto;
    }

    .jta-trust-inner {
        grid-template-columns: repeat(2, 1fr);
        gap: 14px 0;
        padding: 18px 20px;
    }

    .jta-trust-item {
        justify-content: flex-start;
        padding-left: 8px;
    }

    .jta-trust-item + .jta-trust-item {
        border-left: 0;
    }

    .navbar-brand .brand-logo {
        height: 40px;
    }
}

@media (max-width: 767.98px) {
    .navbar-custom .jta-header {
        flex-wrap: nowrap !important;
        gap: 10px;
        padding: 9px 14px;
    }

    .navbar-custom .navbar-brand {
        width: auto !important;
        flex: 0 0 auto !important;
        justify-content: flex-start !important;
        margin: 0 !important;
    }

    .navbar-custom .header-actions {
        width: auto !important;
        flex: 0 1 auto !important;
        justify-content: flex-end !important;
        gap: .35rem !important;
        margin-left: auto !important;
        min-width: 0;
    }

    .navbar-custom .header-actions > * {
        flex: 0 0 auto;
    }

    .navbar-custom .header-actions .btn-icon {
        width: 36px;
        height: 36px;
    }

    /* En móvil quedan buscador, carrito y cuenta; el resto vive en el perfil. */
    .navbar-custom .header-actions .btn-favorito-nav,
    .navbar-custom .header-actions #reward-dropdown,
    .navbar-custom .header-actions #notif-dropdown {
        display: none !important;
    }
}

@media (max-width: 380px) {
    .navbar-custom .jta-header {
        padding: 8px 10px;
        gap: 8px;
    }

    .navbar-custom .header-actions {
        gap: .25rem !important;
    }

    .navbar-custom .header-actions .btn-icon {
        width: 32px;
        height: 32px;
    }
}

/* El modal no debe reflowar ni recomponer el texto del fondo. */
html {
    scrollbar-gutter: stable;
}

body.modal-open {
    padding-right: 0 !important;
}

.modal-backdrop,
.modal-backdrop.show {
    background-color: #17110e;
    opacity: .55 !important;
    -webkit-backdrop-filter: none !important;
    backdrop-filter: none !important;
}

body.modal-open .navbar-custom,
body.modal-open .jta-catbar {
    -webkit-backdrop-filter: none !important;
    backdrop-filter: none !important;
}

#modalGuardarCarrito,
#modalListarCarts {
    -webkit-backdrop-filter: none !important;
    backdrop-filter: none !important;
}

@media (max-width: 767.98px) {
    /* En móvil la capa translúcida hacía que el texto del fondo se viera
       duplicado al componer. Un fondo opaco evita el artefacto. */
    .modal-backdrop,
    .modal-backdrop.show {
        background-color: #1b1411 !important;
        opacity: 1 !important;
    }
}
    </style>

    <!-- Chat System CSS -->
    <link rel="stylesheet" href="assets/css/chat.css">

    <!-- Leaflet CSS -->
    <link rel="stylesheet" href="../publico/vendors/leaflet/leaflet.css" crossorigin="">

    <?php if ($es_tienda_individual): ?>
        <!-- Select2 (buscador de categorías) -->
        <link rel="stylesheet" href="../publico/vendors/select2/dist/css/select2.min.css">
    <?php endif; ?>
    <script type="text/javascript">
        (function(c, l, a, r, i, t, y) {
            c[a] = c[a] || function() {
                (c[a].q = c[a].q || []).push(arguments)
            };
            t = l.createElement(r);
            t.async = 1;
            t.src = "https://www.clarity.ms/tag/" + i;
            y = l.getElementsByTagName(r)[0];
            y.parentNode.insertBefore(t, y);
        })(window, document, "clarity", "script", "vkl5wdgfvq");
    </script>
    <style>
        .imagen-cuadrada {
            width: 100%;
            /* O el ancho que necesites */
            aspect-ratio: 1 / 1;
            /* Mantiene proporción 1:1 */
            object-fit: cover;
            /* Ajusta la imagen sin aplastarla */
        }

        /* Custom Modal Styles */
        .modal-content {
            border: none;
        }

        .modal-xl-custom {
            max-width: 1100px;
        }

        .list-group-item-action {
            transition: all 0.2s ease;
            border-left: 4px solid transparent;
        }

        .list-group-item-action:hover {
            background-color: #FAF6ED;
            border-left-color: var(--primary-color);
            padding-left: 2rem !important;
        }

        .modal-header {
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            padding: 1.5rem 1.75rem;
        }

        .modal-footer {
            border-top: 1px solid rgba(0, 0, 0, 0.05);
        }

        .empty-state {
            text-align: center;
            padding: 3.5rem 1.5rem;
            color: #8A7A6B;
        }

        .empty-state i {
            font-size: 3.5rem;
            display: block;
            margin-bottom: 1rem;
            opacity: 0.4;
        }

        /* ---- Premium Cart Modal ---- */
        #modalCarrito .modal-content {
            border: none;
            border-radius: 20px;
            overflow: hidden;
            background: #fff;
            box-shadow:
                0 25px 50px -12px rgba(0, 0, 0, 0.15),
                0 0 0 1px rgba(0, 0, 0, 0.03);
        }

        #modalCarrito .modal-header {
            padding: 1.25rem 1.5rem;
            border-bottom: 1px solid rgba(0, 0, 0, 0.06);
            background: linear-gradient(135deg, #fafffe, #f0faf4);
        }

        #modalCarrito .modal-title {
            font-size: 1.1rem;
            font-weight: 700;
            letter-spacing: -0.02em;
            display: flex;
            align-items: center;
            gap: 0.6rem;
        }

        #modalCarrito .modal-title .cart-icon-badge {
            width: 36px;
            height: 36px;
            border-radius: 12px;
            background: var(--primary-color);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-size: 1rem;
            box-shadow: 0 4px 12px rgba(111, 175, 122, 0.25);
        }

        #modalCarrito .btn-close {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: rgba(0, 0, 0, 0.08);
            opacity: 1;
            transition: all 0.2s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.8rem;
            filter: none;
        }

        #modalCarrito .btn-close::before {
            content: '\2715';
            font-size: 0.85rem;
            font-weight: 600;
            color: var(--text-secondary);
            line-height: 1;
        }

        #modalCarrito .btn-close:hover {
            background: rgba(0, 0, 0, 0.12);
            transform: rotate(90deg);
        }

        #modalCarrito .btn-close:hover::before {
            color: var(--text-primary);
        }

        #modalCarrito .modal-body {
            padding: 0;
        }

        #cart-items {
            padding: 1rem 1.25rem !important;
            scrollbar-width: thin;
            scrollbar-color: rgba(0, 0, 0, 0.12) transparent;
        }

        #cart-items::-webkit-scrollbar {
            width: 5px;
        }

        #cart-items::-webkit-scrollbar-track {
            background: transparent;
        }

        #cart-items::-webkit-scrollbar-thumb {
            background: rgba(0, 0, 0, 0.12);
            border-radius: 10px;
        }

        .store-cart-group {
            border: 1px solid rgba(0, 0, 0, 0.05) !important;
            border-radius: 14px !important;
            padding: 0.85rem !important;
            margin-bottom: 0.75rem !important;
            background: #fafcfb !important;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.03);
        }

        .store-cart-group h6 {
            font-size: 0.8rem !important;
            font-weight: 700 !important;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--text-secondary) !important;
            border-bottom: 1px dashed rgba(0, 0, 0, 0.06) !important;
            padding-bottom: 0.6rem !important;
            margin-bottom: 0.6rem !important;
            display: flex;
            align-items: center;
            gap: 0.4rem;
        }

        .store-cart-group h6 i {
            color: var(--primary-color);
            font-size: 0.9rem;
        }

        .cart-item {
            transition: all 0.25s cubic-bezier(0.16, 1, 0.3, 1);
            background: #fff;
            border-radius: 12px !important;
            margin-bottom: 0.5rem !important;
            padding: 0.75rem 0.85rem !important;
            border: 1px solid rgba(0, 0, 0, 0.04) !important;
            position: relative;
        }

        .cart-item:last-child {
            margin-bottom: 0 !important;
        }

        .cart-item:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.06);
            border-color: rgba(111, 175, 122, 0.2) !important;
        }

        .cart-item-title {
            font-weight: 600;
            color: var(--text-primary);
            font-size: 0.88rem;
            line-height: 1.3;
            letter-spacing: -0.01em;
        }

        .cart-item-price {
            font-weight: 700;
            color: var(--primary-color);
            font-size: 0.9rem;
            letter-spacing: -0.02em;
        }

        .cart-item .qty-badge {
            font-size: 0.7rem;
            font-weight: 600;
            background: rgba(111, 175, 122, 0.1);
            color: var(--primary-dark);
            padding: 0.25rem 0.55rem;
            border-radius: 6px;
            letter-spacing: 0.02em;
        }

        .cart-item .btn-remove-item {
            width: 30px;
            height: 30px;
            border-radius: 10px;
            border: none;
            background: rgba(239, 68, 68, 0.06);
            color: #ef4444;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.8rem;
            transition: all 0.2s ease;
            flex-shrink: 0;
            opacity: 0.6;
        }

        .cart-item .btn-remove-item:hover {
            background: rgba(239, 68, 68, 0.12);
            opacity: 1;
            transform: scale(1.05);
        }

        /* Cart Footer */
        #cart-footer {
            border-top: 1px solid rgba(0, 0, 0, 0.06) !important;
            padding: 1.25rem 1.5rem !important;
            background: #fafcfb !important;
        }

        .cart-total-section {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }

        .cart-total-label {
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: var(--text-secondary);
        }

        .cart-total-amount {
            text-align: right;
            line-height: 1.2;
        }

        .cart-total-amount .total-dolar {
            font-size: 1.5rem;
            font-weight: 800;
            color: var(--text-primary);
            letter-spacing: -0.03em;
        }

        .cart-total-amount .total-bs {
            font-size: 0.8rem;
            color: var(--text-secondary);
            font-weight: 500;
        }

        .cart-total-divider {
            height: 1px;
            background: linear-gradient(90deg, transparent, rgba(0, 0, 0, 0.06), transparent);
            margin: 0.75rem 0;
        }

        .btn-checkout {
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            color: white;
            border: none;
            font-weight: 700;
            padding: 0.85rem;
            border-radius: 14px;
            transition: all 0.3s cubic-bezier(0.16, 1, 0.3, 1);
            font-size: 0.95rem;
            letter-spacing: -0.01em;
            position: relative;
            overflow: hidden;
        }

        .btn-checkout::before {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.15), transparent);
            opacity: 0;
            transition: opacity 0.3s;
        }

        .btn-checkout:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(111, 175, 122, 0.35);
            color: white;
        }

        .btn-checkout:hover::before {
            opacity: 1;
        }

        .btn-checkout:active {
            transform: translateY(0);
        }

        .cart-actions-row {
            display: flex;
            gap: 0.5rem;
        }

        .cart-actions-row .btn {
            border-radius: 10px;
            font-size: 0.8rem;
            font-weight: 600;
            padding: 0.6rem;
            transition: all 0.2s ease;
        }

        .btn-save-cart {
            border: 1px solid rgba(111, 175, 122, 0.25);
            color: var(--primary-dark);
            background: rgba(111, 175, 122, 0.06);
        }

        .btn-save-cart:hover {
            background: rgba(111, 175, 122, 0.12);
            border-color: rgba(111, 175, 122, 0.35);
        }

        .btn-save-cart-hero {
            background: linear-gradient(135deg, rgba(111, 175, 122, 0.12) 0%, rgba(78, 143, 99, 0.18) 100%);
            border: 1.5px solid rgba(111, 175, 122, 0.35);
            color: var(--primary-dark);
            font-weight: 700;
            font-size: 0.82rem;
            padding: 0.65rem 0.8rem;
            border-radius: 10px;
            transition: all 0.2s ease;
        }

        .btn-save-cart-hero:hover {
            background: linear-gradient(135deg, rgba(111, 175, 122, 0.2) 0%, rgba(78, 143, 99, 0.28) 100%);
            border-color: rgba(111, 175, 122, 0.55);
            transform: translateY(-1px);
            box-shadow: 0 3px 10px rgba(111, 175, 122, 0.15);
        }

        .btn-load-cart-hero {
            background: linear-gradient(135deg, rgba(136, 152, 180, 0.1) 0%, rgba(100, 120, 160, 0.15) 100%);
            border: 1.5px solid rgba(136, 152, 180, 0.3);
            color: #4a5a76;
            font-weight: 700;
            font-size: 0.82rem;
            padding: 0.65rem 0.8rem;
            border-radius: 10px;
            transition: all 0.2s ease;
        }

        .btn-load-cart-hero:hover {
            background: linear-gradient(135deg, rgba(136, 152, 180, 0.18) 0%, rgba(100, 120, 160, 0.22) 100%);
            border-color: rgba(136, 152, 180, 0.5);
            transform: translateY(-1px);
            box-shadow: 0 3px 10px rgba(136, 152, 180, 0.12);
        }

        .cart-quick-actions {
            display: flex;
            gap: 0.5rem;
        }

        .btn-clear-cart {
            border: 1px solid rgba(0, 0, 0, 0.08);
            color: var(--text-secondary);
            background: transparent;
        }

        .btn-clear-cart:hover {
            background: rgba(239, 68, 68, 0.06);
            color: #ef4444;
            border-color: rgba(239, 68, 68, 0.2);
        }

        /* Empty cart state */
        .cart-empty-state {
            text-align: center;
            padding: 3rem 1.5rem;
        }

        .cart-empty-state .empty-icon {
            width: 72px;
            height: 72px;
            border-radius: 20px;
            background: rgba(111, 175, 122, 0.08);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 1rem;
        }

        .cart-empty-state .empty-icon i {
            font-size: 2rem;
            color: var(--primary-color);
            opacity: 0.6;
        }

        .cart-empty-state h6 {
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 0.35rem;
            font-size: 1rem;
        }

        .cart-empty-state p {
            color: var(--text-secondary);
            font-size: 0.85rem;
            margin: 0;
        }

        /* ============================================================
           Mi Carrito: superficie limpia, lista y jerarquía clara
           ============================================================ */

        #modalCarrito .modal-dialog {
            max-width: 520px;
        }

        #modalCarrito .modal-content {
            border: 1px solid var(--jta-line);
            border-radius: 20px;
            background: #FFFFFF;
            box-shadow: 0 24px 60px -32px rgba(36, 26, 21, .42);
            overflow: hidden;
        }

        #modalCarrito .modal-header {
            align-items: center;
            padding: 20px 22px;
            border-bottom: 1px solid var(--jta-line);
            background: #FFFFFF;
        }

        #modalCarrito .modal-title {
            display: flex;
            align-items: center;
            gap: 10px;
            font-family: var(--font-display);
            font-size: 1.15rem;
            font-weight: 700;
            letter-spacing: -.02em;
            color: var(--jta-ink);
        }

        #modalCarrito .cart-icon-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 34px;
            border-radius: 10px;
            border: 1px solid var(--jta-line);
            background: var(--jta-cream);
            color: var(--jta-red);
            font-size: 1rem;
            box-shadow: none;
        }

        .cart-modal-count {
            margin-left: 2px;
            font-family: var(--font-body);
            font-size: .72rem;
            font-weight: 500;
            letter-spacing: 0;
            text-transform: none;
            color: #A29384;
        }

        #modalCarrito .btn-close {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 32px;
            height: 32px;
            padding: 0;
            border: 1px solid var(--jta-line);
            border-radius: 50%;
            background-color: #FFFFFF;
            background-image: none;
            box-shadow: none;
            opacity: 1;
            filter: none;
            transition: background-color .18s ease, border-color .18s ease;
        }

        #modalCarrito .btn-close::before {
            content: '\2715';
            display: block;
            font-size: .8rem;
            font-weight: 600;
            line-height: 1;
            color: var(--jta-ink-soft);
        }

        #modalCarrito .btn-close:hover {
            background-color: var(--jta-cream);
            border-color: var(--jta-gold);
            transform: none;
            opacity: 1;
        }

        #modalCarrito .btn-close:hover::before {
            color: var(--jta-red);
        }

        #modalCarrito .modal-body {
            padding: 0;
            background: #FFFFFF;
        }

        #cart-items {
            max-height: 420px;
            overflow-y: auto;
            padding: 14px 20px !important;
            scrollbar-width: thin;
            scrollbar-color: var(--jta-line) transparent;
        }

        #cart-items::-webkit-scrollbar {
            width: 5px;
        }

        #cart-items::-webkit-scrollbar-track {
            background: transparent;
        }

        #cart-items::-webkit-scrollbar-thumb {
            background: var(--jta-line);
            border-radius: 10px;
        }

        .store-cart-group {
            margin: 0 0 4px !important;
            padding: 0 !important;
            border: 0 !important;
            border-radius: 0 !important;
            background: transparent !important;
            box-shadow: none;
        }

        .store-cart-group h6 {
            display: flex;
            align-items: center;
            gap: 6px;
            margin: 0 0 6px !important;
            padding: 0 !important;
            border: 0 !important;
            font-size: .68rem !important;
            font-weight: 700 !important;
            letter-spacing: .12em;
            text-transform: uppercase;
            color: #A29384 !important;
        }

        .store-cart-group h6 i {
            color: var(--jta-gold-deep);
            font-size: .85rem;
        }

        .store-items {
            display: grid;
            gap: 0;
        }

        .cart-item {
            display: grid;
            grid-template-columns: 64px minmax(0, 1fr);
            gap: 14px;
            align-items: start;
            margin: 0 !important;
            padding: 14px 0 !important;
            border: 0 !important;
            border-bottom: 1px solid var(--jta-line) !important;
            border-radius: 0 !important;
            background: transparent;
            transition: none;
            position: relative;
        }

        .cart-item:last-child {
            border-bottom: 0 !important;
        }

        .cart-item:hover {
            transform: none;
            box-shadow: none;
            border-color: var(--jta-line) !important;
        }

        .cart-item-thumb {
            width: 64px;
            height: 80px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            border: 1px solid var(--jta-line);
            border-radius: 10px;
            background: var(--jta-cream);
        }

        .cart-item-thumb img {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .cart-item-thumb i {
            display: none;
            color: #A29384;
            font-size: 1.2rem;
        }

        .cart-item-thumb.no-img i {
            display: block;
        }

        .cart-item-info {
            display: flex;
            flex-direction: column;
            gap: 8px;
            min-width: 0;
        }

        .cart-item-top {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 10px;
        }

        .cart-item-title {
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            font-family: var(--font-body);
            font-size: .9rem;
            font-weight: 600;
            line-height: 1.3;
            letter-spacing: -.01em;
            color: var(--jta-ink);
        }

        .cart-item-variant {
            margin-top: 2px;
            font-size: .74rem;
            color: #A29384;
        }

        .cart-item .btn-remove-item {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 28px;
            width: 28px;
            height: 28px;
            padding: 0;
            border: 0;
            border-radius: 8px;
            background: transparent;
            color: #A29384;
            font-size: .8rem;
            opacity: 1;
            transition: color .16s ease, background-color .16s ease;
        }

        .cart-item .btn-remove-item:hover {
            background: #FBECEA;
            color: var(--jta-red);
            transform: none;
        }

        .cart-item-bottom {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }

        .cart-item-qty {
            display: inline-flex;
            align-items: center;
            height: 32px;
            border: 1px solid var(--jta-line);
            border-radius: 8px;
        }

        .cart-qty-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 28px;
            height: 30px;
            padding: 0;
            border: 0;
            background: transparent;
            color: var(--jta-ink);
            font-size: .8rem;
        }

        .cart-qty-btn:hover {
            color: var(--jta-red);
            background: var(--jta-cream);
        }

        .cart-qty-value {
            min-width: 26px;
            text-align: center;
            font-size: .8rem;
            font-weight: 700;
            color: var(--jta-ink);
        }

        .cart-item-price {
            font-size: .95rem;
            font-weight: 700;
            letter-spacing: -.01em;
            color: var(--jta-red);
            white-space: nowrap;
        }

        #cart-footer {
            padding: 0 !important;
            border-top: 1px solid var(--jta-line) !important;
            background: #FFFFFF !important;
        }

        .cart-total-section {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin: 0 !important;
            padding: 16px 22px;
            background: var(--jta-cream);
            border-bottom: 1px solid var(--jta-line);
        }

        .cart-total-label {
            font-size: .7rem;
            font-weight: 700;
            letter-spacing: .12em;
            text-transform: uppercase;
            color: var(--jta-ink-soft);
        }

        .cart-total-amount {
            text-align: right;
            line-height: 1.1;
        }

        .cart-total-amount .total-dolar {
            font-size: 1.5rem;
            font-weight: 700;
            letter-spacing: -.02em;
            color: var(--jta-ink);
        }

        .cart-total-amount .total-bs {
            margin-top: 3px;
            font-size: .75rem;
            font-weight: 500;
            color: var(--jta-ink-soft);
        }

        .cart-total-divider {
            display: none;
        }

        .cart-footer-actions {
            padding: 16px 22px 20px;
        }

        .cart-footer-actions .btn-checkout {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            height: 48px;
            padding: 0 20px;
            border: 0;
            border-radius: 10px;
            background: var(--jta-red);
            color: #FFFFFF;
            font-family: var(--font-body);
            font-size: .88rem;
            font-weight: 600;
            letter-spacing: 0;
            text-transform: none;
            box-shadow: none;
            transition: background-color .18s ease, transform .12s ease;
        }

        .cart-footer-actions .btn-checkout::before {
            display: none;
        }

        .cart-footer-actions .btn-checkout:hover {
            background: var(--jta-red-deep);
            color: #FFFFFF;
            transform: none;
            box-shadow: none;
        }

        .cart-footer-actions .btn-checkout:active {
            transform: scale(.99);
        }

        .cart-quick-actions {
            display: flex;
            gap: 8px;
            margin: 10px 0;
        }

        .cart-quick-actions .btn {
            flex: 1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            height: 36px;
            padding: 0 10px;
            border: 1px solid var(--jta-line);
            border-radius: 8px;
            background: #FFFFFF;
            color: var(--jta-ink-soft);
            font-size: .76rem;
            font-weight: 600;
            box-shadow: none;
        }

        .cart-quick-actions .btn:hover {
            background: var(--jta-cream);
            border-color: var(--jta-gold);
            color: var(--jta-ink);
            transform: none;
            box-shadow: none;
        }

        .cart-actions-row {
            display: flex;
        }

        .cart-actions-row .btn-clear-cart {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            height: 36px;
            padding: 0 10px;
            border: 0;
            border-radius: 8px;
            background: transparent;
            color: #A29384;
            font-size: .76rem;
            font-weight: 600;
            box-shadow: none;
        }

        .cart-actions-row .btn-clear-cart:hover {
            background: #FBECEA;
            color: var(--jta-red);
            border-color: transparent;
        }

        .cart-empty-state {
            padding: 50px 24px 46px;
            text-align: center;
        }

        .cart-empty-state .empty-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 64px;
            height: 64px;
            margin-bottom: 14px;
            border: 1px solid var(--jta-line);
            border-radius: 50%;
            background: var(--jta-cream);
        }

        .cart-empty-state .empty-icon i {
            font-size: 1.6rem;
            color: var(--jta-gold-deep);
            opacity: 1;
        }

        .cart-empty-state h6 {
            margin: 0 0 4px;
            font-size: 1rem;
            font-weight: 700;
            color: var(--jta-ink);
        }

        .cart-empty-state p {
            margin: 0;
            font-size: .84rem;
            color: var(--jta-ink-soft);
        }

        .cart-empty-cta {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            height: 38px;
            margin-top: 16px;
            padding: 0 18px;
            border: 1px solid var(--jta-line);
            border-radius: 999px;
            background: #FFFFFF;
            color: var(--jta-ink);
            font-size: .8rem;
            font-weight: 600;
            transition: border-color .16s ease, background-color .16s ease;
        }

        .cart-empty-cta:hover {
            border-color: var(--jta-gold);
            background: var(--jta-cream);
        }

        @media (max-width: 575.98px) {
            #modalCarrito .modal-dialog {
                margin: .5rem;
                max-width: calc(100% - 1rem);
            }

            #modalCarrito .modal-content {
                border-radius: 16px;
            }

            #modalCarrito .modal-header {
                padding: 16px 18px;
            }

            #cart-items {
                max-height: 52vh;
                padding: 10px 16px !important;
            }

            .cart-footer-actions {
                padding: 14px 18px 18px;
            }

            .cart-item {
                grid-template-columns: 56px minmax(0, 1fr);
                gap: 12px;
                padding: 12px 0 !important;
            }

            .cart-item-thumb {
                width: 56px;
                height: 70px;
            }

            .cart-empty-state {
                padding: 40px 18px 36px;
            }
        }

        /* Cart Flying Animation */
        .btn-add-to-car {
            position: relative;
        }

        .btn-add-to-car .cart-item-anim {
            position: absolute;
            height: 24px;
            width: 24px;
            top: -10px;
            right: -10px;
            display: none;
            z-index: 1000;
        }

        .btn-add-to-car .cart-item-anim:before {
            content: '1';
            display: block;
            line-height: 24px;
            height: 24px;
            width: 24px;
            font-size: 12px;
            font-weight: 600;
            background: #2bd156;
            color: white;
            border-radius: 20px;
            text-align: center;
        }

        .btn-add-to-car.sendtocart .cart-item-anim {
            display: block;
            animation: xAxis 1s forwards cubic-bezier(1.000, 0.440, 0.840, 0.165);
        }

        .btn-add-to-car.sendtocart .cart-item-anim:before {
            animation: yAxis 1s alternate forwards cubic-bezier(0.165, 0.840, 0.440, 1.000);
        }

        .btn-cart.shake {
            animation: shakeCart .4s ease-in-out forwards;
        }

        @keyframes xAxis {
            100% {
                transform: translateX(calc(100vw - 150px));
                /* Rough estimate to top-right */
            }
        }

        @keyframes yAxis {
            100% {
                transform: translateY(calc(-100vh + 100px));
                /* Rough estimate to top-right */
            }
        }

        @keyframes shakeCart {
            25% {
                transform: translateX(6px);
            }

            50% {
                transform: translateX(-4px);
            }

            75% {
                transform: translateX(2px);
            }

            100% {
                transform: translateX(0);
            }
        }

        /* Skeleton Loader Styles */
        .skeleton-card {
            background: white;
            border-radius: var(--radius-lg);
            overflow: hidden;
            box-shadow: var(--shadow-sm);
            height: 100%;
        }

        .skeleton-img {
            width: 100%;
            aspect-ratio: 1/1;
            background: #F2EADB;
        }

        .skeleton-body {
            padding: 1.25rem;
        }

        .skeleton-text {
            height: 1rem;
            background: #F2EADB;
            border-radius: 4px;
            margin-bottom: 0.5rem;
        }

        .skeleton-price {
            height: 1.5rem;
            width: 60%;
            background: #F2EADB;
            border-radius: 4px;
            margin-bottom: 1rem;
        }

        .skeleton-button {
            height: 32px;
            background: #F2EADB;
            border-radius: var(--radius-md);
        }

        .shimmer {
            position: relative;
            overflow: hidden;
        }

        .shimmer::after {
            content: "";
            position: absolute;
            top: 0;
            right: 0;
            bottom: 0;
            left: 0;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.5), transparent);
            animation: shimmer 1.5s infinite;
        }

        @keyframes shimmer {
            0% {
                transform: translateX(-100%);
            }

            100% {
                transform: translateX(100%);
            }
        }


        .text-sm {
            font-size: 70% !important;
        }

        .text-xs {
            font-size: 60% !important;
        }

        .badge-aliado {
            background: linear-gradient(135deg, #FAF6ED 0%, #F2EADB 100%);
            color: #166534;
            border: 1px solid #bbf7d0;
            font-size: 0.7rem;
            padding: 0.2rem 0.6rem;
            border-radius: 99px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05);
            margin-bottom: 0.5rem;
        }

        .badge-aliado i {
            font-size: 0.8rem;
        }

        /* Badge de tienda origen — aparece en modo Marketplace */
        .badge-tienda-origen {
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
            font-size: 0.68rem;
            font-weight: 600;
            padding: 0.18rem 0.55rem;
            border-radius: 99px;
            text-decoration: none;
            transition: background 0.2s, box-shadow 0.2s;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
            white-space: nowrap;
            max-width: 130px;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .badge-tienda-origen:hover {
            background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
            box-shadow: 0 2px 6px rgba(29, 78, 216, 0.15);
            color: #1e3a8a;
        }

        .badge-tienda-origen i {
            font-size: 0.75rem;
            flex-shrink: 0;
        }

        /* ===== CARD ACTIONS - Add to Cart row ===== */
        .card-actions {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 0.75rem 0.75rem;
        }

        .quantity-control {
            display: flex;
            align-items: center;
            border: 1.5px solid #E7DFD2;
            border-radius: 8px;
            overflow: hidden;
            flex-shrink: 0;
            height: 36px;
        }

        .btn-qty {
            width: 30px;
            height: 100%;
            background: #ffffff;
            border: none;
            font-size: 1.1rem;
            font-weight: 600;
            color: #3B2E26;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background 0.15s;
            padding: 0;
            line-height: 1;
        }

        .btn-qty:hover {
            background: #f1f3f5;
        }

        .qty-input {
            width: 28px;
            height: 100%;
            border: none;
            border-left: 1.5px solid #E7DFD2;
            border-right: 1.5px solid #E7DFD2;
            text-align: center;
            font-size: 0.88rem;
            font-weight: 600;
            color: #212529;
            background: #ffffff;
            padding: 0;
            -moz-appearance: textfield;
        }

        .qty-input::-webkit-outer-spin-button,
        .qty-input::-webkit-inner-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }

        /* The green Agregar button */
        .btn-add {
            flex: 1;
            height: 36px;
            background: #A30A12;
            color: #ffffff;
            border: none;
            border-radius: 8px;
            font-size: 0.85rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.35rem;
            cursor: pointer;
            transition: background 0.2s, transform 0.1s;
            white-space: nowrap;
        }

        .btn-add:hover {
            background: #155f38;
        }

        .btn-add:active {
            transform: scale(0.97);
        }

        .btn-add:disabled,
        .btn-add.disabled {
            background: #A2937F;
            cursor: not-allowed;
            transform: none;
        }

        .btn-add i {
            font-size: 0.95rem;
        }

        /* Tiendas ribbon (marketplace homepage) */
        .tiendas-section {
            padding: 28px 0 0;
        }

        .tiendas-section-header {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            margin-bottom: 16px;
        }

        .tiendas-section-header h2 {
            font-size: 1.25rem;
            font-weight: 800;
            color: #1a1a1a;
            margin: 0 0 2px;
        }

        .tiendas-section-header p {
            font-size: 0.82rem;
            color: #666;
            margin: 0;
        }

        /* Anclas del home: compensan la cabecera + barra de categorías */
        #productos {
            scroll-margin-top: calc(var(--jta-header-h, 76px) + 48px);
        }

        .home-cats {
            margin: 0 0 28px;
        }

        .home-cats-panel {
            background: #fff;
            border: 1px solid #EDE5D8;
            border-radius: 18px;
            padding: 22px 24px 24px;
            box-shadow: 0 6px 24px rgba(15, 23, 42, 0.05);
        }

        .home-cats-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 18px;
        }

        .home-cats-head h2 {
            font-size: 1.35rem;
            font-weight: 800;
            color: #241A15;
            margin: 0;
            letter-spacing: -0.01em;
        }

        .home-cats-head p {
            font-size: 0.82rem;
            color: #6A5A4C;
            margin: 2px 0 0;
        }

        .home-cats-toggle {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            border: 1px solid #E7DFD2;
            background: #FAF6ED;
            color: #A30A12;
            font-size: 0.8rem;
            font-weight: 700;
            padding: 8px 12px;
            border-radius: 999px;
            cursor: pointer;
            transition: background 0.2s, border-color 0.2s;
            white-space: nowrap;
        }

        .home-cats-toggle:hover {
            background: #F2EADB;
            border-color: #E4C57F;
        }

        .home-cats-toggle i {
            font-size: 0.75rem;
        }

        .home-cats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
            gap: 14px;
        }

        .home-cat-card {
            display: flex;
            align-items: center;
            gap: 14px;
            min-height: 112px;
            padding: 10px 12px 10px 10px;
            background: #fff;
            border: 1px solid #E7DFD2;
            border-radius: 14px;
            color: #241A15;
            text-decoration: none;
            transition: border-color 0.2s, box-shadow 0.2s, transform 0.2s, background 0.2s;
        }

        .home-cat-card:hover {
            border-color: #E4C57F;
            box-shadow: 0 10px 26px rgba(163, 10, 18, 0.12);
            transform: translateY(-3px);
            color: #241A15;
        }

        .home-cat-card.active {
            border-color: #A30A12;
            background: #f7fdf9;
            box-shadow: 0 0 0 3px rgba(163, 10, 18, 0.12);
        }

        .home-cat-icon {
            flex: 0 0 92px;
            height: 92px;
            border-radius: 11px;
            background: #f6f7f8;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            padding: 10px;
            box-shadow: inset 0 0 0 1px #F2EADB;
        }

        .home-cat-icon img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
            border-radius: 6px;
        }

        .home-cat-icon i {
            font-size: 2rem;
            color: #A30A12;
        }

        .home-cat-info {
            flex: 1 1 auto;
            min-width: 0;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .home-cat-name {
            font-size: 0.97rem;
            font-weight: 700;
            line-height: 1.25;
            color: #241A15;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        .home-cat-count {
            font-size: 0.76rem;
            font-weight: 500;
            color: #8a94a6;
        }

        .home-cat-arrow {
            flex: 0 0 auto;
            color: #c3cad4;
            font-size: 0.95rem;
            transition: color 0.2s, transform 0.2s;
        }

        .home-cat-card:hover .home-cat-arrow,
        .home-cat-card.active .home-cat-arrow {
            color: #A30A12;
            transform: translateX(2px);
        }

        .home-cat-extra {
            display: none;
        }

        .home-cats-grid.expanded .home-cat-extra {
            display: flex;
        }

        @media (max-width: 575.98px) {
            .home-cats-panel {
                padding: 16px;
                border-radius: 14px;
            }

            .home-cats-head {
                align-items: flex-start;
                flex-direction: column;
                gap: 10px;
            }

            .home-cat-card {
                min-height: 96px;
                gap: 12px;
            }

            .home-cat-icon {
                flex-basis: 76px;
                height: 76px;
                padding: 8px;
            }
        }


        .tiendas-ribbon {
            position: relative;
        }

        .tiendas-ribbon-nav {
            position: absolute;
            top: 50%;
            transform: translateY(-50%);
            z-index: 10;
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: #fff;
            border: 1px solid #e0e0e0;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.12);
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            color: #333;
            font-size: 1rem;
            transition: box-shadow 0.2s, background 0.2s;
        }

        .tiendas-ribbon-nav:hover {
            background: #f0faf4;
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.16);
        }

        .tiendas-ribbon-nav.left {
            left: -18px;
        }

        .tiendas-ribbon-nav.right {
            right: -18px;
        }

        .tiendas-ribbon-nav.hidden {
            opacity: 0;
            pointer-events: none;
        }

        .tiendas-ribbon-scroll {
            display: flex;
            gap: 14px;
            overflow-x: auto;
            padding: 6px 4px 12px;
            scroll-snap-type: x mandatory;
            -webkit-overflow-scrolling: touch;
            scrollbar-width: none;
        }

        .tiendas-ribbon-scroll::-webkit-scrollbar {
            display: none;
        }

        .tienda-chip {
            display: flex;
            flex-direction: column;
            align-items: stretch;
            text-align: left;
            background: #fff;
            border: 1.5px solid #EDE5D8;
            border-radius: 14px;
            padding: 0;
            overflow: hidden;
            text-decoration: none;
            flex-shrink: 0;
            scroll-snap-align: start;
            transition: border-color 0.2s, box-shadow 0.2s, transform 0.18s;
            width: 250px;
            cursor: pointer;
            position: relative;
        }

        .tienda-chip:hover {
            border-color: #A30A12;
            box-shadow: 0 4px 16px rgba(163, 10, 18, 0.12);
            transform: translateY(-2px);
            text-decoration: none;
        }

        .tienda-chip.active-tienda {
            border-color: #A30A12;
            box-shadow: 0 0 0 2px rgba(163, 10, 18, 0.15);
        }

        .tienda-chip-cover {
            height: 96px;
            flex-shrink: 0;
            background: linear-gradient(145deg, #FAF6ED 0%, #eef6f1 50%, #e8f5ec 100%);
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .tienda-chip-cover img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .tienda-chip-cover i {
            font-size: 28px;
            color: #b3c9bc;
        }

        .tienda-chip-body {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 0 14px 14px;
            margin-top: -24px;
            position: relative;
        }

        .tienda-chip-logo {
            width: 52px;
            height: 52px;
            border-radius: 50%;
            overflow: hidden;
            background: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 3px solid #fff;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.14);
            flex-shrink: 0;
        }

        .tienda-chip-logo img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .tienda-chip-logo i {
            font-size: 22px;
            color: #A2937F;
        }

        .tienda-chip-info {
            flex: 1;
            min-width: 0;
            padding-top: 26px;
        }

        .tienda-chip-name {
            font-size: 13px;
            font-weight: 700;
            color: #1a1a1a;
            line-height: 1.3;
            margin-bottom: 4px;
            display: flex;
            align-items: center;
            justify-content: flex-start;
            gap: 4px;
        }

        .tienda-chip-name .verified-dot {
            color: #A30A12;
            font-size: 12px;
            flex-shrink: 0;
        }

        .tienda-chip-cat {
            display: block;
            font-size: 11px;
            color: #888;
            margin-bottom: 4px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 100%;
        }

        .tienda-chip-count {
            font-size: 11px;
            color: #555;
            font-weight: 500;
        }

        .tienda-chip-arrow {
            font-size: 15px;
            color: #333;
            margin-top: 32px;
            flex-shrink: 0;
        }

        .tienda-chip-more {
            background: #f6fbf8;
            border-color: #d9ebe2;
            align-items: center;
            justify-content: center;
            text-align: center;
            padding: 20px 18px;
            gap: 4px;
        }

        .tienda-chip-more:hover {
            background: #eef8f2;
            border-color: #A30A12;
        }

        .tienda-chip-more-icon {
            width: 46px;
            height: 46px;
            border-radius: 50%;
            border: 1.5px solid #bcdccb;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            color: #A30A12;
            margin-bottom: 4px;
        }

        .tienda-chip-more-title {
            font-size: 15px;
            font-weight: 800;
            color: #A30A12;
        }

        .tienda-chip-more-sub {
            font-size: 11px;
            color: #6b8f7d;
        }

        .tienda-chip-more-arrow {
            font-size: 16px;
            color: #A30A12;
            margin-top: 4px;
        }

        /* Tiendas favoritas del cliente */
        .favoritas-section {
            padding-top: 28px;
            padding-bottom: 4px;
        }

        .favoritas-head {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 16px;
        }

        .favoritas-head h2 {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 1.25rem;
            font-weight: 800;
            color: #1a1a1a;
            margin: 0 0 2px;
        }

        .favoritas-head h2 i {
            color: #ef5a6f;
            font-size: 1rem;
        }

        .favoritas-head p {
            font-size: 0.82rem;
            color: #666;
            margin: 0;
        }

        .favoritas-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(230px, 1fr));
            gap: 14px;
        }

        .favoritas-grid .tienda-chip {
            width: auto;
        }

        @media (max-width: 576px) {
            .favoritas-grid {
                grid-template-columns: 1fr;
            }
        }

        /* No-image product placeholder */
        .product-img-wrapper.no-img {
            background: linear-gradient(145deg, #FAF6ED 0%, #eef6f1 50%, #e8f5ec 100%);
        }

        /* Badge de unidades por paca/caja en productos al mayor */
        .product-mayor-badge {
            position: absolute;
            top: 8px;
            right: 8px;
            z-index: 3;
            background: #A30A12;
            color: #fff;
            border-radius: 999px;
            padding: 2px 9px;
            font-size: 0.72rem;
            font-weight: 800;
            line-height: 1.5;
            letter-spacing: 0.02em;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.22);
            pointer-events: none;
        }

        .product-img-wrapper.no-img::before {
            content: '';
            position: absolute;
            inset: 0;
            background: radial-gradient(circle at 70% 30%, rgba(199, 152, 56, 0.08) 0%, transparent 60%);
            pointer-events: none;
        }

        .product-img-wrapper.no-img .no-img-inner {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
        }

        .no-img-inner i {
            font-size: 32px;
            color: #C79838;
            opacity: 0.4;
            transition: transform 0.4s cubic-bezier(0.22, 1, 0.36, 1), opacity 0.3s;
        }

        .product-card:hover .no-img-inner i {
            transform: scale(1.08);
            opacity: 0.6;
        }

        /* Modal no-image */
        .modal-no-img {
            width: 100%;
            height: 100%;
            position: absolute;
            inset: 0;
            background: linear-gradient(145deg, #FAF6ED 0%, #eef6f1 50%, #e8f5ec 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 16px 0 0 16px;
        }

        .modal-no-img i {
            font-size: 72px;
            color: #C79838;
            opacity: 0.3;
        }
    </style>

    <!-- Scripts: fuse/dexie se cargan al final, junto al script que los usa -->

</head>


<div id="toast-cart" class="toast-cart">
    <div class="toast-icon">
        <i class="bi bi-check-lg"></i>
    </div>
    <div class="toast-text">Agregado al carrito</div>
</div>

<body class="bg-light <?= $zona_tienda === 'otro_estado' ? 'zona-bloqueada' : '' ?>" data-user-logged-in="<?php echo isLoggedIn() ? 'true' : 'false'; ?>">
    <div class="jta-loader" id="jtaLoader" aria-hidden="true">
        <svg class="jta-loader-logo" viewBox="0 0 100 100" fill="currentColor" fill-rule="evenodd">
            <path style="--i:0" d="M58.93 10.27 57.01 12.28 56.4 12.78 48.64 5.17 40.92 12.8 40.79 12.77 38.37 10.35 38.41 10.16 48.39 0.12 48.65 0Z"/>
            <path style="--i:1" d="M35.78 12.76 36.19 13.05 38.27 15.12 38.35 15.29 38.27 15.48 25.7 28.04 25.72 28.13 47.49 50.01 23.07 74.38 22.73 74.17 5.75 57.15 5.87 56.9 22.79 39.95 23.03 39.81 23.2 39.9 33.13 49.81 33.25 50.07 23.21 60.09 22.93 60.1 18.05 55.28 17.97 55.11 18.03 54.9 20.22 52.67 20.47 52.53 23 54.99 28.03 49.97 23.06 44.97 10.9 57.08 23.02 69.23 23.49 68.87 42.27 50.01 41.96 49.62 23.04 30.75 10.95 42.79 10.78 42.78 8.47 40.54 8.34 40.28Z"/>
            <path style="--i:2" d="M61.37 12.81 61.65 12.88 88.96 40.25 88.7 40.66 86.64 42.74 86.46 42.84 86.28 42.77 74.29 30.78 73.88 31.07 55.04 49.92 55.27 50.33 74.19 69.23 74.67 68.87 86.34 57.15 86.04 56.75 74.33 45.05 73.92 45.26 69.26 49.99 69.56 50.39 74.21 54.99 74.61 54.69 76.75 52.54 77.15 52.81 79.31 54.97 79.31 55.14 74.34 60.16 74.25 60.19 73.93 59.96 64.08 50.1 64.29 49.69 74.15 39.85 74.32 39.88 91.55 57.06 91.46 57.32 74.3 74.42 73.83 74.09 49.85 50.1 49.88 49.92 71.6 28.14 58.91 15.4 58.95 15.24Z"/>
            <path style="--i:3" d="M48.6 15.44 49.15 15.87 61.37 28.17 61.34 28.28 48.67 40.87 48.19 40.53 35.91 28.17ZM48.64 20.61 41.03 28.15 48.58 35.76 49.32 35.11 56.2 28.16 49.1 20.97Z"/>
            <path style="--i:4" d="M48.6 25.68 48.93 25.9 51.15 28.13 50.73 28.65 48.73 30.65 48.32 30.41 46.14 28.19 46.28 27.95Z"/>
            <path style="--i:5" d="M89.88 43.8 92.46 43.85 92.41 46.32 89.88 46.32Z"/>
            <path style="--i:6" d="M4.84 43.8 7.38 43.8 7.39 46.3 4.86 46.32Z"/>
            <path style="--i:7" d="M94.78 48.65 97.3 48.65 97.3 51.17 94.78 51.17Z"/>
            <path style="--i:8" d="M0 48.65 2.52 48.65 2.52 51.17 0 51.17Z"/>
            <path style="--i:9" d="M48.6 59.09 49.01 59.38 61.37 71.72 61.29 71.99 48.7 84.53 48.3 84.23 35.93 71.9 36.01 71.63ZM48.64 64.26 41.03 71.81 48.68 79.4 56.2 71.81 49.17 64.7Z"/>
            <path style="--i:10" d="M48.7 69.34 51.16 71.74 50.9 72.15 48.66 74.31 46.13 71.86 46.21 71.68 48.44 69.47Z"/>
            <path style="--i:11" d="M28.21 79.64 28.39 79.29 30.68 77.01 30.86 77.1 48.66 94.8 66.49 77.04 66.72 77.06 69.08 79.52 68.81 79.94 48.66 100 48.26 99.7Z"/>
        </svg>
        <p class="jta-loader-text">Cargando</p>
    </div>
    <script>
        (function () {
            var loader = document.getElementById('jtaLoader');
            if (!loader) return;

            // ?loader=1 deja el loader fijo para revisar la animación.
            if (new URLSearchParams(location.search).has('loader')) return;

            // Solo en la primera carga de la sesión: en cada clic interno molesta.
            try {
                if (sessionStorage.getItem('jtaLoaderVisto')) {
                    loader.remove();
                    return;
                }
            } catch (e) { }

            var cerrar = function () {
                try { sessionStorage.setItem('jtaLoaderVisto', '1'); } catch (e) { }
                loader.classList.add('is-hidden');
                setTimeout(function () { loader.remove(); }, 400);
            };

            if (document.readyState === 'complete') cerrar();
            else window.addEventListener('load', cerrar, { once: true });

            // Si "load" nunca dispara (una imagen colgada), no dejamos la tienda tapada.
            setTimeout(cerrar, 8000);
        })();
    </script>
    <!-- Navbar -->
    <?php include 'iseller_store/includes/navbar.php'; ?>
    <script>
        (function() {
            function syncHeaderHeight() {
                var nav = document.querySelector('.navbar-custom');
                if (nav) {
                    document.documentElement.style.setProperty('--jta-header-h', nav.offsetHeight + 'px');
                }
            }
            syncHeaderHeight();
            window.addEventListener('load', syncHeaderHeight);
            window.addEventListener('resize', syncHeaderHeight, { passive: true });
        })();
    </script>

    <!-- Hero Banner (Dynamic) -->
        <!-- BANNER DE TIENDA INDIVIDUAL -->
        <!-- BANNER DE TIENDA INDIVIDUAL -->
        <style>
            /* ===== STORE PROFILE HEADER ===== */
            .store-profile-header {
                position: relative;
                width: 100%;
                padding-top: 0;
            }

            .store-cover {
                position: relative;
                width: 100%;
                height: 360px;
                background-size: cover;
                background-position: top;
                display: flex;
                align-items: center;
            }

            /* Left gradient overlay for text legibility */
            .store-cover::before {
                content: '';
                position: absolute;
                inset: 0;
                background: linear-gradient(to right,
                        rgba(0, 0, 0, 0.72) 0%,
                        rgba(0, 0, 0, 0.55) 45%,
                        rgba(0, 0, 0, 0.10) 75%,
                        rgba(0, 0, 0, 0.00) 100%);
                z-index: 1;
            }

            .store-cover-content {
                position: relative;
                z-index: 2;
                display: flex;
                align-items: center;
                gap: 1.25rem;
                padding: 0 2rem;
                max-width: 680px;
            }

            /* Circular logo */
            .store-logo-img {
                width: 100px;
                height: 100px;
                object-fit: cover;
                border-radius: 50%;
                border: 3px solid rgba(255, 255, 255, 0.85);
                background-color: white;
                flex-shrink: 0;
                box-shadow: 0 4px 16px rgba(0, 0, 0, 0.4);
            }

            .store-logo-placeholder {
                width: 100px;
                height: 100px;
                border-radius: 50%;
                background: rgba(255, 255, 255, 0.15);
                border: 3px solid rgba(255, 255, 255, 0.5);
                display: flex;
                align-items: center;
                justify-content: center;
                flex-shrink: 0;
                font-size: 2.5rem;
                color: rgba(255, 255, 255, 0.7);
            }

            .store-text-info {
                color: #ffffff;
            }

            .store-app-download {
                display: inline-flex;
                align-items: center;
                gap: 0.45rem;
                margin-top: 0.9rem;
                padding: 0.55rem 1.1rem;
                border-radius: 999px;
                background: #ffffff;
                color: #A30A12;
                font-weight: 700;
                font-size: 0.88rem;
                text-decoration: none;
                border: 1.5px solid rgba(255, 255, 255, 0.9);
                box-shadow: 0 2px 10px rgba(0, 0, 0, 0.25);
            }

            .store-app-download:hover {
                background: #FAF6ED;
                color: #146c3f;
            }

            .store-title {
                font-size: 1.9rem;
                font-weight: 800;
                color: #ffffff;
                margin-bottom: 0.15rem;
                line-height: 1.1;
                display: flex;
                align-items: center;
                gap: 0.5rem;
            }

            .store-verified-badge {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                width: 26px;
                height: 24px;
                background: #A30A12;
                border-radius: 60% 40% 30% 70% / 60% 30% 70% 40%;
                flex-shrink: 0;
                animation: badge-morph 4s ease-in-out infinite;
            }

            @keyframes badge-morph {

                0%,
                100% {
                    border-radius: 60% 40% 30% 70% / 60% 30% 70% 40%;
                }

                25% {
                    border-radius: 30% 60% 70% 40% / 50% 60% 30% 60%;
                }

                50% {
                    border-radius: 50% 60% 30% 60% / 30% 50% 70% 50%;
                }

                75% {
                    border-radius: 40% 60% 50% 70% / 60% 40% 60% 30%;
                }
            }

            .store-verified-badge svg {
                width: 14px;
                height: 14px;
                fill: #fff;
            }

            .store-tagline {
                font-size: 0.9rem;
                color: rgba(255, 255, 255, 0.85);
                margin-bottom: 0.9rem;
                line-height: 1.45;
            }

            /* Badges on the image */
            .store-badges {
                display: flex;
                flex-wrap: wrap;
                gap: 0.5rem;
            }

            .store-badge {
                background: rgba(255, 255, 255, 0.15);
                backdrop-filter: blur(6px);
                border: 1px solid rgba(255, 255, 255, 0.3);
                padding: 0.35rem 0.9rem;
                border-radius: 50px;
                font-size: 0.82rem;
                font-weight: 500;
                font-family: inherit;
                color: #ffffff;
                display: inline-flex;
                align-items: center;
                gap: 0.4rem;
                transition: background 0.2s;
                white-space: nowrap;
            }

            .store-badge.clickable:hover {
                background: rgba(255, 255, 255, 0.28);
                cursor: pointer;
            }

            /* Segundo topbar del perfil de la tienda */
            :root {
                --navbar-h: 60px;
            }

            @media (max-width: 991px) {
                :root {
                    --navbar-h: 104px;
                }
            }

            .store-subnav {
                position: sticky;
                top: var(--navbar-h, 60px);
                z-index: 1020;
                margin-top: var(--navbar-h, 60px);
                background: rgba(255, 255, 255, 0.94);
                -webkit-backdrop-filter: blur(14px);
                backdrop-filter: blur(14px);
                border-bottom: 1px solid rgba(17, 24, 39, 0.08);
                box-shadow: 0 6px 20px rgba(17, 24, 39, 0.06);
            }

            .store-subnav-inner {
                max-width: 1280px;
                margin: 0 auto;
                padding: 10px 32px;
                display: flex;
                align-items: center;
                gap: 18px;
            }

            .store-subnav-brand {
                display: flex;
                align-items: center;
                gap: 0;
                min-width: 0;
                min-height: 38px;
                flex: 1;
            }

            .store-subnav-logo-wrap {
                display: flex;
                align-items: center;
                width: 0;
                opacity: 0;
                overflow: hidden;
                flex-shrink: 0;
                transition: width 0.25s ease, opacity 0.2s ease, margin-right 0.25s ease;
            }

            .store-subnav.show-logo .store-subnav-logo-wrap {
                width: 38px;
                opacity: 1;
                margin-right: 10px;
            }

            .store-subnav-logo,
            .store-subnav-logo-placeholder {
                width: 38px;
                height: 38px;
                border-radius: 50%;
                flex-shrink: 0;
                border: 2px solid #fff;
                box-shadow: 0 0 0 1px rgba(17, 24, 39, 0.08), 0 2px 6px rgba(17, 24, 39, 0.08);
            }

            .store-subnav-logo {
                object-fit: cover;
                background: #F2EADB;
            }

            .store-subnav-logo-placeholder {
                background: #ecfdf5;
                color: #A30A12;
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 1rem;
            }

            .store-subnav-text {
                min-width: 0;
            }

            .store-subnav-name {
                display: flex;
                align-items: center;
                gap: 6px;
                font-size: 0.92rem;
                font-weight: 700;
                color: #241A15;
                line-height: 1.2;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }

            .store-subnav-name i {
                color: #A30A12;
                font-size: 0.78rem;
                flex-shrink: 0;
            }

            .store-subnav-meta {
                display: flex;
                align-items: center;
                gap: 7px;
                margin-top: 2px;
                font-size: 0.72rem;
                color: #6A5A4C;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }

            .store-subnav-meta .dot {
                width: 3px;
                height: 3px;
                border-radius: 50%;
                background: #D8CDBC;
                flex-shrink: 0;
            }

            .store-subnav-actions {
                display: flex;
                align-items: center;
                gap: 8px;
                flex-shrink: 0;
            }

            .store-subnav-fav {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 8px;
                height: 40px;
                padding: 0 18px;
                border: 1px solid transparent;
                border-radius: 10px;
                background: #A30A12;
                color: #fff;
                font-size: 0.82rem;
                font-weight: 700;
                font-family: inherit;
                cursor: pointer;
                box-shadow: 0 4px 12px rgba(163, 10, 18, 0.22);
                transition: transform 0.15s ease, background 0.2s ease, box-shadow 0.2s ease, color 0.2s ease;
            }

            .store-subnav-fav:hover {
                background: #166a3f;
                transform: translateY(-1px);
                box-shadow: 0 6px 16px rgba(163, 10, 18, 0.28);
            }

            .store-subnav-fav:active {
                transform: translateY(0);
            }

            .store-subnav-fav.is-fav {
                background: #fff;
                color: #e11d48;
                border-color: #fecdd3;
                box-shadow: 0 2px 8px rgba(225, 29, 72, 0.08);
            }

            .store-subnav-fav.is-fav:hover {
                background: #fff1f2;
            }

            .store-subnav-fav.is-fav i {
                color: #e11d48;
            }

            .store-subnav-fav:disabled {
                opacity: 0.7;
                cursor: wait;
            }

            .store-subnav-fav i {
                font-size: 1rem;
            }

            .store-subnav-btn {
                display: inline-flex;
                align-items: center;
                gap: 7px;
                height: 40px;
                padding: 0 14px;
                border: 1px solid #E7DFD2;
                border-radius: 10px;
                background: #fff;
                color: #3B2E26;
                font-size: 0.8rem;
                font-weight: 600;
                font-family: inherit;
                cursor: pointer;
                transition: all 0.2s ease;
            }

            .store-subnav-btn:hover {
                border-color: #A30A12;
                color: #A30A12;
                background: #FAF6ED;
            }

            .store-subnav-divider {
                width: 1px;
                height: 24px;
                background: #E7DFD2;
                margin: 0 4px;
                flex-shrink: 0;
            }

            .store-subnav-delivery {
                display: inline-flex;
                align-items: center;
                gap: 8px;
            }

            .store-subnav-meta-item {
                display: inline-flex;
                align-items: center;
                gap: 6px;
                font-size: 0.76rem;
                font-weight: 500;
                color: #4b5563;
                white-space: nowrap;
            }

            .store-subnav-meta-item i {
                color: #A30A12;
                font-size: 0.9rem;
            }

            @media (max-width: 991px) {
                .store-subnav-inner {
                    padding: 10px 16px;
                    gap: 10px;
                    flex-wrap: wrap;
                }

                .store-subnav-brand {
                    flex: 1 1 100%;
                }

                .store-subnav-actions {
                    width: 100%;
                    flex-wrap: wrap;
                }

                .store-subnav-fav {
                    flex: 1;
                }

                .store-subnav-meta-item {
                    font-size: 0.72rem;
                }

                .store-subnav-delivery {
                    flex: 1 1 100%;
                    gap: 12px;
                }
            }

            @media (max-width: 640px) {
                .store-subnav-meta {
                    display: none;
                }

                .store-subnav-delivery {
                    display: none;
                }

                .store-subnav-actions {
                    gap: 6px;
                }

                .store-subnav-fav {
                    font-size: 0.78rem;
                    padding: 0 12px;
                    white-space: nowrap;
                }

                .store-subnav-btn {
                    padding: 0 12px;
                }

                .store-subnav-btn span {
                    display: none;
                }

                .store-subnav-divider {
                    display: none;
                }
            }

            .store-rep-badge {
                display: inline-flex;
                align-items: center;
                gap: 0.45rem;
                background: rgba(255, 255, 255, 0.95);
                color: #241A15;
                border-radius: 50px;
                padding: 0.35rem 0.9rem;
                font-size: 0.82rem;
                font-weight: 600;
                white-space: nowrap;
            }

            .store-rep-badge .rep-dot {
                width: 9px;
                height: 9px;
                border-radius: 50%;
                background: var(--rep-color, #9e9e9e);
                flex-shrink: 0;
            }

            /* El nivel se muestra en el punto y las barras: el color puro (amarillo, verde
               claro) no contrasta como texto sobre el badge blanco. */
            .store-rep-badge .rep-pct {
                font-weight: 800;
            }

            .store-rep-badge .rep-count {
                color: #6A5A4C;
                font-weight: 500;
            }

            .store-rep-bars {
                display: inline-flex;
                gap: 2px;
                margin-left: 2px;
            }

            .store-rep-bars span {
                width: 8px;
                height: 4px;
                border-radius: 2px;
                background: rgba(31, 41, 51, 0.15);
            }

            .store-rep-bars span.on {
                background: var(--rep-color, #9e9e9e);
            }

            .rep-reviews-wrap {
                margin-top: 1.1rem;
            }

            .rep-reviews {
                background: #fff;
                border: 1px solid #EDE5D8;
                border-radius: 20px;
                padding: 22px 24px;
            }

            .rep-reviews-head {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 12px;
                margin-bottom: 16px;
                flex-wrap: wrap;
            }

            .rep-reviews-head h2 {
                font-size: 1.15rem;
                font-weight: 800;
                margin: 0;
                color: #241A15;
                display: flex;
                align-items: center;
                gap: 8px;
            }

            .rep-reviews-head .rep-summary {
                font-size: 0.82rem;
                color: #6A5A4C;
                font-weight: 600;
            }

            .rep-reviews-grid {
                display: grid;
                grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
                gap: 14px;
            }

            .rep-review {
                border: 1px solid #F2EADB;
                border-radius: 14px;
                padding: 14px 16px;
                background: #fbfcfc;
            }

            .rep-review-head {
                display: flex;
                align-items: center;
                gap: 8px;
                margin-bottom: 8px;
                font-weight: 700;
                font-size: 0.85rem;
                color: #241A15;
            }

            .rep-review-head i.up {
                color: #00a650;
            }

            .rep-review-head i.down {
                color: #f23d4f;
            }

            .rep-review p {
                margin: 0 0 8px;
                font-size: 0.88rem;
                color: #3B2E26;
                line-height: 1.45;
                overflow-wrap: anywhere;
            }

            .rep-review-meta {
                font-size: 0.75rem;
                color: #8A7A6B;
            }

            /* Decorative slogan on the right */
            .store-slogan-right {
                position: absolute;
                right: 2.5rem;
                bottom: 1.5rem;
                z-index: 2;
                font-family: 'Georgia', 'Times New Roman', serif;
                font-style: italic;
                font-size: 1.55rem;
                font-weight: 700;
                color: rgba(255, 255, 255, 0.88);
                text-align: right;
                line-height: 1.2;
                pointer-events: none;
                filter: drop-shadow(2px 5px 9px black);
            }

            /* ===== CATEGORY NAVIGATION ===== */
            .category-nav-wrapper {
                position: sticky;
                top: 60px;
                z-index: 99;
                background: rgba(248, 249, 250, 0.97);
                backdrop-filter: blur(10px);
                border-bottom: 1px solid #EDE5D8;
                padding: 0.6rem 1rem;
                margin-bottom: 2rem;
            }

            .category-nav-inner {
                display: flex;
                align-items: center;
                gap: 1rem;
                max-width: 1200px;
                margin: 0 auto;
            }

            .category-select-zone {
                flex: 1 1 auto;
                min-width: 0;
            }

            .category-select-zone .select2-container {
                width: 100% !important;
            }

            .category-select-zone .select2-container--default .select2-selection--single {
                height: 34px;
                border: 1.5px solid #EDE5D8;
                border-radius: 99px;
                background: #fff;
                box-shadow: 0 2px 8px rgba(0, 0, 0, 0.03);
            }

            .category-select-zone .select2-container--default .select2-selection--single .select2-selection__rendered {
                line-height: 31px;
                padding-left: 0.9rem;
                color: #3B2E26;
                font-size: 0.9rem;
                font-weight: 600;
            }

            .category-select-zone .select2-container--default .select2-selection--single .select2-selection__arrow {
                height: 32px;
            }

            .category-sort-zone {
                flex: 0 0 auto;
                display: flex;
                align-items: center;
                gap: 0.5rem;
                justify-content: flex-end;
            }

            @media (max-width: 576px) {
                .store-cover {
                    height: 220px;
                }

                .store-cover-content {
                    padding: 0 1rem;
                    gap: 0.85rem;
                }

                .store-logo-img,
                .store-logo-placeholder {
                    width: 76px;
                    height: 76px;
                }

                .store-title {
                    font-size: 1.15rem;
                }

                .store-slogan-right {

                    display: none;
                }

                .store-tagline {
                    font-size: 0.8rem;
                    margin-bottom: 0.6rem;
                }

                .category-nav-inner {
                    flex-wrap: wrap;
                }

                .category-select-zone {
                    flex: 1 1 100%;
                }

                .category-sort-zone {
                    flex: 1 1 100%;
                    justify-content: space-between;
                }
            }

            .logo-apoyando {
                width: 180px;
                height: auto;
            }

            .logo-apoyando svg {
                display: block;
                width: 100%;
                height: auto;
            }

            .logo-texto {
                fill: #ffffff;
            }

            .logo-linea {
                fill: #00a83b;
            }

            /* Móvil pequeño: el segundo topbar desaparece y todo queda en el
               topbar superior (favorito y ubicación). */
            .header-actions .btn-icon.btn-favorito-nav {
                display: none;
            }

            @media (max-width: 480px) {
                .store-subnav {
                    display: none;
                }

                /* El subnav era quien separaba la portada del navbar fijo. */
                .store-profile-header {
                    margin-top: var(--navbar-h, 133px);
                }

                .category-sort-zone {
                    display: none;
                }

                .category-nav-wrapper {
                    margin-bottom: 0;
                }

                .products-container {
                    padding-top: 0 !important;
                }

                /* Con sesión hay 8 iconos en el topbar: se compactan para que
                   no se salgan de la pantalla. */
                body[data-user-logged-in="true"] .header-actions {
                    gap: 0.375rem !important;
                }

                body[data-user-logged-in="true"] .header-actions .btn-icon {
                    width: 36px;
                    height: 36px;
                }

                .header-actions .btn-icon.btn-favorito-nav {
                    display: flex;
                }
            }

            @media (max-width: 360px) {
                body[data-user-logged-in="true"] .header-actions {
                    gap: 0.25rem !important;
                }

                body[data-user-logged-in="true"] .header-actions .btn-icon {
                    width: 32px;
                    height: 32px;
                }
            }
        </style>
        <?php
        $portada = !empty($negocio_data['portada_url']) ? $base_url . htmlspecialchars($negocio_data['portada_url']) : 'assets/img/bg-hero-0.png';
        $deliveryInfo = "Tienda Virtual";
        $tipo_delivery = "No especificado";
        if (!empty($negocio_data['config_delivery'])) {
            $dc = json_decode($negocio_data['config_delivery'], true);
            $tipo_delivery = ($dc['tipo'] ?? '') === 'gratis' ? 'Delivery Gratis' : 'Delivery Pagado ($' . number_format($dc['costo'] ?? 0, 2) . ')';
            $zona = ucfirst($dc['zonas'] ?? 'municipio');
            $deliveryInfo = "Zonas: $zona";
        }
        ?>
                <section class="jta-hero">
            <div class="jta-hero-inner">
                <div class="jta-hero-copy">
                    <p class="jta-hero-eyebrow"><span aria-hidden="true"></span>JTA · JINAJTJATI<span aria-hidden="true"></span></p>
                    <h1 class="jta-hero-title">Moda y artesanías<br><span>con identidad</span></h1>
                    <p class="jta-hero-sub">Diseños únicos, tradición que viste.</p>
                    <div class="jta-hero-actions">
                        <?php if ($repNivel && $repNivel['visible']): ?>
                            <span class="jta-hero-rep"><i class="bi bi-patch-check-fill" aria-hidden="true"></i> <?= round((float)$negocio_data['reputacion_pct']) ?>% recomendado</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </section>

        <?php if ($zona_tienda === 'otro_estado'): ?>
            <div class="container-fluid px-3 px-md-5 mt-3" style="position:relative;z-index:2;background:var(--jta-cream);">
                <div class="alert alert-danger d-flex align-items-start gap-2 mb-0" role="alert">
                    <i class="bi bi-x-octagon-fill fs-5"></i>
                    <div>
                        <strong>Esta tienda no está en tu región.</strong>
                        Está en <?= htmlspecialchars($geo_tienda_estado . ', ' . $geo_tienda_municipio) ?>
                        y tu ubicación es <?= htmlspecialchars($geo_cerca_estado . ', ' . $geo_cerca_municipio) ?>.
                        No puedes comprarle desde aquí.
                    </div>
                </div>
            </div>
            <style>
                /* Tienda de otro estado: sin compra posible, se ocultan las acciones del carrito. */
                .zona-bloqueada .card-actions,
                .zona-bloqueada .modal-actions-container {
                    display: none !important;
                }
            </style>
        <?php elseif ($zona_tienda === 'otro_municipio'): ?>
            <div class="container-fluid px-3 px-md-5 mt-3">
                <div class="alert alert-warning d-flex align-items-start gap-2 mb-0" role="alert">
                    <i class="bi bi-exclamation-triangle-fill fs-5"></i>
                    <div>
                        <strong>Esta tienda está en otro municipio.</strong>
                        Está en <?= htmlspecialchars($geo_tienda_municipio . ', ' . $geo_tienda_estado) ?>
                        y tu ubicación es <?= htmlspecialchars($geo_cerca_municipio . ', ' . $geo_cerca_estado) ?>.
                        Puedes comprar con normalidad; el envío puede tardar más o tener un costo adicional.
                    </div>
                </div>
            </div>
        <?php endif; ?>


        <?php if ($es_tienda_individual && count($repReviews) > 0): ?>
            <section class="container-fluid px-3 px-md-5 rep-reviews-wrap" id="opiniones-tienda">
                <div class="rep-reviews">
                    <div class="rep-reviews-head">
                        <h2><i class="bi bi-chat-quote"></i> Opiniones de compradores</h2>
                        <?php if ($repNivel && $repNivel['visible']): ?>
                            <span class="rep-summary"><?= round((float)$negocio_data['reputacion_pct']) ?>% recomendado · <?= (int)$negocio_data['reputacion_total'] ?> calificaciones</span>
                        <?php endif; ?>
                    </div>
                    <div class="rep-reviews-grid">
                        <?php foreach ($repReviews as $rv): ?>
                            <article class="rep-review">
                                <div class="rep-review-head">
                                    <i class="bi <?= (int)$rv['recomienda'] === 1 ? 'bi-hand-thumbs-up-fill up' : 'bi-hand-thumbs-down-fill down' ?>"></i>
                                    <span><?= htmlspecialchars(reputacion_nombre_publico($rv['nombre'])) ?></span>
                                </div>
                                <p><?= nl2br(htmlspecialchars($rv['comentario'])) ?></p>
                                <div class="rep-review-meta"><?= date('d/m/Y', strtotime($rv['created_at'])) ?></div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <!-- Barra de categorías -->
        <div class="jta-catbar" id="jtaCatbar" aria-label="Categorías de la tienda">
            <div class="jta-catbar-inner" id="jtaCatbarLinks">
                <a class="jta-catbar-link is-active" href="#productos" data-cat="">Tienda</a>
            </div>
        </div>

    <!-- Registration CTA -->
    <?php if (false && !isLoggedIn()): ?>
        <section class="py-2 border-bottom position-relative" style="background: linear-gradient(180deg, #f8fff9 0%, #ffffff 100%); z-index: 10;">
            <div class="container text-center">
                <h3 class="fw-bold mb-3" style="color: #A30A12;">¡Empieza con el pie derecho!</h2>
                    <p class="lead mb-4 text-muted mx-auto" style="max-width: 700px;">
                        Regístrate ahora y comienza tu camino hacia el ahorro inteligente.
                        <br>
                        <span>¡Solo con registrarte ya recibirás un <strong style="color: #A30A12; font-size: 1.1em; font-weight: 800;">BONO DE $5</strong> para tus compras!</span>
                    </p>
                    <a href="registro.php" class="btn btn-lg rounded-pill px-5 mb-3 shadow text-white" style="background-color: #A30A12; border: none;">
                        Crear mi cuenta gratis <i class="bi bi-arrow-right ms-2"></i>
                    </a>
            </div>
        </section>
    <?php endif; ?>

    <!-- Product Grid Section -->
    <div class="jta-products-bg">
    <div class="container-fluid products-container px-3 px-md-5 pt-2" id="products-container">
        <?php if (!$es_tienda_individual && $grupos_home): ?>
            <section class="home-cats" id="categorias">
                <div class="home-cats-panel">
                    <div class="home-cats-head">
                        <div>
                            <h2>Categorías</h2>
                            <p>Explora por secciones y encuentra lo que buscas.</p>
                        </div>
                        <?php if (count($grupos_home) > 12): ?>
                            <button type="button" class="home-cats-toggle" id="home-cats-toggle" aria-expanded="<?= $grupo_activo ? 'true' : 'false' ?>">
                                <span id="home-cats-toggle-label"><?= $grupo_activo ? 'Mostrar menos' : 'Mostrar todas las categorías' ?></span>
                                <i class="bi <?= $grupo_activo ? 'bi-chevron-up' : 'bi-chevron-down' ?>" id="home-cats-toggle-icon"></i>
                            </button>
                        <?php endif; ?>
                    </div>
                    <div class="home-cats-grid<?= $grupo_activo ? ' expanded' : '' ?>" id="home-cats-grid">
                        <?php foreach ($grupos_home as $i => $grupoHome):
                            $grupoActivo = $grupo_activo && $grupo_activo['grupo'] === $grupoHome['grupo'];
                            $totalGrupo = (int)$grupoHome['total_productos'];
                            $esMayorCard = !empty($grupoHome['es_mayor']);
                            $hrefGrupo = $esMayorCard
                                ? $script_dir . '/?mayor=1#productos'
                                : $script_dir . '/?grupo=' . urlencode($grupoHome['grupo']) . '#productos';
                            $fotoGrupo = trim((string)($grupoHome['foto_url'] ?? ''));
                            $prodGrupo = (int)($grupoHome['producto_id'] ?? 0);
                            $imgGrupo = '';
                            if ($fotoGrupo !== '' && is_file(__DIR__ . '/iseller_store/' . ltrim($fotoGrupo, '/'))) {
                                $imgGrupo = $base_url . ltrim($fotoGrupo, '/');
                            } elseif ($prodGrupo > 0) {
                                if (is_file(__DIR__ . "/iseller_store/assets/img/stock/optimized/{$prodGrupo}.webp")) {
                                    $imgGrupo = $base_url . "assets/img/stock/optimized/{$prodGrupo}.webp";
                                } elseif (is_file(__DIR__ . "/iseller_store/assets/img/stock/{$prodGrupo}.png")) {
                                    $imgGrupo = $base_url . "assets/img/stock/{$prodGrupo}.png";
                                }
                            }
                        ?>
                            <a href="<?= htmlspecialchars($hrefGrupo) ?>"
                                class="home-cat-card<?= $i >= 12 ? ' home-cat-extra' : '' ?><?= $grupoActivo ? ' active' : '' ?>"
                                <?= $grupoActivo ? 'aria-current="page"' : '' ?>>
                                <span class="home-cat-icon">
                                    <?php if ($imgGrupo !== ''): ?>
                                        <img src="<?= htmlspecialchars($imgGrupo) ?>" alt="" loading="lazy" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                                    <?php endif; ?>
                                    <i class="bi <?= home_categoria_icono($grupoHome['grupo']) ?>" <?= $imgGrupo !== '' ? ' style="display:none;"' : '' ?>></i>
                                </span>
                                <span class="home-cat-info">
                                    <span class="home-cat-name"><?= htmlspecialchars($grupoHome['grupo']) ?></span>
                                    <span class="home-cat-count"><?= number_format($totalGrupo, 0, ',', '.') ?> producto<?= $totalGrupo === 1 ? '' : 's' ?></span>
                                </span>
                                <i class="bi bi-chevron-right home-cat-arrow"></i>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
            <script>
                (function() {
                    const btn = document.getElementById('home-cats-toggle');
                    const grid = document.getElementById('home-cats-grid');
                    if (!btn || !grid) return;
                    btn.addEventListener('click', function() {
                        const expanded = grid.classList.toggle('expanded');
                        document.getElementById('home-cats-toggle-label').textContent = expanded ? 'Mostrar menos' : 'Mostrar todas las categorías';
                        const icon = document.getElementById('home-cats-toggle-icon');
                        icon.classList.toggle('bi-chevron-down', !expanded);
                        icon.classList.toggle('bi-chevron-up', expanded);
                        btn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
                    });
                })();
            </script>
        <?php endif; ?>

        <?php if ($es_tienda_individual): ?>
            <style>
                .destacados-ribbon-wrap {
                    margin: 0 0 26px;
                }

                .destacados-ribbon {
                    display: flex;
                    gap: 14px;
                    overflow-x: auto;
                    padding: 4px 2px 14px;
                    scroll-snap-type: x proximity;
                    -webkit-overflow-scrolling: touch;
                }

                .destacados-ribbon::-webkit-scrollbar {
                    height: 8px;
                }

                .destacados-ribbon::-webkit-scrollbar-thumb {
                    background: #d6dde6;
                    border-radius: 8px;
                }

                .destacado-card {
                    flex: 0 0 170px;
                    scroll-snap-align: start;
                    cursor: pointer;
                }

                .destacado-card .product-body {
                    padding: 0.85rem;
                }

                .destacado-card .product-title {
                    font-size: 0.85rem;
                    line-height: 1.35;
                    white-space: normal;
                    display: -webkit-box;
                    -webkit-line-clamp: 2;
                    -webkit-box-orient: vertical;
                    min-height: 2.7em;
                }

                .destacado-card .price-container {
                    margin-left: 0.85rem;
                    margin-right: 0.85rem;
                }

                .destacado-card .price-main {
                    font-size: 1.1rem;
                }

                @media (max-width: 575.98px) {

                    /* El card móvil global es horizontal; en el cintillo se mantiene
                   vertical y con ancho fijo para que el nombre quepa en 2 líneas. */
                    .destacado-card {
                        flex: 0 0 170px;
                    }

                    .destacado-card .product-card {
                        flex-direction: column !important;
                        flex-wrap: nowrap !important;
                        padding: 0 !important;
                    }

                    .destacado-card .product-img-wrapper {
                        width: 100% !important;
                        height: auto !important;
                        padding-top: 100% !important;
                        border-radius: 0 !important;
                    }

                    .destacado-card .product-body {
                        width: 100% !important;
                        padding: 0.85rem !important;
                    }

                    .destacado-card .product-title {
                        font-size: 0.9rem !important;
                    }

                    .destacado-card .price-container {
                        margin: 0 0.85rem 1rem !important;
                    }

                    .destacado-card .price-main {
                        margin-top: 0 !important;
                        font-size: 1.1rem !important;
                    }
                }
            </style>

            <section class="destacados-ribbon-wrap" id="destacados-section" style="display:none;">
                <div class="tiendas-section-header">
                    <div>
                        <h2>Recomendados</h2>
                        <p>Una selección de <?= htmlspecialchars($negocio_data['nombre_visible'] ?: $negocio_data['nombre']) ?>.</p>
                    </div>
                </div>
                <div class="destacados-ribbon" id="destacados-ribbon"></div>
            </section>
        <?php endif; ?>

        <!-- Grid Header: Sorting -->
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
            <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
            </div>
        </div>

        <div class="jta-section-head" id="productos">
            <span class="jta-section-rule" aria-hidden="true"></span>
            <h2>Productos <span>Destacados</span></h2>
            <span class="jta-section-rule" aria-hidden="true"></span>
        </div>


        <div id="products-grid">
            <!-- Products will be loaded here by JavaScript -->
            <!-- Skeleton placeholders will be shown here initially -->
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    const grid = document.getElementById('products-grid');
                    if (grid && grid.children.length <= 1) { // Only if empty or has sentinel logic
                        let skeletons = '';
                        for (let i = 0; i < 24; i++) {
                            skeletons += `
                                 <div>
                                     <div class="skeleton-card">
                                         <div class="skeleton-img shimmer"></div>
                                         <div class="skeleton-body">
                                             <div class="skeleton-text shimmer" style="width: 80%;"></div>
                                             <div class="skeleton-price shimmer"></div>
                                         </div>
                                     </div>
                                 </div>
                             `;
                        }
                        grid.innerHTML = skeletons;
                    }
                });
            </script>
        </div>
    </div>
    </div>

    <!-- Beneficios: eliminado (puntos/niveles desactivados) -->

    <!-- Modal Ubicación -->
    <style>
        .map-marker-logo {
            border-radius: 50%;
            border: 3px solid var(--jta-gold);
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.3);
            object-fit: cover;
        }
    </style>
    <div class="modal fade" id="modalUbicacion" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header" style="background: var(--jta-cream); border-bottom: 1px solid var(--jta-line);">
                    <h5 class="modal-title fw-bold" style="color: var(--jta-ink);"><i class="bi bi-geo-alt-fill me-2" style="color: var(--jta-red);"></i> <?= htmlspecialchars(($negocio_data['nombre_visible'] ?? '') ?: ($negocio_data['nombre'] ?? ''), ENT_QUOTES) ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-0">
                    <div class="p-4 bg-light shadow-sm">
                        <div class="row align-items-center">
                            <div class="col-lg-7">
                                <h6 class="fw-bold mb-1">Visítanos directamente</h6>
                                <?php if (!empty($store_config['direccion'])): ?>
                                    <p class="text-muted small mb-3">
                                        <i class="bi bi-pin-map text-success me-1"></i><?= nl2br(htmlspecialchars($store_config['direccion'], ENT_QUOTES, 'UTF-8')) ?>
                                    </p>
                                <?php endif; ?>
                                <?php if (!empty($store_config['horario'])): ?>
                                    <div class="d-flex align-items-start gap-3 mb-2">
                                        <i class="bi bi-clock text-success fs-5"></i>
                                        <div>
                                            <p class="mb-0 fw-semibold">Horario de Atención (Tienda Física)</p>
                                            <p class="text-muted small mb-0"><?= $store_config['horario'] ?></p>
                                        </div>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($store_config['horario_delivery'])): ?>
                                    <div class="d-flex align-items-start gap-3">
                                        <i class="bi bi-truck text-success fs-5"></i>
                                        <div>
                                            <p class="mb-0 fw-semibold">Horario de Atención (Delivery)</p>
                                            <p class="text-muted small mb-0"><?= htmlspecialchars($store_config['horario_delivery'], ENT_QUOTES, 'UTF-8') ?></p>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="col-lg-5 d-none d-lg-block text-center">
                                <i class="bi bi-shop text-success" style="font-size: 5rem; opacity: 0.2;"></i>
                            </div>
                        </div>
                    </div>
                    <div id="map-tienda" style="height: 400px; width: 100%;"></div>
                </div>
                <div class="modal-footer" style="background: var(--jta-cream); border-top: 1px solid var(--jta-line);">
                    <button type="button" class="btn btn-secondary px-4" data-bs-dismiss="modal">Cerrar</button>
                    <?php if (!empty($negocio_data['lat']) && !empty($negocio_data['lng'])): ?>
                        <a href="https://www.google.com/maps?q=<?= $negocio_data['lat'] ?>,<?= $negocio_data['lng'] ?>" target="_blank" class="btn btn-primary px-4 rounded-pill">
                            <i class="bi bi-map me-2"></i> Abrir en Google Maps
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Cuenta -->
    <div class="modal fade" id="modalCuenta" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold"><i class="bi bi-person-fill me-2"></i> Mi Cuenta</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-0">
                    <div class="p-3 border-bottom bg-light">
                        <h6 class="mb-0 fw-bold"><?php echo htmlspecialchars(getUserName() ?? ''); ?></h6>
                    </div>
                    <div class="list-group list-group-flush">
                        <a href="perfil.php" class="list-group-item list-group-item-action py-3">
                            <i class="bi bi-person-circle me-3 text-primary"></i> Mi Perfil
                        </a>
                        <a href="checkout.php" class="list-group-item list-group-item-action py-3">
                            <i class="bi bi-cart-check me-3 text-primary"></i> Mi Ordenes / Checkout
                        </a>
                        <a href="logout.php" class="list-group-item list-group-item-action py-3 text-danger">
                            <i class="bi bi-box-arrow-right me-3"></i> Cerrar Sesión
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Carrito -->
    <div class="modal fade" id="modalCarrito" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <span class="cart-icon-badge"><i class="bi bi-bag-fill"></i></span>
                        <span>Mi Carrito</span>
                        <span class="cart-modal-count" id="cart-modal-count">0 productos</span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div id="cart-items">
                        <div class="cart-empty-state" id="cart-empty-default">
                            <div class="empty-icon">
                                <i class="bi bi-bag"></i>
                            </div>
                            <h6>Tu carrito está vacío</h6>
                            <p>Agrega productos para comenzar</p>
                            <button type="button" class="cart-empty-cta" data-bs-dismiss="modal"
                                onclick="document.getElementById('productos')?.scrollIntoView({behavior:'smooth'})">
                                <i class="bi bi-arrow-down" aria-hidden="true"></i> Explorar productos
                            </button>
                        </div>
                    </div>
                    <div id="cart-footer" style="display: none;">
                        <div class="cart-total-section">
                            <span class="cart-total-label">Total</span>
                            <div class="cart-total-amount">
                                <div class="total-dolar"><span id="cart-total-dolar">$0.00</span></div>
                                <div class="total-bs"><span id="cart-total-bs">Bs 0.00</span></div>
                            </div>
                        </div>
                        <div class="cart-footer-actions">
                            <a href="checkout.php" class="btn btn-checkout w-100">
                                <i class="bi bi-bag-check" aria-hidden="true"></i> Finalizar compra
                            </a>
                            <div class="cart-quick-actions">
                                <button class="btn btn-save-cart-hero" onclick="saveCartPrompt()">
                                    <i class="bi bi-bookmark-plus" aria-hidden="true"></i> Guardar
                                </button>
                                <button class="btn btn-load-cart-hero" onclick="loadSavedCarts()">
                                    <i class="bi bi-clock-history" aria-hidden="true"></i> Cargar
                                </button>
                            </div>
                            <div class="cart-actions-row">
                                <button class="btn btn-clear-cart w-100" onclick="vaciarCarritoJs()">
                                    <i class="bi bi-trash3" aria-hidden="true"></i> Vaciar carrito
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Guardar Carrito -->
    <div class="modal fade" id="modalGuardarCarrito" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content shadow-lg border-0">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title fw-bold text-white"><i class="bi bi-bookmark-plus-fill me-2"></i> Guardar Carrito</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <p class="text-muted small mb-4">Guarda este carrito para hacer mercado en segundos la próxima vez.</p>
                    <div class="form-floating mb-3">
                        <input type="text" class="form-control rounded-3" id="saved_cart_name" placeholder="Ej: Compras del mes">
                        <label for="saved_cart_name">Nombre del carrito</label>
                    </div>
                    <button type="button" class="btn btn-success w-100 py-3 fw-bold rounded-3 shadow-sm" onclick="confirmSaveCart()">
                        <i class="bi bi-lightning-charge-fill me-2"></i> Guardar Mercado
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Listar Carritos -->
    <div class="modal fade" id="modalListarCarts" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content shadow-lg border-0">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title fw-bold text-white"><i class="bi bi-folder-check me-2"></i> Mis Mercados Guardados</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-0">
                    <div id="saved-carts-list" class="list-group list-group-flush overflow-auto" style="max-height: 450px;">
                        <!-- List via JS -->
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-link text-muted text-decoration-none w-100" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Product Detail Modal -->
    <div class="modal fade" id="modalProductoDetalle" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered product-modal-dialog">
            <div class="modal-content product-modal-content">
                <button type="button" class="btn-close product-modal-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                <div class="row g-0">
                    <!-- Image Side (Protruding) -->
                    <div class="col-md-5">
                        <div class="product-modal-img-container">
                            <span id="modal-product-mayor" class="product-mayor-badge" style="display:none;"></span>
                            <img src="" id="modal-product-img" class="product-modal-img" alt="Product">
                            <div id="modal-no-img" class="modal-no-img" style="display:none;">
                                <i class="bi bi-box-seam"></i>
                            </div>
                        </div>
                    </div>
                    <!-- Details Side -->
                    <div class="col-md-7">
                        <div class="product-modal-body">
                            <div id="modal-product-category" class="modal-product-eyebrow" style="display: none;">
                                <span id="modal-category-text"></span>
                            </div>

                            <h2 class="modal-product-title" id="modal-product-name">Product Name</h2>

                            <div class="modal-product-meta">
                                <span class="modal-product-code">COD: <span id="modal-product-code">12345</span></span>
                                <div id="modal-tienda-wrapper" class="modal-tienda-wrapper" style="display: none;">
                                    <a id="modal-tienda-link" href="#" class="badge-tienda-origen">
                                        <i class="bi bi-shop"></i> <span id="modal-tienda-nombre"></span>
                                    </a>
                                </div>
                            </div>

                            <div class="pricing-section">
                                <div class="modal-product-price-main">
                                    <span class="modal-product-currency">$</span><span id="modal-product-price-d">0.00</span>
                                </div>
                                <div class="modal-product-price-secondary">
                                    <span class="modal-product-price-label">Bs</span> <span id="modal-product-price-bs">0.00</span>
                                </div>
                            </div>

                            <div id="modal-product-attrs" class="modal-product-attrs" style="display: none;">
                                <p id="modal-product-description" class="modal-product-description" style="display: none;"></p>
                                <div id="modal-product-specs" class="modal-product-specs"></div>
                                <div id="modal-product-variaciones" class="modal-product-variaciones" style="display: none;">
                                    <div id="modal-variaciones-tallas" class="modal-variaciones-grupo" style="display: none;">
                                        <div class="modal-variaciones-label">Talla</div>
                                        <div id="modal-tallas-chips" class="modal-variaciones-chips"></div>
                                    </div>
                                    <div id="modal-variaciones-colores" class="modal-variaciones-grupo" style="display: none;">
                                        <div class="modal-variaciones-label">Color</div>
                                        <div id="modal-colores-chips" class="modal-variaciones-chips"></div>
                                    </div>
                                </div>
                            </div>

                            <div id="modal-combo-box" class="modal-combo-box" style="display: none;">
                                <h6><i class="bi bi-box-seam" aria-hidden="true"></i> Este combo incluye</h6>
                                <ul id="modal-combo-items"></ul>
                            </div>

                            <div class="modal-actions-container">
                                <div class="modal-qty-wrapper">
                                    <button class="btn-qty" onclick="changeModalQty(-1)" aria-label="Quitar una unidad"><i class="bi bi-dash"></i></button>
                                    <input type="number" class="qty-input" id="modal-product-qty" value="1" min="1" readonly aria-label="Cantidad">
                                    <button class="btn-qty" onclick="changeModalQty(1)" aria-label="Agregar una unidad"><i class="bi bi-plus"></i></button>
                                </div>

                                <button class="btn modal-btn-add" id="modal-btn-add"
                                    data-add-id="" data-codigo="" data-P_D="" data-P_P="" data-P_B="">
                                    <i class="bi bi-bag-plus" aria-hidden="true"></i> Agregar al carrito
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php if ($es_tienda_individual): ?>
        <!-- Chat Button -->
        <button class="chat-floating-button" id="chat-fab" title="Iniciar chat" style="background: #A30A12; box-shadow: 0 4px 16px rgba(163,10,18,0.4);">
            <i class="bi bi-chat-dots"></i>
        </button>

        <!-- Chat Start Modal -->
        <div class="modal fade" id="modalChat" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered chat-modal-dialog">
                <div class="modal-content chat-modal-content">
                    <div class="modal-header chat-modal-header">
                        <h5 class="modal-title chat-modal-title">
                            <span class="chat-modal-icon"><i class="bi bi-chat-dots"></i></span>
                            Iniciar chat
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body chat-modal-body">
                        <?php if (!isLoggedIn()): ?>
                            <p class="chat-modal-intro">Inicia sesión para escribirle a la tienda y seguir la conversación en tus chats.</p>
                            <a href="login.php" class="btn chat-modal-submit w-100">
                                <i class="bi bi-box-arrow-in-right"></i> Iniciar sesión
                            </a>
                        <?php else: ?>
                            <div class="mb-3">
                                <label for="chat-categoria" class="form-label chat-modal-label">Categoría</label>
                                <select class="form-select chat-modal-input" id="chat-categoria" required>
                                    <option value="">Selecciona una categoría</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label for="chat-asunto" class="form-label chat-modal-label">Asunto</label>
                                <input type="text" class="form-control chat-modal-input" id="chat-asunto" placeholder="¿En qué podemos ayudarte?" maxlength="200" required>
                            </div>
                            <div class="mb-3">
                                <label for="chat-mensaje" class="form-label chat-modal-label">Mensaje</label>
                                <textarea class="form-control chat-modal-input" id="chat-mensaje" rows="4" placeholder="Describe tu consulta..." maxlength="5000" required></textarea>
                            </div>
                            <div id="chat-error" class="alert alert-danger d-none chat-modal-error" role="alert"></div>
                            <button class="btn chat-modal-submit w-100" id="chat-enviar">
                                <i class="bi bi-send"></i> Enviar mensaje
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <style>
        /* ============================================================
           Iniciar chat: misma superficie y jerarquía que el resto
           ============================================================ */

        .chat-modal-dialog {
            max-width: 470px;
        }

        .chat-modal-content {
            border: 1px solid var(--jta-line);
            border-radius: 20px;
            background: #FFFFFF;
            box-shadow: 0 24px 60px -32px rgba(36, 26, 21, .42);
            overflow: hidden;
        }

        .chat-modal-header {
            align-items: center;
            padding: 20px 22px;
            border-bottom: 1px solid var(--jta-line);
            background: #FFFFFF;
        }

        .chat-modal-title {
            display: flex;
            align-items: center;
            gap: 10px;
            font-family: var(--font-display);
            font-size: 1.15rem;
            font-weight: 700;
            letter-spacing: -.02em;
            color: var(--jta-ink);
        }

        .chat-modal-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 34px;
            border: 1px solid var(--jta-line);
            border-radius: 10px;
            background: var(--jta-cream);
            color: var(--jta-red);
            font-size: 1rem;
        }

        .chat-modal-content .btn-close {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 32px;
            height: 32px;
            padding: 0;
            border: 1px solid var(--jta-line);
            border-radius: 50%;
            background-color: #FFFFFF;
            background-image: none;
            box-shadow: none;
            opacity: 1;
            filter: none;
            transition: background-color .18s ease, border-color .18s ease;
        }

        .chat-modal-content .btn-close::before {
            content: '\2715';
            display: block;
            font-size: .8rem;
            font-weight: 600;
            line-height: 1;
            color: var(--jta-ink-soft);
        }

        .chat-modal-content .btn-close:hover {
            background-color: var(--jta-cream);
            border-color: var(--jta-gold);
        }

        .chat-modal-content .btn-close:hover::before {
            color: var(--jta-red);
        }

        .chat-modal-body {
            padding: 22px 22px 24px;
        }

        .chat-modal-intro {
            margin: 0 0 16px;
            font-size: .84rem;
            line-height: 1.6;
            color: var(--jta-ink-soft);
        }

        .chat-modal-label {
            margin-bottom: 6px;
            font-size: .68rem;
            font-weight: 700;
            letter-spacing: .1em;
            text-transform: uppercase;
            color: #A29384;
        }

        .chat-modal-input {
            border: 1px solid var(--jta-line);
            border-radius: 10px;
            background: #FFFFFF;
            color: var(--jta-ink);
            font-size: .88rem;
        }

        .chat-modal-input:focus {
            border-color: var(--jta-gold);
            box-shadow: 0 0 0 3px rgba(199, 152, 56, .16);
        }

        textarea.chat-modal-input {
            min-height: 118px;
            resize: vertical;
        }

        .chat-modal-error {
            border-radius: 10px;
            font-size: .8rem;
        }

        .chat-modal-submit {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            height: 48px;
            padding: 0 20px;
            border: 0;
            border-radius: 10px;
            background: var(--jta-red);
            color: #FFFFFF;
            font-family: var(--font-body);
            font-size: .88rem;
            font-weight: 600;
            box-shadow: none;
            transition: background-color .18s ease, transform .12s ease;
        }

        .chat-modal-submit:hover {
            background: var(--jta-red-deep);
            color: #FFFFFF;
        }

        .chat-modal-submit:active {
            transform: scale(.99);
        }

        .chat-modal-submit:disabled {
            background: var(--disabled-color);
            color: #FFFFFF;
        }

        @media (max-width: 575.98px) {
            .chat-modal-dialog {
                margin: .5rem;
                max-width: calc(100% - 1rem);
            }

            .chat-modal-content {
                border-radius: 16px;
            }

            .chat-modal-header {
                padding: 16px 18px;
            }

            .chat-modal-body {
                padding: 18px 18px 20px;
            }
        }
    </style>

    <!-- jQuery -->
    <style>
        .modal-product-attrs {
            margin: 0 0 1rem;
        }

        .modal-product-description {
            margin: 0 0 .8rem;
            font-size: .87rem;
            line-height: 1.55;
            color: #515151;
            white-space: pre-line;
        }

        .modal-product-specs {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 6px 18px;
            margin-bottom: .8rem;
            font-size: .82rem;
        }

        .modal-attr-row {
            display: flex;
            gap: 6px;
            min-width: 0;
            line-height: 1.4;
        }

        .modal-attr-key {
            flex-shrink: 0;
            color: #8A7A6B;
        }

        .modal-attr-value {
            min-width: 0;
            color: #241A15;
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        .modal-variaciones-grupo {
            margin-bottom: .6rem;
        }

        .modal-variaciones-label {
            margin-bottom: 5px;
            font-size: .7rem;
            font-weight: 700;
            letter-spacing: .05em;
            text-transform: uppercase;
            color: #8A7A6B;
        }

        .modal-variaciones-chips {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }

        .modal-attr-chip {
            display: inline-flex;
            align-items: center;
            padding: 3px 10px;
            font-family: inherit;
            font-size: .76rem;
            font-weight: 600;
            color: #241A15;
            background: #FAF6ED;
            border: 1px solid #E7DFD2;
            border-radius: 999px;
            cursor: pointer;
        }

        .modal-attr-chip.is-selected {
            color: #fff;
            background: #A30A12;
            border-color: #A30A12;
        }

        .modal-attr-chip:disabled {
            opacity: .35;
            cursor: not-allowed;
            text-decoration: line-through;
        }

        .modal-variacion-elegida {
            margin-top: 6px;
            font-size: .78rem;
            color: #515151;
        }

        @media (max-width: 575px) {
            .modal-product-specs {
                grid-template-columns: 1fr;
            }
        }

        .modal-combo-box {
            margin: 0 0 1rem;
            padding: 0;
            border: none;
            background: transparent;
        }

        .modal-combo-box h6 {
            margin: 0 0 8px;
            font-size: 0.82rem;
            font-weight: 700;
            color: #0891b2;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .modal-combo-box ul {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 7px 18px;
            margin: 0;
            padding: 0;
            list-style: none;
            color: var(--dash-text, #e8edf2);
            font-size: 0.82rem;
        }

        .modal-combo-box li {
            display: flex;
            align-items: flex-start;
            gap: 7px;
            min-width: 0;
            line-height: 1.35;
        }

        .modal-combo-box li::before {
            content: '✓';
            flex-shrink: 0;
            color: #22c55e;
            font-weight: 800;
            line-height: 1.35;
        }

        @media (max-width: 575px) {
            .modal-combo-box ul {
                grid-template-columns: 1fr;
            }
        }
    </style>

    <style>
        /* ============================================================
           Ficha de producto: una sola superficie, jerarquía clara
           ============================================================ */

        .product-modal-dialog {
            max-width: 960px;
            margin: 1.75rem auto;
        }

        .product-modal-content {
            border: 1px solid var(--jta-line);
            border-radius: 20px;
            background: #FFFFFF;
            box-shadow: 0 24px 60px -32px rgba(36, 26, 21, .42);
            overflow: hidden;
        }

        .product-modal-img-container {
            position: relative;
            height: 100%;
            min-height: 560px;
            margin: 0;
            padding: 30px;
            border: 0;
            border-right: 1px solid var(--jta-line);
            border-radius: 0;
            background: var(--jta-cream);
            box-shadow: none;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .product-modal-img {
            width: 100%;
            height: 100%;
            max-height: 520px;
            object-fit: contain;
            filter: none;
            border-radius: 0;
        }

        .product-modal-body {
            display: flex;
            flex-direction: column;
            min-height: 100%;
            padding: 34px 38px 30px;
        }

        .product-modal-close {
            top: 14px;
            right: 14px;
            width: 34px;
            height: 34px;
            padding: 0;
            border-radius: 50%;
            border: 1px solid var(--jta-line);
            background-color: rgba(255, 255, 255, .92);
            background-size: 10px;
            box-shadow: none;
            opacity: 1;
            transition: background-color .18s ease, border-color .18s ease;
            z-index: 10;
        }

        .product-modal-close:hover {
            background-color: var(--jta-cream);
            border-color: var(--jta-gold);
            transform: none;
            opacity: 1;
        }

        .modal-product-eyebrow {
            margin-bottom: 8px;
            font-family: var(--font-body);
            font-size: .68rem;
            font-weight: 700;
            letter-spacing: .16em;
            text-transform: uppercase;
            color: var(--jta-gold-deep);
        }

        .modal-product-title {
            margin: 0 0 6px;
            font-family: var(--font-display);
            font-size: clamp(1.45rem, 2.2vw, 1.85rem);
            font-weight: 700;
            line-height: 1.15;
            letter-spacing: -.02em;
            color: var(--jta-ink);
        }

        .modal-product-meta {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px 14px;
            margin-bottom: 18px;
        }

        .modal-product-code {
            margin: 0;
            font-size: .68rem;
            font-weight: 500;
            letter-spacing: .08em;
            text-transform: uppercase;
            color: #A29384;
        }

        .modal-tienda-wrapper {
            display: inline-flex;
        }

        .badge-tienda-origen {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: .7rem;
            font-weight: 600;
            color: var(--jta-ink-soft);
            text-decoration: none;
        }

        .badge-tienda-origen i {
            color: var(--jta-gold-deep);
        }

        .badge-tienda-origen:hover {
            color: var(--jta-red);
        }

        .pricing-section {
            margin-bottom: 20px;
            padding: 14px 0 18px;
            border-top: 1px solid var(--jta-line);
            border-bottom: 1px solid var(--jta-line);
        }

        .modal-product-price-main {
            display: flex;
            align-items: flex-start;
            gap: 2px;
            margin: 0;
            font-size: 2.1rem;
            font-weight: 700;
            line-height: 1;
            letter-spacing: -.02em;
            color: var(--jta-red);
        }

        .modal-product-currency {
            margin-top: 3px;
            font-size: 1.1rem;
            font-weight: 600;
        }

        .modal-product-price-secondary {
            display: flex;
            align-items: baseline;
            gap: 6px;
            margin-top: 6px;
            font-size: .86rem;
            font-weight: 500;
            color: var(--jta-ink-soft);
        }

        .modal-product-price-label {
            font-size: .68rem;
            font-weight: 700;
            letter-spacing: .08em;
            color: #A29384;
        }

        .modal-product-attrs {
            margin: 0;
            padding-top: 2px;
        }

        .modal-product-description {
            margin: 0 0 16px;
            font-size: .9rem;
            line-height: 1.65;
            color: var(--jta-ink-soft);
            white-space: pre-line;
        }

        .modal-product-specs {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 8px 20px;
            margin-bottom: 18px;
            font-size: .8rem;
        }

        .modal-attr-row {
            display: flex;
            gap: 6px;
            min-width: 0;
            line-height: 1.4;
        }

        .modal-attr-key {
            flex-shrink: 0;
            font-size: .72rem;
            font-weight: 600;
            letter-spacing: .04em;
            text-transform: uppercase;
            color: #A29384;
        }

        .modal-attr-value {
            min-width: 0;
            font-weight: 600;
            color: var(--jta-ink);
            overflow-wrap: anywhere;
        }

        .modal-product-variaciones {
            padding-top: 4px;
        }

        .modal-variaciones-grupo {
            margin-bottom: 16px;
        }

        .modal-variaciones-label {
            margin-bottom: 8px;
            font-size: .68rem;
            font-weight: 700;
            letter-spacing: .12em;
            text-transform: uppercase;
            color: #A29384;
        }

        .modal-variaciones-chips {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .modal-attr-chip {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 40px;
            padding: 6px 12px;
            font-family: inherit;
            font-size: .78rem;
            font-weight: 600;
            color: var(--jta-ink);
            background: #FFFFFF;
            border: 1px solid var(--jta-line);
            border-radius: 999px;
            cursor: pointer;
            transition: border-color .16s ease, background-color .16s ease, color .16s ease;
        }

        .modal-attr-chip:hover {
            border-color: var(--jta-gold);
        }

        .modal-attr-chip.is-selected {
            color: #FFFFFF;
            background: var(--jta-red);
            border-color: var(--jta-red);
        }

        .modal-attr-chip:disabled {
            opacity: .35;
            cursor: not-allowed;
            text-decoration: line-through;
        }

        .modal-combo-box {
            margin: 4px 0 18px;
            padding: 14px 16px;
            border: 1px solid var(--jta-line);
            border-radius: 12px;
            background: var(--jta-cream);
        }

        .modal-combo-box h6 {
            display: flex;
            align-items: center;
            gap: 6px;
            margin: 0 0 10px;
            font-size: .72rem;
            font-weight: 700;
            letter-spacing: .08em;
            text-transform: uppercase;
            color: var(--jta-ink);
        }

        .modal-combo-box h6 i {
            color: var(--jta-gold-deep);
        }

        .modal-combo-box ul {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 6px 16px;
            margin: 0;
            padding: 0;
            list-style: none;
            font-size: .8rem;
            color: var(--jta-ink-soft);
        }

        .modal-combo-box li {
            display: flex;
            align-items: flex-start;
            gap: 7px;
            min-width: 0;
            line-height: 1.4;
        }

        .modal-combo-box li::before {
            content: '✓';
            flex-shrink: 0;
            color: var(--jta-gold-deep);
            font-weight: 700;
        }

        .modal-actions-container {
            display: flex;
            align-items: stretch;
            gap: 12px;
            margin-top: auto;
            padding-top: 20px;
            border-top: 1px solid var(--jta-line);
        }

        .modal-qty-wrapper {
            display: flex;
            align-items: center;
            height: 48px;
            padding: 4px;
            background: #FFFFFF;
            border: 1px solid var(--jta-line);
            border-radius: 10px;
        }

        #modalProductoDetalle .btn-qty {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 36px;
            padding: 0;
            border: 0;
            border-radius: 6px;
            background: transparent;
            color: var(--jta-ink);
            font-size: 1rem;
        }

        #modalProductoDetalle .btn-qty:hover {
            background: var(--jta-cream);
            color: var(--jta-red);
        }

        #modalProductoDetalle .qty-input {
            width: 38px;
            height: 36px;
            padding: 0;
            border: 0;
            background: transparent;
            text-align: center;
            font-size: .9rem;
            font-weight: 700;
            color: var(--jta-ink);
            -moz-appearance: textfield;
        }

        #modalProductoDetalle .qty-input::-webkit-outer-spin-button,
        #modalProductoDetalle .qty-input::-webkit-inner-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }

        .modal-btn-add {
            flex: 1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            height: 48px;
            padding: 0 22px;
            border: 0;
            border-radius: 10px;
            background: var(--jta-red);
            color: #FFFFFF;
            font-family: var(--font-body);
            font-size: .88rem;
            font-weight: 600;
            letter-spacing: 0;
            text-transform: none;
            box-shadow: none;
            transition: background-color .18s ease, transform .12s ease;
        }

        .modal-btn-add:hover {
            background: var(--jta-red-deep);
            color: #FFFFFF;
            transform: none;
            box-shadow: none;
        }

        .modal-btn-add:active {
            transform: scale(.99);
        }

        .modal-btn-add:disabled {
            background: var(--disabled-color);
            color: #FFFFFF;
        }

        .modal-btn-add i {
            font-size: 1rem;
        }

        @media (max-width: 767.98px) {
            .product-modal-dialog {
                margin: .5rem;
                max-width: 100%;
            }

            .product-modal-content {
                border-radius: 16px;
            }

            .product-modal-img-container {
                height: 300px;
                min-height: 300px;
                padding: 18px;
                border-right: 0;
                border-bottom: 1px solid var(--jta-line);
            }

            .product-modal-img {
                max-height: 260px;
            }

            .product-modal-body {
                padding: 22px 20px 20px;
            }

            .modal-product-title {
                font-size: 1.35rem;
            }

            .modal-product-price-main {
                font-size: 1.8rem;
            }

            .modal-product-specs,
            .modal-combo-box ul {
                grid-template-columns: 1fr;
            }

            .modal-actions-container {
                gap: 10px;
            }

            .modal-btn-add {
                font-size: .82rem;
                padding: 0 16px;
            }
        }

        @media (max-width: 359.98px) {
            .modal-actions-container {
                flex-direction: column-reverse;
            }

            .modal-qty-wrapper {
                align-self: flex-start;
            }

            .modal-btn-add {
                width: 100%;
            }
        }
    </style>

    <script src="assets/js/jquery.min.js"></script>
    <!-- Bootstrap Bundle -->
    <script src="../publico/vendors/bootstrap5/js/bootstrap.bundle.min.js"></script>
    <?php if ($es_tienda_individual): ?>
        <!-- Select2 (buscador de categorías) -->
        <script src="../publico/vendors/select2/dist/js/select2.full.min.js"></script>
    <?php endif; ?>
    <!-- Custom Scripts -->
    <script src="assets/js/fastclick.js"></script>
    <script src="assets/js/nprogress.js"></script>
    <script src="assets/js/custom.js"></script>
    <!-- Leaflet JS -->
    <script src="../publico/vendors/leaflet/leaflet.js" crossorigin=""></script>
    <script src="../publico/vendors/leaflet/leaflet-pip.js"></script>
    <!-- Notiflix Library -->
    <script src="assets/dist/notiflix-Notiflix-67ba12d/dist/notiflix-aio-3.2.8.min.js"></script>

    <!-- Búsqueda y caché local: se usan en el script de abajo, no antes -->
    <script src="../publico/vendors/fuse/fuse.min.js"></script>
    <script src="../publico/vendors/dexie/dexie.min.js"></script>

    <script>
        const urlParams = new URLSearchParams(window.location.search);
        const ref = urlParams.get('ref');

        if (ref) {
            document.cookie = `referral_code=${ref}; path=/; max-age=2592000`;
        }



        var productos = []; // Se cargará dinámicamente
        var productos_por_id = {}; // Se llenará a medida que se haga scroll o busqueda
        var codigos = [];

        const base_url = 'core/';
        let userRewards = [];

        // Defaults from user profile for address form
        const DEFAULT_RECEPTOR = "<?php echo $loyaltyData['nombre'] ?? ''; ?>";
        const DEFAULT_TELEFONO = "<?php echo $loyaltyData['telefono'] ?? ''; ?>";

        // Initialize UI Elements
        document.addEventListener('DOMContentLoaded', () => {
            // Init Tooltips
            var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
            var tooltipList = tooltipTriggerList.map(function(tooltipTriggerEl) {
                return new bootstrap.Tooltip(tooltipTriggerEl)
            })

            // --- MOBILE SEARCH OVERLAY LOGIC ---
            const searchToggle = document.getElementById('btn-search-toggle');
            const searchOverlay = document.getElementById('mobile-search-overlay');
            const searchClose = document.getElementById('btn-search-close');
            const searchInputMobile = document.getElementById('search-mobile');

            if (searchToggle && searchOverlay) {
                searchToggle.addEventListener('click', (e) => {
                    e.stopPropagation();
                    searchOverlay.classList.add('active');
                    setTimeout(() => searchInputMobile.focus(), 100);
                });

                if (searchClose) {
                    searchClose.addEventListener('click', () => {
                        searchOverlay.classList.remove('active');
                        $('#search-results-mobile').removeClass('show');
                    });
                }

                // Close on click outside the overlay content
                document.addEventListener('click', (e) => {
                    if (searchOverlay.classList.contains('active') &&
                        !searchOverlay.contains(e.target) &&
                        !searchToggle.contains(e.target)) {
                        searchOverlay.classList.remove('active');
                        $('#search-results-mobile').removeClass('show');
                    }
                });
            }

            // --- INIT STORE MAP ON MODAL SHOW ---
            const modalUbicacion = document.getElementById('modalUbicacion');
            let mapTienda = null;

            modalUbicacion?.addEventListener('shown.bs.modal', function() {
                if (!mapTienda) {
                    <?php if ($es_tienda_individual && !empty($negocio_data['lat']) && !empty($negocio_data['lng'])): ?>
                        const lat = <?= $negocio_data['lat'] ?>;
                        const lng = <?= $negocio_data['lng'] ?>;
                        const popTitle = "<b><?= htmlspecialchars($negocio_data['nombre_visible'] ?: $negocio_data['nombre'], ENT_QUOTES) ?></b><br>Ubicación de la tienda.";
                    <?php else: ?>
                        const lat = 5.642498;
                        const lng = -67.602170;
                        const popTitle = '<b>iSeller Store</b><br>Nuestra Tienda Principal.';
                    <?php endif; ?>

                    mapTienda = L.map('map-tienda').setView([lat, lng], 16);

                    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                        maxZoom: 19,
                        attribution: '&copy; OpenStreetMap contributors'
                    }).addTo(mapTienda);

                    <?php if (!empty($negocio_data['logo_url'])): ?>
                        const markerIcon = L.icon({
                            iconUrl: '<?= addslashes($negocio_data['logo_url']) ?>',
                            iconSize: [40, 40],
                            iconAnchor: [20, 40],
                            popupAnchor: [0, -40],
                            className: 'map-marker-logo'
                        });
                        L.marker([lat, lng], {
                                icon: markerIcon
                            }).addTo(mapTienda)
                            .bindPopup(popTitle)
                            .openPopup();
                    <?php else: ?>
                        L.marker([lat, lng]).addTo(mapTienda)
                            .bindPopup(popTitle)
                            .openPopup();
                    <?php endif; ?>
                }

                // Refrescar tamaño para corregir problemas de renderizado en modales
                // Se añade un pequeño delay para asegurar que el modal haya terminado su transición
                setTimeout(() => {
                    if (mapTienda) mapTienda.invalidateSize();
                }, 250);
            });
        });

        /* buscador de productos */
        let productos_indexados = [];
        let searchItems = [];
        let fuse;

        const tiendaSlugParam = urlParams.has('tienda_slug') ? '&tienda_slug=' + urlParams.get('tienda_slug') : '<?= !empty($tienda_slug) ? '&tienda_slug=' . urlencode($tienda_slug) : '' ?>';
        // En el marketplace solo se listan productos de tiendas del estado del usuario.
        const estadoParam = <?= json_encode($geo_cerca_estado !== '' ? '&estado=' . urlencode($geo_cerca_estado) : '') ?>;
        fetch('api/productos.php?mode=search_index' + tiendaSlugParam + estadoParam)
            .then(res => res.json())
            .then(data => {
                productos_indexados = data.searchIndex;
                // Mapear claves para Fuse (revertir minificación)
                searchItems = data.searchIndex.map(item => ({
                    id: item.id,
                    nombre: item.n,
                    codigo: item.c,
                    stock: item.s,
                    mayor: item.m,
                    cantidadPaca: item.paca || 1,
                    es_combo: Number(item.combo) === 1 ? 1 : 0,
                    combo_items: Array.isArray(item.ci) ? item.ci : [],
                    minimo_cantidad: Number(item.mq) > 0 ? Number(item.mq) : 1,
                    paso_cantidad: Number(item.sq) > 0 ? Number(item.sq) : 1,
                    precio_dolar_visible: item.pd,
                    precio_weight_visible: item.pp,
                    precio_bs_visible: item.pb,
                    precio_costo: item.pc,
                    precio_costo_bs: item.pc_bs,
                    categorias: item.ca || '',
                    descripcion: item.de || '',
                    material: item.ma || '',
                    genero: item.ge || '',
                    marca: item.mr || '',
                    variaciones: Array.isArray(item.vr) ? item.vr : [],
                    tienda_nombre: item.tn || '',
                    sucursal: item.sucursal || '',
                    id_sucursal: item.id_sucursal,
                    bss_id: item.bss_id,
                    img: item.foto_url || ''
                }));

                fuse = new Fuse(searchItems, {
                    keys: ['nombre', 'categorias'],
                    threshold: 0.35,
                    ignoreLocation: true,
                    ignoreDiacritics: true,
                    includeScore: false,
                    useExtendedSearch: false
                });
            })
            .catch(err => console.error("Error cargando índice de búsqueda", err));

        // Cintillo de productos recomendados (solo en el perfil de una tienda)
        const destacadosRibbon = document.getElementById('destacados-ribbon');
        if (destacadosRibbon) {
            fetch('api/productos.php?mode=destacados' + tiendaSlugParam + estadoParam)
                .then(res => res.json())
                .then(data => {
                    const lista = Array.isArray(data.data) ? data.data : [];
                    if (!lista.length) return;

                    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({
                        '&': '&amp;',
                        '<': '&lt;',
                        '>': '&gt;',
                        '"': '&quot;',
                        "'": '&#39;'
                    } [c]));

                    destacadosRibbon.innerHTML = lista.map(p => {
                        productos_por_id[p.id] = p;
                        const nombre = esc(p.nombre);
                        const img = p.img ?
                            `<img src="${esc(p.img)}" loading="lazy" class="product-img" alt="${nombre}" onerror="productImgError(this)">` :
                            `<div class="no-img-inner"><i class="bi bi-box-seam"></i></div>`;

                        return `<div class="destacado-card" onclick="openProductModal('${esc(p.id)}')">
                            <div class="product-card">
                                <div class="product-img-wrapper ${p.img ? '' : 'no-img'}">${String(p.mayor) === '1' ? `<span class="product-mayor-badge" title="${p.cantidadPaca} unidades por paca">x${p.cantidadPaca}</span>` : ''}${img}</div>
                                <div class="product-body"><h3 class="product-title" title="${nombre}">${nombre}</h3>${p.categorias ? `<div class="product-cat"><i class="bi bi-tag"></i> ${esc(p.categorias)}</div>` : ''}</div>
                                <div class="price-container">
                                    <div class="price-main"><span class="price-dolar">$${formatNumber(recortarADosDecimales(p.precio_dolar_visible))}</span></div>
                                    <div class="price-sub"><span class="price-bs">Bs ${formatNumber(recortarADosDecimales(p.precio_bs_visible))}</span></div>
                                </div>
                            </div>
                        </div>`;
                    }).join('');

                    document.getElementById('destacados-section').style.display = '';
                })
                .catch(() => {});
        }




        if (window.innerWidth > 768) {
            window.addEventListener("scroll", () => {
                const scrolled = window.scrollY;
                document.querySelectorAll('.hero-bg').forEach(bg => {
                    bg.style.transform = `translateY(${scrolled * 0.4}px)`;
                });
            });
        }
        /**
         * ==========================================
         *  HERO BANNER LOGIC & SCROLL ANIMATION
         * ==========================================
         */
        const heroSlides = [{
                text: "Actualiza tu ubicación y Verifica si aplica para delivery GRATIS. <?php if (isLoggedIn()): ?><a id='btn-actualizar-ubicacion' class='btn btn-success'>Verificar Ubicación</a><?php endif; ?>",
                img: "assets/img/bg-hero-0.png"
            },
            {
                text: "¡Hazle el mercado a un familiar! Agrega su dirección y nosotros nos encargamos del resto.",
                img: "assets/img/bg-hero-2.png"
            },
        ];

        // Ya no se precargan bg-hero-0/2: eran 4.3 MB y el slider no tiene destino (#hero-bg no existe)

        let heroSlideIndex = 0;
        let isAnimating = false;

        const heroTextElement = document.getElementById('hero-text');
        const heroBgElement = document.getElementById('hero-bg');

        const FADE_TIME = 600;
        const SLIDE_TIME = 5000;

        function rotateHero() {
            if (isAnimating || !heroTextElement || !heroBgElement) return;

            isAnimating = true;

            // Fade out
            heroTextElement.style.opacity = '0';
            heroTextElement.style.transform = 'translateY(20px)';

            setTimeout(() => {
                heroSlideIndex = (heroSlideIndex + 1) % heroSlides.length;
                const slide = heroSlides[heroSlideIndex];

                // Cambio EXACTAMENTE sincronizado
                heroTextElement.innerHTML = slide.text;
                heroBgElement.style.backgroundImage = `url('${slide.img}')`;

                // Fade in
                heroTextElement.style.opacity = '1';
                heroTextElement.style.transform = 'translateY(0)';

                setTimeout(() => {
                    isAnimating = false;
                }, FADE_TIME);

            }, FADE_TIME);
        }

        function initHero() {
            const slide = heroSlides[0];
            if (heroTextElement) heroTextElement.innerHTML = slide.text;
            if (heroBgElement) heroBgElement.style.backgroundImage = `url('${slide.img}')`;
        }




        // Arranque estable con timeout recursivo (NO setInterval)
        function startHeroSlider() {
            setTimeout(function loop() {
                rotateHero();
                setTimeout(loop, SLIDE_TIME);
            }, SLIDE_TIME);
        }

        // Inicializar primer slide inmediatamente
        initHero();

        if (heroSlides.length > 1) {
            startHeroSlider();
        }
        // Scroll Animation
        window.addEventListener('scroll', () => {
            const scrollY = window.scrollY;
            const heroBg = document.getElementById('hero-bg');
            const heroContent = document.querySelector('.hero-content');

            // Parallax & Fade Effect
            if (scrollY < 600) {
                // Fade out content
                const opacity = 1 - (scrollY / 400);
                if (heroContent) heroContent.style.opacity = Math.max(opacity, 0);

                // Transform BG to white/fade
                if (heroBg) {
                    // heroBg.style.filter = `blur(${scrollY / 50}px) grayscale(${scrollY / 10}%)`;
                    // Optional: Fade overlay to white
                }
            }
        });

        // Función de búsqueda rápida y limpia
        /*   const buscarConFuse = termino => {
            if(!fuse) return [];
            return fuse.search(`=${termino}`).map(r => r.item);
        };
*/

        // Búsqueda tolerante: tildes, errores de tipeo, orden de palabras, sinónimos y código de barras
        const SINONIMOS_BUSQUEDA = {
            gaseosa: 'refresco',
            celular: 'telefono',
            telefono: 'celular',
            computadora: 'laptop',
            laptop: 'computadora',
            nevera: 'refrigerador',
            refrigerador: 'nevera',
            zapatilla: 'zapato',
            zapato: 'zapatilla',
            lapicero: 'boligrafo',
            boligrafo: 'lapicero',
            cuaderno: 'libreta',
            libreta: 'cuaderno'
        };

        const normalizarBusqueda = texto => (texto || '').toString()
            .toLowerCase()
            .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .replace(/\s+/g, ' ')
            .trim();

        const buscarTolerante = termino => {
            if (typeof fuse === 'undefined' || !fuse) return [];

            const consulta = normalizarBusqueda(termino);
            if (!consulta) return [];

            const vistos = new Set();
            const salida = [];
            const agregar = item => {
                if (item && !vistos.has(item.id)) {
                    vistos.add(item.id);
                    salida.push(item);
                }
            };

            // Código de barras: coincidencia directa (evita que Fuse asocie números al azar)
            if (/^\d{4,}$/.test(consulta)) {
                const porCodigo = searchItems.filter(it => String(it.codigo || '').includes(consulta));
                if (porCodigo.length) return porCodigo;
            }

            // Coincidencia normal (tolera errores de tipeo y tildes)
            fuse.search('=' + consulta).forEach(r => agregar(r.item));
            if (salida.length) return salida;

            const palabras = consulta.split(' ').filter(p => p.length > 2);

            // Sinónimos, solo si el nombre contiene la palabra equivalente
            palabras.forEach(palabra => {
                const equivalente = SINONIMOS_BUSQUEDA[palabra];
                if (!equivalente) return;
                fuse.search(equivalente).forEach(r => {
                    if (normalizarBusqueda(r.item.nombre).includes(equivalente)) agregar(r.item);
                });
            });
            if (salida.length) return salida;

            // Todas las palabras, en cualquier orden
            if (palabras.length > 1) {
                const coincidencias = palabras.map(p => new Map(fuse.search(p).map(r => [r.item.id, r.item])));
                const comunes = [...coincidencias[0].keys()].filter(id => coincidencias.every(m => m.has(id)));
                if (comunes.length) {
                    comunes.forEach(id => agregar(coincidencias[0].get(id)));
                    return salida;
                }
                // Al menos una palabra
                coincidencias.forEach(m => [...m.values()].slice(0, 5).forEach(agregar));
            }

            return salida;
        };

        const buscarConFuse = termino => buscarTolerante(termino);
        /* buscador de productos */

        // Search functionality for both desktop and mobile
        $(document).on('keyup', '#search, #search-mobile', function() {
            var nombreProducto = $(this).val();
            var isMobile = $(this).attr('id') === 'search-mobile';
            var resultsContainer = isMobile ? '#search-results-mobile' : '#search-results';

            if (nombreProducto.length > 2) {
                let resultados = buscarConFuse(nombreProducto)
                mostrarResultadosBusqueda(resultados, resultsContainer, userRewards[0])
            } else {
                $(resultsContainer).html('').removeClass('show');
            }
        });

        // Close search results when clicking outside
        $(document).on('click', function(e) {
            if (!$(e.target).closest('#search, #search-results, #search-mobile, #search-results-mobile').length) {
                $("#search-results, #search-results-mobile").removeClass('show');
            }
        });

        function mostrarResultadosBusqueda(resultados, containerSelector = '#search-results', recompensas = null) {
            const searchResults = $(containerSelector);
            searchResults.html('');

            if (!Array.isArray(resultados) || resultados.length === 0) {
                searchResults.html('<div class="p-3 text-muted text-center"><i class="bi bi-search me-2"></i>No se encontraron productos</div>');
                searchResults.addClass('show');
                return;
            }

            let html = '<div class="list-group list-group-flush">';
            resultados.slice(0, 8).forEach(item => {

                productos_por_id[item.id] = item;

                let precio_dolar_visible = item.precio_dolar_visible;
                let precio_bs_visible = item.precio_bs_visible;

                let precio_dolar_html = `$${formatNumber(precio_dolar_visible)}`;
                let precio_bs_html = `${formatNumber(recortarADosDecimales(precio_bs_visible))} Bs`;

                if (recompensas) {
                    const tipo_recompensa = recompensas.tipo;
                    if (tipo_recompensa === 'descuento_ganancia') {
                        let old_pd = precio_dolar_html;
                        let old_pb = precio_bs_html;

                        precio_dolar_visible = item.precio_costo;
                        precio_bs_visible = item.precio_costo_bs;

                        precio_dolar_html = `$${formatNumber(recortarADosDecimales(precio_dolar_visible))} <span class="text-decoration-line-through text-danger text-xs" style="font-size: 0.7rem;">${old_pd}</span> `;
                        precio_bs_html = `${formatNumber(recortarADosDecimales(precio_bs_visible))} Bs <span class="text-decoration-line-through text-danger text-xs" style="font-size: 0.7rem;">${old_pb}</span> `;
                    }
                }

                html += `
                    <div class="list-group-item list-group-item-action border-0 border-bottom py-2" style="cursor: pointer;" onclick="seleccionarProductoBusqueda('${item.id}')">
                        <div class="d-flex justify-content-between align-items-center">
                            <div class="flex-grow-1">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="fw-semibold text-primary-dark">${item.nombre}</span>
                                    ${Number(item.es_combo) === 1 ? '<span class="badge" style="background:rgba(34,211,238,.12);color:#0891b2;font-size:.65rem;">Combo</span>' : ''}
                                    <span class="text-muted" style="font-size: 0.72rem;">
                                        <i class="bi bi-tag small"></i> ${item.ca || item.categorias || 'Sin categoría'}
                                    </span>
                                </div>
                                ${item.tienda_nombre ? `
                                <div class="text-success" style="font-size: 0.72rem;">
                                    ${item.sucursal
                                        ? `<a href="/${item.sucursal}" class="text-success text-decoration-none" onclick="event.stopPropagation()" title="Ver tienda: ${item.tienda_nombre}"><i class="bi bi-shop"></i> ${item.tienda_nombre}</a>`
                                        : `<span><i class="bi bi-shop"></i> ${item.tienda_nombre}</span>`}
                                </div>` : ''}
                                <div class="d-flex gap-3 small">
                                    <span class="fw-bold text-success">
                                        ${precio_dolar_html}
                                    </span>
                                    <span class="text-muted border-start ps-3">
                                        ${precio_bs_html}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                `;
                /*

  data-add-id="${producto.id}"
                                        data-codigo="${producto.codigo || ''}"
                                        data-P_D="${precio_dolar_visible}"
                                        data-P_B="${precio_bs_visible}"
                                        data-P_C="${producto.precio_costo}"
                                        data-P_C_BS="${producto.precio_costo_bs}">

                */
            });
            html += '</div>';
            searchResults.html(html);
            searchResults.addClass('show');
        }

        function seleccionarProductoBusqueda(id) {
            $("#search-results, #search-results-mobile").removeClass('show');
            $('#search, #search-mobile').blur();

            if (!productos_por_id[id] && typeof searchItems !== 'undefined') {
                const encontrado = searchItems.find(function(p) {
                    return String(p.id) === String(id);
                });
                if (encontrado) productos_por_id[id] = encontrado;
            }

            openProductModal(id);
        }

        // Infinite Scroll & Sorting Logic
        let currentPage = 1;
        let isLoading = false;
        let hasMore = true;
        let currentSort = ''; // Sorting parameter
        let currentCategory = ''; // Category parameter (filtro de la tienda)
        let currentGroup = <?= ($grupo_activo && empty($grupo_activo['es_mayor'])) ? json_encode($grupo_activo['grupo'], JSON_UNESCAPED_UNICODE) : "''" ?>; // Grupo (home del marketplace)
        let currentMayor = <?= ($grupo_activo && !empty($grupo_activo['es_mayor'])) ? 'true' : 'false' ?>; // Categoría especial "Al mayor"
        const productsGrid = document.getElementById("products-grid");

        // Categorías: barra superior (y select oculto si existiera)
        (async function loadCategoriesFilter() {
            const sel = document.getElementById('category-filter');
            try {
                const res = await fetch('api/get_categories_list.php' + (typeof tiendaSlugParam !== 'undefined' && tiendaSlugParam ? tiendaSlugParam.replace('&', '?') : ''));
                const data = await res.json();
                if (!data.success) return;

                if (sel) {
                    data.categories.forEach(cat => {
                        const opt = document.createElement('option');
                        opt.value = cat.id;
                        opt.textContent = cat.nombre;
                        sel.appendChild(opt);
                    });
                    $(sel).select2({
                        placeholder: 'Todas las categorías',
                        allowClear: true,
                        width: '100%',
                        language: {
                            noResults: () => 'Sin resultados',
                            searching: () => 'Buscando…'
                        }
                    }).on('change', function() {
                        setActiveCategory(this.value);
                    });
                }
                renderCategoriasNav(data.categories);
            } catch (e) {
                console.error("Error cargando categorías para filtro", e);
            }
        })();


        // -- Category helper functions --
        function stickyOffset() {
            const nav = document.querySelector('.navbar-custom');
            return (nav ? nav.offsetHeight : 76) + 48;
        }

        function scrollAlHash() {
            if (!location.hash) return;
            const target = document.getElementById(location.hash.slice(1));
            if (!target) return;
            // Compensa la cabecera fija + la barra de categorías.
            const top = target.getBoundingClientRect().top + window.scrollY - stickyOffset();
            const html = document.documentElement;
            const prevSmooth = html.style.scrollBehavior;
            html.style.scrollBehavior = 'auto';
            window.scrollTo(0, Math.max(0, top));
            html.style.scrollBehavior = prevSmooth;
        }
        window.addEventListener('load', function() {
            setTimeout(scrollAlHash, 100);
        });

        function renderCategoriasNav(categorias) {
            const bar = document.getElementById('jtaCatbarLinks');
            if (!bar) return;

            const items = [{ id: '', nombre: 'Tienda' }].concat(categorias || []);
            bar.innerHTML = '';

            items.forEach(cat => {
                const link = document.createElement('a');
                link.className = 'jta-catbar-link';
                link.href = '#productos';
                link.dataset.cat = String(cat.id);
                link.textContent = cat.nombre;
                link.addEventListener('click', function(e) {
                    e.preventDefault();
                    setActiveCategory(this.dataset.cat || '');
                    const target = document.getElementById('productos');
                    if (target) {
                        const top = target.getBoundingClientRect().top + window.scrollY - stickyOffset();
                        window.scrollTo({
                            top: Math.max(0, top),
                            behavior: 'smooth'
                        });
                    }
                });
                bar.appendChild(link);
            });

            marcarCategoriaNav(currentMayor ? 'mayor' : currentCategory);
        }

        function marcarCategoriaNav(catId) {
            document.querySelectorAll('#jtaCatbarLinks .jta-catbar-link').forEach(link => {
                link.classList.toggle('is-active', String(link.dataset.cat) === String(catId ?? ''));
            });
        }

        function setActiveCategory(catId) {
            currentMayor = String(catId) === 'mayor';
            currentCategory = currentMayor ? '' : catId;
            currentGroup = '';
            currentPage = 1;
            hasMore = true;

            const sel = document.getElementById('category-filter');
            if (sel && String(sel.value) !== String(catId)) {
                sel.value = String(catId);
                if (window.jQuery && jQuery(sel).data('select2')) {
                    jQuery(sel).val(String(catId)).trigger('change.select2');
                }
            }
            marcarCategoriaNav(catId);

            productsGrid.innerHTML = '';
            showSkeletons();
            cargarMasProductos(true);
        }

        function showSkeletons() {
            if (productsGrid.children.length > 0 && !isLoading && currentPage > 1) return;
            if (currentPage === 1 && productsGrid.querySelector('.product-item')) return;

            let skeletons = '';
            for (let i = 0; i < 24; i++) {
                skeletons += `
                    <div>
                        <div class="skeleton-card">
                            <div class="skeleton-img shimmer"></div>
                            <div class="skeleton-body">
                                <div class="skeleton-text shimmer" style="width: 80%;"></div>
                                <div class="skeleton-price shimmer"></div>
                            </div>
                        </div>
                    </div>
                `;
            }
            productsGrid.innerHTML = skeletons;
        }
        const sentinel = document.createElement("div"); // Elemento invisible para detectar el final
        sentinel.id = "sentinel";
        document.getElementById("products-container").appendChild(sentinel);

        let loadToken = 0;
        async function cargarMasProductos(force = false) {
            if (!hasMore || (isLoading && !force)) return;
            const token = ++loadToken;
            const pageToLoad = currentPage;
            isLoading = true;

            let loaderShown = false;

            // Programar loader después de 1s
            const loaderTimer = setTimeout(() => {
                Notiflix.Loading.standard('Cargando productos...');
                loaderShown = true;
            }, 1000);
            try {
                const urlParams = new URLSearchParams(window.location.search);
                const tiendaSlugParam = urlParams.has('tienda_slug') ? '&tienda_slug=' + urlParams.get('tienda_slug') : '<?= !empty($tienda_slug) ? '&tienda_slug=' . urlencode($tienda_slug) : '' ?>';
                const res = await fetch(`api/productos.php?mode=grid&page=${pageToLoad}&limit=18&order=${currentSort}&category=${currentCategory}&grupo=${encodeURIComponent(currentGroup)}${currentMayor ? '&mayor=1' : ''}${tiendaSlugParam}${estadoParam}`);
                const data = await res.json();
                if (token !== loadToken) return; // respuesta vieja: ya hay otro filtro cargando

                const recompensas = data.recompensas[0];

                if (data.data && data.data.length > 0) {
                    renderProductos(data.data, recompensas);

                    data.data.forEach(p => {
                        productos_por_id[p.id] = p;
                    });

                    currentPage++;
                    hasMore = data.hasMore;
                } else {
                    hasMore = false;
                    if (pageToLoad === 1) {
                        productsGrid.innerHTML = '<div style="grid-column: 1 / -1; text-align: center; padding: 2rem; color: #6A5A4C;">No hay productos en esta categoría.</div>';
                    }
                }

                if (pageToLoad === 1) scrollAlHash();

            } catch (err) {
                console.error("Error cargando productos", err);

            } finally {
                // Cancelar aparición del loader si aún no salió
                clearTimeout(loaderTimer);

                // Quitar loader solo si llegó a mostrarse
                if (loaderShown && token === loadToken) {
                    Notiflix.Loading.remove();
                }

                if (token === loadToken) isLoading = false;
            }
        }


        function renderProductos(listaProductos, recompensas) {
            // Remove spinner temporarily to append before it, or just append to grid

            // Limpiar skeletons o spinner si es la primera carga
            if (currentPage === 1) {
                productsGrid.innerHTML = '';
            }

            listaProductos.forEach(producto => {

                const isSocio = producto.sucursal === 'loreamny';
                const esMayor = String(producto.mayor) === '1';
                const esCombo = Number(producto.es_combo) === 1;
                const qtyMin = Number(producto.minimo_cantidad) > 0 ? Number(producto.minimo_cantidad) : 1;
                const isOutOfStock = !isSocio && Number(producto.stock) < qtyMin;
                const opacityClass = isOutOfStock ? 'is-agotado' : '';

                // Badge de tienda — solo en modo Marketplace global
                const esModoMarketplace = <?= $es_tienda_individual ? 'false' : 'true' ?>;
                let badgeTienda = '';
                if (esModoMarketplace && producto.tienda_nombre) {
                    badgeTienda = producto.sucursal ?
                        `<small><a href="/${producto.sucursal}" style="font-size: 12px;text-decoration: none;" title="Ver tienda: ${producto.tienda_nombre}" onclick="event.stopPropagation()">
                        <i class="bi bi-shop"></i> ${producto.tienda_nombre}
                    </a></small>` :
                        `<small><span style="font-size: 12px;" title="${producto.tienda_nombre}">
                        <i class="bi bi-shop"></i> ${producto.tienda_nombre}
                    </span></small>`;
                }

                let precio_dolar_visible = producto.precio_dolar_visible;
                let precio_bs_visible = producto.precio_bs_visible;

                // Calcula precio final
                let precio_dolar = '$' + formatNumber(recortarADosDecimales(precio_dolar_visible));
                let precio_bs = 'Bs' + formatNumber(recortarADosDecimales(precio_bs_visible));

                if (recompensas) {
                    const tipo_recompensa = recompensas.tipo;
                    if (tipo_recompensa === 'descuento_ganancia') {
                        precio_dolar_visible = producto.precio_costo;
                        precio_bs_visible = producto.precio_costo_bs;
                        precio_dolar = `$${formatNumber(recortarADosDecimales(producto.precio_costo))} <span class="text-decoration-line-through text-danger text-xs">${precio_dolar}</span> `;
                        precio_bs = `Bs ${formatNumber(recortarADosDecimales(producto.precio_costo_bs))} <span class="text-decoration-line-through text-danger text-sm">${precio_bs}</span> `;
                    }
                }

                // Preparing Image source for modal interaction
                const hasImg = producto.img != '';
                const imgSrc = hasImg ? producto.img : '';
                // Randomize a review count/stars based on product id to simulate the image visually
                const pId = parseInt(producto.id) || 1;
                const starCount = 4 + (pId % 2 === 0 ? 0.5 : 1.0);
                const reviewCount = 40 + (pId * 7 % 100);
                let starsHtml = '';
                for (let s = 1; s <= 5; s++) {
                    if (s <= Math.floor(starCount)) starsHtml += '<i class="bi bi-star-fill"></i>';
                    else if (s === Math.ceil(starCount)) starsHtml += '<i class="bi bi-star-half"></i>';
                    else starsHtml += '<i class="bi bi-star"></i>';
                }

                // Random badge
                let badgeHtml = '';
                if (pId % 5 === 0) badgeHtml = '<div class="product-badge-top badge-oferta">Oferta</div>';
                else if (pId % 3 === 0) badgeHtml = '<div class="product-badge-top badge-mas-vendido">Más vendido</div>';

                let card = `
                    <div class="product-item">
                        <div class="product-card ${opacityClass}">
                            <div class="product-img-wrapper ${hasImg ? '' : 'no-img'}" style="cursor: pointer;" onclick="openProductModal('${producto.id}')">
                                ${esMayor ? `<span class="product-mayor-badge" title="${producto.cantidadPaca} unidades por paca">x${producto.cantidadPaca}</span>` : ''}
                                ${esCombo ? `<span class="product-mayor-badge" style="background:#0891b2;color:#fff;">Combo</span>` : ''}
                                ${isOutOfStock ? '<span class="product-stock-badge">Agotado</span>' : ''}
                                ${hasImg
                                    ? `<img src="${imgSrc}" loading="lazy" class="product-img" alt="${producto.nombre}" onerror="productImgError(this)">`
                                    : `<div class="no-img-inner"><i class="bi bi-box-seam"></i></div>`
                                }
                            </div>
                            <div class="product-body" style="cursor: pointer;" onclick="openProductModal('${producto.id}')">
                                <h3 class="product-title" title="${producto.nombre}">${producto.nombre}</h3>
                                ${producto.categorias ? `<div class="product-cat" title="${producto.categorias}"><i class="bi bi-tag"></i> ${producto.categorias}</div>` : ''}
                                ${badgeTienda}
                            </div>
                            <div class="price-container">
                                <div class="price-main"><span class="price-dolar">${precio_dolar}</span></div>
                                <div class="price-sub"><span class="price-bs">${precio_bs}</span></div>
                                <div class="stock-text">${esCombo ? (Number(producto.stock) >= qtyMin ? 'Combo' : 'Agotado') : (producto.stock > 0 ? 'Disponible: ' + producto.stock : 'Agotado')}</div>
                            </div>
                        </div>
                    </div>`;
                $("#products-grid").append(card);
            });
        }
        // --- NEW MODAL LOGIC ---

        function openProductModal(productId) {
            const producto = productos_por_id[productId];
            if (!producto) return;

            // Populate Elements
            document.getElementById('modal-product-name').textContent = producto.nombre;
            document.getElementById('modal-product-code').textContent = producto.codigo || 'N/A';

            const modalMayor = document.getElementById('modal-product-mayor');
            if (modalMayor) {
                if (String(producto.mayor) === '1' && producto.cantidadPaca) {
                    modalMayor.textContent = 'x' + producto.cantidadPaca;
                    modalMayor.title = producto.cantidadPaca + ' unidades por paca';
                    modalMayor.style.display = '';
                } else {
                    modalMayor.style.display = 'none';
                }
            }

            // Mostrar tienda en el modal (solo en modo Marketplace)
            const esModoMarketplace = <?= $es_tienda_individual ? 'false' : 'true' ?>;
            const tiendaWrapper = document.getElementById('modal-tienda-wrapper');
            if (esModoMarketplace && producto.tienda_nombre) {
                document.getElementById('modal-tienda-nombre').textContent = producto.tienda_nombre;
                const link = document.getElementById('modal-tienda-link');
                if (producto.sucursal) {
                    link.setAttribute('href', '/' + producto.sucursal);
                } else {
                    link.removeAttribute('href');
                }
                tiendaWrapper.style.display = 'block';
            } else {
                tiendaWrapper.style.display = 'none';
            }

            document.getElementById('modal-product-price-d').textContent = formatNumber(producto.precio_dolar_visible);
            document.getElementById('modal-product-price-bs').textContent = formatNumber(producto.precio_bs_visible);

            // Image: la foto de la variación elegida reemplaza a la del producto.
            const modalImg = document.getElementById('modal-product-img');
            const modalNoImg = document.getElementById('modal-no-img');
            const mostrarImagenModal = function(url) {
                if (!url) {
                    modalImg.removeAttribute('src');
                    modalImg.style.display = 'none';
                    if (modalNoImg) modalNoImg.style.display = 'flex';
                    return;
                }
                modalImg.onerror = function() {
                    modalImg.onerror = null;
                    modalImg.style.display = 'none';
                    if (modalNoImg) modalNoImg.style.display = 'flex';
                };
                modalImg.src = url;
                modalImg.style.display = 'block';
                if (modalNoImg) modalNoImg.style.display = 'none';
            };
            mostrarImagenModal(producto.img);

            // Reset Qty según reglas del producto
            const modalQty = document.getElementById('modal-product-qty');
            const modalMin = Number(producto.minimo_cantidad) > 0 ? Number(producto.minimo_cantidad) : 1;
            const modalStep = Number(producto.paso_cantidad) > 0 ? Number(producto.paso_cantidad) : 1;
            modalQty.value = modalMin;
            modalQty.min = modalMin;
            modalQty.step = modalStep;
            modalQty.dataset.min = modalMin;
            modalQty.dataset.step = modalStep;
            modalQty.dataset.max = Number(producto.stock) || 0;

            // Combo: se permite elegir cantidad, pero se muestra el detalle de sus piezas.
            const esCombo = Number(producto.es_combo) === 1;
            const comboBox = document.getElementById('modal-combo-box');
            const comboList = document.getElementById('modal-combo-items');
            const qtyWrapper = document.querySelector('#modalProductoDetalle .modal-qty-wrapper');

            if (qtyWrapper) qtyWrapper.style.display = '';

            if (esCombo) {
                comboBox.style.display = 'block';
                comboList.innerHTML = '';

                const items = Array.isArray(producto.combo_items) ? producto.combo_items : [];
                if (!items.length) {
                    const li = document.createElement('li');
                    li.textContent = 'Sin detalle de piezas';
                    comboList.appendChild(li);
                } else {
                    items.forEach(function(it) {
                        const nombre = it.nombre != null ? it.nombre : (it.n || 'Producto');
                        const cantidad = it.cantidad != null ? it.cantidad : (it.q != null ? it.q : 1);
                        const li = document.createElement('li');
                        li.textContent = cantidad + ' × ' + nombre;
                        comboList.appendChild(li);
                    });
                }
            } else {
                comboBox.style.display = 'none';
            }

            // Update Add to Cart Button
            const btn = document.getElementById('modal-btn-add');
            btn.disabled = esCombo && Number(producto.stock) < modalMin;
            btn.dataset.addId = producto.id;
            btn.dataset.codigo = producto.codigo || '';
            btn.dataset.p_d = producto.precio_dolar_visible;
            btn.dataset.p_p = producto.precio_peso_visible ?? producto.precio_weight_visible;
            btn.dataset.p_b = producto.precio_bs_visible;

            // Category
            const categoryWrapper = document.getElementById('modal-product-category');
            const categoryText = document.getElementById('modal-category-text');
            if (producto.categorias) {
                categoryText.textContent = producto.categorias;
                categoryWrapper.style.display = 'block';
            } else {
                categoryWrapper.style.display = 'none';
            }

            // Detalles opcionales de la prenda: solo se muestran los campos llenos.
            const attrsBox = document.getElementById('modal-product-attrs');
            const descEl = document.getElementById('modal-product-description');
            const specsEl = document.getElementById('modal-product-specs');
            const variacionesBox = document.getElementById('modal-product-variaciones');
            specsEl.innerHTML = '';
            descEl.textContent = '';
            descEl.style.display = 'none';
            variacionesBox.style.display = 'none';
            attrsBox.style.display = 'none';

            let tieneDetalles = false;

            if (producto.descripcion) {
                descEl.textContent = producto.descripcion;
                descEl.style.display = 'block';
                tieneDetalles = true;
            }

            const especificaciones = [
                ['Material', producto.material],
                ['Género', producto.genero],
                ['Marca', producto.marca]
            ];
            especificaciones.forEach(function(par) {
                const valor = String(par[1] || '').trim();
                if (!valor) return;
                const fila = document.createElement('div');
                fila.className = 'modal-attr-row';
                const clave = document.createElement('span');
                clave.className = 'modal-attr-key';
                clave.textContent = par[0] + ':';
                const val = document.createElement('span');
                val.className = 'modal-attr-value';
                val.textContent = valor;
                fila.appendChild(clave);
                fila.appendChild(val);
                specsEl.appendChild(fila);
                tieneDetalles = true;
            });

            const variaciones = (Array.isArray(producto.variaciones) ? producto.variaciones : [])
                .map(function(v) {
                    return {
                        talla: String(v && v.talla || '').trim(),
                        color: String(v && v.color || '').trim(),
                        foto: String(v && v.foto || '').trim()
                    };
                })
                .filter(function(v) {
                    return v.talla || v.color;
                });
            const tallas = [];
            const colores = [];
            variaciones.forEach(function(v) {
                if (v.talla && tallas.indexOf(v.talla) === -1) tallas.push(v.talla);
                if (v.color && colores.indexOf(v.color) === -1) colores.push(v.color);
            });

            let tallaElegida = '';
            let colorElegida = '';            const marcarVariacion = function() {
                // Un chip solo es válido si existe una variación con la otra mitad elegida.
                document.querySelectorAll('#modal-colores-chips .modal-attr-chip').forEach(function(chip) {
                    chip.disabled = !!tallaElegida && !variaciones.some(function(v) {
                        return v.talla === tallaElegida && v.color === chip.dataset.valor;
                    });
                });
                document.querySelectorAll('#modal-tallas-chips .modal-attr-chip').forEach(function(chip) {
                    chip.disabled = !!colorElegida && !variaciones.some(function(v) {
                        return v.color === colorElegida && v.talla === chip.dataset.valor;
                    });
                });

                const partes = [];
                if (tallaElegida) partes.push(tallaElegida);
                if (colorElegida) partes.push(colorElegida);
                const elegida = partes.join(' · ');

                document.querySelectorAll('#modal-tallas-chips .modal-attr-chip').forEach(function(chip) {
                    chip.classList.toggle('is-selected', chip.dataset.valor === tallaElegida);
                });
                document.querySelectorAll('#modal-colores-chips .modal-attr-chip').forEach(function(chip) {
                    chip.classList.toggle('is-selected', chip.dataset.valor === colorElegida);
                });
                document.querySelectorAll('#modal-tallas-chips .modal-attr-chip, #modal-colores-chips .modal-attr-chip').forEach(function(chip) {
                    chip.setAttribute('aria-pressed', chip.classList.contains('is-selected') ? 'true' : 'false');
                });

                // La foto de la variación solo aplica si coincide con lo elegido.
                const coincidencia = elegida
                    ? variaciones.find(function(v) {
                        return (!tallaElegida || v.talla === tallaElegida) &&
                            (!colorElegida || v.color === colorElegida);
                    })
                    : null;
                mostrarImagenModal((coincidencia && coincidencia.foto) || producto.img);

                // Solo se puede agregar cuando cada grupo con opciones tiene una elegida.
                const completo = (!tallas.length || tallaElegida) && (!colores.length || colorElegida);
                btn.dataset.variante = completo ? elegida : '';
                btn.dataset.requiereVariante = variaciones.length ? '1' : '0';
            };

            const crearChips = function(contenedorId, grupoId, valores, grupo) {
                const cont = document.getElementById(contenedorId);
                const contenedorGrupo = document.getElementById(grupoId);
                cont.innerHTML = '';
                if (!valores.length) {
                    contenedorGrupo.style.display = 'none';
                    return;
                }
                valores.forEach(function(valor) {
                    const chip = document.createElement('button');
                    chip.type = 'button';
                    chip.className = 'modal-attr-chip';
                    chip.dataset.valor = valor;
                    chip.textContent = valor;
                    chip.setAttribute('aria-pressed', 'false');
                    chip.addEventListener('click', function() {
                        if (grupo === 'talla') {
                            tallaElegida = tallaElegida === valor ? '' : valor;
                        } else {
                            colorElegida = colorElegida === valor ? '' : valor;
                        }
                        marcarVariacion();
                    });
                    cont.appendChild(chip);
                });
                contenedorGrupo.style.display = 'block';
                tieneDetalles = true;
            };
            crearChips('modal-tallas-chips', 'modal-variaciones-tallas', tallas, 'talla');
            crearChips('modal-colores-chips', 'modal-variaciones-colores', colores, 'color');

            if (tallas.length || colores.length) {
                variacionesBox.style.display = 'block';
            }
            if (tallas.length === 1) tallaElegida = tallas[0];
            if (colores.length === 1) colorElegida = colores[0];
            marcarVariacion();
            if (tieneDetalles) {
                attrsBox.style.display = 'block';
            }

            // Show Modal
            const modal = new bootstrap.Modal(document.getElementById('modalProductoDetalle'));
            modal.show();
        }

        function changeModalQty(delta) {
            const input = document.getElementById('modal-product-qty');
            const step = parseFloat(input.dataset.step) || 1;
            const min = parseFloat(input.dataset.min) || step;
            const max = parseFloat(input.dataset.max) || 0;
            let val = parseFloat(input.value) || min;
            val = Math.round((val + delta * step) * 10) / 10;
            if (val < min) val = min;

            if (max === 0) {
                input.value = min;
                return;
            }
            if (val > max) {
                const minT = Math.round(min * 10);
                const stepT = Math.round(step * 10);
                const maxT = Math.round(max * 10);
                const saltos = Math.floor((maxT - minT) / stepT);
                val = saltos >= 0 ? (minT + saltos * stepT) / 10 : min;
            }
            input.value = val;
        }


        // Intersection Observer
        const observer = new IntersectionObserver((entries) => {
            if (entries[0].isIntersecting) {

                cargarMasProductos();
            }
        }, {
            rootMargin: "200px"
        });

        observer.observe(sentinel);







        function cantidadValidaRegla(qty, min, step) {
            const qT = Math.round((Number(qty) || 0) * 10);
            const mT = Math.round((Number(min) || 1) * 10);
            const sT = Math.round((Number(step) || 1) * 10);
            return sT > 0 && qT >= mT && ((qT - mT) % sT) === 0;
        }

        // Helper for quantity buttons
        window.changeQty = function(btn, delta, max = null) {
            const input = btn.parentNode.querySelector('input');
            const step = parseFloat(input.dataset.step) || 1;
            const minVal = parseFloat(input.dataset.min) || step;
            let val = parseFloat(input.value);
            if (isNaN(val)) val = minVal;
            if (max != null && Number(max) === 0) {
                input.value = minVal;
                return;
            }
            val = Math.round((val + delta * step) * 10) / 10;
            if (val < minVal) val = minVal;
            if (max != null && max > 0 && val > max) {
                const minT = Math.round(minVal * 10);
                const stepT = Math.round(step * 10);
                const maxT = Math.round(max * 10);
                const saltos = Math.floor((maxT - minT) / stepT);
                val = saltos >= 0 ? (minT + saltos * stepT) / 10 : minVal;
            }
            input.value = val;
        };

        var total_pesos = 0;
        var total_dolares = 0;
        var total_bolivares = 0;

        function confirmarVenta(tipo = 'venta') {
            if (!carritoActivo || Object.keys(carritoActivo).length === 0) {
                return false;
            }
            $('button').blur();
            procesarPedido(6, 1)
        }

        document.addEventListener('click', function(event) {
            const btn = event.target.closest('.btn-add-to-car');
            if (btn) {
                let id_p = btn.getAttribute('data-add-id');
                let dolarventa_p = btn.getAttribute('data-P_D')
                let pesoventa_p = btn.getAttribute('data-P_P')
                let bolivarventa_p = btn.getAttribute('data-P_B')

                $('#search, #search-mobile').val('')
                $("#search-results, #search-results-mobile").removeClass('show');
                addtocarJS(id_p, dolarventa_p, pesoventa_p, bolivarventa_p, null, null, btn);
            }
        });

        // * IndexedBD //
        const db = new Dexie("POS_DB");

        db.version(2).stores({
            carritoActivo: 'id',
            carritosVenta: 'id',
            carritosReservados: 'id',
            cart_meta: 'id'
        });

        // Si el navegador ya tiene un POS_DB en una versión mayor (otra app u otra
        // build del mismo origen), toda consulta falla con VersionError: se recrea
        // el carrito local una vez en vez de dejar la tienda sin carrito.
        async function abrirDbCarrito() {
            try {
                await db.open();
            } catch (err) {
                if (err.name !== 'VersionError') throw err;
                await Dexie.delete('POS_DB');
                await db.open();
            }
        }
        // * IndexedBD //

        var carritoActivo = {};

        // Listen for Modal Add to Cart
        document.getElementById('modal-btn-add').addEventListener('click', function() {
            const btnMod = this;
            const id = btnMod.dataset.addId;
            const qty = document.getElementById('modal-product-qty').value;
            const variante = (btnMod.dataset.variante || '').trim();

            if (!id) return;
            if (btnMod.dataset.requiereVariante === '1' && !variante) {
                Notiflix.Notify.warning('Elige una talla o color antes de agregar.');
                return;
            }

            addtocarJS(
                id,
                btnMod.dataset.p_d,
                btnMod.dataset.p_p,
                btnMod.dataset.p_b,
                null,
                qty,
                btnMod,
                variante
            );

            bootstrap.Modal.getInstance(document.getElementById('modalProductoDetalle')).hide();
        });

        async function updateCartTimestamp() {
            await db.cart_meta.put({
                id: 'last_updated',
                timestamp: Date.now()
            });
        }

        async function checkCartExpiration() {
            const meta = await db.cart_meta.get('last_updated');
            if (meta) {
                const now = Date.now();
                const diff = now - meta.timestamp;
                const limit = 20 * 60 * 1000; // 20 minutes in ms

                if (diff > limit) {
                    await db.carritoActivo.clear();
                    await db.cart_meta.delete('last_updated');
                    return true; // Expired
                }
            }
            return false;
        }

        // Cargar carrito activo desde IndexedDB al iniciar
        (async function cargarCarritoInicial() {
            await abrirDbCarrito();
            await checkCartExpiration();

            // Show skeletons ONLY if grid is empty to avoid race condition
            if (productsGrid.children.length === 0) {
                showSkeletons();
            }

            const items = await db.carritoActivo.toArray();
            carritoActivo = items.reduce((obj, item) => {
                obj[item.id] = item;
                return obj;
            }, {});
            actualizarCarritoJs();

            // Trigger load if not already loading
            if (!isLoading) {
                cargarMasProductos();
            }
        })();

        async function actualizarCarritoActivo() {
            const items = await db.carritoActivo.toArray();
            carritoActivo = items.reduce((obj, item) => {
                obj[item.id] = item;
                return obj;
            }, {});
            actualizarCarritoJs();
        }




        /* Actualizar ubicacion */
        let mapUbicacion, markerUbicacion, geojsonLayer;
        const freeDeliveryComs = ["JOSE ANTONIO PAEZ", "LA FLORIDA", "CHAPARRALITO", "EL POLIGONO", "URB EL CAICET", "URB AV DEL EJERCITO", "SIMON BOLIVAR", "CARINAGUITA", "JOSE MARIA VARGAS", "LA PAILA", "LOS CAJONES DE SAN ENRIQUE", "SAN ENRIQUE CENTRO", "EL BOSQUE SAN ENRIQUE", "EL BAJO DE SAN ENRIQUE"];
        // El GeoJSON muestra "Comunidad - Puerto Ayacucho Edo Amazonas"; para
        // comparar las zonas de delivery gratis se usa solo el nombre base.
        const comunidadBase = (nombre) => String(nombre || '').replace(/\s*-\s*Puerto Ayacucho Edo Amazonas$/i, '').toUpperCase();

        // --- CONFIGURACIÓN DE GEOCERCA ---
        const GEOFENCE_CENTER = [5.653802, -67.605304];
        const GEOFENCE_RADIUS = 6500; // 6.5 kilómetros en metros
        let geofenceCircle = null;

        function isWithinPerimeter(lat, lng) {
            if (!lat || !lng) return false;
            const center = L.latLng(GEOFENCE_CENTER);
            const target = L.latLng(lat, lng);
            return center.distanceTo(target) <= GEOFENCE_RADIUS;
        }

        async function actualizarUbicacion() {
            const el = document.getElementById('modalGestionUbicacion');
            const modal = bootstrap.Modal.getOrCreateInstance(el);
            modal.show();

            // Siempre mostrar la lista al abrir
            regresarALista();

            // Cargar direcciones
            try {
                const res = await fetch('api/perfil_data.php');
                const data = await res.json();
                if (data.success) {
                    renderListaUbicaciones(data.addresses);
                }
            } catch (e) {
                console.error("Error cargando direcciones:", e);
            }

            // Inicializar mapa si no existe
            if (!mapUbicacion) {
                setTimeout(() => {
                    mapUbicacion = L.map('map-gestion').setView(GEOFENCE_CENTER, 13);
                    L.tileLayer('https://{s}.google.com/vt/lyrs=s,h&x={x}&y={y}&z={z}', {
                        subdomains: ['mt0', 'mt1', 'mt2', 'mt3'],
                        maxZoom: 20
                    }).addTo(mapUbicacion);

                    // Dibujar Círculo de Perímetro (Geocerca)
                    geofenceCircle = L.circle(GEOFENCE_CENTER, {
                        color: '#198754', // Verde Bootstrap
                        fillColor: '#25ca7dff',
                        fillOpacity: 0.1,
                        radius: GEOFENCE_RADIUS,
                        weight: 2,
                        dashArray: '5, 10',
                        interactive: false
                    }).addTo(mapUbicacion);

                    let allCommunitiesNames = [];
                    fetch('assets/js/comunidades.geojson')
                        .then(r => r.json())
                        .then(geoData => {
                            allCommunitiesNames = geoData.features.map(f => f.properties.NAME).sort();

                            geojsonLayer = L.geoJSON(geoData, {
                                style: function(feature) {
                                    const isFree = freeDeliveryComs.includes(comunidadBase(feature.properties.NAME));
                                    return {
                                        color: isFree ? "#198754" : "#bfd8ffff", // Verde si es gratis, Azul si es pago
                                        weight: 2,
                                        fillOpacity: 0.1
                                    };
                                }
                            }).addTo(mapUbicacion);
                        });

                    // Intentar obtener geolocalización del navegador
                    if ("geolocation" in navigator) {
                        navigator.geolocation.getCurrentPosition(
                            (position) => {
                                const lat = position.coords.latitude;
                                const lng = position.coords.longitude;

                                if (isWithinPerimeter(lat, lng)) {
                                    // Actualizar mapa y marcador si está dentro
                                    mapUbicacion.setView([lat, lng], 18);

                                    if (markerUbicacion) mapUbicacion.removeLayer(markerUbicacion);
                                    markerUbicacion = L.marker([lat, lng]).addTo(mapUbicacion);

                                    document.getElementById('loc-lat').value = lat;
                                    document.getElementById('loc-lng').value = lng;

                                    Notiflix.Notify.success('Ubicación detectada exitosamente');
                                } else {
                                    mapUbicacion.setView(GEOFENCE_CENTER, 14);
                                }
                            },
                            (error) => {
                                console.warn('Error de geolocalización:', error.message);
                            }, {
                                enableHighAccuracy: true,
                                timeout: 5000,
                                maximumAge: 0
                            }
                        );
                    }

                    mapUbicacion.on('click', function(e) {
                        if (!isWithinPerimeter(e.latlng.lat, e.latlng.lng)) {
                            Notiflix.Notify.failure('La ubicación seleccionada está fuera de nuestra zona de entrega.');
                            mapUbicacion.panTo(GEOFENCE_CENTER);
                            return;
                        }

                        const results = leafletPip.pointInLayer(e.latlng, geojsonLayer);
                        if (results.length > 0) {
                            const comName = results[0].feature.properties.NAME;
                            const isFree = freeDeliveryComs.includes(comunidadBase(comName));

                            document.getElementById('loc-comunidad').value = comName;
                            document.getElementById('loc-comunidad-input').value = comName;
                            document.getElementById('loc-delivery-gratis').value = isFree ? 1 : 0;

                            if (isFree) {
                                Notiflix.Notify.success('¡Excelente! Esta zona cuenta con delivery GRATIS.');
                            } else {
                                Notiflix.Notify.info('Zona seleccionada: Entrega disponible con cargo de $2.');
                            }

                            if (markerUbicacion) mapUbicacion.removeLayer(markerUbicacion);
                            markerUbicacion = L.marker(e.latlng).addTo(mapUbicacion);
                            document.getElementById('loc-lat').value = e.latlng.lat;
                            document.getElementById('loc-lng').value = e.latlng.lng;
                        } else {
                            Notiflix.Notify.warning('Por favor selecciona una ubicación sobre una de las comunidades marcadas.');
                        }
                    });

                    // --- LOGICA BUSQUEDA DE COMUNIDADES ---
                    const inputCom = document.getElementById('loc-comunidad-input');
                    const resultsDiv = document.getElementById('loc-community-results');

                    inputCom.addEventListener('input', (e) => {
                        const query = e.target.value.toLowerCase();
                        if (query.length < 2) {
                            resultsDiv.style.display = 'none';
                            return;
                        }

                        // Filtrar todas las comunidades
                        const matches = allCommunitiesNames.filter(c => c.toLowerCase().includes(query));

                        if (matches.length > 0) {
                            let html = '';
                            matches.forEach(m => {
                                html += `<div class="community-item" onclick="seleccionarComunidadGestion('${m}')">${m}</div>`;
                            });
                            resultsDiv.innerHTML = html;
                            resultsDiv.style.display = 'block';
                        } else {
                            resultsDiv.style.display = 'none';
                        }
                    });

                    document.addEventListener('click', (e) => {
                        if (inputCom && resultsDiv && !inputCom.contains(e.target) && !resultsDiv.contains(e.target)) {
                            resultsDiv.style.display = 'none';
                        }
                    });

                    window.seleccionarComunidadGestion = function(name) {
                        inputCom.value = name;
                        document.getElementById('loc-comunidad').value = name;
                        const isFree = freeDeliveryComs.includes(comunidadBase(name));
                        document.getElementById('loc-delivery-gratis').value = isFree ? 1 : 0;
                        resultsDiv.style.display = 'none';

                        if (isFree) {
                            Notiflix.Notify.success('¡Excelente! Esta zona cuenta con delivery GRATIS.');
                        } else {
                            Notiflix.Notify.info('Zona seleccionada: Entrega disponible con cargo de $2.');
                        }

                        // Zoom al polígono si existe
                        if (geojsonLayer) {
                            geojsonLayer.eachLayer(layer => {
                                if (layer.feature.properties.NAME.toUpperCase() === name.toUpperCase()) {
                                    mapUbicacion.fitBounds(layer.getBounds(), {
                                        padding: [20, 20]
                                    });
                                }
                            });
                        }
                    };
                }, 500);
            }
        }

        function renderListaUbicaciones(addresses) {
            const container = document.getElementById('lista-ubicaciones-user');
            container.innerHTML = '';

            if (addresses.length === 0) {
                container.innerHTML = '<div class="p-3 text-center text-muted">No tienes ubicaciones guardadas.</div>';
                return;
            }

            addresses.forEach(addr => {
                const div = document.createElement('div');
                div.className = 'list-group-item list-group-item-action d-flex justify-content-between align-items-center';
                div.innerHTML = `
                    <div class="flex-grow-1">
                        <div class="fw-bold text-uppercase small text-success">${addr.nombre_receptor || 'Sin nombre'}</div>
                        <div class="small fw-semibold text-dark">${addr.direccion}</div>
                        <small class="text-muted d-block">${addr.comunidad || 'Sin comunidad'}</small>
                        <small class="fw-bold d-block ${addr.delivery_gratis_confirmado == 1 ? 'text-success' : 'text-primary'}" style="font-size: 0.75rem;">
                            <i class="bi bi-truck me-1"></i>${addr.delivery_gratis_confirmado == 1 ? 'DELIVERY GRATIS' : 'DELIVERY $2'}
                        </small>
                    </div>
                    <button class="btn btn-sm btn-success rounded-pill px-3" onclick='editarUbicacion(${JSON.stringify(addr)})'>Actualizar</button>
                `;
                container.appendChild(div);
            });
        }

        window.editarUbicacion = function(addr) {
            document.getElementById('loc-form').reset();
            document.getElementById('loc-form-title').innerText = 'Actualizar Ubicación';
            document.getElementById('loc-id').value = addr.id;
            document.getElementById('loc-nombre').value = addr.nombre_receptor || DEFAULT_RECEPTOR;
            document.getElementById('loc-telefono').value = addr.telefono || DEFAULT_TELEFONO;
            document.getElementById('loc-comunidad-input').value = addr.comunidad || '';
            document.getElementById('loc-direccion').value = addr.direccion;
            document.getElementById('loc-referencia').value = addr.referencia || '';
            document.getElementById('loc-comunidad').value = addr.comunidad || '';
            document.getElementById('loc-lat').value = addr.lat;
            document.getElementById('loc-lng').value = addr.lng;
            document.getElementById('loc-delivery-gratis').value = addr.delivery_gratis_confirmado || 0;

            // Ocultar sección de datos exactos si es actualización
            const soloNuevo = document.getElementById('solo_nuevo_registro');
            if (soloNuevo) soloNuevo.classList.add('d-none');

            // --- VALIDACION AUTOMATICA PARA DELIVERY GRATIS ---
            const notifGratis = document.getElementById('notif-delivery-gratis');
            if (notifGratis) notifGratis.classList.add('d-none');

            if (addr.lat && addr.lng && geojsonLayer) {
                const results = leafletPip.pointInLayer([addr.lng, addr.lat], geojsonLayer); // Nota: LeafletPip usa [lng, lat]
                if (results.length > 0) {
                    const comName = results[0].feature.properties.NAME;
                    const isFree = freeDeliveryComs.includes(comunidadBase(comName));
                    document.getElementById('loc-comunidad').value = comName;
                    document.getElementById('loc-comunidad-input').value = comName;
                    document.getElementById('loc-delivery-gratis').value = isFree ? 1 : 0;
                    if (notifGratis && isFree) notifGratis.classList.remove('d-none');
                } else {
                    document.getElementById('loc-delivery-gratis').value = 0; // Asegurar 0 si está fuera
                }
            }

            if (markerUbicacion) mapUbicacion.removeLayer(markerUbicacion);
            const latlng = [addr.lat, addr.lng];
            markerUbicacion = L.marker(latlng).addTo(mapUbicacion);
            mapUbicacion.setView(latlng, 16);

            document.getElementById('view-lista-ubicaciones').classList.add('d-none');
            document.getElementById('view-form-ubicacion').classList.remove('d-none');

            // Fix gray map issue
            setTimeout(() => {

                mapUbicacion.invalidateSize();
                mapUbicacion.setView(latlng, 16);
            }, 200);
        };

        window.mostrarFormNuevaUbicacion = function() {
            document.getElementById('loc-form').reset();
            document.getElementById('loc-comunidad-input').value = '';
            document.getElementById('loc-form-title').innerText = 'Agregar Nueva Ubicación';
            document.getElementById('loc-id').value = '';
            document.getElementById('loc-nombre').value = DEFAULT_RECEPTOR;
            document.getElementById('loc-telefono').value = DEFAULT_TELEFONO;

            // Mostrar sección de datos exactos si es nuevo registro
            const soloNuevo = document.getElementById('solo_nuevo_registro');
            if (soloNuevo) soloNuevo.classList.remove('d-none');

            // Resetear notificación de delivery gratis
            const notifGratis = document.getElementById('notif-delivery-gratis');
            if (notifGratis) notifGratis.classList.add('d-none');
            if (markerUbicacion) mapUbicacion.removeLayer(markerUbicacion);

            document.getElementById('view-lista-ubicaciones').classList.add('d-none');
            document.getElementById('view-form-ubicacion').classList.remove('d-none');

            // Fix gray map issue
            setTimeout(() => {
                mapUbicacion.invalidateSize();
            }, 200);
        };

        window.regresarALista = function() {
            document.getElementById('view-form-ubicacion').classList.add('d-none');
            document.getElementById('view-lista-ubicaciones').classList.remove('d-none');

            const notifGratis = document.getElementById('notif-delivery-gratis');
            if (notifGratis) notifGratis.classList.add('d-none');
        };

        window.guardarGestionUbicacion = async function() {
            const payload = {
                id: document.getElementById('loc-id').value,
                nombre_receptor: document.getElementById('loc-nombre').value,
                telefono: document.getElementById('loc-telefono').value,
                direccion: document.getElementById('loc-direccion').value,
                referencia: document.getElementById('loc-referencia').value,
                lat: document.getElementById('loc-lat').value,
                lng: document.getElementById('loc-lng').value,
                comunidad: document.getElementById('loc-comunidad').value,
                delivery_gratis_confirmado: document.getElementById('loc-delivery-gratis').value
            };

            if (!payload.direccion || !payload.lat) {
                Notiflix.Notify.failure('Por favor completa todos los datos y selecciona en el mapa.');
                return;
            }

            Notiflix.Loading.pulse('Guardando...');


            const res = await fetch('api/update_location.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(payload)
            });
            let data = await res.text();


            try {
                data = JSON.parse(data);

                Notiflix.Loading.remove();

                if (data.success) {
                    Notiflix.Notify.success(data.message);
                    bootstrap.Modal.getInstance(document.getElementById('modalGestionUbicacion')).hide();
                    // Opcional: recargar vista o datos si es necesario
                } else {
                    Notiflix.Notify.failure(data.message);
                }
            } catch (e) {
                Notiflix.Loading.remove();
                Notiflix.Notify.failure('Error en el servidor');
            }
        };

        $(document).ready(function() {
            $(document).on('click', '#btn-actualizar-ubicacion', function() {
                actualizarUbicacion();
            });
        });




        let toastTimeout;

        function showToastCart(message = 'Agregado al carrito') {
            const toast = document.getElementById('toast-cart');
            const text = toast.querySelector('.toast-text');

            text.textContent = message;

            clearTimeout(toastTimeout);

            // Reset
            toast.classList.remove('expand', 'show');

            // Paso 1: mostrar icono
            setTimeout(() => {
                toast.classList.add('show');
            }, 10);

            // Paso 2: expandir
            setTimeout(() => {
                toast.classList.add('expand');
            }, 300);

            // Paso 3: ocultar
            toastTimeout = setTimeout(() => {
                toast.classList.remove('expand');
                setTimeout(() => {
                    toast.classList.remove('show');
                }, 300);
            }, 2800);
        }

        async function verificarStock(id, cantidad) {
            // Mostrar Loader global o especifico
            Notiflix.Loading.standard('Verificando disponibilidad...');

            try {
                const t_slug = (typeof tienda_slug_js !== "undefined") ? tienda_slug_js : "";
                const res = await fetch(`api/check_stock.php?id=${id}&cantidad=${cantidad}&tienda_slug=${t_slug}`);
                const data = await res.json();

                Notiflix.Loading.remove();

                if (data.success) {
                    return {
                        'result': true,
                        'message': 'Disponible'
                    };
                } else {
                    return {
                        'result': false,
                        'message': 'No hay stock suficiente'
                    };
                }
            } catch (e) {
                Notiflix.Loading.remove();
                return {
                    'result': false,
                    'message': 'Problemas de internet, intente nuevamente'
                }; // Asumir no disponible si hay error de red para seguridad
            }
        }

        async function addtocarJS(id, dolarventa_p, pesoventa_p, bolivarventa_p, mayor, cantidad_scann = null, btnElement = null, variante = null) {
            let inputCantidad = null;
            if (btnElement) {
                const contenedor = btnElement.closest('.product-card, .list-group-item, .mkt-hero-results-item');
                if (contenedor) {
                    inputCantidad = contenedor.querySelector(`input[data-cantidad-id="${id}"]`);
                }
            }
            if (!inputCantidad) {
                inputCantidad = document.querySelector(`input[data-cantidad-id="${id}"]`);
            }
            const idStr = id.toString();
            const producto = productos_por_id[idStr] || productos_por_id[id];
            if (!producto) {
                console.error(`Producto con ID ${id} no encontrado.`);
                return;
            }

            // Con variaciones hay que elegir talla/color en el modal antes de agregar.
            if (!String(variante || '').trim() && Array.isArray(producto.variaciones) && producto.variaciones.length) {
                openProductModal(idStr);
                return;
            }

            const minRule = Number(producto.minimo_cantidad) > 0 ? Number(producto.minimo_cantidad) : 1;
            const stepRule = Number(producto.paso_cantidad) > 0 ? Number(producto.paso_cantidad) : 1;

            // Determine quantity to check (New + Existing in Cart)
            let newQty = inputCantidad ? parseFloat(inputCantidad.value) : minRule;
            if (cantidad_scann != null) newQty = parseFloat(cantidad_scann);

            let currentInCart = 0;
            if (carritoActivo[idStr]) {
                currentInCart = carritoActivo[idStr].qty;
            }

            const totalQtyToCheck = newQty + currentInCart;
            if (!cantidadValidaRegla(totalQtyToCheck, minRule, stepRule)) {
                Notiflix.Notify.warning('La cantidad total no cumple la regla de venta de este producto.');
                return;
            }

            const disponible = await verificarStock(id, totalQtyToCheck);
            if (!disponible['result']) {
                Notiflix.Notify.failure(disponible['message']);
                return;

            }

            if (btnElement) {
                const $btn = $(btnElement);
                const $cart = $('#cartDropdown');

                $btn.addClass('sendtocart');
                setTimeout(function() {
                    $btn.removeClass('sendtocart');
                    $cart.addClass('shake');
                    setTimeout(function() {
                        $cart.removeClass('shake');
                    }, 500);
                }, 1000);
            }

            let cant = inputCantidad ? parseFloat(inputCantidad.value) : 1;
            if (cantidad_scann != null) cant = parseFloat(cantidad_scann);

            if (isNaN(cant) || cant <= 0) {
                Notiflix.Notify.warning('Cantidad inválida. Debe ser un número mayor a 0.');
                return;
            }

            if (inputCantidad) inputCantidad.value = minRule;

            const idPedido = idStr;

            // El precio viene del atributo del botón; si falta, se usa el del producto.
            const precioNumerico = (valor, respaldo) => {
                const n = parseFloat(valor);
                return Number.isFinite(n) ? n : (parseFloat(respaldo) || 0);
            };
            const precioDolar = precioNumerico(dolarventa_p, producto.precio_dolar_visible);
            const precioPeso = precioNumerico(pesoventa_p, producto.precio_peso_visible ?? producto.precio_weight_visible);
            const precioBolivar = precioNumerico(bolivarventa_p, producto.precio_bs_visible);

            // shortcut: una variante por producto en el carrito (la clave sigue siendo el id);
            // si se necesita comprar dos variantes a la vez, separar la clave por talla/color.
            const varianteLimpia = String(variante || '').trim();

            if (carritoActivo[idPedido]) {
                carritoActivo[idPedido].qty += cant;
                carritoActivo[idPedido].price = precioDolar;
                carritoActivo[idPedido].pricePeso = precioPeso;
                carritoActivo[idPedido].priceBolivar = precioBolivar;
                if (varianteLimpia) carritoActivo[idPedido].variante = varianteLimpia;
                // Actualizar por si acaso (items viejos o búsqueda incompleta)
                carritoActivo[idPedido].id_sucursal = producto.id_sucursal;
                carritoActivo[idPedido].bss_id = producto.bss_id;
                if (producto.img) carritoActivo[idPedido].img = producto.img;
            } else {
                carritoActivo[idPedido] = {
                    id: idPedido,
                    name: producto.nombre,
                    img: producto.img || '',
                    price_C: parseFloat(producto.precio_costo),
                    price_C_Bs: parseFloat(producto.precio_costo_bs),
                    price: precioDolar,
                    pricePeso: precioPeso,
                    priceBolivar: precioBolivar,
                    qty: cant,
                    mayor: producto.mayor,
                    cantidadPaca: String(producto.mayor) === '1' ? (producto.cantidadPaca || 1) : 1,
                    minimo_cantidad: minRule,
                    paso_cantidad: stepRule,
                    priceCosto: parseFloat(producto.precio_costo),
                    bss_id: producto.bss_id,
                    id_sucursal: producto.id_sucursal,
                    tienda_nombre: producto.tienda_nombre || producto.sucursal || 'Tienda',
                    variante: varianteLimpia
                };
            }


            if (carritoActivo[idPedido].qty == 0) {
                await db.carritoActivo.delete(idPedido);
            } else {
                await db.carritoActivo.put(carritoActivo[idPedido]);
            }
            await updateCartTimestamp();
            showToastCart()
            actualizarCarritoJs();
        }

        async function actualizarCarritoJs() {
            total_pesos = total_dolares = total_bolivares = 0;
            const items = Object.values(carritoActivo);

            const cartItems = $("#cart-items");
            const cartFooter = $("#cart-footer");
            const cartCount = $("#cart-count");
            const cartItemsMobile = $(".cart-items-mobile");
            const cartFooterMobile = $(".cart-footer-mobile");
            const cartCountMobile = $(".cart-count-mobile");

            if (items.length > 0) {
                const esc = value => String(value == null ? '' : value).replace(/[&<>"']/g, c => ({
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#39;'
                } [c]));

                let html = '';
                // Agrupar por tienda
                let grouped = {};
                items.forEach(element => {
                    let key = element.tienda_nombre || 'Tienda';
                    if (!grouped[key]) grouped[key] = [];
                    grouped[key].push(element);
                });

                for (let tienda in grouped) {
                    html += `
                        <div class="store-cart-group">
                            <h6>
                                <i class="bi bi-shop"></i> ${esc(tienda)}
                            </h6>
                            <div class="store-items">
                    `;
                    grouped[tienda].forEach(element => {
                        let subtotalBolivar = recortarADosDecimales(element.priceBolivar * element.qty);
                        let subtotalDolar = recortarADosDecimales(element.price * element.qty);
                        const prod = productos_por_id[element.id] || {};
                        const img = element.img || prod.img || '';
                        const qty = Number(element.qty) || 1;

                        html += `
                            <div class="cart-item">
                                <div class="cart-item-thumb ${img ? '' : 'no-img'}">
                                    ${img ? `<img src="${esc(img)}" alt="" loading="lazy" onerror="this.style.display='none'; this.nextElementSibling.style.display='block';">` : ''}
                                    <i class="bi bi-box-seam"></i>
                                </div>
                                <div class="cart-item-info">
                                    <div class="cart-item-top">
                                        <div>
                                            <div class="cart-item-title">${esc(element.name)}</div>
                                            ${element.variante ? `<div class="cart-item-variant">${esc(element.variante)}</div>` : ''}
                                        </div>
                                        <button class="btn-remove-item" onclick="quitarProductoJs('${esc(element.id)}')" title="Eliminar" aria-label="Eliminar ${esc(element.name)}">
                                            <i class="bi bi-trash3"></i>
                                        </button>
                                    </div>
                                    <div class="cart-item-bottom">
                                        <div class="cart-item-qty">
                                            <button class="cart-qty-btn" onclick="cambiarCantidadCarrito('${esc(element.id)}', -1)" aria-label="Quitar una unidad"><i class="bi bi-dash"></i></button>
                                            <span class="cart-qty-value">${qty}</span>
                                            <button class="cart-qty-btn" onclick="cambiarCantidadCarrito('${esc(element.id)}', 1)" aria-label="Agregar una unidad"><i class="bi bi-plus"></i></button>
                                        </div>
                                        <div class="cart-item-price">$${formatNumber(subtotalDolar)}</div>
                                    </div>
                                </div>
                            </div>
                        `;
                        total_dolares = recortarADosDecimales(total_dolares + subtotalDolar);
                        total_bolivares = recortarADosDecimales(total_bolivares + subtotalBolivar);
                    });
                    html += `</div></div>`;
                }

                cartItems.html(html);
                cartItemsMobile.html(html);
                total_pesos = Math.round(total_pesos);

                $("#cart-total-dolar, .cart-total-dolar-mobile").text(`$${formatNumber(recortarADosDecimales(total_dolares))}`);
                $("#cart-total-bs, .cart-total-bs-mobile").text(`Bs ${formatNumber(recortarADosDecimales(total_bolivares))}`);
                $("#cart-modal-count").text(items.length === 1 ? '1 producto' : items.length + ' productos');

                cartFooter.show();
                cartFooterMobile.show();
                cartCount.text(items.length);
                cartCountMobile.text(items.length);
            } else {
                const emptyHtml = `
                    <div class="cart-empty-state animate-fade-in">
                        <div class="empty-icon">
                            <i class="bi bi-bag"></i>
                        </div>
                        <h6>Tu carrito está vacío</h6>
                        <p>Agrega productos para comenzar</p>
                        <button type="button" class="cart-empty-cta" data-bs-dismiss="modal"
                            onclick="document.getElementById('productos')?.scrollIntoView({behavior:'smooth'})">
                            <i class="bi bi-arrow-down" aria-hidden="true"></i> Explorar productos
                        </button>
                    </div>
                `;
                cartItems.html(emptyHtml);
                cartItemsMobile.html(emptyHtml);
                cartFooter.hide();
                cartFooterMobile.hide();
                cartCount.text('0');
                cartCountMobile.text('0');
                $("#cart-modal-count").text('0 productos');
            }
        }

        async function quitarProductoJs(id) {
            await deleteFromIndexedDB('carritoActivo', id);
            await updateCartTimestamp();
            await actualizarCarritoActivo()
        }

        async function cambiarCantidadCarrito(id, delta) {
            const item = carritoActivo[id];
            if (!item) return;

            const step = Number(item.paso_cantidad) > 0 ? Number(item.paso_cantidad) : 1;
            const min = Number(item.minimo_cantidad) > 0 ? Number(item.minimo_cantidad) : 1;
            let qty = Number(item.qty) + delta * step;
            if (!Number.isFinite(qty) || qty < min) qty = min;

            item.qty = Math.round(qty * 100) / 100;
            try {
                await db.carritoActivo.put(item);
                await updateCartTimestamp();
                await actualizarCarritoActivo();
            } catch (e) {
                console.warn('No se pudo actualizar la cantidad del carrito', e);
            }
        }

        async function vaciarCarritoJs() {
            Notiflix.Confirm.show(
                'Vaciar Carrito',
                '¿Estás seguro de que deseas vaciar el carrito?',
                'Sí, vaciar',
                'Cancelar',
                async () => {
                    carritoActivo = {};
                    await db.carritoActivo.clear();
                    await db.cart_meta.delete('last_updated');
                    actualizarCarritoJs();
                    Notiflix.Notify.success('Carrito vaciado');
                }
            );
        }

        // ======================
        // FORMATEO DE NÚMEROS
        // ======================
        function formatNumber(num) {
            return parseFloat(num).toLocaleString('es-VE', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        }

        function formatPeso(num) {
            return Math.round(parseFloat(num));
        }

        function formatearMiles(num) {
            return parseFloat(num).toLocaleString('es-VE');
        }

        function recortarADosDecimales(num) {
            return Math.floor(Math.round(parseFloat(num) * 1e6) / 1e4) / 100;
        }

        // ======================
        // PROCESAR PEDIDO (VENTA)
        // ======================
        async function procesarPedido(metodoPago, despacho, nombreC = null) {
            if (!carritoActivo || Object.keys(carritoActivo).length === 0) {
                console.warn("No hay carrito activo para procesar.");
                return false;
            }

            const idPedido = String(Date.now());;
            const datosCliente = {
                nombre: nombreC || "",
                cedula: "",
                telefono: ""
            };

            try {
                // Separar el carrito en multiples carritos (uno por bss_id)
                let carritosPorEmpresa = {};
                for (let k in carritoActivo) {
                    if (carritoActivo.hasOwnProperty(k)) {
                        let prod = carritoActivo[k];
                        let bss = prod.bss_id || 'default';
                        if (!carritosPorEmpresa[bss]) {
                            carritosPorEmpresa[bss] = {
                                id: idPedido + '-' + bss,
                                metodoPago,
                                despacho,
                                valorFinalVenta: 0,
                                valorFinalBs: 0,
                                valorFinalCop: 0,
                                datosCliente,
                                productos: {}
                            };
                        }
                        carritosPorEmpresa[bss].productos[k] = prod;
                        carritosPorEmpresa[bss].valorFinalVenta += prod.price * (prod.qty ?? 1);
                        carritosPorEmpresa[bss].valorFinalBs += prod.priceBolivar * (prod.qty ?? 1);
                        carritosPorEmpresa[bss].valorFinalCop += prod.pricePeso * (prod.qty ?? 1);
                    }
                }

                // Guardar cada sub-carrito como un pedido independiente en IndexedDB
                for (let bss in carritosPorEmpresa) {
                    await db.carritosVenta.put(carritosPorEmpresa[bss]);
                }

                carritoActivo = {};
                await db.carritoActivo.clear();
                enviarPedidosProcesados();
                return true;
            } catch (e) {
                console.error("Error guardando en IndexedDB, ", e);
            }
        }

        // ======================
        // ENVIAR PEDIDOS PROCESADOS
        // ======================
        async function enviarPedidosProcesados() {
            let pedidosIndexedDB = await db.carritosVenta.toArray();

            if (pedidosIndexedDB.length === 0) {
                console.warn("No hay pedidos procesados para enviar.");
                return;
            }

            total_dolares = 0;
            total_bolivares = 0;
            total_pesos = 0;

            fetch(base_url + 'accion_carta.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: new URLSearchParams({
                        action: 'enviarPedidos',
                        pedidos: JSON.stringify(pedidosIndexedDB),
                    }),
                })
                .then((res) => res.text())
                .then(async (text) => {

                    let response;
                    try {
                        response = JSON.parse(text);
                    } catch (e) {
                        console.error('Error al parsear JSON:', e);
                        Notiflix.Notify.failure('Respuesta no válida del servidor.');
                        return;
                    }

                    if (response.status) {
                        Notiflix.Notify.success('Venta procesada correctamente.');
                        await db.carritosVenta.clear();
                        actualizarCarritoJs();
                    } else {
                        Notiflix.Notify.failure(response.data || 'Error en la respuesta del servidor.');
                    }
                })
                .catch((error) => {
                    console.error('Error en fetch:', error);
                    Notiflix.Notify.failure('Error al enviar los pedidos. Intente nuevamente.');
                });
        }

        async function deleteFromIndexedDB(storeName, id) {
            try {
                await db.table(storeName).delete(String(id));
                console.log(`Registro con ID ${id} eliminado de ${storeName}`);
            } catch (err) {
                console.error(`Error eliminando de ${storeName}`, err);
            }
        }

        async function getFromIndexedDB(storeName, id) {
            try {
                return await db.table(storeName).get(String(id));
            } catch (error) {
                console.error(`Error obteniendo registro de ${storeName}`, error);
                return null;
            }
        }

        async function getAllFromIndexedDB(storeName) {
            try {
                return await db.table(storeName).toArray();
            } catch (error) {
                console.error(`Error obteniendo todos los registros de ${storeName}`, error);
                return [];
            }
        }

        // --- FUNCIONES CARRITO GUARDADO ---
        function saveCartPrompt() {
            if (Object.keys(carritoActivo).length === 0) {
                Notiflix.Notify.warning('El carrito está vacío');
                return;
            }
            // Ocultar modal carrito antes de mostrar el de guardar
            bootstrap.Modal.getInstance(document.getElementById('modalCarrito')).hide();

            document.getElementById('saved_cart_name').value = '';
            const modal = new bootstrap.Modal(document.getElementById('modalGuardarCarrito'));
            modal.show();
        }

        async function confirmSaveCart() {
            const nameInput = document.getElementById('saved_cart_name');
            const name = nameInput.value;
            if (!name) {
                Notiflix.Notify.warning('Por favor ingresa un nombre');
                return;
            }

            Notiflix.Loading.pulse('Guardando carrito...');

            try {
                const response = await fetch('api/save_cart.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded'
                    },
                    body: new URLSearchParams({
                        name: name,
                        content: JSON.stringify(carritoActivo)
                    })
                });

                const data = await response.json();
                Notiflix.Loading.remove();

                if (data.success) {
                    Notiflix.Notify.success(data.message);
                    bootstrap.Modal.getInstance(document.getElementById('modalGuardarCarrito')).hide();
                } else {
                    Notiflix.Notify.failure(data.message);
                }
            } catch (error) {
                Notiflix.Loading.remove();
                Notiflix.Notify.failure('Error de comunicación');
            }
        }

        async function loadSavedCarts() {
            if (document.body.dataset.userLoggedIn !== 'true') {
                Notiflix.Notify.warning('Debes iniciar sesión para ver tus carritos guardados');
                return;
            }

            Notiflix.Loading.standard('Cargando tus carritos...');

            try {
                const response = await fetch('api/get_saved_carts.php');
                const data = await response.json();
                Notiflix.Loading.remove();

                if (data.success) {
                    const list = document.getElementById('saved-carts-list');
                    list.innerHTML = '';

                    if (data.carts.length === 0) {
                        list.innerHTML = '<div class="p-5 text-center text-muted"><i class="bi bi-folder2-open d-block fs-1 mb-2 opacity-25"></i> No tienes carritos guardados</div>';
                    } else {
                        data.carts.forEach(cart => {
                            list.innerHTML += `
                                <div class="list-group-item list-group-item-action d-flex justify-content-between align-items-center p-3 border-0 border-bottom">
                                    <div class="flex-grow-1">
                                        <h6 class="mb-1 fw-bold text-dark">${cart.name}</h6>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="badge bg-light text-muted fw-normal"><i class="bi bi-calendar3 me-1"></i> ${new Date(cart.created_at).toLocaleDateString()}</span>
                                        </div>
                                    </div>
                                    <button class="btn btn-success btn-sm rounded-pill px-4 shadow-sm" onclick="selectSavedCart(${cart.id})">
                                        Cargar
                                    </button>
                                </div>
                            `;
                        });
                    }

                    const modal = new bootstrap.Modal(document.getElementById('modalListarCarts'));
                    modal.show();
                } else {
                    Notiflix.Notify.failure(data.message);
                }
            } catch (error) {
                Notiflix.Loading.remove();
                Notiflix.Notify.failure('Error de comunicación');
            }
        }

        async function selectSavedCart(id) {
            Notiflix.Confirm.show(
                'Cargar Carrito',
                '¿Deseas cargar este carrito? El carrito actual se vaciará.',
                'Sí, cargar',
                'Cancelar',
                async () => {
                    Notiflix.Loading.standard('Verificando disponibilidad...');
                    try {
                        const response = await fetch(`api/load_saved_cart.php?id=${id}`);
                        const data = await response.json();

                        if (data.success) {
                            // Vaciar carrito actual
                            carritoActivo = {};
                            await db.carritoActivo.clear();

                            const items = data.content;
                            let loadedCount = 0;
                            let outOfStockCount = 0;

                            for (const pid in items) {
                                const item = items[pid];
                                const disponible = await verificarStock(item.id, item.qty);

                                if (disponible.result) {
                                    // Agregar a carrito activo
                                    carritoActivo[item.id] = item;
                                    await db.carritoActivo.put(item);
                                    loadedCount++;
                                } else {
                                    outOfStockCount++;
                                }
                            }

                            actualizarCarritoJs();
                            bootstrap.Modal.getInstance(document.getElementById('modalListarCarts')).hide();
                            Notiflix.Loading.remove();

                            if (outOfStockCount > 0) {
                                Notiflix.Report.info(
                                    'Carga Completada',
                                    `Se cargaron ${loadedCount} productos. ${outOfStockCount} productos no estaban disponibles y no se agregaron.`,
                                    'Entendido'
                                );
                            } else {
                                Notiflix.Notify.success('Carrito cargado correctamente');
                            }
                        } else {
                            Notiflix.Loading.remove();
                            Notiflix.Notify.failure(data.message);
                        }
                    } catch (error) {
                        Notiflix.Loading.remove();
                        Notiflix.Notify.failure('Error de comunicación');
                    }
                }
            );
        }

        async function shareReferralJS() {
            try {
                Notiflix.Loading.standard('Generando enlace...');
                const res = await fetch('api/perfil_data.php');
                const data = await res.json();
                Notiflix.Loading.remove();

                if (!data.success) {
                    Notiflix.Notify.failure('Error: ' + data.message);
                    return;
                }

                const refLink = `${window.location.origin}/?ref=${data.user.referral_code}`;
                const text = `Hola, te recomiendo comprar en iSeller Store 🛒 Encuentra productos de tiendas de tu localidad y recibe tu pedido en casa: 👉 ${refLink}`;

                if (navigator.share) {
                    navigator.share({
                        title: 'Únete a iSeller Store',
                        text: text,
                        url: refLink
                    }).catch(err => {
                        if (err.name !== 'AbortError') {
                            console.error('Share failed:', err);
                        }
                    });
                } else {
                    navigator.clipboard.writeText(text).then(() => {
                        Notiflix.Notify.success('Enlace de referido copiado al portapapeles');
                    });
                }
            } catch (err) {
                Notiflix.Loading.remove();
                console.error('Error sharing referral:', err);
                Notiflix.Notify.failure('No se pudo compartir el código');
            }
        }

        $(document).ready(function() {

            $('#loc-comunidad-input').on('click', function() {
                Notiflix.Notify.failure('Indica tu ubicación en el mapa');
            });

        });
    </script>

    <!-- Modal Gestión de Ubicación -->
    <div class="modal fade" id="modalGestionUbicacion" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content rounded-4 border-0 shadow">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Gestionar mis Ubicaciones</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">

                    <!-- Vista de Lista -->
                    <div id="view-lista-ubicaciones">
                        <p>
                            <i class="bi bi-info-circle"></i>
                            Actualiza tu ubicación para acceder al delivery gratis en las zonas indicadas.
                        </p>
                        <!-- Zonas con Envío Gratis -->
                        <div class="alert alert-success border-0 rounded-4 mb-4">
                            <small class="fw-bold d-block mb-1"><i class="bi bi-truck me-1"></i> ENVÍO GRATIS (Compras > $3)</small>
                            <ul class="mb-0 small row row-cols-2 g-1">
                                <li>JOSE ANTONIO PAEZ</li>
                                <li>LA FLORIDA</li>
                                <li>CHAPARRALITO</li>
                                <li>EL POLIGONO</li>
                                <li>URB EL CAICET</li>
                                <li>URB AV DEL EJERCITO</li>
                                <li>SIMON BOLIVAR</li>
                                <li>CARINAGUITA</li>
                                <li>JOSE MARIA VARGAS</li>
                                <li>LA PAILA</li>
                                <li>LOS CAJONES DE SAN ENRIQUE</li>
                                <li>SAN ENRIQUE CENTRO</li>
                                <li>EL BOSQUE SAN ENRIQUE</li>
                                <li>EL BAJO DE SAN ENRIQUE</li>
                            </ul>
                        </div>

                        <!-- Lista de Ubicaciones Actuales -->
                        <h6 class="fw-bold mb-3">Mis Ubicaciones</h6>
                        <div id="lista-ubicaciones-user" class="list-group list-group-flush mb-4 rounded-4 border">
                            <div class="p-3 text-center text-muted">Cargando ubicaciones...</div>
                        </div>

                        <div class="d-grid mb-4">
                            <button class="btn btn-outline-success rounded-pill" onclick="mostrarFormNuevaUbicacion()">
                                <i class="bi bi-plus-lg me-2"></i>Agregar Nueva Ubicación
                            </button>
                        </div>
                    </div>

                    <!-- Vista de Formulario (Edición/Nueva) -->
                    <div id="view-form-ubicacion" class="d-none">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h6 class="fw-bold mb-0" id="loc-form-title">Datos de Ubicación</h6>
                            <button class="btn btn-sm btn-outline-secondary rounded-pill px-3" onclick="regresarALista()">
                                <i class="bi bi-arrow-left me-1"></i>Regresar
                            </button>
                        </div>

                        <div id="notif-delivery-gratis" class="alert alert-success border-0 rounded-4 mb-3 d-none">
                            <div class="d-flex align-items-center justify-content-between">
                                <div>
                                    <i class="bi bi-check-circle-fill me-2"></i>
                                    ¡Excelente! Tienes <strong>Delivery Gratis</strong> en esta ubicación.
                                </div>
                                <button type="button" class="btn btn-success btn-sm rounded-pill px-3 fw-bold" onclick="guardarGestionUbicacion()">
                                    Continuar <i class="bi bi-arrow-right ms-1"></i>
                                </button>
                            </div>
                        </div>

                        <form id="loc-form">
                            <input type="hidden" id="loc-id">
                            <input type="hidden" id="loc-lat">
                            <input type="hidden" id="loc-lng">
                            <input type="hidden" id="loc-comunidad">
                            <input type="hidden" id="loc-delivery-gratis">

                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold">NOMBRE RECEPTOR *</label>
                                    <input type="text" class="form-control" id="loc-nombre" required placeholder="Quién recibe">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold">TELÉFONO *</label>
                                    <input type="number" class="form-control" id="loc-telefono" required placeholder="0414-XXXXXXX">
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-bold">COMUNIDAD / BARRIO *</label>
                                <div class="search-container">
                                    <input type="text" readonly placeholder="Indica tu ubicacion en el mapa" class="form-control" id="loc-comunidad-input" required placeholder="Selecciona una zona habitable" autocomplete="off">
                                    <div id="loc-community-results" class="community-results"></div>
                                </div>
                            </div>

                            <section id="solo_nuevo_registro">
                                <div class="mb-3" id>
                                    <label class="form-label small fw-bold">DIRECCIÓN EXACTA *</label>
                                    <input type="text" class="form-control" id="loc-direccion" required placeholder="Calle, Carrera, Edificio/Casa">
                                </div>
                                <div class="mb-3" id>
                                    <label class="form-label small fw-bold">REFERENCIA</label>
                                    <input type="text" class="form-control" id="loc-referencia" placeholder="Gris con porton blanco, etc.">
                                </div>

                            </section>


                            <label class="form-label small fw-bold text-success"><i class="bi bi-geo-alt-fill me-1"></i> MARCA TU CASA EN EL MAPA *</label>
                            <div id="map-gestion" style="height: 300px; border-radius: 1rem; margin-bottom: 1rem; background: #eee;"></div>

                            <div class="d-grid">
                                <button type="button" class="btn btn-success px-4 py-2 fw-bold" onclick="guardarGestionUbicacion()">
                                    Guardar Ubicación
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <style>
        #map-gestion {
            width: 100%;
            border: 1px solid #ddd;
            position: relative;
        }

        .list-group-item-action {
            cursor: pointer;
            transition: background 0.2s;
        }

        .list-group-item-action:hover {
            background: #f8f9fa;
        }
    </style>

    <!-- ===== PREMUM MERCHANT CTA & MINIMAL FOOTER ===== -->
    <style>
        /* ===== Merchant CTA — minimal ===== */
        .merchant-cta {
            --mc-ink: #14241c;
            --mc-muted: #6b7a73;
            --mc-green: #A30A12;
            --mc-green-dark: #13663a;
            --mc-line: #EDE5D8;
            width: 100%;
            margin: 64px auto 48px;
            padding: 0 24px;
        }

        .mc-card {
            background: #fff;
            border: 1px solid var(--mc-line);
            border-radius: 18px;
            overflow: hidden;
        }

        .mc-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 40px;
            padding: 44px 48px;
            flex-wrap: wrap;
        }

        .mc-title {
            font-weight: 600;
            font-size: clamp(1.5rem, 2.4vw, 2.1rem);
            line-height: 1.15;
            letter-spacing: -0.01em;
            color: var(--mc-ink);
            margin: 0 0 10px;
        }

        .mc-sub {
            color: var(--mc-muted);
            font-size: 0.98rem;
            line-height: 1.6;
            max-width: 44ch;
            margin: 0;
        }

        .mc-btn {
            flex-shrink: 0;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-weight: 700;
            font-size: 0.95rem;
            color: #fff !important;
            text-decoration: none !important;
            background: var(--mc-green);
            padding: 14px 26px;
            border-radius: 100px;
            transition: background 0.2s ease, transform 0.2s ease;
            white-space: nowrap;
        }

        .mc-btn:hover {
            background: var(--mc-green-dark);
            transform: translateY(-1px);
            color: #fff !important;
        }

        .mc-btn i {
            transition: transform 0.2s ease;
        }

        .mc-btn:hover i {
            transform: translateX(3px);
        }

        /* Cinta de beneficios */
        .mc-ribbon {
            border-top: 1px solid var(--mc-line);
            background: #fbfcfc;
            overflow: hidden;
            -webkit-mask-image: linear-gradient(90deg, transparent, #000 6%, #000 94%, transparent);
            mask-image: linear-gradient(90deg, transparent, #000 6%, #000 94%, transparent);
        }

        .mc-ribbon-track {
            display: flex;
            align-items: center;
            gap: 40px;
            width: max-content;
            padding: 14px 24px;
            animation: mc-marquee 40s linear infinite;
        }

        .mc-ribbon-track span {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            color: var(--mc-muted);
            font-size: 0.82rem;
            font-weight: 600;
            white-space: nowrap;
        }

        .mc-ribbon-track i {
            color: var(--mc-green);
            font-size: 0.95rem;
        }

        @keyframes mc-marquee {
            to {
                transform: translateX(-50%);
            }
        }

        @media (max-width: 760px) {
            .mc-top {
                flex-direction: column;
                align-items: flex-start;
                gap: 24px;
                padding: 34px 26px;
            }

            .mc-btn {
                width: 100%;
                justify-content: center;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .mc-ribbon-track {
                animation: none;
            }
        }

        /* ===== Cierre editorial: historia de marca ===== */
        .jta-story {
            position: relative;
            z-index: 2;
            overflow: hidden;
            padding: clamp(68px, 8vw, 112px) 24px;
            background: var(--jta-cream);
            border-top: 1px solid var(--jta-line);
        }

        .jta-story::before {
            content: '';
            position: absolute;
            top: -12%;
            right: -120px;
            width: 380px;
            height: 124%;
            background-image: url('assets/img/brand/pattern-jta.svg');
            background-size: 150px 150px;
            opacity: .08;
            pointer-events: none;
            -webkit-mask-image: linear-gradient(to left, #000, transparent);
            mask-image: linear-gradient(to left, #000, transparent);
        }

        .jta-story-inner {
            position: relative;
            z-index: 1;
            max-width: 1200px;
            margin: 0 auto;
            display: grid;
            grid-template-columns: minmax(0, 1fr) 520px;
            align-items: center;
            gap: clamp(40px, 6vw, 80px);
        }

        .jta-story-copy {
            max-width: 610px;
        }

        .jta-story-eyebrow {
            display: flex;
            align-items: center;
            gap: 13px;
            margin: 0 0 20px;
            font-size: .72rem;
            font-weight: 700;
            letter-spacing: .24em;
            text-transform: uppercase;
            color: var(--jta-gold-deep);
        }

        .jta-story-eyebrow::before {
            content: '';
            width: 44px;
            height: 1px;
            background: currentColor;
        }

        .jta-story-title {
            margin: 0 0 22px;
            font-family: var(--font-body);
            font-size: clamp(2rem, 4.2vw, 3.35rem);
            font-weight: 700;
            line-height: 1.04;
            letter-spacing: -.025em;
            color: var(--jta-ink);
        }

        .jta-story-title span {
            display: block;
            color: var(--jta-red);
        }

        .jta-story-lead {
            max-width: 56ch;
            margin: 0 0 30px;
            font-size: 1rem;
            line-height: 1.75;
            color: var(--jta-ink-soft);
        }

        .jta-story-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 14px 24px;
            margin-bottom: 38px;
        }

        .jta-story-wa {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            padding-bottom: 2px;
            border-bottom: 1px solid transparent;
            color: var(--jta-ink);
            font-size: .92rem;
            font-weight: 600;
            text-decoration: none;
            transition: color .2s ease, border-color .2s ease;
        }

        .jta-story-wa i {
            color: #25D366;
            font-size: 1rem;
        }

        .jta-story-wa:hover {
            color: var(--jta-red);
            border-bottom-color: currentColor;
            text-decoration: none;
        }

        .jta-story-facts {
            list-style: none;
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 18px;
            margin: 0;
            padding: 26px 0 0;
            border-top: 1px solid var(--jta-line);
        }

        .jta-story-facts li {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            min-width: 0;
        }

        .jta-story-facts i {
            flex-shrink: 0;
            margin-top: 2px;
            font-size: 1.05rem;
            color: var(--jta-gold-deep);
        }

        .jta-story-facts strong {
            display: block;
            font-size: .8rem;
            font-weight: 700;
            line-height: 1.3;
            color: var(--jta-ink);
        }

        .jta-story-facts span {
            display: block;
            margin-top: 3px;
            font-size: .72rem;
            line-height: 1.4;
            color: var(--jta-ink-soft);
        }

        .jta-story-media {
            position: relative;
            width: 100%;
            margin: 0;
            overflow: hidden;
            border: 1px solid var(--jta-line);
            border-radius: 28px;
            background: var(--jta-cream-deep);
            box-sizing: border-box;
            min-height: 440px;
            padding-top: 30px;
        }

        .jta-story-media::before {
            content: '';
            position: absolute;
            inset: 0;
            background-image: url('assets/img/brand/pattern-jta.svg');
            background-size: 120px 120px;
            opacity: .05;
            pointer-events: none;
        }

        .jta-story-media::after {
            content: '';
            position: absolute;
            top: 30px;
            left: 0;
            right: 0;
            height: 1px;
            background: linear-gradient(90deg, transparent, rgba(199, 152, 56, .65), transparent);
            pointer-events: none;
            z-index: 3;
        }

        .jta-story-media .jta-tags {
            position: relative;
            left: 50%;
            width: 600px;
            height: 410px;
            margin-top: 0;
            transform: translateX(-50%);
        }

        /* El componente de etiquetas vive en jta-brand.css, pero esta portada
           no carga ese archivo: sus reglas se replican aquí, acotadas. */
        .jta-story-media .jta-tags canvas {
            position: absolute;
            inset: 0;
            width: 100% !important;
            height: 100% !important;
            cursor: default;
            border: 0;
            outline: 0;
            opacity: 0;
            transition: opacity .45s cubic-bezier(.16, 1, .3, 1);
        }

        .jta-story-media .jta-tags.is-live canvas {
            opacity: 1;
        }

        .jta-story-media .jta-tags canvas:active {
            cursor: default;
        }

        .jta-story-media .jta-tags-fallback {
            position: relative;
            height: 100%;
            opacity: 0;
        }

        .jta-story-media .jta-tags.is-static .jta-tags-fallback {
            opacity: 1;
        }

        .jta-story-media .jta-tags-fallback img {
            position: absolute;
            top: 0;
            width: auto;
            height: 86%;
            object-fit: contain;
            filter: drop-shadow(0 18px 30px rgba(36, 26, 21, .16));
        }

        .jta-story-media .jta-tags-fallback img:first-child {
            right: 0;
            left: auto;
            transform: translateX(-20%);
            z-index: 2;
        }

        .jta-story-media .jta-tags-fallback img:last-child {
            right: 0;
            left: auto;
            transform: none;
            z-index: 1;
        }

        .jta-story-media .jta-tags[data-tag-center] .jta-tags-fallback img:first-child {
            left: 50%;
            right: auto;
            transform: translateX(-56%);
        }

        .jta-story-media .jta-tags[data-tag-center] .jta-tags-fallback img:last-child {
            left: 50%;
            right: auto;
            transform: translateX(-33.5%);
        }

        .jta-story-media .jta-tags.is-live .jta-tags-fallback {
            display: none;
        }

        @media (max-width: 900px) {
            .jta-story {
                padding: 60px 22px 68px;
            }

            .jta-story::before {
                display: none;
            }

            .jta-story-inner {
                grid-template-columns: 1fr;
                gap: 40px;
            }

            .jta-story-copy {
                max-width: 620px;
                margin: 0 auto;
            }

            .jta-story-media {
                width: 100%;
                max-width: 520px;
                margin: 0 auto;
            }
        }

        @media (max-width: 575.98px) {
            .jta-story {
                padding: 52px 18px 60px;
            }

            .jta-story-title {
                font-size: clamp(1.9rem, 9vw, 2.6rem);
            }

            .jta-story-actions {
                flex-direction: column;
                align-items: stretch;
                gap: 16px;
            }

            .jta-story-wa {
                justify-content: center;
                border-bottom: 0;
            }

            .jta-story-facts {
                grid-template-columns: 1fr;
                gap: 14px;
                padding-top: 22px;
            }

            .jta-story-media {
                border-radius: 20px;
            }
        }

        .minimal-footer {
            position: relative;
            z-index: 2;
            padding: 48px 0 22px;
            background: var(--jta-cream-deep);
            border-top: 1px solid var(--jta-line);
        }

        .minimal-footer-inner {
            max-width: 1280px;
            margin: 0 auto;
            padding: 0 24px;
        }

        .footer-grid {
            display: grid;
            grid-template-columns: 1.2fr 1fr 1fr;
            gap: 44px;
            padding-bottom: 34px;
            border-bottom: 1px solid var(--jta-line);
        }

        .footer-logo {
            display: inline-flex;
            margin-bottom: 14px;
        }

        .footer-logo img {
            width: auto;
            height: 46px;
        }

        .footer-brand p {
            margin: 0;
            max-width: 300px;
            font-size: .88rem;
            line-height: 1.7;
            color: var(--jta-ink-soft);
        }

        .footer-col h4 {
            margin: 0 0 14px;
            font-family: var(--font-body);
            font-size: .72rem;
            font-weight: 700;
            letter-spacing: .14em;
            text-transform: uppercase;
            color: var(--jta-ink-soft);
        }

        .footer-list {
            list-style: none;
            margin: 0;
            padding: 0;
            display: grid;
            gap: 10px;
        }

        .footer-list li {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            font-size: .87rem;
            line-height: 1.5;
            color: var(--jta-ink-soft);
        }

        .footer-list i {
            flex-shrink: 0;
            margin-top: 2px;
            font-size: .95rem;
            color: var(--jta-gold-deep);
        }

        .footer-list a {
            color: var(--jta-ink);
            font-weight: 500;
            text-decoration: none;
        }

        .footer-list a:hover {
            color: var(--jta-red);
            text-decoration: underline;
        }

        .footer-bottom {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
            padding-top: 20px;
            font-size: .8rem;
            color: var(--jta-ink-soft);
        }

        .footer-bottom strong {
            color: var(--jta-ink);
        }

        .footer-love {
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .footer-love i {
            color: var(--jta-red);
            font-size: .85rem;
        }

        @media (max-width: 900px) {
            .footer-grid {
                grid-template-columns: 1fr 1fr;
                gap: 32px;
            }

            .footer-brand {
                grid-column: 1 / -1;
            }
        }

        @media (max-width: 575.98px) {
            .minimal-footer {
                padding: 38px 0 18px;
            }

            .footer-grid {
                grid-template-columns: 1fr;
                gap: 26px;
            }
        }
    </style>



    <?php
    $footerWaRaw = preg_replace('/\D/', '', (string)($negocio_data['whatsapp'] ?? ''));
    if ($footerWaRaw === '') $footerWaRaw = '584160679095';
    if (substr($footerWaRaw, 0, 1) === '0') {
        $footerWaRaw = '58' . substr($footerWaRaw, 1);
    } elseif (strlen($footerWaRaw) === 10 && substr($footerWaRaw, 0, 1) === '4') {
        $footerWaRaw = '58' . $footerWaRaw;
    }
    $footerWaUrl = 'https://wa.me/' . $footerWaRaw;
    $footerWaLabel = '+' . $footerWaRaw;
    if (strlen($footerWaRaw) === 12 && substr($footerWaRaw, 0, 2) === '58') {
        $footerWaLabel = '+58 ' . substr($footerWaRaw, 2, 3) . '-' . substr($footerWaRaw, 5, 3) . '-' . substr($footerWaRaw, 8, 4);
    }

    $footerDir = trim((string)($negocio_data['direccion_tienda'] ?? ''));
    if ($footerDir === '') {
        $footerDir = trim(implode(', ', array_filter([
            (string)($negocio_data['geo_municipio'] ?? ''),
            (string)($negocio_data['geo_estado'] ?? '')
        ])));
    }
    if ($footerDir === '') $footerDir = 'Puerto Ayacucho, Amazonas';

    // Cierre editorial: historia de marca.
    ?>

    <section class="jta-story" id="historia" aria-labelledby="historia-title">
        <div class="jta-story-inner">
            <div class="jta-story-copy">
                <p class="jta-story-eyebrow">Hecho a mano · Amazonas</p>
                <h2 class="jta-story-title" id="historia-title">Detrás de cada pieza<br><span>hay una historia</span></h2>
                <p class="jta-story-lead">Nacimos entre telares, colores y técnicas que pasan de generación en generación. Cada diseño de JTA se hace en pequeñas cantidades, con manos venezolanas y una identidad que no se repite.</p>

                <div class="jta-story-actions">
                    <a class="jta-story-wa" href="<?= htmlspecialchars($footerWaUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">
                        <i class="bi bi-whatsapp" aria-hidden="true"></i>
                        Hablar con nosotros
                    </a>
                </div>

                <ul class="jta-story-facts">
                    <li>
                        <i class="bi bi-geo-alt" aria-hidden="true"></i>
                        <span><strong>Hecho en Amazonas</strong>Origen y tradición</span>
                    </li>
                    <li>
                        <i class="bi bi-stars" aria-hidden="true"></i>
                        <span><strong>Producción pequeña</strong>Piezas con detalle</span>
                    </li>
                    <li>
                        <i class="bi bi-truck" aria-hidden="true"></i>
                        <span><strong>Envíos nacionales</strong>A todo el país</span>
                    </li>
                </ul>
            </div>

            <figure class="jta-story-media">
                <div class="jta-tags" data-jta-tags data-tag-center data-tag-rope-gap="28" aria-hidden="true">
                    <div class="jta-tags-fallback">
                        <img src="assets/img/tag_1.webp" alt="" width="447" height="860" decoding="async">
                        <img src="assets/img/tag_2.webp" alt="" width="376" height="860" decoding="async">
                    </div>
                </div>
            </figure>
        </div>
    </section>

    <footer class="minimal-footer">
        <div class="minimal-footer-inner">
            <div class="footer-grid">
                <div class="footer-brand">
                    <a href="../" class="footer-logo">
                        <img src="assets/img/brand/jta-logo-sin-tagline.png" alt="JTA" width="116" height="52" loading="lazy">
                    </a>
                    <p>Moda y artesanías con identidad. Diseños únicos, tradición que viste.</p>
                </div>

                <div class="footer-col">
                    <h4>Compra con confianza</h4>
                    <ul class="footer-list">
                        <li><i class="bi bi-shield-check" aria-hidden="true"></i><span>Compra segura</span></li>
                        <li><i class="bi bi-truck" aria-hidden="true"></i><span>Envíos a todo el país</span></li>
                        <li><i class="bi bi-headset" aria-hidden="true"></i><span>Atención personalizada</span></li>
                        <li><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i><span>Cambios y devoluciones</span></li>
                    </ul>
                </div>

                <div class="footer-col">
                    <h4>Contacto</h4>
                    <ul class="footer-list">
                        <li><i class="bi bi-whatsapp" aria-hidden="true"></i><span><a href="<?= htmlspecialchars($footerWaUrl) ?>" target="_blank" rel="noopener">WhatsApp: <?= htmlspecialchars($footerWaLabel) ?></a></span></li>
                        <li><i class="bi bi-geo-alt" aria-hidden="true"></i><span><?= htmlspecialchars($footerDir) ?></span></li>
                        <li><i class="bi bi-chat-dots" aria-hidden="true"></i><a href="chat.php">Chat en línea</a></li>
                        <li><i class="bi bi-bag-check" aria-hidden="true"></i><a href="perfil.php?tab=orders">Mis pedidos</a></li>
                    </ul>
                </div>
            </div>

            <div class="footer-bottom">
                <span>&copy; <?php echo date('Y'); ?> <strong>JTA</strong>. Todos los derechos reservados.</span>
                <span class="footer-love">Hecho con <i class="bi bi-heart-fill" aria-hidden="true"></i> en Venezuela</span>
            </div>
        </div>
    </footer>

    <!-- Chat Component (Simplified) -->
    <?php include 'iseller_store/assets/components/chat-button.php'; ?>
    <script src="assets/js/chat-simple.js"></script>

    <script>
        let _heroLastProds = {};
        let _heroSearchBox = null;

        function _getHeroBox() {
            if (!_heroSearchBox) {
                _heroSearchBox = document.createElement('div');
                _heroSearchBox.className = 'mkt-hero-results';
                _heroSearchBox.id = 'hero-search-results';
                document.body.appendChild(_heroSearchBox);
            }
            return _heroSearchBox;
        }

        function heroSearch(q) {
            const box = _getHeroBox();
            q = q.trim();
            if (q.length < 2) {
                box.style.display = 'none';
                box.innerHTML = '';
                return;
            }

            // Posicionar debajo del input
            const inp = document.getElementById('hero-search-input');
            if (inp) {
                const r = inp.getBoundingClientRect();
                box.style.left = r.left + 'px';
                box.style.top = (r.bottom + 6) + 'px';
                box.style.width = r.width + 'px';
            }

            let html = '';

            // Productos via Fuse
            if (typeof fuse !== 'undefined') {
                const prods = buscarConFuse(q).slice(0, 5);
                _heroLastProds = {};
                if (prods.length) {
                    html += '<div class="mkt-hero-results-section">Productos</div>';
                    prods.forEach(r => {
                        const it = r.item || r;
                        _heroLastProds[it.id] = it;
                        const img = it.img ? '<img class="item-img" src="' + it.img + '" alt="" onerror="imgFallback(this)">' : '<div class="item-img" style="display:flex;align-items:center;justify-content:center;"><i class="bi bi-box-seam" style="color:#8A7A6B;"></i></div>';
                        const tiendaLabel = it.tienda_nombre ? '<div class="item-meta" style="color:#6b7a8d;font-size:0.72rem;"><i class="bi bi-shop" style="font-size:0.65rem;"></i> ' + it.tienda_nombre + '</div>' : '';

                        html += '<div class="mkt-hero-results-item" role="button" onclick="heroSearchPick(' + it.id + ')">' +
                            img +
                            '<div class="item-info"><div class="item-name">' + it.nombre + '</div><div class="item-meta">' + (it.categorias || '') + '</div>' + tiendaLabel + '</div>' +
                            '<div class="item-price">$' + parseFloat(it.precio_dolar_visible || 0).toFixed(2) + '</div>' +
                            '</div>';
                    });
                }
            }

            // Tiendas
            if (typeof ALL_TIENDAS !== 'undefined') {
                const ql = q.toLowerCase();
                const tias = ALL_TIENDAS.filter(t => {
                    const n = (t.nombre_visible || t.nombre || '').toLowerCase();
                    const c = (t.categoria || '').toLowerCase();
                    return n.includes(ql) || c.includes(ql);
                }).slice(0, 4);
                if (tias.length) {
                    html += '<div class="mkt-hero-results-section">Tiendas</div>';
                    tias.forEach(t => {
                        const name = t.nombre_visible || t.nombre;
                        const logo = t.logo_url ? '<img class="item-img" src="' + t.logo_url + '" alt="" onerror="imgFallback(this)" style="border-radius:50%;">' : '<div class="item-img" style="display:flex;align-items:center;justify-content:center;border-radius:50%;"><i class="bi bi-shop" style="color:#8A7A6B;"></i></div>';
                        html += '<a href="/' + t.slug + '" class="mkt-hero-results-item">' + logo + '<div class="item-info"><div class="item-name">' + name + ' <i class="bi bi-patch-check-fill" style="color:#A30A12;font-size:0.7rem;"></i></div><div class="item-meta">' + (t.categoria || '') + ' &middot; ' + (t.total_productos || 0) + ' productos</div></div></a>';
                    });
                }
            }

            if (html) {
                box.innerHTML = html;
                box.style.display = 'block';
            } else {
                box.innerHTML = '<div style="padding:16px;text-align:center;color:#8A7A6B;font-size:0.85rem;">Sin resultados para "' + q + '"</div>';
                box.style.display = 'block';
            }
        }

        function heroSearchPick(id) {
            _getHeroBox().style.display = 'none';
            document.getElementById('hero-search-input').blur();
            if (!productos_por_id[id] && _heroLastProds[id]) {
                productos_por_id[id] = _heroLastProds[id];
            }
            openProductModal(id);
        }

        document.addEventListener('click', function(e) {
            if (_heroSearchBox && !_heroSearchBox.contains(e.target) && e.target.id !== 'hero-search-input') {
                _heroSearchBox.style.display = 'none';
            }
        });
        document.getElementById('hero-search-input')?.addEventListener('focus', function() {
            if (this.value.trim().length >= 2) heroSearch(this.value);
        });

        /* ========== Chat ========== */
        (function() {
            const fab = document.getElementById('chat-fab');
            const modal = document.getElementById('modalChat');
            if (!fab || !modal) return;
            const bsModal = new bootstrap.Modal(modal);

            // Load categories
            fetch('api/chat/obtener_categorias.php')
                .then(r => r.json())
                .then(d => {
                    if (d.success && d.data) {
                        const sel = document.getElementById('chat-categoria');
                        if (!sel) return;
                        d.data.forEach(c => {
                            const o = document.createElement('option');
                            o.value = c.id;
                            o.textContent = c.nombre;
                            sel.appendChild(o);
                        });
                    }
                }).catch(() => {});

            fab.addEventListener('click', () => bsModal.show());

            document.getElementById('chat-enviar')?.addEventListener('click', async function() {
                const btn = this;
                const errEl = document.getElementById('chat-error');
                errEl.classList.add('d-none');

                const payload = {
                    categoria_id: parseInt(document.getElementById('chat-categoria').value),
                    asunto: document.getElementById('chat-asunto').value.trim(),
                    mensaje: document.getElementById('chat-mensaje').value.trim(),
                    bss_id: <?= (int)($bss_id ?? 0) ?>
                };

                if (!payload.categoria_id || !payload.asunto || payload.asunto.length < 3 || !payload.mensaje || payload.mensaje.length < 5) {
                    errEl.textContent = 'Por favor completa todos los campos.';
                    errEl.classList.remove('d-none');
                    return;
                }

                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Enviando...';
                try {
                    const res = await fetch('api/chat/start.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        },
                        body: JSON.stringify(payload)
                    });
                    const data = await res.json();
                    if (data.success) {
                        window.location.href = 'chat.php?conv=' + encodeURIComponent(data.conversacion_id);
                        return;
                    } else {
                        errEl.textContent = data.message || 'Error al enviar';
                        errEl.classList.remove('d-none');
                    }
                } catch (e) {
                    errEl.textContent = 'Error de conexión';
                    errEl.classList.remove('d-none');
                }
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-send-fill me-2"></i> Enviar mensaje';
            });
        })();
    </script>
    <script>
        (function() {
            var nav = document.getElementById('navbar');
            if (!nav) return;

            function syncNavbarHeight() {
                document.documentElement.style.setProperty('--navbar-h', nav.offsetHeight + 'px');
            }

            syncNavbarHeight();
            window.addEventListener('resize', syncNavbarHeight);
            window.addEventListener('load', syncNavbarHeight);
        })();
    </script>
    <script>
        (function() {
            var heroLogo = document.querySelector('.store-logo-img, .store-logo-placeholder');
            var subnav = document.querySelector('.store-subnav');
            if (!heroLogo || !subnav) return;

            var ticking = false;

            function update() {
                var logoRect = heroLogo.getBoundingClientRect();
                var barRect = subnav.getBoundingClientRect();
                subnav.classList.toggle('show-logo', logoRect.bottom <= barRect.bottom);
            }

            function onScroll() {
                if (ticking) return;
                ticking = true;
                window.requestAnimationFrame(function() {
                    update();
                    ticking = false;
                });
            }

            window.addEventListener('scroll', onScroll, {
                passive: true
            });
            window.addEventListener('resize', update);
            update();
        })();
    </script>
    <script>
        (function() {
            // Dos botones (topbar móvil y topbar de la tienda) comparten estado.
            var btns = document.querySelectorAll('[data-favorito]');
            if (!btns.length) return;

            function pintarFavorito(fav) {
                btns.forEach(function(btn) {
                    btn.classList.toggle('is-fav', fav);
                    btn.setAttribute('aria-pressed', fav ? 'true' : 'false');
                    btn.title = fav ? 'Quitar de favoritos' : 'Agregar a favoritos';

                    var icon = btn.querySelector('i');
                    if (icon) icon.className = 'bi ' + (fav ? 'bi-heart-fill' : 'bi-heart');

                    var text = btn.querySelector('span');
                    if (text) text.textContent = fav ? 'En favoritos' : 'Agregar a favoritos';
                });
            }

            btns.forEach(function(btn) {
                btn.addEventListener('click', function() {
                    if (document.body.dataset.userLoggedIn !== 'true') {
                        window.location.href = 'login.php';
                        return;
                    }

                    btn.disabled = true;

                    var fd = new FormData();
                    fd.append('negocio_id', btn.dataset.negocio);

                    fetch('api/favorito.php', {
                            method: 'POST',
                            body: fd,
                            headers: {
                                'X-Requested-With': 'XMLHttpRequest'
                            }
                        })
                        .then(function(res) {
                            return res.json();
                        })
                        .then(function(data) {
                            btns.forEach(function(b) {
                                b.disabled = false;
                            });
                            if (!data.ok) {
                                if (data.login) {
                                    window.location.href = 'login.php';
                                }
                                return;
                            }

                            pintarFavorito(!!data.favorito);
                        })
                        .catch(function() {
                            btns.forEach(function(b) {
                                b.disabled = false;
                            });
                        });
                });
            });
        })();
    </script>

    <!-- Etiquetas físicas del cierre editorial -->
    <script src="assets/vendor/matter.min.js"></script>
    <script src="assets/js/jta-tags.js"></script>
</body>

</html>
