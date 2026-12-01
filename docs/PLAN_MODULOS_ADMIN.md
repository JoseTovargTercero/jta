# Plan de implementación de los módulos del administrador — JTA

> **Fecha:** 2026-11-23
> **Alcance:** panel administrativo (`publico/production/` + `configurar/`), tienda online (`/` e `iseller_store/`), API v1 y base de datos `jta`.
> **Objetivo:** comparar los 9 módulos solicitados con lo que ya existe y trazar un plan realista, por fases y por módulos, para cubrir lo que falta.

---

## 1. Resumen ejecutivo

JTA ya tiene una base funcional importante: punto de venta (POS), catálogo con productos/variaciones, stock por sucursal, tienda online con checkout, pedidos web con flujo de estados, transportistas con seguimiento en mapa y reportes PDF.

Sin embargo, el panel está construido como **POS + tienda online**, no como un ERP/e-commerce completo. Los huecos más grandes son:

1. **Usuarios y permisos**: no hay pantalla para crear usuarios ni roles; solo existen niveles fijos (`nivel 1/2`) y permisos por archivo de menú.
2. **Pagos y facturación**: los cobros son manuales y no hay libro de pagos, verificación formal, conciliación ni factura fiscal.
3. **Promociones**: no existen cupones, campañas ni descuentos automáticos.
4. **CRM**: existen las tablas de clientes y el historial, pero no una pantalla de administración, segmentación ni notas.
5. **Inventario**: hay stock por sucursal y alertas en reportes, pero no kardex, alertas activas, stock por variante ni transferencias.
6. **Pedidos**: los pedidos web tienen flujo de estados; las ventas POS no tienen ciclo de vida ni devoluciones formales.
7. **Reportes**: hay PDFs potentes, pero no están enlazados al menú ni existe un dashboard con conversión y márgenes.
8. **Envíos**: hay reparto y seguimiento, pero no zonas/tarifas configurables ni guías.
9. **Catálogo**: se crea producto con variantes, pero no se editan variantes, no hay stock/precio por variante y las categorías solo se crean.

**Esfuerzo estimado:** 16–19 semanas con 1 desarrollador; 10–12 semanas con 2 desarrolladores en paralelo. La Fase 0 (permisos + auditoría + base técnica) es la única estrictamente secuencial.

---

## 2. Arquitectura actual relevante

| Capa | Ubicación | Notas |
|---|---|---|
| Login del panel | `login.php`, `login/guardar.php` | Tabla `usuarios`; sesión `JTA_PANEL`; niveles 1 y 2 |
| Panel | `publico/production/*.php` | Menú dinámico desde tabla `menu`; permisos en `users_permisos` |
| Backend legado | `configurar/*.php` | Endpoints AJAX del POS y del catálogo |
| Backend nuevo | `publico/production/db/*_api.php` | APIs JSON del panel (pedidos, productos, chat, etc.) |
| Tienda online | `index.php`, `iseller_store/` | Checkout, cuenta de cliente, puntos, direcciones |
| API móvil | `iseller_store/api/v1/` | Auth JWT, productos, pedidos, direcciones, tracking |
| Transportistas | `api/transportista_*.php`, `publico/production/tienda_seguimiento.php` | App externa + mapa en panel |
| BD | `sql/jta_schema.sql`, `sql/jta_seed.sql` | Un solo negocio (`bss_id=1`), con columnas multi-negocio ya presentes |

**Dos canales de venta conviven:**

- POS: tablas `orden`, `orden_articulos` (campo `status` = **tipo de venta**, no estado logístico).
- Web: tablas `tienda_ordenes`, `tienda_orden_articulos`, `tienda_ordenes_estados` (estado logístico real 1–6).

**Dos identidades de cliente conviven:**

- POS: `clientes` (cédula, nombre, teléfono).
- Web: `tienda_usuarios` + `tienda_usuarios_direcciones`.

Esta duplicidad es la deuda técnica principal para CRM, reportes y facturación.

---

## 3. Matriz de cumplimiento

| # | Módulo | Estado | Cobertura | Qué existe | Qué falta (resumen) |
|---|---|---|---|---|---|
| 1 | Catálogo y productos | 🟡 Parcial | ~70% | CRUD de productos, precios, categorías (solo crear), variantes talla/color, fotos, combos, publicación en tienda | Editar/eliminar variantes, stock y precio por variante, CRUD completo de categorías, importación masiva, duplicar producto, SKU único |
| 2 | Inventario y stock | 🟡 Parcial | ~55% | Stock por sucursal, `visible_venta`, reserva en checkout, descuento al vender, devolución al cancelar, combos, lotes/canal | Kardex, alertas activas de stock bajo, umbral por producto, transferencias entre sucursales, órdenes de compra, stock por variante |
| 3 | Pedidos y ventas | 🟡 Parcial | ~60% | POS completo, pedidos web con estados 1→2→6→3→4, rechazo con devolución de stock, historial, planes de entrega | Unificar estados POS/web, devoluciones y reembolsos formales, cancelación parcial, abonos/crédito, cambios |
| 4 | Clientes (CRM) | 🔴 Bajo | ~25% | `clientes`, `tienda_usuarios`, direcciones, historial de compras, puntos/niveles (parcial) | Pantalla de clientes, ficha 360, segmentos, etiquetas, notas, consentimiento, unificación POS/web |
| 5 | Pagos y facturación | 🔴 Bajo | ~30% | Métodos manuales (punto, pago móvil, transferencia, efectivo, divisas, fraccionado), referencia única, datos bancarios | Libro de pagos, verificación/conciliación, pasarela, factura fiscal, RIF, IVA, notas de crédito, reembolsos |
| 6 | Envíos y logística | 🟡 Parcial | ~65% | Delivery gratis/pagado con mínimo, zona comunidad/municipio, retiro en tienda, transportistas, mapa, planes de entrega | Zonas y tarifas por zona, cotización en checkout, guías, SLA, liquidación a transportistas, agenda de retiro |
| 7 | Promociones y descuentos | 🔴 Muy bajo | ~10% | Descuento “al mayor”, tipo de venta “descuento” (ajuste de stock), tablas de recompensas | Cupones, campañas, descuentos automáticos, ofertas por volumen, envío gratis promocional, reglas y vigencias |
| 8 | Reportes y analítica | 🟡 Parcial | ~45% | PDF diario/semanal/mensual/anual, stock crítico, productos, top vendidos, listas de ventas, exportaciones | Dashboard, conversión, márgenes, ventas por canal/categoría, cohortes, reportes programados, enlaces en menú |
| 9 | Usuarios y permisos | 🔴 Bajo | ~30% | `usuarios`, niveles 1/2, `users_permisos`, menú dinámico, log de login | CRUD de usuarios, roles configurables, permisos por acción, alcance por sucursal, auditoría, 2FA, recuperación de contraseña |

