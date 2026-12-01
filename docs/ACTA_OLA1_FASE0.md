# Acta de la Ola 1 — Fase 0 (roles, permisos, auditoría, CSRF)

> **Fecha:** 2026-11-23
> **Plan:** `docs/PLAN_MODULOS_ADMIN.md`
> **Ejecución:** `docs/EJECUCION_MODULOS_ADMIN.md`
> **Estado:** cerrada y verificada.

---

## 1. Entregado

| Parte | Archivos |
|---|---|
| Migraciones | `sql/migracion_000_fase0_roles_permisos_auditoria.sql`, `sql/migracion_001_unicidad_usuarios.sql` y sus rollbacks |
| Núcleo | `configurar/auth.php`, `configurar/auditoria.php`, `configurar/csrf.php`, `configurar/api_json.php` |
| Dominio | `configurar/roles_repo.php`, `configurar/usuarios_repo.php`, `configurar/politica_clave.php` |
| Pantallas | `publico/production/usuarios.php`, `roles.php`, `auditoria.php` |
| Endpoints | `publico/production/db/usuarios_api.php`, `roles_api.php`, `auditoria_api.php` |
| Integración | `login/guardar.php`, `publico/production/includes/menu.php`, `includes/requires.php` |
| Guardas legacy | 15 endpoints de `configurar/` (stock, catálogo, ventas y configuración) con `auth_exigir_endpoint()` |
| Pruebas | `tests/bootstrap.php`, `tests/run.php` y 9 archivos de prueba |

## 2. Datos aplicados en `jta`

- 4 roles: Administrador (`es_admin = 1`), Ventas, Almacén, Contabilidad.
- 32 permisos por defecto repartidos entre Ventas, Almacén y Contabilidad.
- 26 ítems de menú: los 16 previos mapeados a módulo y 10 nuevos (Seguridad + Reportes PDF).
- Índice único `(bss_id, usuario)`.
- Respaldo previo en `%TEMP%\opencode\jta_pre_fase0.sql`.

## 3. Verificación ejecutada

- `php -l` sin errores en los 33 archivos tocados.
- `php tests/run.php`: **103 casos, 103 ok**.
- Migraciones 000 y 001 aplicadas a `jta`; rollback probado sobre `jta_test`.
- Extremo a extremo con un usuario real temporal (rol Ventas, eliminado después):

| Prueba | Resultado |
|---|---|
| `usuarios.php` | denegado |
| `listaVentas.php` | permitido |
| `configurar/producto_visible.php` (`catalogo.editar`) | denegado |
| `configurar/consultar_precio.php` (`catalogo.ver`) | permitido |
| Menú del rol Ventas | ve ventas, productos y reportes; no ve Usuarios, Roles ni Configuración |
| Administrador | acceso total |

- Endpoints `listar` de los tres módulos responden JSON válido con sesión de administrador.

## 4. Correcciones hechas durante la supervisión

1. **Convención de `status` invertida**: el repositorio creaba usuarios con `status = 1` (inactivo) y contaba administradores activos al revés. Corregido a `0 = activo`, con pruebas ajustadas.
2. **Escalada de privilegios**: un usuario con `usuarios.editar` podía ascenderse a nivel 1 o resetear la clave de un administrador. Añadida `_usuarios_exigir_jerarquia()` y el parámetro `$actorId` en el reset.
3. **Rol del sistema**: el rol con `es_admin = 1` ya no se puede desactivar ni eliminar.
4. **Unicidad de usuario**: la validación en PHP no bastaba ante concurrencia; se añadió el índice único por negocio.
5. **Fallo cerrado en páginas**: un usuario con rol que intenta una página no mapeada es denegado, no admitido por defecto.

## 5. Diferido conscientemente

| Tema | Motivo |
|---|---|
| 2FA TOTP | P2; requiere implementar TOTP sin dependencias. |
| Cambio forzado de clave | Se guarda `debe_cambiar_clave`, pero no se bloquea el acceso; falta una pantalla dedicada. |
| CSRF en todo el legado | Solo módulos nuevos y endpoints tocados; barrido completo en Fase 8. |
| Alcance por sucursal en consultas antiguas | Los repos nuevos filtran por `bss_id`; el retrofit va en Fase 8. |
| Sesiones abiertas antes del despliegue | No tienen `rol_id` en sesión y siguen en modo legacy hasta volver a iniciar sesión. |

## 6. Cómo revertir

```sql
SOURCE sql/rollback_001_unicidad_usuarios.sql;
SOURCE sql/rollback_000_fase0_roles_permisos_auditoria.sql;
```

El rollback elimina roles, permisos y auditoría. Hacer respaldo antes.

## 7. Siguiente ola

Ver `docs/EJECUCION_MODULOS_ADMIN.md` §3. La Ola 2 agrupa los quick wins sin dependencias (stock crítico, listado de clientes, CRUD de categorías) con la Fase 1 (catálogo) y la Fase 2 (kardex).
