<?php
/**
 * Repositorio de variantes de producto (talla/color) y su stock por sucursal.
 *
 * Reglas:
 *   - Todo se filtra por bss_id: un producto o una variación de otro negocio
 *     es inexistente.
 *   - La combinación (producto_id, talla, color) es única. Se comprueba en PHP
 *     con comparación NULL-safe (`<=>`) porque el índice de la tabla no cubre
 *     los valores NULL de talla o color.
 *   - `codigo_barras` es único en el negocio entre productos y variaciones; el
 *     vacío se guarda como NULL.
 *   - `precio_ajuste` es un diferencial sobre el precio del producto: negativo
 *     descuenta y positivo recarga.
 *   - El stock vive en `variacion_stock` y todo movimiento pasa por el kardex.
 *
 * Este archivo no inicia sesión ni emite salida. Todas las funciones reciben
 * la conexión y filtran por bss_id.
 */

require_once __DIR__ . '/stock_kardex.php';

/**
 * Lista las variantes de un producto con su stock total y por sucursal.
 *
 * Cada fila incluye `stock_total` (suma de `variacion_stock`) y
 * `stock_sucursales`, una lista con todas las sucursales del negocio y su
 * stock (0 si no hay fila). Se devuelve siempre para evitar una firma extra;
 * quien no necesite el detalle puede ignorar la clave.
 *
 * @return array<int, array<string, mixed>>
 */
function variantes_listar(mysqli $db, int $bssId, int $productoId, bool $soloActivas = false): array
{
    _variantes_exigir_negocio($bssId);
    _variantes_exigir_producto($db, $bssId, $productoId);

    $sql = 'SELECT v.`id`, v.`producto_id`, v.`bss_id`, v.`talla`, v.`color`,
                   v.`codigo_barras`, v.`precio_ajuste`, v.`foto_url`, v.`activo`,
                   v.`stock_minimo`,
                   (SELECT COALESCE(SUM(vs.`stock`), 0)
                      FROM `variacion_stock` vs
                     WHERE vs.`variacion_id` = v.`id` AND vs.`bss_id` = v.`bss_id`) AS `stock_total`
            FROM `producto_variaciones` v
            WHERE v.`producto_id` = ? AND v.`bss_id` = ?';
    if ($soloActivas) {
        $sql .= ' AND v.`activo` = 1';
    }
    $sql .= ' ORDER BY v.`talla` ASC, v.`color` ASC, v.`id` ASC';

    $stmt = $db->prepare($sql);
    $stmt->bind_param('ii', $productoId, $bssId);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $sucursales = _variantes_sucursales_negocio($db, $bssId);
    $mapaStock = _variantes_mapa_stock_producto($db, $bssId, $productoId);

    $resultado = [];
    foreach ($filas as $fila) {
        $fila = _variantes_normalizar_fila($fila);
        $fila['stock_sucursales'] = _variantes_armar_stock_sucursales(
            $sucursales,
            $mapaStock[$fila['id']] ?? []
        );
        $resultado[] = $fila;
    }

    return $resultado;
}

/**
 * Devuelve una variante del negocio con su stock total y por sucursal.
 *
 * @return array<string, mixed>|null
 */
function variantes_obtener(mysqli $db, int $bssId, int $variacionId): ?array
{
    _variantes_exigir_negocio($bssId);
    if ($variacionId <= 0) {
        throw new RuntimeException('La variación es obligatoria.');
    }

    $stmt = $db->prepare(
        'SELECT v.`id`, v.`producto_id`, v.`bss_id`, v.`talla`, v.`color`,
                v.`codigo_barras`, v.`precio_ajuste`, v.`foto_url`, v.`activo`,
                v.`stock_minimo`,
                (SELECT COALESCE(SUM(vs.`stock`), 0)
                   FROM `variacion_stock` vs
                  WHERE vs.`variacion_id` = v.`id` AND vs.`bss_id` = v.`bss_id`) AS `stock_total`
         FROM `producto_variaciones` v
         WHERE v.`id` = ? AND v.`bss_id` = ?
         LIMIT 1'
    );
    $stmt->bind_param('ii', $variacionId, $bssId);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($fila === null) {
        return null;
    }

    $fila = _variantes_normalizar_fila($fila);
    $fila['stock_sucursales'] = variantes_stock_sucursales($db, $bssId, $variacionId);

    return $fila;
}

