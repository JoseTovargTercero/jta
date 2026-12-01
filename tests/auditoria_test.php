<?php
/**
 * Pruebas del núcleo de auditoría (configurar/auditoria.php).
 *
 * Cada caso parte de una tabla vacía y de un negocio sembrado, e inyecta
 * bss_id / usuario_id / ip por `$extra` para no depender de una sesión real.
 */

require_once JTA_ROOT . '/configurar/auditoria.php';

/**
 * Siembra un registro de auditoría y devuelve su id.
 */
function auditoria_test_sembrar(string $entidad, string $accion, int $bssId = 1, int $usuarioId = 7): int
{
    $db = test_db();
    $ok = auditar($db, $entidad, null, $accion, null, null, [
        'bss_id' => $bssId,
        'usuario_id' => $usuarioId,
    ]);
    if (!$ok) {
        jta_fallo('No se pudo sembrar la auditoría');
    }
    return (int) $db->insert_id;
}

/**
 * Devuelve la última fila insertada en auditoría.
 */
function auditoria_test_ultima_fila(): array
{
    $db = test_db();
    $res = $db->query('SELECT * FROM `auditoria` ORDER BY `id` DESC LIMIT 1');
    $fila = $res->fetch_assoc();
    return is_array($fila) ? $fila : [];
}

/**
 * Fija la fecha de un registro para probar rangos.
 */
function auditoria_test_fecha(int $id, string $fecha): void
{
    $db = test_db();
    $valor = $fecha . ' 12:00:00';
    $stmt = $db->prepare('UPDATE `auditoria` SET `created_at` = ? WHERE `id` = ?');
    $stmt->bind_param('si', $valor, $id);
    $stmt->execute();
    $stmt->close();
}

test('auditoria: auditar inserta la fila y devuelve true', function (): void {
    test_reset('auditoria', 'negocio');
    test_seed_negocio();
    test_session(['bss_id' => 1, 'id' => 7]);
    $db = test_db();

    assert_true(auditar($db, 'usuarios', 42, 'crear', null, ['id' => 42]));
    assert_same(1, auditoria_contar($db, 1));

    $total = $db->query('SELECT COUNT(*) AS total FROM `auditoria`')->fetch_assoc();
    assert_same(1, (int) $total['total']);
});

test('auditoria: guarda bss, usuario, ip y user_agent', function (): void {
    test_reset('auditoria', 'negocio');
    test_seed_negocio();
    test_session(['bss_id' => 1, 'id' => 7]);
    $_SERVER['REMOTE_ADDR'] = '10.1.2.3';
    $_SERVER['HTTP_USER_AGENT'] = 'Agente de prueba/1.0';
    $db = test_db();

    assert_true(auditar($db, 'usuarios', 9, 'editar', ['nombre' => 'A'], ['nombre' => 'B']));

    $fila = auditoria_test_ultima_fila();
    assert_same(1, (int) $fila['bss_id']);
    assert_same(7, (int) $fila['usuario_id']);
    assert_same('10.1.2.3', $fila['ip']);
    assert_same('Agente de prueba/1.0', $fila['user_agent']);
    assert_same('usuarios', $fila['entidad']);
    assert_same(9, (int) $fila['entidad_id']);
    assert_same('editar', $fila['accion']);
});

test('auditoria: extra sobrescribe bss, usuario, ip y user_agent', function (): void {
    test_reset('auditoria', 'negocio');
    test_seed_negocio();
    test_seed_negocio(2);
    test_session(['bss_id' => 1, 'id' => 7]);
    $_SERVER['REMOTE_ADDR'] = '10.0.0.1';
    $_SERVER['HTTP_USER_AGENT'] = 'Sesion/1.0';
    $db = test_db();

    assert_true(auditar($db, 'roles', 3, 'editar', null, null, [
        'bss_id' => 2,
        'usuario_id' => 99,
        'ip' => '192.168.5.5',
        'user_agent' => 'Override/2.0',
    ]));

    $fila = auditoria_test_ultima_fila();
    assert_same(2, (int) $fila['bss_id']);
    assert_same(99, (int) $fila['usuario_id']);
    assert_same('192.168.5.5', $fila['ip']);
    assert_same('Override/2.0', $fila['user_agent']);
});

