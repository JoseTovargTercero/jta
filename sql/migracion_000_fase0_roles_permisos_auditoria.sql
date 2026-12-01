-- ============================================================================
-- Migración 000 — Fase 0: roles, permisos por acción, auditoría y base de CSRF
-- Proyecto: JTA
-- Fecha: 2026-11-23
-- Carácter: aditiva e idempotente (se puede ejecutar más de una vez).
-- Rollback: sql/rollback_000_fase0_roles_permisos_auditoria.sql
-- Base de pruebas: jta_test (se recrea desde jta_schema.sql en cada ejecución).
-- ============================================================================

-- ---------------------------------------------------------------------------
-- 1. Roles por negocio
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `roles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `bss_id` int(11) NOT NULL,
  `nombre` varchar(60) NOT NULL,
  `descripcion` varchar(255) DEFAULT NULL,
  `es_admin` tinyint(1) NOT NULL DEFAULT 0,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `creado` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_roles_bss_nombre` (`bss_id`, `nombre`),
  KEY `idx_roles_bss` (`bss_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish2_ci;

-- ---------------------------------------------------------------------------
-- 2. Permisos concedidos por rol (clave lógica: modulo + accion)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `rol_permisos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rol_id` int(11) NOT NULL,
  `modulo` varchar(60) NOT NULL,
  `accion` varchar(30) NOT NULL,
  `permitido` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rol_permiso` (`rol_id`, `modulo`, `accion`),
  KEY `idx_rolperm_modulo` (`modulo`, `accion`),
  CONSTRAINT `fk_rolperm_rol` FOREIGN KEY (`rol_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish2_ci;

-- ---------------------------------------------------------------------------
-- 3. Auditoría de acciones sensibles
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `auditoria` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `bss_id` int(11) NOT NULL,
  `usuario_id` int(11) DEFAULT NULL,
  `accion` varchar(30) NOT NULL,
  `entidad` varchar(60) NOT NULL,
  `entidad_id` int(11) DEFAULT NULL,
  `antes_json` longtext DEFAULT NULL,
  `despues_json` longtext DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_aud_entidad` (`entidad`, `entidad_id`),
  KEY `idx_aud_bss_fecha` (`bss_id`, `created_at`),
  KEY `idx_aud_usuario` (`usuario_id`),
  CONSTRAINT `fk_aud_bss` FOREIGN KEY (`bss_id`) REFERENCES `negocio` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish2_ci;

-- ---------------------------------------------------------------------------
-- 4. Columnas nuevas en usuarios y menú (compatibles hacia atrás)
-- ---------------------------------------------------------------------------
ALTER TABLE `usuarios`
  ADD COLUMN IF NOT EXISTS `rol_id` int(11) DEFAULT NULL AFTER `nivel`,
  ADD COLUMN IF NOT EXISTS `debe_cambiar_clave` tinyint(1) NOT NULL DEFAULT 0 AFTER `contrasena`,
  ADD COLUMN IF NOT EXISTS `ultimo_acceso` datetime DEFAULT NULL AFTER `debe_cambiar_clave`;

ALTER TABLE `menu`
  ADD COLUMN IF NOT EXISTS `modulo` varchar(60) DEFAULT NULL AFTER `dir`;

-- ---------------------------------------------------------------------------
-- 5. Roles base (uno por negocio). es_admin = 1 concede todo.
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO `roles` (`bss_id`, `nombre`, `descripcion`, `es_admin`, `activo`)
SELECT `id`, 'Administrador', 'Acceso total al panel', 1, 1 FROM `negocio`;

INSERT IGNORE INTO `roles` (`bss_id`, `nombre`, `descripcion`, `es_admin`, `activo`)
SELECT `id`, 'Ventas', 'Punto de venta, clientes y consulta de catálogo', 0, 1 FROM `negocio`;

INSERT IGNORE INTO `roles` (`bss_id`, `nombre`, `descripcion`, `es_admin`, `activo`)
SELECT `id`, 'Almacén', 'Catálogo, stock, pedidos y envíos', 0, 1 FROM `negocio`;

INSERT IGNORE INTO `roles` (`bss_id`, `nombre`, `descripcion`, `es_admin`, `activo`)
SELECT `id`, 'Contabilidad', 'Pagos, facturación, reportes y auditoría', 0, 1 FROM `negocio`;

-- ---------------------------------------------------------------------------
-- 6. Permisos por defecto de los roles base
--    (el rol Administrador no los necesita: es_admin = 1)
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO `rol_permisos` (`rol_id`, `modulo`, `accion`, `permitido`)
SELECT r.`id`, p.`modulo`, p.`accion`, 1
FROM `roles` r
CROSS JOIN (
            SELECT 'ventas' AS `modulo`, 'ver' AS `accion`
  UNION ALL SELECT 'ventas', 'crear'
  UNION ALL SELECT 'ventas', 'editar'
  UNION ALL SELECT 'catalogo', 'ver'
  UNION ALL SELECT 'stock', 'ver'
  UNION ALL SELECT 'pedidos', 'ver'
  UNION ALL SELECT 'clientes', 'ver'
  UNION ALL SELECT 'clientes', 'crear'
  UNION ALL SELECT 'clientes', 'editar'
  UNION ALL SELECT 'reportes', 'ver'
) p
WHERE r.`nombre` = 'Ventas' AND r.`es_admin` = 0;

INSERT IGNORE INTO `rol_permisos` (`rol_id`, `modulo`, `accion`, `permitido`)
SELECT r.`id`, p.`modulo`, p.`accion`, 1
FROM `roles` r
CROSS JOIN (
            SELECT 'catalogo' AS `modulo`, 'ver' AS `accion`
  UNION ALL SELECT 'catalogo', 'crear'
  UNION ALL SELECT 'catalogo', 'editar'
  UNION ALL SELECT 'stock', 'ver'
  UNION ALL SELECT 'stock', 'editar'
  UNION ALL SELECT 'stock', 'transferir'
  UNION ALL SELECT 'pedidos', 'ver'
  UNION ALL SELECT 'pedidos', 'editar'
  UNION ALL SELECT 'envios', 'ver'
  UNION ALL SELECT 'envios', 'editar'
  UNION ALL SELECT 'reportes', 'ver'
) p
WHERE r.`nombre` = 'Almacén' AND r.`es_admin` = 0;

INSERT IGNORE INTO `rol_permisos` (`rol_id`, `modulo`, `accion`, `permitido`)
SELECT r.`id`, p.`modulo`, p.`accion`, 1
FROM `roles` r
CROSS JOIN (
            SELECT 'ventas' AS `modulo`, 'ver' AS `accion`
  UNION ALL SELECT 'ventas', 'exportar'
  UNION ALL SELECT 'clientes', 'ver'
  UNION ALL SELECT 'pagos', 'ver'
  UNION ALL SELECT 'pagos', 'verificar'
  UNION ALL SELECT 'facturacion', 'ver'
  UNION ALL SELECT 'facturacion', 'emitir'
  UNION ALL SELECT 'facturacion', 'anular'
  UNION ALL SELECT 'reportes', 'ver'
  UNION ALL SELECT 'reportes', 'exportar'
  UNION ALL SELECT 'auditoria', 'ver'
) p
WHERE r.`nombre` = 'Contabilidad' AND r.`es_admin` = 0;

-- ---------------------------------------------------------------------------
-- 7. Mapa módulo -> permisos para los ítems de menú existentes
-- ---------------------------------------------------------------------------
UPDATE `menu` SET `modulo` = 'ventas'
 WHERE `modulo` IS NULL AND `dir` IN ('ventas.php', 'listaVentas.php', 'listaVentas_semana.php', 'listaVentas_mes.php', 'detallesVenta.php');

UPDATE `menu` SET `modulo` = 'catalogo'
 WHERE `modulo` IS NULL AND `dir` IN ('productos.php', 'nuevoProducto.php', 'tienda_productos.php');

UPDATE `menu` SET `modulo` = 'stock'
 WHERE `modulo` IS NULL AND `dir` = 'modificar_stock.php';

UPDATE `menu` SET `modulo` = 'pedidos'
 WHERE `modulo` IS NULL AND `dir` IN ('tienda_pedidos.php', 'tienda_chat.php');

UPDATE `menu` SET `modulo` = 'configuracion'
 WHERE `modulo` IS NULL AND `dir` IN ('configuracion.php', 'cambiar_tasas.php', 'tienda_configuracion.php', 'tienda_publicidad.php');

UPDATE `menu` SET `modulo` = 'envios'
 WHERE `modulo` IS NULL AND `dir` IN ('tienda_planes_entrega.php', 'tienda_transportistas.php');

-- ---------------------------------------------------------------------------
-- 8. Nuevas entradas de menú: Seguridad y Reportes
-- ---------------------------------------------------------------------------
INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
SELECT 'Seguridad', 'Usuarios', 'usuarios.php', 'people-outline', 0, 'usuarios' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `menu` WHERE `dir` = 'usuarios.php');

INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
SELECT 'Seguridad', 'Roles y permisos', 'roles.php', 'shield-checkmark-outline', 0, 'roles' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `menu` WHERE `dir` = 'roles.php');

INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
SELECT 'Seguridad', 'Auditoría', 'auditoria.php', 'document-text-outline', 0, 'auditoria' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `menu` WHERE `dir` = 'auditoria.php');

INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
SELECT 'Reportes', 'Cierre de jornada', '../build/pdf/reporteDia.php', 'document-outline', 0, 'reportes' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `menu` WHERE `dir` = '../build/pdf/reporteDia.php');

INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
SELECT 'Reportes', 'Ventas de la semana (PDF)', '../build/pdf/reporteSemana.php', 'calendar-outline', 0, 'reportes' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `menu` WHERE `dir` = '../build/pdf/reporteSemana.php');

INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
SELECT 'Reportes', 'Ventas del mes (PDF)', '../build/pdf/reporteMes.php', 'calendar-number-outline', 0, 'reportes' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `menu` WHERE `dir` = '../build/pdf/reporteMes.php');

INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
SELECT 'Reportes', 'Ventas del año (PDF)', '../build/pdf/reporteAno.php', 'stats-chart-outline', 0, 'reportes' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `menu` WHERE `dir` = '../build/pdf/reporteAno.php');

INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
SELECT 'Reportes', 'Stock (PDF)', '../build/pdf/stock.php', 'cube-outline', 0, 'reportes' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `menu` WHERE `dir` = '../build/pdf/stock.php');

INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
SELECT 'Reportes', 'Productos (PDF)', '../build/pdf/productos.php', 'pricetags-outline', 0, 'reportes' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `menu` WHERE `dir` = '../build/pdf/productos.php');

INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
SELECT 'Reportes', 'Precios (PDF)', '../build/pdf/precio.php', 'cash-outline', 0, 'reportes' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `menu` WHERE `dir` = '../build/pdf/precio.php');

-- ---------------------------------------------------------------------------
-- 9. Ítems internos que no deben mostrarse en el menú (defensivo)
-- ---------------------------------------------------------------------------
UPDATE `menu` SET `modulo` = 'pedidos'
 WHERE `modulo` IS NULL AND `dir` = '#';
