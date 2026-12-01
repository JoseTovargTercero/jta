-- ============================================================================
-- JTA · Menú: ocultar el POS «Vender» y dejar lista la portada inicio.php
-- Incremental e idempotente. Ejecutar después de aplicar_olas_1_2.sql.
--
-- · Añade menu.visible (1 = visible, 0 = oculto) sin borrar ítems ni permisos.
-- · Oculta únicamente el acceso al POS (dir = ventas.php).
-- · Los reportes de ventas (listaVentas*.php) siguen visibles.
-- · La portada inicio.php no necesita fila de menú: se llega por el logo y
--   tras iniciar sesión.
-- ============================================================================

SET NAMES utf8mb4;

SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'menu' AND COLUMN_NAME = 'visible') > 0,
  'DO 0',
  'ALTER TABLE `menu` ADD COLUMN `visible` tinyint(1) NOT NULL DEFAULT 1 AFTER `modulo`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

UPDATE `menu` SET `visible` = 0 WHERE `dir` = 'ventas.php';

SELECT 'Menú actualizado: POS oculto y portada inicio.php lista' AS resultado,
       (SELECT COUNT(*) FROM `menu` WHERE `dir` = 'ventas.php' AND `visible` = 0) AS pos_oculto,
       (SELECT COUNT(*) FROM `menu` WHERE `dir` LIKE 'listaVentas%' AND `visible` = 1) AS reportes_visibles;
