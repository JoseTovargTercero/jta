<?php
/**
 * Repositorio de categorías de producto.
 *
 * Reglas:
 *   - Todo se filtra por bss_id: una categoría de otro negocio es inexistente.
 *   - El slug es único por negocio: si colisiona se prueba con -2, -3, etc.
 *   - La jerarquía admite como máximo 3 niveles (raíz = nivel 1) y no puede
 *     contener ciclos: una categoría no puede ser padre de sí misma ni de uno
 *     de sus ascendientes.
 *   - No se elimina una categoría con subcategorías o con productos asociados.
 *   - `productos` es de charset latin1: nunca se comparan columnas de texto
 *     entre `productos` y `categorias_producto`; solo se comparan ids.
 *
 * Este archivo no inicia sesión ni emite salida. Todas las funciones reciben
 * la conexión y filtran por bss_id.
 */

/**
 * Lista las categorías del negocio ordenadas por `orden` y luego por nombre.
 *
 * Cada fila incluye `producto_count` (productos del negocio cuyo `categoria`
 * es el id de la categoría) y `padre_nombre` (null si es raíz).
 *
 * @return array<int, array<string, mixed>>
 */
function categorias_listar(mysqli $db, int $bssId, bool $soloActivas = false): array
{
    _categorias_exigir_negocio($bssId);

    $sql = 'SELECT c.`id`, c.`bss_id`, c.`padre_id`, c.`nombre`, c.`slug`, c.`grupo`,
                   c.`orden`, c.`activo`, c.`created_at`,
                   p.`nombre` AS `padre_nombre`,
                   (SELECT COUNT(*)
                      FROM `productos` pr
                     WHERE pr.`categoria` = c.`id`) AS `producto_count`
            FROM `categorias_producto` c
            LEFT JOIN `categorias_producto` p
              ON p.`id` = c.`padre_id` AND p.`bss_id` = c.`bss_id`
            WHERE c.`bss_id` = ?';
    if ($soloActivas) {
        $sql .= ' AND c.`activo` = 1';
    }
    $sql .= ' ORDER BY c.`orden` ASC, c.`nombre` ASC, c.`id` ASC';

    $stmt = $db->prepare($sql);
    $stmt->bind_param('i', $bssId);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return array_map('_categorias_normalizar_fila', $filas);
}

/**
 * Devuelve la jerarquía de categorías del negocio.
 *
 * Cada nodo incluye la clave `hijos` con sus subcategorías ya ordenadas.
 * Una categoría cuyo padre no esté en el resultado (por ejemplo, un padre
 * inactivo con el filtro de activas) se devuelve como raíz.
 *
 * @return array<int, array<string, mixed>>
 */
function categorias_arbol(mysqli $db, int $bssId, bool $soloActivas = false): array
{
    $filas = categorias_listar($db, $bssId, $soloActivas);

    $porId = [];
    $hijosDe = [];
    $orden = [];
    foreach ($filas as $fila) {
        $id = (int) $fila['id'];
        $fila['hijos'] = [];
        $porId[$id] = $fila;
        $orden[] = $id;
        $padreId = $fila['padre_id'] !== null ? (int) $fila['padre_id'] : 0;
        if ($padreId > 0) {
            $hijosDe[$padreId][] = $id;
        }
    }

    $visitados = [];
    $arbol = [];
    foreach ($orden as $id) {
        $padreId = $porId[$id]['padre_id'] !== null ? (int) $porId[$id]['padre_id'] : 0;
        $esRaiz = $padreId <= 0 || !isset($porId[$padreId]);
        if ($esRaiz && !isset($visitados[$id])) {
            $arbol[] = _categorias_armar_nodo($id, $porId, $hijosDe, $visitados);
        }
    }
    // Defensa ante datos corruptos: un ciclo sin raíz no debe perder filas.
    foreach ($orden as $id) {
        if (!isset($visitados[$id])) {
            $arbol[] = _categorias_armar_nodo($id, $porId, $hijosDe, $visitados);
        }
    }

    return $arbol;
}

/**
 * Devuelve una categoría del negocio con `producto_count` y `padre_nombre`,
 * o null si el id no existe o pertenece a otro negocio.
 *
 * @return array<string, mixed>|null
 */
