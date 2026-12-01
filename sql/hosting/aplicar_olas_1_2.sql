-- ============================================================================
-- JTA · Despliegue en hosting — Olas 1 y 2
-- Aplica: roles/permisos/auditoría/CSRF (Ola 1) y catálogo/inventario/kardex (Ola 2)
--
-- Características:
--   · Idempotente: se puede ejecutar más de una vez sin duplicar ni fallar.
--   · Portable: MySQL 5.7+ y MariaDB 10.4+ (no usa ADD COLUMN IF NOT EXISTS).
--   · Aditivo: no borra ni modifica datos existentes de productos, ventas o clientes.
--
-- ANTES DE EJECUTAR:
--   1. Hacer copia de seguridad completa de la base.
--   2. Ejecutar con un usuario que tenga ALTER, CREATE, INDEX y REFERENCES.
--   3. Ejecutar en la base correcta (el script usa DATABASE()).
--
-- Después: ejecutar sql/hosting/verificar_olas_1_2.sql
-- Revertir: sql/hosting/rollback_olas_1_2.sql
-- ============================================================================

SET NAMES utf8mb4;

-- ============================================================================
-- 1. SEGURIDAD: roles, permisos y auditoría
-- ============================================================================
CREATE TABLE IF NOT EXISTS `roles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `bss_id` int(11) NOT NULL,
  `nombre` varchar(60) NOT NULL,
  `descripcion` varchar(255) DEFAULT NULL,
  `es_admin` tinyint(1) NOT NULL DEFAULT 0,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `creado` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_roles_bss_nombre` (`bss_id`, `nombre`),
  KEY `idx_roles_bss` (`bss_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `rol_permisos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rol_id` int(11) NOT NULL,
  `modulo` varchar(60) NOT NULL,
  `accion` varchar(30) NOT NULL,
  `permitido` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rol_permiso` (`rol_id`, `modulo`, `accion`),
  KEY `idx_rolperm_modulo` (`modulo`, `accion`),
  CONSTRAINT `fk_rolperm_rol` FOREIGN KEY (`rol_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `auditoria` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `bss_id` int(11) NOT NULL,
  `usuario_id` int(11) DEFAULT NULL,
  `accion` varchar(30) NOT NULL,
  `entidad` varchar(60) NOT NULL,
  `entidad_id` int(11) DEFAULT NULL,
  `antes_json` longtext DEFAULT NULL,
  `despues_json` longtext DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_aud_entidad` (`entidad`, `entidad_id`),
  KEY `idx_aud_bss_fecha` (`bss_id`, `created_at`),
  KEY `idx_aud_usuario` (`usuario_id`),
  CONSTRAINT `fk_aud_bss` FOREIGN KEY (`bss_id`) REFERENCES `negocio` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
-- usuarios.rol_id
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'rol_id') > 0,
  'DO 0',
  'ALTER TABLE `usuarios` ADD COLUMN `rol_id` int(11) DEFAULT NULL AFTER `nivel`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

-- usuarios.debe_cambiar_clave
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'debe_cambiar_clave') > 0,
  'DO 0',
  'ALTER TABLE `usuarios` ADD COLUMN `debe_cambiar_clave` tinyint(1) NOT NULL DEFAULT 0 AFTER `contrasena`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

-- usuarios.ultimo_acceso
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'ultimo_acceso') > 0,
  'DO 0',
  'ALTER TABLE `usuarios` ADD COLUMN `ultimo_acceso` datetime DEFAULT NULL AFTER `debe_cambiar_clave`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

-- menu.modulo
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'menu' AND COLUMN_NAME = 'modulo') > 0,
  'DO 0',
  'ALTER TABLE `menu` ADD COLUMN `modulo` varchar(60) DEFAULT NULL AFTER `dir`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

-- ============================================================================
-- 2. Roles base y permisos por defecto
-- ============================================================================
INSERT IGNORE INTO `roles` (`bss_id`, `nombre`, `descripcion`, `es_admin`, `activo`)
SELECT `id`, 'Administrador', 'Acceso total al panel', 1, 1 FROM `negocio`;

INSERT IGNORE INTO `roles` (`bss_id`, `nombre`, `descripcion`, `es_admin`, `activo`)
SELECT `id`, 'Ventas', 'Punto de venta, clientes y consulta de catálogo', 0, 1 FROM `negocio`;

