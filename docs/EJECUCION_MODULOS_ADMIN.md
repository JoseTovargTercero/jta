# Ejecución de los módulos del administrador — plan de reparto por subagentes

> **Fecha:** 2026-11-23
> **Base:** `docs/PLAN_MODULOS_ADMIN.md`
> **Modo:** ejecución por olas, un subagente por parte, con contrato previo y supervisión central.
> **Regla:** ninguna parte introduce dependencias de terceros. Lo que las requiera se difiere y se marca.

---

## 1. Verificación del plan contra el código real

Antes de repartir se comprobó cada afirmación estructural del plan.

| Afirmación del plan | Verificación | Resultado |
|---|---|---|
| Base `jta` existe y está operativa | `SHOW TABLES` | ✅ 43 tablas, MariaDB 10.11.16 |
| No existen roles ni auditoría | `SHOW TABLES` | ✅ confirmado |
| `usuarios` solo tiene `nivel` 1/2 | `DESCRIBE usuarios` | ✅ `nivel varchar(40)`, sin `rol_id` |
| `users_permisos` existe y está vacía | `COUNT(*)` | ✅ 0 filas |
| `menu` tiene `admin` sin usar | `SELECT` | ✅ 16 ítems, `admin = 0` en todos |
| Reportes PDF no están en el menú | `SELECT dir FROM menu` | ✅ confirmado |
| Login guarda permisos legacy en sesión | `login/guardar.php:95-119` | ✅ confirmado |
| Guardas de página solo por archivo | `includes/requires.php:27-52` | ✅ confirmado |
| No hay backend de permisos por acción | grep | ✅ confirmado |
| TCPDF no disponible | `publico/build/pdf/TCPDF-main/` | ❌ **falso, ya está vendorizado** |
| No hay framework de pruebas | `tests/`, `composer.json` | ✅ confirmado |
| Git disponible para supervisar diffs | `git` en PATH | ❌ no instalado |

**Correcciones al plan**

1. La facturación **no** necesita instalar TCPDF: ya está en `publico/build/pdf/TCPDF-main/`.
2. La supervisión no puede apoyarse en `git diff` (no hay git CLI). Se apoya en `php -l`, la suite propia y lectura de archivos.
3. El plan propone `usuario_rol` (N roles por usuario). Se implementa **un rol por usuario** (`usuarios.rol_id`) porque `usuarios.id_sucursal` ya resuelve el alcance y evita ambigüedad de permisos. Si más adelante hace falta multi-rol, la tabla se añade sin romper nada.
4. El catálogo de permisos vive en PHP (`auth_catalogo()`), no en tabla, para tener una sola fuente de verdad versionada y testeable. La matriz de la UI se genera desde ese catálogo.
5. `nivel` se conserva y **manda**: `nivel = 1` sigue siendo superusuario. Los roles solo restringen a `nivel != 1`.

---

## 2. Decisiones tomadas

| Decisión | Motivo |
|---|---|
| Sin PHPUnit ni Composer | No hay Composer instalado y el usuario pidió no introducir dependencias. Se usa un arnés propio (`tests/run.php`). |
| Base de pruebas `jta_test` | Se recrea desde `sql/jta_schema.sql` + migraciones en cada ejecución. Aísla las pruebas de la base real `jta`. |
| Migraciones aditivas e idempotentes | `CREATE TABLE IF NOT EXISTS` / `ADD COLUMN IF NOT EXISTS` / `INSERT IGNORE`. Rollback documentado por migración. |
| Lógica en `*_repo.php`, API como cableado | Permite pruebas unitarias reales sin levantar HTTP ni sesiones. |
| Un rol por usuario | Menos superficie de error; compatible con `id_sucursal`. |
| 2FA diferido | Requiere implementar TOTP a mano; es P2 y no bloquea la Fase 0. |
| Pasarela de pago diferida | Es dependencia de terceros. En Fase 4 se implementa la interfaz y los pagos manuales. |
| Alcance por sucursal | Se aplica en los repos nuevos; el retrofit de todas las consultas existentes va en Fase 8. |
| CSRF | Se implanta en los módulos nuevos y en los endpoints que se toquen. El barrido completo del legado es una parte propia de la Fase 8. |

