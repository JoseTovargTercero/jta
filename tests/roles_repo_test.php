<?php
/**
 * Pruebas de configurar/roles_repo.php (integración sobre la base de pruebas).
 */

require_once JTA_ROOT . '/configurar/roles_repo.php';

/**
 * Limpia las tablas del dominio y siembra el negocio 1.
 */
function roles_prueba_preparar(): mysqli
{
    test_reset('negocio', 'roles', 'rol_permisos', 'usuarios', 'sucursales');
    test_seed_negocio(1);

    return test_db();
}

/**
 * Inserta un usuario directo con el rol indicado (para probar el borrado).
 */
function roles_prueba_asignar_usuario(mysqli $db, int $bssId, int $rolId): int
{
    $sucursal = test_seed_sucursal($bssId);
    $nombre = 'Usuario de prueba';
    $usuario = 'usuario_rol_' . $rolId;
    $hash = password_hash('Clave2026', PASSWORD_DEFAULT);
    $nivel = '2';

    $stmt = $db->prepare(
        'INSERT INTO `usuarios`
            (`nombre`, `usuario`, `contrasena`, `bss_id`, `id_sucursal`, `nivel`, `rol_id`, `status`)
         VALUES (?, ?, ?, ?, ?, ?, ?, 1)'
    );
    $stmt->bind_param('sssiisi', $nombre, $usuario, $hash, $bssId, $sucursal, $nivel, $rolId);
    $stmt->execute();
    $id = (int) $db->insert_id;
    $stmt->close();

    return $id;
}

test('roles: crear devuelve el id y guarda los datos recortados', function (): void {
    $db = roles_prueba_preparar();

    $id = roles_crear($db, 1, '  Cajero  ', '  Atención al cliente  ');
    assert_true($id > 0);

    $rol = roles_obtener($db, 1, $id);
    assert_not_null($rol);
    assert_same($id, $rol['id']);
    assert_same(1, $rol['bss_id']);
    assert_same('Cajero', $rol['nombre']);
    assert_same('Atención al cliente', $rol['descripcion']);
    assert_same(0, $rol['es_admin']);
    assert_same(1, $rol['activo']);
    assert_same([], $rol['permisos']);

    $vacio = assert_throws(fn() => roles_crear($db, 1, '   '), RuntimeException::class);
    assert_contains('obligatorio', $vacio->getMessage());
});

test('roles: rechaza un nombre duplicado en el mismo negocio', function (): void {
    $db = roles_prueba_preparar();
    roles_crear($db, 1, 'Cajero');

    $error = assert_throws(fn() => roles_crear($db, 1, 'Cajero'), RuntimeException::class);
    assert_contains('Ya existe', $error->getMessage());
});

test('roles: permite el mismo nombre en otro negocio', function (): void {
    $db = roles_prueba_preparar();
    test_seed_negocio(2);

    $idUno = roles_crear($db, 1, 'Cajero');
    $idDos = roles_crear($db, 2, 'Cajero');

    assert_not_same($idUno, $idDos);
    assert_not_null(roles_obtener($db, 1, $idUno));
    assert_not_null(roles_obtener($db, 2, $idDos));
});

test('roles: listar solo activos filtra los inactivos', function (): void {
    $db = roles_prueba_preparar();
    $activo = roles_crear($db, 1, 'Activo');
    $inactivo = roles_crear($db, 1, 'Inactivo');
    roles_actualizar($db, 1, $inactivo, 'Inactivo', 'Se dio de baja', false);

    $todos = roles_listar($db, 1);
    assert_count(2, $todos);

    $soloActivos = roles_listar($db, 1, true);
    assert_count(1, $soloActivos);
    assert_same($activo, $soloActivos[0]['id']);
    assert_same('Activo', $soloActivos[0]['nombre']);
});

test('roles: obtener devuelve la fila más la matriz de permisos', function (): void {
    $db = roles_prueba_preparar();
    $id = roles_crear($db, 1, 'Supervisor');

    roles_guardar_permisos($db, 1, $id, ['ventas.ver', 'clientes.crear']);

    $rol = roles_obtener($db, 1, $id);
    assert_not_null($rol);
    assert_key('permisos', $rol);
    assert_count(2, $rol['permisos']);
    assert_key('ventas.ver', $rol['permisos']);
    assert_key('clientes.crear', $rol['permisos']);
    assert_true($rol['permisos']['ventas.ver']);
});