INSERT IGNORE INTO `roles` (`bss_id`, `nombre`, `descripcion`, `es_admin`, `activo`)
SELECT `id`, 'Almacén', 'Catálogo, stock, pedidos y envíos', 0, 1 FROM `negocio`;

INSERT IGNORE INTO `roles` (`bss_id`, `nombre`, `descripcion`, `es_admin`, `activo`)
SELECT `id`, 'Contabilidad', 'Pagos, facturación, reportes y auditoría', 0, 1 FROM `negocio`;

INSERT IGNORE INTO `rol_permisos` (`rol_id`, `modulo`, `accion`, `permitido`)
SELECT r.`id`, p.`modulo`, p.`accion`, 1
FROM `roles` r
CROSS JOIN (
            SELECT 'ventas' AS `modulo`, 'ver' AS `accion`
  UNION ALL SELECT 'ventas', 'crear'
  UNION ALL SELECT 'ventas', 'editar'
  UNION ALL SELECT 'catalogo', 'ver'
  UNION ALL SELECT 'stock', 'ver'
  UNION ALL SELECT 'pedidos', 'ver'
  UNION ALL SELECT 'clientes', 'ver'
  UNION ALL SELECT 'clientes', 'crear'
  UNION ALL SELECT 'clientes', 'editar'
  UNION ALL SELECT 'reportes', 'ver'
) p
WHERE r.`nombre` = 'Ventas' AND r.`es_admin` = 0;

INSERT IGNORE INTO `rol_permisos` (`rol_id`, `modulo`, `accion`, `permitido`)
SELECT r.`id`, p.`modulo`, p.`accion`, 1
FROM `roles` r
CROSS JOIN (
            SELECT 'catalogo' AS `modulo`, 'ver' AS `accion`
  UNION ALL SELECT 'catalogo', 'crear'
  UNION ALL SELECT 'catalogo', 'editar'
  UNION ALL SELECT 'stock', 'ver'
  UNION ALL SELECT 'stock', 'editar'
  UNION ALL SELECT 'stock', 'transferir'
  UNION ALL SELECT 'pedidos', 'ver'
  UNION ALL SELECT 'pedidos', 'editar'
  UNION ALL SELECT 'envios', 'ver'
  UNION ALL SELECT 'envios', 'editar'
  UNION ALL SELECT 'reportes', 'ver'
) p
WHERE r.`nombre` = 'Almacén' AND r.`es_admin` = 0;

INSERT IGNORE INTO `rol_permisos` (`rol_id`, `modulo`, `accion`, `permitido`)
SELECT r.`id`, p.`modulo`, p.`accion`, 1
FROM `roles` r
CROSS JOIN (
            SELECT 'ventas' AS `modulo`, 'ver' AS `accion`
  UNION ALL SELECT 'ventas', 'exportar'
  UNION ALL SELECT 'clientes', 'ver'
  UNION ALL SELECT 'pagos', 'ver'
  UNION ALL SELECT 'pagos', 'verificar'
  UNION ALL SELECT 'facturacion', 'ver'
  UNION ALL SELECT 'facturacion', 'emitir'
  UNION ALL SELECT 'facturacion', 'anular'
  UNION ALL SELECT 'reportes', 'ver'
  UNION ALL SELECT 'reportes', 'exportar'
  UNION ALL SELECT 'auditoria', 'ver'
) p
WHERE r.`nombre` = 'Contabilidad' AND r.`es_admin` = 0;

