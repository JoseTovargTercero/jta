<?php
/**
 * Pruebas del propio arnés y de la migración 000.
 * Sirven de humo: si esto falla, ninguna otra prueba es fiable.
 */

declare(strict_types=1);

test('arnés: jta_test carga el esquema y las migraciones', function (): void {
    $db = test_db();

    $res = $db->query("SHOW TABLES LIKE 'roles'");
    assert_same(1, $res->num_rows, 'debe existir la tabla roles');

    $res = $db->query("SHOW TABLES LIKE 'auditoria'");
    assert_same(1, $res->num_rows, 'debe existir la tabla auditoria');

    $res = $db->query("SHOW COLUMNS FROM `usuarios` LIKE 'rol_id'");
    assert_same(1, $res->num_rows, 'usuarios debe tener rol_id');

    $res = $db->query("SHOW COLUMNS FROM `menu` LIKE 'modulo'");
    assert_same(1, $res->num_rows, 'menu debe tener modulo');
});

test('migración 000: siembra los roles base por negocio', function (): void {
    $db = test_db();
    test_reset('negocio', 'roles', 'rol_permisos', 'auditoria');

    $bss = test_seed_negocio(7);
    jta_ejecutar_sql($db, JTA_ROOT . '/sql/migracion_000_fase0_roles_permisos_auditoria.sql');

    $stmt = $db->prepare('SELECT nombre, es_admin FROM `roles` WHERE bss_id = ? ORDER BY nombre');
    $stmt->bind_param('i', $bss);
    $stmt->execute();
    $roles = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    assert_count(4, $roles, 'deben sembrarse cuatro roles');
    $nombres = array_column($roles, 'nombre');
    assert_true(in_array('Administrador', $nombres, true), 'falta el rol Administrador');
    assert_true(in_array('Ventas', $nombres, true), 'falta el rol Ventas');
    assert_true(in_array('Almacén', $nombres, true), 'falta el rol Almacén');
    assert_true(in_array('Contabilidad', $nombres, true), 'falta el rol Contabilidad');

    $admins = array_values(array_filter($roles, static fn(array $r): bool => $r['nombre'] === 'Administrador'));
    assert_same(1, (int) $admins[0]['es_admin'], 'Administrador debe ser es_admin');
});

test('migración 000: es idempotente', function (): void {
    $db = test_db();
    test_reset('negocio', 'roles', 'rol_permisos', 'auditoria', 'menu');

    test_seed_negocio(8);
    $ruta = JTA_ROOT . '/sql/migracion_000_fase0_roles_permisos_auditoria.sql';
    jta_ejecutar_sql($db, $ruta);
    jta_ejecutar_sql($db, $ruta);

    $stmt = $db->prepare('SELECT COUNT(*) AS total FROM `roles` WHERE bss_id = ?');
    $stmt->bind_param('i', $bss);
    $bss = 8;
    $stmt->execute();
    $total = (int) $stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();

    assert_same(4, $total, 'ejecutar dos veces no debe duplicar roles');

    $res = $db->query("SELECT COUNT(*) AS total FROM `menu` WHERE `dir` = 'usuarios.php'");
    assert_same(1, (int) $res->fetch_assoc()['total'], 'el ítem de menú Usuarios no debe duplicarse');

    $res = $db->query("SELECT COUNT(*) AS total FROM `menu` WHERE `dir` = 'roles.php'");
    assert_same(1, (int) $res->fetch_assoc()['total'], 'el ítem de menú Roles no debe duplicarse');
});

test('migración 000: agrega los reportes al menú', function (): void {
    $db = test_db();
    $esperados = [
        '../build/pdf/reporteDia.php',
        '../build/pdf/reporteSemana.php',
        '../build/pdf/reporteMes.php',
        '../build/pdf/reporteAno.php',
        '../build/pdf/stock.php',
        '../build/pdf/productos.php',
        '../build/pdf/precio.php',
    ];

    $stmt = $db->prepare("SELECT COUNT(*) AS total FROM `menu` WHERE `dir` = ?");
    foreach ($esperados as $dir) {
        $stmt->bind_param('s', $dir);
        $stmt->execute();
        $total = (int) $stmt->get_result()->fetch_assoc()['total'];
        assert_same(1, $total, 'falta el reporte en el menú: ' . $dir);
    }
    $stmt->close();
});
