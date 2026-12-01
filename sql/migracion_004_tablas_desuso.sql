-- Migración 004: retirar tablas sin uso
-- Aplicada: 2026-11-30
-- Respaldo completo previo: C:\xampp\backups\jta_full_20261130_120221.sql
--
-- Las tablas se conservan renombradas para validar la aplicación antes de
-- eliminarlas definitivamente. No tienen claves foráneas entrantes.

RENAME TABLE
  `tienda_historial_puntos` TO `zz_backup_tienda_historial_puntos`,
  `tienda_chat_mensajes_automaticos` TO `zz_backup_tienda_chat_mensajes_automaticos`;

-- Después de validar login, chat, ventas y pedidos durante unos días,
-- ejecutar manualmente:
--
-- DROP TABLE `zz_backup_tienda_historial_puntos`;
-- DROP TABLE `zz_backup_tienda_chat_mensajes_automaticos`;
--
-- Rollback:
-- RENAME TABLE
--   `zz_backup_tienda_historial_puntos` TO `tienda_historial_puntos`,
--   `zz_backup_tienda_chat_mensajes_automaticos` TO `tienda_chat_mensajes_automaticos`;
