# Despliegue en hosting — Olas 1 y 2

Paquete SQL para aplicar en la base del hosting los cambios de:

- **Ola 1:** roles, permisos por acción, auditoría y base de CSRF.
- **Ola 2:** catálogo completo (categorías, variantes, códigos únicos) e inventario (kardex, alertas, transferencias, stock crítico).
- **Ola 2B:** registro de kardex en ventas, devoluciones y anulaciones (no requiere SQL adicional).

## Archivos

| Archivo | Uso |
|---|---|
| `precheck_olas_1_2.sql` | Comprobar duplicados antes de aplicar. Solo lectura. |
| `aplicar_olas_1_2.sql` | Aplicar los cambios. Idempotente y portable. |
| `verificar_olas_1_2.sql` | Comprobar que todo quedó creado. Solo lectura. |
| `rollback_olas_1_2.sql` | Revertir todo. Elimina kardex, alertas, transferencias, roles y auditoría. |
| `opcional_saldo_inicial_kardex.sql` | Opcional: registra el stock actual como saldo inicial para que el cuadre arranque en cero. |
| `aplicar_menu_inicio.sql` | Incremental: añade `menu.visible` y oculta el POS «Vender». Útil si ya aplicaste una versión anterior de `aplicar_olas_1_2.sql`. |
| `rollback_menu_inicio.sql` | Revierte solo el ajuste de menú. |

## Requisitos

- MySQL 5.7+ o MariaDB 10.4+.
- Usuario con permisos `ALTER`, `CREATE`, `INDEX`, `REFERENCES`, `INSERT`, `UPDATE`.
- Copia de seguridad completa antes de empezar.

## Orden de despliegue recomendado

1. **Respaldo completo** de la base.
2. **Ventana de mantenimiento** (recomendado): el SQL crea entradas de menú que apuntan a páginas nuevas; si el código aún no está subido, esos enlaces darán 404.
3. Ejecutar `precheck_olas_1_2.sql` y corregir cualquier duplicado que aparezca. Los índices únicos no se pueden crear si hay usuarios, slugs o códigos de barras repetidos.
4. Ejecutar `aplicar_olas_1_2.sql` en la base del hosting. Si ya lo aplicaste antes de esta versión, ejecuta solo `aplicar_menu_inicio.sql`.
5. Ejecutar `verificar_olas_1_2.sql` y revisar la salida.
6. **Subir el código PHP** de las Olas 1 y 2 (ver lista abajo).
7. Volver a iniciar sesión en el panel: la sesión anterior no tiene `rol_id` y seguirá en modo legacy hasta el próximo login. La portada nueva es `publico/production/inicio.php` y ya no se aterriza en el POS.
8. Prueba de humo: abrir `Usuarios`, `Roles`, `Auditoría`, `Categorías`, `Stock crítico`, `Kardex`, `Transferencias` y `Clientes`.

## Ejecución

### Por consola

```bash
mysql -u USUARIO -p NOMBRE_BASE < aplicar_olas_1_2.sql
mysql -u USUARIO -p NOMBRE_BASE < verificar_olas_1_2.sql
```

### Por phpMyAdmin

1. Seleccionar la base.
2. pestaña **Importar**.
3. Elegir `aplicar_olas_1_2.sql`, formato SQL, y ejecutar.
4. Repetir con `verificar_olas_1_2.sql`.

## Qué hace exactamente

- Crea `roles`, `rol_permisos`, `auditoria`, `variacion_stock`, `stock_movimientos`, `stock_alertas`, `transferencias_stock` y `transferencia_items`.
- Añade columnas nuevas **sin borrar datos**: `usuarios.rol_id`, `debe_cambiar_clave`, `ultimo_acceso`; `menu.modulo`; `categorias_producto.padre_id/orden/activo`; `producto_variaciones.precio_ajuste/stock_minimo`; `stock.stock_minimo`; `variacion_id` en las líneas de venta.
- Crea índices únicos para evitar duplicados: usuario por negocio, slug de categoría, código de barras de variante.
- Siembra 4 roles base por negocio (Administrador, Ventas, Almacén, Contabilidad) y sus permisos.
- Añade al menú Seguridad, Reportes y las pantallas nuevas.
- No toca productos, ventas, clientes ni stock existentes.

