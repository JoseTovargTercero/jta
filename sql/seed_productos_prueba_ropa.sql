-- ============================================================
-- Productos de prueba: ropa y accesorios (JTA, bss_id = 1)
-- Imágenes: Pexels (licencia Pexels, uso libre).
-- Archivos en: iseller_store/assets/img/productos/prueba/
-- Reejecutable: usa IDs reservados 9xxx y ON DUPLICATE KEY UPDATE.
-- ============================================================

SET NAMES utf8mb4;

-- Categorías (agrupadas para las tarjetas de la portada)
INSERT INTO `categorias_producto` (`id`, `bss_id`, `nombre`, `slug`, `grupo`) VALUES
(9101, 1, 'Camisas', 'camisas', 'Ropa'),
(9102, 1, 'Franelas', 'franelas', 'Ropa'),
(9103, 1, 'Pantalones', 'pantalones', 'Ropa'),
(9104, 1, 'Vestidos', 'vestidos', 'Ropa'),
(9105, 1, 'Bolsos', 'bolsos', 'Accesorios'),
(9106, 1, 'Gorras', 'gorras', 'Accesorios'),
(9107, 1, 'Lentes de sol', 'lentes-de-sol', 'Accesorios'),
(9108, 1, 'Bisutería', 'bisuteria', 'Accesorios')
ON DUPLICATE KEY UPDATE
  `nombre` = VALUES(`nombre`), `slug` = VALUES(`slug`), `grupo` = VALUES(`grupo`);

