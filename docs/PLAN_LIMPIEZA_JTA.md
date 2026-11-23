# Plan: convertir jta en Tienda Online + Ventas + Stock

> **Ejecutado el 2026-11-08.** BD nueva `jta` con 51 tablas y semilla mínima.
> Acceso inicial al panel: usuario `admin`, contraseña `admin123` (cambiar al primer ingreso).
> Las decisiones pendientes quedaron cerradas: un solo negocio, sin `/admin` y sin cobro de membresía.

> Objetivo: dejar de depender de la base `iseller`, eliminar los módulos que no se usan
> (sucursales, tutoriales, cierres, compras, descontado, finanzas, gastos, créditos, etc.)
> y quedarse solo con:
>
> 1. Tienda online completa (escaparate, checkout, clientes, pedidos, chat, planes de entrega,
>    publicidad, transportistas, seguimiento).
> 2. Módulo de venta (POS web del panel).
> 3. Control de stock (listado, nuevo producto, modificar stock).

---

## 0. Estado actual verificado

- PHP legacy sin framework. Configuración de BD por `.env`:
  - Hoy toma `C:\xampp\.env` → `DB_NAME=iseller`.
  - `iseller` es una BD compartida: 75 tablas, 6 negocios, 69.178 clientes, 4.405 productos.
  - `configurar/configuracion.php` e `iseller_store/core/db.php` leen el mismo `DB_NAME`
    (`DB_NAME_STORE` es opcional y cae al mismo valor).
- Dos aplicaciones en el mismo código:
  - **Panel/POS:** `publico/production/*` + `configurar/*`.
  - **Tienda:** `index.php` (router por slug) + `iseller_store/*`.
- El menú del panel es dinámico: se arma desde la tabla `menu` (38 filas).
- Ventas POS: `orden` + `orden_articulos` + `fracciones`.
- Ventas de tienda: `tienda_ordenes` + `tienda_orden_articulos` + `tienda_compras_por_usuarios`.
- La tienda **ya descuenta stock en el checkout** (marca `descontado = 'Si'`).
  El módulo `descontado.php` es legacy y se puede quitar sin romper el checkout.
- `listaVentas_back.php` usa `cortes_de_caja` para el resumen "por usuario".
  Hay que reescribir esa parte cuando se eliminen los cierres.
- `iseller_store/core/db.php` tiene `$bss_id = 3` fijo. Hay que cambiarlo (la BD nueva
  arranca con negocio id = 1).
- `publico/production/includes/headers.php` usa dos CSS de `iseller.es/`:
  `animate.css` y `simple-line-icons.css`. Hay que moverlos antes de borrar esa carpeta.

---

## 1. Decisiones acordadas

| Tema | Decisión |
|---|---|
| Tienda online | **Completa**: pedidos, productos/fotos, configuración, chat, planes de entrega, publicidad, transportistas y seguimiento. |
| Datos de la BD nueva | **Limpia + semilla mínima**: 1 negocio, 1 sucursal, 1 admin, menú, configuración y tasas. Sin productos/clientes/ventas. |
| Sucursales | **Una sucursal fija interna**. Se elimina el módulo/UI, pero se conservan las columnas `id_sucursal` y la tabla `sucursales` con una sola fila. Así no hay que reescribir decenas de consultas de stock/ventas. |
| Base de datos | Nueva BD local `jta`, utf8mb4. `.env` propio del proyecto (tiene prioridad sobre `C:\xampp\.env`). |
| Negocios | **Un solo negocio**. Se eliminó el registro público (`registro.php`) y el superpanel `/admin`. |
| Membresía | **Sin cobro de membresía**: se eliminaron el gate, las páginas, la tabla `membresias_pagos` y las columnas `negocio.membresia_*`. |
| Nombre del negocio/slug/admin | Por defecto: negocio `JTA`, slug `jta`, usuario `admin`. |

---

## 2. Base de datos nueva

### 2.1 Estrategia

No se rediseñan tablas ni columnas: se copia la **estructura actual** de las tablas que se
conservan (`mysqldump --no-data`) y se agrega la semilla. Esto evita tocar cientos de consultas.

