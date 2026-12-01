<?php
/**
 * Pruebas de configurar/usuarios_repo.php (integración sobre la base de pruebas).
 */

require_once JTA_ROOT . '/configurar/roles_repo.php';
require_once JTA_ROOT . '/configurar/usuarios_repo.php';

/**
 * Limpia el dominio y siembra negocio, sucursal y un rol.
 *
 * @return array{0: mysqli, 1: int, 2: int}
 */
function usuarios_prueba_preparar(): array
{
    test_reset('usuarios', 'roles', 'rol_permisos', 'sucursales', 'negocio', 'auditoria');

    $db = test_db();
    test_seed_negocio(1);
    $sucursal = test_seed_sucursal(1, 'Centro');
    $rol = roles_crear($db, 1, 'Ventas de prueba');

    return [$db, $sucursal, $rol];
}

/**
 * Datos válidos de un usuario nivel 2.
 *
 * @param array<string, mixed> $cambios
 * @return array<string, mixed>
 */
function usuarios_prueba_datos(int $sucursalId, ?int $rolId = null, array $cambios = []): array
{
    $datos = [
        'nombre' => 'Ana Pérez',
        'usuario' => 'ana',
        'email' => 'ana@ejemplo.com',
        'nivel' => '2',
        'rol_id' => $rolId,
        'id_sucursal' => $sucursalId,
        'contrasena' => 'Clave2026',
    ];

    return array_merge($datos, $cambios);
}

/**
 * Lee el hash actual de un usuario (solo para comprobar que no cambia).
 */
function usuarios_prueba_hash(mysqli $db, int $usuarioId): string
{
    $stmt = $db->prepare('SELECT `contrasena` FROM `usuarios` WHERE `id` = ?');
    $stmt->bind_param('i', $usuarioId);
    $stmt->execute();
    $hash = (string) $stmt->get_result()->fetch_assoc()['contrasena'];
    $stmt->close();

    return $hash;
}

test('usuarios: crear devuelve el id, guarda el hash y queda activo', function (): void {
    [$db, $sucursal, $rol] = usuarios_prueba_preparar();

    $id = usuarios_crear($db, 1, usuarios_prueba_datos($sucursal, $rol));
    assert_true($id > 0);

    $usuario = usuarios_obtener($db, 1, $id);
    assert_not_null($usuario);
    assert_same('ana', $usuario['usuario']);
    assert_same('Ana Pérez', $usuario['nombre']);
    assert_same('ana@ejemplo.com', $usuario['email']);
    assert_same('2', $usuario['nivel']);
    assert_same(0, $usuario['status'], 'status 0 es activo en este sistema');
    assert_same(0, $usuario['debe_cambiar_clave']);
    assert_same($rol, $usuario['rol_id']);

    $hash = usuarios_prueba_hash($db, $id);
    assert_true(password_verify('Clave2026', $hash));
    assert_not_same('Clave2026', $hash);
});

test('usuarios: obtener y listar nunca devuelven la contraseña', function (): void {
    [$db, $sucursal, $rol] = usuarios_prueba_preparar();
    $id = usuarios_crear($db, 1, usuarios_prueba_datos($sucursal, $rol));

    $usuario = usuarios_obtener($db, 1, $id);
    assert_false(array_key_exists('contrasena', $usuario));

    $lista = usuarios_listar($db, 1);
    assert_count(1, $lista);
    assert_false(array_key_exists('contrasena', $lista[0]));
});

test('usuarios: rechaza un usuario duplicado en el mismo negocio', function (): void {
    [$db, $sucursal, $rol] = usuarios_prueba_preparar();
    usuarios_crear($db, 1, usuarios_prueba_datos($sucursal, $rol));

    $datos = usuarios_prueba_datos($sucursal, $rol, ['nombre' => 'Otra Ana']);
    $error = assert_throws(fn() => usuarios_crear($db, 1, $datos), RuntimeException::class);
    assert_contains('Ya existe', $error->getMessage());
});

