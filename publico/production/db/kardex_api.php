<?php
/**
 * Endpoint JSON del kardex y del cuadre de inventario (solo lectura).
 *
 * Acciones:
 *   listar (GET o POST)  Movimientos paginados de 50 en 50.
 *   cuadre (GET o POST)  Comparación de stock contra el kardex de una sucursal.
 *
 * Todo se filtra por el bss_id de la sesión y exige 'stock.ver'. No hay
 * escrituras ni CSRF.
 */

require_once('../../../configurar/configuracion.php');
require_once('../../../configurar/session.php');
require_once('../../../configurar/auth.php');
require_once('../../../configurar/inventario_repo.php');
require_once('../../../configurar/api_json.php');

$conexion->set_charset('utf8mb4');

[$bss_id, $usuario_id] = api_sesion();

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$action = is_string($action) ? trim($action) : '';

try {
    if (!in_array($action, ['listar', 'cuadre'], true)) {
        api_json(false, 'Acción no válida.', null, 400);
    }

    auth_exigir($conexion, $bss_id, $usuario_id, 'stock', 'ver');

    $entrada = array_merge($_GET, api_datos());
    $invalido = false;

    if ($action === 'listar') {
        $filtros = [];

        $productoId = _kardex_api_entero_positivo($entrada['producto_id'] ?? null, $invalido);
        if ($productoId !== null) {
            $filtros['producto_id'] = $productoId;
        }

        $variacionId = _kardex_api_entero_positivo($entrada['variacion_id'] ?? null, $invalido);
        if ($variacionId !== null) {
            $filtros['variacion_id'] = $variacionId;
        }

        $sucursalId = _kardex_api_entero_positivo($entrada['sucursal_id'] ?? null, $invalido);
        if ($sucursalId !== null) {
            $filtros['sucursal_id'] = $sucursalId;
        }

        $tipo = _kardex_api_tipo($entrada['tipo'] ?? null, $invalido);
        if ($tipo !== '') {
            $filtros['tipo'] = $tipo;
        }

        $desde = _kardex_api_fecha($entrada['desde'] ?? null, $invalido);
        if ($desde !== '') {
            $filtros['desde'] = $desde;
        }

        $hasta = _kardex_api_fecha($entrada['hasta'] ?? null, $invalido);
        if ($hasta !== '') {
            $filtros['hasta'] = $hasta;
        }

        $referenciaTipo = _kardex_api_texto($entrada['referencia_tipo'] ?? null, 30);
        $referenciaId = _kardex_api_entero_positivo($entrada['referencia_id'] ?? null, $invalido);

        // Campo único de la pantalla: si es numérico filtra por id; si no, por tipo.
        $referencia = _kardex_api_texto($entrada['referencia'] ?? null, 30);
        if ($referencia !== '') {
            if (ctype_digit($referencia)) {
                $referenciaId = (int) $referencia;
            } else {
                $referenciaTipo = $referencia;
            }
        }

        if ($referenciaTipo !== '') {
            $filtros['referencia_tipo'] = $referenciaTipo;
        }
        if ($referenciaId !== null && $referenciaId > 0) {
            $filtros['referencia_id'] = $referenciaId;
        }

        $q = _kardex_api_texto($entrada['q'] ?? null, 100);
        if ($q !== '') {
            $filtros['q'] = $q;
        }

        if ($invalido) {
            api_json(false, 'Datos de filtro no válidos.', null, 422);
        }

        $pagina = 1;
        if (isset($entrada['pagina'])) {
            $crudo = $entrada['pagina'];
            if (is_int($crudo)) {
                $pagina = $crudo;
            } elseif (is_string($crudo) && ctype_digit(trim($crudo))) {
                $pagina = (int) trim($crudo);
            }
        }
        $pagina = max(1, $pagina);

        $porPagina = 50;
        $total = inventario_kardex_contar($conexion, $bss_id, $filtros);
        $paginas = (int) ceil($total / $porPagina);
        if ($paginas < 1) {
            $paginas = 1;
        }
        if ($pagina > $paginas) {
            $pagina = $paginas;
        }

        $filas = inventario_kardex_listar(
            $conexion,
            $bss_id,
            $filtros,
            $porPagina,
            ($pagina - 1) * $porPagina
        );

        api_json(true, 'Kardex cargado.', [
            'filas' => $filas,
            'total' => $total,
            'pagina' => $pagina,
            'paginas' => $paginas,
            'por_pagina' => $porPagina,
        ]);
    }

    // Acción cuadre.
    $sucursalId = _kardex_api_entero_positivo($entrada['sucursal_id'] ?? null, $invalido, true);
    if ($invalido || $sucursalId === null || $sucursalId <= 0) {
        api_json(false, 'La sucursal es obligatoria para el cuadre.', null, 422);
    }

    $cuadre = inventario_cuadre($conexion, $bss_id, $sucursalId);

    api_json(true, 'Cuadre calculado.', [
        'filas' => $cuadre['filas'],
        'resumen' => $cuadre['resumen'],
    ]);
} catch (RuntimeException $e) {
    api_json(
        false,
        $e->getMessage() !== '' ? $e->getMessage() : 'No se pudo consultar el kardex.',
        null,
        422
    );
} catch (Throwable $e) {
    error_log('kardex_api: ' . $e->getMessage());
    api_json(false, 'No se pudo consultar el kardex.', null, 500);
}

