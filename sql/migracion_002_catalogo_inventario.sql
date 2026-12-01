-- ============================================================================
-- Migración 002 — Ola 2: catálogo completo e inventario con kardex
-- Proyecto: JTA
-- Fecha: 2026-11-23
-- Carácter: aditiva e idempotente.
-- Rollback: sql/rollback_002_catalogo_inventario.sql
--
-- Incluye:
--   - Categorías: jerarquía, orden y estado.
--   - Variantes: precio diferencial, umbral y código único por negocio.
--   - Stock por variante y umbral por producto.
--   - Kardex de movimientos y alertas de stock.
--   - Transferencias entre sucursales.
--   - Referencia de variante en líneas de venta (preparación).
-- ============================================================================

-- ---------------------------------------------------------------------------
-- 1. Categorías: jerarquía, orden y estado
-- ---------------------------------------------------------------------------
ALTER TABLE `categorias_producto`
  ADD COLUMN IF NOT EXISTS `padre_id` int(11) DEFAULT NULL AFTER `bss_id`,
  ADD COLUMN IF NOT EXISTS `orden` int(11) NOT NULL DEFAULT 0 AFTER `grupo`,
  ADD COLUMN IF NOT EXISTS `activo` tinyint(1) NOT NULL DEFAULT 1 AFTER `orden`;

CREATE UNIQUE INDEX IF NOT EXISTS `uq_categorias_bss_slug`
    ON `categorias_producto` (`bss_id`, `slug`);

-- ---------------------------------------------------------------------------
-- 2. Variantes: precio diferencial, umbral y código único por negocio
-- ---------------------------------------------------------------------------
ALTER TABLE `producto_variaciones`
  ADD COLUMN IF NOT EXISTS `precio_ajuste` decimal(15,4) NOT NULL DEFAULT 0 AFTER `codigo_barras`,
  ADD COLUMN IF NOT EXISTS `stock_minimo` decimal(15,4) DEFAULT NULL AFTER `activo`;

CREATE UNIQUE INDEX IF NOT EXISTS `uq_variaciones_bss_codigo`
    ON `producto_variaciones` (`bss_id`, `codigo_barras`);

-- ---------------------------------------------------------------------------
-- 3. Stock por variante y sucursal
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `variacion_stock` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `variacion_id` int(11) NOT NULL,
  `sucursal_id` int(11) NOT NULL,
  `bss_id` int(11) NOT NULL,
  `stock` decimal(15,4) NOT NULL DEFAULT 0.0000,
  `stock_minimo` decimal(15,4) DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_variacion_stock` (`variacion_id`, `sucursal_id`),
  KEY `idx_var_stock_bss` (`bss_id`, `sucursal_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------------
-- 4. Umbral por producto y sucursal
-- ---------------------------------------------------------------------------
ALTER TABLE `stock`
  ADD COLUMN IF NOT EXISTS `stock_minimo` decimal(15,4) DEFAULT NULL AFTER `stock`;

-- ---------------------------------------------------------------------------
-- 5. Kardex: historial de movimientos
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `stock_movimientos` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `bss_id` int(11) NOT NULL,
  `sucursal_id` int(11) NOT NULL,
  `producto_id` int(11) DEFAULT NULL,
  `variacion_id` int(11) DEFAULT NULL,
  `tipo` enum('ENTRADA','SALIDA','AJUSTE','RESERVA','LIBERACION','VENTA','DEVOLUCION','TRANSFERENCIA','MERMA') NOT NULL,
  `cantidad` decimal(15,4) NOT NULL,
  `stock_anterior` decimal(15,4) DEFAULT NULL,
  `stock_nuevo` decimal(15,4) DEFAULT NULL,
  `referencia_tipo` varchar(30) DEFAULT NULL,
  `referencia_id` int(11) DEFAULT NULL,
  `usuario_id` int(11) DEFAULT NULL,
  `notas` varchar(255) DEFAULT NULL,
  `creado` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_kardex_bss_fecha` (`bss_id`, `creado`),
  KEY `idx_kardex_producto` (`bss_id`, `producto_id`, `creado`),
  KEY `idx_kardex_variacion` (`variacion_id`, `sucursal_id`),
  KEY `idx_kardex_sucursal` (`bss_id`, `sucursal_id`, `creado`),
  KEY `idx_kardex_referencia` (`referencia_tipo`, `referencia_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------------
