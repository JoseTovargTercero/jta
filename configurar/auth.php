<?php
/**
 * Núcleo de autorización por módulo y acción.
 *
 * - El catálogo de permisos vive aquí (una sola fuente de verdad versionada).
 * - Clave de permiso: "modulo.accion".
 * - nivel = 1 sigue siendo superusuario (comparación laxa con '1').
 * - Un rol es_admin = 1 y activo = 1 concede todo.
 * - Un rol normal y activo concede solo lo marcado con permitido = 1.
 * - Usuario nivel 2 sin rol: compatibilidad legacy con $_SESSION['permisos']
 *   (indexado por id de menú, valor = dir) y solo se permite la acción 'ver'.
 * - Todo el aislamiento se valida contra el bss_id del usuario y del rol.
 *
 * Este archivo NO inicia sesión ni emite salida: lo incluye quien ya tiene
 * la sesión iniciada. Tampoco abre conexiones: la conexión se recibe siempre.
 */

/**
 * Catálogo de permisos: módulo => [acción => etiqueta].
 */
function auth_catalogo(): array
{
    static $catalogo = null;

    if ($catalogo === null) {
        $catalogo = [
            'usuarios' => [
                'ver' => 'Ver',
                'crear' => 'Crear',
                'editar' => 'Editar',
                'eliminar' => 'Eliminar',
                'reset' => 'Restablecer clave',
            ],
            'roles' => [
                'ver' => 'Ver',
                'editar' => 'Editar',
            ],
            'auditoria' => [
                'ver' => 'Ver',
            ],
            'ventas' => [
                'ver' => 'Ver',
                'crear' => 'Crear',
                'editar' => 'Editar',
                'eliminar' => 'Eliminar',
                'exportar' => 'Exportar',
            ],
            'catalogo' => [
                'ver' => 'Ver',
                'crear' => 'Crear',
                'editar' => 'Editar',
                'eliminar' => 'Eliminar',
            ],
            'stock' => [
                'ver' => 'Ver',
                'editar' => 'Editar',
                'transferir' => 'Transferir',
            ],
            'pedidos' => [
                'ver' => 'Ver',
                'editar' => 'Editar',
                'aprobar' => 'Aprobar',
            ],
            'clientes' => [
                'ver' => 'Ver',
                'crear' => 'Crear',
                'editar' => 'Editar',
                'eliminar' => 'Eliminar',
                'exportar' => 'Exportar',
            ],
            'pagos' => [
                'ver' => 'Ver',
                'crear' => 'Registrar',
                'verificar' => 'Verificar',
                'reembolsar' => 'Reembolsar',
            ],
            'facturacion' => [
                'ver' => 'Ver',
                'emitir' => 'Emitir',
                'anular' => 'Anular',
            ],
            'envios' => [
                'ver' => 'Ver',
                'editar' => 'Editar',
                'liquidar' => 'Liquidar',
            ],
            'promociones' => [
                'ver' => 'Ver',
                'crear' => 'Crear',
                'editar' => 'Editar',
                'eliminar' => 'Eliminar',
            ],
            'reportes' => [
                'ver' => 'Ver',
                'exportar' => 'Exportar',
            ],
            'configuracion' => [
                'ver' => 'Ver',
                'editar' => 'Editar',
            ],
        ];
    }

    return $catalogo;
}

/**
 * Lista plana de claves de permiso: ['modulo.accion', ...].
 */
function auth_catalogo_plano(): array
{
    static $plano = null;

    if ($plano === null) {
        $plano = [];
        foreach (auth_catalogo() as $modulo => $acciones) {
            foreach (array_keys($acciones) as $accion) {
                $plano[] = $modulo . '.' . $accion;
            }
        }
    }

    return $plano;
}

/**
 * Datos del usuario de la sesión actual, o null si no hay sesión de panel.
 */