function categorias_obtener(mysqli $db, int $bssId, int $id): ?array
{
    _categorias_exigir_negocio($bssId);
    if ($id <= 0) {
        return null;
    }

    $stmt = $db->prepare(
        'SELECT c.`id`, c.`bss_id`, c.`padre_id`, c.`nombre`, c.`slug`, c.`grupo`,
                c.`orden`, c.`activo`, c.`created_at`,
                p.`nombre` AS `padre_nombre`,
                (SELECT COUNT(*)
                   FROM `productos` pr
                  WHERE pr.`categoria` = c.`id`) AS `producto_count`
         FROM `categorias_producto` c
         LEFT JOIN `categorias_producto` p
           ON p.`id` = c.`padre_id` AND p.`bss_id` = c.`bss_id`
         WHERE c.`id` = ? AND c.`bss_id` = ?
         LIMIT 1'
    );
    $stmt->bind_param('ii', $id, $bssId);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $fila === null ? null : _categorias_normalizar_fila($fila);
}

/**
 * Crea una categoría y devuelve su id.
 *
 * `$datos` admite: nombre (obligatorio), slug, padre_id, grupo, orden y activo.
 * Si no se indica slug, se genera a partir del nombre; en ambos casos se
 * normaliza y se resuelve la colisión con sufijos -2, -3, etc.
 *
 * @param array<string, mixed> $datos
 */