```bash
mysqldump -uroot iseller --no-data --skip-add-drop-table \
  --tables negocio sucursales ... > sql/jta_schema.sql
```

Luego `sql/jta_seed.sql` con los datos mínimos.

### 2.2 Tablas que se conservan (51)

**Núcleo / panel**
`negocio`, `sucursales`, `configuracion`, `usuarios`, `users_permisos`, `menu`, `user_log`,
`cambio`, `cambios_mostrados`, `cambios_bcv_historico`.

**Catálogo y stock**
`categorias_producto`, `productos`, `stock`, `combo_items`, `lotes`, `lotes_detalle`,
`producto_reglas`, `negocio_productos`.

**Ventas POS**
`orden`, `orden_articulos`, `fracciones`, `clientes`, `errores_ventas`.

**Tienda online (completa)**
`tienda_usuarios`, `tienda_usuarios_direcciones`, `tienda_ordenes`, `tienda_orden_articulos`,
`tienda_ordenes_estados`, `tienda_orden_origen`, `tienda_compras_por_usuarios`,
`tienda_favoritos`, `tienda_historial_puntos`, `tienda_recompensas_usuario`,
`tienda_cliente_notificaciones`, `tienda_reputacion_votos`, `tienda_planes_entrega`,
`tienda_planes_entrega_pedidos`, `tienda_chat_categorias`, `tienda_chat_conversaciones`,
`tienda_chat_mensajes`, `tienda_chat_mensajes_automaticos`, `tienda_chat_mensaje_compra`,
`transportistas`, `transportista_por_negocio`, `transportista_servicios`,
`transportista_tokens`, `transportista_ubicaciones`, `push_dispositivos`, `mail`,
`notificaciones`, `api_refresh_tokens`.

### 2.3 Tablas que se eliminan (24)

`abonos`, `admin_usuarios`, `asignaciones_sucursales`,
`asignaciones_sucursales_bitacora`, `asignaciones_sucursales_conceptos`,
`asignaciones_sucursales_detalles`, `asignaciones_sucursales_movimientos`, `cierres`,
`compras`, `compras_facturas`, `compras_factura_pagos`, `cortes_de_caja`, `creditos`,
`cuentas_sucursales`, `distribuidor`, `empleados`, `gastos`, `gastos_categorias`,
`gastos_recurrentes`, `membresias_pagos`, `pagos_sucursales`, `pos_tokens`,
`stock_ajustes`, `cambios_tasas`.

### 2.4 Semilla mínima

- `negocio` (id 1): nombre `JTA`, slug `jta`, `estado='activo'`,
  `tiene_tienda_virtual=1`, membresía activa (o sin control si se elimina el gate).
- `sucursales` (id 1): `bss_id=1`, nombre `Principal`, `principal=1`, `stockCritico=10`.
- `configuracion` (id 1): `tickets=1`, `bs_ticket=1`, `registro_clientes=0`,
  `cortes_caja=0`, `factura=0`, `id_sucursal=1`, `bss_id=1`.
- `usuarios` (id 1): administrador nivel 1, `bss_id=1`, `id_sucursal=1`,
  contraseña con `password_hash` (se entrega y se cambia al primer ingreso).
- `cambio` + `cambios_mostrados`: 1 fila por negocio con tasas en 1 (editables en el panel).
- `cambios_bcv_historico`: vacía (la tienda tolera que no haya valor).
- `menu`: solo las entradas del punto 3.
- `categorias_producto`, `productos`, `stock`, `clientes`: vacías.

### 2.5 Menú final (tabla `menu`)

