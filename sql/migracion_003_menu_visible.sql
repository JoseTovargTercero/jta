-- ============================================================================
-- Migración 003 — Visibilidad de ítems de menú y nueva portada
-- Proyecto: JTA
-- Fecha: 2026-11-24
-- Carácter: aditiva e idempotente.
-- Rollback: sql/rollback_003_menu_visible.sql
--
-- Añade `menu.visible` para ocultar ítems sin borrarlos ni perder permisos.
-- Oculta únicamente el acceso al POS «Vender» (dir = ventas.php).
-- Los reportes de ventas (listaVentas*.php) siguen visibles.
-- ============================================================================

ALTER TABLE `menu`
  ADD COLUMN IF NOT EXISTS `visible` tinyint(1) NOT NULL DEFAULT 1 AFTER `modulo`;

UPDATE `menu` SET `visible` = 0 WHERE `dir` = 'ventas.php';
