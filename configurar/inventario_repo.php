<?php
/**
 * Repositorio de inventario: stock crítico, alertas, kardex y cuadre.
 *
 * Reglas:
 *   - Todo se filtra por bss_id: un producto, sucursal o movimiento de otro
 *     negocio es inexistente.
 *   - Las consultas son de solo lectura salvo `inventario_alertas_sincronizar_todo`,
 *     que mantiene la tabla `stock_alertas`.
 *   - Los umbrales se resuelven con la cadena: umbral propio del registro y,
 *     si falta, el umbral de la sucursal (`sucursales.stockCritico`).
 *   - Un producto con variantes no se reporta también como producto suelto:
 *     su stock vive en `variacion_stock`.
 *
 * Sin sesiones, sin cabeceras y sin HTML.
 */

require_once __DIR__ . '/stock_kardex.php';

/**
 * Lista el stock crítico del negocio.
 *
 * Une dos orígenes: productos sin variante (`stock`) y variantes
 * (`variacion_stock`). Solo devuelve filas con stock <= umbral.
 *
 * Filtros: sucursal_id, solo_agotados (bool), q (producto o código de barras)
 * y limite (200 por defecto, máximo 500).
 *
 * @param array<string, mixed> $filtros
 * @return array<int, array<string, mixed>>
 */
function inventario_stock_critico(mysqli $db, int $bssId, array $filtros = []): array
{
    $limite = _inventario_limite($filtros['limite'] ?? null, 200, 500);

    return _inventario_critico_filas($db, $bssId, $filtros, $limite);
}

/**
 * Sincroniza las alertas de stock del negocio con el stock crítico actual.
 *
 * - Inserta o reactiva una alerta por sucursal/producto/variante.
 * - Las alertas activas que ya no están críticas pasan a RESUELTA.
 *
 * @return array{activadas: int, resueltas: int}
 */
function inventario_alertas_sincronizar_todo(mysqli $db, int $bssId): array
{
    $criticos = _inventario_critico_filas($db, $bssId, [], null);

    $activadas = 0;
    $resueltas = 0;

    $db->begin_transaction();
    try {
        $stmt = $db->prepare(
            "SELECT `id`, `sucursal_id`, `producto_id`, `variacion_id`
             FROM `stock_alertas`
             WHERE `bss_id` = ? AND `estado` = 'ACTIVA'
             FOR UPDATE"
        );
        $stmt->bind_param('i', $bssId);
        $stmt->execute();
        $activasFilas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $activas = [];
        foreach ($activasFilas as $fila) {
            $clave = _inventario_clave_alerta(
                (int) $fila['sucursal_id'],
                (int) $fila['producto_id'],
                (int) $fila['variacion_id']
            );
            $activas[$clave] = (int) $fila['id'];
        }

        $upsert = $db->prepare(
            "INSERT INTO `stock_alertas`
                (`bss_id`, `sucursal_id`, `producto_id`, `variacion_id`,
                 `nivel`, `stock_actual`, `estado`, `creada_at`, `resuelta_at`)
             VALUES (?, ?, ?, ?, ?, ?, 'ACTIVA', NOW(), NULL)
             ON DUPLICATE KEY UPDATE
                `nivel` = VALUES(`nivel`),
                `stock_actual` = VALUES(`stock_actual`),
                `estado` = 'ACTIVA',
                `resuelta_at` = NULL"
        );

        $clavesCriticas = [];
        foreach ($criticos as $fila) {
            $sucursalId = (int) $fila['sucursal_id'];
            $productoId = (int) $fila['producto_id'];
            $variacionId = (int) $fila['variacion_id'];
            $clave = _inventario_clave_alerta($sucursalId, $productoId, $variacionId);
            $clavesCriticas[$clave] = true;

            if (!isset($activas[$clave])) {
                $activadas++;
            }

            $nivel = $fila['estado'] === 'AGOTADO' ? 'CRITICO' : 'MINIMO';
            $stockActual = (float) $fila['stock'];

            $upsert->bind_param(
                'iiiisd',
                $bssId,
                $sucursalId,
                $productoId,
                $variacionId,
                $nivel,
                $stockActual
            );
            $upsert->execute();
        }
        $upsert->close();

        if ($activas !== []) {
            $resolver = $db->prepare(
                "UPDATE `stock_alertas`
                 SET `estado` = 'RESUELTA', `resuelta_at` = NOW()
                 WHERE `id` = ? AND `bss_id` = ? AND `estado` = 'ACTIVA'"
            );
            foreach ($activas as $clave => $alertaId) {
                if (isset($clavesCriticas[$clave])) {
                    continue;
                }
                $resolver->bind_param('ii', $alertaId, $bssId);
                $resolver->execute();
                $resueltas++;
            }
            $resolver->close();
        }

        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        if ($e instanceof RuntimeException) {
            throw $e;
        }
        throw new RuntimeException(
            'No se pudieron sincronizar las alertas de stock: ' . $e->getMessage(),
            0,
            $e
        );
    }

    return ['activadas' => $activadas, 'resueltas' => $resueltas];
}