| Categoría | Ítem | Archivo |
|---|---|---|
| — | Vender | `ventas.php` |
| ventas | Ventas del día | `listaVentas.php` |
| ventas | Ventas de la semana | `listaVentas_semana.php` |
| ventas | Ventas del mes | `listaVentas_mes.php` |
| stock | Listado de productos | `productos.php` |
| stock | Nuevo producto | `nuevoProducto.php` |
| stock | Modificar stock | `modificar_stock.php` |
| Tienda Online | Pedidos Web | `tienda_pedidos.php` |
| Tienda Online | Productos y Fotos | `tienda_productos.php` |
| Tienda Online | Configuración | `tienda_configuracion.php` |
| Tienda Online | Chat Tienda | `tienda_chat.php` |
| Tienda Online | Planes de Entrega | `tienda_planes_entrega.php` |
| Tienda Online | Publicidad | `tienda_publicidad.php` |
| Tienda Online | Mis transportistas | `tienda_transportistas.php` |
| Ajustes | Tasas de cambio | `cambiar_tasas.php` |
| Ajustes | Configuración | `configuracion.php` |

`tienda_onboarding.php` y `tienda_seguimiento.php` se conservan como páginas de apoyo
(no necesitan ítem de menú).

---

## 3. Módulos: qué queda y qué se va

### 3.1 Queda

**Tienda online (completa)**
- `index.php` (router de tiendas), `iseller_store/**` (escenario, login de clientes,
  checkout, perfil, chat, favoritos, notificaciones, APIs de la tienda).
- Panel de tienda: `tienda_onboarding.php`, `tienda_pedidos.php`, `tienda_productos.php`,
  `tienda_configuracion.php`, `tienda_chat.php`, `tienda_planes_entrega.php`,
  `tienda_publicidad.php`, `tienda_transportistas.php`, `tienda_seguimiento.php`.
- APIs del panel de tienda en `publico/production/db/tienda_*` y
  `publico/production/api/tienda_*`.

**Ventas POS**
- `ventas.php`, `Pagos_Venta.php`, `listaVentas.php`, `listaVentas_semana.php`,
  `listaVentas_mes.php`, `detallesVenta.php`.
- Backend: `configurar/accion_carta.php`, `configurar/listaVentas_back.php`,
  `configurar/deleteVentaAjax.php`, `configurar/carrito.php`, `configurar/la-carta.php`,
  `configurar/consulta_*` usados por el POS.

**Stock**
- `productos.php`, `nuevoProducto.php`, `modificar_stock.php`.
- Backend: `configurar/agregarProducto.php`, `configurar/modificar_stock.php`,
  `configurar/deleteProAjax.php`, `configurar/guardar_categoria.php`.

**Soporte**
- `login.php`, `login/`, `registro.php` (si se mantiene el alta de negocios),
  `configurar/configuracion.php`, `configurar/session.php`, `configurar/_tasas_cambio.php`,
  `configurar/_calculadrora_precios.php`, `configurar/_canal.php`,
  `_ajustes_stock` no, pero `_canal.php` sí (lo usa el checkout de la tienda).
- `publico/production/includes/*`, `publico/production/images|js|assets|theme.css`.
- `publico/vendors/**`, `publico/build/**` (assets compartidos).

### 3.2 Se va

**Módulos del panel**
- Tutoriales: `tutoriales.php`, `db/tutorial_state.php`, modal de tutorial en `header.php`
  y columnas `tutorial_*`.
- Sucursales: `sucursales.php`, `nuevo_producto_sucursal.php`, `seleccion_sucursal*.php`
  (opcional), `deudas_sucursales.php`, `asignaciones.php`, y todo el backend
  `configurar/*sucursal*`, `_asignaciones_sucursales.php`.
- Cierres de caja: `cierres_caja.php`, `registroCierre.php`, `admCierre.php`, y backend
  `configurar/{addCierre,deleteCieAjax,registro_apertura,consulta_apertura,registro_cierre,reabrir_caja}.php`.
- Compras: `nuevaCompra.php`, `compras_facturas.php`, `mostrarFactura.php`, y backend
  `configurar/{nuevaCompra,listado_compras,_factura_compra,factura_compra_acciones}.php`.
- Descontado: `descontado.php`.
- Finanzas: `gastos.php`, `gastos_categorias.php`, `gastos_recurrentes.php`,
  `empleados.php`, `creditos.php`, `creditos_cliente.php`, y todo su backend
  (`configurar/aggregarGasto*`, `setGastoAjax`, `deleteGastoAjax`, `anular_gasto`,
  `gastos_*_crud`, `_gastos_reglas`, `_resumen_mensual`, `aplicar_recurrentes_mes`,
  `cron_recurrentes`, `empleados_crud`, `addEmpleadoAjax`, `setEmpleadosAjax`,
  `creditos_*`, `registrar_abono`, `eliminar_abono`, `eliminar_credito`).
