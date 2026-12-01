<?php
/**
 * Endpoint JSON del módulo de transferencias de stock.
 *
 * Contrato:
 *   - Sesión obligatoria; todo se filtra por el bss_id de la sesión.
 *   - Lectura: auth_exigir(..., 'stock', 'ver').
 *   - Mutaciones: POST + auth_exigir(..., 'stock', 'transferir') + csrf_exigir().
 *   - Toda mutación deja rastro en `auditoria` como entidad 'transferencia'.
 *
 * Acciones:
 *   listar           (GET o POST)  lista transferencias con filtros.
 *   obtener          (GET o POST)  cabecera + ítems de una transferencia.
 *   buscar_productos (GET)         hasta 20 productos del negocio.
 *   variantes        (GET)         variantes activas de un producto.
 *   crear            (POST)        crea una transferencia SOLICITADA.
 *   aprobar          (POST)        pasa de SOLICITADA a APROBADA.
 *   recibir          (POST)        mueve stock y pasa a RECIBIDA.
 *   anular           (POST)        pasa a ANULADA sin revertir stock.
 */

require_once('../../../configurar/configuracion.php');
require_once('../../../configurar/session.php');
require_once('../../../configurar/auth.php');
require_once('../../../configurar/csrf.php');
require_once('../../../configurar/auditoria.php');
require_once('../../../configurar/transferencias_repo.php');
require_once('../../../configurar/api_json.php');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

[$bss_id, $usuario_id] = api_sesion();

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$action = is_string($action) ? trim($action) : '';

// Une GET con POST/cuerpo JSON. POST tiene prioridad.
$datos = array_merge(is_array($_GET) ? $_GET : [], api_datos());

try {
    switch ($action) {
        case 'listar':
            auth_exigir($conexion, $bss_id, $usuario_id, 'stock', 'ver');

            $origen = _transferencias_api_entero($datos['origen'] ?? $datos['origen_sucursal_id'] ?? 0);
            $destino = _transferencias_api_entero($datos['destino'] ?? $datos['destino_sucursal_id'] ?? 0);

            $filtros = [
                'estado' => _transferencias_api_texto($datos['estado'] ?? '', 20),
                'origen_sucursal_id' => $origen,
                'destino_sucursal_id' => $destino,
                'q' => _transferencias_api_texto($datos['q'] ?? '', 255),
            ];

            $filas = transferencias_listar($conexion, $bss_id, $filtros);

            api_json(true, 'Transferencias cargadas.', ['filas' => $filas]);
            break;

        case 'obtener':
            auth_exigir($conexion, $bss_id, $usuario_id, 'stock', 'ver');

            $id = _transferencias_api_entero($datos['id'] ?? 0);
            if ($id <= 0) {
                throw new RuntimeException('Transferencia inválida.');
            }

            $transferencia = transferencias_obtener($conexion, $bss_id, $id);
            if ($transferencia === null) {
                throw new RuntimeException('La transferencia no existe en este negocio.');
            }

            api_json(true, 'Transferencia cargada.', ['transferencia' => $transferencia]);
            break;

        case 'buscar_productos':
            _transferencias_api_exigir_get();
            auth_exigir($conexion, $bss_id, $usuario_id, 'stock', 'ver');

            $q = _transferencias_api_texto($datos['q'] ?? '', 100);
            if ($q === '') {
                api_json(true, 'Escribe para buscar productos.', ['productos' => []]);
            }

            $patron = '%' . $q . '%';
            $stmt = $conexion->prepare(
                'SELECT `id`, `nombre`, `codigo_barras`
                 FROM `productos`
                 WHERE `bss_id` = ?
                   AND (`nombre` LIKE ? OR `codigo_barras` LIKE ?)
                 ORDER BY `nombre` ASC
                 LIMIT 20'
            );
            $stmt->bind_param('iss', $bss_id, $patron, $patron);
            $stmt->execute();
            $productos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            foreach ($productos as $indice => $producto) {
                $productos[$indice]['id'] = (int) $producto['id'];
                $productos[$indice]['nombre'] = (string) $producto['nombre'];
                $productos[$indice]['codigo_barras'] = $producto['codigo_barras'] !== null
                    ? (string) $producto['codigo_barras']
                    : null;
            }

            api_json(true, 'Productos encontrados.', ['productos' => $productos]);
            break;

        case 'variantes':
            _transferencias_api_exigir_get();
            auth_exigir($conexion, $bss_id, $usuario_id, 'stock', 'ver');

            $productoId = _transferencias_api_entero($datos['producto_id'] ?? 0);
            if ($productoId <= 0) {
                throw new RuntimeException('Producto inválido.');
            }

            $stmt = $conexion->prepare(
                'SELECT `id`, `talla`, `color`, `codigo_barras`
                 FROM `producto_variaciones`
                 WHERE `producto_id` = ? AND `bss_id` = ? AND `activo` = 1
                 ORDER BY `talla` ASC, `color` ASC, `id` ASC'
            );
            $stmt->bind_param('ii', $productoId, $bss_id);
            $stmt->execute();
            $variantes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            foreach ($variantes as $indice => $variante) {
                $variantes[$indice]['id'] = (int) $variante['id'];
                $variantes[$indice]['talla'] = $variante['talla'] !== null ? (string) $variante['talla'] : null;
                $variantes[$indice]['color'] = $variante['color'] !== null ? (string) $variante['color'] : null;
                $variantes[$indice]['codigo_barras'] = $variante['codigo_barras'] !== null
                    ? (string) $variante['codigo_barras']
                    : null;
            }

            api_json(true, 'Variantes cargadas.', ['variantes' => $variantes]);
            break;

        case 'crear':
            api_exigir_post();
            auth_exigir($conexion, $bss_id, $usuario_id, 'stock', 'transferir');
            csrf_exigir();

            $origen = _transferencias_api_entero($datos['origen'] ?? $datos['origen_sucursal_id'] ?? 0);
            $destino = _transferencias_api_entero($datos['destino'] ?? $datos['destino_sucursal_id'] ?? 0);
            $notas = _transferencias_api_texto($datos['notas'] ?? '', 255);
            $items = _transferencias_api_items($datos['items'] ?? []);

            $id = transferencias_crear(
                $conexion,
                $bss_id,
                $origen,
                $destino,
                $items,
                $usuario_id,
                $notas
            );

            $transferencia = transferencias_obtener($conexion, $bss_id, $id);
            auditar(
                $conexion,
                'transferencia',
                $id,
                'crear',
                null,
                $transferencia,
                ['bss_id' => $bss_id, 'usuario_id' => $usuario_id]
            );

            api_json(true, 'Transferencia creada.', ['id' => $id, 'transferencia' => $transferencia]);
            break;

        case 'aprobar':
        case 'recibir':
        case 'anular':
            api_exigir_post();
            auth_exigir($conexion, $bss_id, $usuario_id, 'stock', 'transferir');
            csrf_exigir();

            $id = _transferencias_api_entero($datos['id'] ?? 0);
            if ($id <= 0) {
                throw new RuntimeException('Transferencia inválida.');
            }

            $antes = transferencias_obtener($conexion, $bss_id, $id);
            if ($antes === null) {
                throw new RuntimeException('La transferencia no existe en este negocio.');
            }

            if ($action === 'aprobar') {
                transferencias_aprobar($conexion, $bss_id, $id, $usuario_id);
                $mensaje = 'Transferencia aprobada.';
            } elseif ($action === 'recibir') {
                transferencias_recibir($conexion, $bss_id, $id, $usuario_id);
                $mensaje = 'Transferencia recibida y stock actualizado.';
            } else {
                transferencias_anular($conexion, $bss_id, $id, $usuario_id);
                $mensaje = 'Transferencia anulada.';
            }

            $despues = transferencias_obtener($conexion, $bss_id, $id);
            if ($despues !== null && $antes['estado'] !== $despues['estado']) {
                auditar(
                    $conexion,
                    'transferencia',
                    $id,
                    $action,
                    ['estado' => $antes['estado']],
                    ['estado' => $despues['estado']],
                    ['bss_id' => $bss_id, 'usuario_id' => $usuario_id]
                );
            }

            api_json(true, $mensaje, ['id' => $id, 'transferencia' => $despues]);
            break;

        default:
            api_json(false, 'Acción no válida.', null, 400);
    }
} catch (mysqli_sql_exception $e) {
    api_json(
        false,
        $e->getMessage() !== '' ? $e->getMessage() : 'No se pudo completar la operación.',
        null,
        422
    );
} catch (RuntimeException $e) {
    api_json(
        false,
        $e->getMessage() !== '' ? $e->getMessage() : 'No se pudo completar la operación.',
        null,
        422
    );
} catch (Throwable $e) {
    api_json(false, 'No se pudo completar la operación.', null, 500);
}

