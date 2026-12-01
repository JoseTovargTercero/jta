-- ============================================================================
-- JTA · Rollback del ajuste de menú y portada
-- Vuelve a mostrar el POS y elimina menu.visible.
-- ============================================================================

SET NAMES utf8mb4;

UPDATE `menu` SET `visible` = 1 WHERE `dir` = 'ventas.php';

SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'menu' AND COLUMN_NAME = 'visible') = 0,
  'DO 0',
  'ALTER TABLE `menu` DROP COLUMN `visible`'
);
PREPARE jta_stmt FROM @sql; EXECUTE jta_stmt; DEALLOCATE PREPARE jta_stmt;

SELECT 'Menú restaurado' AS resultado;