test('usuarios: permite el mismo usuario en otro negocio y aísla por bss', function (): void {
    [$db, $sucursal, $rol] = usuarios_prueba_preparar();
    $idUno = usuarios_crear($db, 1, usuarios_prueba_datos($sucursal, $rol));

    test_seed_negocio(2);
    $sucursalDos = test_seed_sucursal(2, 'Sucursal dos');
    $rolDos = roles_crear($db, 2, 'Ventas de prueba');
    $idDos = usuarios_crear($db, 2, usuarios_prueba_datos($sucursalDos, $rolDos));

    assert_not_same($idUno, $idDos);
    assert_null(usuarios_obtener($db, 2, $idUno), 'un usuario de otro negocio no se ve');
    assert_null(usuarios_obtener($db, 1, $idDos));
    assert_count(0, usuarios_listar($db, 3));
});

test('usuarios: validar rechaza un correo inválido', function (): void {
    [$db, $sucursal, $rol] = usuarios_prueba_preparar();

    $datos = usuarios_prueba_datos($sucursal, $rol, ['email' => 'correo-malo']);
    $resultado = usuarios_validar($db, 1, $datos);
    assert_false($resultado['ok']);
    assert_true($resultado['errores'] !== []);
    assert_contains('correo', implode(' ', $resultado['errores']));

    assert_throws(fn() => usuarios_crear($db, 1, $datos), RuntimeException::class);
});

test('usuarios: rechaza un rol de otro negocio o inactivo', function (): void {
    [$db, $sucursal, $rol] = usuarios_prueba_preparar();
    test_seed_negocio(2);
    $rolAjeno = roles_crear($db, 2, 'Rol ajeno');

    $datos = usuarios_prueba_datos($sucursal, $rolAjeno);
    $resultado = usuarios_validar($db, 1, $datos);
    assert_false($resultado['ok']);
    assert_contains('rol', implode(' ', $resultado['errores']));
    assert_throws(fn() => usuarios_crear($db, 1, $datos), RuntimeException::class);

    roles_actualizar($db, 1, $rol, 'Ventas de prueba', '', false);
    $inactivo = usuarios_validar($db, 1, usuarios_prueba_datos($sucursal, $rol));
    assert_false($inactivo['ok'], 'un rol inactivo no debe asignarse');
});

test('usuarios: rechaza una sucursal de otro negocio', function (): void {
    [$db, $sucursal, $rol] = usuarios_prueba_preparar();
    test_seed_negocio(2);
    $sucursalAjena = test_seed_sucursal(2, 'Sucursal ajena');

    $datos = usuarios_prueba_datos($sucursalAjena, $rol);
    $resultado = usuarios_validar($db, 1, $datos);
    assert_false($resultado['ok']);
    assert_contains('sucursal', implode(' ', $resultado['errores']));
    assert_throws(fn() => usuarios_crear($db, 1, $datos), RuntimeException::class);
});

test('usuarios: actualizar sin contraseña no cambia el hash', function (): void {
    [$db, $sucursal, $rol] = usuarios_prueba_preparar();
    $id = usuarios_crear($db, 1, usuarios_prueba_datos($sucursal, $rol));
    $hashAntes = usuarios_prueba_hash($db, $id);

    $datos = usuarios_prueba_datos($sucursal, $rol, [
        'nombre' => 'Ana Actualizada',
        'email' => 'nueva@ejemplo.com',
        'contrasena' => '',
    ]);
    assert_true(usuarios_actualizar($db, 1, $id, $datos, 999));

    $usuario = usuarios_obtener($db, 1, $id);
    assert_same('Ana Actualizada', $usuario['nombre']);
    assert_same('nueva@ejemplo.com', $usuario['email']);
    assert_same($hashAntes, usuarios_prueba_hash($db, $id));

    $sinClave = usuarios_prueba_datos($sucursal, $rol, ['nombre' => 'Ana Sin Clave']);
    unset($sinClave['contrasena']);
    assert_true(usuarios_actualizar($db, 1, $id, $sinClave, 999));
    assert_same($hashAntes, usuarios_prueba_hash($db, $id));
});

