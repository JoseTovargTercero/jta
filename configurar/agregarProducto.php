<?php
require_once('configuracion.php');
require_once('session.php');
require_once(__DIR__ . '/auth.php');
$__bssAuth = (int) ($_SESSION['bss_id'] ?? 0);
$__idAuth = (int) ($_SESSION['id'] ?? 0);
auth_exigir_endpoint($conexion, $__bssAuth, $__idAuth, 'catalogo', 'crear');

require_once(__DIR__ . '/../iseller_store/core/imagenes.php');
header('Content-Type: application/json');

// Sanitizar y preparar los datos
$nombre = strtoupper($_POST['nombre']) ?? '';
$precio = $_POST['precioMonedaOrigen'];
$cantidad = $_POST['cantidad'];
$porcentaje = $_POST['porcentaje'] ?? 0;
$codigo = $_POST['codigo'] ?? 'ND';
$categoria = $_POST['categoria'] ?? '';
$moneda = $_POST['moneda'] ?? '';
$c_barras = $_POST['c_barras'] ?? '';
$origenProducto = $_POST['origenProducto'] ?? '';
$proveedor = $_POST['proveedor'] ?? '';
$descripcion = trim((string)($_POST['descripcion'] ?? ''));
$material = trim((string)($_POST['material'] ?? ''));
$genero = trim((string)($_POST['genero'] ?? ''));
$marca = trim((string)($_POST['marca'] ?? ''));
$foto = "NO";

// Validación básica
if (empty($nombre)) {
  echo json_encode(['tipo' => 'error', 'mensaje' => 'Faltan datos requeridos.']);
  exit;
}

// Unicidad del código de barras del producto dentro del negocio.
// 'ND' es el valor histórico para "sin código" y no se valida.
$c_barras = trim((string) $c_barras);
if ($c_barras !== '' && strcasecmp($c_barras, 'ND') !== 0) {
  $stmtDup = $conexion->prepare(
    "SELECT 1 AS existe FROM productos WHERE bss_id = ? AND codigo_barras = ?
     UNION ALL
     SELECT 1 AS existe FROM producto_variaciones WHERE bss_id = ? AND codigo_barras = ?
     LIMIT 1"
  );
  if ($stmtDup) {
    $stmtDup->bind_param('isis', $bss_id, $c_barras, $bss_id, $c_barras);
    $stmtDup->execute();
    $duplicado = $stmtDup->get_result()->num_rows > 0;
    $stmtDup->close();
    if ($duplicado) {
      echo json_encode(['tipo' => 'error', 'mensaje' => 'El código de barras ya está en uso en este negocio.']);
      exit;
    }
  }
}

$conexion->begin_transaction();

function validarInput($data, $campo)
{
  if ($data === null || $data === '') {
    return [
      'status' => false,
      'campo' => $campo
    ];
  }
  return [
    'status' => true
  ];
}