-- 6. Alertas de stock (una fila por producto/variante y sucursal)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `stock_alertas` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `bss_id` int(11) NOT NULL,
  `sucursal_id` int(11) NOT NULL,
  `producto_id` int(11) NOT NULL,
  `variacion_id` int(11) NOT NULL DEFAULT 0,
  `nivel` enum('MINIMO','CRITICO') NOT NULL DEFAULT 'MINIMO',
  `stock_actual` decimal(15,4) NOT NULL DEFAULT 0.0000,
  `estado` enum('ACTIVA','RESUELTA') NOT NULL DEFAULT 'ACTIVA',
  `creada_at` datetime NOT NULL DEFAULT current_timestamp(),
  `resuelta_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_stock_alerta` (`bss_id`, `sucursal_id`, `producto_id`, `variacion_id`),
  KEY `idx_stock_alerta_estado` (`bss_id`, `estado`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------------
-- 7. Transferencias entre sucursales
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `transferencias_stock` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `bss_id` int(11) NOT NULL,
  `origen_sucursal_id` int(11) NOT NULL,
  `destino_sucursal_id` int(11) NOT NULL,
  `estado` enum('SOLICITADA','APROBADA','RECIBIDA','ANULADA') NOT NULL DEFAULT 'SOLICITADA',
  `solicitado_por` int(11) DEFAULT NULL,
  `aprobado_por` int(11) DEFAULT NULL,
  `recibido_por` int(11) DEFAULT NULL,
  `notas` varchar(255) DEFAULT NULL,
  `creado` datetime NOT NULL DEFAULT current_timestamp(),
  `actualizado` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_transf_bss_estado` (`bss_id`, `estado`),
  KEY `idx_transf_origen` (`bss_id`, `origen_sucursal_id`),
  KEY `idx_transf_destino` (`bss_id`, `destino_sucursal_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `transferencia_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `transferencia_id` int(11) NOT NULL,
  `producto_id` int(11) NOT NULL,
  `variacion_id` int(11) NOT NULL DEFAULT 0,
  `cantidad` decimal(15,4) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_transferencia_item` (`transferencia_id`, `producto_id`, `variacion_id`),
  CONSTRAINT `fk_transferencia_item` FOREIGN KEY (`transferencia_id`)
    REFERENCES `transferencias_stock` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------------
-- 8. Variante en líneas de venta (preparación para la Ola 2B)
-- ---------------------------------------------------------------------------
ALTER TABLE `orden_articulos`
  ADD COLUMN IF NOT EXISTS `variacion_id` int(11) DEFAULT NULL AFTER `product_id`;

ALTER TABLE `tienda_orden_articulos`
  ADD COLUMN IF NOT EXISTS `variacion_id` int(11) DEFAULT NULL AFTER `product_id`;

-- ---------------------------------------------------------------------------
-- 9. Entradas de menú
-- ---------------------------------------------------------------------------
INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
SELECT 'stock', 'Categorías', 'categorias.php', 'folder-open-outline', 0, 'catalogo' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `menu` WHERE `dir` = 'categorias.php');

INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
SELECT 'stock', 'Stock crítico', 'stock_critico.php', 'alert-circle-outline', 0, 'stock' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `menu` WHERE `dir` = 'stock_critico.php');

INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
SELECT 'stock', 'Kardex', 'kardex.php', 'swap-horizontal-outline', 0, 'stock' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `menu` WHERE `dir` = 'kardex.php');

INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
SELECT 'stock', 'Transferencias', 'transferencias.php', 'repeat-outline', 0, 'stock' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `menu` WHERE `dir` = 'transferencias.php');

INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
SELECT 'Clientes', 'Clientes', 'clientes.php', 'person-outline', 0, 'clientes' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `menu` WHERE `dir` = 'clientes.php');
