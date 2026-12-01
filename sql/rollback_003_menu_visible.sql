-- ============================================================================
-- Rollback de la migración 003
-- ============================================================================

UPDATE `menu` SET `visible` = 1 WHERE `dir` = 'ventas.php';

ALTER TABLE `menu` DROP COLUMN IF EXISTS `visible`;
