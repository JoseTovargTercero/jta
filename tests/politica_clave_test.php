<?php
/**
 * Pruebas de configurar/politica_clave.php (unitarias).
 */

require_once JTA_ROOT . '/configurar/politica_clave.php';

test('politica: acepta una clave válida', function (): void {
    $resultado = clave_validar('Ventas2026');
    assert_true($resultado['ok']);
    assert_count(0, $resultado['errores']);
    assert_key('ok', $resultado);
    assert_key('errores', $resultado);
});

test('politica: rechaza una clave demasiado corta', function (): void {
    $resultado = clave_validar('Ab1');
    assert_false($resultado['ok']);
    assert_true($resultado['errores'] !== []);
});

test('politica: rechaza una clave sin dígitos', function (): void {
    $resultado = clave_validar('abcdefghij');
    assert_false($resultado['ok']);
    assert_contains('dígito', implode(' ', $resultado['errores']));
});

test('politica: rechaza una clave sin letras', function (): void {
    $resultado = clave_validar('1234567890');
    assert_false($resultado['ok']);
    assert_contains('letra', implode(' ', $resultado['errores']));
});

test('politica: rechaza una clave con espacios', function (): void {
    $resultado = clave_validar('Clave 2026');
    assert_false($resultado['ok']);
    assert_contains('espacios', implode(' ', $resultado['errores']));
});

test('politica: rechaza una clave de más de 72 bytes', function (): void {
    $clave = str_repeat('a', 72) . '1';
    assert_same(73, strlen($clave));
    $resultado = clave_validar($clave);
    assert_false($resultado['ok']);
    assert_contains('72', implode(' ', $resultado['errores']));
});

test('politica: rechaza claves obvias', function (): void {
    foreach (['12345678', '123456789', 'password', 'contrasena', 'qwerty123', 'admin123', 'jta12345'] as $obvia) {
        $resultado = clave_validar($obvia);
        assert_false($resultado['ok'], 'no debe aceptar ' . $obvia);
        assert_contains('obvia', implode(' ', $resultado['errores']), 'motivo para ' . $obvia);
    }
});

test('politica: rechaza la clave igual al usuario', function (): void {
    $resultado = clave_validar('vendedor1', ['usuario' => 'vendedor1']);
    assert_false($resultado['ok']);
    assert_contains('nombre de usuario', implode(' ', $resultado['errores']));

    $otra = clave_validar('vendedor1', ['usuario' => 'otro']);
    assert_true($otra['ok'], 'la misma clave con otro usuario sí es válida');
});

test('politica: aplica la lista negra adicional', function (): void {
    $resultado = clave_validar('miempresa2026', ['lista_negra' => ['miempresa2026']]);
    assert_false($resultado['ok']);
    assert_contains('obvia', implode(' ', $resultado['errores']));
});

test('politica: el mínimo se puede elevar y nunca baja de 8', function (): void {
    $resultado = clave_validar('Abcdef12', ['minimo' => 10]);
    assert_false($resultado['ok']);

    $corta = clave_validar('Ab1', ['minimo' => 4]);
    assert_false($corta['ok'], 'la política no debe rebajar el mínimo de 8');
});

test('politica: el generador respeta longitud y composición', function (): void {
    $longitudes = [12, 8, 64, 5, 100];
    $esperadas = [12, 8, 64, 8, 64];

    foreach ($longitudes as $indice => $pedida) {
        $clave = clave_generar_temporal($pedida);
        assert_same($esperadas[$indice], strlen($clave), 'longitud para ' . $pedida);
        assert_true((bool) preg_match('/\p{L}/u', $clave), 'debe tener letra');
        assert_true((bool) preg_match('/\d/', $clave), 'debe tener dígito');
        assert_same(0, preg_match('/[0O1lI ]/', $clave), 'no debe tener caracteres ambiguos ni espacios');
        assert_true(clave_validar($clave)['ok'], 'el generador debe producir claves válidas');
    }
});

test('politica: el generador no repite en cinco llamadas', function (): void {
    $vistas = [];
    for ($i = 0; $i < 5; $i++) {
        $vistas[] = clave_generar_temporal(12);
    }
    assert_count(5, array_values(array_unique($vistas)));
});