---

## 3. Olas de ejecución

Cada ola termina en verde: `php -l` en todos los archivos tocados + `php tests/run.php` + revisión manual.

| Ola | Contenido | Paralelizable | Estado |
|---|---|---|---|
| **1** | Fase 0: roles, permisos, auditoría, CSRF, CRUD usuarios/roles, arnés de pruebas | Parcial (ver §4) | **Cerrada 2026-11-23** (acta: `docs/ACTA_OLA1_FASE0.md`) |
| 2 | Quick wins + Fase 1 (catálogo) y Fase 2 (kardex) | Sí, por archivos | **Cerrada 2A+2B 2026-11-23** (actas: `docs/ACTA_OLA2_CATALOGO_INVENTARIO.md` y `docs/ACTA_OLA2B_KARDEX_VENTAS.md`) |
| 3 | Fase 3: pedidos unificados + CRM | Secuencial dentro de la ola | Pendiente |
| 4 | Fase 4: pagos manuales, verificación, facturación con TCPDF (pasarela diferida) | Parcial | Pendiente |
| 5 | Fase 5 (envíos) + Fase 6 (promociones) | Sí | Pendiente |
| 6 | Fase 7: dashboard y analítica | Parcial | Pendiente |
| 7 | Fase 8: endurecimiento, CSRF legado, rate limit, concurrencia | No | Pendiente |

**Dependencias duras**

```
Migración 000 ──> núcleo (auth, auditoría, CSRF) ──> repos ──> pantallas/API ──> integración (menú, guardas, login)
```

La Fase 0 no se puede paralizar con cambios de permisos en otros módulos. La Ola 2 depende de que la Ola 1 esté cerrada.

---

## 4. Ola 1 — partición de la Fase 0

### 4.1 Mapa de partes

| ID | Parte | Archivos (propiedad exclusiva) | Ejecuta | Depende de |
|---|---|---|---|---|
| F0-0 | Migración y rollback | `sql/migracion_000_fase0_roles_permisos_auditoria.sql`, `sql/rollback_000_*.sql` | Orquestador | — |
| F0-1 | Arnés de pruebas | `tests/bootstrap.php`, `tests/run.php` | Orquestador | F0-0 |
| F0-2 | Núcleo de autorización | `configurar/auth.php`, `tests/auth_test.php` | SA-A | F0-0, F0-1 |
| F0-3 | Núcleo de auditoría | `configurar/auditoria.php`, `tests/auditoria_test.php` | SA-B | F0-0, F0-1 |
| F0-4 | Núcleo CSRF | `configurar/csrf.php`, `tests/csrf_test.php` | SA-C | F0-1 |
| F0-5 | Dominio usuarios/roles | `configurar/roles_repo.php`, `configurar/usuarios_repo.php`, `configurar/politica_clave.php`, `tests/roles_repo_test.php`, `tests/usuarios_repo_test.php`, `tests/politica_clave_test.php` | SA-D | F0-0, F0-1 |
| F0-6 | Pantalla de roles | `publico/production/roles.php`, `publico/production/db/roles_api.php` | SA-E | F0-2…F0-5 |
| F0-7 | Pantalla de usuarios | `publico/production/usuarios.php`, `publico/production/db/usuarios_api.php` | SA-F | F0-2…F0-5 |
| F0-8 | Pantalla de auditoría | `publico/production/auditoria.php`, `publico/production/db/auditoria_api.php` | SA-G | F0-2…F0-5 |
| F0-9 | Integración | `login/guardar.php`, `publico/production/includes/menu.php`, `publico/production/includes/requires.php` | Orquestador | F0-2…F0-5 |

### 4.2 Reglas de propiedad

- Un subagente **solo** escribe los archivos de su fila. Si necesita tocar otro, lo reporta; no lo edita.
- Nadie toca `sql/jta_schema.sql`, `configurar/configuracion.php`, `configurar/session.php` ni `includes/header.php`.
- Nadie aplica SQL en la base `jta`. Las pruebas van contra `jta_test`.
- Si un subagente no puede cumplir el contrato, debe decirlo y devolver el archivo a estado funcional, no dejar código a medias.

