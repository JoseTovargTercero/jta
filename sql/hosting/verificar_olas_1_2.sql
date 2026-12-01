-- ============================================================================
-- JTA · Verificación posterior al despliegue
-- Solo lectura: no modifica nada.
-- ============================================================================

SET NAMES utf8mb4;

SELECT 'TABLAS NUEVAS' AS bloque;
SELECT `TABLE_NAME` AS tabla
FROM information_schema.TABLES
WHERE `TABLE_SCHEMA` = DATABASE()
  AND `TABLE_NAME` IN ('roles','rol_permisos','auditoria','variacion_stock','stock_movimientos','stock_alertas','transferencias_stock','transferencia_items')
ORDER BY `TABLE_NAME`;

SELECT 'COLUMNAS NUEVAS' AS bloque;
SELECT `TABLE_NAME` AS tabla, `COLUMN_NAME` AS columna, `COLUMN_TYPE` AS tipo
FROM information_schema.COLUMNS
WHERE `TABLE_SCHEMA` = DATABASE()
  AND (
    (`TABLE_NAME` = 'usuarios' AND `COLUMN_NAME` IN ('rol_id','debe_cambiar_clave','ultimo_acceso'))
    OR (`TABLE_NAME` = 'menu' AND `COLUMN_NAME` IN ('modulo','visible'))
    OR (`TABLE_NAME` = 'categorias_producto' AND `COLUMN_NAME` IN ('padre_id','orden','activo'))
    OR (`TABLE_NAME` = 'producto_variaciones' AND `COLUMN_NAME` IN ('precio_ajuste','stock_minimo'))
    OR (`TABLE_NAME` = 'stock' AND `COLUMN_NAME` = 'stock_minimo')
    OR (`TABLE_NAME` IN ('orden_articulos','tienda_orden_articulos') AND `COLUMN_NAME` = 'variacion_id')
  )
ORDER BY `TABLE_NAME`, `COLUMN_NAME`;

SELECT 'ÍNDICES ÚNICOS' AS bloque;
SELECT `TABLE_NAME` AS tabla, `INDEX_NAME` AS indice, `COLUMN_NAME` AS columna, `NON_UNIQUE`
FROM information_schema.STATISTICS
WHERE `TABLE_SCHEMA` = DATABASE()
  AND `INDEX_NAME` IN ('uq_usuarios_bss_usuario','uq_categorias_bss_slug','uq_variaciones_bss_codigo')
ORDER BY `TABLE_NAME`, `INDEX_NAME`, `SEQ_IN_INDEX`;

SELECT 'ROLES POR NEGOCIO' AS bloque;
SELECT r.`bss_id`, r.`nombre`, r.`es_admin`, r.`activo`,
       (SELECT COUNT(*) FROM `rol_permisos` rp WHERE rp.`rol_id` = r.`id`) AS permisos
FROM `roles` r
ORDER BY r.`bss_id`, r.`nombre`;

SELECT 'ÍTEMS DE MENÚ NUEVOS' AS bloque;
SELECT `id`, `categoria`, `nombre`, `dir`, `modulo`, `visible`
FROM `menu`
WHERE `dir` IN (
  'usuarios.php','roles.php','auditoria.php',
  '../build/pdf/reporteDia.php','../build/pdf/reporteSemana.php','../build/pdf/reporteMes.php',
  '../build/pdf/reporteAno.php','../build/pdf/stock.php','../build/pdf/productos.php','../build/pdf/precio.php',
  'categorias.php','stock_critico.php','kardex.php','transferencias.php','clientes.php'
)
ORDER BY `id`;

SELECT 'ESTADO DEL POS EN EL MENÚ' AS bloque;
SELECT `dir`, `nombre`, `visible`
FROM `menu`
WHERE `dir` = 'ventas.php';

SELECT 'AVISOS' AS bloque;
SELECT 'Usuarios nivel 2 sin rol' AS aviso, COUNT(*) AS total
FROM `usuarios` WHERE `nivel` = '2' AND `rol_id` IS NULL
UNION ALL
SELECT 'Roles sin permisos (no administradores)', COUNT(*)
FROM `roles` r
WHERE r.`es_admin` = 0 AND NOT EXISTS (SELECT 1 FROM `rol_permisos` rp WHERE rp.`rol_id` = r.`id`)
UNION ALL
SELECT 'Productos con variantes (stock vive en variacion_stock)', COUNT(DISTINCT p.`id`)
FROM `productos` p
WHERE EXISTS (SELECT 1 FROM `producto_variaciones` v WHERE v.`producto_id` = p.`id`);
