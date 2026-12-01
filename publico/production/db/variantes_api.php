<?php
/**
 * Endpoint JSON del módulo de variantes (talla/color) y su stock por sucursal.
 *
 * Contrato:
 *   - Sesión obligatoria; todo se filtra por el bss_id de la sesión.
 *   - Lectura: auth_exigir(..., 'catalogo', 'ver').
 *   - Crear/editar: 'catalogo.crear' / 'catalogo.editar'; eliminar:
 *     'catalogo.eliminar'; mover stock: 'stock.editar'.
 *   - Mutaciones: POST + CSRF + rastro en `auditoria`.
 *
 * Acciones:
 *   listar        (GET o POST)  variantes del producto + sucursales del negocio.
 *   guardar       (POST)        crea (id = 0) o actualiza (id > 0).
 *   eliminar      (POST)        borra o da de baja lógica según el historial.
 *   stock         (POST)        fija el stock de una variante en una sucursal.
 *   codigo_libre  (GET)         comprueba unicidad del código de barras.
 */

require_once('../../../configurar/configuracion.php');
require_once('../../../configurar/session.php');
require_once('../../../configurar/auth.php');
require_once('../../../configurar/csrf.php');
require_once('../../../configurar/auditoria.php');
require_once('../../../configurar/variantes_repo.php');
require_once('../../../configurar/api_json.php');

// configuracion.php silencia mysqli. Los repos distinguen duplicados por
// mysqli_sql_exception, así que el endpoint vuelve a activar el modo estricto.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

[$bss_id, $usuario_id] = api_sesion();

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$action = is_string($action) ? trim($action) : '';

