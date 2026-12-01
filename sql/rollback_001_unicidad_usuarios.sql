-- ============================================================================
-- Rollback de la migración 001 — Unicidad del nombre de usuario por negocio
-- ============================================================================

DROP INDEX IF EXISTS `uq_usuarios_bss_usuario` ON `usuarios`;