- Membresía: `membresia.php`, `membresia_renovacion.php`, `MembresiaHelper.php`,
  banner en `header.php`, gate en `session.php` y `login/guardar.php`, tabla
  `membresias_pagos`. Si se quiere seguir cobrando a los negocios, se conserva solo esto.
- Estadísticas/consultas: `index.php` (dashboard), `configurar/index_back.php`,
  `rendimiento_categoria.php`, `rendimiento_tienda.php`, `top_vendidos.php`,
  `ficha.php`, `ficha_consulta_periodo.php`, `consultaHistorica.php`,
  `valor_stock.php`, `stock_critico.php`, `errores_ventas.php`, `clientes.php`.
- Stock extra: `productos_al_mayor.php`, `transferir.php`, `combos.php`, `ajustes_stock.php`,
  `canal.php`, `nuevo_producto_sucursal.php`.
- Utilidades no usadas: `users.php`, `permisos.php`, `respaldos/`,
  `publico/hotspot-login/`.

**Apps y carpetas**
- `apk/`, `windows/`, `api/iSellerPOS-Setup-*.exe`, `api/pos_update.zip`.
- APIs del POS/app: `api/pos_*.php`, `api/_pos_comun.php`, `api/app_version*`,
  `api/auth_login.php`, `api/codigos*.php`, `api/push_registrar.php`, `api/tiendas.php`.
- `admin/` (superpanel), `brain/`, `web/`, `iseller.es/` (mover antes las 2 CSS),
  `landing.php`, `temp/` (local, 930 MB, ya ignorado por git).
- `configurar/migrations/` y `sql_migrations/` viejos (reemplazados por `sql/jta_*.sql`).
- APIs de transportista **se conservan**: `api/transportista_*`, `api/transportista_comun.php`,
  `api/pedido_entregado.php`, `api/ruta_entrega.php`.

---

## 4. Cambios de código obligatorios

1. **Nueva conexión**
   - Crear `jta/.env` (ignorado por git) con `DB_NAME=jta`, `DB_NAME_STORE=jta`,
     `DB_USER`, `DB_PASS`. Crear `.env.example`.
   - No tocar `C:\xampp\.env` (lo usan otros proyectos).

2. **`iseller_store/core/db.php`**
   - Quitar `$bss_id = 3;` fijo. Usar `$bss_id = (int)($_SESSION['tienda_bss_id'] ?? 1);`
     o el negocio resuelto por slug. Con una sola tienda, 1 es el valor correcto.

3. **`configurar/session.php`**
   - Eliminar el bloque de verificación de membresía (`MembresiaHelper`).
   - Conservar la validación de sesión y permisos de nivel 2.

4. **`login/guardar.php`**
   - Eliminar la verificación de membresía y el redirect a `membresia_renovacion.php`.

5. **`publico/production/includes/header.php`**
   - Quitar `MembresiaHelper`, banner de renovación y enlace/modal de tutoriales.

6. **`publico/production/includes/menu.php`**
   - Quitar el bloque `facturaCompras`, `MembresiaHelper` y la consulta a `compras_facturas`.
   - Mantener el conteo de pedidos pendientes de la tienda.
   - El resto del menú se controla desde la tabla `menu` (semilla).

7. **`publico/production/includes/requires.php`**
   - Quitar el caso especial de `compras_facturas.php`.
   - Mantener el caso de `tienda_planes_entrega.php` (se conserva).

8. **`configurar/accion_carta.php`**
   - Quitar `require_once("_resumen_mensual.php")` y la llamada `resumen_mensual_invalidar(...)`.
   - Quitar el bloque `if ($tipo === 'credito') { INSERT INTO creditos ... }`.
   - Mantener `orden`, `orden_articulos`, `fracciones` y el descuento de stock.