function auth_usuario_actual(): ?array
{
    if (!isset($_SESSION['id'], $_SESSION['bss_id'])) {
        return null;
    }

    if ((int) $_SESSION['id'] <= 0 || (int) $_SESSION['bss_id'] <= 0) {
        return null;
    }

    return $_SESSION;
}

/**
 * Indica si el usuario es superusuario (nivel laxo igual a 1).
 * Sin argumento se evalúa la sesión actual.
 */
function auth_es_admin(?array $usuario = null): bool
{
    if ($usuario === null) {
        $usuario = auth_usuario_actual();
    }

    if (!is_array($usuario) || !array_key_exists('nivel', $usuario)) {
        return false;
    }

    // Comparación laxa deliberada: '1', 1 y '1.0' son superusuario.
    return $usuario['nivel'] == 1;
}

/**
 * Fila del rol asignado al usuario, solo si pertenece a su mismo negocio.
 * Un rol de otro bss_id se considera inexistente.
 */
function auth_rol(mysqli $db, int $usuarioId): ?array
{
    if ($usuarioId <= 0) {
        return null;
    }

    $sql = "SELECT r.*
            FROM `usuarios` u
            INNER JOIN `roles` r
                ON r.`id` = u.`rol_id`
               AND r.`bss_id` = u.`bss_id`
            WHERE u.`id` = ?
            LIMIT 1";
    $stmt = $db->prepare($sql);
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('i', $usuarioId);
    $stmt->execute();
    $resultado = $stmt->get_result();
    $fila = $resultado ? $resultado->fetch_assoc() : null;
    $stmt->close();

    return $fila ?: null;
}

/**
 * Permisos efectivos del usuario en el negocio indicado.
 *
 * Devuelve ['modulo.accion' => true]. Un usuario inexistente, inactivo o de
 * otro negocio devuelve un array vacío. El resultado se cachea por petición.
 */
