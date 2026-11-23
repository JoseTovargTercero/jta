# JTA

Proyecto de tienda online + POS + control de stock para JTA.

Incluye:

- Tienda online (`iseller_store/` y router en `index.php`).
- Panel y POS (`publico/production/` y `configurar/`).
- Implementación de base de datos (`sql/`): esquema, semilla y migraciones.
- Documentación funcional en `docs/`.

## Requisitos

- PHP 8.x con `mysqli`, `mbstring`, `openssl` y `curl`.
- MySQL 5.7+ / MariaDB 10.4+.
- Apache con `mod_rewrite` (XAMPP funciona).
- Extensiones de PHP usadas por el proyecto (ver `composer`/vendor del servidor).

## Instalación local

1. Copiar el proyecto en el document root, por ejemplo:

   ```
   C:\xampp\htdocs\jta
   ```

2. Crear el archivo `.env` a partir de `.env.example`:

   ```
   DB_USER=root
   DB_PASS=
   DB_NAME=jta
   DB_NAME_STORE=jta
   PUSH_HABILITADO=0
   API_JWT_SECRET=...
   POS_API_KEY=...
   ```

3. Crear la base de datos y cargar la implementación:

   ```bash
   mysql -u root -e "CREATE DATABASE jta CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   mysql -u root --default-character-set=utf8mb4 jta < sql/jta_schema.sql
   mysql -u root --default-character-set=utf8mb4 jta < sql/jta_seed.sql
   ```

   Advertencia: `jta_schema.sql` elimina y vuelve a crear las tablas. No ejecutarlo
   sobre una base con datos que se quieran conservar.

4. Dar permisos de escritura a `uploads/`, `logs/` y `temp/` si el servidor no los
   tiene.

5. Abrir el panel:

   ```
   http://localhost/jta/publico/production/
   ```

   Usuario inicial de la semilla: `admin` / `admin123`.
   Cambiar la contraseña al primer ingreso.

## Base de datos

```
sql/
  jta_schema.sql                    Estructura completa
  jta_seed.sql                      Negocio, sucursal, admin, menú, tasas y configuración
  migracion_referrals_saved_carts.sql
  migracion_variaciones_prendas.sql
  migracion_variaciones_fotos.sql
```

Las migraciones son para bases `jta` ya existentes. En una instalación nueva basta
con `jta_schema.sql` + `jta_seed.sql`, porque el esquema ya incluye esos cambios.

## Producción

- No versionar `.env`, `uploads/`, `logs/` ni `temp/`.
- Configurar HTTPS y credenciales de base de datos distintas a las locales.
- Programar respaldos de la base `jta` y de `uploads/`.
