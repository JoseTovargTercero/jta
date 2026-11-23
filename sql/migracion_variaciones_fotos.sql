-- Foto por variación (talla/color) del producto.
-- Cada fila de producto_variaciones puede tener su propia imagen para la tienda.
ALTER TABLE `producto_variaciones`
  ADD COLUMN `foto_url` VARCHAR(255) DEFAULT NULL AFTER `codigo_barras`;