test('roles: actualizar cambia nombre, descripción y estado sin tocar es_admin', function (): void {
    $db = roles_prueba_preparar();
    $id = roles_crear($db, 1, 'Vendedor', 'Descripción vieja');

    $ok = roles_actualizar($db, 1, $id, 'Vendedor de mostrador', 'Descripción nueva', false);
    assert_true($ok);

    $rol = roles_obtener($db, 1, $id);
    assert_same('Vendedor de mostrador', $rol['nombre']);
    assert_same('Descripción nueva', $rol['descripcion']);
    assert_same(0, $rol['activo']);
    assert_same(0, $rol['es_admin']);
});

test('roles: eliminar un rol sin usuarios lo borra con sus permisos', function (): void {
    $db = roles_prueba_preparar();
    $id = roles_crear($db, 1, 'Temporal');
    roles_guardar_permisos($db, 1, $id, ['ventas.ver']);

    assert_true(roles_eliminar($db, 1, $id));
    assert_null(roles_obtener($db, 1, $id));

    $stmt = $db->prepare('SELECT COUNT(*) AS total FROM `rol_permisos` WHERE `rol_id` = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $total = (int) $stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();
    assert_same(0, $total);
});

test('roles: no elimina un rol con usuarios asignados', function (): void {
    $db = roles_prueba_preparar();
    $id = roles_crear($db, 1, 'Cajero');
    roles_prueba_asignar_usuario($db, 1, $id);

    assert_same(1, roles_usuarios_asignados($db, 1, $id));

    $error = assert_throws(fn() => roles_eliminar($db, 1, $id), RuntimeException::class);
    assert_contains('usuarios asignados', $error->getMessage());
    assert_not_null(roles_obtener($db, 1, $id));
});

test('roles: guardar la matriz reemplaza la anterior', function (): void {
    $db = roles_prueba_preparar();
    $id = roles_crear($db, 1, 'Cambiante');

    roles_guardar_permisos($db, 1, $id, ['ventas.ver', 'ventas.crear', 'clientes.ver']);
    $primera = roles_obtener($db, 1, $id);
    assert_count(3, $primera['permisos']);

    roles_guardar_permisos($db, 1, $id, ['stock.ver' => true, 'stock.editar' => false]);
    $segunda = roles_obtener($db, 1, $id);
    assert_count(1, $segunda['permisos']);
    assert_key('stock.ver', $segunda['permisos']);
    assert_false(array_key_exists('stock.editar', $segunda['permisos']));
    assert_false(array_key_exists('ventas.ver', $segunda['permisos']));

    $stmt = $db->prepare('SELECT COUNT(*) AS total FROM `rol_permisos` WHERE `rol_id` = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $total = (int) $stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();
    assert_same(1, $total);
});

test('roles: guardar permisos descarta claves inválidas o fuera de formato', function (): void {
    $db = roles_prueba_preparar();
    $id = roles_crear($db, 1, 'Depurado');

    roles_guardar_permisos($db, 1, $id, [
        'ventas.ver',
        'Ventas.Ver',
        'ventas.ver.extra',
        'sin_punto',
        'ventas ver',
        '',
        'roles.editar',
    ]);

    $rol = roles_obtener($db, 1, $id);
    assert_count(2, $rol['permisos']);
    assert_key('ventas.ver', $rol['permisos']);
    assert_key('roles.editar', $rol['permisos']);
});

test('roles: aislamiento por negocio', function (): void {
    $db = roles_prueba_preparar();
    $id = roles_crear($db, 1, 'Privado');
    test_seed_negocio(2);

    assert_count(0, roles_listar($db, 2));
    assert_null(roles_obtener($db, 2, $id));
    assert_same(0, roles_usuarios_asignados($db, 2, $id));

    assert_throws(fn() => roles_actualizar($db, 2, $id, 'Ajeno'), RuntimeException::class);
    assert_throws(fn() => roles_eliminar($db, 2, $id), RuntimeException::class);
    assert_throws(fn() => roles_guardar_permisos($db, 2, $id, ['ventas.ver']), RuntimeException::class);
});

test('roles: el rol administrador no se puede desactivar ni eliminar', function (): void {
    $db = roles_prueba_preparar();
    $id = roles_crear($db, 1, 'Administrador');

    $stmt = $db->prepare('UPDATE `roles` SET `es_admin` = 1 WHERE `id` = ? AND `bss_id` = 1');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();

    $error = assert_throws(
        fn() => roles_actualizar($db, 1, $id, 'Administrador', '', false),
        RuntimeException::class,
        'no se puede desactivar el rol administrador'
    );
    assert_contains('administrador', strtolower($error->getMessage()));

    assert_throws(
        fn() => roles_eliminar($db, 1, $id),
        RuntimeException::class,
        'no se puede eliminar el rol administrador'
    );

    $rol = roles_obtener($db, 1, $id);
    assert_same(1, $rol['activo'], 'el rol administrador sigue activo');
});