9. **`configurar/listaVentas_back.php` + `listaVentas_semana.php` + `listaVentas_mes.php`**
   - Reescribir la acción `totales_por_usuario` para agregar desde `orden`/`fracciones`
     y `usuarios`, en vez de `cortes_de_caja`.
   - Cambiar el texto "No hay cortes de caja registrados" por "No hay ventas registradas".
   - `listaVentas.php` puede seguir igual (usa el mismo backend).

10. **`publico/production/ventas.php` + `Pagos_Venta.php`**
    - Quitar el botón/modal de CRÉDITO y la validación de crédito.
    - Quitar la opción "Credito" del selector de `Pagos_Venta.php`.
    - Mantener el descuento de productos dentro de la venta (no es el módulo `descontado`).
    - Dejar el pago fraccionado (`pagoTipo=8`) intacto.

11. **Stock / sucursales**
    - No reescribir consultas: con 1 fila en `sucursales`, los selectores ya se ocultan
      (`count($sucursales) > 1`).
    - Mantener `seleccion_sucursal.php` como fallback o eliminar el redirect en `ventas.php`
      y `requires.php` si se quiere limpiar del todo.

12. **Assets**
    - Mover `iseller.es/css/animate.css` y `simple-line-icons.css` a
      `publico/vendors/` (o `publico/build/css/`) y ajustar `headers.php`.
    - Recién después borrar `iseller.es/`.

13. **Limpieza de esquema (opcional, fase final)**
    - Quitar columnas muertas: `usuarios.tutorial_*`, `configuracion.factura`,
      `configuracion.cortes_caja`, `negocio.membresia_*` (si se elimina el gate).
    - No quitar `orden.descontado` ni `tienda_ordenes.descontado` (los usa el checkout).

---

## 5. Orden de ejecución

### Fase 0 — Respaldo
- `mysqldump iseller` completo a `sql/backup_iseller_<fecha>.sql` (fuera de git).
- Crear rama git `limpieza-jta`.
- Snapshot del estado actual (`git status`).

### Fase 1 — BD nueva
- Crear base `jta` utf8mb4.
- Generar `sql/jta_schema.sql` (51 tablas, sin datos).
- Generar `sql/jta_seed.sql` (semilla del punto 2.4).
- Crear `.env` local y `.env.example`.
- Ejecutar schema + seed y validar conexión con un `SELECT 1`.

### Fase 2 — Recorte de archivos
- Eliminar carpetas/apps del punto 3.2.
- Eliminar páginas y endpoints del panel que no estén en la lista de "queda".
- Antes de borrar `configurar/*`, ejecutar el chequeo de referencias del punto 6.
- Ajustar `.htaccess` (quitar `/inventario` → `landing.php`; conservar router de slugs).

### Fase 3 — Ediciones de código
- Aplicar los cambios 2 a 12 del punto 4.
- Regenerar el menú desde la semilla.

### Fase 4 — Verificación funcional
Checklist del punto 6. Corregir referencias rotas.

### Fase 5 — Limpieza final
- Borrar `temp/`, backups locales pesados y migraciones viejas.
- Revisar `.gitignore` (`.env`, `temp/`, backups).
- Documentar credenciales iniciales (sin commitearlas).

---

## 6. Verificación (criterios de aceptación)

**Estático**
- `grep` de las 24 tablas eliminadas en los archivos que quedan: sin referencias
  (fuera de comentarios/docs).
- `grep` de archivos eliminados en `require/include/fetch/url` de los que quedan: sin referencias.
- `php -l` sobre los archivos modificados.

**Panel**
- Login con el admin de la semilla.
- El menú muestra solo: Vender, Ventas día/semana/mes, Stock (3), Tienda Online (7), Ajustes (2).
- Dashboard/estadísticas/sucursales/cierres/compras/gastos/créditos/tutoriales: no accesibles.
- Venta de contado: crea `orden`, `orden_articulos`, descuenta `stock`, muestra en Ventas del día.
- Venta con pago fraccionado: crea `fracciones` y cuadra totales.
- Anular venta: repone stock y borra orden/artículos/fracciones.
- Producto: crear, editar, listar, modificar stock.
- Tasas: guardar y que la tienda las tome.