/* ============================================================================
 * Utilidades internas
 * ==========================================================================*/

/**
 * Exige GET para las acciones de solo lectura del buscador.
 */
function _transferencias_api_exigir_get(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        api_json(false, 'Método no permitido', null, 405);
    }
}

/**
 * Convierte un valor escalar en entero o devuelve 0.
 */
function _transferencias_api_entero(mixed $valor): int
{
    if (is_int($valor)) {
        return $valor;
    }
    if (is_float($valor)) {
        return (int) $valor;
    }
    if (is_string($valor) && preg_match('/^-?\d+$/', trim($valor)) === 1) {
        return (int) trim($valor);
    }

    return 0;
}

/**
 * Convierte un valor escalar en texto recortado.
 */
function _transferencias_api_texto(mixed $valor, int $maximo): string
{
    if (!is_scalar($valor)) {
        return '';
    }

    $texto = trim((string) $valor);

    return mb_strlen($texto) > $maximo ? mb_substr($texto, 0, $maximo) : $texto;
}

/**
 * Normaliza la lista de ítems recibida como JSON o como arreglo.
 *
 * @return array<int, array{producto_id: int, variacion_id: int, cantidad: float|null}>
 */
function _transferencias_api_items(mixed $crudo): array
{
    if (is_string($crudo)) {
        $decodificado = json_decode($crudo, true);
        if (!is_array($decodificado)) {
            throw new RuntimeException('Los ítems de la transferencia no son válidos.');
        }
        $crudo = $decodificado;
    }

    if (!is_array($crudo)) {
        throw new RuntimeException('La transferencia debe tener al menos un ítem.');
    }

    $items = [];
    foreach ($crudo as $item) {
        if (!is_array($item)) {
            throw new RuntimeException('Cada ítem de la transferencia debe ser válido.');
        }

        $items[] = [
            'producto_id' => _transferencias_api_entero($item['producto_id'] ?? 0),
            'variacion_id' => _transferencias_api_entero($item['variacion_id'] ?? 0),
            'cantidad' => _transferencias_api_numero($item['cantidad'] ?? null),
        ];
    }

    return $items;
}

/**
 * Convierte un valor escalar en número o null.
 */
function _transferencias_api_numero(mixed $valor): ?float
{
    if (is_int($valor) || is_float($valor)) {
        return (float) $valor;
    }
    if (is_string($valor)) {
        $valor = trim(str_replace(',', '.', $valor));
        if ($valor !== '' && is_numeric($valor)) {
            return (float) $valor;
        }
    }

    return null;
}
