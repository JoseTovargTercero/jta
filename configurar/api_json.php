<?php
/**
 * Utilidades compartidas de los endpoints JSON del panel.
 *
 * Formato de respuesta uniforme:
 *   { "ok": true|false, "msg": "texto", "data": <opcional> }
 *
 * Los endpoints deben usar FormData o application/x-www-form-urlencoded para
 * que el token CSRF llegue en $_POST['csrf_token'].
 */

/**
 * Responde en JSON y termina la petición.
 */
function api_json(bool $ok, string $msg = '', mixed $data = null, int $codigo = 200): void
{
    http_response_code($codigo);
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }

    $respuesta = ['ok' => $ok, 'msg' => $msg];
    if ($data !== null) {
        $respuesta['data'] = $data;
    }

    echo json_encode($respuesta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Datos de la petición: $_POST más el cuerpo JSON si lo hubiera.
 *
 * @return array<string, mixed>
 */
function api_datos(): array
{
    $datos = is_array($_POST) ? $_POST : [];

    $tipo = (string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '');
    if (stripos($tipo, 'application/json') !== false) {
        $crudo = file_get_contents('php://input');
        if (is_string($crudo) && $crudo !== '') {
            $json = json_decode($crudo, true);
            if (is_array($json)) {
                $datos = array_merge($datos, $json);
            }
        }
    }

    return $datos;
}

/**
 * Exige sesión de panel y devuelve [bss_id, usuario_id].
 *
 * @return array{0: int, 1: int}
 */
function api_sesion(): array
{
    $bssId = (int) ($_SESSION['bss_id'] ?? 0);
    $usuarioId = (int) ($_SESSION['id'] ?? 0);

    if ($bssId <= 0 || $usuarioId <= 0) {
        api_json(false, 'Sesión no válida', null, 403);
    }

    return [$bssId, $usuarioId];
}

/**
 * Exige que la petición sea POST (las mutaciones no se hacen por GET).
 */
function api_exigir_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        api_json(false, 'Método no permitido', null, 405);
    }
}