Leyenda: ✅ completo · 🟡 parcial · 🔴 bajo/ausente.

---

## 4. Diagnóstico por módulo

### 4.1 Catálogo y productos

**Existe**
- `productos.php` y `nuevoProducto.php`: alta, listado, edición de precio/stock, eliminación, filtros, top vendidos.
- `configurar/agregarProducto.php`: inserta producto, stock por sucursal, variaciones y foto.
- `producto_variaciones` (`talla`, `color`, `codigo_barras`, `foto_url`) y `combo_items`.
- `tienda_productos.php` + `db/tienda_productos_api.php`: publicación/despublicación, foto principal, reglas de compra.
- `categorias_producto` y `configurar/guardar_categoria.php` (solo alta).

**Falta**
- No hay edición de variaciones ya creadas (solo se crean al alta).
- El stock es por producto/sucursal, no por combinación talla/color; no se puede saber que “M/rojo” está agotado.
- No hay precio diferenciado por variante.
- No hay CRUD de categorías (editar, jerarquía, orden, desactivar, eliminar).
- No hay unicidad real de SKU/código de barras a nivel de producto/variante.
- No hay importación CSV/Excel ni duplicado de producto.
- No hay campos de SEO/atributos libres (solo material, género, marca).

### 4.2 Inventario y stock

**Existe**
- `stock` por producto y sucursal; `sucursales.stockCritico`.
- Reserva atómica de stock en el checkout web y descuento al vender en POS.
- Devolución de stock al rechazar un pedido web o eliminar una venta POS.
- Modos `NORMAL`, `CANAL`, `DETALLADO`, lotes (`lotes`, `lotes_detalle`), combos (`combo_items`), `visible_venta`.
- Reporte PDF `publico/build/pdf/stock.php` y stock crítico en `reporteDia.php`.

**Falta**
- No hay kardex/movimientos: solo se sobrescribe `stock.stock`, sin historial de quién/cuándo/por qué.
- No hay alertas activas ni notificaciones push/panel al bajar del mínimo; el tipo `stock` existe en el helper de notificaciones pero nadie lo dispara.
- Umbral crítico solo por sucursal, no por producto.
- No hay transferencias entre sucursales ni órdenes de compra/recepción.
- No hay stock por variante.
- No hay vista de “agotados/próximos a agotarse” en el menú (solo PDF).

### 4.3 Pedidos y ventas

**Existe**
- POS con venta normal, crédito, descuento, al mayor, pago fraccionado, nota de entrega.
- Pedidos web con estados 1 Pendiente, 2 En preparación, 6 Transportista asignado, 3 Enviado, 4 Entregado, 5 Rechazado.
- Transiciones validadas con bloqueo `FOR UPDATE`; rechazo devuelve stock; historial en `tienda_ordenes_estados`.
- Asignación manual o masiva de transportista, notificaciones, mapa.

**Falta**
- Los estados web y el POS no comparten modelo: `orden.status` guarda el tipo de venta (1–4), no un estado.
- Devoluciones/reembolsos no existen como proceso: solo “rechazar” y “eliminar venta”.
- No hay cancelación parcial ni devolución de artículos sueltos.
- No hay abonos/cuenta corriente para ventas a crédito.
- No hay timeline unificado ni búsqueda global de pedidos POS + web.
- No hay cambios (talla/color) ni notas internas por pedido.

### 4.4 Clientes (CRM)

**Existe**
- `clientes` (cédula, nombre, teléfono, sucursal).
- Registro opcional de cliente en el POS (`configuracion.registro_clientes`).
- `tienda_usuarios`, direcciones, historial (`tienda_compras_por_usuarios`), puntos y niveles, referidos.
- API v1 `auth`, `addresses`, `orders` para la app.

**Falta**
- Ninguna pantalla de administración de clientes (listar, buscar, crear, editar, desactivar).
- Ficha 360: compras POS + web, direcciones, tickets, conversaciones, puntos, deuda.
- Segmentación, etiquetas, notas, consentimiento de marketing.
- Unificación de identidad entre `clientes.cedula` y `tienda_usuarios.email`.
- Importación/exportación y detección de duplicados.

### 4.5 Pagos y facturación