function categorias_crear(mysqli $db, int $bssId, array $datos): int
{
    _categorias_exigir_negocio($bssId);

    $nombre = _categorias_nombre($datos['nombre'] ?? null);
    $grupo = _categorias_grupo($datos['grupo'] ?? null);
    $orden = _categorias_orden($datos['orden'] ?? 0);
    $activo = _categorias_activo($datos['activo'] ?? 1);
    $padreId = _categorias_padre_valor($datos['padre_id'] ?? null);

    if ($padreId !== null) {
        _categorias_exigir_padre($db, $bssId, $padreId, null);
    }

    $base = _categorias_slug_texto(
        array_key_exists('slug', $datos) && $datos['slug'] !== null
            ? (string) $datos['slug']
            : $nombre
    );
    if ($base === '') {
        $base = 'categoria';
    }
    $slug = _categorias_slug_libre($db, $bssId, $base, null);

    _categorias_exigir_nombre_libre($db, $bssId, $nombre, null);

    try {
        $stmt = $db->prepare(
            'INSERT INTO `categorias_producto`
                (`bss_id`, `padre_id`, `nombre`, `slug`, `grupo`, `orden`, `activo`)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->bind_param('iisssii', $bssId, $padreId, $nombre, $slug, $grupo, $orden, $activo);
        $stmt->execute();
        $id = (int) $db->insert_id;
        $stmt->close();
    } catch (mysqli_sql_exception $e) {
        if ((int) $e->getCode() === 1062) {
            throw new RuntimeException('Ya existe una categoría con ese nombre o slug en este negocio.');
        }
        throw new RuntimeException('No se pudo crear la categoría.');
    }

    if ($id <= 0) {
        throw new RuntimeException('No se pudo crear la categoría.');
    }

    return $id;
}

/**
 * Actualiza una categoría del negocio. Solo toca las claves presentes en
 * `$datos`: nombre, slug, padre_id, grupo, orden y activo.
 *
 * Si cambia el nombre y no se envía slug, el slug se regenera. Un `padre_id`
 * nulo o 0 convierte la categoría en raíz.
 *
 * @param array<string, mixed> $datos
 */
function categorias_actualizar(mysqli $db, int $bssId, int $id, array $datos): bool
{
    _categorias_exigir_negocio($bssId);
    if ($id <= 0) {
        throw new RuntimeException('La categoría no pertenece a este negocio.');
    }

    $actual = _categorias_fila($db, $bssId, $id);
    if ($actual === null) {
        throw new RuntimeException('La categoría no pertenece a este negocio.');
    }

    $nombre = array_key_exists('nombre', $datos)
        ? _categorias_nombre($datos['nombre'])
        : (string) $actual['nombre'];
    $grupo = array_key_exists('grupo', $datos)
        ? _categorias_grupo($datos['grupo'])
        : $actual['grupo'];
    $orden = array_key_exists('orden', $datos)
        ? _categorias_orden($datos['orden'])
        : (int) $actual['orden'];
    $activo = array_key_exists('activo', $datos)
        ? _categorias_activo($datos['activo'])
        : (int) $actual['activo'];
    $padreId = array_key_exists('padre_id', $datos)
        ? _categorias_padre_valor($datos['padre_id'])
        : ($actual['padre_id'] !== null ? (int) $actual['padre_id'] : null);

    if ($padreId !== null) {
        _categorias_exigir_padre($db, $bssId, $padreId, $id);
    }

    if (array_key_exists('slug', $datos) && $datos['slug'] !== null) {
        $base = _categorias_slug_texto((string) $datos['slug']);
        if ($base === '') {
            $base = _categorias_slug_texto($nombre);
        }
        if ($base === '') {
            $base = 'categoria';
        }
        $slug = _categorias_slug_libre($db, $bssId, $base, $id);
    } elseif (array_key_exists('nombre', $datos) && $nombre !== (string) $actual['nombre']) {
        $base = _categorias_slug_texto($nombre);
        if ($base === '') {
            $base = 'categoria';
        }
        $slug = _categorias_slug_libre($db, $bssId, $base, $id);
    } else {
        $slug = (string) $actual['slug'];
    }

    _categorias_exigir_nombre_libre($db, $bssId, $nombre, $id);

    try {
        $stmt = $db->prepare(
            'UPDATE `categorias_producto`
                SET `padre_id` = ?, `nombre` = ?, `slug` = ?, `grupo` = ?,
                    `orden` = ?, `activo` = ?
              WHERE `id` = ? AND `bss_id` = ?'
        );
        $stmt->bind_param('isssiiii', $padreId, $nombre, $slug, $grupo, $orden, $activo, $id, $bssId);
        $stmt->execute();
        $stmt->close();
    } catch (mysqli_sql_exception $e) {
        if ((int) $e->getCode() === 1062) {
            throw new RuntimeException('Ya existe una categoría con ese nombre o slug en este negocio.');
        }
        throw new RuntimeException('No se pudo actualizar la categoría.');
    }

    return true;
}

/**
 * Elimina una categoría sin subcategorías ni productos asociados.
 *
 * @throws RuntimeException si tiene hijos o productos.
 */
function categorias_eliminar(mysqli $db, int $bssId, int $id): bool
{
    _categorias_exigir_negocio($bssId);
    if ($id <= 0) {
        throw new RuntimeException('La categoría no pertenece a este negocio.');
    }

    if (_categorias_fila($db, $bssId, $id) === null) {
        throw new RuntimeException('La categoría no pertenece a este negocio.');
    }

    if (_categorias_contar_hijos($db, $bssId, $id) > 0) {
        throw new RuntimeException('La categoría tiene subcategorías; muévelas o elimínalas antes de borrarla.');
    }

    if (_categorias_contar_productos($db, $id) > 0) {
        throw new RuntimeException('La categoría tiene productos asociados; no se puede eliminar.');
    }

    $stmt = $db->prepare('DELETE FROM `categorias_producto` WHERE `id` = ? AND `bss_id` = ?');
    $stmt->bind_param('ii', $id, $bssId);
    $stmt->execute();
    $stmt->close();

    return true;
}

/**
 * Reasigna `orden` según la posición de cada id en `$idsEnOrden`.
 *
 * Solo afecta a las categorías del negocio; los ids ajenos o inexistentes se
 * ignoran sin abortar. Las posiciones empiezan en 1.
 *
 * @param array<int, int|string> $idsEnOrden
 */
function categorias_reordenar(mysqli $db, int $bssId, array $idsEnOrden): bool
{
    _categorias_exigir_negocio($bssId);

    $db->begin_transaction();
    try {
        $stmt = $db->prepare(
            'UPDATE `categorias_producto` SET `orden` = ? WHERE `id` = ? AND `bss_id` = ?'
        );
        $posicion = 0;
        foreach ($idsEnOrden as $id) {
            $id = (int) $id;
            if ($id <= 0) {
                continue;
            }
            $posicion++;
            $stmt->bind_param('iii', $posicion, $id, $bssId);
            $stmt->execute();
        }
        $stmt->close();
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        throw new RuntimeException('No se pudo reordenar las categorías.');
    }

    return true;
}

/**
 * Genera un slug único dentro del negocio a partir de un nombre.
 *
 * Minúsculas, sin acentos, caracteres no alfanuméricos convertidos a guiones,
 * sin guiones repetidos ni en extremos. Si el slug ya existe se añade -2, -3…
 * `$excluirId` permite regenerar el slug de una categoría existente.
 */
function categorias_slug(mysqli $db, int $bssId, string $nombre, ?int $excluirId = null): string
{
    _categorias_exigir_negocio($bssId);

    $base = _categorias_slug_texto($nombre);
    if ($base === '') {
        $base = 'categoria';
    }

    return _categorias_slug_libre($db, $bssId, $base, $excluirId);
}

/* ============================================================================
 * Utilidades internas
 * ==========================================================================*/

function _categorias_exigir_negocio(int $bssId): void
{
    if ($bssId <= 0) {
        throw new RuntimeException('El negocio es obligatorio.');
    }
}

/**
 * @param array<string, mixed> $fila
 * @return array<string, mixed>
 */
function _categorias_normalizar_fila(array $fila): array
{
    $fila['id'] = (int) $fila['id'];
    $fila['bss_id'] = (int) $fila['bss_id'];
    $fila['padre_id'] = $fila['padre_id'] !== null ? (int) $fila['padre_id'] : null;
    $fila['orden'] = (int) $fila['orden'];
    $fila['activo'] = (int) $fila['activo'];
    $fila['producto_count'] = (int) ($fila['producto_count'] ?? 0);
    $fila['padre_nombre'] = isset($fila['padre_nombre']) ? (string) $fila['padre_nombre'] : null;

    return $fila;
}

/**
 * Construye recursivamente un nodo del árbol.
 *
 * @param array<int, array<string, mixed>> $porId
 * @param array<int, array<int, int>> $hijosDe
 * @param array<int, bool> $visitados
 * @return array<string, mixed>
 */
function _categorias_armar_nodo(int $id, array $porId, array $hijosDe, array &$visitados): array
{
    $visitados[$id] = true;
    $nodo = $porId[$id];
    $nodo['hijos'] = [];
    foreach ($hijosDe[$id] ?? [] as $hijoId) {
        if (isset($visitados[$hijoId])) {
            continue;
        }
        $nodo['hijos'][] = _categorias_armar_nodo($hijoId, $porId, $hijosDe, $visitados);
    }

    return $nodo;
}

/**
 * @return array<string, mixed>|null
 */
function _categorias_fila(mysqli $db, int $bssId, int $id): ?array
{
    $stmt = $db->prepare(
        'SELECT `id`, `bss_id`, `padre_id`, `nombre`, `slug`, `grupo`, `orden`, `activo`
         FROM `categorias_producto`
         WHERE `id` = ? AND `bss_id` = ?
         LIMIT 1'
    );
    $stmt->bind_param('ii', $id, $bssId);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $fila === null ? null : _categorias_normalizar_fila($fila);
}

function _categorias_contar_hijos(mysqli $db, int $bssId, int $id): int
{
    $stmt = $db->prepare(
        'SELECT COUNT(*) AS `total` FROM `categorias_producto`
         WHERE `bss_id` = ? AND `padre_id` = ?'
    );
    $stmt->bind_param('ii', $bssId, $id);
    $stmt->execute();
    $total = (int) $stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();

    return $total;
}

function _categorias_contar_productos(mysqli $db, int $id): int
{
    $stmt = $db->prepare(
        'SELECT COUNT(*) AS `total` FROM `productos`
         WHERE `categoria` = ?'
    );
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $total = (int) $stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();

    return $total;
}

function _categorias_nombre(mixed $valor): string
{
    $nombre = trim((string) ($valor ?? ''));
    if ($nombre === '') {
        throw new RuntimeException('El nombre de la categoría es obligatorio.');
    }
    if (mb_strlen($nombre) > 150) {
        throw new RuntimeException('El nombre de la categoría no puede superar los 150 caracteres.');
    }

    return $nombre;
}

function _categorias_grupo(mixed $valor): ?string
{
    if ($valor === null) {
        return null;
    }
    $grupo = trim((string) $valor);
    if ($grupo === '') {
        return null;
    }
    if (mb_strlen($grupo) > 100) {
        throw new RuntimeException('El grupo de la categoría no puede superar los 100 caracteres.');
    }

    return $grupo;
}

function _categorias_orden(mixed $valor): int
{
    if (is_int($valor)) {
        return $valor;
    }
    if (is_bool($valor)) {
        return $valor ? 1 : 0;
    }
    if (is_float($valor) && (float) (int) $valor === $valor) {
        return (int) $valor;
    }
    if (is_string($valor)) {
        $valor = trim($valor);
        if ($valor === '') {
            return 0;
        }
        if (preg_match('/^-?\d+$/', $valor) === 1) {
            return (int) $valor;
        }
    }

    throw new RuntimeException('El orden de la categoría debe ser un número entero.');
}

function _categorias_activo(mixed $valor): int
{
    if (is_bool($valor)) {
        return $valor ? 1 : 0;
    }
    if (is_string($valor)) {
        $valor = strtolower(trim($valor));
        if (in_array($valor, ['0', 'false', 'no', 'inactivo'], true)) {
            return 0;
        }

        return $valor === '' ? 0 : 1;
    }

    return empty($valor) ? 0 : 1;
}

function _categorias_padre_valor(mixed $valor): ?int
{
    if ($valor === null) {
        return null;
    }
    if (is_int($valor)) {
        return $valor > 0 ? $valor : null;
    }
    if (is_string($valor)) {
        $valor = trim($valor);
        if ($valor === '' || $valor === '0') {
            return null;
        }
        if (preg_match('/^\d+$/', $valor) !== 1) {
            throw new RuntimeException('La categoría padre indicada no es válida.');
        }

        $id = (int) $valor;

        return $id > 0 ? $id : null;
    }
    if (is_float($valor) && (float) (int) $valor === $valor) {
        return (int) $valor > 0 ? (int) $valor : null;
    }

    throw new RuntimeException('La categoría padre indicada no es válida.');
}

/**
 * Valida que el padre exista en el negocio y que la jerarquía resultante
 * respete el máximo de 3 niveles y no forme un ciclo.
 */
function _categorias_exigir_padre(mysqli $db, int $bssId, int $padreId, ?int $propioId): void
{
    if (_categorias_fila($db, $bssId, $padreId) === null) {
        throw new RuntimeException('La categoría padre no pertenece a este negocio.');
    }

    if ($propioId !== null) {
        if ($padreId === $propioId) {
            throw new RuntimeException('Una categoría no puede ser su propia categoría padre.');
        }
        if (_categorias_es_descendiente($db, $bssId, $padreId, $propioId)) {
            throw new RuntimeException('No se puede usar una subcategoría como padre: se formaría un ciclo.');
        }
    }

    $profundidad = _categorias_profundidad($db, $bssId, $padreId) + 1;
    if ($profundidad > 3) {
        throw new RuntimeException('La jerarquía de categorías no puede superar los 3 niveles.');
    }

    if ($propioId !== null) {
        $altura = _categorias_altura($db, $bssId, $propioId);
        if ($profundidad + $altura > 3) {
            throw new RuntimeException('El movimiento dejaría subcategorías por debajo del tercer nivel.');
        }
    }
}

/**
 * Nivel de una categoría dentro del negocio (raíz = 1).
 */
function _categorias_profundidad(mysqli $db, int $bssId, int $id): int
{
    $nivel = 0;
    $actual = $id;
    $vistos = [];

    while ($actual !== null && $actual > 0 && $nivel <= 100) {
        if (isset($vistos[$actual])) {
            break;
        }
        $vistos[$actual] = true;
        $nivel++;

        $fila = _categorias_fila($db, $bssId, $actual);
        if ($fila === null) {
            break;
        }
        $actual = $fila['padre_id'];
    }

    return $nivel;
}

/**
 * Altura del subárbol de una categoría (0 si no tiene descendientes).
 */
function _categorias_altura(mysqli $db, int $bssId, int $id): int
{
    $altura = 0;
    $nivel = [$id];
    $vistos = [$id => true];

    while ($nivel !== [] && $altura <= 100) {
        $siguiente = [];
        $stmt = $db->prepare(
            'SELECT `id` FROM `categorias_producto` WHERE `bss_id` = ? AND `padre_id` = ?'
        );
        foreach ($nivel as $padreId) {
            $stmt->bind_param('ii', $bssId, $padreId);
            $stmt->execute();
            $resultado = $stmt->get_result();
            $filas = $resultado->fetch_all(MYSQLI_ASSOC);
            $resultado->free();
            foreach ($filas as $fila) {
                $hijoId = (int) $fila['id'];
                if (!isset($vistos[$hijoId])) {
                    $vistos[$hijoId] = true;
                    $siguiente[] = $hijoId;
                }
            }
        }
        $stmt->close();

        if ($siguiente === []) {
            break;
        }
        $altura++;
        $nivel = $siguiente;
    }

    return $altura;
}

/**
 * Indica si `$posibleDescendiente` está por debajo de `$ancestro`.
 */
function _categorias_es_descendiente(
    mysqli $db,
    int $bssId,
    int $posibleDescendiente,
    int $ancestro
): bool {
    $actual = $posibleDescendiente;
    $vistos = [];

    while ($actual !== null && $actual > 0) {
        if ($actual === $ancestro) {
            return true;
        }
        if (isset($vistos[$actual])) {
            return false;
        }
        $vistos[$actual] = true;

        $fila = _categorias_fila($db, $bssId, $actual);
        if ($fila === null) {
            return false;
        }
        $actual = $fila['padre_id'];
    }

    return false;
}

/**
 * Comprueba que el nombre no esté usado por otra categoría del negocio.
 *
 * El índice heredado `uk_nombre_bss` compara sin distinguir mayúsculas ni
 * acentos; esta comprobación devuelve un mensaje claro antes de insertar.
 */
function _categorias_exigir_nombre_libre(mysqli $db, int $bssId, string $nombre, ?int $excluirId): void
{
    if ($excluirId === null) {
        $stmt = $db->prepare(
            'SELECT `id` FROM `categorias_producto` WHERE `bss_id` = ? AND `nombre` = ? LIMIT 1'
        );
        $stmt->bind_param('is', $bssId, $nombre);
    } else {
        $stmt = $db->prepare(
            'SELECT `id` FROM `categorias_producto`
             WHERE `bss_id` = ? AND `nombre` = ? AND `id` <> ? LIMIT 1'
        );
        $stmt->bind_param('isi', $bssId, $nombre, $excluirId);
    }
    $stmt->execute();
    $existe = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($existe !== null) {
        throw new RuntimeException('Ya existe una categoría con ese nombre en este negocio.');
    }
}

/**
 * Normaliza un texto a slug: minúsculas, sin acentos y con guiones simples.
 */
function _categorias_slug_texto(string $texto): string
{
    $texto = mb_strtolower(trim($texto), 'UTF-8');
    if ($texto === '') {
        return '';
    }

    $texto = strtr($texto, [
        'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'ã' => 'a', 'å' => 'a',
        'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
        'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'õ' => 'o',
        'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
        'ñ' => 'n', 'ç' => 'c',
    ]);
    $texto = preg_replace('/[^a-z0-9]+/', '-', $texto) ?? '';
    $texto = trim($texto, '-');

    return $texto;
}

/**
 * Devuelve un slug libre dentro del negocio, añadiendo -2, -3, etc.
 */
function _categorias_slug_libre(mysqli $db, int $bssId, string $base, ?int $excluirId): string
{
    $base = mb_substr($base, 0, 150);
    $base = trim($base, '-');
    if ($base === '') {
        $base = 'categoria';
    }

    $candidato = $base;
    $intento = 1;
    while (_categorias_slug_existe($db, $bssId, $candidato, $excluirId)) {
        $intento++;
        if ($intento > 9999) {
            throw new RuntimeException('No se pudo generar un slug único para la categoría.');
        }
        $sufijo = '-' . $intento;
        $recorte = mb_substr($base, 0, 150 - strlen($sufijo));
        $candidato = rtrim($recorte, '-') . $sufijo;
    }

    return $candidato;
}

function _categorias_slug_existe(mysqli $db, int $bssId, string $slug, ?int $excluirId): bool
{
    if ($excluirId === null) {
        $stmt = $db->prepare(
            'SELECT `id` FROM `categorias_producto` WHERE `bss_id` = ? AND `slug` = ? LIMIT 1'
        );
        $stmt->bind_param('is', $bssId, $slug);
    } else {
        $stmt = $db->prepare(
            'SELECT `id` FROM `categorias_producto`
             WHERE `bss_id` = ? AND `slug` = ? AND `id` <> ? LIMIT 1'
        );
        $stmt->bind_param('isi', $bssId, $slug, $excluirId);
    }
    $stmt->execute();
    $existe = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $existe !== null;
}
