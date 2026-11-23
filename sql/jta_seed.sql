-- Semilla mínima de la base de datos jta
-- Negocio único, sucursal única, administrador, tasas, configuración y menú.
-- Contraseña inicial del usuario "admin": admin123  (cambiar al primer ingreso)

SET NAMES utf8mb4;
SET time_zone = '+00:00';

INSERT INTO `negocio`
(`id`, `tipo`, `nombre`, `nombre_visible`, `eslogan`, `estado`, `tiene_tienda_virtual`, `slug`, `destacados_activo`, `reputacion_total`, `reputacion_recomiendan`)
VALUES
(1, 'tienda', 'JTA', 'JTA', 'Tu tienda online', 'activo', 1, 'jta', 0, 0, 0);

INSERT INTO `sucursales`
(`id`, `bss_id`, `tipo`, `nombre`, `principal`, `stockCritico`)
VALUES
(1, 1, 'Principal', 'Principal', 1, 10);

INSERT INTO `configuracion`
(`id`, `tickets`, `bs_ticket`, `registro_clientes`, `id_sucursal`, `bss_id`)
VALUES
(1, 1, 1, 0, 1, 1);

INSERT INTO `usuarios`
(`id`, `nombre`, `email`, `usuario`, `nivel`, `contrasena`, `status`, `darkMode`, `bss_id`, `id_sucursal`)
VALUES
(1, 'Administrador', 'admin@jta.local', 'admin', '1', '$2y$12$v5WxhI2wfdC4bC78EaIR6O8/zDT4KiME1irDr.yiC/Td1EVDxUi9u', 0, 0, 1, 1);

INSERT INTO `cambio`
(`id`, `pesoDolar`, `bolivar_peso`, `peso_bolivar`, `DolarBolivar`, `tipo_tasa_bs`, `margen_neto`, `redondeo`, `bss_id`)
VALUES
(1, '3800', '0.003', '0.003', '887.302', 2, '1', 0, 1);

INSERT INTO `cambios_bcv_historico` (`valor`, `time`) VALUES ('887.302', NOW());

INSERT INTO `cambios_mostrados`
(`id`, `bss_id`, `tasas`)
VALUES
(1, 1, '{"precio_bolivar_dolar":"1","precio_bolivar_peso":"1","precio_bs_visible":"1"}');

INSERT INTO `menu` (`id`, `categoria`, `nombre`, `dir`, `icono`, `admin`) VALUES
(15, NULL, 'Vender', 'ventas.php', 'cash-outline', 0),
(5, 'ventas', 'Ventas del día', 'listaVentas.php', 'wallet-outline', 0),
(6, 'ventas', 'Ventas de la semana', 'listaVentas_semana.php', 'calendar-outline', 0),
(7, 'ventas', 'Ventas del mes', 'listaVentas_mes.php', 'calendar-number-outline', 0),
(8, 'stock', 'Listado de productos', 'productos.php', 'list-outline', 0),
(9, 'stock', 'Nuevo producto', 'nuevoProducto.php', 'add-circle-outline', 0),
(18, 'stock', 'Modificar stock', 'modificar_stock.php', 'create-outline', 0),
(32, 'Tienda Online', 'Pedidos Web', 'tienda_pedidos.php', 'bx bx-shopping-bag', 0),
(33, 'Tienda Online', 'Productos y Fotos', 'tienda_productos.php', 'bx bx-store', 0),
(34, 'Tienda Online', 'Configuración', 'tienda_configuracion.php', 'bx bx-cog', 0),
(35, 'Tienda Online', 'Chat Tienda', 'tienda_chat.php', 'bx bx-chat', 0),
(40, 'Tienda Online', 'Planes de Entrega', 'tienda_planes_entrega.php', 'bx bx-map', 0),
(41, 'Tienda Online', 'Publicidad', 'tienda_publicidad.php', 'bx bx-megaphone', 0),
(42, 'Tienda Online', 'Mis transportistas', 'tienda_transportistas.php', 'bx bx-id-card', 0),
(22, 'Ajustes', 'Tasas de cambio', 'cambiar_tasas.php', 'settings-outline', 0),
(23, 'Ajustes', 'Configuración', 'configuracion.php', 'settings-outline', 0);

INSERT INTO `tienda_chat_categorias` (`id`, `nombre`, `descripcion`, `icono`, `orden`, `activo`) VALUES
(1, 'Consulta de producto', 'Dudas sobre tallas, materiales o disponibilidad', 'bi-bag', 1, 1),
(2, 'Soporte post-venta', 'Seguimiento, novedades o problemas con una compra', 'bi-headset', 2, 1),
(3, 'Envíos y entregas', 'Zonas, tiempos y costos de delivery', 'bi-truck', 3, 1),
(4, 'Pagos', 'Pago móvil, transferencias y referencias', 'bi-credit-card', 4, 1),
(5, 'Cambios y devoluciones', 'Cambios de talla, garantías y devoluciones', 'bi-arrow-counterclockwise', 5, 1),
(6, 'Otro', 'Cualquier otra consulta', 'bi-chat-dots', 6, 1);