**Existe**
- Métodos manuales del POS: punto, BioPago, pesos, efectivo, pago móvil, transferencia, dólares, fraccionado (`fracciones`).
- Checkout web con datos bancarios, referencia y hora de operación; referencia única por negocio.
- Reportes PDF con totales por método de pago.
- Cuentas por cobrar implícitas en ventas a crédito (sin módulo).

**Falta**
- No hay pasarela de pago (Stripe/PayPal/Mercado Pago/Culqi) ni pago con tarjeta online.
- No hay tabla/libro de pagos por orden con estado (`pendiente`, `confirmado`, `rechazado`, `reembolsado`).
- No hay verificación formal del comprobante ni conciliación bancaria.
- No hay factura fiscal: RIF, razón social, dirección fiscal, IVA, correlativo, nota de crédito.
- No hay reembolsos ni registro de devoluciones de dinero.
- No hay estado de cuenta/cobranza para créditos.

### 4.6 Envíos y logística

**Existe**
- `negocio.config_delivery`: gratis/pagado, costo, mínimo para envío gratis, zona comunidad/municipio.
- `tipo_entrega` delivery/retiro en tienda; importe de envío guardado en la orden.
- Transportistas (`transportistas`), asignación, estados, ubicaciones y mapa (`tienda_seguimiento.php`).
- Planes de entrega (`tienda_planes_entrega`) para agrupar pedidos.

**Falta**
- Zonas de entrega configurables con tarifas propias (no solo comunidad/municipio global).
- Cotización de envío en checkout según zona/coordenadas.
- Guías/números de seguimiento y enlaces públicos.
- SLA/tiempos estimados, intentos de entrega, evidencia (foto/firma).
- Liquidación/pagos a transportistas.
- Agenda de retiro en tienda y verificación de código.
- Reglas de peso/volumen y envío gratis por promoción.

### 4.7 Promociones y descuentos

**Existe**
- Descuento “al mayor” (`productos.mayor`, `descontado`).
- Tipo de venta “descuento” usado para ajustes de stock.
- Tablas de recompensas/puntos (`tienda_recompensas_usuario`, `tienda_historial_puntos`) y API de recompensas.

**Falta**
- Cupones (porcentaje, monto fijo, envío gratis), código único, vigencia, mínimo, usos máximos, por cliente.
- Descuentos automáticos por campaña, categoría, producto o volumen.
- Ofertas por temporada, bundles, “2x1”, precio tachado.
- Restricciones y combinabilidad; auditoría de uso.
- Validación en POS y checkout, no solo en tienda.

### 4.8 Reportes y analítica

**Existe**
- PDFs: `reporteDia.php`, `reporteSemana.php`, `reporteMes.php`, `reporteAno.php`, `stock.php`, `productos.php`, `precio.php`.
- Top vendidos y listas de ventas (`listaVentas.php`, `_semana`, `_mes`).
- Exportación CSV/PDF desde listas y `pdfmake` en el frontend.

**Falta**
- Dashboard de inicio con KPIs (ventas hoy/mes, ticket promedio, margen, pedidos pendientes).
- Ventas por canal, categoría, producto, sucursal y método de pago en una sola vista.
- Conversión: no hay eventos de visita, add-to-cart, checkout abandonado.
- Márgenes y rentabilidad (precio de compra vs venta) consolidados.
- Cohortes/retención y clientes nuevos vs recurrentes.
- Reportes programados por correo y enlaces en el menú (hoy los PDFs no están enlazados).

### 4.9 Usuarios y permisos

**Existe**
- `usuarios` con `nivel` (1 administrador, 2 usuario), `bss_id`, `id_sucursal`.
- `users_permisos` + `menu`: el nivel 2 solo ve los ítems asignados.
- `configurar/session.php` y `publico/production/includes/requires.php` validan sesión y archivo permitido.
- Log de intentos de login (`user_log`).

**Falta**
- CRUD de usuarios (crear, editar, desactivar, resetear contraseña).
- Roles configurables (administrador, ventas, almacén, contabilidad) y permisos por acción (ver/crear/editar/eliminar), no solo por página.
- Validación server-side de permisos en endpoints (`configurar/`, `publico/production/db/`, `api/`), no solo en menú/página.
- Alcance por sucursal en todas las consultas.
- Auditoría de acciones (quién cambió precio, stock, estado, pago).
- 2FA para administradores y política de contraseñas.
- El campo `menu.admin` no se usa; `admin/` fue retirado.

---

## 5. Principios rectores

1. **Un solo negocio, pero sin romper `bss_id`.** Todas las tablas y consultas nuevas deben filtrar por `bss_id` (y sucursal cuando aplique).
2. **Permisos en servidor.** El menú oculta; el backend debe prohibir. Cada endpoint nuevo valida rol + sucursal.
3. **No reescribir el POS.** Se extiende con tablas nuevas y capas de servicio; se evita tocar el flujo de venta mientras se agregan módulos.
4. **Migraciones SQL versionadas.** Cada cambio de esquema en `sql/migracion_*.sql`, con rollback documentado y sin editar el esquema base ya aplicado.
5. **Idempotencia y transacciones.** Stock, pagos y facturas se mueven con `begin_transaction`, `FOR UPDATE` y claves únicas.
6. **Compatibilidad.** Los campos actuales (`nivel`, `status`, `descontado`) se conservan; los nuevos se agregan de forma aditiva.
7. **UX consistente.** Las pantallas nuevas siguen el estilo del panel (`includes/header.php`, `menu.php`, clases `dash-*`) y se registran en `menu` + `users_permisos`.

---