-- Productos
INSERT INTO `productos`
(`id`, `nombre`, `unidad`, `precio_compra`, `cantidad_unidades`, `porcentaje`, `codigo`, `stock`, `foto`, `favorito`, `activo`, `codigo_barras`, `origen`, `proveedor`, `descripcion`, `material`, `genero`, `marca`, `categoria`, `bss_id`, `mayor`, `id_producto_relacionado`, `rendimiento`, `modo_control`, `seguimiento_estricto`, `es_combo`)
VALUES
(9201, 'Camisa de lino beige', 'UND', '14.00', 1, '60', 'CAM-LINO-001', '24', NULL, 0, 0, '7599000009201', 'Importado', 'Proveedor Demo', 'Camisa de lino de corte relajado, ideal para climas cálidos.', 'Lino', 'Unisex', 'JTA Estudio', 9101, 1, 0, NULL, 0.0000, 'NORMAL', 0, 0),
(9202, 'Franela oversize negra', 'UND', '10.00', 1, '65', 'FRN-NEG-001', '38', NULL, 0, 0, '7599000009202', 'Importado', 'Proveedor Demo', 'Franela oversize de algodón con capucha y bolsillo canguro.', 'Algodón', 'Unisex', 'JTA Estudio', 9102, 1, 0, NULL, 0.0000, 'NORMAL', 0, 0),
(9203, 'Franela básica blanca', 'UND', '8.00', 1, '55', 'FRN-BLA-001', '45', NULL, 0, 0, '7599000009203', 'Importado', 'Proveedor Demo', 'Franela básica de algodón peinado, cuello redondo.', 'Algodón peinado', 'Unisex', 'JTA Estudio', 9102, 1, 0, NULL, 0.0000, 'NORMAL', 0, 0),
(9204, 'Pantalón cargo verde', 'UND', '17.00', 1, '65', 'PNT-CAR-001', '18', NULL, 0, 0, '7599000009204', 'Importado', 'Proveedor Demo', 'Pantalón cargo con bolsillos laterales y ajuste en tobillo.', 'Drill de algodón', 'Dama', 'JTA Estudio', 9103, 1, 0, NULL, 0.0000, 'NORMAL', 0, 0),
(9205, 'Vestido floral', 'UND', '20.00', 1, '60', 'VST-FLO-001', '12', NULL, 0, 0, '7599000009205', 'Importado', 'Proveedor Demo', 'Vestido largo con estampado floral y falda fluida.', 'Poliéster', 'Dama', 'JTA Estudio', 9104, 1, 0, NULL, 0.0000, 'NORMAL', 0, 0),
(9206, 'Bolso de cuero', 'UND', '28.00', 1, '60', 'BOL-CUE-001', '9', NULL, 0, 0, '7599000009206', 'Importado', 'Proveedor Demo', 'Bolso estructurado de cuero sintético con asas cortas.', 'Cuero sintético', 'Dama', 'JTA Accesorios', 9105, 1, 0, NULL, 0.0000, 'NORMAL', 0, 0),
(9207, 'Gorra bordada negra', 'UND', '8.50', 1, '65', 'GOR-NEG-001', '30', NULL, 0, 0, '7599000009207', 'Importado', 'Proveedor Demo', 'Gorra ajustable con bordado frontal y visera curva.', 'Algodón', 'Unisex', 'JTA Accesorios', 9106, 1, 0, NULL, 0.0000, 'NORMAL', 0, 0),
(9208, 'Lentes de sol', 'UND', '11.00', 1, '65', 'LEN-SOL-001', '22', NULL, 0, 0, '7599000009208', 'Importado', 'Proveedor Demo', 'Lentes de sol con montura liviana y protección UV400.', 'Acetato', 'Unisex', 'JTA Accesorios', 9107, 1, 0, NULL, 0.0000, 'NORMAL', 0, 0),
(9209, 'Collar dorado minimalista', 'UND', '7.00', 1, '57', 'COL-DOR-001', '26', NULL, 0, 0, '7599000009209', 'Importado', 'Proveedor Demo', 'Collar de cadena fina con baño de oro y cierre ajustable.', 'Acero inoxidable', 'Unisex', 'JTA Accesorios', 9108, 1, 0, NULL, 0.0000, 'NORMAL', 0, 0),
(9210, 'Bolso bandolera negro', 'UND', '24.00', 1, '58', 'BOL-BAN-001', '14', NULL, 0, 0, '7599000009210', 'Importado', 'Proveedor Demo', 'Bolso bandolera compacto con correa ajustable.', 'Cuero sintético', 'Dama', 'JTA Accesorios', 9105, 1, 0, NULL, 0.0000, 'NORMAL', 0, 0)
ON DUPLICATE KEY UPDATE
  `nombre` = VALUES(`nombre`), `precio_compra` = VALUES(`precio_compra`),
  `porcentaje` = VALUES(`porcentaje`), `codigo` = VALUES(`codigo`),
  `stock` = VALUES(`stock`), `activo` = VALUES(`activo`),
  `codigo_barras` = VALUES(`codigo_barras`), `descripcion` = VALUES(`descripcion`),
  `material` = VALUES(`material`), `genero` = VALUES(`genero`),
  `marca` = VALUES(`marca`), `categoria` = VALUES(`categoria`), `bss_id` = VALUES(`bss_id`);

-- Stock por sucursal (sucursal 1)
INSERT INTO `stock`
(`id`, `id_producto`, `porcentaje`, `stock`, `visible_venta`, `id_sucursal`, `bss_id`, `mayor`, `id_stock`, `id_producto_mayor`)
VALUES
(9301, 9201, '60', '24', 1, 1, 1, 0, NULL, NULL),
(9302, 9202, '65', '38', 1, 1, 1, 0, NULL, NULL),
(9303, 9203, '55', '45', 1, 1, 1, 0, NULL, NULL),
(9304, 9204, '65', '18', 1, 1, 1, 0, NULL, NULL),
(9305, 9205, '60', '12', 1, 1, 1, 0, NULL, NULL),
(9306, 9206, '60', '9', 1, 1, 1, 0, NULL, NULL),
(9307, 9207, '65', '30', 1, 1, 1, 0, NULL, NULL),
(9308, 9208, '65', '22', 1, 1, 1, 0, NULL, NULL),
(9309, 9209, '57', '26', 1, 1, 1, 0, NULL, NULL),
(9310, 9210, '58', '14', 1, 1, 1, 0, NULL, NULL)
ON DUPLICATE KEY UPDATE
  `porcentaje` = VALUES(`porcentaje`), `stock` = VALUES(`stock`),
  `visible_venta` = VALUES(`visible_venta`), `id_sucursal` = VALUES(`id_sucursal`),
  `bss_id` = VALUES(`bss_id`);

