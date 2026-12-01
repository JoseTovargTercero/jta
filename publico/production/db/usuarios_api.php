<?php
/**
 * Endpoint JSON del módulo de usuarios.
 *
 * Contrato:
 *   - Sesión obligatoria; todo se filtra por el bss_id de la sesión.
 *   - Lectura: auth_exigir(..., 'usuarios', 'ver').
 *   - Mutaciones: POST + auth_exigir(...) + csrf_exigir().
 *   - Toda mutación deja rastro en `auditoria`.
 *   - La columna `contrasena` nunca se devuelve ni se audita.
 *
 * Acciones:
 *   listar       (GET o POST)  usuarios + roles activos + sucursales + política.
 *   obtener      (GET o POST)  un usuario sin contraseña.
 *   guardar      (POST)        crea (id = 0) o actualiza (id > 0) un usuario.
 *   alternar     (POST)        activa o desactiva un usuario.
 *   reset_clave  (POST)        restablece la clave (o genera una temporal).
 *   perfil_clave (POST)        el usuario en sesión cambia su propia clave.
 */

require_once('../../../configurar/configuracion.php');
require_once('../../../configurar/session.php');
require_once('../../../configurar/auth.php');
require_once('../../../configurar/csrf.php');
require_once('../../../configurar/auditoria.php');
require_once('../../../configurar/usuarios_repo.php');
require_once('../../../configurar/roles_repo.php');
require_once('../../../configurar/api_json.php');

// configuracion.php silencia mysqli. usuarios_repo detecta duplicados por
// mysqli_sql_exception (código 1062), así que el endpoint activa el modo
// estricto igual que el endpoint de roles.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conexion->set_charset('utf8mb4');

[$bss_id, $usuario_id] = api_sesion();

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$action = is_string($action) ? trim($action) : '';