### 4.3 Criterios de aceptación de la ola

1. Un usuario con rol **Ventas** recibe 403 (JSON) o redirección al intentar `usuarios.php`, `roles.php`, `auditoria.php` o los endpoints de esos módulos, aunque escriba la URL.
2. Un usuario **nivel 1** conserva acceso total.
3. Un usuario **nivel 2 sin rol** sigue funcionando igual que hoy (compatibilidad legacy).
4. Crear, editar, desactivar usuario y resetear clave quedan registrados en `auditoria`.
5. Cambiar la matriz de un rol surte efecto en la siguiente petición del usuario afectado.
6. Los POST de los módulos nuevos rechazan peticiones sin token CSRF.
7. `php tests/run.php` termina en verde y `php -l` no reporta errores en ningún archivo tocado.
8. La base `jta` acepta la migración sin perder datos y el rollback deja el esquema como estaba.

---

## 5. Contrato técnico

### 5.1 Esquema (migración 000)

```sql
roles(id, bss_id, nombre, descripcion, es_admin, activo, creado)
    UNIQUE (bss_id, nombre)

rol_permisos(id, rol_id, modulo, accion, permitido)
    UNIQUE (rol_id, modulo, accion)
    FK rol_id -> roles.id ON DELETE CASCADE

auditoria(id, bss_id, usuario_id, accion, entidad, entidad_id,
          antes_json, despues_json, ip, user_agent, created_at)

usuarios  += rol_id INT NULL, debe_cambiar_clave TINYINT(1) DEFAULT 0, ultimo_acceso DATETIME NULL
menu      += modulo VARCHAR(60) NULL
```

`es_admin = 1` marca el rol que concede todo (rol Administrador). Es un flag, no un nombre mágico.

### 5.2 Catálogo de permisos (`auth_catalogo()`)

| Módulo | Acciones |
|---|---|
| `usuarios` | ver, crear, editar, eliminar, reset |
| `roles` | ver, editar |
| `auditoria` | ver |
| `ventas` | ver, crear, editar, eliminar, exportar |
| `catalogo` | ver, crear, editar, eliminar |
| `stock` | ver, editar, transferir |
| `pedidos` | ver, editar, aprobar |
| `clientes` | ver, crear, editar, eliminar, exportar |
| `pagos` | ver, crear, verificar, reembolsar |
| `facturacion` | ver, emitir, anular |
| `envios` | ver, editar, liquidar |
| `promociones` | ver, crear, editar, eliminar |
| `reportes` | ver, exportar |
| `configuracion` | ver, editar |

Clave de permiso: `"modulo.accion"`.

### 5.3 Firmas PHP

`configurar/auth.php`

```php
function auth_catalogo(): array;                                  // modulo => [accion => etiqueta]
function auth_catalogo_plano(): array;                            // ['modulo.accion', ...]
function auth_usuario_actual(): ?array;                           // datos de $_SESSION
function auth_es_admin(?array $usuario = null): bool;             // nivel == 1
function auth_rol(mysqli $db, int $usuarioId): ?array;            // fila de roles o null
function auth_permisos(mysqli $db, int $bssId, int $usuarioId): array;  // ['modulo.accion' => true]
function auth_puede(mysqli $db, int $bssId, int $usuarioId, string $modulo, string $accion): bool;
function auth_exigir(mysqli $db, int $bssId, int $usuarioId, string $modulo, string $accion, bool $json = true): void;
function auth_sucursal_permitida(array $usuario, int $sucursalId): bool;
function auth_menu_permitido(mysqli $db, int $bssId, int $usuarioId, array $itemMenu): bool;
function auth_limpiar_cache(): void;
```

Reglas: `nivel = 1` → todo. Rol con `es_admin = 1` → todo. Rol normal → solo lo concedido. Sin rol → solo `ver` sobre las páginas legacy de `users_permisos`.

`configurar/auditoria.php`