/**
 * Lista las alertas ACTIVAS del negocio.
 *
 * Filtros: sucursal_id y nivel (MINIMO|CRITICO).
 *
 * @param array<string, mixed> $filtros
 * @return array<int, array<string, mixed>>
 */
function inventario_alertas_activas(mysqli $db, int $bssId, array $filtros = []): array
{
    if ($bssId <= 0) {
        throw new RuntimeException('El negocio es obligatorio para consultar las alertas.');
    }

    $partes = ['a.`bss_id` = ?', "a.`estado` = 'ACTIVA'"];
    $tipos = 'i';
    $valores = [$bssId];

    $sucursalId = _inventario_entero_positivo($filtros['sucursal_id'] ?? null);
    if ($sucursalId !== null) {
        $partes[] = 'a.`sucursal_id` = ?';
        $tipos .= 'i';
        $valores[] = $sucursalId;
    }

    $nivel = strtoupper(trim((string) ($filtros['nivel'] ?? '')));
    if (in_array($nivel, ['MINIMO', 'CRITICO'], true)) {
        $partes[] = 'a.`nivel` = ?';
        $tipos .= 's';
        $valores[] = $nivel;
    }

    $sql = "SELECT a.`id`, a.`bss_id`, a.`sucursal_id`, a.`producto_id`,
                   a.`variacion_id`, a.`nivel`, a.`stock_actual`, a.`estado`,
                   a.`creada_at`, a.`resuelta_at`,
                   p.`nombre` AS `producto`,
                   COALESCE(
                       NULLIF(TRIM(CONCAT_WS(' / ', NULLIF(v.`talla`, ''), NULLIF(v.`color`, ''))), ''),
                       '—'
                   ) AS `variante`,
                   s.`nombre` AS `sucursal`
            FROM `stock_alertas` a
            JOIN `productos` p ON p.`id` = a.`producto_id` AND p.`bss_id` = a.`bss_id`
            LEFT JOIN `producto_variaciones` v ON v.`id` = a.`variacion_id` AND v.`bss_id` = a.`bss_id`
            JOIN `sucursales` s ON s.`id` = a.`sucursal_id` AND s.`bss_id` = a.`bss_id`
            WHERE " . implode(' AND ', $partes) . "
            ORDER BY CASE WHEN a.`nivel` = 'CRITICO' THEN 0 ELSE 1 END ASC,
                     a.`stock_actual` ASC, a.`id` ASC";

    $stmt = $db->prepare($sql);
    $stmt->bind_param($tipos, ...$valores);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return array_map('_inventario_normalizar_alerta', $filas);
}

/**
 * Lista movimientos del kardex del negocio.
 *
 * Filtros: producto_id, variacion_id, sucursal_id, tipo, desde (Y-m-d),
 * hasta (Y-m-d), referencia_tipo, referencia_id y q (nombre del producto).
 * Las fechas inválidas se ignoran.
 *
 * @param array<string, mixed> $filtros
 * @return array<int, array<string, mixed>>
 */
