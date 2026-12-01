-- ============================================================================
-- JTA · Rollback de las Olas 1 y 2
-- ADVERTENCIA: elimina kardex, alertas, transferencias, roles y auditoría.
-- Hacer copia de seguridad antes. No revierte datos de ventas ni productos.
-- ============================================================================

SET NAMES utf8mb4;

DELETE FROM `menu`
 WHERE `dir` IN (
   'usuarios.php','roles.php','auditoria.php',
   '../build/pdf/reporteDia.php','../build/pdf/reporteSemana.php','../build/pdf/reporteMes.php',
   '../build/pdf/reporteAno.php','../build/pdf/stock.php','../build/pdf/productos.php','../build/pdf/precio.php',
   'categorias.php','stock_critico.php','kardex.php','transferencias.php','clientes.php'
 );

DROP TABLE IF EXISTS `transferencia_items`;
DROP TABLE IF EXISTS `transferencias_stock`;
DROP TABLE IF EXISTS `stock_alertas`;
DROP TABLE IF EXISTS `stock_movimientos`;
DROP TABLE IF EXISTS `variacion_stock`;
-- índice usuarios.uq_usuarios_bss_usuario
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND INDEX_NAME = 'uq_usuarios_bss_usuario') = 0,
  'DO 0',
  'DROP INDEX `uq_usuarios_bss_usuario` ON `usuarios`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

-- índice producto_variaciones.uq_variaciones_bss_codigo
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'producto_variaciones' AND INDEX_NAME = 'uq_variaciones_bss_codigo') = 0,
  'DO 0',
  'DROP INDEX `uq_variaciones_bss_codigo` ON `producto_variaciones`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

-- índice categorias_producto.uq_categorias_bss_slug
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'categorias_producto' AND INDEX_NAME = 'uq_categorias_bss_slug') = 0,
  'DO 0',
  'DROP INDEX `uq_categorias_bss_slug` ON `categorias_producto`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

-- usuarios.rol_id
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'rol_id') = 0,
  'DO 0',
  'ALTER TABLE `usuarios` DROP COLUMN `rol_id`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

-- usuarios.debe_cambiar_clave
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'debe_cambiar_clave') = 0,
  'DO 0',
  'ALTER TABLE `usuarios` DROP COLUMN `debe_cambiar_clave`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

-- usuarios.ultimo_acceso
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'ultimo_acceso') = 0,
  'DO 0',
  'ALTER TABLE `usuarios` DROP COLUMN `ultimo_acceso`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

-- menu.modulo
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'menu' AND COLUMN_NAME = 'modulo') = 0,
  'DO 0',
  'ALTER TABLE `menu` DROP COLUMN `modulo`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

-- categorias_producto.padre_id
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'categorias_producto' AND COLUMN_NAME = 'padre_id') = 0,
  'DO 0',
  'ALTER TABLE `categorias_producto` DROP COLUMN `padre_id`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

-- categorias_producto.orden
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'categorias_producto' AND COLUMN_NAME = 'orden') = 0,
  'DO 0',
  'ALTER TABLE `categorias_producto` DROP COLUMN `orden`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

-- categorias_producto.activo
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'categorias_producto' AND COLUMN_NAME = 'activo') = 0,
  'DO 0',
  'ALTER TABLE `categorias_producto` DROP COLUMN `activo`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

-- producto_variaciones.precio_ajuste
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'producto_variaciones' AND COLUMN_NAME = 'precio_ajuste') = 0,
  'DO 0',
  'ALTER TABLE `producto_variaciones` DROP COLUMN `precio_ajuste`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

-- producto_variaciones.stock_minimo
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'producto_variaciones' AND COLUMN_NAME = 'stock_minimo') = 0,
  'DO 0',
  'ALTER TABLE `producto_variaciones` DROP COLUMN `stock_minimo`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

-- stock.stock_minimo
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock' AND COLUMN_NAME = 'stock_minimo') = 0,
  'DO 0',
  'ALTER TABLE `stock` DROP COLUMN `stock_minimo`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

-- orden_articulos.variacion_id
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orden_articulos' AND COLUMN_NAME = 'variacion_id') = 0,
  'DO 0',
  'ALTER TABLE `orden_articulos` DROP COLUMN `variacion_id`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

-- tienda_orden_articulos.variacion_id
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tienda_orden_articulos' AND COLUMN_NAME = 'variacion_id') = 0,
  'DO 0',
  'ALTER TABLE `tienda_orden_articulos` DROP COLUMN `variacion_id`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;


DROP TABLE IF EXISTS `auditoria`;
DROP TABLE IF EXISTS `rol_permisos`;
DROP TABLE IF EXISTS `roles`;

SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'menu' AND COLUMN_NAME = 'visible') = 0,
  'DO 0',
  'ALTER TABLE `menu` DROP COLUMN `visible`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

SELECT 'Rollback de Olas 1 y 2 completado' AS resultado;