## Compatibilidad e idempotencia

- No usa `ADD COLUMN IF NOT EXISTS` ni `CREATE INDEX IF NOT EXISTS` (solo existen en MariaDB). Cada columna e índice se comprueba antes en `information_schema` con SQL dinámico, así funciona igual en MySQL y MariaDB.
- Se puede ejecutar varias veces: las tablas usan `IF NOT EXISTS`, los roles `INSERT IGNORE`, las columnas e índices se validan antes y el menú usa `WHERE NOT EXISTS`.
- Las tablas nuevas se crean en `utf8mb4`/InnoDB.

## Sobre el kardex y el cuadre

El kardex empieza vacío, así que la pantalla de **cuadre** mostrará la diferencia entre el stock actual y los movimientos registrados (todo el stock figura como "sin historial"). Es lo esperado.

Dos opciones:

- **Dejarlo así** y regularizar desde la pantalla de ajuste manual cuando haga falta.
- **Ejecutar `opcional_saldo_inicial_kardex.sql`** una vez: registra el stock actual como movimiento `ENTRADA` de saldo inicial para cada producto y variante, de modo que el cuadre arranque en cero. Es idempotente y no modifica el stock.

## Rollback

```bash
mysql -u USUARIO -p NOMBRE_BASE < rollback_olas_1_2.sql
```

Elimina kardex, alertas, transferencias, roles y auditoría, y quita las columnas e índices añadidos. **No** revierte ventas, productos ni stock. Hacer respaldo antes.

## Código PHP que debe subirse

Solo el SQL no basta: el hosting necesita los archivos nuevos.

**Núcleo y dominio**
- `configurar/auth.php`, `auditoria.php`, `csrf.php`, `api_json.php`
- `configurar/roles_repo.php`, `usuarios_repo.php`, `politica_clave.php`
- `configurar/stock_kardex.php`, `stock_ventas.php`
- `configurar/categorias_repo.php`, `variantes_repo.php`, `inventario_repo.php`, `transferencias_repo.php`, `clientes_repo.php`

**Pantallas y endpoints**
- `publico/production/inicio.php` (portada)
- `publico/production/usuarios.php`, `roles.php`, `auditoria.php`
- `publico/production/categorias.php`, `variantes.php`, `stock_critico.php`, `kardex.php`, `transferencias.php`, `clientes.php`
- `publico/production/db/usuarios_api.php`, `roles_api.php`, `auditoria_api.php`, `categorias_api.php`, `variantes_api.php`, `stock_critico_api.php`, `kardex_api.php`, `transferencias_api.php`, `clientes_api.php`

**Integración y archivos modificados**
- `login/guardar.php`
- `publico/production/includes/menu.php`, `requires.php`
- `publico/production/productos.php`
- `configurar/modificar_stock.php`, `agregarProducto.php`, `accion_carta.php`, `deleteVentaAjax.php`
- `iseller_store/core/combos.php`, `core/accion_carta.php`, `checkout.php`, `api/v1/orders.php`

## Seguridad del despliegue

- No dejes el directorio `sql/` accesible por web. Si no puedes moverlo fuera del webroot, bloquea `.sql` y `.env` en Apache:

```apache
<FilesMatch "\.sql$">
    Require all denied
</FilesMatch>
<FilesMatch "^\.env">
    Require all denied
</FilesMatch>
```

- Verifica que `.env` tenga las credenciales del hosting y no esté versionado.
- Tras el despliegue, revisa `logs/` y `errores_ventas` para detectar fallos de permisos o de stock.