function auth_permisos(mysqli $db, int $bssId, int $usuarioId): array
{
    if ($bssId <= 0 || $usuarioId <= 0) {
        return [];
    }

    if (!isset($GLOBALS['__jta_auth_cache']) || !is_array($GLOBALS['__jta_auth_cache'])) {
        $GLOBALS['__jta_auth_cache'] = [];
    }

    $clave = $bssId . ':' . $usuarioId;
    if (array_key_exists($clave, $GLOBALS['__jta_auth_cache'])) {
        return $GLOBALS['__jta_auth_cache'][$clave];
    }

    $catalogo = auth_catalogo();
    $permisos = [];

    $sql = "SELECT u.`nivel`, u.`status`,
                   r.`id` AS `rol_id_bss`, r.`es_admin`, r.`activo` AS `rol_activo`
            FROM `usuarios` u
            LEFT JOIN `roles` r
                ON r.`id` = u.`rol_id`
               AND r.`bss_id` = u.`bss_id`
            WHERE u.`id` = ? AND u.`bss_id` = ?
            LIMIT 1";
    $stmt = $db->prepare($sql);
    if (!$stmt) {
        $GLOBALS['__jta_auth_cache'][$clave] = [];
        return [];
    }

    $stmt->bind_param('ii', $usuarioId, $bssId);
    $stmt->execute();
    $resultado = $stmt->get_result();
    $usuario = $resultado ? $resultado->fetch_assoc() : null;
    $stmt->close();

    // Usuario inexistente o de otro negocio.
    if (!$usuario) {
        $GLOBALS['__jta_auth_cache'][$clave] = [];
        return [];
    }

    // status 0 = activo; cualquier otro valor se considera inactivo.
    if ((int) $usuario['status'] !== 0) {
        $GLOBALS['__jta_auth_cache'][$clave] = [];
        return [];
    }

    // Superusuario: todo el catálogo.
    if ($usuario['nivel'] == 1) {
        foreach ($catalogo as $modulo => $acciones) {
            foreach (array_keys($acciones) as $accion) {
                $permisos[$modulo . '.' . $accion] = true;
            }
        }
        $GLOBALS['__jta_auth_cache'][$clave] = $permisos;
        return $permisos;
    }

    $tieneRol = ($usuario['rol_id_bss'] !== null);

    if ($tieneRol) {
        // Rol asignado pero inactivo: no concede nada.
        if ((int) $usuario['rol_activo'] !== 1) {
            $GLOBALS['__jta_auth_cache'][$clave] = [];
            return [];
        }

        // Rol administrador activo: todo el catálogo.
        if ((int) $usuario['es_admin'] === 1) {
            foreach ($catalogo as $modulo => $acciones) {
                foreach (array_keys($acciones) as $accion) {
                    $permisos[$modulo . '.' . $accion] = true;
                }
            }
            $GLOBALS['__jta_auth_cache'][$clave] = $permisos;
            return $permisos;
        }

        // Rol normal: solo lo concedido, filtrado por el catálogo vigente.
        $stmt = $db->prepare(
            "SELECT `modulo`, `accion`
             FROM `rol_permisos`
             WHERE `rol_id` = ? AND `permitido` = 1"
        );
        if ($stmt) {
            $rolId = (int) $usuario['rol_id_bss'];
            $stmt->bind_param('i', $rolId);
            $stmt->execute();
            $resultado = $stmt->get_result();
            if ($resultado) {
                while ($fila = $resultado->fetch_assoc()) {
                    $modulo = (string) $fila['modulo'];
                    $accion = (string) $fila['accion'];
                    if (isset($catalogo[$modulo][$accion])) {
                        $permisos[$modulo . '.' . $accion] = true;
                    }
                }
            }
            $stmt->close();
        }

        $GLOBALS['__jta_auth_cache'][$clave] = $permisos;
        return $permisos;
    }

    // Sin rol en su negocio: solo compatibilidad legacy para nivel 2.
    if ($usuario['nivel'] != 2) {
        $GLOBALS['__jta_auth_cache'][$clave] = [];
        return [];
    }

    // Los permisos legacy de la sesión solo aplican al propio usuario.
    $actual = auth_usuario_actual();
    if (
        $actual === null
        || (int) $actual['id'] !== $usuarioId
        || (int) $actual['bss_id'] !== $bssId
        || !isset($_SESSION['permisos'])
        || !is_array($_SESSION['permisos'])
    ) {
        $GLOBALS['__jta_auth_cache'][$clave] = [];
        return [];
    }

    // $_SESSION['permisos'] está indexado por id de menú; el valor es el dir.
    $ids = [];
    foreach (array_keys($_SESSION['permisos']) as $idMenu) {
        $idMenu = (int) $idMenu;
        if ($idMenu > 0) {
            $ids[$idMenu] = $idMenu;
        }
    }

    if ($ids !== []) {
        $marcadores = implode(', ', array_fill(0, count($ids), '?'));
        $sql = "SELECT DISTINCT `modulo`
                FROM `menu`
                WHERE `id` IN ($marcadores)
                  AND `modulo` IS NOT NULL
                  AND `modulo` <> ''";
        $stmt = $db->prepare($sql);
        if ($stmt) {
            $tipos = str_repeat('i', count($ids));
            $stmt->bind_param($tipos, ...array_values($ids));
            $stmt->execute();
            $resultado = $stmt->get_result();
            if ($resultado) {
                while ($fila = $resultado->fetch_assoc()) {
                    $modulo = (string) $fila['modulo'];
                    if (isset($catalogo[$modulo]['ver'])) {
                        // Legacy: solo lectura.
                        $permisos[$modulo . '.ver'] = true;
                    }
                }
            }
            $stmt->close();
        }
    }

    $GLOBALS['__jta_auth_cache'][$clave] = $permisos;
    return $permisos;
}

/**
 * ¿Puede el usuario ejecutar la acción del módulo en ese negocio?
 * Devuelve false ante datos inválidos, usuario inexistente o inactivo.
 */
