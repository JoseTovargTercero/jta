# Acta de la Ola 2 — Catálogo e inventario (2A)

> **Fecha:** 2026-11-23
> **Plan:** `docs/PLAN_MODULOS_ADMIN.md` (Fases 1 y 2)
> **Ejecución:** `docs/EJECUCION_MODULOS_ADMIN.md` §3
> **Estado:** 2A cerrada y verificada. La 2B (kardex de ventas) queda explícitamente pendiente.

---

## 1. Alcance entregado

| Área | Entregado |
|---|---|
| Categorías | CRUD completo, jerarquía de hasta 3 niveles, orden, activo, slug único, borrado protegido |
| Variantes | Alta/edición/baja lógica, código de barras único, precio de ajuste, umbral, stock por sucursal |
| Inventario | Kardex con 9 tipos de movimiento, stock crítico, alertas, cuadre stock vs kardex |
| Transferencias | Solicitud → aprobación → recepción, movimiento doble y anulación |
| Clientes | Listado y ficha 360 de solo lectura con compras POS y resumen |
| Integración | Ajuste manual de stock con kardex, unicidad de códigos al crear producto, enlace a variantes desde productos |

## 2. Archivos

| Tipo | Archivos |
|---|---|
| Migración | `sql/migracion_002_catalogo_inventario.sql` + `sql/rollback_002_catalogo_inventario.sql` |
| Núcleo | `configurar/stock_kardex.php` |
| Repos | `categorias_repo.php`, `variantes_repo.php`, `inventario_repo.php`, `transferencias_repo.php`, `clientes_repo.php` |
| Pantallas | `categorias.php`, `variantes.php`, `stock_critico.php`, `kardex.php`, `transferencias.php`, `clientes.php` |
| Endpoints | `db/categorias_api.php`, `db/variantes_api.php`, `db/stock_critico_api.php`, `db/kardex_api.php`, `db/transferencias_api.php`, `db/clientes_api.php` |
| Integración | `configurar/modificar_stock.php`, `configurar/agregarProducto.php`, `publico/production/productos.php`, `configurar/auth.php` (mapa de páginas) |
| Pruebas | 5 archivos de repos + `tests/stock_kardex_test.php` |

## 3. Verificación

- `php -l` sin errores en los 30 archivos tocados.
- `php tests/run.php`: **206 casos, 206 en verde**.
- Migración 002 aplicada a `jta`; rollback probado en `jta_test`.
- Render real de las seis pantallas nuevas como administrador: sin errores ni warnings.
- Endpoints `listar` de las seis APIs devuelven JSON válido.
- Ajuste manual de stock probado de extremo a extremo: 24 → 25 → 24 con dos movimientos `AJUSTE` correctos en el kardex (los movimientos de prueba se eliminaron después).
- Permisos comprobados con usuarios temporales (eliminados al terminar):

| Usuario | Menú nuevo visible | Páginas permitidas | Páginas denegadas |
|---|---|---|---|
| Ventas | Categorías, Stock crítico, Kardex, Transferencias, Clientes | Categorías, Stock crítico, Clientes | Usuarios |
| Contabilidad | Clientes | Clientes | Stock crítico, Categorías |

## 4. Correcciones durante la supervisión

1. **`bind_param` del kardex desalineado** (error propio): `notas` se enlazaba como entero. Detectado de forma independiente por dos subagentes y corregido a `iiiisdddsiis`; se añadió una prueba que valida `notas`, referencia y tipo.
2. **Semántica de `orden.status`**: el status 4 es venta al mayor (venta real) y el 3 es descuento/ajuste. El repositorio de clientes excluía el 4 de las métricas; corregido a excluir solo el 3, con pruebas ajustadas.
3. **Codificación de archivos**: un uso indebido de `Get-Content`/`Set-Content` de PowerShell corrompió acentos y añadió BOM en tres archivos. Se revirtió la doble codificación y se verificó que no quedara BOM ni mojibake.

## 5. Decisiones de diseño

- **Producto con variantes**: el stock de la variante vive en `variacion_stock`; el stock del producto no se duplica en los reportes de críticos (la consulta excluye productos que ya tienen variantes).
- **Kardex con cantidad firmada**: `SUM(cantidad)` reconstruye el saldo; `stock_anterior`/`stock_nuevo` permiten auditar cada paso.
- **Stock nunca negativo por defecto**, con opción explícita `permitir_negativo`.
- **Alertas**: una fila por producto/variante y sucursal; se sincronizan al abrir el stock crítico, no en cada venta.
- **Transferencias**: el stock se mueve al recibir, no al solicitar; recepción idempotente y con verificación previa de saldo.
- **Clientes**: solo lectura en esta ola; la unificación POS/web y el CRUD van en la Fase 3.

## 6. Kardex de ventas (completado en 2B)

La Ola 2B conectó el kardex a la venta POS, al checkout web, a la API móvil, a la tienda interna y a las anulaciones/devoluciones, incluyendo combos a través de los helpers compartidos. Ver `docs/ACTA_OLA2B_KARDEX_VENTAS.md`.

Siguen fuera de alcance:

- Modos `CANAL`/`DETALLADO`, que ya llevan contabilidad propia por lotes.
- Selección de variante en el carrito POS/web y descuento de stock por variante al vender.
- Importación CSV, duplicado de producto y órdenes de compra.

## 7. Cómo revertir

```sql
SOURCE sql/rollback_002_catalogo_inventario.sql;
```

Elimina kardex, alertas, transferencias y las columnas nuevas. Hacer respaldo antes (`%TEMP%\opencode\jta_pre_ola2.sql`).