-- ============================================================================
-- 3. Inventario: stock por variante, kardex, alertas y transferencias
-- ============================================================================
CREATE TABLE IF NOT EXISTS `variacion_stock` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `variacion_id` int(11) NOT NULL,
  `sucursal_id` int(11) NOT NULL,
  `bss_id` int(11) NOT NULL,
  `stock` decimal(15,4) NOT NULL DEFAULT 0.0000,
  `stock_minimo` decimal(15,4) DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_variacion_stock` (`variacion_id`, `sucursal_id`),
  KEY `idx_var_stock_bss` (`bss_id`, `sucursal_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `stock_movimientos` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `bss_id` int(11) NOT NULL,
  `sucursal_id` int(11) NOT NULL,
  `producto_id` int(11) DEFAULT NULL,
  `variacion_id` int(11) DEFAULT NULL,
  `tipo` enum('ENTRADA','SALIDA','AJUSTE','RESERVA','LIBERACION','VENTA','DEVOLUCION','TRANSFERENCIA','MERMA') NOT NULL,
  `cantidad` decimal(15,4) NOT NULL,
  `stock_anterior` decimal(15,4) DEFAULT NULL,
  `stock_nuevo` decimal(15,4) DEFAULT NULL,
  `referencia_tipo` varchar(30) DEFAULT NULL,
  `referencia_id` int(11) DEFAULT NULL,
  `usuario_id` int(11) DEFAULT NULL,
  `notas` varchar(255) DEFAULT NULL,
  `creado` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_kardex_bss_fecha` (`bss_id`, `creado`),
  KEY `idx_kardex_producto` (`bss_id`, `producto_id`, `creado`),
  KEY `idx_kardex_variacion` (`variacion_id`, `sucursal_id`),
  KEY `idx_kardex_sucursal` (`bss_id`, `sucursal_id`, `creado`),
  KEY `idx_kardex_referencia` (`referencia_tipo`, `referencia_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `stock_alertas` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `bss_id` int(11) NOT NULL,
  `sucursal_id` int(11) NOT NULL,
  `producto_id` int(11) NOT NULL,
  `variacion_id` int(11) NOT NULL DEFAULT 0,
  `nivel` enum('MINIMO','CRITICO') NOT NULL DEFAULT 'MINIMO',
  `stock_actual` decimal(15,4) NOT NULL DEFAULT 0.0000,
  `estado` enum('ACTIVA','RESUELTA') NOT NULL DEFAULT 'ACTIVA',
  `creada_at` datetime NOT NULL DEFAULT current_timestamp(),
  `resuelta_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_stock_alerta` (`bss_id`, `sucursal_id`, `producto_id`, `variacion_id`),
  KEY `idx_stock_alerta_estado` (`bss_id`, `estado`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `transferencias_stock` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `bss_id` int(11) NOT NULL,
  `origen_sucursal_id` int(11) NOT NULL,
  `destino_sucursal_id` int(11) NOT NULL,
  `estado` enum('SOLICITADA','APROBADA','RECIBIDA','ANULADA') NOT NULL DEFAULT 'SOLICITADA',
  `solicitado_por` int(11) DEFAULT NULL,
  `aprobado_por` int(11) DEFAULT NULL,
  `recibido_por` int(11) DEFAULT NULL,
  `notas` varchar(255) DEFAULT NULL,
  `creado` datetime NOT NULL DEFAULT current_timestamp(),
  `actualizado` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_transf_bss_estado` (`bss_id`, `estado`),
  KEY `idx_transf_origen` (`bss_id`, `origen_sucursal_id`),
  KEY `idx_transf_destino` (`bss_id`, `destino_sucursal_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `transferencia_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `transferencia_id` int(11) NOT NULL,
  `producto_id` int(11) NOT NULL,
  `variacion_id` int(11) NOT NULL DEFAULT 0,
  `cantidad` decimal(15,4) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_transferencia_item` (`transferencia_id`, `producto_id`, `variacion_id`),
  CONSTRAINT `fk_transferencia_item` FOREIGN KEY (`transferencia_id`)
    REFERENCES `transferencias_stock` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ============================================================================
-- 4. Catálogo: categorías, variantes y líneas de venta
-- ============================================================================-- categorias_producto.padre_id
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'categorias_producto' AND COLUMN_NAME = 'padre_id') > 0,
  'DO 0',
  'ALTER TABLE `categorias_producto` ADD COLUMN `padre_id` int(11) DEFAULT NULL AFTER `bss_id`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

-- categorias_producto.orden
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'categorias_producto' AND COLUMN_NAME = 'orden') > 0,
  'DO 0',
  'ALTER TABLE `categorias_producto` ADD COLUMN `orden` int(11) NOT NULL DEFAULT 0 AFTER `grupo`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

-- categorias_producto.activo
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'categorias_producto' AND COLUMN_NAME = 'activo') > 0,
  'DO 0',
  'ALTER TABLE `categorias_producto` ADD COLUMN `activo` tinyint(1) NOT NULL DEFAULT 1 AFTER `orden`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

