-- ============================================================================
-- Rollback de la migración 002 — Ola 2
-- ADVERTENCIA: elimina el kardex, las alertas y las transferencias.
-- Hacer respaldo antes.
-- ============================================================================

-- Entradas de menú
DELETE FROM `menu`
 WHERE `dir` IN ('categorias.php', 'stock_critico.php', 'kardex.php', 'transferencias.php', 'clientes.php');

-- Referencia de variante en líneas de venta
ALTER TABLE `orden_articulos` DROP COLUMN IF EXISTS `variacion_id`;
ALTER TABLE `tienda_orden_articulos` DROP COLUMN IF EXISTS `variacion_id`;

-- Transferencias
DROP TABLE IF EXISTS `transferencia_items`;
DROP TABLE IF EXISTS `transferencias_stock`;

-- Alertas y kardex
DROP TABLE IF EXISTS `stock_alertas`;
DROP TABLE IF EXISTS `stock_movimientos`;

-- Umbral y stock por variante
ALTER TABLE `stock` DROP COLUMN IF EXISTS `stock_minimo`;
DROP TABLE IF EXISTS `variacion_stock`;

-- Variantes
DROP INDEX IF EXISTS `uq_variaciones_bss_codigo` ON `producto_variaciones`;
ALTER TABLE `producto_variaciones`
  DROP COLUMN IF EXISTS `precio_ajuste`,
  DROP COLUMN IF EXISTS `stock_minimo`;

-- Categorías
DROP INDEX IF EXISTS `uq_categorias_bss_slug` ON `categorias_producto`;
ALTER TABLE `categorias_producto`
  DROP COLUMN IF EXISTS `padre_id`,
  DROP COLUMN IF EXISTS `orden`,
  DROP COLUMN IF EXISTS `activo`;
