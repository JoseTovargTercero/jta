-- ============================================================================
-- JTA · Opcional: saldo inicial del kardex
--
-- Registra el stock actual como un movimiento ENTRADA de apertura para que el
-- cuadre (stock actual vs suma de movimientos) arranque en cero.
--
-- · No modifica el stock: solo inserta el movimiento histórico.
-- · Es idempotente: no duplica el saldo inicial si ya existe un movimiento
--   para ese producto o variante en esa sucursal.
-- · Ejecutar una sola vez, después de aplicar_olas_1_2.sql.
-- ============================================================================

SET NAMES utf8mb4;

-- Productos sin variante (o con stock propio en la fila de producto).
INSERT INTO `stock_movimientos`
  (`bss_id`, `sucursal_id`, `producto_id`, `variacion_id`, `tipo`, `cantidad`,
   `stock_anterior`, `stock_nuevo`, `referencia_tipo`, `usuario_id`, `notas`)
SELECT
  s.`bss_id`,
  s.`id_sucursal`,
  s.`id_producto`,
  NULL,
  'ENTRADA',
  CAST(COALESCE(NULLIF(s.`stock`, ''), '0') AS DECIMAL(15,4)),
  0,
  CAST(COALESCE(NULLIF(s.`stock`, ''), '0') AS DECIMAL(15,4)),
  'saldo_inicial',
  NULL,
  'Saldo inicial de kardex'
FROM `stock` s
WHERE CAST(COALESCE(NULLIF(s.`stock`, ''), '0') AS DECIMAL(15,4)) > 0
  AND NOT EXISTS (
    SELECT 1 FROM `stock_movimientos` m
    WHERE m.`bss_id` = s.`bss_id`
      AND m.`sucursal_id` = s.`id_sucursal`
      AND m.`producto_id` = s.`id_producto`
      AND (m.`variacion_id` IS NULL OR m.`variacion_id` = 0)
  );

-- Variantes con stock propio.
INSERT INTO `stock_movimientos`
  (`bss_id`, `sucursal_id`, `producto_id`, `variacion_id`, `tipo`, `cantidad`,
   `stock_anterior`, `stock_nuevo`, `referencia_tipo`, `usuario_id`, `notas`)
SELECT
  vs.`bss_id`,
  vs.`sucursal_id`,
  pv.`producto_id`,
  vs.`variacion_id`,
  'ENTRADA',
  vs.`stock`,
  0,
  vs.`stock`,
  'saldo_inicial',
  NULL,
  'Saldo inicial de kardex (variante)'
FROM `variacion_stock` vs
INNER JOIN `producto_variaciones` pv
  ON pv.`id` = vs.`variacion_id` AND pv.`bss_id` = vs.`bss_id`
WHERE vs.`stock` > 0
  AND NOT EXISTS (
    SELECT 1 FROM `stock_movimientos` m
    WHERE m.`bss_id` = vs.`bss_id`
      AND m.`sucursal_id` = vs.`sucursal_id`
      AND m.`producto_id` = pv.`producto_id`
      AND m.`variacion_id` = vs.`variacion_id`
  );

SELECT 'Saldo inicial de kardex registrado' AS resultado,
       (SELECT COUNT(*) FROM `stock_movimientos` WHERE `referencia_tipo` = 'saldo_inicial') AS movimientos_iniciales;