try {
    switch ($action) {
        case 'listar':
            auth_exigir($conexion, $bss_id, $usuario_id, 'catalogo', 'ver');

            $datos = api_datos();
            $productoId = _variantes_api_entero($datos['producto_id'] ?? ($_GET['producto_id'] ?? 0));
            if ($productoId <= 0) {
                throw new RuntimeException('El producto es obligatorio.');
            }

            $variantes = variantes_listar($conexion, $bss_id, $productoId, false);

            api_json(true, 'Variantes cargadas.', [
                'variantes' => $variantes,
                'sucursales' => _variantes_api_sucursales($conexion, $bss_id),
            ]);
            break;

        case 'guardar':
            api_exigir_post();
            csrf_exigir();

            $datos = api_datos();
            $variacionId = _variantes_api_entero($datos['id'] ?? 0);
            if ($variacionId < 0) {
                throw new RuntimeException('Variación inválida.');
            }
            $limpio = _variantes_api_datos($datos);

            if ($variacionId === 0) {
                auth_exigir($conexion, $bss_id, $usuario_id, 'catalogo', 'crear');

                $productoId = _variantes_api_entero($datos['producto_id'] ?? 0);
                if ($productoId <= 0) {
                    throw new RuntimeException('El producto es obligatorio.');
                }

                $nuevoId = variantes_crear($conexion, $bss_id, $productoId, $limpio);
                $despues = variantes_obtener($conexion, $bss_id, $nuevoId);
                auditar(
                    $conexion,
                    'variante',
                    $nuevoId,
                    'crear',
                    null,
                    _variantes_api_snapshot($despues)
                );

                api_json(true, 'Variante creada.', ['id' => $nuevoId, 'variante' => $despues]);
            }

            auth_exigir($conexion, $bss_id, $usuario_id, 'catalogo', 'editar');

            $antes = variantes_obtener($conexion, $bss_id, $variacionId);
            if ($antes === null) {
                throw new RuntimeException('La variación no pertenece a este negocio.');
            }

            variantes_actualizar($conexion, $bss_id, $variacionId, $limpio);

            $despues = variantes_obtener($conexion, $bss_id, $variacionId);
            auditar(
                $conexion,
                'variante',
                $variacionId,
                'editar',
                _variantes_api_snapshot($antes),
                _variantes_api_snapshot($despues)
            );

            api_json(true, 'Variante actualizada.', ['id' => $variacionId, 'variante' => $despues]);
            break;

        case 'eliminar':
            api_exigir_post();
            auth_exigir($conexion, $bss_id, $usuario_id, 'catalogo', 'eliminar');
            csrf_exigir();

            $datos = api_datos();
            $variacionId = _variantes_api_entero($datos['id'] ?? ($datos['variacion_id'] ?? 0));
            if ($variacionId <= 0) {
                throw new RuntimeException('Variación inválida.');
            }

            $antes = variantes_obtener($conexion, $bss_id, $variacionId);
            if ($antes === null) {
                throw new RuntimeException('La variación no pertenece a este negocio.');
            }

            variantes_eliminar($conexion, $bss_id, $variacionId);

            // Si la fila sigue existiendo, el repositorio aplicó baja lógica.
            $sigue = variantes_obtener($conexion, $bss_id, $variacionId);
            $bajaLogica = $sigue !== null;

            auditar(
                $conexion,
                'variante',
                $variacionId,
                'eliminar',
                _variantes_api_snapshot($antes),
                $bajaLogica ? ['activo' => 0] : null
            );

            api_json(
                true,
                $bajaLogica ? 'Variante desactivada.' : 'Variante eliminada.',
                ['id' => $variacionId, 'baja_logica' => $bajaLogica, 'variante' => $sigue]
            );
            break;

        case 'stock':
            api_exigir_post();
            auth_exigir($conexion, $bss_id, $usuario_id, 'stock', 'editar');
            csrf_exigir();

            $datos = api_datos();
            $variacionId = _variantes_api_entero($datos['variacion_id'] ?? 0);
            $sucursalId = _variantes_api_entero($datos['sucursal_id'] ?? 0);
            if ($variacionId <= 0) {
                throw new RuntimeException('Variación inválida.');
            }
            if ($sucursalId <= 0) {
                throw new RuntimeException('La sucursal es obligatoria.');
            }

            $nuevoStock = _variantes_api_decimal($datos['stock'] ?? null);
            if ($nuevoStock === null) {
                throw new RuntimeException('El stock debe ser un número.');
            }
            if ($nuevoStock < 0) {
                throw new RuntimeException('El stock no puede ser negativo.');
            }

            $anterior = kardex_saldo_variante($conexion, $bss_id, $variacionId, $sucursalId);
            $movimiento = variantes_guardar_stock(
                $conexion,
                $bss_id,
                $variacionId,
                $sucursalId,
                $nuevoStock,
                $usuario_id
            );
            $despues = kardex_saldo_variante($conexion, $bss_id, $variacionId, $sucursalId);

            auditar(
                $conexion,
                'variante',
                $variacionId,
                'stock',
                ['sucursal_id' => $sucursalId, 'stock' => $anterior],
                ['sucursal_id' => $sucursalId, 'stock' => $despues]
            );

            api_json(true, 'Stock actualizado.', [
                'variacion_id' => $variacionId,
                'sucursal_id' => $sucursalId,
                'stock_anterior' => $anterior,
                'stock_nuevo' => $despues,
                'movimiento_id' => (int) ($movimiento['movimiento_id'] ?? 0),
            ]);
            break;

        case 'codigo_libre':
            auth_exigir($conexion, $bss_id, $usuario_id, 'catalogo', 'ver');

            $datos = api_datos();
            $codigoCrudo = $datos['codigo'] ?? ($_GET['codigo'] ?? '');
            $codigo = is_scalar($codigoCrudo) ? (string) $codigoCrudo : '';
            $excluir = _variantes_api_entero(
                $datos['excluir_variacion_id']
                    ?? ($datos['variacion_id'] ?? ($_GET['excluir_variacion_id'] ?? ($_GET['variacion_id'] ?? 0)))
            );

            $libre = variantes_codigo_libre(
                $conexion,
                $bss_id,
                $codigo,
                $excluir > 0 ? $excluir : null
            );

            api_json(true, $libre ? 'Código disponible.' : 'Código en uso.', [
                'libre' => $libre,
                'codigo' => trim($codigo),
            ]);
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
}

/* ============================================================================
 * Utilidades internas
 * ==========================================================================*/

/**
 * Convierte un dato de formulario en entero (0 si no es válido).
 */
function _variantes_api_entero(mixed $valor): int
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
 * Convierte un dato de formulario en decimal, o null si no es numérico.
 */
function _variantes_api_decimal(mixed $valor): ?float
{
    if (is_int($valor) || is_float($valor)) {
        $numero = (float) $valor;
    } elseif (is_string($valor)) {
        $texto = trim(str_replace(',', '.', $valor));
        if ($texto === '' || !is_numeric($texto)) {
            return null;
        }
        $numero = (float) $texto;
    } else {
        return null;
    }

    return is_finite($numero) ? $numero : null;
}

/**
 * Normaliza un valor de formulario a 0/1.
 */
function _variantes_api_activo(mixed $valor): int
{
    if (is_bool($valor)) {
        return $valor ? 1 : 0;
    }
    if (is_int($valor) || is_float($valor)) {
        return (int) $valor === 0 ? 0 : 1;
    }
    if (is_string($valor)) {
        $texto = strtolower(trim($valor));
        return in_array($texto, ['0', 'no', 'false', 'inactivo', 'off'], true) ? 0 : 1;
    }

    return 1;
}

/**
 * Extrae solo los campos de variante que entiende el repositorio.
 *
 * @param array<string, mixed> $datos
 * @return array<string, mixed>
 */
function _variantes_api_datos(array $datos): array
{
    $limpio = [];

    foreach (['talla', 'color', 'codigo_barras', 'foto_url'] as $campo) {
        if (!array_key_exists($campo, $datos)) {
            continue;
        }
        $valor = $datos[$campo];
        if ($valor === null || is_scalar($valor)) {
            $limpio[$campo] = $valor;
        }
    }

    foreach (['precio_ajuste', 'stock_minimo'] as $campo) {
        if (!array_key_exists($campo, $datos)) {
            continue;
        }
        $valor = $datos[$campo];
        if ($valor === null || is_scalar($valor)) {
            $limpio[$campo] = $valor;
        }
    }

    if (array_key_exists('activo', $datos)) {
        $limpio['activo'] = _variantes_api_activo($datos['activo']);
    }

    return $limpio;
}

/**
 * Instantánea auditable de una variante (sin datos de sesión ni CSRF).
 *
 * @param array<string, mixed>|null $fila
 * @return array<string, mixed>|null
 */
function _variantes_api_snapshot(?array $fila): ?array
{
    if ($fila === null) {
        return null;
    }

    return [
        'id' => (int) $fila['id'],
        'producto_id' => (int) $fila['producto_id'],
        'talla' => $fila['talla'],
        'color' => $fila['color'],
        'codigo_barras' => $fila['codigo_barras'],
        'precio_ajuste' => (float) $fila['precio_ajuste'],
        'stock_minimo' => $fila['stock_minimo'] === null ? null : (float) $fila['stock_minimo'],
        'activo' => (int) $fila['activo'],
        'foto_url' => $fila['foto_url'],
    ];
}

/**
 * Sucursales del negocio para los selectores de stock.
 *
 * @return array<int, array<string, mixed>>
 */
function _variantes_api_sucursales(mysqli $db, int $bssId): array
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

    $sucursales = [];
    foreach ($filas as $fila) {
        $sucursales[] = [
            'id' => (int) $fila['id'],
            'nombre' => (string) $fila['nombre'],
            'principal' => (int) $fila['principal'],
        ];
    }

    return $sucursales;
}
