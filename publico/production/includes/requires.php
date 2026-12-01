<?php
require_once('../../configurar/configuracion.php');
require_once('../../configurar/auth.php');
require_once('../../configurar/session.php');
require_once('../../configurar/_tasas_cambio.php');
require_once('includes/header.php');
require_once('includes/menu.php');

// recupera el nombre de la pagina actual
$nombrePagina = basename($_SERVER['PHP_SELF']);

// Si no hay sucursal en sesión y el negocio solo tiene una sucursal, cargarla por defecto
if (empty($_SESSION['sucursal']) && !empty($_SESSION['bss_id']) && isset($conexion)) {
    $stmtSucUnica = $conexion->prepare("SELECT id FROM sucursales WHERE bss_id = ?");
    if ($stmtSucUnica) {
        $bssIdVal = (int)$_SESSION['bss_id'];
        $stmtSucUnica->bind_param("i", $bssIdVal);
        $stmtSucUnica->execute();
        $resSucUnica = $stmtSucUnica->get_result();
        if ($resSucUnica && $resSucUnica->num_rows === 1) {
            $rowSucUnica = $resSucUnica->fetch_assoc();
            $_SESSION['sucursal'] = (int)$rowSucUnica['id'];
        }
        $stmtSucUnica->close();
    }
}

/*
 * Permisos del panel.
 * - nivel 1: superusuario, siempre pasa.
 * - Usuario con rol (usuarios.rol_id): se rige por el mapa módulo/acción.
 *   Cualquier página no mapeada se deniega (falla cerrada).
 * - Usuario sin rol: se conserva el comportamiento legacy por $_SESSION['permisos'].
 */
$mapaPermisosPagina = auth_mapa_paginas();

// Páginas sin módulo propio que cualquier usuario autenticado puede abrir.
$paginasSinPermiso = ['seleccion_sucursal.php', 'mantener_sesion.php', 'inicio.php'];

$nivelSesion = (int) ($_SESSION['nivel'] ?? 0);
$bssSesion = (int) ($_SESSION['bss_id'] ?? 0);
$idSesion = (int) ($_SESSION['id'] ?? 0);
$tieneRol = !empty($_SESSION['rol_id']);

if ($nivelSesion !== 1 && $tieneRol) {
    if (isset($mapaPermisosPagina[$nombrePagina])) {
        [$moduloPagina, $accionPagina] = $mapaPermisosPagina[$nombrePagina];
        auth_exigir($conexion, $bssSesion, $idSesion, $moduloPagina, $accionPagina, false);
    } elseif (!in_array($nombrePagina, $paginasSinPermiso, true)) {
        // Página no mapeada: se deniega a usuarios con rol.
        auth_exigir($conexion, $bssSesion, $idSesion, 'sistema', 'acceso', false);
    }
}

if ($nivelSesion === 2 && !$tieneRol) {
    $archivoActual = basename($_SERVER['PHP_SELF']);
    $coincidencia = false;
    $archivo = false;
    foreach (($_SESSION["permisos"] ?? []) as $key => $value) {
        $url_acceso = $value;
        $archivo = $value;

        if ($url_acceso == $archivoActual) {
            $coincidencia = true;
            $archivo = false;
        }
    }
    if ($archivoActual === 'tienda_planes_entrega.php' && in_array('tienda_pedidos.php', $_SESSION["permisos"] ?? [], true)) {
        $coincidencia = true;
    }
    if ($coincidencia == false && $nombrePagina != 'detallesVenta.php' && $nombrePagina != 'inicio.php') {
        // La portada es accesible para cualquier usuario autenticado.
        header("Location: inicio.php");
        exit;
    }
}

// Slugs reservados / duplicados: validacion compartida con api/tienda_slug_check.php
require_once(__DIR__ . '/slug.php');