## 6. Roadmap por fases

> Estimaciones en días-desarrollador (d-dev), no calendario. Cada fase termina con migración aplicada, pruebas y despliegue.

### Fase 0 — Fundaciones: seguridad, roles y auditoría (8–10 d-dev)

**Módulos:** Usuarios y permisos (base), transversal.

**Entregables**
- Modelo de roles: `roles`, `rol_permisos`, `usuario_rol` (o `usuarios.rol_id`), conservando `nivel` para compatibilidad.
- Catálogo de permisos por módulo/acción: `ver`, `crear`, `editar`, `eliminar`, `aprobar`, `exportar`.
- Middleware `configurar/auth.php` con `requiere_permiso($modulo, $accion)` y `requiere_sucursal($id)`.
- CRUD de usuarios y roles en `publico/production/usuarios.php` y `roles.php`.
- Reset de contraseña de staff + política mínima + 2FA opcional (TOTP) para nivel administrador.
- Tabla `auditoria` y helper `auditar($entidad, $id, $accion, $antes, $despues)`.
- Token CSRF en formularios POST del panel y validación en endpoints críticos.
- Menú: usar `menu.admin` o nueva columna `modulo` para mapear permisos; enlaces de reportes.
- Script de migración y seed de roles base: Administrador, Ventas, Almacén, Contabilidad.

**Criterios de aceptación**
- Un usuario “Ventas” no puede abrir `configuracion.php`, `usuarios.php` ni ejecutar endpoints de stock/precio aunque escriba la URL.
- Todo cambio de precio, stock, estado de pedido y pago queda en `auditoria`.
- Los POST del panel rechazan peticiones sin token CSRF.
- Tests manuales de matriz de permisos por rol y sucursal.

**Riesgo si se omite:** cualquier módulo posterior queda sin control de acceso real.

---

### Fase 1 — Catálogo completo (8–10 d-dev)

**Módulos:** Catálogo y productos (principal), Inventario (preparación).

**Entregables**
- Edición de variantes: `publico/production/db/tienda_productos_api.php` + pantalla de edición; alta/baja, talla, color, código, foto, activo.
- Stock por variante: tabla `variacion_stock (variacion_id, sucursal_id, stock)` o columnas en `producto_variaciones`; descuento/reserva y validación en POS/checkout.
- Precio por variante: `precio_ajuste` o `precio_usd` en `producto_variaciones`; cálculo en carrito y POS.
- CRUD completo de categorías: editar, jerarquía (`padre_id`), orden, activo, eliminar con validación de productos asociados.
- SKU/código de barras único por negocio (producto y variante) con índice único.
- Importación CSV/Excel y duplicado de producto (con variantes y stock inicial).
- Vista de catálogo con filtros por estado, categoría, stock, publicación y variante.
- Validaciones de campos y sanitización; logs de cambios.

**Criterios de aceptación**
- Se puede editar una variante existente y su stock sin borrar el producto.
- Dos productos/variantes no pueden compartir código de barras en el mismo negocio.
- El checkout y el POS descuentan la variante correcta.
- Importación de 500 productos con reporte de errores por fila.

---

### Fase 2 — Inventario y stock (8–10 d-dev)

**Módulos:** Inventario y stock.

**Entregables**
- Tabla `stock_movimientos` (kardex): tipo `ENTRADA`, `SALIDA`, `AJUSTE`, `RESERVA`, `LIBERACION`, `VENTA`, `DEVOLUCION`, `TRANSFERENCIA`, `MERMA`; stock anterior/nuevo, referencia, usuario, notas.
- Registrar movimiento en cada operación existente (venta POS, checkout, rechazo, eliminación, ajuste manual, combos, canal).
- Umbral por producto/sucursal (`stock.stock_minimo`) además de `sucursales.stockCritico`.
- Pantalla “Stock crítico” en el menú con filtros, semáforo y acciones rápidas.
- Alertas: notificación in-app/push/email al cruzar el mínimo, con tabla `stock_alertas` para evitar duplicados.
- Transferencias entre sucursales con solicitud, aprobación y movimiento doble.
- Vista de kardex por producto y por sucursal, con exportación.
- Conciliación: reporte que compare stock actual vs suma de movimientos.

**Criterios de aceptación**
- Todo cambio de stock genera exactamente un movimiento.
- El kardex reconstruye el stock actual (cuadre al 100% en una sucursal de prueba).
- Una venta concurrente no deja stock negativo.
- Al bajar del mínimo se genera una sola alerta por producto/sucursal hasta reabastecer.

---

### Fase 3 — Pedidos y clientes (12–15 d-dev)

**Módulos:** Pedidos y ventas + Clientes (CRM).

**Pedidos**
- Unificar el modelo de estados: nueva tabla `orden_estados` para POS (o `estado_logistico` en `orden`) y vista común con `tienda_ordenes_estados`.
- Timeline unificado en detalle de pedido (POS y web).
- Devoluciones: tablas `devoluciones` y `devolucion_items`; motivos, estado, reembolso, devolución de stock y nota de crédito.
- Cancelación total/parcial con recálculo de totales y stock.
- Abonos/cuenta corriente para ventas a crédito: tabla `abonos` y saldo por cliente.
- Notas internas y adjuntos por pedido.
- Búsqueda global por cliente, cédula, referencia, producto o fecha.