**Tienda**
- Abrir `/jta` (slug) y ver la tienda.
- Agregar al carrito, checkout, y ver la orden en `tienda_ordenes` + Pedidos Web.
- El stock baja al comprar.
- Chat, planes de entrega, publicidad, transportistas y seguimiento cargan sin error SQL.
- Login/registro/perfil de cliente de tienda funcionan.

---

## 7. Riesgos y notas

- **Sin datos**: la BD nueva arranca vacía por decisión. Habrá que cargar productos
  manualmente o con un importador aparte.
- **Reportes de ventas**: dependían de `cortes_de_caja`; es el cambio funcional más delicado.
  Hay que validar totales día/semana/mes contra `orden`.
- **Sucursales**: se conserva la columna `id_sucursal` y una fila. Si más adelante se quiere
  borrar del todo, es un refactor grande (≈66 archivos).
- **Membresía**: si el negocio sigue cobrando suscripciones a otros comercios, no eliminar
  `membresias_pagos` ni el gate; avisar antes de la Fase 2.
- **`admin/`**: es el superpanel del proveedor (pagos, inactivos). Si se usa, conservarlo.
- **`registro.php`**: si la plataforma deja de aceptar altas públicas, eliminarlo junto con
  `register_process.php` y las rutas `/registro`.
- **`iseller.es/`**: no borrar antes de mover las 2 CSS que usa el panel.
- **`temp/`**: 930 MB locales; no afecta producción. Borrar solo tras confirmar que no hay
  material de video pendiente.
- **Assets**: `publico/` pesa 133 MB y `iseller_store/` 20 MB; se conservan porque los usan
  las páginas que quedan.

---

## 8. Entregables

1. `sql/jta_schema.sql` — 51 tablas, sin datos.
2. `sql/jta_seed.sql` — negocio, sucursal, admin, configuración, tasas y menú.
3. `jta/.env` (local) + `.env.example`.
4. Código recortado (solo tienda + ventas + stock).
5. `docs/PLAN_LIMPIEZA_JTA.md` (este documento) y checklist de verificación.

---

## 9. Resultado de la ejecución

Ejecutado el 2026-11-08:

- BD `jta` creada y sembrada desde cero: **51 tablas** (antes 75).
- `.env` local del proyecto apuntando a `jta` + `.env.example`.
- Módulos eliminados: tutoriales, sucursales, cierres de caja, compras, descontado,
  gastos, empleados, créditos, membresía, estadísticas, `/admin`, apps POS
  (`apk`, `windows`, `api/pos_*`), marketing (`landing`, `web`, `iseller.es`).
- Menú final: Vender, Ventas día/semana/mes, 3 de stock, 7 de Tienda Online y 2 de Ajustes.
- Crédito eliminado de la venta y de `Pagos_Venta.php`.
- Reporte "por usuario" que dependía de `cortes_de_caja` eliminado; los listados
  día/semana/mes siguen funcionando desde `orden`.
- Caja: se quitó el botón, la apertura/cierre y el reabrir del POS.
- Columnas muertas eliminadas: `usuarios.tutorial_*`, `negocio.membresia_*`/`plan`/
  `proxima_facturacion`, `configuracion.cortes_caja`/`factura`/`cliente`.

Pruebas realizadas con el servidor local:

- Login del panel: OK.
- Venta POS: crea `orden`, `orden_articulos`, descuenta stock: OK.
- Anulación de venta: repone stock y borra la orden: OK.
- Alta de producto y modificación de stock: OK.
- Checkout de la tienda: crea `tienda_ordenes`, artículos, historial y descuenta stock: OK.
- APIs del panel de tienda (pedidos, productos, chat, seguimiento, transportistas,
  notificaciones): OK.
- Todas las páginas conservadas responden HTTP 200 sin errores SQL.
- `php -l` sobre 178 archivos: sin errores de sintaxis.

Pendiente operativo:

- Cargar productos, categorías, clientes y tasas reales en `jta`.
- Cambiar la contraseña inicial `admin123`.
- Configurar el usuario de BD de producción (no `root` sin contraseña).
