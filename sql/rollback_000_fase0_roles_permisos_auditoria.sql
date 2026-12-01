-- ============================================================================
-- Rollback de la migración 000 — Fase 0
-- Devuelve el esquema al estado previo: sin roles, sin auditoría, sin columnas
-- nuevas y sin las entradas de menú añadidas.
--
-- ADVERTENCIA: elimina los permisos, roles y el historial de auditoría.
-- Ejecutar solo con respaldo previo.
-- ============================================================================

-- 1. Entradas de menú añadidas por la migración
DELETE FROM `menu`
 WHERE `dir` IN (
   'usuarios.php',
   'roles.php',
   'auditoria.php',
   '../build/pdf/reporteDia.php',
   '../build/pdf/reporteSemana.php',
   '../build/pdf/reporteMes.php',
   '../build/pdf/reporteAno.php',
   '../build/pdf/stock.php',
   '../build/pdf/productos.php',
   '../build/pdf/precio.php'
 );

-- 2. Mapa de módulos del menú
ALTER TABLE `menu` DROP COLUMN IF EXISTS `modulo`;

-- 3. Columnas añadidas a usuarios
ALTER TABLE `usuarios`
  DROP COLUMN IF EXISTS `rol_id`,
  DROP COLUMN IF EXISTS `debe_cambiar_clave`,
  DROP COLUMN IF EXISTS `ultimo_acceso`;

-- 4. Tablas nuevas (hijos primero por la clave foránea)
DROP TABLE IF EXISTS `auditoria`;
DROP TABLE IF EXISTS `rol_permisos`;
DROP TABLE IF EXISTS `roles`;
