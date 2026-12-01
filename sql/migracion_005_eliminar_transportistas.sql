-- Migración 005: retirar el módulo de transportistas
-- Aplicada: 2026-11-30
-- Respaldo completo previo: C:\xampp\backups\jta_full_20261130_122656.sql
-- Respaldo de código previo: C:\xampp\backups\code_before_remove_transportista_20261130_122728.zip
--
-- El flujo de pedidos delivery queda: 1 → 2 → 3 → 4.
-- Las tablas estaban vacías.

DELETE FROM `menu` WHERE `dir` = 'tienda_transportistas.php';

DROP TABLE IF EXISTS `transportista_servicios`;
DROP TABLE IF EXISTS `transportista_tokens`;
DROP TABLE IF EXISTS `transportista_ubicaciones`;
DROP TABLE IF EXISTS `transportista_por_negocio`;
DROP TABLE IF EXISTS `transportistas`;