test('usuarios: actualizar con contraseña nueva cambia el hash', function (): void {
    [$db, $sucursal, $rol] = usuarios_prueba_preparar();
    $id = usuarios_crear($db, 1, usuarios_prueba_datos($sucursal, $rol));
    $hashAntes = usuarios_prueba_hash($db, $id);

    $datos = usuarios_prueba_datos($sucursal, $rol, ['contrasena' => 'NuevaClave9']);
    assert_true(usuarios_actualizar($db, 1, $id, $datos, 999));

    $hashDespues = usuarios_prueba_hash($db, $id);
    assert_not_same($hashAntes, $hashDespues);
    assert_true(password_verify('NuevaClave9', $hashDespues));
    assert_false(password_verify('Clave2026', $hashDespues));
});

test('usuarios: un actor no puede desactivarse ni degradarse a sí mismo', function (): void {
    [$db, $sucursal, $rol] = usuarios_prueba_preparar();
    $id = usuarios_crear($db, 1, usuarios_prueba_datos($sucursal, $rol));

    assert_throws(
        fn() => usuarios_alternar_estado($db, 1, $id, $id),
        RuntimeException::class,
        'auto-desactivación'
    );
    assert_same(0, usuarios_obtener($db, 1, $id)['status']);

    $conStatus = usuarios_prueba_datos($sucursal, $rol, ['status' => 1]);
    assert_throws(
        fn() => usuarios_actualizar($db, 1, $id, $conStatus, $id),
        RuntimeException::class,
        'auto-desactivación por actualización'
    );

    $adminId = usuarios_crear($db, 1, usuarios_prueba_datos($sucursal, null, [
        'nombre' => 'Jefe',
        'usuario' => 'jefe',
        'email' => 'jefe@ejemplo.com',
        'nivel' => '1',
    ]));
    $degradado = usuarios_prueba_datos($sucursal, $rol, [
        'nombre' => 'Jefe',
        'usuario' => 'jefe',
        'email' => 'jefe@ejemplo.com',
        'nivel' => '1',
    ]);
    // Se degrada a nivel 2 desde su propia sesión.
    $degradado['nivel'] = '2';
    assert_throws(
        fn() => usuarios_actualizar($db, 1, $adminId, $degradado, $adminId),
        RuntimeException::class,
        'auto-degradación'
    );
});

test('usuarios: no se puede dejar el negocio sin nivel 1 activo', function (): void {
    [$db, $sucursal, $rol] = usuarios_prueba_preparar();
    $adminId = usuarios_crear($db, 1, usuarios_prueba_datos($sucursal, null, [
        'nombre' => 'Jefe',
        'usuario' => 'jefe',
        'email' => 'jefe@ejemplo.com',
        'nivel' => '1',
    ]));
    $otroId = usuarios_crear($db, 1, usuarios_prueba_datos($sucursal, $rol, [
        'nombre' => 'Beto',
        'usuario' => 'beto',
        'email' => 'beto@ejemplo.com',
    ]));

    $degradado = usuarios_prueba_datos($sucursal, $rol, [
        'nombre' => 'Jefe',
        'usuario' => 'jefe',
        'email' => 'jefe@ejemplo.com',
        'nivel' => '2',
    ]);
    $error = assert_throws(
        fn() => usuarios_actualizar($db, 1, $adminId, $degradado, $otroId),
        RuntimeException::class
    );
    assert_contains('administrador', $error->getMessage());

    // El propio administrador tampoco puede degradarse ni desactivarse.
    assert_throws(
        fn() => usuarios_actualizar($db, 1, $adminId, $degradado, $adminId),
        RuntimeException::class,
        'no debe degradarse a sí mismo'
    );

    assert_throws(
        fn() => usuarios_alternar_estado($db, 1, $adminId, $adminId),
        RuntimeException::class,
        'no debe desactivarse a sí mismo'
    );
    assert_same(0, usuarios_obtener($db, 1, $adminId)['status']);
    assert_same('1', usuarios_obtener($db, 1, $adminId)['nivel']);

    // Con un segundo administrador activo la desactivación sí se permite.
    $segundoAdmin = usuarios_crear($db, 1, usuarios_prueba_datos($sucursal, null, [
        'nombre' => 'Jefa',
        'usuario' => 'jefa',
        'email' => 'jefa@ejemplo.com',
        'nivel' => '1',
    ]));
    assert_true(usuarios_alternar_estado($db, 1, $adminId, $segundoAdmin));
    assert_same(1, usuarios_obtener($db, 1, $adminId)['status']);
});

