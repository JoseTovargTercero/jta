<?php
require_once('../configurar/configuracion.php');
require_once('../configurar/auth.php');
header('Content-Type: application/json');

// Validación básica
if (!isset($_POST['login'], $_POST['password'])) {
    echo json_encode(['status' => false, 'msg' => 'Faltan datos']);
    exit();
}

$doc = trim($_POST['login']);
$contrasena = $_POST['password'];

// Evitar ataques con espacios extra o datos vacíos
if (empty($doc) || empty($contrasena)) {
    echo json_encode(['status' => false, 'msg' => 'Faltan datos']);
    exit();
}

// Consulta segura
$stmt = mysqli_prepare($conexion, "SELECT id, status, nombre, bss_id, nivel, contrasena, id_sucursal, darkMode, rol_id, debe_cambiar_clave FROM usuarios WHERE usuario = ?");
$stmt->bind_param("s", $doc);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 1) {
    $usuario = $result->fetch_assoc();

    if ($usuario['status'] == 1) {
        echo json_encode(['status' => false, 'msg' => 'Usuario inactivo por incumplimiento de pago']);
        exit();
    }
    if (password_verify($contrasena, $usuario['contrasena'])) {
        // Regenerar ID de sesión por seguridad
        if (session_status() === PHP_SESSION_NONE) {
            session_name('JTA_PANEL');
            $duracion = 10800;
            $esHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');

            session_set_cookie_params([
                'lifetime' => $duracion, // Hasta que se cierre el navegador
                'path' => '/',
                'domain' => '',
                'secure' => $esHttps,       // Solo con HTTPS
                'httponly' => true,     // No accesible desde JS
                'samesite' => 'Strict'  // Previene CSRF
            ]);
            // Duración en segundos (3 horas = 10800)


            ini_set('session.gc_maxlifetime', $duracion);
            ini_set('session.cookie_lifetime', $duracion);


            session_start();
        }

        session_regenerate_id(true);

        $_SESSION['id'] = $usuario['id'];
        $_SESSION['nombre'] = $usuario['nombre'];
        $_SESSION['nivel'] = $usuario['nivel'];
        $_SESSION['rol_id'] = $usuario['rol_id'] !== null ? (int) $usuario['rol_id'] : null;
        $_SESSION['debe_cambiar_clave'] = (int) ($usuario['debe_cambiar_clave'] ?? 0);
        if ($usuario['nivel'] == 2) {
            $_SESSION['sucursal'] = $usuario['id_sucursal'];
        } else {
            // Si el negocio solo tiene 1 sucursal, asignarla por defecto a la sesión
            $stmtSucUnica = $conexion->prepare("SELECT id FROM sucursales WHERE bss_id = ?");
            if ($stmtSucUnica) {
                $userBssId = (int)$usuario['bss_id'];
                $stmtSucUnica->bind_param("i", $userBssId);
                $stmtSucUnica->execute();
                $resSucUnica = $stmtSucUnica->get_result();
                if ($resSucUnica && $resSucUnica->num_rows === 1) {
                    $rowSucUnica = $resSucUnica->fetch_assoc();
                    $_SESSION['sucursal'] = (int)$rowSucUnica['id'];
                } else {
                    unset($_SESSION['sucursal']);
                }
                $stmtSucUnica->close();
            } else {
                unset($_SESSION['sucursal']);
            }
        }

        if ($usuario['darkMode'] == 1) {
            $_SESSION["darkMode"] = "SI";
        } else {
            $_SESSION["darkMode"] = "NO";
        }
        $_SESSION['bss_id'] = $usuario['bss_id'];
        $_SESSION["validate"] = "ok";

        $id = $usuario['id'];

        if ($usuario['nivel'] != 1) {
            $permisos = [];

            $stmt_2 = mysqli_prepare($conexion, "SELECT sup.id_item_menu, menu.dir FROM `users_permisos` AS sup 
				LEFT JOIN menu ON menu.id = sup.id_item_menu
				WHERE id_user = ?");
            $stmt_2->bind_param('i', $id);
            $stmt_2->execute();
            $result = $stmt_2->get_result();
            if ($result->num_rows > 0) {
                while ($row_p = $result->fetch_assoc()) {
                    $permisos[$row_p['id_item_menu']] = $row_p['dir'];
                }
            }
            $stmt_2->close();
            $_SESSION['permisos'] = $permisos;

            // Todos aterrizan en la portada; el dashboard filtra lo que puede ver.
            $redirect = 'publico/production/inicio.php';
        }

        // Registrar el login exitoso
        registrarIntentoLogin($conexion, $doc, 1, $usuario['nivel'], 'Login exitoso');

        // Marcar el último acceso y limpiar la caché de permisos de la petición.
        $stmtAcceso = $conexion->prepare("UPDATE usuarios SET ultimo_acceso = NOW() WHERE id = ?");
        if ($stmtAcceso) {
            $idAcceso = (int) $usuario['id'];
            $stmtAcceso->bind_param('i', $idAcceso);
            $stmtAcceso->execute();
            $stmtAcceso->close();
        }
        if (function_exists('auth_limpiar_cache')) {
            auth_limpiar_cache();
        }

        // Redireccionar según nivel y permisos
        echo json_encode([
            'status' => true,
            'msg' => 'ok',
            'redirect' => $redirect ?? 'publico/production/inicio.php',
            'debe_cambiar_clave' => (int) ($usuario['debe_cambiar_clave'] ?? 0),
        ]);
        exit();
    } else {
        // Contraseña incorrecta
        registrarIntentoLogin($conexion, $doc, 0, null, 'Contraseña incorrecta');
        echo json_encode(['status' => false, 'msg' => 'Contraseña o usuario incorrecto']);
        exit();
    }
} else {
    // Usuario no encontrado
    echo json_encode(['status' => false, 'msg' => 'Contraseña o usuario incorrecto']);
    exit();
}


function registrarIntentoLogin($conexion, $usuario, $exito, $nivel = null, $mensaje = '')
{
    $ip = $_SERVER['REMOTE_ADDR'];
    $user_agent = $_SERVER['HTTP_USER_AGENT'];

    $stmt = $conexion->prepare("
        INSERT INTO user_log (usuario, exito, nivel, ip_usuario, user_agent, mensaje)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmt->bind_param("sissss", $usuario, $exito, $nivel, $ip, $user_agent, $mensaje);
    $stmt->execute();
}