try {
    switch ($action) {
        case 'listar':
            auth_exigir($conexion, $bss_id, $usuario_id, 'usuarios', 'ver');

            $entrada = api_datos();
            $params = is_array($_GET) ? array_merge($_GET, $entrada) : $entrada;

            $filtros = [
                'q' => _usuarios_api_texto($params['q'] ?? ''),
                'rol_id' => null,
                'status' => null,
            ];

            $rolFiltro = _usuarios_api_entero($params['rol_id'] ?? 0, 0);
            if ($rolFiltro > 0) {
                $filtros['rol_id'] = $rolFiltro;
            }

            if (array_key_exists('status', $params)
                && $params['status'] !== null
                && $params['status'] !== ''
            ) {
                $statusFiltro = _usuarios_api_entero($params['status'], -1);
                if ($statusFiltro === 0 || $statusFiltro === 1) {
                    $filtros['status'] = $statusFiltro;
                }
            }

            api_json(true, 'Usuarios cargados.', [
                'usuarios' => usuarios_listar($conexion, $bss_id, $filtros),
                'roles' => roles_listar($conexion, $bss_id, true),
                'sucursales' => _usuarios_api_sucursales($conexion, $bss_id),
                'politica' => _usuarios_api_politica(),
            ]);
            break;

        case 'obtener':
            auth_exigir($conexion, $bss_id, $usuario_id, 'usuarios', 'ver');

            $entrada = api_datos();
            $params = is_array($_GET) ? array_merge($_GET, $entrada) : $entrada;
            $id = _usuarios_api_entero($params['id'] ?? 0, 0);
            if ($id <= 0) {
                throw new RuntimeException('Usuario inválido.');
            }

            $usuario = usuarios_obtener($conexion, $bss_id, $id);
            if ($usuario === null) {
                api_json(false, 'El usuario no existe o no pertenece a este negocio.', null, 404);
            }

            api_json(true, 'Usuario cargado.', ['usuario' => $usuario]);
            break;

        case 'guardar':
            api_exigir_post();
            csrf_exigir();

            $datos = api_datos();
            $id = _usuarios_api_entero($datos['id'] ?? 0, 0);
            if ($id < 0) {
                throw new RuntimeException('Usuario inválido.');
            }
            $clave = _usuarios_api_clave($datos['clave'] ?? ($datos['contrasena'] ?? ''));

            $rolCrudo = $datos['rol_id'] ?? null;
            if ($rolCrudo === null || $rolCrudo === '') {
                $rolId = null;
            } else {
                $rolId = _usuarios_api_entero($rolCrudo, 0);
            }

            $datosUsuario = [
                'nombre' => _usuarios_api_texto($datos['nombre'] ?? ''),
                'usuario' => _usuarios_api_texto($datos['usuario'] ?? ''),
                'email' => _usuarios_api_texto($datos['email'] ?? ''),
                'nivel' => _usuarios_api_texto($datos['nivel'] ?? ''),
                'rol_id' => $rolId,
                'id_sucursal' => _usuarios_api_entero($datos['id_sucursal'] ?? 0, 0),
            ];

            if ($id > 0) {
                auth_exigir($conexion, $bss_id, $usuario_id, 'usuarios', 'editar');

                $antes = usuarios_obtener($conexion, $bss_id, $id);
                if ($antes === null) {
                    api_json(false, 'El usuario no existe o no pertenece a este negocio.', null, 404);
                }

                // En edición, una clave vacía conserva la actual.
                if ($clave !== '') {
                    $datosUsuario['contrasena'] = $clave;
                }

                // El estado se cambia solo con la acción `alternar`; nunca se
                // acepta desde el formulario de edición.
                $datosUsuario['debe_cambiar_clave'] = _usuarios_api_booleano(
                    $datos['debe_cambiar_clave'] ?? '0'
                ) ? 1 : 0;

                usuarios_actualizar($conexion, $bss_id, $id, $datosUsuario, $usuario_id);

                $despues = usuarios_obtener($conexion, $bss_id, $id);
                auditar(
                    $conexion,
                    'usuario',
                    $id,
                    'editar',
                    _usuarios_api_auditable($antes),
                    _usuarios_api_auditable($despues)
                );

                api_json(true, 'Usuario actualizado.', ['usuario' => $despues]);
            }

            auth_exigir($conexion, $bss_id, $usuario_id, 'usuarios', 'crear');

            // usuarios_crear() exige la clave y crea siempre activo.
            $datosUsuario['contrasena'] = $clave;
            $datosUsuario['status'] = 0;

            $nuevoId = usuarios_crear($conexion, $bss_id, $datosUsuario);
            $despues = usuarios_obtener($conexion, $bss_id, $nuevoId);

            auditar(
                $conexion,
                'usuario',
                $nuevoId,
                'crear',
                null,
                _usuarios_api_auditable($despues)
            );

            api_json(true, 'Usuario creado.', ['usuario' => $despues]);
            break;

        case 'alternar':
            api_exigir_post();
            csrf_exigir();
            auth_exigir($conexion, $bss_id, $usuario_id, 'usuarios', 'editar');

            $datos = api_datos();
            $id = _usuarios_api_entero($datos['id'] ?? 0, 0);
            if ($id <= 0) {
                throw new RuntimeException('Usuario inválido.');
            }

            $antes = usuarios_obtener($conexion, $bss_id, $id);
            if ($antes === null) {
                throw new RuntimeException('El usuario no pertenece a este negocio.');
            }

            // El repo bloquea la auto-desactivación y dejar el negocio sin
            // ningún nivel 1 activo.
            usuarios_alternar_estado($conexion, $bss_id, $id, $usuario_id);

            $despues = usuarios_obtener($conexion, $bss_id, $id);
            auditar(
                $conexion,
                'usuario',
                $id,
                'estado',
                _usuarios_api_auditable($antes),
                _usuarios_api_auditable($despues)
            );

            $mensaje = ($despues !== null && (int) $despues['status'] === 0)
                ? 'Usuario activado.'
                : 'Usuario desactivado.';
            api_json(true, $mensaje, ['usuario' => $despues]);
            break;

        case 'reset_clave':
            api_exigir_post();
            csrf_exigir();
            auth_exigir($conexion, $bss_id, $usuario_id, 'usuarios', 'reset');

            $datos = api_datos();
            $id = _usuarios_api_entero($datos['id'] ?? 0, 0);
            if ($id <= 0) {
                throw new RuntimeException('Usuario inválido.');
            }

            $clave = _usuarios_api_clave($datos['clave'] ?? '');
            $generar = _usuarios_api_booleano($datos['generar'] ?? '0');
            $generada = false;

            if ($clave === '' && $generar) {
                $clave = clave_generar_temporal(12);
                $generada = true;
            }
            if ($clave === '') {
                throw new RuntimeException('Escriba la nueva clave o use Generar.');
            }

            $antes = usuarios_obtener($conexion, $bss_id, $id);
            if ($antes === null) {
                throw new RuntimeException('El usuario no pertenece a este negocio.');
            }

            usuarios_resetear_clave($conexion, $bss_id, $id, $clave, $usuario_id);

            $despues = usuarios_obtener($conexion, $bss_id, $id);
            auditar(
                $conexion,
                'usuario',
                $id,
                'reset_clave',
                _usuarios_api_auditable($antes),
                _usuarios_api_auditable($despues)
            );

            $respuesta = ['usuario' => $despues];
            if ($generada) {
                // Única vez que la clave viaja al navegador.
                $respuesta['clave_temporal'] = $clave;
            }

            api_json(
                true,
                $generada
                    ? 'Clave temporal generada y aplicada. Cópiela ahora: se muestra una sola vez.'
                    : 'Clave restablecida. El usuario deberá cambiarla en su próximo acceso.',
                $respuesta
            );
            break;

        case 'perfil_clave':
            api_exigir_post();
            csrf_exigir();

            $datos = api_datos();
            $clave = _usuarios_api_clave($datos['clave'] ?? '');
            if ($clave === '') {
                throw new RuntimeException('La nueva clave es obligatoria.');
            }

            $antes = usuarios_obtener($conexion, $bss_id, $usuario_id);

            usuarios_cambiar_clave($conexion, $bss_id, $usuario_id, $clave);

            $despues = usuarios_obtener($conexion, $bss_id, $usuario_id);
            auditar(
                $conexion,
                'usuario',
                $usuario_id,
                'cambiar_clave',
                _usuarios_api_auditable($antes),
                _usuarios_api_auditable($despues)
            );

            api_json(true, 'Su contraseña se actualizó correctamente.');
            break;

        default:
            api_json(false, 'Acción no válida.', null, 400);
    }
} catch (mysqli_sql_exception $e) {
    api_json(
        false,
        $e->getMessage() !== '' ? $e->getMessage() : 'No se pudo completar la operación.',
        null,
        422
    );
} catch (RuntimeException $e) {
    api_json(
        false,
        $e->getMessage() !== '' ? $e->getMessage() : 'No se pudo completar la operación.',
        null,
        422
    );
}