test('usuarios: cambiar clave aplica la política y limpia debe_cambiar_clave', function (): void {
    [$db, $sucursal, $rol] = usuarios_prueba_preparar();
    $id = usuarios_crear($db, 1, usuarios_prueba_datos($sucursal, $rol, ['debe_cambiar_clave' => 1]));
    assert_same(1, usuarios_obtener($db, 1, $id)['debe_cambiar_clave']);

    assert_true(usuarios_cambiar_clave($db, 1, $id, 'OtraClave9'));
    $usuario = usuarios_obtener($db, 1, $id);
    assert_same(0, $usuario['debe_cambiar_clave']);
    assert_true(password_verify('OtraClave9', usuarios_prueba_hash($db, $id)));

    $hashAntes = usuarios_prueba_hash($db, $id);
    assert_throws(fn() => usuarios_cambiar_clave($db, 1, $id, '12345678'), RuntimeException::class);
    assert_same($hashAntes, usuarios_prueba_hash($db, $id), 'una clave inválida no debe guardarse');
});

test('usuarios: resetear clave marca debe_cambiar_clave', function (): void {
    [$db, $sucursal, $rol] = usuarios_prueba_preparar();
    $id = usuarios_crear($db, 1, usuarios_prueba_datos($sucursal, $rol));
    assert_same(0, usuarios_obtener($db, 1, $id)['debe_cambiar_clave']);

    assert_true(usuarios_resetear_clave($db, 1, $id, 'ResetClave9'));
    $usuario = usuarios_obtener($db, 1, $id);
    assert_same(1, $usuario['debe_cambiar_clave']);
    assert_true(password_verify('ResetClave9', usuarios_prueba_hash($db, $id)));

    assert_throws(fn() => usuarios_resetear_clave($db, 1, $id, 'corta'), RuntimeException::class);
});

test('usuarios: alternar estado invierte entre activo e inactivo', function (): void {
    [$db, $sucursal, $rol] = usuarios_prueba_preparar();
    $id = usuarios_crear($db, 1, usuarios_prueba_datos($sucursal, $rol));
    assert_same(0, usuarios_obtener($db, 1, $id)['status']);

    assert_true(usuarios_alternar_estado($db, 1, $id, null));
    assert_same(1, usuarios_obtener($db, 1, $id)['status']);

    assert_true(usuarios_alternar_estado($db, 1, $id, null));
    assert_same(0, usuarios_obtener($db, 1, $id)['status']);
});

test('usuarios: filtros q, rol_id y status con orden por nombre', function (): void {
    [$db, $sucursal, $rol] = usuarios_prueba_preparar();
    $rolDos = roles_crear($db, 1, 'Almacén de prueba');

    $ana = usuarios_crear($db, 1, usuarios_prueba_datos($sucursal, $rol));
    $beto = usuarios_crear($db, 1, usuarios_prueba_datos($sucursal, $rol, [
        'nombre' => 'Beto Ruiz',
        'usuario' => 'beto',
        'email' => 'beto@ejemplo.com',
    ]));
    $carla = usuarios_crear($db, 1, usuarios_prueba_datos($sucursal, $rolDos, [
        'nombre' => 'Carla Díaz',
        'usuario' => 'carla',
        'email' => 'carla@otro.com',
    ]));
    usuarios_alternar_estado($db, 1, $beto, null);

    $todos = usuarios_listar($db, 1);
    assert_count(3, $todos);
    assert_same(['Ana Pérez', 'Beto Ruiz', 'Carla Díaz'], array_column($todos, 'nombre'));
    assert_same('Ventas de prueba', $todos[0]['rol_nombre']);
    assert_same('Centro', $todos[0]['sucursal_nombre']);

    $porNombre = usuarios_listar($db, 1, ['q' => 'bet']);
    assert_count(1, $porNombre);
    assert_same($beto, $porNombre[0]['id']);

    $porEmail = usuarios_listar($db, 1, ['q' => 'ana@']);
    assert_count(1, $porEmail);
    assert_same($ana, $porEmail[0]['id']);

    $porUsuario = usuarios_listar($db, 1, ['q' => 'carla']);
    assert_count(1, $porUsuario);
    assert_same($carla, $porUsuario[0]['id']);

    $porRol = usuarios_listar($db, 1, ['rol_id' => $rol]);
    assert_count(2, $porRol);

    $activos = usuarios_listar($db, 1, ['status' => 0]);
    assert_count(2, $activos);

    $inactivos = usuarios_listar($db, 1, ['status' => 1]);
    assert_count(1, $inactivos);
    assert_same($beto, $inactivos[0]['id']);
});