```php
function auditar(mysqli $db, string $entidad, ?int $entidadId, string $accion,
                 ?array $antes = null, ?array $despues = null, array $extra = []): bool;
function auditoria_redactar(array $datos): array;                 // quita contrasena, token, clave, secret
function auditoria_diff(array $antes, array $despues): array;     // campo => ['antes'=>x,'despues'=>y]
function auditoria_listar(mysqli $db, int $bssId, array $filtros = [], int $limite = 100, int $offset = 0): array;
function auditoria_contar(mysqli $db, int $bssId, array $filtros = []): int;
```

`configurar/csrf.php`

```php
function csrf_token(): string;                    // 64 hex, guardado en $_SESSION
function csrf_campo(): string;                    // <input type="hidden" name="csrf_token" ...>
function csrf_token_de_request(): ?string;        // $_POST o cabecera X-CSRF-Token
function csrf_validar(?string $token): bool;      // hash_equals
function csrf_rotar(): void;
function csrf_exigir(bool $json = true): void;    // 419 y exit si falla
```

`configurar/roles_repo.php`

```php
function roles_listar(mysqli $db, int $bssId, bool $soloActivos = false): array;
function roles_obtener(mysqli $db, int $bssId, int $rolId): ?array;
function roles_crear(mysqli $db, int $bssId, string $nombre, string $descripcion = ''): int;
function roles_actualizar(mysqli $db, int $bssId, int $rolId, string $nombre,
                          string $descripcion = '', bool $activo = true): bool;
function roles_eliminar(mysqli $db, int $bssId, int $rolId): bool;      // falla si tiene usuarios
function roles_guardar_permisos(mysqli $db, int $bssId, int $rolId, array $permisos): bool;
function roles_usuarios_asignados(mysqli $db, int $bssId, int $rolId): int;
```

`configurar/usuarios_repo.php`

```php
function usuarios_listar(mysqli $db, int $bssId, array $filtros = []): array;   // q, rol_id, status
function usuarios_obtener(mysqli $db, int $bssId, int $usuarioId): ?array;
function usuarios_validar(mysqli $db, int $bssId, array $datos, ?int $excluirId = null): array;
function usuarios_crear(mysqli $db, int $bssId, array $datos): int;
function usuarios_actualizar(mysqli $db, int $bssId, int $usuarioId, array $datos, ?int $actorId = null): bool;
function usuarios_cambiar_clave(mysqli $db, int $bssId, int $usuarioId, string $nueva): bool;
function usuarios_resetear_clave(mysqli $db, int $bssId, int $usuarioId, string $nueva, ?int $actorId = null): bool;
function usuarios_alternar_estado(mysqli $db, int $bssId, int $usuarioId, ?int $actorId = null): bool;
```