**CRM**
- Pantalla `clientes.php`: listado, búsqueda, filtros, alta/edición, activación.
- Ficha 360: datos, direcciones, compras POS/web, deuda, puntos, tickets, conversaciones.
- Unificación: `clientes.tienda_usuario_id`, email y cédula normalizada; proceso de deduplicación.
- Etiquetas/segmentos (`cliente_etiquetas`, `cliente_etiqueta_rel`) y notas.
- Consentimiento de marketing y exportación para campañas.
- Importación/exportación CSV.

**Criterios de aceptación**
- Un pedido POS y uno web se ven en la misma lista y comparten estados equivalentes.
- Una devolución parcial devuelve stock solo de los artículos devueltos y genera el movimiento.
- La ficha del cliente suma correctamente compras POS + web y saldo pendiente.
- No se puede registrar dos clientes con la misma cédula/email en el negocio.

---

### Fase 4 — Pagos y facturación (12–15 d-dev)

**Módulos:** Pagos y facturación.

**Entregables**
- Tabla `pagos`: orden (POS/web), método, moneda, monto, tasa, referencia, comprobante, estado, verificado por/fecha.
- Migrar el pago fraccionado (`fracciones`) a `pagos` manteniendo compatibilidad.
- Verificación de pagos: bandeja de comprobantes pendientes, aprobar/rechazar, motivo; reflejo en la orden.
- Conciliación bancaria básica: importar extracto CSV y cruzar por referencia/monto/fecha.
- Pasarela online (mínimo una): Stripe o Mercado Pago, con webhook idempotente; dejar interfaz `PasarelaPago` para agregar otras.
- Facturación fiscal: campos en `negocio` (RIF, razón social, dirección fiscal, contribuyente IVA) y tablas `facturas`, `factura_lineas`, `notas_credito`.
- Correlativo por serie con `FOR UPDATE`; IVA configurable; PDF de factura y nota de crédito con TCPDF.
- Recibos simples para POS (ticket) y reimpresión.
- Reembolsos: registrar pago reverso y nota de crédito; estados.
- Estado de cuenta/cobranza para créditos y exportación.

**Criterios de aceptación**
- Toda orden tiene uno o más pagos cuyo total cuadra (o saldo pendiente explícito).
- Un pago rechazado no marca la orden como pagada.
- El correlativo fiscal no tiene huecos ni duplicados bajo concurrencia.
- La factura incluye RIF, IVA y datos fiscales; se puede anular con nota de crédito.
- Un webhook duplicado no duplica el pago.

---

### Fase 5 — Envíos y logística (8–10 d-dev)

**Módulos:** Envíos y logística.

**Entregables**
- Tabla `zonas_entrega`: nombre, tipo, geometría/lista de comunidades, costo, mínimo para gratis, tiempo estimado, activo.
- Cotización en checkout: resolver zona por coordenadas/lista y calcular costo; guardar `zona_id` y desglose.
- Reglas de envío gratis por zona, monto o promoción.
- Configuración de retiro en tienda: dirección, horarios, instrucciones, código de retiro.
- Tabla `envios` o extensión de `transportista_servicios`: guía, tracking público, intentos, evidencia (foto/firma), SLA.
- Página pública de seguimiento por guía (sin login) y enlace en el pedido.
- Liquidación a transportistas: tarifas por entrega, entregas completadas, pagos y estado de cuenta.
- Reportes de entregas: tiempos, rechazos, zonas con más demanda.

**Criterios de aceptación**
- El checkout cobra la tarifa de la zona correcta y muestra el tiempo estimado.
- Una orden de retiro no cobra envío y genera código de retiro.
- El cliente puede seguir su guía sin iniciar sesión.
- La liquidación de un transportista cuadra con sus entregas completadas.

---

### Fase 6 — Promociones y descuentos (8–10 d-dev)

**Módulos:** Promociones y descuentos.

**Entregables**
- Tablas `cupones`, `cupon_productos`, `cupon_usos`; tipos porcentaje, monto fijo y envío gratis.
- Reglas: vigencia, mínimo de compra, usos totales, usos por cliente, alcance (todo/categoría/producto), combinabilidad.
- Validación en POS y checkout con mensajes claros; cálculo único reutilizable (`core/promociones.php`).
- Descuentos automáticos: campañas por temporada, categoría, volumen (`promociones`, `promocion_items`, `promocion_reglas`).
- Precio tachado/oferta visible en tienda y POS.
- Panel de campañas: calendario, estado, métricas de uso y revenue atribuido.
- Auditoría de canjes y prevención de abuso (una vez por cliente/orden).

**Criterios de aceptación**
- Un cupón vencido, agotado o fuera de alcance se rechaza en servidor.
- El mismo cupón no se aplica dos veces a la misma orden ni supera el máximo por cliente.
- El descuento se refleja igual en POS, checkout y factura.
- Se puede pausar una campaña y deja de aplicarse de inmediato.

---

### Fase 7 — Reportes y analítica (8–10 d-dev)

**Módulos:** Reportes y analítica.

**Entregables**
- Dashboard de inicio (`publico/production/inicio.php`) con KPIs: ventas hoy/mes, ticket promedio, margen, pedidos pendientes, stock crítico, clientes nuevos.
- Reportes interactivos: ventas por periodo, canal, sucursal, categoría, producto, método de pago y vendedor; comparación con periodo anterior.
- Márgenes: costo vs venta, utilidad por producto/categoría, productos sin margen.
- Embudo de conversión: eventos `visita`, `ver_producto`, `add_cart`, `checkout`, `compra` en `analytics_eventos` (tienda y API).
- Carritos abandonados y recuperación (email/push).
- Clientes: nuevos vs recurrentes, frecuencia, RFM básico, cohortes.
- Reportes programados por correo (diario/semanal) reutilizando PHPMailer.
- Enlazar todos los PDFs existentes en el menú y unificarlos con los nuevos.