-- Publicación en la tienda (negocio 1, sucursal 1) con foto de Pexels
INSERT INTO `negocio_productos`
(`id`, `negocio_id`, `producto_id`, `sucursal_id`, `foto_url`, `estado_publicacion`)
VALUES
(9401, 1, 9201, 1, 'assets/img/productos/prueba/01-camisa-lino-beige.jpg', 1),
(9402, 1, 9202, 1, 'assets/img/productos/prueba/02-franela-oversize-negra.jpg', 1),
(9403, 1, 9203, 1, 'assets/img/productos/prueba/03-franela-basica-blanca.jpg', 1),
(9404, 1, 9204, 1, 'assets/img/productos/prueba/04-pantalon-cargo-verde.jpg', 1),
(9405, 1, 9205, 1, 'assets/img/productos/prueba/05-vestido-floral.jpg', 1),
(9406, 1, 9206, 1, 'assets/img/productos/prueba/06-bolso-cuero.jpg', 1),
(9407, 1, 9207, 1, 'assets/img/productos/prueba/07-gorra-bordada-negra.jpg', 1),
(9408, 1, 9208, 1, 'assets/img/productos/prueba/08-lentes-de-sol.jpg', 1),
(9409, 1, 9209, 1, 'assets/img/productos/prueba/09-collar-dorado.jpg', 1),
(9410, 1, 9210, 1, 'assets/img/productos/prueba/10-bolso-bandolera-negro.jpg', 1)
ON DUPLICATE KEY UPDATE
  `sucursal_id` = VALUES(`sucursal_id`), `foto_url` = VALUES(`foto_url`),
  `estado_publicacion` = VALUES(`estado_publicacion`);

-- Variaciones de talla/color para las prendas
INSERT INTO `producto_variaciones`
(`id`, `producto_id`, `bss_id`, `talla`, `color`, `codigo_barras`, `foto_url`, `activo`)
VALUES
(9501, 9201, 1, 'S',  'Beige',        '7599000009201S', NULL, 1),
(9502, 9201, 1, 'M',  'Beige',        '7599000009201M', NULL, 1),
(9503, 9201, 1, 'L',  'Beige',        '7599000009201L', NULL, 1),
(9504, 9202, 1, 'S',  'Negro',        '7599000009202S', NULL, 1),
(9505, 9202, 1, 'M',  'Negro',        '7599000009202M', NULL, 1),
(9506, 9202, 1, 'L',  'Negro',        '7599000009202L', NULL, 1),
(9507, 9202, 1, 'XL', 'Negro',        '7599000009202XL', NULL, 1),
(9508, 9203, 1, 'S',  'Blanco',       '7599000009203S', NULL, 1),
(9509, 9203, 1, 'M',  'Blanco',       '7599000009203M', NULL, 1),
(9510, 9203, 1, 'L',  'Blanco',       '7599000009203L', NULL, 1),
(9511, 9204, 1, '28', 'Verde oliva',  '759900000920428', NULL, 1),
(9512, 9204, 1, '30', 'Verde oliva',  '759900000920430', NULL, 1),
(9513, 9204, 1, '32', 'Verde oliva',  '759900000920432', NULL, 1),
(9514, 9204, 1, '34', 'Verde oliva',  '759900000920434', NULL, 1),
(9515, 9205, 1, 'S',  'Floral',       '7599000009205S', NULL, 1),
(9516, 9205, 1, 'M',  'Floral',       '7599000009205M', NULL, 1),
(9517, 9205, 1, 'L',  'Floral',       '7599000009205L', NULL, 1)
ON DUPLICATE KEY UPDATE
  `talla` = VALUES(`talla`), `color` = VALUES(`color`),
  `codigo_barras` = VALUES(`codigo_barras`), `activo` = VALUES(`activo`);
