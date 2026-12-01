<?php
/**
 * Pruebas unitarias del núcleo CSRF (configurar/csrf.php).
 *
 * No requieren base de datos: simulan la sesión y la petición con el arnés.
 */

require_once JTA_ROOT . '/configurar/csrf.php';

/**
 * Deja sesión, POST y cabecera CSRF en un estado limpio.
 */
function csrf_test_limpiar(): void
{
    test_session();
    unset($_SERVER['HTTP_X_CSRF_TOKEN']);
}

test('csrf: genera un token de 64 caracteres hexadecimales', function (): void {
    csrf_test_limpiar();

    $token = csrf_token();

    assert_same(1, preg_match('/^[0-9a-f]{64}$/', $token), 'el token debe ser 64 hex en minúsculas');
    assert_same($token, $_SESSION['csrf_token'] ?? null, 'el token debe quedar guardado en la sesión');
});

test('csrf: el token es estable entre llamadas', function (): void {
    csrf_test_limpiar();

    $primero = csrf_token();
    $segundo = csrf_token();

    assert_same($primero, $segundo, 'dos llamadas deben devolver el mismo token');
    assert_same($primero, $_SESSION['csrf_token'] ?? null, 'la sesión no debe cambiar entre llamadas');
});

test('csrf: valida el token correcto', function (): void {
    csrf_test_limpiar();

    $token = csrf_token();

    assert_true(csrf_validar($token), 'el token de la sesión debe ser válido');
});

test('csrf: rechaza null, cadena vacía y token distinto', function (): void {
    csrf_test_limpiar();

    $token = csrf_token();

    assert_false(csrf_validar(null), 'null no es válido');
    assert_false(csrf_validar(''), 'la cadena vacía no es válida');
    assert_false(csrf_validar(str_repeat('0', 64)), 'un token distinto no es válido');
    assert_false(csrf_validar($token . 'x'), 'un token con un carácter extra no es válido');
});

test('csrf: rechaza cuando no hay token en la sesión', function (): void {
    csrf_test_limpiar();

    assert_false(csrf_validar(str_repeat('a', 64)), 'sin token en sesión nada es válido');
    assert_false(csrf_validar(null), 'sin token en sesión null no es válido');
    assert_false(isset($_SESSION['csrf_token']), 'validar no debe crear token en la sesión');
});

test('csrf: validar no consume ni rota el token', function (): void {
    csrf_test_limpiar();

    $token = csrf_token();

    assert_true(csrf_validar($token));
    assert_false(csrf_validar(str_repeat('f', 64)));
    assert_true(csrf_validar($token), 'un fallo de validación no debe invalidar el token');
    assert_same($token, $_SESSION['csrf_token'] ?? null, 'la sesión debe conservar el mismo token');
});

test('csrf: obtiene el token desde $_POST', function (): void {
    csrf_test_limpiar();

    $token = csrf_token();
    $_POST['csrf_token'] = $token;

    assert_same($token, csrf_token_de_request(), 'debe leer $_POST');
    assert_true(csrf_validar(csrf_token_de_request()), 'el token de $_POST debe validar');
});

test('csrf: obtiene el token desde la cabecera X-CSRF-Token', function (): void {
    csrf_test_limpiar();

    $token = csrf_token();
    $_SERVER['HTTP_X_CSRF_TOKEN'] = $token;

    assert_same($token, csrf_token_de_request(), 'debe leer la cabecera');
    assert_true(csrf_validar(csrf_token_de_request()), 'el token de la cabecera debe validar');
});

test('csrf: $_POST tiene prioridad sobre la cabecera', function (): void {
    csrf_test_limpiar();

    $desdePost = str_repeat('a', 64);
    $desdeCabecera = str_repeat('b', 64);
    $_POST['csrf_token'] = $desdePost;
    $_SERVER['HTTP_X_CSRF_TOKEN'] = $desdeCabecera;

    assert_same($desdePost, csrf_token_de_request(), 'debe ganar $_POST sobre la cabecera');
});

test('csrf: recorta espacios del token recibido', function (): void {
    csrf_test_limpiar();

    $token = csrf_token();
    $_POST['csrf_token'] = "  \t" . $token . " \n";
    assert_same($token, csrf_token_de_request(), '$_POST debe recortarse');

    csrf_test_limpiar();
    $_SERVER['HTTP_X_CSRF_TOKEN'] = '  ' . $token . '  ';
    assert_same($token, csrf_token_de_request(), 'la cabecera debe recortarse');
});

test('csrf: sin token en la petición devuelve null', function (): void {
    csrf_test_limpiar();

    assert_null(csrf_token_de_request(), 'sin $_POST ni cabecera debe devolver null');

    $_POST['csrf_token'] = '   ';
    assert_null(csrf_token_de_request(), 'un $_POST vacío no cuenta como token');
});

test('csrf: csrf_campo genera el campo y escapa comillas', function (): void {
    csrf_test_limpiar();

    $token = csrf_token();
    $esperado = '<input type="hidden" name="csrf_token" value="'
        . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';

    assert_same($esperado, csrf_campo(), 'el campo debe tener el formato exacto');
    assert_same(
        '&quot;&gt;&lt;x&gt;&#039;&amp;',
        csrf_escapar('"><x>\'&'),
        'el escapado debe convertir comillas simples y dobles, <, > y &'
    );
});

test('csrf: csrf_rotar invalida el anterior y genera uno nuevo válido', function (): void {
    csrf_test_limpiar();

    $anterior = csrf_token();
    csrf_rotar();
    $nuevo = csrf_token();

    assert_not_same($anterior, $nuevo, 'la rotación debe generar un token distinto');
    assert_same($nuevo, $_SESSION['csrf_token'] ?? null, 'el token nuevo debe quedar en la sesión');
    assert_false(csrf_validar($anterior), 'el token anterior debe quedar inválido');
    assert_true(csrf_validar($nuevo), 'el token nuevo debe validar');
});

test('csrf: regenera un token de sesión corrupto', function (): void {
    csrf_test_limpiar();

    $_SESSION['csrf_token'] = 'no-es-un-token-hexadecimal';
    $token = csrf_token();
    assert_same(1, preg_match('/^[0-9a-f]{64}$/', $token), 'un valor no hexadecimal debe regenerarse');
    assert_not_same('no-es-un-token-hexadecimal', $token);

    csrf_test_limpiar();
    $_SESSION['csrf_token'] = 12345;
    $token = csrf_token();
    assert_same(1, preg_match('/^[0-9a-f]{64}$/', $token), 'un valor no string debe regenerarse');
});

test('csrf: csrf_exigir lanza RuntimeException en CLI sin token', function (): void {
    csrf_test_limpiar();

    $error = assert_throws(static function (): void {
        csrf_exigir();
    }, RuntimeException::class, 'sin token debe fallar');

    assert_same('CSRF inválido', $error->getMessage(), 'el mensaje no debe filtrar el token');

    assert_throws(static function (): void {
        csrf_exigir(false);
    }, RuntimeException::class, 'sin token también falla en modo texto');
});

test('csrf: csrf_exigir no lanza con un token válido', function (): void {
    csrf_test_limpiar();

    $token = csrf_token();
    $_POST['csrf_token'] = $token;

    csrf_exigir();
    csrf_exigir(false);

    assert_true(csrf_validar($token), 'exigir no debe consumir el token');
});