/* ============================================================================
 * Utilidades internas
 * ==========================================================================*/

/**
 * Convierte un valor de formulario en entero, o devuelve el valor por defecto.
 */
function _usuarios_api_entero(mixed $valor, int $defecto = 0): int
{
    if (is_int($valor)) {
        return $valor;
    }
    if (is_string($valor) && preg_match('/^-?\d+$/', trim($valor)) === 1) {
        return (int) trim($valor);
    }

    return $defecto;
}

/**
 * Texto recortado. Nunca se usa para contraseñas.
 */
function _usuarios_api_texto(mixed $valor): string
{
    return is_scalar($valor) ? trim((string) $valor) : '';
}

/**
 * Clave sin recortes: los espacios los juzga la política de claves.
 */
function _usuarios_api_clave(mixed $valor): string
{
    return is_scalar($valor) ? (string) $valor : '';
}

/**
 * Interpreta un valor de formulario como booleano.
 */
function _usuarios_api_booleano(mixed $valor): bool
{
    if (is_bool($valor)) {
        return $valor;
    }
    if (is_int($valor)) {
        return $valor === 1;
    }
    if (is_string($valor)) {
        return in_array(strtolower(trim($valor)), ['1', 'on', 'true', 'si', 'sí', 'yes'], true);
    }

    return false;
}

/**
 * Sucursales del negocio para los selects del módulo.
 *
 * @return array<int, array{id: int, nombre: string, principal: int}>
 */
function _usuarios_api_sucursales(mysqli $db, int $bssId): array
{
    $stmt = $db->prepare(
        'SELECT `id`, `nombre`, `principal`
         FROM `sucursales`
         WHERE `bss_id` = ?
         ORDER BY `principal` DESC, `nombre` ASC'
    );
    if ($stmt === false) {
        return [];
    }

    $stmt->bind_param('i', $bssId);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return array_map(
        static function (array $fila): array {
            return [
                'id' => (int) $fila['id'],
                'nombre' => (string) $fila['nombre'],
                'principal' => (int) $fila['principal'],
            ];
        },
        $filas
    );
}

/**
 * Política de claves vigente (configurar/politica_clave.php).
 *
 * @return array<string, mixed>
 */
function _usuarios_api_politica(): array
{
    return [
        'minimo' => 8,
        'maximo' => 72,
        'requiere_letra' => true,
        'requiere_digito' => true,
        'sin_espacios' => true,
        'descripcion' => 'Mínimo 8 caracteres, al menos una letra y un dígito, sin espacios.',
    ];
}

/**
 * Campos de un usuario que pueden guardarse en auditoría.
 *
 * Es una lista blanca deliberada: aunque el repo añadiera la contraseña en el
 * futuro, aquí nunca se copiaría. auditoria_redactar() es la segunda barrera.
 *
 * @param array<string, mixed>|null $usuario
 * @return array<string, mixed>|null
 */
function _usuarios_api_auditable(?array $usuario): ?array
{
    if ($usuario === null) {
        return null;
    }

    $limpio = [];
    foreach (
        ['id', 'nombre', 'usuario', 'email', 'nivel', 'rol_id', 'id_sucursal',
         'status', 'debe_cambiar_clave', 'ultimo_acceso'] as $campo
    ) {
        if (array_key_exists($campo, $usuario)) {
            $limpio[$campo] = $usuario[$campo];
        }
    }

    return $limpio;
}
