-- Prendas: datos opcionales del producto y variaciones talla/color.
-- El stock sigue viviendo en `stock` por producto y sucursal.
ALTER TABLE `productos`
  ADD COLUMN `descripcion` TEXT DEFAULT NULL AFTER `proveedor`,
  ADD COLUMN `material` VARCHAR(120) DEFAULT NULL AFTER `descripcion`,
  ADD COLUMN `genero` VARCHAR(40) DEFAULT NULL AFTER `material`,
  ADD COLUMN `marca` VARCHAR(120) DEFAULT NULL AFTER `genero`;

CREATE TABLE IF NOT EXISTS `producto_variaciones` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `producto_id` int(11) NOT NULL,
  `bss_id` int(11) NOT NULL,
  `talla` varchar(50) DEFAULT NULL,
  `color` varchar(50) DEFAULT NULL,
  `codigo_barras` varchar(255) DEFAULT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_variacion` (`producto_id`,`talla`,`color`),
  KEY `idx_pv_bss` (`bss_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