/* ============================================================================
 * Utilidades internas
 * ==========================================================================*/

/**
 * Lee un entero positivo. Marca $invalido cuando el valor no es válido.
 */
function _kardex_api_entero_positivo(
    mixed $valor,
    bool &$invalido,
    bool $obligatorio = false
): ?int {
    if ($valor === null) {
        if ($obligatorio) {
            $invalido = true;
        }

        return null;
    }

    if (is_int($valor)) {
        if ($valor > 0) {
            return $valor;
        }
        $invalido = true;

        return null;
    }

    if (is_string($valor)) {
        $texto = trim($valor);
        if ($texto === '') {
            if ($obligatorio) {
                $invalido = true;
            }

            return null;
        }
        if (ctype_digit($texto)) {
            $numero = (int) $texto;
            if ($numero > 0) {
                return $numero;
            }
        }
        $invalido = true;

        return null;
    }

    $invalido = true;

    return null;
}

/**
 * Valida una fecha Y-m-d. Devuelve cadena vacía si no se envió.
 */
function _kardex_api_fecha(mixed $valor, bool &$invalido): string
{
    if ($valor === null) {
        return '';
    }
    if (!is_string($valor)) {
        $invalido = true;

        return '';
    }
    $fecha = trim($valor);
    if ($fecha === '') {
        return '';
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha, $partes) !== 1) {
        $invalido = true;

        return '';
    }
    if (!checkdate((int) $partes[2], (int) $partes[3], (int) $partes[1])) {
        $invalido = true;

        return '';
    }

    return $fecha;
}

/**
 * Valida un tipo de movimiento del kardex. Cadena vacía = sin filtro.
 */
function _kardex_api_tipo(mixed $valor, bool &$invalido): string
{
    if ($valor === null) {
        return '';
    }
    if (!is_string($valor)) {
        $invalido = true;

        return '';
    }
    $tipo = strtoupper(trim($valor));
    if ($tipo === '') {
        return '';
    }
    if (!in_array($tipo, kardex_tipos(), true)) {
        $invalido = true;

        return '';
    }

    return $tipo;
}

/**
 * Lee un texto de filtro, recortado y limitado a la longitud indicada.
 */
function _kardex_api_texto(mixed $valor, int $maximo): string
{
    if (!is_string($valor) && !is_int($valor) && !is_float($valor)) {
        return '';
    }
    $texto = trim((string) $valor);
    if ($texto === '') {
        return '';
    }

    return mb_substr($texto, 0, $maximo);
}
