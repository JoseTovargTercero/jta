-- ============================================================================
-- Migración 001 — Unicidad del nombre de usuario por negocio
-- Proyecto: JTA
-- Fecha: 2026-11-23
-- Carácter: aditiva e idempotente.
-- Rollback: sql/rollback_001_unicidad_usuarios.sql
--
-- El repositorio de usuarios ya validaba la unicidad en PHP, pero la base no
-- la garantizaba ante dos peticiones concurrentes. La colación
-- utf8mb4_spanish2_ci hace que la comparación sea insensible a mayúsculas.
-- ============================================================================

CREATE UNIQUE INDEX IF NOT EXISTS `uq_usuarios_bss_usuario`
    ON `usuarios` (`bss_id`, `usuario`);