**Criterios de aceptación**
- Los KPIs del dashboard cuadran con las sumas de `orden` + `tienda_ordenes` para el rango.
- La conversión se calcula con eventos reales, no estimaciones.
- Un reporte programado llega por correo y adjunta PDF/CSV.
- Todo reporte respeta permisos y sucursal del usuario.

---

### Fase 8 — Endurecimiento y salida a producción (5–7 d-dev)

- Pruebas de regresión del POS y checkout (venta, reserva, cancelación, devolución).
- Pruebas de concurrencia (stock, correlativo, cupones, pagos).
- Revisión de seguridad: CSRF, XSS, SQL injection, sesiones, permisos, rate limit en login.
- Respaldos y plan de rollback por migración.
- Documentación de usuario por rol y capacitación.
- Monitoreo de errores (`errores_ventas`, logs) y alertas.

---

## 7. Backlog detallado por módulo

Prioridad: **P0** bloqueante/seguridad, **P1** alto impacto, **P2** deseable, **P3** futuro.

### 7.1 Catálogo y productos

| Tarea | Fase | Prioridad | Est. |
|---|---|---|---|
| CRUD de variantes (editar/eliminar/activar) | 1 | P1 | 3 d |
| Stock por variante + validación en POS/checkout | 1 | P1 | 4 d |
| Precio por variante | 1 | P1 | 2 d |
| CRUD y jerarquía de categorías | 1 | P2 | 2 d |
| SKU/código de barras único | 1 | P1 | 1 d |
| Importación CSV/Excel y duplicado | 1 | P2 | 3 d |
| Campos SEO/atributos y descripciones ricas | 1 | P3 | 2 d |
| Historial de cambios de precio | 2 | P2 | 1 d |

### 7.2 Inventario y stock

| Tarea | Fase | Prioridad | Est. |
|---|---|---|---|
| Tabla y helper de kardex | 2 | P1 | 2 d |
| Registrar movimientos en todas las operaciones | 2 | P1 | 3 d |
| Umbral por producto y alertas | 2 | P1 | 2 d |
| Pantalla de stock crítico | 2 | P1 | 2 d |
| Transferencias entre sucursales | 2 | P2 | 3 d |
| Órdenes de compra/recepción | 2 | P3 | 4 d |
| Conciliación stock vs kardex | 2 | P2 | 1 d |
| Conteo físico/inventario cíclico | 2 | P3 | 3 d |

### 7.3 Pedidos y ventas

| Tarea | Fase | Prioridad | Est. |
|---|---|---|---|
| Estado logístico para POS | 3 | P1 | 2 d |
| Timeline unificado POS/web | 3 | P1 | 2 d |
| Devoluciones y devolución de stock | 3 | P1 | 4 d |
| Cancelación parcial | 3 | P2 | 2 d |
| Abonos/cuenta corriente | 3 | P2 | 3 d |
| Notas internas y adjuntos | 3 | P3 | 1 d |
| Búsqueda global de pedidos | 3 | P2 | 2 d |
| Cambios de talla/color | 3 | P3 | 2 d |

### 7.4 Clientes (CRM)

| Tarea | Fase | Prioridad | Est. |
|---|---|---|---|
| CRUD y listado de clientes | 3 | P1 | 3 d |
| Ficha 360 | 3 | P1 | 3 d |
| Unificación POS/web y deduplicación | 3 | P1 | 3 d |
| Etiquetas, segmentos y notas | 3 | P2 | 2 d |
| Consentimiento y exportación | 3 | P2 | 1 d |
| Importación CSV | 3 | P3 | 1 d |
| RFM/cohortes (con analítica) | 7 | P3 | 3 d |

### 7.5 Pagos y facturación

| Tarea | Fase | Prioridad | Est. |
|---|---|---|---|
| Tabla `pagos` y migración de fraccionado | 4 | P1 | 3 d |
| Verificación de comprobantes | 4 | P1 | 3 d |
| Conciliación bancaria CSV | 4 | P2 | 3 d |
| Pasarela online + webhook | 4 | P1 | 5 d |
| Datos fiscales del negocio | 4 | P1 | 1 d |
| Facturas, correlativo, IVA y PDF | 4 | P1 | 5 d |
| Notas de crédito y reembolsos | 4 | P1 | 3 d |
| Cobranza de créditos | 4 | P2 | 2 d |

### 7.6 Envíos y logística

| Tarea | Fase | Prioridad | Est. |
|---|---|---|---|
| Zonas y tarifas | 5 | P1 | 3 d |
| Cotización en checkout | 5 | P1 | 2 d |
| Retiro en tienda con código | 5 | P2 | 1 d |
| Guías y tracking público | 5 | P2 | 2 d |
| Evidencia/SLA | 5 | P3 | 2 d |
| Liquidación a transportistas | 5 | P2 | 3 d |
| Reportes logísticos | 7 | P3 | 1 d |

### 7.7 Promociones y descuentos

| Tarea | Fase | Prioridad | Est. |
|---|---|---|---|
| Motor de cupones | 6 | P1 | 3 d |
| Validación POS + checkout | 6 | P1 | 2 d |
| Descuentos automáticos/campañas | 6 | P2 | 3 d |
| Ofertas por volumen/bundles | 6 | P2 | 2 d |
| Panel de campañas y métricas | 6 | P2 | 2 d |
| Precio tachado en tienda | 6 | P2 | 1 d |
| Auditoría y antifraude | 6 | P1 | 1 d |