function auth_puede(mysqli $db, int $bssId, int $usuarioId, string $modulo, string $accion): bool
{
    $modulo = trim($modulo);
    $accion = trim($accion);

    if ($bssId <= 0 || $usuarioId <= 0 || $modulo === '' || $accion === '') {
        return false;
    }

    $catalogo = auth_catalogo();
    if (!isset($catalogo[$modulo][$accion])) {
        return false;
    }

    $permisos = auth_permisos($db, $bssId, $usuarioId);

    return isset($permisos[$modulo . '.' . $accion]);
}

/**
 * Exige un permiso o corta la ejecución.
 *
 * - CLI: lanza RuntimeException('Sin permiso').
 * - Web con $json = true: responde 403 con {"ok":false,"msg":"Sin permiso"}.
 * - Web con $json = false: redirige a la primera página permitida o al login.
 */
function auth_exigir(
    mysqli $db,
    int $bssId,
    int $usuarioId,
    string $modulo,
    string $accion,
    bool $json = true
): void {
    if (auth_puede($db, $bssId, $usuarioId, $modulo, $accion)) {
        return;
    }

    if (PHP_SAPI === 'cli') {
        throw new RuntimeException('Sin permiso');
    }

    if ($json) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(
            ['ok' => false, 'msg' => 'Sin permiso'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        exit;
    }

    $destino = '../../login/salir.php';
    $stmt = $db->prepare(
        "SELECT `id`, `dir`, `modulo`
         FROM `menu`
         WHERE `visible` = 1 AND `dir` IS NOT NULL AND `dir` <> '' AND `dir` <> '#'
         ORDER BY `id` ASC"
    );
    if ($stmt) {
        $stmt->execute();
        $resultado = $stmt->get_result();
        if ($resultado) {
            while ($item = $resultado->fetch_assoc()) {
                if (auth_menu_permitido($db, $bssId, $usuarioId, $item)) {
                    $destino = (string) $item['dir'];
                    break;
                }
            }
        }
        $stmt->close();
    }

    header('Location: ' . $destino);
    exit;
}

/**
 * ¿Puede el usuario operar sobre la sucursal indicada?
 * El superusuario puede con todas; el resto solo con la suya.
 */
function auth_sucursal_permitida(array $usuario, int $sucursalId): bool
{
    if (auth_es_admin($usuario)) {
        return true;
    }

    if ($sucursalId <= 0) {
        return false;
    }

    // 'id_sucursal' es el dato de la tabla; 'sucursal' es el de la sesión.
    $propia = $usuario['id_sucursal'] ?? $usuario['sucursal'] ?? null;
    if ($propia === null) {
        return false;
    }

    return (int) $propia === $sucursalId;
}

/**
 * ¿Debe mostrarse/permitirse un ítem de menú para el usuario?
 *
 * Con `modulo` exige auth_puede(..., 'ver'). Sin `modulo` aplica el
 * comportamiento legacy por id de menú en $_SESSION['permisos'].
 */
function auth_menu_permitido(mysqli $db, int $bssId, int $usuarioId, array $itemMenu): bool
{
    $modulo = isset($itemMenu['modulo']) ? trim((string) $itemMenu['modulo']) : '';

    if ($modulo !== '') {
        return auth_puede($db, $bssId, $usuarioId, $modulo, 'ver');
    }

    if ($bssId <= 0 || $usuarioId <= 0) {
        return false;
    }

    $stmt = $db->prepare(
        "SELECT `nivel`, `status`
         FROM `usuarios`
         WHERE `id` = ? AND `bss_id` = ?
         LIMIT 1"
    );
    if (!$stmt) {
        return false;
    }

    $stmt->bind_param('ii', $usuarioId, $bssId);
    $stmt->execute();
    $resultado = $stmt->get_result();
    $usuario = $resultado ? $resultado->fetch_assoc() : null;
    $stmt->close();

    if (!$usuario || (int) $usuario['status'] !== 0) {
        return false;
    }

    if ($usuario['nivel'] == 1) {
        return true;
    }

    if ($usuario['nivel'] != 2) {
        return false;
    }

    $idMenu = isset($itemMenu['id']) ? (int) $itemMenu['id'] : 0;
    if ($idMenu <= 0) {
        return false;
    }

    return isset($_SESSION['permisos'][$idMenu]);
}

/**
 * Vacía la caché de permisos de la petición actual.
 */
function auth_limpiar_cache(): void
{
    $GLOBALS['__jta_auth_cache'] = [];
}

/**
 * Mapa página del panel => [módulo, acción] exigidos.
 *
 * Las páginas no incluidas aquí se rigen por el comportamiento legacy o se
 * deniegan a los usuarios con rol (falla cerrada), según includes/requires.php.
 *
 * @return array<string, array{0: string, 1: string}>
 */
function auth_mapa_paginas(): array
{
    return [
        'ventas.php' => ['ventas', 'crear'],
        'Pagos_Venta.php' => ['ventas', 'crear'],
        'guardar_modo_mayor.php' => ['ventas', 'editar'],
        'listaVentas.php' => ['ventas', 'ver'],
        'listaVentas_semana.php' => ['ventas', 'ver'],
        'listaVentas_mes.php' => ['ventas', 'ver'],
        'detallesVenta.php' => ['ventas', 'ver'],
        'nota_entrega.php' => ['ventas', 'ver'],
        'productos.php' => ['catalogo', 'ver'],
        'nuevoProducto.php' => ['catalogo', 'crear'],
        'tienda_productos.php' => ['catalogo', 'ver'],
        'modificar_stock.php' => ['stock', 'editar'],
        'tienda_pedidos.php' => ['pedidos', 'ver'],
        'tienda_chat.php' => ['pedidos', 'ver'],
        'tienda_planes_entrega.php' => ['envios', 'ver'],
        'tienda_configuracion.php' => ['configuracion', 'editar'],
        'tienda_onboarding.php' => ['configuracion', 'editar'],
        'tienda_publicidad.php' => ['configuracion', 'ver'],
        'configuracion.php' => ['configuracion', 'editar'],
        'cambiar_tasas.php' => ['configuracion', 'editar'],
        'top_vendidos.php' => ['reportes', 'ver'],
        'usuarios.php' => ['usuarios', 'ver'],
        'roles.php' => ['roles', 'ver'],
        'auditoria.php' => ['auditoria', 'ver'],
        'categorias.php' => ['catalogo', 'ver'],
        'variantes.php' => ['catalogo', 'ver'],
        'stock_critico.php' => ['stock', 'ver'],
        'kardex.php' => ['stock', 'ver'],
        'transferencias.php' => ['stock', 'ver'],
        'clientes.php' => ['clientes', 'ver'],
    ];
}

/**
 * Permiso exigido por una página del panel, o null si no está mapeada.
 *
 * @return array{0: string, 1: string}|null
 */
function auth_pagina_requerida(string $pagina): ?array
{
    $mapa = auth_mapa_paginas();

    return $mapa[$pagina] ?? null;
}

/**
 * Guarda para endpoints heredados de configurar/.
 *
 * Solo restringe a los usuarios que ya tienen rol asignado. Los usuarios
 * legacy (nivel 2 sin rol) conservan el comportamiento anterior para no
 * romper el POS mientras se completa la migración.
 */
function auth_exigir_endpoint(
    mysqli $db,
    int $bssId,
    int $usuarioId,
    string $modulo,
    string $accion
): void {
    if (auth_es_admin()) {
        return;
    }

    if (empty($_SESSION['rol_id'])) {
        return;
    }

    auth_exigir($db, $bssId, $usuarioId, $modulo, $accion, true);
}