test('usuarios: el listado se limita a 200 filas', function (): void {
    [$db, $sucursal, $rol] = usuarios_prueba_preparar();

    $hash = password_hash('Clave2026', PASSWORD_DEFAULT);
    $nivel = '2';
    $status = 0;
    $bssId = 1;
    $stmt = $db->prepare(
        'INSERT INTO `usuarios`
            (`nombre`, `usuario`, `email`, `nivel`, `contrasena`, `status`, `bss_id`, `id_sucursal`, `rol_id`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    for ($i = 0; $i < 205; $i++) {
        $nombre = 'Usuario ' . str_pad((string) $i, 3, '0', STR_PAD_LEFT);
        $usuario = 'usuario' . $i;
        $email = 'usuario' . $i . '@ejemplo.com';
        $stmt->bind_param(
            'sssssiiii',
            $nombre,
            $usuario,
            $email,
            $nivel,
            $hash,
            $status,
            $bssId,
            $sucursal,
            $rol
        );
        $stmt->execute();
    }
    $stmt->close();

    assert_count(200, usuarios_listar($db, 1));
});

test('usuarios: un nivel 2 no puede ascender ni gestionar administradores', function (): void {
    [$db, $sucursal, $rol] = usuarios_prueba_preparar();

    $vendedor = usuarios_crear($db, 1, usuarios_prueba_datos($sucursal, $rol, [
        'nombre' => 'Vendedor',
        'usuario' => 'vendedor',
        'email' => 'vendedor@ejemplo.com',
    ]));

    $admin = usuarios_crear($db, 1, usuarios_prueba_datos($sucursal, null, [
        'nombre' => 'Jefe',
        'usuario' => 'jefe',
        'email' => 'jefe@ejemplo.com',
        'nivel' => '1',
    ]));

    $autopromocion = usuarios_prueba_datos($sucursal, $rol, [
        'nombre' => 'Vendedor',
        'usuario' => 'vendedor',
        'email' => 'vendedor@ejemplo.com',
        'nivel' => '1',
        'contrasena' => '',
    ]);
    assert_throws(
        fn() => usuarios_actualizar($db, 1, $vendedor, $autopromocion, $vendedor),
        RuntimeException::class,
        'un nivel 2 no puede ascenderse a nivel 1'
    );

    $editarAdmin = usuarios_prueba_datos($sucursal, $rol, [
        'nombre' => 'Jefe',
        'usuario' => 'jefe2',
        'email' => 'jefe@ejemplo.com',
        'contrasena' => '',
    ]);
    assert_throws(
        fn() => usuarios_actualizar($db, 1, $admin, $editarAdmin, $vendedor),
        RuntimeException::class,
        'un nivel 2 no puede editar a un administrador'
    );

    assert_throws(
        fn() => usuarios_resetear_clave($db, 1, $admin, 'NuevaClave9', $vendedor),
        RuntimeException::class,
        'un nivel 2 no puede resetear la clave de un administrador'
    );

    assert_throws(
        fn() => usuarios_alternar_estado($db, 1, $admin, $vendedor),
        RuntimeException::class,
        'un nivel 2 no puede desactivar a un administrador'
    );

    assert_same('1', usuarios_obtener($db, 1, $admin)['nivel']);
    assert_same(0, usuarios_obtener($db, 1, $admin)['status']);
});
