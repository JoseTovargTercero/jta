-- ============================================================================
-- JTA · Comprobación previa al despliegue de las Olas 1 y 2
-- Solo lectura. Ejecutar ANTES de aplicar_olas_1_2.sql.
--
-- Si alguna consulta devuelve filas, corrígelas antes de aplicar el script;
-- de lo contrario los índices únicos fallarán (y el script se detendrá en ese
-- punto, sin perder lo ya aplicado; tras corregir se puede volver a ejecutar).
-- ============================================================================

SET NAMES utf8mb4;

SELECT 'USUARIOS DUPLICADOS POR NEGOCIO (debe estar vacío)' AS revision;
SELECT `bss_id`, LOWER(`usuario`) AS usuario, COUNT(*) AS repeticiones
FROM `usuarios`
WHERE `usuario` IS NOT NULL AND `usuario` <> ''
GROUP BY `bss_id`, LOWER(`usuario`)
HAVING COUNT(*) > 1;

SELECT 'CATEGORÍAS CON SLUG DUPLICADO (debe estar vacío)' AS revision;
SELECT `bss_id`, `slug`, COUNT(*) AS repeticiones
FROM `categorias_producto`
WHERE `slug` IS NOT NULL AND `slug` <> ''
GROUP BY `bss_id`, `slug`
HAVING COUNT(*) > 1;

SELECT 'VARIANTES CON CÓDIGO DE BARRAS DUPLICADO (debe estar vacío)' AS revision;
SELECT `bss_id`, `codigo_barras`, COUNT(*) AS repeticiones
FROM `producto_variaciones`
WHERE `codigo_barras` IS NOT NULL AND `codigo_barras` <> ''
GROUP BY `bss_id`, `codigo_barras`
HAVING COUNT(*) > 1;

SELECT 'VARIANTES CON CÓDIGO VACÍO (se normalizará a NULL)' AS revision;
SELECT COUNT(*) AS total
FROM `producto_variaciones`
WHERE `codigo_barras` = '';

SELECT 'PRODUCTOS CON CÓDIGO VACÍO' AS revision;
SELECT COUNT(*) AS total
FROM `productos`
WHERE `codigo_barras` = '';

SELECT 'RESUMEN PARA EL DESPLIEGUE' AS revision;
SELECT
  (SELECT COUNT(*) FROM `negocio`) AS negocios,
  (SELECT COUNT(*) FROM `usuarios`) AS usuarios,
  (SELECT COUNT(*) FROM `productos`) AS productos,
  (SELECT COUNT(*) FROM `categorias_producto`) AS categorias,
  (SELECT COUNT(*) FROM `producto_variaciones`) AS variantes,
  (SELECT COUNT(*) FROM `stock`) AS filas_stock;