### 7.8 Reportes y analítica

| Tarea | Fase | Prioridad | Est. |
|---|---|---|---|
| Dashboard de inicio | 7 | P1 | 3 d |
| Reportes interactivos y filtros | 7 | P1 | 4 d |
| Márgenes/utilidad | 7 | P1 | 2 d |
| Eventos de conversión | 7 | P2 | 3 d |
| Carritos abandonados | 7 | P2 | 2 d |
| Reportes programados | 7 | P3 | 2 d |
| Enlazar PDFs en menú | 7 | P1 | 0.5 d |

### 7.9 Usuarios y permisos

| Tarea | Fase | Prioridad | Est. |
|---|---|---|---|
| Modelo de roles y permisos | 0 | P0 | 3 d |
| CRUD de usuarios | 0 | P0 | 2 d |
| Middleware server-side | 0 | P0 | 2 d |
| Auditoría | 0 | P0 | 2 d |
| CSRF | 0 | P0 | 1 d |
| Reset de contraseña staff | 0 | P1 | 1 d |
| 2FA administradores | 0 | P2 | 2 d |
| Política de contraseñas | 0 | P2 | 1 d |

---

## 8. Modelo de datos propuesto (resumen)

> Todas las tablas nuevas incluyen `bss_id` y `created_at`; las migraciones van en `sql/migracion_*.sql`.

### Seguridad y auditoría
- `roles (id, bss_id, nombre, descripcion, activo)`
- `rol_permisos (rol_id, modulo, accion, permitido)`
- `usuario_rol (usuario_id, rol_id, sucursal_id)`
- `auditoria (id, bss_id, usuario_id, accion, entidad, entidad_id, antes_json, despues_json, ip, created_at)`

### Catálogo
- `producto_variaciones`: agregar `precio_ajuste`, `stock_minimo`, `activo`; índice único `(bss_id, codigo_barras)`.
- `variacion_stock (variacion_id, sucursal_id, stock)`.
- `categorias_producto`: agregar `padre_id`, `orden`, `activo`.

### Inventario
- `stock_movimientos (id, bss_id, sucursal_id, producto_id, variacion_id, tipo, cantidad, stock_anterior, stock_nuevo, referencia_tipo, referencia_id, usuario_id, notas, created_at)`
- `stock_alertas (producto_id, sucursal_id, nivel, enviada_at, resuelta_at)`
- `transferencias_stock` + `transferencia_items`
- `stock.stock_minimo`

### Pedidos y CRM
- `orden.estado_logistico` o `orden_estados (orden_id, estado, origen, created_at)`
- `devoluciones (id, orden_tipo, orden_id, motivo, estado, monto, created_at)`
- `devolucion_items (devolucion_id, producto_id, cantidad, monto)`
- `abonos (id, cliente_id, orden_id, monto, metodo, created_at)`
- `clientes`: agregar `tienda_usuario_id`, `email`, `notas`, `acepta_marketing`, `created_at`; índice único `(bss_id, cedula)`.
- `cliente_etiquetas` / `cliente_etiqueta_rel`

### Pagos y facturación
- `pagos (id, bss_id, orden_tipo, orden_id, metodo, moneda, monto, tasa, referencia, comprobante_url, estado, verificado_por, verificado_at, created_at)`
- `negocio`: agregar `rif`, `razon_social`, `direccion_fiscal`, `telefono_fiscal`, `contribuyente_iva`.
- `facturas (id, bss_id, orden_tipo, orden_id, serie, numero, cliente_id, rif, razon_social, direccion_fiscal, subtotal, iva, total, moneda, tasa, estado, emitida_at, anulada_at)`
- `factura_lineas`, `notas_credito`

### Envíos
- `zonas_entrega (id, bss_id, nombre, tipo, geometria_json, costo, minimo_gratis, tiempo_estimado, activo)`
- `envios (id, bss_id, orden_id, zona_id, transportista_id, tipo, costo, estado, guia, tracking_url, recogido_at, entregado_at, evidencia_url)`
- `negocio`: configuración de retiro (dirección, horarios, instrucciones).

### Promociones
- `cupones (id, bss_id, codigo, tipo, valor, minimo_compra, max_usos, usos, por_cliente, fecha_inicio, fecha_fin, alcance, activo)`
- `cupon_productos (cupon_id, producto_id, categoria_id)`
- `cupon_usos (cupon_id, cliente_id, orden_id, monto, created_at)` con índice único `(cupon_id, orden_id)`.
- `promociones` + `promocion_items` + `promocion_reglas`.

### Analítica
- `analytics_eventos (id, bss_id, session_id, cliente_id, tipo, producto_id, orden_id, meta_json, created_at)`
- Vista/materialized `ventas_diarias` por fecha, canal, sucursal, categoria.

---

## 9. Seguridad y calidad

- **CSRF**: token por sesión en todos los POST del panel; validar también en `configurar/` y `db/*_api.php`.
- **Permisos**: no confiar en `$_SESSION['nivel']` aislado; validar rol/permiso y sucursal en cada endpoint.
- **SQL**: mantener `prepare`/`bind_param`; corregir interpolaciones heredadas (`modificar_stock.php` arma `AND id='$id_sucursal'`).
- **XSS**: escapar salida con `htmlspecialchars` en listados y fichas.
- **Archivos**: validar MIME/tamaño en fotos y comprobantes; almacenar fuera del webroot o con nombres aleatorios.
- **Secretos**: `.env` no debe versionarse; rotar `API_JWT_SECRET` y `POS_API_KEY` si se expusieron.
- **Rate limit**: login del panel, login de transportistas y endpoints de cupones/pagos.
- **Respaldos**: backup previo a cada migración; script de rollback.
- **Pruebas**: checklist manual por fase + pruebas de concurrencia con dos sesiones.

