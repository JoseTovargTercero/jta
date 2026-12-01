<?php
/**
 * Pruebas del núcleo de autorización: configurar/auth.php.
 *
 * Cada caso limpia las tablas que usa y siembra sus propios datos.
 * No se depende de repositorios que aún no existen: usuarios, roles y
 * permisos se insertan aquí con prepared statements.
 */

require_once JTA_ROOT . '/configurar/auth.php';

/**
 * Limpia el estado y siembra un negocio y una sucursal.
 *
 * @return array{0: mysqli, 1: int, 2: int}
 */
function auth_test_preparar(): array
{
    test_reset(
        'rol_permisos',
        'roles',
        'usuarios',
        'menu',
        'users_permisos',
        'sucursales',
        'negocio'
    );
    auth_limpiar_cache();
    test_session();

    $db = test_db();
    $bssId = test_seed_negocio(1);
    $sucursalId = test_seed_sucursal($bssId, 'Central');

    return [$db, $bssId, $sucursalId];
}

function auth_test_rol(
    mysqli $db,
    int $bssId,
    string $nombre,
    bool $esAdmin = false,
    bool $activo = true
): int {
    $descripcion = 'Rol de prueba';
    $esAdminInt = $esAdmin ? 1 : 0;
    $activoInt = $activo ? 1 : 0;

    $stmt = $db->prepare(
        "INSERT INTO `roles` (`bss_id`, `nombre`, `descripcion`, `es_admin`, `activo`)
         VALUES (?, ?, ?, ?, ?)"
    );
    $stmt->bind_param('issii', $bssId, $nombre, $descripcion, $esAdminInt, $activoInt);
    $stmt->execute();
    $rolId = (int) $db->insert_id;
    $stmt->close();

    return $rolId;
}

