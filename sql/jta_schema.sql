
/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `api_refresh_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `api_refresh_tokens` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `usuario_id` int(11) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `device_id` varchar(64) NOT NULL,
  `device_name` varchar(120) DEFAULT NULL,
  `plataforma` varchar(20) NOT NULL DEFAULT 'android',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `expires_at` datetime NOT NULL,
  `revoked_at` datetime DEFAULT NULL,
  `last_used_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_refresh_hash` (`token_hash`),
  KEY `idx_refresh_usuario` (`usuario_id`),
  KEY `idx_refresh_device` (`device_id`)
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cambio`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cambio` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `pesoDolar` varchar(255) COLLATE utf8mb4_spanish2_ci NOT NULL,
  `bolivar_peso` varchar(255) COLLATE utf8mb4_spanish2_ci DEFAULT NULL,
  `peso_bolivar` varchar(10) COLLATE utf8mb4_spanish2_ci DEFAULT NULL,
  `DolarBolivar` varchar(250) COLLATE utf8mb4_spanish2_ci DEFAULT NULL,
  `tipo_tasa_bs` int(11) DEFAULT NULL,
  `margen_neto` varchar(255) COLLATE utf8mb4_spanish2_ci DEFAULT NULL,
  `redondeo` int(11) DEFAULT NULL,
  `bss_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish2_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cambios_bcv_historico`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cambios_bcv_historico` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `valor` varchar(11) NOT NULL,
  `time` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=442 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cambios_mostrados`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cambios_mostrados` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `bss_id` int(11) NOT NULL,
  `tasas` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `categorias_producto`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `categorias_producto` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `bss_id` int(11) NOT NULL DEFAULT 0 COMMENT '0 = global/predefinida, >0 = negocio específico',
  `nombre` varchar(150) NOT NULL,
  `slug` varchar(150) NOT NULL,
  `grupo` varchar(100) DEFAULT NULL COMMENT 'Label del optgroup en el select',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_nombre_bss` (`nombre`,`bss_id`),
  KEY `idx_bss_id` (`bss_id`),
  KEY `idx_grupo` (`grupo`)
) ENGINE=InnoDB AUTO_INCREMENT=468 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `clientes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `clientes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `cedula` int(15) NOT NULL,
  `nombre` varchar(100) NOT NULL,
  `telefono` varchar(15) DEFAULT NULL,
  `bss_id` int(10) DEFAULT NULL,
  `sucursal_id` int(10) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=69617 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `combo_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `combo_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `combo_producto_id` int(11) NOT NULL,
  `producto_id` int(11) NOT NULL,
  `cantidad` decimal(10,2) NOT NULL DEFAULT 1.00,
  `costo_unitario_ref` decimal(10,4) NOT NULL DEFAULT 0.0000,
  `venta_unitario_ref` decimal(10,4) NOT NULL DEFAULT 0.0000,
  `bss_id` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_combo` (`combo_producto_id`),
  KEY `idx_prod` (`producto_id`),
  KEY `idx_bss` (`bss_id`)
) ENGINE=InnoDB AUTO_INCREMENT=20 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `configuracion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `configuracion` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tickets` int(11) DEFAULT 1,
  `bs_ticket` int(11) DEFAULT 1,
  `registro_clientes` int(11) NOT NULL DEFAULT 0,
  `id_sucursal` int(11) NOT NULL,
  `bss_id` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id_pro` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish2_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `errores_ventas`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `errores_ventas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `venta` longtext DEFAULT NULL,
  `error_msg` text DEFAULT NULL,
  `bss_id` int(11) DEFAULT NULL,
  `sucursal_id` int(11) DEFAULT NULL,
  `fecha` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `fracciones`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `fracciones` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_order` int(11) NOT NULL,
  `punto` decimal(15,2) NOT NULL DEFAULT 0.00,
  `pagoMovil` decimal(15,2) NOT NULL DEFAULT 0.00,
  `transferencia` decimal(15,2) NOT NULL DEFAULT 0.00,
  `bioPago` decimal(15,2) NOT NULL DEFAULT 0.00,
  `efectivo` decimal(15,2) NOT NULL DEFAULT 0.00,
  `pesos` decimal(15,2) NOT NULL DEFAULT 0.00,
  `dolares` decimal(15,2) NOT NULL DEFAULT 0.00,
  `id_sucursal` int(11) DEFAULT NULL,
  `bss_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_fracciones_order` (`id_order`),
  KEY `idx_fracciones_bss_sucursal` (`bss_id`,`id_sucursal`)
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `lotes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `lotes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `bss_id` int(11) NOT NULL,
  `id_sucursal` int(11) NOT NULL,
  `padre_id` int(11) NOT NULL,
  `modo` enum('CANAL','DETALLADO') NOT NULL DEFAULT 'CANAL',
  `kg_inicial` decimal(15,4) NOT NULL,
  `kg_restante` decimal(15,4) NOT NULL,
  `diferencia_pendiente` decimal(15,4) NOT NULL DEFAULT 0.0000,
  `conciliado` tinyint(1) NOT NULL DEFAULT 0,
  `costo_total` decimal(15,4) NOT NULL DEFAULT 0.0000,
  `proveedor` varchar(150) DEFAULT NULL,
  `notas` text DEFAULT NULL,
  `estado` enum('ABIERTO','CERRADO','ANULADO') NOT NULL DEFAULT 'ABIERTO',
  `fecha_apertura` datetime NOT NULL DEFAULT current_timestamp(),
  `fecha_cierre` datetime DEFAULT NULL,
  `usuario_id` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_lote_bss_suc` (`bss_id`,`id_sucursal`,`estado`),
  KEY `idx_lote_padre` (`bss_id`,`padre_id`,`estado`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `lotes_detalle`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `lotes_detalle` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `lote_id` int(11) NOT NULL,
  `producto_id` int(11) DEFAULT NULL,
  `cantidad` decimal(15,4) NOT NULL,
  `costo_unitario` decimal(15,4) NOT NULL DEFAULT 0.0000,
  `origen` enum('DESPIECE','VENTA','MERMA','AJUSTE') NOT NULL,
  `orden_id` int(11) DEFAULT NULL,
  `usuario_id` int(11) NOT NULL,
  `fecha` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_lote_det` (`lote_id`,`origen`),
  KEY `idx_lote_prod` (`producto_id`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mail`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `mail` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `correo` varchar(255) COLLATE utf8mb4_spanish2_ci DEFAULT NULL,
  `cierre` int(11) DEFAULT NULL,
  `cortes` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish2_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `menu`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `menu` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `categoria` varchar(255) DEFAULT NULL,
  `nombre` varchar(255) DEFAULT NULL,
  `dir` varchar(255) DEFAULT NULL,
  `icono` varchar(255) DEFAULT NULL,
  `admin` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=48 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `negocio`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `negocio` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tipo` varchar(100) DEFAULT NULL,
  `nombre` varchar(255) NOT NULL,
  `nombre_visible` varchar(255) DEFAULT NULL,
  `eslogan` varchar(160) DEFAULT NULL,
  `whatsapp` varchar(30) DEFAULT NULL,
  `notificacion_email` varchar(255) DEFAULT NULL,
  `fecha_regitro` timestamp NOT NULL DEFAULT current_timestamp(),
  `estado` enum('activo','inactivo') NOT NULL,
  `tiene_tienda_virtual` tinyint(1) NOT NULL DEFAULT 0,
  `slug` varchar(150) DEFAULT NULL,
  `logo_url` varchar(255) DEFAULT NULL,
  `portada_url` varchar(255) DEFAULT NULL,
  `config_delivery` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`config_delivery`)),
  `datos_bancarios` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`datos_bancarios`)),
  `categoria` varchar(100) DEFAULT NULL,
  `lat` decimal(10,7) DEFAULT NULL,
  `lng` decimal(10,7) DEFAULT NULL,
  `comunidad` varchar(255) DEFAULT NULL,
  `direccion_tienda` varchar(255) DEFAULT NULL,
  `geo_estado` varchar(100) DEFAULT NULL,
  `geo_municipio` varchar(150) DEFAULT NULL,
  `horarios` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`horarios`)),
  `destacados_activo` tinyint(1) NOT NULL DEFAULT 0,
  `destacados_ids` text DEFAULT NULL,
  `reputacion_total` int(11) NOT NULL DEFAULT 0,
  `reputacion_recomiendan` int(11) NOT NULL DEFAULT 0,
  `reputacion_pct` decimal(5,2) DEFAULT NULL,
  `reputacion_actualizada` datetime DEFAULT NULL,
  `seguimiento_estricto` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`)
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `negocio_productos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `negocio_productos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `negocio_id` int(11) NOT NULL,
  `producto_id` int(11) NOT NULL,
  `sucursal_id` int(11) DEFAULT NULL,
  `foto_url` varchar(255) DEFAULT NULL,
  `estado_publicacion` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_negocio_producto` (`negocio_id`,`producto_id`)
) ENGINE=InnoDB AUTO_INCREMENT=517 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `notificaciones`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `notificaciones` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `bss_id` int(11) NOT NULL,
  `usuario_id` int(11) NOT NULL,
  `titulo` varchar(255) NOT NULL,
  `cuerpo` text NOT NULL,
  `tipo` varchar(50) DEFAULT 'general',
  `canal` varchar(50) DEFAULT 'panel',
  `leida` tinyint(1) DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_usuario_leida` (`usuario_id`,`leida`),
  KEY `idx_bss_id` (`bss_id`)
) ENGINE=InnoDB AUTO_INCREMENT=58 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `orden`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `orden` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `status` int(11) DEFAULT NULL,
  `usuario` int(11) DEFAULT NULL,
  `total_price` varchar(255) DEFAULT NULL,
  `created` datetime DEFAULT NULL,
  `modified` varchar(255) DEFAULT NULL,
  `fecha` varchar(255) DEFAULT NULL,
  `semana` varchar(10) DEFAULT NULL,
  `ano` varchar(10) DEFAULT NULL,
  `total_price_bs` varchar(255) DEFAULT NULL,
  `total_price_cop` varchar(255) DEFAULT NULL,
  `cliente` varchar(255) DEFAULT NULL,
  `tipoPago` int(11) DEFAULT NULL,
  `dia` varchar(10) DEFAULT NULL,
  `descontado` varchar(10) DEFAULT NULL,
  `id_sucursal` int(11) DEFAULT NULL,
  `bss_id` int(11) DEFAULT NULL,
  `id_pedido` varchar(50) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_orden_id_pedido` (`id_pedido`),
  KEY `customer_id` (`usuario`),
  KEY `idx_orden_reporte` (`bss_id`,`status`,`created`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `orden_articulos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `orden_articulos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) DEFAULT NULL,
  `product_id` int(11) DEFAULT NULL,
  `quantity` decimal(15,3) NOT NULL DEFAULT 0.000,
  `precio` varchar(10) DEFAULT NULL,
  `bolivar` varchar(255) DEFAULT NULL,
  `peso` varchar(255) DEFAULT NULL,
  `precio_venta_dolar` varchar(50) DEFAULT NULL,
  `precio_venta_bs` varchar(50) DEFAULT NULL,
  `precio_venta_cop` varchar(50) DEFAULT NULL,
  `id_sucursal` int(11) NOT NULL,
  `bss_id` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `order_id_2` (`order_id`),
  CONSTRAINT `fk_orden_articulos_ordenes` FOREIGN KEY (`order_id`) REFERENCES `orden` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `producto_reglas`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `producto_reglas` (
  `producto_id` int(11) NOT NULL,
  `bss_id` int(11) NOT NULL,
  `minimo_cantidad` decimal(6,2) NOT NULL DEFAULT 1.00,
  `paso_cantidad` decimal(6,2) NOT NULL DEFAULT 1.00,
  `actualizado_en` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`producto_id`),
  KEY `idx_producto_reglas_bss` (`bss_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `producto_variaciones`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `producto_variaciones` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `producto_id` int(11) NOT NULL,
  `bss_id` int(11) NOT NULL,
  `talla` varchar(50) DEFAULT NULL,
  `color` varchar(50) DEFAULT NULL,
  `codigo_barras` varchar(255) DEFAULT NULL,
  `foto_url` varchar(255) DEFAULT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_variacion` (`producto_id`,`talla`,`color`),
  KEY `idx_pv_bss` (`bss_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `productos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `productos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(255) DEFAULT NULL,
  `unidad` varchar(8) NOT NULL DEFAULT 'UND',
  `precio_compra` varchar(255) DEFAULT NULL,
  `cantidad_unidades` int(11) DEFAULT NULL,
  `porcentaje` varchar(255) DEFAULT NULL,
  `codigo` varchar(100) DEFAULT NULL,
  `stock` varchar(100) DEFAULT NULL,
  `foto` varchar(3) DEFAULT NULL,
  `favorito` int(11) DEFAULT NULL,
  `activo` int(11) DEFAULT 0,
  `codigo_barras` varchar(255) DEFAULT NULL,
  `origen` longtext DEFAULT NULL,
  `proveedor` longtext DEFAULT NULL,
  `descripcion` text DEFAULT NULL,
  `material` varchar(120) DEFAULT NULL,
  `genero` varchar(40) DEFAULT NULL,
  `marca` varchar(120) DEFAULT NULL,
  `categoria` int(11) DEFAULT NULL,
  `bss_id` int(11) DEFAULT NULL,
  `mayor` int(11) DEFAULT NULL,
  `id_producto_relacionado` int(11) DEFAULT NULL,
  `rendimiento` decimal(15,4) NOT NULL DEFAULT 0.0000,
  `modo_control` enum('NORMAL','CANAL','DETALLADO') NOT NULL DEFAULT 'NORMAL',
  `seguimiento_estricto` tinyint(1) NOT NULL DEFAULT 0,
  `es_combo` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_prod_relacionado` (`bss_id`,`id_producto_relacionado`),
  KEY `idx_prod_estricto` (`bss_id`,`seguimiento_estricto`)
) ENGINE=InnoDB AUTO_INCREMENT=7061 DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `push_dispositivos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `push_dispositivos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tipo` varchar(10) NOT NULL,
  `usuario_id` int(11) NOT NULL,
  `bss_id` int(11) DEFAULT NULL,
  `token` varchar(255) NOT NULL,
  `plataforma` varchar(20) NOT NULL DEFAULT 'android',
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  `actualizado_en` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_push_token_tipo_usuario` (`token`(191),`tipo`,`usuario_id`),
  KEY `idx_push_usuario` (`tipo`,`usuario_id`)
) ENGINE=InnoDB AUTO_INCREMENT=89 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `stock`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stock` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_producto` int(11) NOT NULL,
  `porcentaje` varchar(255) NOT NULL DEFAULT '0',
  `stock` varchar(11) DEFAULT '0',
  `visible_venta` tinyint(1) NOT NULL DEFAULT 1,
  `ultima_compra_at` datetime DEFAULT NULL,
  `ultima_compra_kg` decimal(15,4) NOT NULL DEFAULT 0.0000,
  `id_sucursal` int(11) DEFAULT NULL,
  `bss_id` int(11) DEFAULT NULL,
  `mayor` int(11) DEFAULT NULL,
  `id_stock` int(11) DEFAULT NULL,
  `id_producto_mayor` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_stock_visible` (`bss_id`,`id_sucursal`,`visible_venta`),
  KEY `idx_stock_compra` (`bss_id`,`id_sucursal`,`ultima_compra_at`)
) ENGINE=InnoDB AUTO_INCREMENT=16639 DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sucursales`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sucursales` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `bss_id` int(11) NOT NULL,
  `tipo` longtext NOT NULL,
  `nombre` longtext NOT NULL,
  `principal` int(11) NOT NULL DEFAULT 0,
  `stockCritico` int(11) NOT NULL DEFAULT 10,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=65 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tienda_chat_categorias`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tienda_chat_categorias` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `descripcion` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `icono` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'bi-chat-dots',
  `orden` int(11) NOT NULL DEFAULT 0,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `creado_en` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tienda_chat_conversaciones`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tienda_chat_conversaciones` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `usuario_id` int(11) DEFAULT NULL,
  `bss_id` int(11) DEFAULT NULL,
  `pedido_id` int(11) DEFAULT NULL,
  `categoria_id` int(11) NOT NULL,
  `asunto` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `estado` enum('abierta','cerrada','resuelta') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'abierta',
  `ultimo_mensaje_en` datetime DEFAULT NULL,
  `creada_en` datetime DEFAULT current_timestamp(),
  `actualizada_en` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `cerrada_en` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_usuario` (`usuario_id`),
  KEY `idx_pedido` (`pedido_id`),
  KEY `idx_categoria` (`categoria_id`),
  KEY `idx_estado` (`estado`),
  KEY `idx_ultimo_mensaje` (`ultimo_mensaje_en`),
  KEY `idx_bss_id` (`bss_id`)
) ENGINE=InnoDB AUTO_INCREMENT=30 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tienda_chat_mensaje_compra`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tienda_chat_mensaje_compra` (
  `bss_id` int(11) NOT NULL,
  `mensaje` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `actualizado_en` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`bss_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tienda_chat_mensajes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tienda_chat_mensajes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `conversacion_id` int(11) NOT NULL,
  `es_admin` tinyint(1) NOT NULL DEFAULT 0,
  `admin_id` int(11) DEFAULT NULL,
  `mensaje` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `leido` tinyint(1) NOT NULL DEFAULT 0,
  `leido_en` datetime DEFAULT NULL,
  `creado_en` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_conversacion` (`conversacion_id`),
  KEY `idx_es_admin` (`es_admin`),
  KEY `idx_leido` (`leido`),
  KEY `idx_creado` (`creado_en`),
  KEY `fk_chat_msg_admin` (`admin_id`)
) ENGINE=InnoDB AUTO_INCREMENT=42 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tienda_chat_mensajes_automaticos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tienda_chat_mensajes_automaticos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tipo` enum('bienvenida','primera_respuesta','seguimiento','cierre') COLLATE utf8mb4_unicode_ci NOT NULL,
  `categoria_id` int(11) DEFAULT NULL,
  `mensaje` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `creado_en` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_tipo` (`tipo`),
  KEY `fk_msg_auto_categoria` (`categoria_id`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tienda_cliente_notificaciones`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tienda_cliente_notificaciones` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `usuario_id` int(11) NOT NULL,
  `titulo` varchar(200) NOT NULL,
  `cuerpo` text DEFAULT NULL,
  `tipo` enum('chat','compra','sistema') NOT NULL DEFAULT 'sistema',
  `enlace` varchar(255) DEFAULT NULL,
  `leida` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_usuario_leida` (`usuario_id`,`leida`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=22 DEFAULT CHARSET=utf8;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tienda_compras_por_usuarios`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tienda_compras_por_usuarios` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `usuario_id` int(11) NOT NULL,
  `compra_id` int(11) NOT NULL,
  `direccion_id` int(11) DEFAULT NULL,
  `valor_compra` decimal(12,2) NOT NULL,
  `valor_compra_bs` decimal(12,2) NOT NULL DEFAULT 0.00,
  `numero_operacion_bancaria` varchar(50) NOT NULL,
  `hora_operacion_bancaria` varchar(50) NOT NULL,
  `ganancia_generada` decimal(12,2) NOT NULL,
  `fecha` datetime DEFAULT current_timestamp(),
  `tipo_entrega` varchar(100) NOT NULL,
  `importe_envio` decimal(10,2) NOT NULL DEFAULT 0.00,
  `importe_envio_bs` decimal(12,2) NOT NULL DEFAULT 0.00,
  `estatus` enum('pendiente','en_revision','enviada','entregada','rechazada') NOT NULL,
  `puntos_generados` decimal(5,2) DEFAULT 0.00,
  `nivel_resultante` int(11) DEFAULT NULL,
  `ahorrado` decimal(12,2) NOT NULL DEFAULT 0.00,
  `ahorrado_bs` decimal(12,2) NOT NULL DEFAULT 0.00,
  `estado` enum('pendiente','en_revision','enviada','entregada','rechazada') DEFAULT 'pendiente',
  `motivo_rechazo` text DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_usuario` (`usuario_id`),
  KEY `idx_compra` (`compra_id`),
  KEY `fk_cpu_direccion` (`direccion_id`)
) ENGINE=InnoDB AUTO_INCREMENT=43 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tienda_favoritos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tienda_favoritos` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `usuario_id` int(10) unsigned NOT NULL,
  `negocio_id` int(10) unsigned NOT NULL,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_favorito` (`usuario_id`,`negocio_id`),
  KEY `idx_favorito_negocio` (`negocio_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tienda_historial_puntos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tienda_historial_puntos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `usuario_id` int(11) NOT NULL,
  `compra_id` int(11) DEFAULT NULL,
  `puntos_generados` decimal(5,2) DEFAULT NULL,
  `ganancia_base` decimal(10,2) NOT NULL,
  `puntos_aplicados` decimal(5,2) NOT NULL,
  `fecha` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `usuario_id` (`usuario_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tienda_orden_articulos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tienda_orden_articulos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) DEFAULT NULL,
  `product_id` int(11) DEFAULT NULL,
  `quantity` varchar(5) COLLATE utf8_unicode_ci DEFAULT NULL,
  `precio` varchar(10) COLLATE utf8_unicode_ci DEFAULT NULL,
  `bolivar` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `peso` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `precio_venta_dolar` varchar(50) COLLATE utf8_unicode_ci DEFAULT NULL,
  `precio_venta_bs` varchar(50) COLLATE utf8_unicode_ci DEFAULT NULL,
  `precio_venta_cop` varchar(50) COLLATE utf8_unicode_ci DEFAULT NULL,
  `id_sucursal` int(11) NOT NULL,
  `bss_id` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`)
) ENGINE=InnoDB AUTO_INCREMENT=40 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tienda_orden_origen`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tienda_orden_origen` (
  `orden_id` int(11) NOT NULL,
  `bss_id` int(11) NOT NULL,
  `lat` decimal(10,7) NOT NULL,
  `lng` decimal(10,7) NOT NULL,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`orden_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tienda_ordenes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tienda_ordenes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `negocio_id` int(11) DEFAULT NULL,
  `status` int(11) DEFAULT NULL,
  `customer_id` int(11) DEFAULT NULL,
  `total_price` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `created` datetime DEFAULT NULL,
  `modified` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `fecha` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `semana` varchar(10) COLLATE utf8_unicode_ci DEFAULT NULL,
  `ano` varchar(10) COLLATE utf8_unicode_ci DEFAULT NULL,
  `total_price_bs` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `total_price_cop` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `cliente` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `tipoPago` int(11) DEFAULT NULL,
  `numero_operacion_bancaria` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL,
  `hora_operacion_bancaria` varchar(50) COLLATE utf8_unicode_ci DEFAULT NULL,
  `tipo_entrega` varchar(50) COLLATE utf8_unicode_ci DEFAULT NULL,
  `dia` varchar(10) COLLATE utf8_unicode_ci DEFAULT NULL,
  `descontado` varchar(10) COLLATE utf8_unicode_ci DEFAULT NULL,
  `id_sucursal` int(11) DEFAULT NULL,
  `bss_id` int(11) DEFAULT NULL,
  `direccion_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pago_tienda` (`bss_id`,`numero_operacion_bancaria`),
  KEY `customer_id` (`customer_id`)
) ENGINE=InnoDB AUTO_INCREMENT=51 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tienda_ordenes_estados`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tienda_ordenes_estados` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `orden_id` int(11) NOT NULL,
  `bss_id` int(11) NOT NULL,
  `status` tinyint(4) NOT NULL,
  `origen` varchar(20) NOT NULL DEFAULT 'panel',
  `created` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_orden_estados_orden` (`orden_id`,`created`),
  KEY `idx_orden_estados_bss` (`bss_id`,`status`,`created`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tienda_planes_entrega`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tienda_planes_entrega` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `bss_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `nombre` varchar(120) NOT NULL,
  `codigo` char(9) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_codigo_plan` (`codigo`),
  KEY `idx_bss_plan` (`bss_id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tienda_planes_entrega_pedidos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tienda_planes_entrega_pedidos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `plan_id` int(11) NOT NULL,
  `orden_id` int(11) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_plan_orden` (`plan_id`,`orden_id`),
  KEY `idx_orden_id` (`orden_id`),
  CONSTRAINT `fk_plan_entrega` FOREIGN KEY (`plan_id`) REFERENCES `tienda_planes_entrega` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tienda_recompensas_usuario`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tienda_recompensas_usuario` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `usuario_id` int(11) NOT NULL,
  `nivel_desbloqueo` int(11) NOT NULL,
  `tipo` enum('monetaria','descuento_ganancia','referido','') NOT NULL,
  `monto` decimal(10,2) NOT NULL,
  `porcentaje` float(12,2) NOT NULL,
  `estado` enum('bloqueado','disponible','usado','expirado') DEFAULT 'bloqueado',
  `fecha_creacion` datetime DEFAULT current_timestamp(),
  `fecha_uso` datetime DEFAULT NULL,
  `compra_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `usuario_id` (`usuario_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tienda_reputacion_votos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tienda_reputacion_votos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `orden_id` int(11) NOT NULL,
  `negocio_id` int(11) NOT NULL,
  `usuario_id` int(11) NOT NULL,
  `recomienda` tinyint(1) NOT NULL,
  `comentario` varchar(500) DEFAULT NULL,
  `oculto` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_voto_orden` (`orden_id`),
  KEY `idx_negocio` (`negocio_id`,`recomienda`),
  KEY `idx_usuario` (`usuario_id`)
) ENGINE=InnoDB AUTO_INCREMENT=24 DEFAULT CHARSET=utf8;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tienda_usuarios`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tienda_usuarios` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) DEFAULT NULL,
  `email` varchar(150) NOT NULL,
  `password` varchar(255) NOT NULL,
  `telefono` varchar(20) DEFAULT NULL,
  `geo_estado` varchar(100) DEFAULT NULL,
  `geo_municipio` varchar(150) DEFAULT NULL,
  `estado` tinyint(4) DEFAULT 1,
  `creado_en` datetime DEFAULT current_timestamp(),
  `puntos` decimal(6,2) DEFAULT 0.00,
  `nivel` int(11) DEFAULT 1,
  `reset_token` varchar(255) DEFAULT NULL,
  `reset_expires` datetime DEFAULT NULL,
  `referral_code` varchar(50) DEFAULT NULL,
  `foto` varchar(255) DEFAULT NULL,
  `session_id` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`),
  UNIQUE KEY `referral_code` (`referral_code`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tienda_usuarios_direcciones`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tienda_usuarios_direcciones` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `usuario_id` int(11) NOT NULL,
  `nombre_receptor` varchar(100) DEFAULT NULL,
  `telefono` varchar(20) NOT NULL,
  `direccion` text NOT NULL,
  `referencia` text DEFAULT NULL,
  `lat` decimal(10,8) DEFAULT NULL,
  `lng` decimal(11,8) DEFAULT NULL,
  `es_principal` tinyint(4) DEFAULT 1,
  `creado_en` datetime DEFAULT current_timestamp(),
  `comunidad` varchar(100) DEFAULT NULL,
  `geo_estado` varchar(100) DEFAULT NULL,
  `geo_municipio` varchar(150) DEFAULT NULL,
  `delivery_gratis_confirmado` tinyint(1) DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_usuario` (`usuario_id`)
) ENGINE=InnoDB AUTO_INCREMENT=21 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `transportista_por_negocio`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `transportista_por_negocio` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `transportista_id` int(10) unsigned NOT NULL,
  `bss_id` int(10) unsigned NOT NULL,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_transportista_negocio` (`bss_id`,`transportista_id`),
  KEY `idx_tpn_transportista` (`transportista_id`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `transportista_servicios`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `transportista_servicios` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `transportista_id` int(10) unsigned DEFAULT NULL,
  `tipo` enum('delivery','carrera') NOT NULL DEFAULT 'delivery',
  `bss_id` int(10) unsigned DEFAULT NULL,
  `codigo_ruta` varchar(20) DEFAULT NULL,
  `numero_pedido` varchar(40) DEFAULT NULL,
  `cliente` varchar(150) DEFAULT NULL,
  `direccion` varchar(255) DEFAULT NULL,
  `telefono` varchar(20) DEFAULT NULL,
  `lat` decimal(10,7) DEFAULT NULL,
  `lng` decimal(10,7) DEFAULT NULL,
  `estado` enum('esperando','asignado','aceptado','en_camino','completado','cancelado','rechazado') NOT NULL DEFAULT 'asignado',
  `entregado_en` datetime DEFAULT NULL,
  `notas` varchar(255) DEFAULT NULL,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  `actualizado_en` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_transportista_servicio_pedido` (`tipo`,`numero_pedido`),
  KEY `idx_transportista_servicios` (`transportista_id`,`tipo`,`estado`),
  CONSTRAINT `fk_transportista_servicios` FOREIGN KEY (`transportista_id`) REFERENCES `transportistas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `transportista_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `transportista_tokens` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `transportista_id` int(10) unsigned NOT NULL,
  `token_hash` char(64) NOT NULL,
  `expira_en` datetime NOT NULL,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_transportista_token` (`token_hash`),
  KEY `idx_transportista_tokens` (`transportista_id`),
  CONSTRAINT `fk_transportista_tokens` FOREIGN KEY (`transportista_id`) REFERENCES `transportistas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=21 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `transportista_ubicaciones`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `transportista_ubicaciones` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `transportista_id` int(10) unsigned NOT NULL,
  `servicio_id` int(10) unsigned DEFAULT NULL,
  `numero_pedido` varchar(40) DEFAULT NULL,
  `lat` decimal(10,7) NOT NULL,
  `lng` decimal(10,7) NOT NULL,
  `precision_m` decimal(8,2) DEFAULT NULL,
  `rumbo` decimal(5,1) DEFAULT NULL,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_ubicaciones_transportista` (`transportista_id`,`creado_en`),
  KEY `idx_ubicaciones_pedido` (`numero_pedido`,`creado_en`),
  KEY `idx_ubicaciones_fecha` (`creado_en`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `transportistas`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `transportistas` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(120) NOT NULL,
  `cedula` varchar(12) NOT NULL,
  `telefono` varchar(20) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `deliverys` tinyint(1) NOT NULL DEFAULT 1,
  `carreras` tinyint(1) NOT NULL DEFAULT 0,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  `actualizado_en` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `foto_url` varchar(255) DEFAULT NULL,
  `moto_marca` varchar(60) DEFAULT NULL,
  `moto_modelo` varchar(60) DEFAULT NULL,
  `moto_color` varchar(40) DEFAULT NULL,
  `moto_tipo` varchar(20) DEFAULT NULL,
  `email` varchar(190) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_transportista_cedula` (`cedula`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `user_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `user_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `usuario` varchar(100) NOT NULL,
  `exito` tinyint(1) NOT NULL,
  `nivel` varchar(10) DEFAULT NULL,
  `fecha` datetime NOT NULL DEFAULT current_timestamp(),
  `ip_usuario` varchar(45) NOT NULL,
  `user_agent` text DEFAULT NULL,
  `mensaje` text DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=5478 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `users_permisos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users_permisos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_user` int(11) NOT NULL,
  `id_item_menu` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=78 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `usuarios`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `usuarios` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(40) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `usuario` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_spanish2_ci DEFAULT NULL,
  `nivel` varchar(40) DEFAULT NULL,
  `contrasena` varchar(255) DEFAULT NULL,
  `status` int(11) DEFAULT 0,
  `darkMode` int(11) DEFAULT 0,
  `bss_id` int(11) NOT NULL,
  `id_sucursal` int(11) NOT NULL,
  `creado` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=55 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `referrals`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `referrals` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `referrer_user_id` int(11) NOT NULL,
  `referred_user_id` int(11) NOT NULL,
  `referral_code` varchar(50) NOT NULL,
  `status` enum('pending','completed','cancelled') NOT NULL DEFAULT 'pending',
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_referred` (`referred_user_id`),
  KEY `idx_referrer` (`referrer_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `saved_carts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `saved_carts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `name` varchar(120) NOT NULL DEFAULT 'Carrito sin nombre',
  `content` longtext NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

