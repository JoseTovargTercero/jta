<?php
/**
 * Núcleo CSRF de JTA.
 *
 * Requiere que la sesión ya esté iniciada (por ejemplo, tras incluir
 * configurar/session.php). Este archivo no inicia sesión ni envía cabeceras
 * al incluirse: solo responde cuando csrf_exigir() detecta un fallo en web.
 */

/**
 * Devuelve el token CSRF de la sesión.
 *
 * Si no existe o no es un string de 64 caracteres hexadecimales, genera uno
 * nuevo con random_bytes(32) y lo guarda en la sesión.
 */
function csrf_token(): string
{
    $token = $_SESSION['csrf_token'] ?? null;
    if (!is_string($token) || preg_match('/^[0-9a-f]{64}$/i', $token) !== 1) {
        $token = bin2hex(random_bytes(32));
        $_SESSION['csrf_token'] = $token;
    }
    return $token;
}

/**
 * Escapa un valor para incluirlo dentro de un atributo HTML.
 * Se mantiene como función propia para poder probar el escapado con comillas
 * aunque el token generado sea siempre hexadecimal.
 */
function csrf_escapar(string $valor): string
{
    return htmlspecialchars($valor, ENT_QUOTES, 'UTF-8');
}

/**
 * Devuelve el campo oculto listo para insertar en un formulario.
 */
function csrf_campo(): string
{
    return '<input type="hidden" name="csrf_token" value="' . csrf_escapar(csrf_token()) . '">';
}

/**
 * Busca el token enviado en la petición.
 *
 * Prioriza $_POST['csrf_token'] sobre la cabecera X-CSRF-Token
 * ($_SERVER['HTTP_X_CSRF_TOKEN']) y recorta los espacios de ambos.
 * Devuelve null cuando no hay token.
 */
function csrf_token_de_request(): ?string
{
    if (isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])) {
        $token = trim($_POST['csrf_token']);
        if ($token !== '') {
            return $token;
        }
    }

    if (isset($_SERVER['HTTP_X_CSRF_TOKEN']) && is_string($_SERVER['HTTP_X_CSRF_TOKEN'])) {
        $token = trim($_SERVER['HTTP_X_CSRF_TOKEN']);
        if ($token !== '') {
            return $token;
        }
    }

    return null;
}

/**
 * Comprueba un token contra el guardado en la sesión.
 *
 * No consume ni rota el token: validar varias veces el mismo token es válido.
 */
function csrf_validar(?string $token): bool
{
    if (!is_string($token) || $token === '') {
        return false;
    }

    $guardado = $_SESSION['csrf_token'] ?? null;
    if (!is_string($guardado) || $guardado === '') {
        return false;
    }

    return hash_equals($guardado, $token);
}

/**
 * Invalida el token actual y genera uno nuevo en la sesión.
 */
function csrf_rotar(): void
{
    unset($_SESSION['csrf_token']);
    csrf_token();
}

/**
 * Exige un token CSRF válido para continuar.
 *
 * - En CLI lanza RuntimeException (nunca termina el proceso de la suite).
 * - En web responde 419 con JSON (por defecto) o texto plano, y hace exit.
 */
function csrf_exigir(bool $json = true): void
{
    if (csrf_validar(csrf_token_de_request())) {
        return;
    }

    if (PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg') {
        throw new RuntimeException('CSRF inválido');
    }

    http_response_code(419);
    if ($json) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['ok' => false, 'msg' => 'CSRF inválido'], JSON_UNESCAPED_UNICODE);
    } else {
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'CSRF inválido';
    }
    exit;
}
