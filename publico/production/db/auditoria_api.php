<?php
/**
 * API de consulta de auditoría (solo lectura).
 *
 * Acción única: listar (GET o POST).
 * Devuelve data.filas, data.total, data.pagina, data.paginas y data.por_pagina.
 * No existe ninguna ruta de escritura, exportación ni borrado.
 */

require_once('../../../configurar/configuracion.php');
require_once('../../../configurar/session.php');
require_once('../../../configurar/auth.php');
require_once('../../../configurar/auditoria.php');
require_once('../../../configurar/api_json.php');

$conexion->set_charset('utf8mb4');

[$bss_id, $usuario_id] = api_sesion();
$action = (string) ($_POST['action'] ?? $_GET['action'] ?? '');

try {
    if ($action !== 'listar') {
        api_json(false, 'Acción no válida.', null, 400);
    }

    // La auditoría es solo lectura: se exige el permiso antes de consultar.
    auth_exigir($conexion, $bss_id, $usuario_id, 'auditoria', 'ver');

    // Los filtros pueden venir por POST (FormData) o por query string.
    $entrada = array_merge($_GET, api_datos());

    $leerTexto = static function (array $origen, string $clave, int $maximo): string {
        if (!array_key_exists($clave, $origen)) {
            return '';
        }
        $valor = $origen[$clave];
        if (is_int($valor) || is_float($valor)) {
            $valor = (string) $valor;
        }
        if (!is_string($valor)) {
            return '';
        }
        $valor = trim($valor);
        if ($valor === '') {
            return '';
        }
        return (string) (auditoria_recortar($valor, $maximo) ?? '');
    };

    $filtros = [];

    $entidad = $leerTexto($entrada, 'entidad', 60);
    if ($entidad !== '') {
        $filtros['entidad'] = $entidad;
    }

    $accion = $leerTexto($entrada, 'accion', 30);
    if ($accion !== '') {
        $filtros['accion'] = $accion;
    }

    $usuarioFiltro = auditoria_entero($entrada['usuario_id'] ?? null);
    if ($usuarioFiltro !== null && $usuarioFiltro > 0) {
        $filtros['usuario_id'] = $usuarioFiltro;
    }

    foreach (['desde', 'hasta'] as $clave) {
        $valor = $leerTexto($entrada, $clave, 32);
        if ($valor !== '' && auditoria_fecha_valida($valor)) {
            $filtros[$clave] = $valor;
        }
    }

    $busqueda = $leerTexto($entrada, 'q', 100);
    if ($busqueda !== '') {
        $filtros['q'] = $busqueda;
    }

    $pagina = 1;
    if (isset($entrada['pagina']) && (is_string($entrada['pagina']) || is_int($entrada['pagina']))) {
        $pagina = (int) $entrada['pagina'];
    }
    $pagina = max(1, $pagina);

    $porPagina = 50;
    $total = auditoria_contar($conexion, $bss_id, $filtros);
    $paginas = (int) ceil($total / $porPagina);
    if ($paginas < 1) {
        $paginas = 1;
    }
    if ($pagina > $paginas) {
        $pagina = $paginas;
    }
    $offset = ($pagina - 1) * $porPagina;

    $filas = auditoria_listar($conexion, $bss_id, $filtros, $porPagina, $offset);

    $salida = [];
    foreach ($filas as $fila) {
        $salida[] = [
            'id' => (int) $fila['id'],
            'usuario_id' => $fila['usuario_id'] === null ? null : (int) $fila['usuario_id'],
            'accion' => (string) $fila['accion'],
            'entidad' => (string) $fila['entidad'],
            'entidad_id' => $fila['entidad_id'] === null ? null : (int) $fila['entidad_id'],
            'antes' => $fila['antes'],
            'despues' => $fila['despues'],
            'ip' => $fila['ip'],
            'user_agent' => $fila['user_agent'],
            'created_at' => (string) $fila['created_at'],
        ];
    }

    api_json(true, '', [
        'filas' => $salida,
        'total' => $total,
        'pagina' => $pagina,
        'paginas' => $paginas,
        'por_pagina' => $porPagina,
    ]);
} catch (Throwable $e) {
    error_log('auditoria_api: ' . $e->getMessage());
    api_json(false, 'No se pudo completar la solicitud.', null, 500);
}