function inventario_kardex_listar(
    mysqli $db,
    int $bssId,
    array $filtros = [],
    int $limite = 100,
    int $offset = 0
): array {
    $limite = max(1, min(500, $limite));
    $offset = max(0, $offset);

    $condiciones = _inventario_kardex_condiciones($bssId, $filtros);

    $sql = 'SELECT m.`id`, m.`bss_id`, m.`sucursal_id`, m.`producto_id`,
                   m.`variacion_id`, m.`tipo`, m.`cantidad`,
                   m.`stock_anterior`, m.`stock_nuevo`,
                   m.`referencia_tipo`, m.`referencia_id`, m.`usuario_id`,
                   m.`notas`, m.`creado`,
                   p.`nombre` AS `producto`,
                   COALESCE(
                       NULLIF(TRIM(CONCAT_WS(\' / \', NULLIF(v.`talla`, \'\'), NULLIF(v.`color`, \'\'))), \'\'),
                       \'—\'
                   ) AS `variante`,
                   s.`nombre` AS `sucursal`,
                   u.`nombre` AS `usuario`
            FROM `stock_movimientos` m
            LEFT JOIN `productos` p ON p.`id` = m.`producto_id` AND p.`bss_id` = m.`bss_id`
            LEFT JOIN `producto_variaciones` v ON v.`id` = m.`variacion_id` AND v.`bss_id` = m.`bss_id`
            LEFT JOIN `sucursales` s ON s.`id` = m.`sucursal_id` AND s.`bss_id` = m.`bss_id`
            LEFT JOIN `usuarios` u ON u.`id` = m.`usuario_id` AND u.`bss_id` = m.`bss_id`
            WHERE ' . $condiciones['sql'] . '
            ORDER BY m.`creado` DESC, m.`id` DESC
            LIMIT ? OFFSET ?';

    $tipos = $condiciones['tipos'] . 'ii';
    $valores = array_merge($condiciones['valores'], [$limite, $offset]);

    $stmt = $db->prepare($sql);
    $stmt->bind_param($tipos, ...$valores);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return array_map('_inventario_normalizar_movimiento', $filas);
}

/**
 * Cuenta movimientos del kardex con los mismos filtros que el listado.
 *
 * @param array<string, mixed> $filtros
 */
function inventario_kardex_contar(mysqli $db, int $bssId, array $filtros = []): int
{
    $condiciones = _inventario_kardex_condiciones($bssId, $filtros);

    $sql = 'SELECT COUNT(*) AS `total`
            FROM `stock_movimientos` m
            LEFT JOIN `productos` p ON p.`id` = m.`producto_id` AND p.`bss_id` = m.`bss_id`
            WHERE ' . $condiciones['sql'];

    $stmt = $db->prepare($sql);
    $stmt->bind_param($condiciones['tipos'], ...$condiciones['valores']);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $fila === null ? 0 : (int) $fila['total'];
}

/**
 * Cuadre de stock de una sucursal: stock actual contra la suma del kardex.
 *
 * Compara `stock.stock` con la suma de `stock_movimientos` del producto
 * (solo movimientos sin variación). Devuelve únicamente las filas con
 * diferencia y un resumen del conjunto evaluado.
 *
 * Filtros opcionales: producto_id y limite (200 por defecto, máximo 500).
 *
 * @param array<string, mixed> $filtros
 * @return array{filas: array<int, array<string, mixed>>, resumen: array{productos: int, con_diferencia: int, diferencia_total: float}}
 */
function inventario_cuadre(mysqli $db, int $bssId, int $sucursalId, array $filtros = []): array
{
    if ($bssId <= 0) {
        throw new RuntimeException('El negocio es obligatorio para el cuadre de inventario.');
    }
    if ($sucursalId <= 0) {
        throw new RuntimeException('La sucursal es obligatoria para el cuadre de inventario.');
    }

    $stmt = $db->prepare(
        'SELECT `id` FROM `sucursales` WHERE `id` = ? AND `bss_id` = ? LIMIT 1'
    );
    $stmt->bind_param('ii', $sucursalId, $bssId);
    $stmt->execute();
    $sucursal = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($sucursal === null) {
        throw new RuntimeException('La sucursal no pertenece a este negocio.');
    }

    $limite = _inventario_limite($filtros['limite'] ?? null, 200, 500);
    $productoId = _inventario_entero_positivo($filtros['producto_id'] ?? null);

    $base = 'SELECT p.`id` AS `producto_id`, p.`nombre` AS `producto`,
                    CAST(COALESCE(NULLIF(s.`stock`, \'\'), \'0\') AS DECIMAL(15,4)) AS `stock`,
                    CAST(COALESCE(mv.`total`, 0) AS DECIMAL(15,4)) AS `movimientos`
             FROM `stock` s
             JOIN `productos` p ON p.`id` = s.`id_producto` AND p.`bss_id` = s.`bss_id`
             LEFT JOIN (
                 SELECT sm.`producto_id`, SUM(sm.`cantidad`) AS `total`
                 FROM `stock_movimientos` sm
                 WHERE sm.`bss_id` = ? AND sm.`sucursal_id` = ?
                   AND (sm.`variacion_id` IS NULL OR sm.`variacion_id` = 0)
                 GROUP BY sm.`producto_id`
             ) mv ON mv.`producto_id` = s.`id_producto`
             WHERE s.`bss_id` = ? AND s.`id_sucursal` = ?';

    $tipos = 'iiii';
    $valores = [$bssId, $sucursalId, $bssId, $sucursalId];

    if ($productoId !== null) {
        $base .= ' AND s.`id_producto` = ?';
        $tipos .= 'i';
        $valores[] = $productoId;
    }

    $sqlResumen = 'SELECT COUNT(DISTINCT b.`producto_id`) AS `productos`,
                          COALESCE(SUM(CASE WHEN b.`stock` <> b.`movimientos` THEN 1 ELSE 0 END), 0) AS `con_diferencia`,
                          COALESCE(SUM(ABS(b.`stock` - b.`movimientos`)), 0) AS `diferencia_total`
                   FROM (' . $base . ') b';

    $stmt = $db->prepare($sqlResumen);
    $stmt->bind_param($tipos, ...$valores);
    $stmt->execute();
    $resumenFila = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $sqlFilas = 'SELECT b.`producto_id`, b.`producto`, b.`stock`, b.`movimientos`,
                        CAST(b.`stock` - b.`movimientos` AS DECIMAL(15,4)) AS `diferencia`
                 FROM (' . $base . ') b
                 WHERE b.`stock` <> b.`movimientos`
                 ORDER BY ABS(b.`stock` - b.`movimientos`) DESC, b.`producto` ASC, b.`producto_id` ASC
                 LIMIT ?';

    $tiposFilas = $tipos . 'i';
    $valoresFilas = array_merge($valores, [$limite]);

    $stmt = $db->prepare($sqlFilas);
    $stmt->bind_param($tiposFilas, ...$valoresFilas);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $filas = array_map('_inventario_normalizar_cuadre', $filas);

    $resumen = [
        'productos' => $resumenFila === null ? 0 : (int) $resumenFila['productos'],
        'con_diferencia' => $resumenFila === null ? 0 : (int) $resumenFila['con_diferencia'],
        'diferencia_total' => $resumenFila === null
            ? 0.0
            : round((float) $resumenFila['diferencia_total'], 4),
    ];

    return ['filas' => $filas, 'resumen' => $resumen];
}

/* ============================================================================
 * Consulta interna del stock crítico
 * ==========================================================================*/

/**
 * Construye y ejecuta la unión de stock crítico de productos y variantes.
 *
 * @param array<string, mixed> $filtros
 * @return array<int, array<string, mixed>>
 */
function _inventario_critico_filas(mysqli $db, int $bssId, array $filtros, ?int $limite): array
{
    if ($bssId <= 0) {
        throw new RuntimeException('El negocio es obligatorio para consultar el stock crítico.');
    }

    $sqlProducto = "SELECT 'producto' AS `origen`,
                           p.`id` AS `producto_id`,
                           0 AS `variacion_id`,
                           COALESCE(NULLIF(TRIM(p.`nombre`), ''), CONCAT('Producto #', p.`id`)) AS `producto`,
                           '—' AS `variante`,
                           s.`id_sucursal` AS `sucursal_id`,
                           su.`nombre` AS `sucursal`,
                           CAST(COALESCE(NULLIF(s.`stock`, ''), '0') AS DECIMAL(15,4)) AS `stock`,
                           CAST(COALESCE(s.`stock_minimo`, su.`stockCritico`) AS DECIMAL(15,4)) AS `minimo`,
                           CONCAT(COALESCE(p.`codigo`, ''), ' ', COALESCE(p.`codigo_barras`, '')) AS `codigos`
                    FROM `stock` s
                    JOIN `productos` p ON p.`id` = s.`id_producto` AND p.`bss_id` = s.`bss_id`
                    JOIN `sucursales` su ON su.`id` = s.`id_sucursal` AND su.`bss_id` = s.`bss_id`
                    WHERE s.`bss_id` = ?
                      AND NOT EXISTS (
                          SELECT 1 FROM `producto_variaciones` pv
                          WHERE pv.`producto_id` = p.`id` AND pv.`bss_id` = p.`bss_id`
                      )";

    $sqlVariante = "SELECT 'variante' AS `origen`,
                           p.`id` AS `producto_id`,
                           v.`id` AS `variacion_id`,
                           COALESCE(NULLIF(TRIM(p.`nombre`), ''), CONCAT('Producto #', p.`id`)) AS `producto`,
                           COALESCE(
                               NULLIF(TRIM(CONCAT_WS(' / ', NULLIF(v.`talla`, ''), NULLIF(v.`color`, ''))), ''),
                               '—'
                           ) AS `variante`,
                           vs.`sucursal_id` AS `sucursal_id`,
                           su.`nombre` AS `sucursal`,
                           CAST(vs.`stock` AS DECIMAL(15,4)) AS `stock`,
                           CAST(COALESCE(vs.`stock_minimo`, v.`stock_minimo`, su.`stockCritico`) AS DECIMAL(15,4)) AS `minimo`,
                           CONCAT(COALESCE(v.`codigo_barras`, ''), ' ',
                                  COALESCE(p.`codigo`, ''), ' ',
                                  COALESCE(p.`codigo_barras`, '')) AS `codigos`
                    FROM `variacion_stock` vs
                    JOIN `producto_variaciones` v
                      ON v.`id` = vs.`variacion_id` AND v.`bss_id` = vs.`bss_id`
                    JOIN `productos` p ON p.`id` = v.`producto_id` AND p.`bss_id` = vs.`bss_id`
                    JOIN `sucursales` su ON su.`id` = vs.`sucursal_id` AND su.`bss_id` = vs.`bss_id`
                    WHERE vs.`bss_id` = ?";

    $sql = 'SELECT t.`origen`, t.`producto_id`, t.`variacion_id`, t.`producto`,
                   t.`variante`, t.`sucursal_id`, t.`sucursal`, t.`stock`, t.`minimo`
            FROM (' . $sqlProducto . ' UNION ALL ' . $sqlVariante . ') t
            WHERE t.`stock` <= t.`minimo`';

    $tipos = 'ii';
    $valores = [$bssId, $bssId];

    $sucursalId = _inventario_entero_positivo($filtros['sucursal_id'] ?? null);
    if ($sucursalId !== null) {
        $sql .= ' AND t.`sucursal_id` = ?';
        $tipos .= 'i';
        $valores[] = $sucursalId;
    }

    if (_inventario_booleano($filtros['solo_agotados'] ?? false)) {
        $sql .= ' AND t.`stock` <= 0';
    }

    $q = isset($filtros['q']) ? trim((string) $filtros['q']) : '';
    if ($q !== '') {
        $like = _inventario_like($q);
        $sql .= ' AND (t.`producto` LIKE ? OR t.`codigos` LIKE ?)';
        $tipos .= 'ss';
        $valores[] = $like;
        $valores[] = $like;
    }

    $sql .= ' ORDER BY CASE WHEN t.`stock` <= 0 THEN 0 ELSE 1 END ASC,
                      t.`stock` ASC, t.`producto` ASC, t.`variacion_id` ASC,
                      t.`sucursal_id` ASC';

    if ($limite !== null) {
        $sql .= ' LIMIT ?';
        $tipos .= 'i';
        $valores[] = $limite;
    }

    $stmt = $db->prepare($sql);
    $stmt->bind_param($tipos, ...$valores);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return array_map('_inventario_normalizar_critico', $filas);
}

/* ============================================================================
 * Condiciones y normalización
 * ==========================================================================*/

/**
 * Condiciones compartidas por el listado y el conteo del kardex.
 *
 * @param array<string, mixed> $filtros
 * @return array{sql: string, tipos: string, valores: array<int, mixed>}
 */
function _inventario_kardex_condiciones(int $bssId, array $filtros): array
{
    if ($bssId <= 0) {
        throw new RuntimeException('El negocio es obligatorio para consultar el kardex.');
    }

    $partes = ['m.`bss_id` = ?'];
    $tipos = 'i';
    $valores = [$bssId];

    $productoId = _inventario_entero_positivo($filtros['producto_id'] ?? null);
    if ($productoId !== null) {
        $partes[] = 'm.`producto_id` = ?';
        $tipos .= 'i';
        $valores[] = $productoId;
    }

    $variacionId = _inventario_entero_positivo($filtros['variacion_id'] ?? null);
    if ($variacionId !== null) {
        $partes[] = 'm.`variacion_id` = ?';
        $tipos .= 'i';
        $valores[] = $variacionId;
    }

    $sucursalId = _inventario_entero_positivo($filtros['sucursal_id'] ?? null);
    if ($sucursalId !== null) {
        $partes[] = 'm.`sucursal_id` = ?';
        $tipos .= 'i';
        $valores[] = $sucursalId;
    }

    $tipo = strtoupper(trim((string) ($filtros['tipo'] ?? '')));
    if ($tipo !== '' && in_array($tipo, kardex_tipos(), true)) {
        $partes[] = 'm.`tipo` = ?';
        $tipos .= 's';
        $valores[] = $tipo;
    }

    $desde = isset($filtros['desde']) ? trim((string) $filtros['desde']) : '';
    if ($desde !== '' && _inventario_fecha_valida($desde)) {
        $partes[] = 'm.`creado` >= ?';
        $tipos .= 's';
        $valores[] = $desde . ' 00:00:00';
    }

    $hasta = isset($filtros['hasta']) ? trim((string) $filtros['hasta']) : '';
    if ($hasta !== '' && _inventario_fecha_valida($hasta)) {
        $partes[] = 'm.`creado` <= ?';
        $tipos .= 's';
        $valores[] = $hasta . ' 23:59:59';
    }

    $referenciaTipo = isset($filtros['referencia_tipo'])
        ? trim((string) $filtros['referencia_tipo'])
        : '';
    if ($referenciaTipo !== '') {
        $partes[] = 'm.`referencia_tipo` = ?';
        $tipos .= 's';
        $valores[] = $referenciaTipo;
    }

    $referenciaId = _inventario_entero_positivo($filtros['referencia_id'] ?? null);
    if ($referenciaId !== null) {
        $partes[] = 'm.`referencia_id` = ?';
        $tipos .= 'i';
        $valores[] = $referenciaId;
    }

    $q = isset($filtros['q']) ? trim((string) $filtros['q']) : '';
    if ($q !== '') {
        $partes[] = 'p.`nombre` LIKE ?';
        $tipos .= 's';
        $valores[] = _inventario_like($q);
    }

    return [
        'sql' => implode(' AND ', $partes),
        'tipos' => $tipos,
        'valores' => $valores,
    ];
}

/**
 * Normaliza una fila de stock crítico.
 *
 * @param array<string, mixed> $fila
 * @return array<string, mixed>
 */
function _inventario_normalizar_critico(array $fila): array
{
    $stock = (float) $fila['stock'];

    return [
        'origen' => (string) $fila['origen'],
        'producto_id' => (int) $fila['producto_id'],
        'variacion_id' => (int) $fila['variacion_id'],
        'producto' => (string) $fila['producto'],
        'variante' => (string) $fila['variante'],
        'sucursal_id' => (int) $fila['sucursal_id'],
        'sucursal' => (string) $fila['sucursal'],
        'stock' => $stock,
        'minimo' => (float) $fila['minimo'],
        'estado' => $stock <= 0 ? 'AGOTADO' : 'CRITICO',
    ];
}

/**
 * Normaliza una fila de alerta activa.
 *
 * @param array<string, mixed> $fila
 * @return array<string, mixed>
 */
function _inventario_normalizar_alerta(array $fila): array
{
    return [
        'id' => (int) $fila['id'],
        'bss_id' => (int) $fila['bss_id'],
        'sucursal_id' => (int) $fila['sucursal_id'],
        'producto_id' => (int) $fila['producto_id'],
        'variacion_id' => (int) $fila['variacion_id'],
        'nivel' => (string) $fila['nivel'],
        'stock_actual' => (float) $fila['stock_actual'],
        'estado' => (string) $fila['estado'],
        'creada_at' => (string) $fila['creada_at'],
        'resuelta_at' => $fila['resuelta_at'] === null ? null : (string) $fila['resuelta_at'],
        'producto' => (string) $fila['producto'],
        'variante' => (string) $fila['variante'],
        'sucursal' => (string) $fila['sucursal'],
    ];
}

/**
 * Normaliza una fila del kardex.
 *
 * @param array<string, mixed> $fila
 * @return array<string, mixed>
 */
function _inventario_normalizar_movimiento(array $fila): array
{
    return [
        'id' => (int) $fila['id'],
        'bss_id' => (int) $fila['bss_id'],
        'sucursal_id' => (int) $fila['sucursal_id'],
        'producto_id' => $fila['producto_id'] === null ? null : (int) $fila['producto_id'],
        'variacion_id' => $fila['variacion_id'] === null ? null : (int) $fila['variacion_id'],
        'tipo' => (string) $fila['tipo'],
        'cantidad' => (float) $fila['cantidad'],
        'stock_anterior' => $fila['stock_anterior'] === null ? null : (float) $fila['stock_anterior'],
        'stock_nuevo' => $fila['stock_nuevo'] === null ? null : (float) $fila['stock_nuevo'],
        'referencia_tipo' => $fila['referencia_tipo'] === null ? null : (string) $fila['referencia_tipo'],
        'referencia_id' => $fila['referencia_id'] === null ? null : (int) $fila['referencia_id'],
        'usuario_id' => $fila['usuario_id'] === null ? null : (int) $fila['usuario_id'],
        'notas' => $fila['notas'] === null ? null : (string) $fila['notas'],
        'creado' => (string) $fila['creado'],
        'producto' => $fila['producto'] === null ? null : (string) $fila['producto'],
        'variante' => (string) $fila['variante'],
        'sucursal' => $fila['sucursal'] === null ? null : (string) $fila['sucursal'],
        'usuario' => $fila['usuario'] === null ? null : (string) $fila['usuario'],
    ];
}

/**
 * Normaliza una fila del cuadre.
 *
 * @param array<string, mixed> $fila
 * @return array<string, mixed>
 */
function _inventario_normalizar_cuadre(array $fila): array
{
    return [
        'producto_id' => (int) $fila['producto_id'],
        'producto' => $fila['producto'] === null ? null : (string) $fila['producto'],
        'stock' => (float) $fila['stock'],
        'movimientos' => (float) $fila['movimientos'],
        'diferencia' => round((float) $fila['diferencia'], 4),
    ];
}

/* ============================================================================
 * Utilidades
 * ==========================================================================*/

/**
 * Normaliza el límite de una consulta: valor positivo y acotado.
 */
function _inventario_limite(mixed $valor, int $defecto, int $maximo): int
{
    if (!is_numeric($valor)) {
        return $defecto;
    }
    $numero = (int) $valor;
    if ($numero <= 0) {
        return $defecto;
    }

    return min($maximo, $numero);
}

/**
 * Devuelve un entero positivo o null si el valor no es válido.
 */
function _inventario_entero_positivo(mixed $valor): ?int
{
    if (is_int($valor)) {
        return $valor > 0 ? $valor : null;
    }
    if (is_float($valor)) {
        if ($valor <= 0 || floor($valor) !== $valor) {
            return null;
        }

        return (int) $valor;
    }
    if (is_string($valor)) {
        $valor = trim($valor);
        if ($valor === '' || !ctype_digit($valor)) {
            return null;
        }
        $numero = (int) $valor;

        return $numero > 0 ? $numero : null;
    }

    return null;
}

/**
 * Interpreta un valor de filtro como booleano.
 */
function _inventario_booleano(mixed $valor): bool
{
    if (is_bool($valor)) {
        return $valor;
    }
    if (is_int($valor) || is_float($valor)) {
        return (int) $valor !== 0;
    }
    if (is_string($valor)) {
        $texto = strtolower(trim($valor));

        return in_array($texto, ['1', 'true', 'si', 'sí', 'yes', 'on'], true);
    }

    return false;
}

/**
 * Indica si una fecha tiene el formato Y-m-d y existe en el calendario.
 */
function _inventario_fecha_valida(string $fecha): bool
{
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha, $partes) !== 1) {
        return false;
    }

    return checkdate((int) $partes[2], (int) $partes[3], (int) $partes[1]);
}

/**
 * Prepara un patrón LIKE escapando comodines del texto del usuario.
 */
function _inventario_like(string $texto): string
{
    return '%' . addcslashes($texto, '%_\\') . '%';
}

/**
 * Clave lógica de una alerta dentro del negocio.
 */
function _inventario_clave_alerta(int $sucursalId, int $productoId, int $variacionId): string
{
    return $sucursalId . '|' . $productoId . '|' . $variacionId;
}
