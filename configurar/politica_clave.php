<?php
/**
 * Política de contraseñas del panel.
 *
 * Sin sesiones, sin cabeceras y sin HTML: solo funciones puras para que la
 * puedan usar los repositorios, las APIs y las pruebas.
 *
 * Regla por defecto:
 *   - entre 8 y 72 bytes (72 es el límite de bcrypt),
 *   - al menos una letra y un dígito,
 *   - sin espacios,
 *   - distinta de una lista de claves obvias,
 *   - distinta del nombre de usuario cuando se informa.
 */

/**
 * Valida una clave contra la política.
 *
 * Opciones reconocidas:
 *   - minimo (int): longitud mínima; nunca por debajo de 8.
 *   - usuario (string): nombre de usuario al que pertenece la clave.
 *   - lista_negra (array): claves obvias adicionales.
 *
 * @return array{ok: bool, errores: array<int, string>}
 */
function clave_validar(string $clave, array $opciones = []): array
{
    $errores = [];

    $minimo = isset($opciones['minimo']) ? (int) $opciones['minimo'] : 8;
    if ($minimo < 8) {
        $minimo = 8;
    }

    $longitud = strlen($clave);

    if ($longitud < $minimo) {
        $errores[] = 'La clave debe tener al menos ' . $minimo . ' caracteres.';
    }
    if ($longitud > 72) {
        $errores[] = 'La clave no puede superar los 72 caracteres (límite de bcrypt).';
    }
    if (preg_match('/\s/', $clave)) {
        $errores[] = 'La clave no puede contener espacios.';
    }
    if (preg_match('/\p{L}/u', $clave) !== 1) {
        $errores[] = 'La clave debe incluir al menos una letra.';
    }
    if (preg_match('/\d/', $clave) !== 1) {
        $errores[] = 'La clave debe incluir al menos un dígito.';
    }

    $comparable = mb_strtolower($clave, 'UTF-8');

    $listaNegra = [
        '12345678',
        '123456789',
        'password',
        'contrasena',
        'contraseña',
        'qwerty123',
        'admin123',
        'jta12345',
    ];
    if (isset($opciones['lista_negra']) && is_array($opciones['lista_negra'])) {
        foreach ($opciones['lista_negra'] as $extra) {
            if (is_string($extra) && trim($extra) !== '') {
                $listaNegra[] = trim($extra);
            }
        }
    }
    foreach ($listaNegra as $obvia) {
        if ($comparable === mb_strtolower($obvia, 'UTF-8')) {
            $errores[] = 'La clave es demasiado obvia; elija otra.';
            break;
        }
    }

    if (isset($opciones['usuario']) && is_string($opciones['usuario'])) {
        $usuario = trim($opciones['usuario']);
        if ($usuario !== '' && $comparable === mb_strtolower($usuario, 'UTF-8')) {
            $errores[] = 'La clave no puede ser igual al nombre de usuario.';
        }
    }

    $errores = array_values(array_unique($errores));

    return [
        'ok' => $errores === [],
        'errores' => $errores,
    ];
}

/**
 * Genera una clave temporal legible.
 *
 * Longitud acotada a 8..64, con al menos una letra y un dígito, y sin los
 * caracteres ambiguos 0, O, 1, l, I ni espacios.
 */
function clave_generar_temporal(int $longitud = 12): string
{
    if ($longitud < 8) {
        $longitud = 8;
    }
    if ($longitud > 64) {
        $longitud = 64;
    }

    // Alfabeto sin 0, O, 1, l, I (y en minúsculas, así que tampoco o/i/l).
    $letras = 'abcdefghjkmnpqrstuvwxyz';
    $digitos = '23456789';
    $alfabeto = $letras . $digitos;

    $caracteres = [];
    // Garantiza la composición mínima antes de mezclar.
    $caracteres[] = $letras[random_int(0, strlen($letras) - 1)];
    $caracteres[] = $digitos[random_int(0, strlen($digitos) - 1)];
    for ($i = 2; $i < $longitud; $i++) {
        $caracteres[] = $alfabeto[random_int(0, strlen($alfabeto) - 1)];
    }

    // Mezcla Fisher-Yates con random_int (criptográficamente seguro).
    for ($i = count($caracteres) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        $temporal = $caracteres[$i];
        $caracteres[$i] = $caracteres[$j];
        $caracteres[$j] = $temporal;
    }

    return implode('', $caracteres);
}