test('auditoria: redacta contraseña y token en el primer nivel', function (): void {
    test_reset('auditoria', 'negocio');
    test_seed_negocio();
    test_session(['bss_id' => 1, 'id' => 7]);
    $db = test_db();

    $antes = [
        'nombre' => 'Ana',
        'contrasena' => 'super-secreta',
        'Contraseña' => 'otra-secreta',
        'token' => 'tok-123',
        'API_KEY' => 'llave-1',
        'visible' => 'ok',
    ];
    assert_true(auditar($db, 'usuarios', 1, 'editar', $antes, null));

    $fila = auditoria_test_ultima_fila();
    $guardado = json_decode((string) $fila['antes_json'], true);
    assert_same('[redactado]', $guardado['contrasena']);
    assert_same('[redactado]', $guardado['Contraseña']);
    assert_same('[redactado]', $guardado['token']);
    assert_same('[redactado]', $guardado['API_KEY']);
    assert_same('ok', $guardado['visible']);
    assert_false(str_contains((string) $fila['antes_json'], 'super-secreta'));
    assert_false(str_contains((string) $fila['antes_json'], 'tok-123'));
});

test('auditoria: redacta dentro de arrays anidados', function (): void {
    test_reset('auditoria', 'negocio');
    test_seed_negocio();
    test_session(['bss_id' => 1, 'id' => 7]);
    $db = test_db();

    $despues = [
        'usuario' => [
            'nombre' => 'Luis',
            'password' => 'p1',
            'perfil' => [
                'clave' => 'c1',
                'refresh_token' => 'r1',
                'ciudad' => 'Caracas',
            ],
        ],
        'csrf_token' => 'csrf-1',
        'meta' => ['pass' => 'x', 'nota' => 'n'],
    ];
    assert_true(auditar($db, 'usuarios', 5, 'crear', null, $despues));

    $fila = auditoria_test_ultima_fila();
    $guardado = json_decode((string) $fila['despues_json'], true);
    assert_same('[redactado]', $guardado['usuario']['password']);
    assert_same('[redactado]', $guardado['usuario']['perfil']['clave']);
    assert_same('[redactado]', $guardado['usuario']['perfil']['refresh_token']);
    assert_same('[redactado]', $guardado['csrf_token']);
    assert_same('[redactado]', $guardado['meta']['pass']);
    assert_same('Caracas', $guardado['usuario']['perfil']['ciudad']);
    assert_same('n', $guardado['meta']['nota']);
    assert_same('Luis', $guardado['usuario']['nombre']);
});

test('auditoria: guarda json válido en antes_json y despues_json', function (): void {
    test_reset('auditoria', 'negocio');
    test_seed_negocio();
    test_session(['bss_id' => 1, 'id' => 7]);
    $db = test_db();

    $antes = ['precio' => 10, 'nombre' => 'Café', 'ruta' => 'a/b'];
    $despues = ['precio' => 12, 'nombre' => 'Café', 'ruta' => 'a/b'];
    assert_true(auditar($db, 'productos', 8, 'editar', $antes, $despues));

    $fila = auditoria_test_ultima_fila();
    assert_not_null($fila['antes_json']);
    assert_not_null($fila['despues_json']);

    $decAntes = json_decode((string) $fila['antes_json'], true);
    $decDespues = json_decode((string) $fila['despues_json'], true);
    assert_same(JSON_ERROR_NONE, json_last_error());
    assert_same($antes, $decAntes);
    assert_same($despues, $decDespues);
    assert_contains('Café', (string) $fila['antes_json'], 'no debe escapar unicode');
    assert_contains('a/b', (string) $fila['antes_json'], 'no debe escapar barras');
});

test('auditoria: sin bss_id devuelve false y no inserta', function (): void {
    test_reset('auditoria', 'negocio');
    test_seed_negocio();
    test_session([]);
    $db = test_db();

    assert_false(auditar($db, 'usuarios', 1, 'crear', null, ['x' => 1]));
    assert_false(auditar($db, 'usuarios', 1, 'crear', null, ['x' => 1], ['bss_id' => 0]));
    assert_false(auditar($db, 'usuarios', 1, 'crear', null, ['x' => 1], ['bss_id' => '']));

    $total = $db->query('SELECT COUNT(*) AS total FROM `auditoria`')->fetch_assoc();
    assert_same(0, (int) $total['total']);
});

test('auditoria: diff detecta un cambio de campo', function (): void {
    $diff = auditoria_diff(['nombre' => 'A', 'precio' => 10], ['nombre' => 'B', 'precio' => 10]);
    assert_same(['nombre' => ['antes' => 'A', 'despues' => 'B']], $diff);
});

test('auditoria: diff detecta altas y bajas con null', function (): void {
    $diff = auditoria_diff(['a' => 1, 'b' => 2], ['a' => 1, 'c' => 3]);
    assert_same([
        'b' => ['antes' => 2, 'despues' => null],
        'c' => ['antes' => null, 'despues' => 3],
    ], $diff);
});