-- índice categorias_producto.uq_categorias_bss_slug
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'categorias_producto' AND INDEX_NAME = 'uq_categorias_bss_slug') > 0,
  'DO 0',
  'CREATE UNIQUE INDEX `uq_categorias_bss_slug` ON `categorias_producto` (`bss_id`, `slug`)'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

-- producto_variaciones.precio_ajuste
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'producto_variaciones' AND COLUMN_NAME = 'precio_ajuste') > 0,
  'DO 0',
  'ALTER TABLE `producto_variaciones` ADD COLUMN `precio_ajuste` decimal(15,4) NOT NULL DEFAULT 0 AFTER `codigo_barras`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

-- producto_variaciones.stock_minimo
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'producto_variaciones' AND COLUMN_NAME = 'stock_minimo') > 0,
  'DO 0',
  'ALTER TABLE `producto_variaciones` ADD COLUMN `stock_minimo` decimal(15,4) DEFAULT NULL AFTER `activo`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

-- índice producto_variaciones.uq_variaciones_bss_codigo
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'producto_variaciones' AND INDEX_NAME = 'uq_variaciones_bss_codigo') > 0,
  'DO 0',
  'CREATE UNIQUE INDEX `uq_variaciones_bss_codigo` ON `producto_variaciones` (`bss_id`, `codigo_barras`)'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

-- stock.stock_minimo
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock' AND COLUMN_NAME = 'stock_minimo') > 0,
  'DO 0',
  'ALTER TABLE `stock` ADD COLUMN `stock_minimo` decimal(15,4) DEFAULT NULL AFTER `stock`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

-- orden_articulos.variacion_id
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orden_articulos' AND COLUMN_NAME = 'variacion_id') > 0,
  'DO 0',
  'ALTER TABLE `orden_articulos` ADD COLUMN `variacion_id` int(11) DEFAULT NULL AFTER `product_id`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

-- tienda_orden_articulos.variacion_id
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tienda_orden_articulos' AND COLUMN_NAME = 'variacion_id') > 0,
  'DO 0',
  'ALTER TABLE `tienda_orden_articulos` ADD COLUMN `variacion_id` int(11) DEFAULT NULL AFTER `product_id`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

-- ============================================================================
-- 5. Unicidad del nombre de usuario por negocio
-- ============================================================================-- índice usuarios.uq_usuarios_bss_usuario
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND INDEX_NAME = 'uq_usuarios_bss_usuario') > 0,
  'DO 0',
  'CREATE UNIQUE INDEX `uq_usuarios_bss_usuario` ON `usuarios` (`bss_id`, `usuario`)'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

-- ============================================================================
-- 6. Menú: módulos, seguridad y reportes
-- ============================================================================
UPDATE `menu` SET `modulo` = 'ventas'
 WHERE `modulo` IS NULL AND `dir` IN ('ventas.php', 'listaVentas.php', 'listaVentas_semana.php', 'listaVentas_mes.php', 'detallesVenta.php');

UPDATE `menu` SET `modulo` = 'catalogo'
 WHERE `modulo` IS NULL AND `dir` IN ('productos.php', 'nuevoProducto.php', 'tienda_productos.php');

UPDATE `menu` SET `modulo` = 'stock'
 WHERE `modulo` IS NULL AND `dir` = 'modificar_stock.php';

UPDATE `menu` SET `modulo` = 'pedidos'
 WHERE `modulo` IS NULL AND `dir` IN ('tienda_pedidos.php', 'tienda_chat.php');

UPDATE `menu` SET `modulo` = 'configuracion'
 WHERE `modulo` IS NULL AND `dir` IN ('configuracion.php', 'cambiar_tasas.php', 'tienda_configuracion.php', 'tienda_publicidad.php');

UPDATE `menu` SET `modulo` = 'envios'
 WHERE `modulo` IS NULL AND `dir` IN ('tienda_planes_entrega.php', 'tienda_transportistas.php');

INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
SELECT 'Seguridad', 'Usuarios', 'usuarios.php', 'people-outline', 0, 'usuarios' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `menu` WHERE `dir` = 'usuarios.php');

INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
SELECT 'Seguridad', 'Roles y permisos', 'roles.php', 'shield-checkmark-outline', 0, 'roles' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `menu` WHERE `dir` = 'roles.php');

INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
SELECT 'Seguridad', 'Auditoría', 'auditoria.php', 'document-text-outline', 0, 'auditoria' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `menu` WHERE `dir` = 'auditoria.php');

INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
SELECT 'Reportes', 'Cierre de jornada', '../build/pdf/reporteDia.php', 'document-outline', 0, 'reportes' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `menu` WHERE `dir` = '../build/pdf/reporteDia.php');

INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
SELECT 'Reportes', 'Ventas de la semana (PDF)', '../build/pdf/reporteSemana.php', 'calendar-outline', 0, 'reportes' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `menu` WHERE `dir` = '../build/pdf/reporteSemana.php');

INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
SELECT 'Reportes', 'Ventas del mes (PDF)', '../build/pdf/reporteMes.php', 'calendar-number-outline', 0, 'reportes' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `menu` WHERE `dir` = '../build/pdf/reporteMes.php');

INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
SELECT 'Reportes', 'Ventas del año (PDF)', '../build/pdf/reporteAno.php', 'stats-chart-outline', 0, 'reportes' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `menu` WHERE `dir` = '../build/pdf/reporteAno.php');

INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
SELECT 'Reportes', 'Stock (PDF)', '../build/pdf/stock.php', 'cube-outline', 0, 'reportes' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `menu` WHERE `dir` = '../build/pdf/stock.php');

INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
SELECT 'Reportes', 'Productos (PDF)', '../build/pdf/productos.php', 'pricetags-outline', 0, 'reportes' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `menu` WHERE `dir` = '../build/pdf/productos.php');

INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
SELECT 'Reportes', 'Precios (PDF)', '../build/pdf/precio.php', 'cash-outline', 0, 'reportes' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `menu` WHERE `dir` = '../build/pdf/precio.php');

INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
SELECT 'stock', 'Categorías', 'categorias.php', 'folder-open-outline', 0, 'catalogo' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `menu` WHERE `dir` = 'categorias.php');

INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
SELECT 'stock', 'Stock crítico', 'stock_critico.php', 'alert-circle-outline', 0, 'stock' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `menu` WHERE `dir` = 'stock_critico.php');

INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
SELECT 'stock', 'Kardex', 'kardex.php', 'swap-horizontal-outline', 0, 'stock' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `menu` WHERE `dir` = 'kardex.php');

INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
SELECT 'stock', 'Transferencias', 'transferencias.php', 'repeat-outline', 0, 'stock' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `menu` WHERE `dir` = 'transferencias.php');

INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
SELECT 'Clientes', 'Clientes', 'clientes.php', 'person-outline', 0, 'clientes' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `menu` WHERE `dir` = 'clientes.php');

-- ============================================================================
-- 6b. Visibilidad del menú: ocultar el POS «Vender»
--     (los reportes de ventas siguen visibles; no se borra ningún ítem)
-- ============================================================================
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'menu' AND COLUMN_NAME = 'visible') > 0,
  'DO 0',
  'ALTER TABLE `menu` ADD COLUMN `visible` tinyint(1) NOT NULL DEFAULT 1 AFTER `modulo`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

UPDATE `menu` SET `visible` = 0 WHERE `dir` = 'ventas.php';

-- ============================================================================
-- 7. Comprobación final rápida
-- ============================================================================
SELECT 'Olas 1 y 2 aplicadas correctamente' AS resultado,
       (SELECT COUNT(*) FROM `roles`) AS roles,
       (SELECT COUNT(*) FROM `rol_permisos`) AS permisos,
       (SELECT COUNT(*) FROM `menu` WHERE `dir` IN (
          'usuarios.php','roles.php','auditoria.php',
          '../build/pdf/reporteDia.php','../build/pdf/reporteSemana.php','../build/pdf/reporteMes.php',
          '../build/pdf/reporteAno.php','../build/pdf/stock.php','../build/pdf/productos.php','../build/pdf/precio.php',
          'categorias.php','stock_critico.php','kardex.php','transferencias.php','clientes.php'
       )) AS items_nuevos;