try {
  // Validar campos requeridos

  $status = true;
  $camposFaltantes = [];
  $validaciones = [
    validarInput($nombre, 'nombre'),
    validarInput($precio, 'precio'),
    validarInput($cantidad, 'cantidad'),
    validarInput($origenProducto, 'origenProducto'),
    validarInput($proveedor, 'proveedor')
  ];
  foreach ($validaciones as $validacion) {
    if (!$validacion['status']) {
      $status = false;
      $camposFaltantes[] = $validacion['campo'];
    }
  }
  if (!$status) {
    throw new Exception('Faltan datos: ' . implode(', ', $camposFaltantes));
  }

  // Insertar en productos
  $query = "INSERT INTO productos (
      nombre, precio_compra, cantidad_unidades, porcentaje, codigo_barras, origen, proveedor, bss_id, categoria,
      descripcion, material, genero, marca
  ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

  $stmt = $conexion->prepare($query);
  if (!$stmt) {
    throw new Exception('Error al preparar la consulta de productos.');
  }

  $descripcion = mb_substr($descripcion, 0, 2000);
  $material = mb_substr($material, 0, 120);
  $genero = mb_substr($genero, 0, 40);
  $marca = mb_substr($marca, 0, 120);

  $stmt->bind_param("sdddsssisssss", $nombre, $precio, $cantidad, $porcentaje, $c_barras, $origenProducto, $proveedor, $bss_id, $categoria, $descripcion, $material, $genero, $marca);
  if (!$stmt->execute()) {
    throw new Exception('No se pudo registrar el producto.');
  }

  $id_registro = $conexion->insert_id;
  $stmt->close();

  // Variaciones talla/color (opcionales). Se ignoran las filas vacías y duplicadas.
  $tallas = $_POST['variacion_talla'] ?? [];
  $colores = $_POST['variacion_color'] ?? [];
  $codigosVariacion = $_POST['variacion_codigo'] ?? [];
  $clavesFoto = $_POST['variacion_foto'] ?? [];
  if (is_array($tallas) || is_array($colores) || is_array($codigosVariacion)) {
    $stmt_v = $conexion->prepare(
      "INSERT INTO producto_variaciones (producto_id, bss_id, talla, color, codigo_barras, foto_url)
       VALUES (?, ?, ?, ?, ?, ?)"
    );
    if (!$stmt_v) {
      throw new Exception('Error al preparar las variaciones del producto.');
    }

    $totalVariaciones = max(count((array)$tallas), count((array)$colores), count((array)$codigosVariacion));
    $vistas = [];
    $vistasCodigo = [];
    for ($i = 0; $i < $totalVariaciones; $i++) {
      $talla = mb_substr(trim((string)($tallas[$i] ?? '')), 0, 50);
      $color = mb_substr(trim((string)($colores[$i] ?? '')), 0, 50);
      $codigoVariacion = mb_substr(trim((string)($codigosVariacion[$i] ?? '')), 0, 255);

      if ($talla === '' && $color === '') continue;

      $clave = mb_strtolower($talla) . '|' . mb_strtolower($color);
      if (isset($vistas[$clave])) continue;
      $vistas[$clave] = true;

      if ($codigoVariacion !== '') {
        if ($codigoVariacion === $c_barras) {
          throw new Exception('Una variación no puede repetir el código de barras del producto.');
        }
        if (isset($vistasCodigo[mb_strtolower($codigoVariacion)])) {
          throw new Exception('Hay variaciones con el mismo código de barras.');
        }
        $vistasCodigo[mb_strtolower($codigoVariacion)] = true;

        $stmtDupV = $conexion->prepare(
          "SELECT 1 AS existe FROM producto_variaciones WHERE bss_id = ? AND codigo_barras = ?
           UNION ALL
           SELECT 1 AS existe FROM productos WHERE bss_id = ? AND codigo_barras = ?
           LIMIT 1"
        );
        if ($stmtDupV) {
          $stmtDupV->bind_param('isis', $bss_id, $codigoVariacion, $bss_id, $codigoVariacion);
          $stmtDupV->execute();
          $duplicadoV = $stmtDupV->get_result()->num_rows > 0;
          $stmtDupV->close();
          if ($duplicadoV) {
            throw new Exception('El código de barras ' . $codigoVariacion . ' ya está en uso en este negocio.');
          }
        }
      }

      // Foto propia de la variación: se valida, recodifica a WebP y se guarda junto a la del producto.
      $fotoVal = null;
      $claveFoto = preg_replace('/\D/', '', (string)($clavesFoto[$i] ?? ''));
      $archivoVariacion = $claveFoto !== '' ? ($_FILES['foto_variacion_' . $claveFoto] ?? null) : null;
      if (is_array($archivoVariacion) && ($archivoVariacion['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
        $dirVariacion = __DIR__ . '/../iseller_store/assets/img/tiendas/' . $bss_id . '/';
        $archivoGuardado = imagen_guardar_webp($archivoVariacion, $dirVariacion, $id_registro . '_v' . ($i + 1), 800, 5 * 1024 * 1024);
        if ($archivoGuardado) {
          $fotoVal = "assets/img/tiendas/{$bss_id}/{$archivoGuardado}";
        }
      }

      $tallaVal = $talla !== '' ? $talla : null;
      $colorVal = $color !== '' ? $color : null;
      $codigoVal = $codigoVariacion !== '' ? $codigoVariacion : null;
      $stmt_v->bind_param("iissss", $id_registro, $bss_id, $tallaVal, $colorVal, $codigoVal, $fotoVal);
      if (!$stmt_v->execute()) {
        throw new Exception('No se pudieron registrar las tallas y colores.');
      }
    }
    $stmt_v->close();
  }

  // Decodificar el arreglo enviado desde JS
  $sucursales_stock = json_decode($_POST['sucursales_stock'], true);
  if (!is_array($sucursales_stock)) {
    throw new Exception('Debe haber alguna sucursal seleccionada.');
  }

  $stmt_o = $conexion->prepare("INSERT INTO stock (id_producto, porcentaje, stock, id_sucursal, bss_id) VALUES (?, ?, ?, ?, ?)");
  if (!$stmt_o) {
    throw new Exception('Error al preparar la consulta de stock.');
  }

  foreach ($sucursales_stock as $item) {
    $idSucursal = $item[0];
    $stock = $item[1];

    $stmt_o->bind_param("ddiii", $id_registro, $porcentaje, $stock, $idSucursal, $bss_id);
    if (!$stmt_o->execute()) {
      throw new Exception('Error al registrar el stock en la sucursal con ID: ' . $idSucursal);
    }
  }
  $stmt_o->close();

  // Subir foto del producto si se proporcionó: se valida, comprime y guarda en WebP.
  if (isset($_FILES['foto_producto']) && $_FILES['foto_producto']['error'] === UPLOAD_ERR_OK) {
    $dir = __DIR__ . '/../iseller_store/assets/img/tiendas/' . $bss_id . '/';
    $archivoFoto = imagen_guardar_webp($_FILES['foto_producto'], $dir, (string)$id_registro, 800, 5 * 1024 * 1024);
    if ($archivoFoto) {
      $foto_url = "assets/img/tiendas/{$bss_id}/{$archivoFoto}";
      $stmt_foto = $conexion->prepare(
        "INSERT INTO negocio_productos (negocio_id, producto_id, foto_url, estado_publicacion)
         VALUES (?, ?, ?, 0)
         ON DUPLICATE KEY UPDATE foto_url = VALUES(foto_url)"
      );
      $stmt_foto->bind_param("iis", $bss_id, $id_registro, $foto_url);
      $stmt_foto->execute();
      $stmt_foto->close();
    }
  }

  // Confirmar transacción
  $conexion->commit();
  echo json_encode(['tipo' => 'success', 'mensaje' => 'Producto agregado correctamente.']);
} catch (Exception $e) {
  $conexion->rollback();
  echo json_encode(['tipo' => 'error', 'mensaje' => $e->getMessage()]);
}

$conexion->close();