test('auditoria: diff sin cambios devuelve vacío', function (): void {
    assert_same([], auditoria_diff(['a' => 1, 'b' => [1, 2]], ['a' => 1, 'b' => [1, 2]]));
    assert_same([], auditoria_diff(['x' => 1, 'y' => 2], ['y' => 2, 'x' => 1]));
    assert_same([], auditoria_diff([], []));
});

test('auditoria: diff compara escalares con ===', function (): void {
    $diff = auditoria_diff(['n' => 1, 'm' => null], ['n' => '1', 'm' => null]);
    assert_same(1, count($diff));
    assert_key('n', $diff);
    assert_same(1, $diff['n']['antes']);
    assert_same('1', $diff['n']['despues']);
});

test('auditoria: listar filtra por entidad, acción y entidad_id', function (): void {
    test_reset('auditoria', 'negocio');
    test_seed_negocio();
    test_session(['bss_id' => 1, 'id' => 7]);
    $db = test_db();

    auditoria_test_sembrar('usuarios', 'crear');
    auditoria_test_sembrar('usuarios', 'editar');
    auditoria_test_sembrar('productos', 'crear');
    auditoria_test_sembrar('productos', 'eliminar');

    assert_same(2, count(auditoria_listar($db, 1, ['entidad' => 'usuarios'])));
    assert_same(2, count(auditoria_listar($db, 1, ['accion' => 'crear'])));
    assert_same(1, count(auditoria_listar($db, 1, ['entidad' => 'productos', 'accion' => 'eliminar'])));
    assert_same(0, count(auditoria_listar($db, 1, ['entidad' => 'clientes'])));
});

test('auditoria: listar busca con q sobre entidad y acción', function (): void {
    test_reset('auditoria', 'negocio');
    test_seed_negocio();
    test_session(['bss_id' => 1, 'id' => 7]);
    $db = test_db();

    auditoria_test_sembrar('usuarios', 'crear');
    auditoria_test_sembrar('productos', 'editar');
    auditoria_test_sembrar('clientes', 'crear');

    assert_same(1, count(auditoria_listar($db, 1, ['q' => 'usua'])));
    assert_same(2, count(auditoria_listar($db, 1, ['q' => 'cre'])));
    assert_same(0, count(auditoria_listar($db, 1, ['q' => 'inexistente'])));
});

test('auditoria: listar filtra por rango de fechas e ignora fechas inválidas', function (): void {
    test_reset('auditoria', 'negocio');
    test_seed_negocio();
    test_session(['bss_id' => 1, 'id' => 7]);
    $db = test_db();

    $id1 = auditoria_test_sembrar('ventas', 'crear');
    $id2 = auditoria_test_sembrar('ventas', 'editar');
    $id3 = auditoria_test_sembrar('ventas', 'eliminar');
    $id4 = auditoria_test_sembrar('ventas', 'crear');
    auditoria_test_fecha($id1, '2026-01-05');
    auditoria_test_fecha($id2, '2026-01-15');
    auditoria_test_fecha($id3, '2026-01-25');
    auditoria_test_fecha($id4, '2026-02-10');

    $filas = auditoria_listar($db, 1, ['desde' => '2026-01-10', 'hasta' => '2026-01-31']);
    assert_same(2, count($filas));
    assert_same([$id3, $id2], array_map(static fn(array $f): int => (int) $f['id'], $filas));
    assert_same(2, auditoria_contar($db, 1, ['desde' => '2026-01-10', 'hasta' => '2026-01-31']));

    $todas = auditoria_listar($db, 1, ['desde' => '2026-13-99', 'hasta' => 'no-es-fecha']);
    assert_same(4, count($todas), 'las fechas inválidas no deben filtrar');
    assert_same(4, auditoria_contar($db, 1, ['desde' => '2026-13-99']));
});

test('auditoria: paginación por limite y offset con orden DESC', function (): void {
    test_reset('auditoria', 'negocio');
    test_seed_negocio();
    test_session(['bss_id' => 1, 'id' => 7]);
    $db = test_db();

    $ids = [];
    for ($i = 1; $i <= 5; $i++) {
        $ids[] = auditoria_test_sembrar('ventas', 'crear');
    }
    // El id 1 (primero insertado) pasa a ser el más reciente por fecha.
    auditoria_test_fecha($ids[0], '2030-06-01');

    $pagina = auditoria_listar($db, 1, [], 2, 1);
    assert_same(2, count($pagina));
    assert_same([$ids[4], $ids[3]], array_map(static fn(array $f): int => (int) $f['id'], $pagina));

    $primera = auditoria_listar($db, 1, [], 2, 0);
    assert_same([$ids[0], $ids[4]], array_map(static fn(array $f): int => (int) $f['id'], $primera));

    $ultima = auditoria_listar($db, 1, [], 10, 4);
    assert_same([$ids[1]], array_map(static fn(array $f): int => (int) $f['id'], $ultima));
});