Reglas de `usuarios_repo`: no se puede desactivar ni degradar a sí mismo; no se puede dejar el negocio sin ningún `nivel = 1` activo; `usuario` es único por negocio; las contraseñas se validan con `clave_validar()` antes de hashear.
```

`configurar/politica_clave.php`

```php
function clave_validar(string $clave, array $opciones = []): array;   // ['ok'=>bool,'errores'=>[]]
function clave_generar_temporal(int $longitud = 12): string;
```

Política por defecto: mínimo 8 caracteres, al menos una letra y un dígito, sin espacios, distinta de una lista de claves obvias.

### 5.4 Contrato de las APIs

Todos los endpoints devuelven `Content-Type: application/json` y la forma:

```json
{ "ok": true, "msg": "texto", "data": {} }
```

- `action` por `POST` o `GET`.
- Sesión obligatoria (`$_SESSION['bss_id']`, `$_SESSION['id']`).
- `auth_exigir(...)` antes de cualquier efecto.
- `csrf_exigir()` en toda mutación.
- Todo filtrado por `bss_id` de la sesión.
- Toda mutación llama a `auditar(...)`.

### 5.5 Mapa de menú (`menu.modulo`)

| `dir` | `modulo` |
|---|---|
| `ventas.php`, `listaVentas*.php`, `detallesVenta.php` | `ventas` |
| `productos.php`, `nuevoProducto.php`, `tienda_productos.php` | `catalogo` |
| `modificar_stock.php` | `stock` |
| `tienda_pedidos.php`, `tienda_chat.php` | `pedidos` |
| `tienda_configuracion.php`, `tienda_publicidad.php`, `cambiar_tasas.php`, `configuracion.php` | `configuracion` |
| `tienda_planes_entrega.php`, `tienda_transportistas.php` | `envios` |
| `usuarios.php`, `roles.php`, `auditoria.php` | los suyos |

Si `modulo` es `NULL`, el ítem se rige por el comportamiento legacy (visible para quien tenga el permiso de menú).

---

## 6. Estrategia de pruebas

**Arnés propio, sin dependencias.**

- `tests/bootstrap.php`: arranca en CLI, crea/recrea `jta_test`, carga `sql/jta_schema.sql` y todas las `sql/migracion_*.sql` en orden, y expone utilidades.
- `tests/run.php`: descubre `tests/*_test.php`, ejecuta cada caso y devuelve código de salida 1 si algo falla.
- Utilidades: `test()`, `assert_true`, `assert_false`, `assert_same`, `assert_null`, `assert_count`, `assert_key`, `assert_throws`, `test_db()`, `test_reset()`, `test_session()`.

Ejecución:

```
C:\xampp\php\php.exe tests\run.php
C:\xampp\php\php.exe tests\run.php auth          # filtra casos por texto
```

Aislamiento entre subagentes: cada uno ejecuta sus pruebas con su propia base para no chocar:

```
$env:JTA_TEST_DB='jta_test_auth'; & C:\xampp\php\php.exe tests\run.php auth
```

La base se destruye y recrea en cada ejecución, así que nunca debe apuntar a `jta`.

Cobertura de la Ola 1:

| Área | Tipo | Qué se prueba |
|---|---|---|
| `auth` | integración | admin total; rol con permisos; rol sin permiso; usuario sin rol; aislamiento por `bss_id`; borrado del rol |
| `auditoria` | integración | inserción; redacción de secretos; diff; filtros y paginación |
| `csrf` | unitaria | token estable; validación; token inválido/vacío; rotación; cabecera |
| `roles_repo` | integración | crear/editar/eliminar; unicidad por negocio; no borrar rol con usuarios; matriz completa |
| `usuarios_repo` | integración | crear/editar; usuario duplicado; cambio y reset de clave; política; auto-desactivación bloqueada |
| `politica_clave` | unitaria | longitud, composición, claves obvias, generador temporal |

No se prueban las pantallas con HTTP en esta ola: se validan con `php -l` y revisión manual, y su lógica ya está cubierta en los repos.

---

## 7. Protocolo de supervisión

1. Cada subagente recibe el contrato, su lista exclusiva de archivos y la orden de leer los patrones existentes antes de escribir.
2. Al terminar debe reportar: archivos, funciones, pruebas añadidas, comandos ejecutados y dudas.
3. El orquestador, por cada entrega:
   - `php -l` de cada archivo.
   - `php tests\run.php`.
   - Lectura del código: SQL preparado, filtro por `bss_id`, salida escapada, permisos y CSRF.
   - Corrección puntual o devolución al subagente con el motivo.
4. Nada se da por bueno si la suite no está en verde.
5. Al cerrar la ola: migración aplicada a `jta`, prueba de humo con el usuario real, y acta en este documento.

---

## 8. Riesgos de la Ola 1 y mitigación

| Riesgo | Mitigación |
|---|---|
| Romper el acceso del único administrador | `nivel = 1` sigue siendo superusuario; no se modifica su fila |
| Usuarios nivel 2 sin rol pierden acceso | Fallback legacy cuando `rol_id` es nulo |
| Migración fallida en `jta` | Todo aditivo + `rollback_000_*.sql` probado en `jta_test` |
| Permisos solo en la UI | `auth_exigir` en cada endpoint; prueba con rol Ventas |
| Divergencia catálogo PHP / semilla SQL | Prueba que compara `auth_catalogo_plano()` con las filas del rol Administrador |
| Dejar `jta_test` con datos sucios | Recreación del esquema en cada ejecución |
| Subagentes pisándose archivos | Propiedad exclusiva por fila y prohibición de tocar archivos compartidos |