---

## 10. Riesgos y mitigaciones

| Riesgo | Impacto | Mitigación |
|---|---|---|
| Romper el POS al tocar stock/ventas | Alto | Capa de servicios, transacciones, pruebas de regresión, feature flags |
| Duplicidad de clientes y órdenes | Alto | Unificación temprana en Fase 3; migración con reporte de conflictos |
| Correlativo fiscal con huecos | Alto | `FOR UPDATE` + tabla de secuencias + pruebas concurrentes |
| Pasarela de pago con webhooks duplicados | Alto | Idempotencia por `event_id` y unique en `pagos.referencia` |
| Permisos solo en menú | Alto | Middleware server-side desde Fase 0 |
| Reportes que no cuadran | Medio | Vistas SQL únicas, pruebas de cuadre con datos reales |
| Sobrecarga de cambios en un solo despliegue | Medio | Entregas por fase, migraciones aditivas, rollback |
| Falta de adopción del personal | Medio | Capacitación por rol y manuales cortos por módulo |

---

## 11. Métricas de éxito

- **Seguridad**: 0 endpoints críticos sin validación de permiso; 100% de POST con CSRF.
- **Inventario**: 100% de movimientos registrados; 0 ventas con stock negativo; tiempo de detección de stock bajo < 5 min.
- **Pedidos**: 100% de pedidos con timeline; devoluciones trazables al 100%.
- **CRM**: 0 clientes duplicados por cédula/email; ficha 360 disponible para el 100% de clientes con compras.
- **Pagos**: 100% de órdenes con pago conciliado o saldo explícito; 0 facturas duplicadas.
- **Envíos**: 100% de pedidos delivery con zona y tarifa registradas; tracking público operativo.
- **Promociones**: 100% de cupones validados en servidor; 0 canjes duplicados.
- **Analítica**: dashboard cuadra al 100% con la suma de ventas; conversión calculada con eventos.
- **Usuarios**: 100% de acciones sensibles auditadas; roles base operativos.

---

## 12. Orden sugerido y quick wins

### Quick wins (primera semana, sin gran refactor)
1. Enlazar los PDFs existentes (`reporteDia`, `reporteSemana`, `reporteMes`, `reporteAno`, `stock`, `productos`) en el menú.
2. Pantalla “Stock crítico” reutilizando `sucursales.stockCritico`.
3. Listado read-only de clientes con historial de compras.
4. CRUD de categorías (editar/eliminar/activar).
5. Bandeja simple de comprobantes pendientes (estado en `tienda_ordenes`).
6. Cupón MVP: porcentaje/monto fijo, vigencia y mínimo.

### Secuencia recomendada
1. **Fase 0** — roles, permisos, auditoría y CSRF (bloqueante).
2. **Fase 1** — catálogo completo (variantes, SKU, categorías).
3. **Fase 2** — kardex y alertas de stock.
4. **Fase 3** — pedidos unificados + CRM.
5. **Fase 4** — pagos, verificación y facturación.
6. **Fase 5** — zonas/tarifas y tracking.
7. **Fase 6** — cupones y campañas.
8. **Fase 7** — dashboard y analítica.
9. **Fase 8** — hardening y salida.

> Las fases 1/2 y 5/6 pueden ejecutarse en paralelo con dos desarrolladores. La Fase 0 no debe paralelizarse con cambios de permisos en otros módulos.

---

## Anexo A — Inventario de archivos clave

| Función | Archivo |
|---|---|
| Login panel | `login.php`, `login/guardar.php`, `configurar/session.php` |
| Menú/permisos | `publico/production/includes/menu.php`, `requires.php`, tabla `menu`, `users_permisos` |
| POS | `publico/production/ventas.php`, `configurar/accion_carta.php`, `Pagos_Venta.php` |
| Ventas/listas | `publico/production/listaVentas*.php`, `detallesVenta.php`, `configurar/listaVentas_back.php` |
| Catálogo | `publico/production/productos.php`, `nuevoProducto.php`, `configurar/agregarProducto.php` |
| Tienda productos | `publico/production/tienda_productos.php`, `db/tienda_productos_api.php` |
| Categorías | `configurar/guardar_categoria.php`, tabla `categorias_producto` |
| Stock | `publico/production/modificar_stock.php`, `configurar/modificar_stock.php`, tabla `stock` |
| Pedidos web | `publico/production/tienda_pedidos.php`, `db/tienda_pedidos_api.php` |
| Clientes tienda | `iseller_store/perfil.php`, `api/v1/auth/*`, `api/v1/addresses.php` |
| Pagos tienda | `iseller_store/checkout.php`, `api/v1/orders.php` |
| Config tienda/pagos | `publico/production/tienda_configuracion.php` |
| Envíos | `tienda_configuracion.php`, `tienda_planes_entrega.php`, `tienda_seguimiento.php` |
| Transportistas | `api/transportista_*.php`, `publico/production/tienda_transportistas.php` |
| Reportes PDF | `publico/build/pdf/reporteDia.php`, `reporteSemana.php`, `reporteMes.php`, `reporteAno.php`, `stock.php`, `productos.php` |
| Esquema BD | `sql/jta_schema.sql`, `sql/jta_seed.sql`, `sql/migracion_*.sql` |
