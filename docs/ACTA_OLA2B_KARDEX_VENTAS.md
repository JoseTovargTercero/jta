# Acta de la Ola 2B — Kardex de ventas

> **Fecha:** 2026-11-23
> **Base:** `docs/ACTA_OLA2_CATALOGO_INVENTARIO.md`
> **Estado:** cerrada y verificada.

---

## 1. Objetivo

Conectar el kardex con las ventas y devoluciones **sin modificar la lógica de stock**. La venta sigue haciendo exactamente el mismo UPDATE que antes; el kardex solo deja constancia después.

## 2. Garantías del diseño

- Las funciones de `configurar/stock_ventas.php` **nunca lanzan**: cualquier error se registra con `error_log` y la venta continúa.
- Insertan el movimiento **dentro de la transacción del llamador**: si la venta se revierte, el movimiento también.
- Aceptan cualquier conexión; si no es `mysqli`, retornan sin hacer nada.
- No duplican movimientos: los combos se registran en un único punto (los helpers de `combos.php`).

## 3. Puntos conectados

| Flujo | Archivo | Movimiento |
|---|---|---|
| Venta POS normal | `configurar/accion_carta.php` | `VENTA` |
| Venta POS al mayor | `configurar/accion_carta.php` | `VENTA` sobre la fila base |
| Venta POS con combo | `configurar/accion_carta.php` | `VENTA` por cada pieza |
| Checkout web normal | `iseller_store/checkout.php` | `VENTA` |
| Checkout web al mayor | `iseller_store/checkout.php` | `VENTA` sobre la fila base |
| Checkout web con combo | vía `producto_stock_descontar()` | `VENTA` por pieza |
| API móvil de pedidos | `iseller_store/api/v1/orders.php` | `VENTA` |
| Tienda interna (`core/accion_carta.php`) | mismo archivo | `VENTA` |
| Anulación de venta POS | `configurar/deleteVentaAjax.php` | `DEVOLUCION` |
| Devolución por rechazo web | vía `producto_stock_devolver()` | `DEVOLUCION` |

Archivos nuevos: `configurar/stock_ventas.php` y `tests/stock_ventas_test.php`.
Instrumentados: `iseller_store/core/combos.php`, `configurar/accion_carta.php`, `iseller_store/checkout.php`, `configurar/deleteVentaAjax.php`, `iseller_store/api/v1/orders.php`, `iseller_store/core/accion_carta.php`.

## 4. Verificación

- `php -l` sin errores en los 7 archivos tocados.
- Suite completa: **215 casos, 215 en verde** (9 nuevos).
- Pruebas nuevas: registro con saldos, delta cero, resolución por `stock.id`, devolución, tolerancia a fallos, aislamiento por negocio, referencia de variante e integración real con `producto_stock_descontar()` / `producto_stock_devolver()`.
- Revisión manual de los puntos de inserción: todos quedan después del UPDATE exitoso y dentro de la transacción de la venta.

## 5. Qué queda fuera (y por qué)

| Tema | Motivo |
|---|---|
| Modos `CANAL` y `DETALLADO` | Ya llevan su propia contabilidad por lotes (`lotes`, `lotes_detalle`); duplicar el kardex aquí descuadraría. |
| Selección de variante en el carrito POS/web | Requiere cambiar el modelo del carrito y las pantallas; va con la Fase 3. |
| Descuento de stock por variante al vender | Depende del punto anterior. El esquema ya tiene `variacion_id` en `orden_articulos` y `tienda_orden_articulos`. |
| Órdenes de compra y recepción | P3 del backlog de inventario. |

## 6. Cómo comprobarlo a mano

1. Hacer una venta normal en el POS.
2. Abrir `Kardex` en el panel y filtrar por ese producto: debe aparecer un movimiento `VENTA` con la cantidad negativa y los saldos.
3. Eliminar la venta desde el listado: debe aparecer un `DEVOLUCION` que devuelve el saldo.
4. En una venta con combo, deben aparecer movimientos de las piezas, no del combo.