/**
 * Crea una variante y devuelve su id.
 *
 * `$datos` admite: talla, color, codigo_barras, precio_ajuste, stock_minimo,
 * activo y foto_url. Debe indicarse al menos talla o color.
 *
 * @param array<string, mixed> $datos
 */
function variantes_crear(mysqli $db, int $bssId, int $productoId, array $datos): int
{
    _variantes_exigir_negocio($bssId);
    _variantes_exigir_producto($db, $bssId, $productoId);

    $talla = _variantes_texto($datos['talla'] ?? null, 50);
    $color = _variantes_texto($datos['color'] ?? null, 50);
    if ($talla === null && $color === null) {
        throw new RuntimeException('Debe indicar al menos una talla o un color.');
    }

    $codigo = _variantes_texto($datos['codigo_barras'] ?? null, 255);
    $precio = _variantes_precio($datos['precio_ajuste'] ?? null);
    $stockMinimo = _variantes_stock_minimo($datos['stock_minimo'] ?? null);
    $activo = _variantes_activo($datos['activo'] ?? 1);
    $foto = _variantes_texto($datos['foto_url'] ?? null, 255);

    _variantes_exigir_combinacion_libre($db, $bssId, $productoId, $talla, $color, null);
    if ($codigo !== null && !variantes_codigo_libre($db, $bssId, $codigo, null)) {
        throw new RuntimeException('El código de barras ya está en uso en este negocio.');
    }

    $precioTxt = number_format($precio, 4, '.', '');
    $minimoTxt = $stockMinimo === null ? null : number_format($stockMinimo, 4, '.', '');

    try {
        $stmt = $db->prepare(
            'INSERT INTO `producto_variaciones`
                (`producto_id`, `bss_id`, `talla`, `color`, `codigo_barras`,
                 `precio_ajuste`, `foto_url`, `activo`, `stock_minimo`)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->bind_param(
            'iisssssis',
            $productoId,
            $bssId,
            $talla,
            $color,
            $codigo,
            $precioTxt,
            $foto,
            $activo,
            $minimoTxt
        );
        $stmt->execute();
        $id = (int) $db->insert_id;
        $stmt->close();
    } catch (mysqli_sql_exception $e) {
        if ((int) $e->getCode() === 1062) {
            throw new RuntimeException('Ya existe una variación con esa talla, color o código de barras en este negocio.');
        }
        throw new RuntimeException('No se pudo crear la variación.');
    }

    if ($id <= 0) {
        throw new RuntimeException('No se pudo crear la variación.');
    }

    return $id;
}

/**
 * Actualiza una variante. Los campos ausentes conservan su valor actual.
 *
 * `$datos` admite: talla, color, codigo_barras, precio_ajuste, stock_minimo,
 * activo y foto_url. La combinación resultante no puede quedar vacía ni
 * duplicar la de otra variante del producto.
 *
 * @param array<string, mixed> $datos
 */
function variantes_actualizar(mysqli $db, int $bssId, int $variacionId, array $datos): bool
{
    $actual = variantes_obtener($db, $bssId, $variacionId);
    if ($actual === null) {
        throw new RuntimeException('La variación no pertenece a este negocio.');
    }

    $talla = array_key_exists('talla', $datos)
        ? _variantes_texto($datos['talla'], 50)
        : _variantes_texto($actual['talla'], 50);
    $color = array_key_exists('color', $datos)
        ? _variantes_texto($datos['color'], 50)
        : _variantes_texto($actual['color'], 50);
    if ($talla === null && $color === null) {
        throw new RuntimeException('Debe indicar al menos una talla o un color.');
    }

    $codigo = array_key_exists('codigo_barras', $datos)
        ? _variantes_texto($datos['codigo_barras'], 255)
        : _variantes_texto($actual['codigo_barras'], 255);
    $precio = array_key_exists('precio_ajuste', $datos)
        ? _variantes_precio($datos['precio_ajuste'])
        : round((float) $actual['precio_ajuste'], 4);
    $stockMinimo = array_key_exists('stock_minimo', $datos)
        ? _variantes_stock_minimo($datos['stock_minimo'])
        : ($actual['stock_minimo'] === null ? null : round((float) $actual['stock_minimo'], 4));
    $activo = array_key_exists('activo', $datos)
        ? _variantes_activo($datos['activo'])
        : (int) $actual['activo'];
    $foto = array_key_exists('foto_url', $datos)
        ? _variantes_texto($datos['foto_url'], 255)
        : _variantes_texto($actual['foto_url'], 255);

    _variantes_exigir_combinacion_libre(
        $db,
        $bssId,
        (int) $actual['producto_id'],
        $talla,
        $color,
        $variacionId
    );
    if ($codigo !== null && !variantes_codigo_libre($db, $bssId, $codigo, $variacionId)) {
        throw new RuntimeException('El código de barras ya está en uso en este negocio.');
    }

    $precioTxt = number_format($precio, 4, '.', '');
    $minimoTxt = $stockMinimo === null ? null : number_format($stockMinimo, 4, '.', '');

    try {
        $stmt = $db->prepare(
            'UPDATE `producto_variaciones`
                SET `talla` = ?, `color` = ?, `codigo_barras` = ?, `precio_ajuste` = ?,
                    `foto_url` = ?, `activo` = ?, `stock_minimo` = ?
              WHERE `id` = ? AND `bss_id` = ?'
        );
        $stmt->bind_param(
            'sssssisii',
            $talla,
            $color,
            $codigo,
            $precioTxt,
            $foto,
            $activo,
            $minimoTxt,
            $variacionId,
            $bssId
        );
        $stmt->execute();
        $stmt->close();
    } catch (mysqli_sql_exception $e) {
        if ((int) $e->getCode() === 1062) {
            throw new RuntimeException('Ya existe una variación con esa talla, color o código de barras en este negocio.');
        }
        throw new RuntimeException('No se pudo actualizar la variación.');
    }

    return true;
}

/**
 * Elimina una variante o la da de baja lógica.
 *
 * Decisión: si la variante tiene stock distinto de cero en cualquier sucursal
 * o algún movimiento en `stock_movimientos`, se conserva la fila con
 * `activo = 0` para no romper el historial ni el kardex. Si no tiene stock ni
 * historial, se borra la fila y sus filas de `variacion_stock`.
 */
function variantes_eliminar(mysqli $db, int $bssId, int $variacionId): bool
{
    _variantes_exigir_variacion($db, $bssId, $variacionId);

    $stmt = $db->prepare(
        'SELECT COALESCE(SUM(ABS(`stock`)), 0) AS `total`
           FROM `variacion_stock`
          WHERE `variacion_id` = ? AND `bss_id` = ?'
    );
    $stmt->bind_param('ii', $variacionId, $bssId);
    $stmt->execute();
    $totalStock = (float) ($stmt->get_result()->fetch_assoc()['total'] ?? 0);
    $stmt->close();

    $stmt = $db->prepare(
        'SELECT `id` FROM `stock_movimientos`
          WHERE `variacion_id` = ? AND `bss_id` = ?
          LIMIT 1'
    );
    $stmt->bind_param('ii', $variacionId, $bssId);
    $stmt->execute();
    $movimiento = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($totalStock > 0.00005 || $movimiento !== null) {
        $stmt = $db->prepare(
            'UPDATE `producto_variaciones` SET `activo` = 0 WHERE `id` = ? AND `bss_id` = ?'
        );
        $stmt->bind_param('ii', $variacionId, $bssId);
        $stmt->execute();
        $stmt->close();

        return true;
    }

    $db->begin_transaction();
    try {
        $stmt = $db->prepare(
            'DELETE FROM `variacion_stock` WHERE `variacion_id` = ? AND `bss_id` = ?'
        );
        $stmt->bind_param('ii', $variacionId, $bssId);
        $stmt->execute();
        $stmt->close();

        $stmt = $db->prepare(
            'DELETE FROM `producto_variaciones` WHERE `id` = ? AND `bss_id` = ?'
        );
        $stmt->bind_param('ii', $variacionId, $bssId);
        $stmt->execute();
        $stmt->close();

        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        throw new RuntimeException('No se pudo eliminar la variación.');
    }

    return true;
}

/**
 * Comprueba que un código de barras esté libre en el negocio.
 *
 * Se compara contra `productos.codigo_barras` y
 * `producto_variaciones.codigo_barras`. Un código vacío se considera libre
 * porque se guarda como NULL. `$excluirVariacionId` permite ignorar la propia
 * variante al editarla.
 */
function variantes_codigo_libre(
    mysqli $db,
    int $bssId,
    string $codigo,
    ?int $excluirVariacionId = null
): bool {
    _variantes_exigir_negocio($bssId);

    $codigo = trim($codigo);
    if ($codigo === '') {
        return true;
    }
    $codigo = mb_substr($codigo, 0, 255);

    $stmt = $db->prepare(
        'SELECT `id` FROM `productos`
          WHERE `bss_id` = ? AND `codigo_barras` = ?
          LIMIT 1'
    );
    $stmt->bind_param('is', $bssId, $codigo);
    $stmt->execute();
    $producto = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($producto !== null) {
        return false;
    }

    $sql = 'SELECT `id` FROM `producto_variaciones`
             WHERE `bss_id` = ? AND `codigo_barras` = ?';
    if ($excluirVariacionId !== null) {
        $sql .= ' AND `id` <> ?';
    }
    $sql .= ' LIMIT 1';

    $stmt = $db->prepare($sql);
    if ($excluirVariacionId !== null) {
        $stmt->bind_param('isi', $bssId, $codigo, $excluirVariacionId);
    } else {
        $stmt->bind_param('is', $bssId, $codigo);
    }
    $stmt->execute();
    $variacion = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $variacion === null;
}

/**
 * Fija el stock de una variante en una sucursal mediante un ajuste de kardex.
 *
 * Lee el saldo actual, calcula el delta y lo registra como movimiento AJUSTE.
 * Devuelve el array del movimiento tal como lo entrega
 * `kardex_mover_variante()`. Rechaza un stock final negativo.
 *
 * @return array{anterior: float, nuevo: float, movimiento_id: int, producto_id: int}
 */
function variantes_guardar_stock(
    mysqli $db,
    int $bssId,
    int $variacionId,
    int $sucursalId,
    float $nuevoStock,
    ?int $usuarioId = null
): array {
    _variantes_exigir_negocio($bssId);
    if ($variacionId <= 0) {
        throw new RuntimeException('La variación es obligatoria.');
    }
    if ($sucursalId <= 0) {
        throw new RuntimeException('La sucursal es obligatoria.');
    }
    if (!is_finite($nuevoStock) || $nuevoStock < 0) {
        throw new RuntimeException('El stock no puede ser negativo.');
    }

    _variantes_exigir_variacion($db, $bssId, $variacionId);
    _variantes_exigir_sucursal($db, $bssId, $sucursalId);

    $actual = kardex_saldo_variante($db, $bssId, $variacionId, $sucursalId);
    $delta = round($nuevoStock, 4) - round($actual, 4);

    return kardex_mover_variante(
        $db,
        $bssId,
        $sucursalId,
        $variacionId,
        $delta,
        'AJUSTE',
        [
            'usuario_id' => $usuarioId,
            'notas' => 'Ajuste manual de variante',
        ]
    );
}

/**
 * Devuelve todas las sucursales del negocio con el stock de la variante.
 *
 * Las sucursales sin fila en `variacion_stock` aparecen con stock 0 y
 * `stock_minimo` null.
 *
 * @return array<int, array<string, mixed>>
 */
function variantes_stock_sucursales(mysqli $db, int $bssId, int $variacionId): array
{
    _variantes_exigir_negocio($bssId);
    if ($variacionId <= 0) {
        throw new RuntimeException('La variación es obligatoria.');
    }
    _variantes_exigir_variacion($db, $bssId, $variacionId);

    $stmt = $db->prepare(
        'SELECT s.`id` AS `sucursal_id`, s.`nombre`, s.`principal`,
                vs.`stock`, vs.`stock_minimo`,
                CASE WHEN vs.`id` IS NULL THEN 0 ELSE 1 END AS `tiene_fila`
           FROM `sucursales` s
           LEFT JOIN `variacion_stock` vs
             ON vs.`sucursal_id` = s.`id`
            AND vs.`variacion_id` = ?
            AND vs.`bss_id` = s.`bss_id`
          WHERE s.`bss_id` = ?
          ORDER BY s.`principal` DESC, s.`nombre` ASC, s.`id` ASC'
    );
    $stmt->bind_param('ii', $variacionId, $bssId);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $resultado = [];
    foreach ($filas as $fila) {
        $resultado[] = [
            'sucursal_id' => (int) $fila['sucursal_id'],
            'nombre' => (string) $fila['nombre'],
            'principal' => (int) $fila['principal'],
            'stock' => (float) ($fila['stock'] ?? 0),
            'stock_minimo' => $fila['stock_minimo'] === null ? null : (float) $fila['stock_minimo'],
            'tiene_fila' => (int) $fila['tiene_fila'],
        ];
    }

    return $resultado;
}

/* ============================================================================
 * Utilidades internas
 * ==========================================================================*/

function _variantes_exigir_negocio(int $bssId): void
{
    if ($bssId <= 0) {
        throw new RuntimeException('El negocio es obligatorio.');
    }
}

/**
 * Exige que el producto exista y pertenezca al negocio.
 */
function _variantes_exigir_producto(mysqli $db, int $bssId, int $productoId): void
{
    if ($productoId <= 0) {
        throw new RuntimeException('El producto es obligatorio.');
    }

    $stmt = $db->prepare(
        'SELECT `id` FROM `productos` WHERE `id` = ? AND `bss_id` = ? LIMIT 1'
    );
    $stmt->bind_param('ii', $productoId, $bssId);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($fila === null) {
        throw new RuntimeException('El producto no pertenece a este negocio.');
    }
}

/**
 * Exige que la variación exista y pertenezca al negocio.
 */
function _variantes_exigir_variacion(mysqli $db, int $bssId, int $variacionId): void
{
    if ($variacionId <= 0) {
        throw new RuntimeException('La variación es obligatoria.');
    }

    $stmt = $db->prepare(
        'SELECT `id` FROM `producto_variaciones` WHERE `id` = ? AND `bss_id` = ? LIMIT 1'
    );
    $stmt->bind_param('ii', $variacionId, $bssId);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($fila === null) {
        throw new RuntimeException('La variación no pertenece a este negocio.');
    }
}

/**
 * Exige que la sucursal exista y pertenezca al negocio.
 */
function _variantes_exigir_sucursal(mysqli $db, int $bssId, int $sucursalId): void
{
    $stmt = $db->prepare(
        'SELECT `id` FROM `sucursales` WHERE `id` = ? AND `bss_id` = ? LIMIT 1'
    );
    $stmt->bind_param('ii', $sucursalId, $bssId);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($fila === null) {
        throw new RuntimeException('La sucursal no pertenece a este negocio.');
    }
}

/**
 * Comprueba que (producto, talla, color) no choque con otra variante.
 */
function _variantes_exigir_combinacion_libre(
    mysqli $db,
    int $bssId,
    int $productoId,
    ?string $talla,
    ?string $color,
    ?int $excluirVariacionId
): void {
    $sql = 'SELECT `id` FROM `producto_variaciones`
             WHERE `producto_id` = ? AND `bss_id` = ? AND `talla` <=> ? AND `color` <=> ?';
    if ($excluirVariacionId !== null) {
        $sql .= ' AND `id` <> ?';
    }
    $sql .= ' LIMIT 1';

    $stmt = $db->prepare($sql);
    if ($excluirVariacionId !== null) {
        $stmt->bind_param('iissi', $productoId, $bssId, $talla, $color, $excluirVariacionId);
    } else {
        $stmt->bind_param('iiss', $productoId, $bssId, $talla, $color);
    }
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($fila !== null) {
        throw new RuntimeException('Ya existe una variación con esa talla y color para este producto.');
    }
}

/**
 * Sucursales del negocio en el orden en que se muestran.
 *
 * @return array<int, array<string, mixed>>
 */
function _variantes_sucursales_negocio(mysqli $db, int $bssId): array
{
    $stmt = $db->prepare(
        'SELECT `id`, `nombre`, `principal`
           FROM `sucursales`
          WHERE `bss_id` = ?
          ORDER BY `principal` DESC, `nombre` ASC, `id` ASC'
    );
    $stmt->bind_param('i', $bssId);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $filas;
}

/**
 * Stock por variante y sucursal de todas las variantes de un producto.
 *
 * @return array<int, array<int, array{stock: float, stock_minimo: float|null}>>
 */
function _variantes_mapa_stock_producto(mysqli $db, int $bssId, int $productoId): array
{
    $stmt = $db->prepare(
        'SELECT vs.`variacion_id`, vs.`sucursal_id`, vs.`stock`, vs.`stock_minimo`
           FROM `variacion_stock` vs
          INNER JOIN `producto_variaciones` v
             ON v.`id` = vs.`variacion_id` AND v.`bss_id` = vs.`bss_id`
          WHERE v.`producto_id` = ? AND v.`bss_id` = ?'
    );
    $stmt->bind_param('ii', $productoId, $bssId);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $mapa = [];
    foreach ($filas as $fila) {
        $mapa[(int) $fila['variacion_id']][(int) $fila['sucursal_id']] = [
            'stock' => (float) $fila['stock'],
            'stock_minimo' => $fila['stock_minimo'] === null ? null : (float) $fila['stock_minimo'],
        ];
    }

    return $mapa;
}

/**
 * Combina la lista de sucursales con el stock de una variante.
 *
 * @param array<int, array<string, mixed>> $sucursales
 * @param array<int, array{stock: float, stock_minimo: float|null}> $stockVariante
 * @return array<int, array<string, mixed>>
 */
function _variantes_armar_stock_sucursales(array $sucursales, array $stockVariante): array
{
    $resultado = [];
    foreach ($sucursales as $sucursal) {
        $sucursalId = (int) $sucursal['id'];
        $dato = $stockVariante[$sucursalId] ?? null;
        $resultado[] = [
            'sucursal_id' => $sucursalId,
            'nombre' => (string) $sucursal['nombre'],
            'principal' => (int) $sucursal['principal'],
            'stock' => $dato['stock'] ?? 0.0,
            'stock_minimo' => $dato['stock_minimo'] ?? null,
            'tiene_fila' => $dato === null ? 0 : 1,
        ];
    }

    return $resultado;
}

/**
 * @param array<string, mixed> $fila
 * @return array<string, mixed>
 */
function _variantes_normalizar_fila(array $fila): array
{
    $fila['id'] = (int) $fila['id'];
    $fila['producto_id'] = (int) $fila['producto_id'];
    $fila['bss_id'] = (int) $fila['bss_id'];
    $fila['activo'] = (int) $fila['activo'];
    $fila['precio_ajuste'] = (float) $fila['precio_ajuste'];
    $fila['stock_minimo'] = $fila['stock_minimo'] === null ? null : (float) $fila['stock_minimo'];
    $fila['stock_total'] = (float) ($fila['stock_total'] ?? 0);

    return $fila;
}

/**
 * Recorta un texto opcional; el vacío se convierte en NULL.
 */
function _variantes_texto(mixed $valor, int $maximo): ?string
{
    if ($valor === null) {
        return null;
    }
    if (!is_scalar($valor)) {
        throw new RuntimeException('El dato de texto de la variación no es válido.');
    }
    $texto = trim((string) $valor);
    if ($texto === '') {
        return null;
    }

    return mb_substr($texto, 0, $maximo);
}

/**
 * Convierte un valor a número; lanza si no es numérico.
 */
function _variantes_numero(mixed $valor): ?float
{
    if ($valor === null) {
        return null;
    }
    if (is_int($valor) || is_float($valor)) {
        return (float) $valor;
    }
    if (is_string($valor)) {
        $texto = trim(str_replace(',', '.', $valor));
        if ($texto === '') {
            return null;
        }
        if (!is_numeric($texto)) {
            throw new RuntimeException('El valor numérico de la variación no es válido.');
        }

        return (float) $texto;
    }

    throw new RuntimeException('El valor numérico de la variación no es válido.');
}

/**
 * Precio de ajuste: admite negativos y por defecto es 0.
 */
function _variantes_precio(mixed $valor): float
{
    if ($valor === null || (is_string($valor) && trim($valor) === '')) {
        return 0.0;
    }
    $numero = _variantes_numero($valor);

    return $numero === null ? 0.0 : round($numero, 4);
}

/**
 * Stock mínimo: NULL o decimal mayor o igual que cero.
 */
function _variantes_stock_minimo(mixed $valor): ?float
{
    if ($valor === null || (is_string($valor) && trim($valor) === '')) {
        return null;
    }
    $numero = _variantes_numero($valor);
    if ($numero === null) {
        return null;
    }
    if ($numero < 0) {
        throw new RuntimeException('El stock mínimo no puede ser negativo.');
    }

    return round($numero, 4);
}

/**
 * Estado activo: por defecto 1.
 */
function _variantes_activo(mixed $valor): int
{
    if ($valor === null || $valor === '') {
        return 1;
    }
    if (is_bool($valor)) {
        return $valor ? 1 : 0;
    }
    if (is_int($valor) || is_float($valor)) {
        return (int) $valor === 0 ? 0 : 1;
    }

    $texto = mb_strtolower(trim((string) $valor));

    return in_array($texto, ['0', 'no', 'false', 'inactivo'], true) ? 0 : 1;
}