test('auditoria: acota limite a 1..500 y offset a >= 0', function (): void {
    test_reset('auditoria', 'negocio');
    test_seed_negocio();
    test_session(['bss_id' => 1, 'id' => 7]);
    $db = test_db();

    $id1 = auditoria_test_sembrar('ventas', 'crear');
    $id2 = auditoria_test_sembrar('ventas', 'editar');
    $id3 = auditoria_test_sembrar('ventas', 'eliminar');

    assert_same(1, count(auditoria_listar($db, 1, [], 0)));
    assert_same(1, count(auditoria_listar($db, 1, [], -10)));
    assert_same(3, count(auditoria_listar($db, 1, [], 9999)));

    $conOffsetNegativo = auditoria_listar($db, 1, [], 1, -5);
    assert_same(1, count($conOffsetNegativo));
    assert_same($id3, (int) $conOffsetNegativo[0]['id']);
});

test('auditoria: contar coincide con listar', function (): void {
    test_reset('auditoria', 'negocio');
    test_seed_negocio();
    test_session(['bss_id' => 1, 'id' => 7]);
    $db = test_db();

    auditoria_test_sembrar('usuarios', 'crear', 1, 7);
    auditoria_test_sembrar('usuarios', 'crear', 1, 8);
    auditoria_test_sembrar('usuarios', 'editar', 1, 8);
    auditoria_test_sembrar('productos', 'crear', 1, 7);

    $filtros = ['entidad' => 'usuarios'];
    $filas = auditoria_listar($db, 1, $filtros, 500, 0);
    assert_same(3, count($filas));
    assert_same(count($filas), auditoria_contar($db, 1, $filtros));
    assert_same(2, auditoria_contar($db, 1, ['usuario_id' => 8]));
    assert_same(2, auditoria_contar($db, 1, ['usuario_id' => 7, 'accion' => 'crear']));
});

test('auditoria: aislamiento entre dos negocios', function (): void {
    test_reset('auditoria', 'negocio');
    test_seed_negocio(1);
    test_seed_negocio(2);
    test_session(['bss_id' => 1, 'id' => 7]);
    $db = test_db();

    auditoria_test_sembrar('usuarios', 'crear', 1);
    auditoria_test_sembrar('usuarios', 'editar', 1);
    auditoria_test_sembrar('usuarios', 'crear', 2);

    $delUno = auditoria_listar($db, 1);
    $delDos = auditoria_listar($db, 2);
    assert_same(2, count($delUno));
    assert_same(1, count($delDos));
    assert_same(2, auditoria_contar($db, 1));
    assert_same(1, auditoria_contar($db, 2));
    foreach ($delUno as $fila) {
        assert_same(1, (int) $fila['bss_id']);
    }
    assert_same(2, (int) $delDos[0]['bss_id']);
});

test('auditoria: listar decodifica antes y despues y conserva el json', function (): void {
    test_reset('auditoria', 'negocio');
    test_seed_negocio();
    test_session(['bss_id' => 1, 'id' => 7]);
    $db = test_db();

    assert_true(auditar($db, 'productos', 3, 'editar', ['precio' => 10], ['precio' => 15]));
    assert_true(auditar($db, 'productos', 4, 'crear'));

    $filas = auditoria_listar($db, 1, ['accion' => 'editar']);
    assert_same(1, count($filas));
    assert_key('antes', $filas[0]);
    assert_key('despues', $filas[0]);
    assert_key('antes_json', $filas[0]);
    assert_key('despues_json', $filas[0]);
    assert_same(['precio' => 10], $filas[0]['antes']);
    assert_same(['precio' => 15], $filas[0]['despues']);
    assert_same($filas[0]['antes'], json_decode($filas[0]['antes_json'], true));

    $sinDatos = auditoria_listar($db, 1, ['accion' => 'crear']);
    assert_same(1, count($sinDatos));
    assert_null($sinDatos[0]['antes']);
    assert_null($sinDatos[0]['despues']);
    assert_null($sinDatos[0]['antes_json']);
});

test('auditoria: si json_encode falla guarda null sin romper', function (): void {
    test_reset('auditoria', 'negocio');
    test_seed_negocio();
    test_session(['bss_id' => 1, 'id' => 7]);
    $db = test_db();

    assert_true(auditar($db, 'productos', 6, 'editar', ['medida' => NAN], ['medida' => 1.0]));

    $fila = auditoria_test_ultima_fila();
    assert_null($fila['antes_json'], 'json inválido debe quedar null');
    assert_not_null($fila['despues_json']);

    $listado = auditoria_listar($db, 1);
    assert_null($listado[0]['antes']);
});