function auth_test_usuario(
    mysqli $db,
    int $bssId,
    int $sucursalId,
    string $nivel,
    ?int $rolId = null,
    int $status = 0
): int {
    static $contador = 0;
    $contador++;

    $nombre = 'Usuario auth ' . $contador;
    $usuario = 'auth_test_' . $contador;
    $contrasena = 'clave-de-prueba';

    $stmt = $db->prepare(
        "INSERT INTO `usuarios`
            (`nombre`, `usuario`, `nivel`, `contrasena`, `status`, `bss_id`, `id_sucursal`, `rol_id`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $stmt->bind_param(
        'ssssiiii',
        $nombre,
        $usuario,
        $nivel,
        $contrasena,
        $status,
        $bssId,
        $sucursalId,
        $rolId
    );
    $stmt->execute();
    $usuarioId = (int) $db->insert_id;
    $stmt->close();

    return $usuarioId;
}

function auth_test_permiso(
    mysqli $db,
    int $rolId,
    string $modulo,
    string $accion,
    bool $permitido = true
): void {
    $permitidoInt = $permitido ? 1 : 0;

    $stmt = $db->prepare(
        "INSERT INTO `rol_permisos` (`rol_id`, `modulo`, `accion`, `permitido`)
         VALUES (?, ?, ?, ?)"
    );
    $stmt->bind_param('issi', $rolId, $modulo, $accion, $permitidoInt);
    $stmt->execute();
    $stmt->close();
}

function auth_test_menu(mysqli $db, string $dir, ?string $modulo): int
{
    $categoria = 'Prueba';
    $nombre = 'Ítem ' . $dir;
    $icono = 'help-outline';
    $admin = 0;

    $stmt = $db->prepare(
        "INSERT INTO `menu` (`categoria`, `nombre`, `dir`, `icono`, `admin`, `modulo`)
         VALUES (?, ?, ?, ?, ?, ?)"
    );
    $stmt->bind_param('ssssis', $categoria, $nombre, $dir, $icono, $admin, $modulo);
    $stmt->execute();
    $menuId = (int) $db->insert_id;
    $stmt->close();

    return $menuId;
}

/* ============================================================================
 * Catálogo
 * ==========================================================================*/

test('auth: catálogo con los 14 módulos y las acciones exactas', function (): void {
    $esperado = [
        'usuarios' => ['ver', 'crear', 'editar', 'eliminar', 'reset'],
        'roles' => ['ver', 'editar'],
        'auditoria' => ['ver'],
        'ventas' => ['ver', 'crear', 'editar', 'eliminar', 'exportar'],
        'catalogo' => ['ver', 'crear', 'editar', 'eliminar'],
        'stock' => ['ver', 'editar', 'transferir'],
        'pedidos' => ['ver', 'editar', 'aprobar'],
        'clientes' => ['ver', 'crear', 'editar', 'eliminar', 'exportar'],
        'pagos' => ['ver', 'crear', 'verificar', 'reembolsar'],
        'facturacion' => ['ver', 'emitir', 'anular'],
        'envios' => ['ver', 'editar', 'liquidar'],
        'promociones' => ['ver', 'crear', 'editar', 'eliminar'],
        'reportes' => ['ver', 'exportar'],
        'configuracion' => ['ver', 'editar'],
    ];

    $catalogo = auth_catalogo();
    assert_count(14, $catalogo, 'módulos del catálogo');
    assert_same(array_keys($esperado), array_keys($catalogo), 'orden y nombres de módulos');

    $total = 0;
    foreach ($esperado as $modulo => $acciones) {
        assert_same($acciones, array_keys($catalogo[$modulo]), 'acciones de ' . $modulo);
        assert_count(count($acciones), $catalogo[$modulo], 'cantidad de acciones de ' . $modulo);
        foreach ($catalogo[$modulo] as $accion => $etiqueta) {
            assert_true(is_string($etiqueta), 'la etiqueta de ' . $modulo . '.' . $accion . ' debe ser texto');
            assert_true(trim($etiqueta) !== '', 'la etiqueta de ' . $modulo . '.' . $accion . ' no puede estar vacía');
        }
        $total += count($acciones);
    }

    $plano = auth_catalogo_plano();
    assert_count($total, $plano, 'claves planas del catálogo');
    assert_true(in_array('usuarios.reset', $plano, true), 'falta usuarios.reset');
    assert_true(in_array('reportes.exportar', $plano, true), 'falta reportes.exportar');
    assert_true(in_array('configuracion.editar', $plano, true), 'falta configuracion.editar');

    foreach ($plano as $clave) {
        assert_same(1, preg_match('/^[a-z]+\.[a-z]+$/', $clave), 'clave con formato inválido: ' . $clave);
    }
});

/* ============================================================================
 * Sesión y superusuario
 * ==========================================================================*/

test('auth: usuario actual y detección de superusuario', function (): void {
    [$db, $bssId] = auth_test_preparar();

    assert_null(auth_usuario_actual(), 'sin sesión no hay usuario actual');
    assert_false(auth_es_admin(), 'sin sesión no hay admin');

    test_session(['id' => 7, 'bss_id' => $bssId, 'nivel' => '1']);
    $actual = auth_usuario_actual();
    assert_not_null($actual, 'la sesión debe devolver datos');
    assert_same(7, (int) $actual['id'], 'id de la sesión');

    assert_true(auth_es_admin(), 'nivel 1 en sesión es admin');
    assert_true(auth_es_admin(['nivel' => '1']), 'nivel string "1" es admin');
    assert_true(auth_es_admin(['nivel' => 1]), 'nivel entero 1 es admin');
    assert_false(auth_es_admin(['nivel' => '2']), 'nivel 2 no es admin');
    assert_false(auth_es_admin(['nivel' => null]), 'nivel nulo no es admin');
});

test('auth: superusuario tiene todo el catálogo', function (): void {
    [$db, $bssId, $sucursalId] = auth_test_preparar();
    $usuarioId = auth_test_usuario($db, $bssId, $sucursalId, '1');

    $esperados = auth_catalogo_plano();
    $permisos = auth_permisos($db, $bssId, $usuarioId);
    assert_count(count($esperados), $permisos, 'el admin debe tener el catálogo completo');

    foreach ($esperados as $clave) {
        assert_true(isset($permisos[$clave]), 'falta el permiso ' . $clave . ' para el admin');
    }

    assert_true(auth_puede($db, $bssId, $usuarioId, 'usuarios', 'eliminar'), 'admin puede eliminar usuarios');
    assert_true(auth_puede($db, $bssId, $usuarioId, 'ventas', 'crear'), 'admin puede crear ventas');
    assert_true(auth_puede($db, $bssId, $usuarioId, 'configuracion', 'editar'), 'admin puede editar configuración');
    assert_false(auth_puede($db, $bssId, $usuarioId, 'usuarios', 'inexistente'), 'una acción inventada no existe');
    assert_true(
        auth_menu_permitido($db, $bssId, $usuarioId, ['id' => 123, 'modulo' => 'reportes']),
        'el admin ve cualquier ítem con módulo'
    );
});

test('auth: rol con es_admin activo concede todo', function (): void {
    [$db, $bssId, $sucursalId] = auth_test_preparar();
    $rolId = auth_test_rol($db, $bssId, 'Administrador', true, true);
    $usuarioId = auth_test_usuario($db, $bssId, $sucursalId, '2', $rolId);

    assert_true(auth_puede($db, $bssId, $usuarioId, 'roles', 'editar'), 'rol admin puede editar roles');
    assert_true(auth_puede($db, $bssId, $usuarioId, 'auditoria', 'ver'), 'rol admin puede ver auditoría');
    assert_count(
        count(auth_catalogo_plano()),
        auth_permisos($db, $bssId, $usuarioId),
        'el rol admin debe tener el catálogo completo'
    );
});

/* ============================================================================
 * Roles normales
 * ==========================================================================*/

test('auth: rol normal con permiso concedido', function (): void {
    [$db, $bssId, $sucursalId] = auth_test_preparar();
    $rolId = auth_test_rol($db, $bssId, 'Ventas');
    auth_test_permiso($db, $rolId, 'ventas', 'ver');
    $usuarioId = auth_test_usuario($db, $bssId, $sucursalId, '2', $rolId);

    $filaRol = auth_rol($db, $usuarioId);
    assert_not_null($filaRol, 'el usuario debe tener rol');
    assert_same($rolId, (int) $filaRol['id'], 'id del rol');
    assert_same('Ventas', $filaRol['nombre'], 'nombre del rol');

    assert_same(['ventas.ver' => true], auth_permisos($db, $bssId, $usuarioId), 'solo el permiso concedido');
    assert_true(auth_puede($db, $bssId, $usuarioId, 'ventas', 'ver'), 'ventas.ver concedido');
    assert_false(auth_puede($db, $bssId, $usuarioId, 'ventas', 'crear'), 'ventas.crear no concedido');
});

test('auth: rol normal sin ningún permiso', function (): void {
    [$db, $bssId, $sucursalId] = auth_test_preparar();
    $rolId = auth_test_rol($db, $bssId, 'Vacío');
    $usuarioId = auth_test_usuario($db, $bssId, $sucursalId, '2', $rolId);

    assert_count(0, auth_permisos($db, $bssId, $usuarioId), 'un rol sin permisos no concede nada');
    assert_false(auth_puede($db, $bssId, $usuarioId, 'ventas', 'ver'), 'no puede ver ventas');
    assert_false(auth_puede($db, $bssId, $usuarioId, 'usuarios', 'ver'), 'no puede ver usuarios');
});

test('auth: solo se concede la acción marcada, no las hermanas', function (): void {
    [$db, $bssId, $sucursalId] = auth_test_preparar();
    $rolId = auth_test_rol($db, $bssId, 'Catálogo lectura');
    auth_test_permiso($db, $rolId, 'catalogo', 'ver');
    $usuarioId = auth_test_usuario($db, $bssId, $sucursalId, '2', $rolId);

    assert_true(auth_puede($db, $bssId, $usuarioId, 'catalogo', 'ver'), 'catalogo.ver concedido');
    assert_false(auth_puede($db, $bssId, $usuarioId, 'catalogo', 'crear'), 'catalogo.crear denegado');
    assert_false(auth_puede($db, $bssId, $usuarioId, 'catalogo', 'eliminar'), 'catalogo.eliminar denegado');
    assert_false(auth_puede($db, $bssId, $usuarioId, 'stock', 'ver'), 'stock.ver denegado');
});

test('auth: permisos con permitido = 0 o fuera de catálogo se ignoran', function (): void {
    [$db, $bssId, $sucursalId] = auth_test_preparar();
    $rolId = auth_test_rol($db, $bssId, 'Mixto');
    auth_test_permiso($db, $rolId, 'ventas', 'ver');
    auth_test_permiso($db, $rolId, 'ventas', 'eliminar', false);
    auth_test_permiso($db, $rolId, 'inventado', 'hackear');
    $usuarioId = auth_test_usuario($db, $bssId, $sucursalId, '2', $rolId);

    $permisos = auth_permisos($db, $bssId, $usuarioId);
    assert_count(1, $permisos, 'solo debe quedar el permiso válido y concedido');
    assert_true(isset($permisos['ventas.ver']), 'ventas.ver debe estar');
    assert_false(isset($permisos['ventas.eliminar']), 'permitido = 0 no concede');
    assert_false(isset($permisos['inventado.hackear']), 'un módulo fuera de catálogo no concede');
});

test('auth: rol inactivo no concede nada, aunque tenga permisos', function (): void {
    [$db, $bssId, $sucursalId] = auth_test_preparar();

    $rolId = auth_test_rol($db, $bssId, 'Ventas suspendido', false, false);
    auth_test_permiso($db, $rolId, 'usuarios', 'ver');
    $usuarioId = auth_test_usuario($db, $bssId, $sucursalId, '2', $rolId);

    assert_count(0, auth_permisos($db, $bssId, $usuarioId), 'rol inactivo sin permisos efectivos');
    assert_false(auth_puede($db, $bssId, $usuarioId, 'usuarios', 'ver'), 'rol inactivo no puede ver usuarios');

    $filaRol = auth_rol($db, $usuarioId);
    assert_not_null($filaRol, 'el rol existe');
    assert_same(0, (int) $filaRol['activo'], 'el rol está inactivo');

    $rolAdminId = auth_test_rol($db, $bssId, 'Admin inactivo', true, false);
    $usuarioAdminId = auth_test_usuario($db, $bssId, $sucursalId, '2', $rolAdminId);
    assert_false(
        auth_puede($db, $bssId, $usuarioAdminId, 'usuarios', 'ver'),
        'un rol es_admin inactivo no concede todo'
    );
});

/* ============================================================================
 * Aislamiento y usuarios inválidos
 * ==========================================================================*/

test('auth: usuario de otro negocio no hereda permisos', function (): void {
    [$db, $bssId, $sucursalId] = auth_test_preparar();
    $rolId = auth_test_rol($db, $bssId, 'Ventas');
    auth_test_permiso($db, $rolId, 'ventas', 'ver');
    $usuarioId = auth_test_usuario($db, $bssId, $sucursalId, '2', $rolId);

    assert_true(auth_puede($db, $bssId, $usuarioId, 'ventas', 'ver'), 'en su negocio sí puede');
    assert_count(0, auth_permisos($db, 2, $usuarioId), 'en otro negocio no hay permisos');
    assert_false(auth_puede($db, 2, $usuarioId, 'ventas', 'ver'), 'en otro negocio no puede');
});

test('auth: rol de otro negocio se considera inexistente', function (): void {
    [$db, $bssId, $sucursalId] = auth_test_preparar();
    test_seed_negocio(2);

    $rolAjenoId = auth_test_rol($db, 2, 'Ventas ajenas');
    auth_test_permiso($db, $rolAjenoId, 'ventas', 'ver');

    // El usuario pertenece al negocio 1 pero apunta a un rol del negocio 2.
    $usuarioId = auth_test_usuario($db, $bssId, $sucursalId, '2', $rolAjenoId);

    assert_null(auth_rol($db, $usuarioId), 'el rol ajeno no debe resolverse');
    assert_count(0, auth_permisos($db, $bssId, $usuarioId), 'no debe heredar el rol ajeno');
    assert_false(auth_puede($db, $bssId, $usuarioId, 'ventas', 'ver'), 'no puede usar el rol ajeno');
});

test('auth: usuario inexistente no obtiene permisos', function (): void {
    [$db, $bssId] = auth_test_preparar();

    assert_same([], auth_permisos($db, $bssId, 999999), 'usuario inexistente sin permisos');
    assert_false(auth_puede($db, $bssId, 999999, 'ventas', 'ver'), 'usuario inexistente no puede');
    assert_null(auth_rol($db, 999999), 'usuario inexistente sin rol');
});

test('auth: usuario inactivo no obtiene permisos, aunque tenga rol', function (): void {
    [$db, $bssId, $sucursalId] = auth_test_preparar();
    $rolId = auth_test_rol($db, $bssId, 'Ventas');
    auth_test_permiso($db, $rolId, 'ventas', 'ver');
    $usuarioId = auth_test_usuario($db, $bssId, $sucursalId, '2', $rolId, 1);

    assert_count(0, auth_permisos($db, $bssId, $usuarioId), 'usuario inactivo sin permisos');
    assert_false(auth_puede($db, $bssId, $usuarioId, 'ventas', 'ver'), 'usuario inactivo no puede');
});

/* ============================================================================
 * Compatibilidad legacy (nivel 2 sin rol)
 * ==========================================================================*/

test('auth: legacy nivel 2 solo obtiene ver de los módulos de su menú', function (): void {
    [$db, $bssId, $sucursalId] = auth_test_preparar();
    $usuarioId = auth_test_usuario($db, $bssId, $sucursalId, '2');

    $menuVentas = auth_test_menu($db, 'ventas.php', 'ventas');
    $menuCatalogo = auth_test_menu($db, 'productos.php', 'catalogo');

    test_session([
        'id' => $usuarioId,
        'bss_id' => $bssId,
        'nivel' => '2',
        'permisos' => [$menuVentas => 'ventas.php'],
    ]);

    assert_same(['ventas.ver' => true], auth_permisos($db, $bssId, $usuarioId), 'solo ver del módulo permitido');
    assert_true(auth_puede($db, $bssId, $usuarioId, 'ventas', 'ver'), 'puede ver ventas');
    assert_false(auth_puede($db, $bssId, $usuarioId, 'ventas', 'crear'), 'legacy no puede crear ventas');
    assert_false(auth_puede($db, $bssId, $usuarioId, 'catalogo', 'ver'), 'no tiene el menú de catálogo');

    assert_true(
        auth_menu_permitido($db, $bssId, $usuarioId, ['id' => $menuVentas, 'modulo' => null]),
        'el ítem legacy del menú está permitido'
    );
    assert_false(
        auth_menu_permitido($db, $bssId, $usuarioId, ['id' => $menuCatalogo, 'modulo' => null]),
        'el ítem legacy no concedido está denegado'
    );
    assert_true(
        auth_menu_permitido($db, $bssId, $usuarioId, ['id' => $menuVentas, 'modulo' => 'ventas']),
        'el ítem con módulo ventas exige ventas.ver'
    );
    assert_false(
        auth_menu_permitido($db, $bssId, $usuarioId, ['id' => $menuCatalogo, 'modulo' => 'catalogo']),
        'el ítem con módulo catalogo no está concedido'
    );
});

test('auth: legacy sin permisos de menú no obtiene nada', function (): void {
    [$db, $bssId, $sucursalId] = auth_test_preparar();
    $usuarioId = auth_test_usuario($db, $bssId, $sucursalId, '2');
    $menuVentas = auth_test_menu($db, 'ventas.php', 'ventas');

    test_session([
        'id' => $usuarioId,
        'bss_id' => $bssId,
        'nivel' => '2',
        'permisos' => [],
    ]);

    assert_count(0, auth_permisos($db, $bssId, $usuarioId), 'sin menú no hay permisos');
    assert_false(auth_puede($db, $bssId, $usuarioId, 'ventas', 'ver'), 'no puede ver ventas');
    assert_false(
        auth_menu_permitido($db, $bssId, $usuarioId, ['id' => $menuVentas, 'modulo' => null]),
        'el ítem legacy no está en la sesión'
    );
});

test('auth: menú sin módulo distingue nivel 1, nivel 2 y sesión ajena', function (): void {
    [$db, $bssId, $sucursalId] = auth_test_preparar();

    $usuarioAdmin = auth_test_usuario($db, $bssId, $sucursalId, '1');
    test_session(['id' => $usuarioAdmin, 'bss_id' => $bssId, 'nivel' => '1']);
    assert_true(
        auth_menu_permitido($db, $bssId, $usuarioAdmin, ['id' => 999999, 'modulo' => null]),
        'nivel 1 ve todo ítem sin módulo'
    );

    $usuarioLegacy = auth_test_usuario($db, $bssId, $sucursalId, '2');
    test_session([
        'id' => $usuarioLegacy,
        'bss_id' => $bssId,
        'nivel' => '2',
        'permisos' => [5 => 'ventas.php'],
    ]);
    assert_true(
        auth_menu_permitido($db, $bssId, $usuarioLegacy, ['id' => 5, 'modulo' => null]),
        'nivel 2 ve el ítem presente en la sesión'
    );
    assert_false(
        auth_menu_permitido($db, $bssId, $usuarioLegacy, ['id' => 6, 'modulo' => null]),
        'nivel 2 no ve un ítem ausente'
    );
    assert_false(
        auth_menu_permitido($db, $bssId, $usuarioLegacy, ['id' => 0, 'modulo' => null]),
        'un ítem sin id válido no se permite'
    );
});

/* ============================================================================
 * Sucursales
 * ==========================================================================*/

test('auth: sucursal permitida solo la propia, salvo admin', function (): void {
    [$db, $bssId, $sucursalId] = auth_test_preparar();

    $usuario = ['nivel' => '2', 'id_sucursal' => $sucursalId];
    assert_true(auth_sucursal_permitida($usuario, $sucursalId), 'el usuario accede a su sucursal');
    assert_false(auth_sucursal_permitida($usuario, $sucursalId + 1), 'no accede a otra sucursal');
    assert_false(auth_sucursal_permitida($usuario, 0), 'una sucursal inválida no se permite');

    $admin = ['nivel' => '1', 'id_sucursal' => null];
    assert_true(auth_sucursal_permitida($admin, $sucursalId), 'el admin accede a cualquier sucursal');
    assert_true(auth_sucursal_permitida($admin, 999999), 'el admin accede incluso a sucursales inexistentes en el chequeo');

    $usuarioSesion = ['nivel' => '2', 'sucursal' => $sucursalId];
    assert_true(auth_sucursal_permitida($usuarioSesion, $sucursalId), 'se acepta el dato de sesión sucursal');
});

/* ============================================================================
 * Menú con módulo
 * ==========================================================================*/

test('auth: ítem de menú con módulo exige ver del módulo', function (): void {
    [$db, $bssId, $sucursalId] = auth_test_preparar();
    $rolId = auth_test_rol($db, $bssId, 'Catálogo');
    auth_test_permiso($db, $rolId, 'catalogo', 'ver');
    $usuarioId = auth_test_usuario($db, $bssId, $sucursalId, '2', $rolId);

    assert_true(
        auth_menu_permitido($db, $bssId, $usuarioId, ['id' => 1, 'modulo' => 'catalogo']),
        'el módulo concedido se permite'
    );
    assert_false(
        auth_menu_permitido($db, $bssId, $usuarioId, ['id' => 2, 'modulo' => 'stock']),
        'un módulo sin permiso se deniega'
    );
    assert_false(
        auth_menu_permitido($db, $bssId, $usuarioId, ['id' => 3, 'modulo' => 'inventado']),
        'un módulo fuera de catálogo se deniega'
    );
});

/* ============================================================================
 * Caché y exigir
 * ==========================================================================*/

test('auth: la caché se conserva hasta auth_limpiar_cache', function (): void {
    [$db, $bssId, $sucursalId] = auth_test_preparar();
    $rolId = auth_test_rol($db, $bssId, 'Ventas');
    $usuarioId = auth_test_usuario($db, $bssId, $sucursalId, '2', $rolId);

    assert_false(auth_puede($db, $bssId, $usuarioId, 'ventas', 'ver'), 'al inicio está denegado');

    // Se concede el permiso después de haber cacheado el "no".
    auth_test_permiso($db, $rolId, 'ventas', 'ver');
    assert_false(
        auth_puede($db, $bssId, $usuarioId, 'ventas', 'ver'),
        'sin limpiar la caché sigue denegado'
    );

    auth_limpiar_cache();
    assert_true(
        auth_puede($db, $bssId, $usuarioId, 'ventas', 'ver'),
        'tras limpiar la caché se concede'
    );
});

test('auth: auth_exigir lanza RuntimeException en CLI', function (): void {
    [$db, $bssId, $sucursalId] = auth_test_preparar();
    $rolId = auth_test_rol($db, $bssId, 'Ventas');
    $usuarioId = auth_test_usuario($db, $bssId, $sucursalId, '2', $rolId);

    $error = assert_throws(
        function () use ($db, $bssId, $usuarioId): void {
            auth_exigir($db, $bssId, $usuarioId, 'ventas', 'ver');
        },
        RuntimeException::class,
        'sin permiso debe lanzar RuntimeException'
    );
    assert_same('Sin permiso', $error->getMessage(), 'mensaje de la excepción');

    $errorJson = assert_throws(
        function () use ($db, $bssId, $usuarioId): void {
            auth_exigir($db, $bssId, $usuarioId, 'ventas', 'eliminar', false);
        },
        RuntimeException::class,
        'en CLI también lanza con $json = false'
    );
    assert_same('Sin permiso', $errorJson->getMessage(), 'mensaje con $json = false');

    // Con el permiso concedido y la caché limpia, auth_exigir retorna sin lanzar.
    auth_test_permiso($db, $rolId, 'ventas', 'ver');
    auth_limpiar_cache();
    auth_exigir($db, $bssId, $usuarioId, 'ventas', 'ver');
    assert_true(true, 'auth_exigir retorna cuando el permiso existe');
});

test('auth: el mapa de páginas apunta a permisos válidos del catálogo', function (): void {
    assert_same(['usuarios', 'ver'], auth_pagina_requerida('usuarios.php'));
    assert_same(['roles', 'ver'], auth_pagina_requerida('roles.php'));
    assert_same(['auditoria', 'ver'], auth_pagina_requerida('auditoria.php'));
    assert_same(['configuracion', 'editar'], auth_pagina_requerida('configuracion.php'));
    assert_null(auth_pagina_requerida('mantener_sesion.php'));
    assert_null(auth_pagina_requerida('pagina_inexistente.php'));

    $catalogo = auth_catalogo();
    foreach (auth_mapa_paginas() as $pagina => $permiso) {
        assert_true(
            isset($catalogo[$permiso[0]][$permiso[1]]),
            'la página ' . $pagina . ' exige un permiso que no existe en el catálogo'
        );
    }
});

test('auth: auth_exigir_endpoint respeta el modo legacy', function (): void {
    $db = test_db();
    test_reset('negocio', 'roles', 'rol_permisos', 'usuarios', 'sucursales');
    $bss = test_seed_negocio(1);
    $sucursal = test_seed_sucursal($bss);

    $hash = password_hash('Clave2026', PASSWORD_DEFAULT);
    $nivel = '2';
    $usuario = 'legacy';
    $status = 0;
    $stmt = $db->prepare(
        'INSERT INTO `usuarios` (`nombre`, `usuario`, `nivel`, `contrasena`, `status`, `bss_id`, `id_sucursal`)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('ssssiii', $nombre, $usuario, $nivel, $hash, $status, $bss, $sucursal);
    $nombre = 'Legacy';
    $stmt->execute();
    $id = (int) $db->insert_id;
    $stmt->close();

    test_session(['id' => $id, 'bss_id' => $bss, 'nivel' => '2', 'permisos' => []]);
    auth_limpiar_cache();

    // Sin rol: no se bloquea (comportamiento anterior).
    auth_exigir_endpoint($db, $bss, $id, 'stock', 'editar');

    // Con rol sin permiso: se bloquea.
    $rol = roles_crear($db, $bss, 'Solo lectura');
    $db->query('UPDATE `usuarios` SET `rol_id` = ' . (int) $rol . ' WHERE `id` = ' . (int) $id);
    $_SESSION['rol_id'] = $rol;
    auth_limpiar_cache();

    assert_throws(
        fn() => auth_exigir_endpoint($db, $bss, $id, 'stock', 'editar'),
        RuntimeException::class,
        'un usuario con rol sin permiso debe ser bloqueado'
    );

    // Administrador: siempre pasa.
    test_session(['id' => $id, 'bss_id' => $bss, 'nivel' => '1']);
    auth_limpiar_cache();
    auth_exigir_endpoint($db, $bss, $id, 'stock', 'editar');
});
