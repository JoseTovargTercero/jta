<?php
require_once('includes/requires.php');

$topnav  = topnav();
$bss_id  = $_SESSION['bss_id'];

// Verificar que el negocio tiene tienda virtual activa
$stmtT = $conexion->prepare("SELECT slug, tiene_tienda_virtual FROM negocio WHERE id = ?");
$stmtT->bind_param("i", $bss_id);
$stmtT->execute();
$tienda = $stmtT->get_result()->fetch_assoc();
$stmtT->close();

if (!$tienda || !$tienda['tiene_tienda_virtual']) {
    header("Location: tienda_onboarding.php");
    exit;
}

$slug = $tienda['slug'];

// Obtener las sucursales del negocio
$stmtS = $conexion->prepare("SELECT id, nombre FROM sucursales WHERE bss_id = ?");
$stmtS->bind_param("i", $bss_id);
$stmtS->execute();
$sucursales = $stmtS->get_result()->fetch_all(MYSQLI_ASSOC);
$stmtS->close();

// Contadores rápidos — subquery evita duplicados por múltiples sucursales en stock
$stmtC = $conexion->prepare(
    "SELECT
        (SELECT COUNT(DISTINCT id_producto) FROM stock WHERE bss_id = ?) AS total_inventario,
        (SELECT COUNT(*) FROM negocio_productos WHERE negocio_id = ? AND estado_publicacion = 1) AS total_publicados,
        (SELECT COUNT(*) FROM negocio_productos WHERE negocio_id = ? AND foto_url IS NOT NULL) AS con_foto"
);
$stmtC->bind_param("iii", $bss_id, $bss_id, $bss_id);
$stmtC->execute();
$stats = $stmtC->get_result()->fetch_assoc();
$stmtC->close();
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <title>Tienda Virtual - Productos</title>
    <?php require_once('includes/headers.php'); ?>
    <link rel="stylesheet" href="theme.css">
    <style>
        .tp-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 1rem;
            margin-bottom: 1.5rem;
        }

        .tp-stats {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .stat-pill {
            background: var(--dash-bg);
            border: 1px solid var(--dash-border);
            border-radius: 10px;
            padding: .7rem 1.2rem;
            font-size: .85rem;
            color: var(--dash-text-muted);
        }

        .stat-pill strong {
            display: block;
            font-size: 1.3rem;
            font-weight: 700;
            color: var(--dash-text);
        }

        .stat-pill.green strong {
            color: var(--dash-mint);
        }

        .stat-pill.blue strong {
            color: var(--dash-info);
        }

        .search-bar {
            display: flex;
            gap: .5rem;
            flex-wrap: wrap;
            margin-bottom: 1rem;
        }

        .tp-stock-filter {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 12px;
            color: var(--dash-text-muted);
            white-space: nowrap;
            cursor: pointer;
            padding: 0 .25rem;
        }

        .tp-stock-filter .switch {
            position: relative;
            display: inline-block;
            width: 46px;
            height: 24px;
            flex-shrink: 0;
        }

        .tp-stock-filter .switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }

        .tp-stock-filter .switch .slider {
            position: absolute;
            cursor: pointer;
            inset: 0;
            background: var(--dash-border);
            border-radius: 24px;
            transition: .3s;
        }

        .tp-stock-filter .switch .slider:before {
            content: "";
            position: absolute;
            height: 16px;
            width: 16px;
            left: 4px;
            bottom: 4px;
            background: #fff;
            border-radius: 50%;
            transition: .3s;
        }

        .tp-stock-filter .switch input:checked + .slider {
            background: var(--dash-mint);
        }

        .tp-stock-filter .switch input:checked + .slider:before {
            transform: translateX(22px);
        }

        .search-bar input,
        .search-bar select {
            background: var(--dash-bg);
            border: 1px solid var(--dash-border);
            color: var(--dash-text);
            border-radius: 8px;
            padding: 10px 14px;
            font-size: 13px;
        }

        .search-bar input:focus,
        .search-bar select:focus {
            border-color: var(--dash-mint);
            box-shadow: 0 0 0 3px rgba(163, 10, 18, 0.12);
            outline: none;
        }

        .search-bar input {
            flex: 1;
        }

        .tp-table-wrap {
            overflow-x: auto;
        }

        .tp-table {
            width: 100%;
            min-width: 1050px;
            border-collapse: separate;
            border-spacing: 0 .5rem;
            table-layout: fixed;
        }

        .tp-table th {
            text-align: left;
            font-size: .7rem;
            font-weight: 600;
            letter-spacing: .05em;
            text-transform: uppercase;
            color: var(--dash-text-muted);
            padding: 0 .6rem .25rem;
        }

        .tp-table td {
            background: var(--dash-card);
            border-top: 1px solid var(--dash-border);
            border-bottom: 1px solid var(--dash-border);
            padding: .6rem;
            vertical-align: middle;
        }

        .tp-table td:first-child {
            border-left: 1px solid var(--dash-border);
            border-radius: 10px 0 0 10px;
        }

        .tp-table td:last-child {
            border-right: 1px solid var(--dash-border);
            border-radius: 0 10px 10px 0;
        }

        .tp-table tr.publicado td {
            border-color: var(--dash-mint);
        }

        /* Columnas de botones: mismo ancho fijo para que todos los botones midan igual */
        .tp-table .tp-col-act {
            width: 120px;
        }

        .tp-table .tp-col-foto {
            width: 56px;
        }

        .tp-table .tp-col-suc {
            width: 190px;
        }

        .tp-table .tp-col-stock {
            width: 90px;
        }

        .tp-table .tp-stock-value {
            font-size: .85rem;
            font-weight: 600;
            color: var(--dash-text);
        }

        .tp-table .tp-stock-value.agotado {
            color: var(--dash-danger);
        }

        .tp-stock-label {
            display: none;
        }

        /* Controles de paginación de DataTables */
        .tp-dt-footer {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 12px;
            flex-wrap: wrap;
            padding: 12px 0 0;
        }

        .tp-dt-footer .dataTables_length {
            margin-right: auto;
            color: var(--dash-text-muted);
            font-size: 12px;
        }

        .tp-dt-footer .dataTables_length select {
            background: var(--dash-bg);
            color: var(--dash-text);
            border: 1px solid var(--dash-border);
            border-radius: 6px;
            padding: 4px 8px;
            margin: 0 4px;
        }

        .tp-dt-footer .dataTables_info {
            color: var(--dash-text-muted);
            font-size: 12px;
            padding: 0;
        }

        .tp-dt-footer .dataTables_paginate {
            display: flex;
            align-items: center;
            gap: 4px;
            padding: 0;
        }

        .tp-dt-footer .paginate_button {
            color: var(--dash-text-muted) !important;
            border: 1px solid var(--dash-border) !important;
            border-radius: 6px !important;
            padding: 4px 10px !important;
            margin: 0 !important;
            background: transparent !important;
            cursor: pointer;
            font-size: 12px;
            text-decoration: none;
        }

        .tp-dt-footer .paginate_button.current {
            background: rgba(163, 10, 18, 0.12) !important;
            border-color: rgba(163, 10, 18, 0.5) !important;
            color: var(--dash-mint) !important;
        }

        .tp-dt-footer .paginate_button.disabled {
            opacity: 0.4;
            cursor: default;
        }

        .tp-table .btn {
            width: 100%;
            margin: 0;
            padding: 5px 8px;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
        }

        .tp-table .tp-foto-check {
            margin: 0 auto;
        }

        .tp-table td.tp-empty {
            background: transparent;
            border: none !important;
            border-radius: 0 !important;
            text-align: center;
            color: var(--dash-text-muted);
            font-size: 14px;
            padding: 2rem;
        }

        .tp-table td.dataTables_empty {
            text-align: center;
            color: var(--dash-text-muted);
            padding: 2rem;
        }

        .tp-foto-check {
            width: 44px;
            height: 44px;
            border-radius: 8px;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.4rem;
            cursor: default;
        }

        .tp-foto-check.has-foto {
            background: rgba(163, 10, 18, 0.12);
            color: var(--dash-mint);
        }

        .tp-foto-check.no-foto {
            background: var(--dash-bg);
            color: var(--dash-border);
            border: 1px dashed var(--dash-border);
        }

        .tp-nombre {
            font-size: .9rem;
            font-weight: 600;
            color: var(--dash-text);
            line-height: 1.25;
        }

        .tp-cod {
            font-size: .75rem;
            color: var(--dash-text-muted);
            margin-top: 2px;
        }

        .tp-regla-mini {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            margin-top: 4px;
            padding: 2px 7px;
            border-radius: 6px;
            font-size: .68rem;
            font-weight: 600;
            color: var(--dash-mint);
            background: rgba(163, 10, 18, 0.1);
            border: 1px solid rgba(163, 10, 18, 0.25);
        }

        .tp-combo-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            margin-top: 4px;
            margin-left: 4px;
            padding: 2px 7px;
            border-radius: 6px;
            font-size: .68rem;
            font-weight: 700;
            color: #22d3ee;
            background: rgba(34, 211, 238, 0.1);
            border: 1px solid rgba(34, 211, 238, 0.25);
        }

        .sucursal-select {
            width: 100%;
            background: var(--dash-bg);
            border: 1px solid var(--dash-border);
            color: var(--dash-text);
            border-radius: 8px;
            padding: 6px 24px 6px 10px;
            font-size: 12px;
            min-width: 130px;
            appearance: none;
            -webkit-appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='10' height='6'%3E%3Cpath d='M0 0l5 6 5-6z' fill='%236b7280'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 8px center;
        }

        .sucursal-select:focus {
            border-color: var(--dash-mint);
            box-shadow: 0 0 0 3px rgba(163, 10, 18, 0.12);
            outline: none;
        }

        .sucursal-select:disabled {
            background-color: rgba(163, 10, 18, 0.08);
            border-color: rgba(163, 10, 18, 0.3);
            color: var(--dash-mint);
            cursor: default;
            font-weight: 600;
            background-image: none;
            padding-right: 10px;
        }

        .tp-sucursal-badge {
            display: inline-block;
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            vertical-align: middle;
            background: rgba(163, 10, 18, 0.08);
            border: 1px solid rgba(163, 10, 18, 0.3);
            color: var(--dash-mint);
            border-radius: 8px;
            padding: 6px 12px;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }

        .tp-sucursal-badge::before {
            content: '';
            display: inline-block;
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: var(--dash-mint);
            margin-right: 6px;
            vertical-align: middle;
        }

        .tp-pagination {
            display: flex;
            gap: .4rem;
            justify-content: center;
            margin-top: 2rem;
            flex-wrap: wrap;
        }

        .tp-pagination .btn-pg {
            background: var(--dash-bg);
            border: 1px solid var(--dash-border);
            color: var(--dash-text);
            border-radius: 8px;
            padding: .4rem .8rem;
            font-size: .85rem;
            cursor: pointer;
            transition: all 0.2s;
        }

        .tp-pagination .btn-pg:hover {
            border-color: var(--dash-mint);
        }

        .tp-pagination .btn-pg.active {
            background: var(--dash-mint);
            color: #FAF6ED;
            border-color: var(--dash-mint);
            font-weight: bold;
        }

        .tp-pagination .btn-pg:disabled {
            opacity: .35;
            cursor: default;
        }

        .tp-pagination .btn-pg:disabled:hover {
            border-color: var(--dash-border);
        }

        .tp-pg-dots {
            color: var(--dash-text-muted);
            padding: .4rem .3rem;
            font-size: .85rem;
            user-select: none;
        }

        .tp-pg-nav {
            white-space: nowrap;
        }

        .toast-tp {
            position: fixed;
            bottom: 1.5rem;
            right: 1.5rem;
            background: var(--dash-card);
            color: var(--dash-text);
            padding: 1rem 1.5rem;
            border-radius: 10px;
            font-size: .85rem;
            border: 1px solid var(--dash-border);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.4);
            z-index: 9999;
            display: flex;
            align-items: center;
            gap: 10px;
            opacity: 0;
            transition: opacity .3s;
            pointer-events: none;
            transform: translateY(10px);
        }

        .toast-tp.show {
            opacity: 1;
            transform: translateY(0);
        }

        .toast-tp.success {
            border-color: rgba(163, 10, 18, 0.4);
        }

        .toast-tp.success ion-icon {
            color: var(--dash-mint);
            font-size: 1.2rem;
        }

        .toast-tp.error {
            border-color: rgba(179, 38, 30, 0.4);
        }

        .toast-tp.error ion-icon {
            color: var(--dash-danger);
            font-size: 1.2rem;
        }

        .pro-tip-banner {
            background: rgba(199, 152, 56, 0.1);
            border: 1px solid rgba(199, 152, 56, 0.2);
            border-radius: 10px;
            padding: 1rem 1.2rem;
            margin-bottom: 1.5rem;
            font-size: .85rem;
            color: var(--dash-text);
            display: flex;
            align-items: center;
            gap: .8rem;
        }

        .pro-tip-banner ion-icon {
            font-size: 1.5rem;
            color: var(--dash-info);
            flex-shrink: 0;
        }

        /* ── Foto Modal ────────────────────────────────────────────── */
        .foto-modal {
            position: relative;
            z-index: 1051;
            pointer-events: auto;
            background: var(--dash-card);
            border: 1px solid var(--dash-border);
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 25px 80px rgba(0, 0, 0, .35), 0 0 0 1px rgba(255, 255, 255, .04) inset;
        }

        .fm-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 1.5rem 1.75rem 1rem;
        }

        .fm-header-left {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .fm-product-icon {
            width: 48px;
            height: 48px;
            border-radius: 14px;
            background: linear-gradient(135deg, var(--dash-mint), #3bb8a0);
            display: flex;
            align-items: center;
            justify-content: center;
            color: #FAF6ED;
            font-size: 1.3rem;
            box-shadow: 0 4px 20px rgba(163, 10, 18, .3);
        }

        .fm-title {
            font-size: 1.1rem;
            font-weight: 700;
            color: var(--dash-text);
        }

        .fm-subtitle {
            font-size: .8rem;
            color: var(--dash-text-muted);
            margin-top: 2px;
        }

        .fm-close {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            border: 1px solid var(--dash-border);
            background: transparent;
            color: var(--dash-text-muted);
            font-size: 1.1rem;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all .2s;
        }

        .fm-close:hover {
            background: rgba(179, 38, 30, .1);
            border-color: var(--dash-danger);
            color: var(--dash-danger);
        }

        /* Tabs */
        .fm-tabs {
            display: flex;
            gap: .25rem;
            padding: 0 1.75rem;
            border-bottom: 1px solid var(--dash-border);
        }

        .fm-tab {
            padding: .7rem 1.2rem;
            font-size: .8rem;
            font-weight: 600;
            color: var(--dash-text-muted);
            background: transparent;
            border: none;
            border-bottom: 2px solid transparent;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 6px;
            transition: all .2s;
            position: relative;
            bottom: -1px;
        }

        .fm-tab:hover {
            color: var(--dash-text);
        }

        .fm-tab.active {
            color: var(--dash-mint);
            border-bottom-color: var(--dash-mint);
        }

        .fm-tab ion-icon {
            font-size: 1rem;
        }

        /* Body */
        .fm-body {
            padding: 1.25rem 1.75rem 1.75rem;
            min-height: 380px;
        }

        .fm-panel {
            display: none;
        }

        .fm-panel.active {
            display: block;
            animation: fmFadeIn .25s ease;
        }

        @keyframes fmFadeIn {
            from {
                opacity: 0;
                transform: translateY(6px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Search */
        .fm-search-wrap {
            position: relative;
            margin-bottom: 1rem;
        }

        .fm-search-icon {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 1rem;
            color: var(--dash-text-muted);
            pointer-events: none;
        }

        .fm-search-input {
            width: 100%;
            padding: 12px 80px 12px 42px;
            background: var(--dash-bg);
            border: 1px solid var(--dash-border);
            border-radius: 12px;
            font-size: .85rem;
            color: var(--dash-text);
            transition: all .25s;
        }

        .fm-search-input:focus {
            outline: none;
            border-color: var(--dash-mint);
            box-shadow: 0 0 0 3px rgba(163, 10, 18, .1);
        }

        .fm-search-count {
            position: absolute;
            right: 14px;
            top: 50%;
            transform: translateY(-50%);
            font-size: .7rem;
            color: var(--dash-text-muted);
            font-weight: 600;
            background: var(--dash-card);
            padding: 2px 8px;
            border-radius: 6px;
            border: 1px solid var(--dash-border);
        }

        /* Results grid */
        .fm-results {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(110px, 1fr));
            gap: .6rem;
            max-height: 300px;
            overflow-y: auto;
            scrollbar-width: thin;
            scrollbar-color: var(--dash-border) transparent;
        }

        .fm-results::-webkit-scrollbar {
            width: 5px;
        }

        .fm-results::-webkit-scrollbar-track {
            background: transparent;
        }

        .fm-results::-webkit-scrollbar-thumb {
            background: var(--dash-border);
            border-radius: 10px;
        }

        .fm-result-card {
            border-radius: 12px;
            overflow: hidden;
            cursor: pointer;
            border: 2px solid transparent;
            transition: all .25s cubic-bezier(.4, 0, .2, 1);
            position: relative;
            background: var(--dash-bg);
        }

        .fm-result-card:hover {
            border-color: var(--dash-mint);
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(163, 10, 18, .15);
        }

        .fm-result-card img {
            width: 100%;
            aspect-ratio: 1;
            object-fit: cover;
            display: block;
        }

        .fm-result-card .fm-result-name {
            padding: 6px 8px;
            font-size: .65rem;
            font-weight: 600;
            color: var(--dash-text);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            text-align: center;
        }

        .fm-result-card.selected {
            border-color: var(--dash-mint);
            box-shadow: 0 0 0 3px rgba(163, 10, 18, .2);
        }

        .fm-result-card.selected::after {
            content: '';
            position: absolute;
            top: 6px;
            right: 6px;
            width: 22px;
            height: 22px;
            border-radius: 50%;
            background: var(--dash-mint);
            display: flex;
            align-items: center;
            justify-content: center;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%231a1e24' stroke-width='3' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='20 6 9 17 4 12'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: center;
            box-shadow: 0 2px 8px rgba(0, 0, 0, .2);
        }

        .fm-empty {
            grid-column: 1 / -1;
            text-align: center;
            padding: 3rem 1rem;
            color: var(--dash-text-muted);
            display: flex;
            flex-direction: column;
        }

        .fm-empty ion-icon {
            font-size: 2.5rem;
            margin: 0.75rem auto;
            display: block;
            opacity: .4;
        }

        .fm-empty p {
            font-size: .85rem;
        }

        /* Upload zone */
        .fm-upload-zone {
            border: 2px dashed var(--dash-border);
            border-radius: 16px;
            padding: 3rem 2rem;
            text-align: center;
            cursor: pointer;
            transition: all .3s;
        }

        .fm-upload-zone:hover,
        .fm-upload-zone.dragover {
            border-color: var(--dash-mint);
            background: rgba(163, 10, 18, .04);
        }

        .fm-upload-icon {
            font-size: 2.8rem;
            color: var(--dash-border);
            margin-bottom: .75rem;
            transition: color .3s;
        }

        .fm-upload-zone:hover .fm-upload-icon {
            color: var(--dash-mint);
        }

        .fm-upload-title {
            font-size: .95rem;
            font-weight: 700;
            color: var(--dash-text);
            margin-bottom: .25rem;
        }

        .fm-upload-hint {
            font-size: .8rem;
            color: var(--dash-text-muted);
            margin-bottom: 1rem;
        }

        .fm-upload-btn {
            padding: 10px 24px;
            border-radius: 10px;
            border: none;
            cursor: pointer;
            font-size: .8rem;
            font-weight: 700;
            background: linear-gradient(135deg, var(--dash-mint), #3bb8a0);
            color: #FAF6ED;
            transition: all .2s;
            box-shadow: 0 4px 15px rgba(163, 10, 18, .25);
        }

        .fm-upload-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 6px 20px rgba(163, 10, 18, .35);
        }

        .fm-upload-formats {
            font-size: .7rem;
            color: var(--dash-text-muted);
            margin-top: .75rem;
        }

        /* Upload preview */
        .fm-upload-preview {
            text-align: center;
        }

        .fm-upload-preview img {
            max-width: 100%;
            max-height: 260px;
            border-radius: 12px;
            border: 1px solid var(--dash-border);
            margin-bottom: 1rem;
            box-shadow: 0 4px 20px rgba(0, 0, 0, .15);
        }

        .fm-preview-actions {
            display: flex;
            gap: .5rem;
            justify-content: center;
        }

        .fm-btn-primary {
            padding: 10px 24px;
            border-radius: 10px;
            border: none;
            cursor: pointer;
            font-size: .8rem;
            font-weight: 700;
            background: linear-gradient(135deg, var(--dash-mint), #3bb8a0);
            color: #FAF6ED;
            transition: all .2s;
        }

        .fm-btn-primary:hover {
            box-shadow: 0 4px 15px rgba(163, 10, 18, .3);
        }

        .fm-btn-secondary {
            padding: 10px 24px;
            border-radius: 10px;
            cursor: pointer;
            font-size: .8rem;
            font-weight: 600;
            background: transparent;
            border: 1px solid var(--dash-border);
            color: var(--dash-text-muted);
            transition: all .2s;
        }

        .fm-btn-secondary:hover {
            border-color: var(--dash-text);
            color: var(--dash-text);
        }

        /* Web placeholder */
        .fm-web-placeholder {
            text-align: center;
            padding: 3rem 2rem;
            color: var(--dash-text-muted);
        }

        .fm-web-placeholder ion-icon {
            font-size: 2.5rem;
            margin-bottom: .75rem;
            display: block;
            opacity: .3;
        }

        /* fm-selected-bar */
        .fm-selected-bar {
            display: none;
            align-items: center;
            justify-content: space-between;
            padding: .75rem 1.75rem;
            border-top: 1px solid var(--dash-border);
            background: rgba(163, 10, 18, .04);
        }

        .fm-selected-bar.show {
            display: flex;
        }

        .fm-selected-info {
            font-size: .8rem;
            color: var(--dash-text);
            font-weight: 600;
        }

        .fm-selected-info span {
            color: var(--dash-mint);
        }

        .fm-apply-btn {
            padding: 10px 28px;
            border-radius: 10px;
            border: none;
            cursor: pointer;
            font-size: .8rem;
            font-weight: 700;
            background: linear-gradient(135deg, var(--dash-mint), #3bb8a0);
            color: #FAF6ED;
            transition: all .2s;
            box-shadow: 0 4px 15px rgba(163, 10, 18, .25);
        }

        .fm-apply-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 6px 20px rgba(163, 10, 18, .35);
        }

        /* Fix z-index above #navbar (9999) */
        #modalFoto {
            z-index: 10000;
        }

        #modalFoto .modal-backdrop {
            z-index: 9999;
        }

        /* Responsive centering — Bootstrap 4 only sets margin:auto at min-width:576px */
        #modalFoto .modal-dialog {
            margin-left: auto;
            margin-right: auto;
        }

        /* ── Móvil (WebView de la app) ───────────────────────────────── */
        @media (max-width: 768px) {

            /* La tabla ancha pasa a ser una tarjeta por producto */
            .tp-table {
                display: block;
                min-width: 0;
                table-layout: auto;
                border-spacing: 0;
            }

            .tp-table thead {
                display: none;
            }

            .tp-table tbody {
                display: block;
            }

            .tp-table tr {
                display: grid;
                /* La primera columna es sólo la miniatura; los botones usan las 4 siguientes */
                grid-template-columns: 34px repeat(4, 1fr);
                gap: 8px 10px;
                padding: 12px;
                margin-bottom: 10px;
                border: 1px solid var(--dash-border);
                border-radius: 12px;
                background: var(--dash-card);
            }

            .tp-table tr.publicado {
                border-color: rgba(163, 10, 18, .55);
            }

            .tp-table td {
                display: block;
                padding: 0;
                background: transparent;
                border: none !important;
            }

            /* Foto en la primera columna, nombre y código en el resto */
            .tp-table td.tp-col-foto {
                grid-column: 1;
                width: auto;
            }

            .tp-table td:nth-child(2) {
                grid-column: 2 / -1;
                min-width: 0;
            }

            /* Selector de sucursal, a lo ancho */
            .tp-table td:nth-child(3) {
                grid-column: 1 / -1;
            }

            /* Stock, a lo ancho debajo de la sucursal */
            .tp-table td:nth-child(4) {
                grid-column: 1 / -1;
                display: flex;
                align-items: center;
                gap: 6px;
                font-size: .8rem;
            }

            .tp-stock-label {
                display: inline;
                color: var(--dash-text-muted);
                font-weight: 600;
            }

            /* Publicar / Detalles / Foto / Eliminar: uno por columna */
            .tp-table td:nth-child(5) {
                grid-column: 2;
            }

            .tp-table td:nth-child(6) {
                grid-column: 3;
            }

            .tp-table td:nth-child(7) {
                grid-column: 4;
            }

            .tp-table td:nth-child(8) {
                grid-column: 5;
            }

            /* Sólo el icono, en un cuadrado: el texto no cabe en un cuarto de pantalla */
            .tp-table .btn {
                font-size: 0;
                gap: 0;
                width: 38px;
                height: 38px;
                padding: 0;
                margin: 0 auto;
            }

            .tp-table .btn ion-icon {
                font-size: 17px;
            }

            /* La paginación larga (decenas de páginas) se cambia por
               anterior / página X de N / siguiente desde el JS */
            .tp-pagination {
                margin-top: 1rem;
                gap: .5rem;
                align-items: center;
            }

            .tp-pagination .btn-pg {
                min-width: 44px;
                height: 44px;
                font-size: 1.15rem;
                padding: 0;
            }

            .tp-pagination .btn-pg:disabled {
                opacity: .35;
                cursor: default;
            }

            .tp-pg-info {
                font-size: .82rem;
                color: var(--dash-text-muted);
            }
        }
    </style>
</head>

<body class="nav-md">
    <div class="container body">
        <div class="main_container">
            <?php echo $menu ?>
            <?php echo $topnav ?>

            <div class="right_col" role="main">
                <div class="row">
                    <div class="col-lg-12">


                        <div class="dash-panel">
                            <div class="panel-body">
                                <!-- Stats -->
                                <div class="tp-header">
                                    <div class="tp-stats">
                                        <div class="stat-pill">
                                            <strong><?= (int)$stats['total_inventario'] ?></strong>
                                            En inventario
                                        </div>
                                        <div class="stat-pill green">
                                            <strong id="stat-pub"><?= (int)$stats['total_publicados'] ?></strong>
                                            Publicados
                                        </div>
                                        <div class="stat-pill blue">
                                            <strong id="stat-foto"><?= (int)$stats['con_foto'] ?></strong>
                                            Con foto
                                        </div>
                                    </div>
                                    <a href="tienda_configuracion.php" class="btn btn-outline-secondary">
                                        <ion-icon name="arrow-back-outline"></ion-icon> Volver a Configuración
                                    </a>
                                </div>

                                <!-- Pro tip -->
                                <div class="pro-tip-banner">
                                    <ion-icon name="bulb-outline"></ion-icon>
                                    <div><strong>Pro Tip:</strong> Los productos con fotografía propia aparecen <strong>primero en el Marketplace</strong>. ¡Sube fotos para destacar tu tienda!</div>
                                </div>

                                <!-- Búsqueda y filtros -->
                                <div class="search-bar">
                                    <input type="text" id="buscador" placeholder="Buscar producto por nombre...">
                                    <select id="grupo-selector" style="max-width:220px;" title="Filtrar por grupo" aria-label="Filtrar por grupo">
                                        <option value="">Todos los grupos</option>
                                    </select>
                                    <select id="categoria-selector" style="max-width:220px;" title="Filtrar por categoría" aria-label="Filtrar por categoría">
                                        <option value="">Todas las categorías</option>
                                    </select>
                                    <select id="filtro-pub" style="max-width:180px;">
                                        <option value="">Todos</option>
                                        <option value="1">Publicados</option>
                                        <option value="0">No publicados</option>
                                    </select>
                                    <label class="tp-stock-filter" title="Mostrar solo productos con stock positivo">
                                        <span class="switch">
                                            <input type="checkbox" id="switch-stock">
                                            <span class="slider"></span>
                                        </span>
                                        <span>Solo con stock</span>
                                    </label>
                                </div>

                                <!-- Tabla -->
                                <div class="tp-table-wrap">
                                    <table id="tp-tabla" class="tp-table">
                                        <thead>
                                            <tr>
                                                <th class="tp-col-foto"></th>
                                                <th>Producto</th>
                                                <th class="tp-col-suc">Sucursal</th>
                                                <th class="tp-col-stock">Stock</th>
                                                <th class="tp-col-act">Publicación</th>
                                                <th class="tp-col-act">Detalles</th>
                                                <th class="tp-col-act">Foto</th>
                                                <th class="tp-col-act">Eliminar</th>
                                            </tr>
                                        </thead>
                                        <tbody id="tp-body"></tbody>
                                    </table>
                                </div>

                                <!-- La paginación la coloca DataTables al pie de la tabla -->
                            </div>
                        </div>
                    </div>
                </div>
            </div><!-- /right_col -->
        </div>
    </div>

    <!-- Toast -->
    <div class="toast-tp" id="toast-tp"></div>

    <!-- Modal Detalle -->
    <div class="modal fade" id="modalDetalle" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="border:none; border-radius:14px; overflow:hidden; background:var(--dash-card);">
                <div class="modal-header" style="border-bottom:1px solid var(--dash-border); padding:1rem 1.25rem;">
                    <h6 style="margin:0; font-weight:700; color:var(--dash-text); display:flex; align-items:center; gap:6px;">
                        <ion-icon name="information-circle-outline" style="color:var(--dash-mint); font-size:1.2rem;"></ion-icon>
                        Detalle del Producto
                    </h6>
                    <button type="button" class="btn-close" data-dismiss="modal" style="filter:invert(.6);"></button>
                </div>
                <div class="modal-body" style="padding:1.25rem;">
                    <div style="display:flex; gap:1.25rem; align-items:flex-start;">
                        <div id="det-foto" style="width:120px; height:120px; border-radius:10px; background:var(--dash-bg); border:1px solid var(--dash-border); display:flex; align-items:center; justify-content:center; overflow:hidden; flex-shrink:0;">
                            <ion-icon name="image-outline" style="font-size:2.2rem; color:var(--dash-border);"></ion-icon>
                        </div>
                        <div style="flex:1; min-width:0;">
                            <div id="det-nombre" style="font-size:1rem; font-weight:700; color:var(--dash-text); margin-bottom:.25rem;"></div>
                            <div id="det-codigo" style="font-size:.75rem; color:var(--dash-text-muted); margin-bottom:.75rem;"></div>
                            <div style="display:grid; grid-template-columns:1fr 1fr; gap:.5rem;">
                                <div class="det-field"><span class="det-label">Sucursal</span><span id="det-sucursal" class="det-value">—</span></div>
                                <div class="det-field"><span class="det-label">Stock</span><span id="det-stock" class="det-value">—</span></div>
                                <div class="det-field"><span class="det-label">Precio compra</span><span id="det-precio" class="det-value">—</span></div>
                                <div class="det-field"><span class="det-label">Mayor</span><span id="det-mayor" class="det-value">—</span></div>
                                <div class="det-field"><span class="det-label">Unidades/paca</span><span id="det-unidades" class="det-value">—</span></div>
                                <div class="det-field"><span class="det-label">Estado</span><span id="det-estado" class="det-value">—</span></div>
                                <div class="det-field" style="grid-column:1/-1;"><span class="det-label">Proveedor</span><span id="det-proveedor" class="det-value">—</span></div>
                            </div>
                        </div>
                    </div>

                    <div class="tp-reglas-box">
                        <div class="tp-reglas-head">
                            <ion-icon name="options-outline"></ion-icon>
                            Reglas de venta
                        </div>
                        <p class="tp-reglas-hint">
                            Sin regla, la tienda usa mínimo 1 y paso 1. Para vender media paca,
                            usa por ejemplo mínimo 0.5 y paso 0.5.
                        </p>
                        <div class="tp-reglas-grid">
                            <label>
                                <span>Cantidad mínima</span>
                                <input id="det-regla-min" type="number" min="0.1" max="9999.9" step="0.1" value="1">
                            </label>
                            <label>
                                <span>Incremento de + / -</span>
                                <input id="det-regla-paso" type="number" min="0.1" max="9999.9" step="0.1" value="1">
                            </label>
                        </div>
                        <button type="button" class="btn btn-success btn-sm" onclick="guardarReglasProducto()">
                            <ion-icon name="save-outline"></ion-icon> Guardar reglas
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <style>
        .tp-reglas-box {
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 1px solid var(--dash-border);
        }

        .tp-reglas-head {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: .72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .05em;
            color: var(--dash-text-muted);
        }

        .tp-reglas-head ion-icon {
            color: var(--dash-mint);
            font-size: 1rem;
        }

        .tp-reglas-hint {
            font-size: .75rem;
            color: var(--dash-text-muted);
            margin: .35rem 0 .75rem;
        }

        .tp-reglas-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: .75rem;
            margin-bottom: .75rem;
        }

        .tp-reglas-grid label {
            display: flex;
            flex-direction: column;
            gap: 4px;
            font-size: .72rem;
            font-weight: 600;
            color: var(--dash-text-muted);
        }

        .tp-reglas-grid input {
            width: 100%;
            background: var(--dash-bg);
            border: 1px solid var(--dash-border);
            color: var(--dash-text);
            border-radius: 8px;
            padding: 8px 10px;
            font-size: .85rem;
        }

        .tp-reglas-grid input:focus {
            outline: none;
            border-color: var(--dash-mint);
            box-shadow: 0 0 0 3px rgba(163, 10, 18, 0.12);
        }

        @media (max-width: 520px) {
            .tp-reglas-grid {
                grid-template-columns: 1fr;
            }
        }

        .det-field {
            display: flex;
            flex-direction: column;
        }

        .det-label {
            font-size: .65rem;
            text-transform: uppercase;
            letter-spacing: .05em;
            color: var(--dash-text-muted);
            font-weight: 600;
            margin-bottom: 2px;
        }

        .det-value {
            font-size: .85rem;
            color: var(--dash-text);
            font-weight: 500;
        }

        .det-estado-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 2px 8px;
            border-radius: 6px;
            font-size: .75rem;
            font-weight: 600;
        }

        .det-estado-badge.pub {
            background: rgba(163, 10, 18, 0.12);
            color: var(--dash-mint);
        }

        .det-estado-badge.no-pub {
            background: rgba(179, 38, 30, 0.1);
            color: var(--dash-danger);
        }
    </style>

    <!-- Modal: Selector de Foto -->
    <div class="modal fade" id="modalFoto" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="foto-modal">
                <!-- Header -->
                <div class="fm-header">
                    <div class="fm-header-left">
                        <div class="fm-product-icon">
                            <ion-icon name="camera"></ion-icon>
                        </div>
                        <div>
                            <div class="fm-title" id="fm-title">Seleccionar imagen</div>
                            <div class="fm-subtitle" id="fm-subtitle">Busca, sube o selecciona una foto para tu producto</div>
                        </div>
                    </div>
                    <button type="button" class="fm-close" data-dismiss="modal">
                        <ion-icon name="close"></ion-icon>
                    </button>
                </div>

                <!-- Tabs -->
                <div class="fm-tabs">
                    <button class="fm-tab active" data-tab="buscar" onclick="fmSwitchTab('buscar', this)">
                        <ion-icon name="search"></ion-icon> Buscar imagen
                    </button>
                    <button class="fm-tab" data-tab="subir" onclick="fmSwitchTab('subir', this)">
                        <ion-icon name="cloud-upload"></ion-icon> Subir archivo
                    </button>
                </div>

                <!-- Body -->
                <div class="fm-body">
                    <!-- Tab: Buscar -->
                    <div class="fm-panel active" id="fm-panel-buscar">
                        <div class="fm-search-wrap">
                            <ion-icon name="search" class="fm-search-icon"></ion-icon>
                            <input type="text" id="fm-search" class="fm-search-input" placeholder="Escribe el nombre del producto...">
                            <span class="fm-search-count" id="fm-count"></span>
                        </div>
                        <div class="fm-results" id="fm-results">
                            <div class="fm-empty">
                                <ion-icon name="images-outline"></ion-icon>
                                <p>Escribe para buscar imágenes de productos</p>
                            </div>
                        </div>
                    </div>

                    <!-- Tab: Subir -->
                    <div class="fm-panel" id="fm-panel-subir">
                        <div class="fm-upload-zone" id="fm-dropzone">
                            <input type="file" id="fm-file-input" accept="image/jpeg,image/png,image/webp" hidden>
                            <div class="fm-upload-icon">
                                <ion-icon name="cloud-upload-outline"></ion-icon>
                            </div>
                            <p class="fm-upload-title">Arrastra una imagen aquí</p>
                            <p class="fm-upload-hint">o haz clic para seleccionar</p>
                            <button class="fm-upload-btn" onclick="document.getElementById('fm-file-input').click()">
                                Seleccionar archivo
                            </button>
                            <p class="fm-upload-formats">JPEG, PNG o WebP — Máx. 1.5MB</p>
                        </div>
                        <div class="fm-upload-preview" id="fm-upload-preview" style="display:none;">
                            <img id="fm-preview-img" src="" alt="Preview">
                            <div class="fm-preview-actions">
                                <button class="fm-btn-secondary" onclick="fmClearPreview()">Cambiar</button>
                                <button class="fm-btn-primary" onclick="fmUploadPhoto()">Usar esta foto</button>
                            </div>
                        </div>
                    </div>

                    <!-- Tab: Web -->
                    <div class="fm-panel" id="fm-panel-web">
                        <div class="fm-web-placeholder">
                            <ion-icon name="construct-outline"></ion-icon>
                            <p class="fm-upload-title">Próximamente</p>
                            <p class="fm-upload-hint">La búsqueda web estará disponible pronto</p>
                        </div>
                    </div>
                </div>

                <!-- Selected bar -->
                <div class="fm-selected-bar" id="fm-selected-bar">
                    <div class="fm-selected-info"></div>
                    <button class="fm-apply-btn" onclick="fmApplySelected()">Aplicar imagen</button>
                </div>
            </div>
        </div>
    </div>

    <script src="../vendors/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../vendors/datatables/jquery.dataTables.min.js"></script>
    <script src="../vendors/fuse/fuse.min.js"></script>
    <script src="../vendors/select2/dist/js/select2.full.min.js"></script>
    <script>
        const SUCURSALES = <?php echo json_encode($sucursales); ?>;
        const API = 'db/tienda_productos_api.php';
        let tabla = null;
        let detalleProductoId = 0;
        let productosPorId = {};
        let categoriasPorGrupo = new Map();

        /* ── Helpers ─────────────────────────────────────────────────────── */
        function toast(msg, type = 'success') {
            const el = document.getElementById('toast-tp');
            const iconName = type === 'success' ? 'checkmark-circle-outline' : 'alert-circle-outline';
            el.innerHTML = `<ion-icon name="${iconName}"></ion-icon> <span>${msg}</span>`;
            el.className = `toast-tp show ${type}`;
            setTimeout(() => el.classList.remove('show'), 3000);
        }

        function apiPost(data) {
            const fd = new FormData();
            Object.entries(data).forEach(([k, v]) => fd.append(k, v));
            return fetch(API, {
                method: 'POST',
                body: fd
            }).then(r => r.json());
        }

        function escapeHtml(texto) {
            return String(texto == null ? '' : texto).replace(/[&<>"']/g, function(c) {
                return {
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#39;'
                } [c];
            });
        }

        function formatCantidad(n) {
            return (Number(n) || 0).toLocaleString('en-US', {
                maximumFractionDigits: 2
            });
        }

        function stockDeProducto(p, sucursalId) {
            if (!p || !p.stock_sucursales) return 0;
            const valor = p.stock_sucursales[String(sucursalId)];
            return valor == null ? 0 : Number(valor);
        }

        // Sucursal por defecto de la fila: la publicada o la primera del select.
        function sucursalActiva(p) {
            const ids = SUCURSALES.map(s => String(s.id));
            const propuesta = String(p.sucursal_id || '');
            return ids.indexOf(propuesta) !== -1 ? propuesta : String(SUCURSALES[0] ? SUCURSALES[0].id : 0);
        }

        function stockCelda(p, sucursalId) {
            const stock = stockDeProducto(p, sucursalId);
            return `<span class="tp-stock-label">Stock:</span> <span class="tp-stock-value ${stock <= 0 ? 'agotado' : ''}">${formatCantidad(stock)}</span>`;
        }

        /* ── Filtros de grupo/categoría ──────────────────────────────────── */
        function llenarCategorias(grupo, seleccionada) {
            const catSel = document.getElementById('categoria-selector');
            if (!catSel) return;

            const actual = seleccionada || '';
            const categorias = [];
            categoriasPorGrupo.forEach(function(g, nombre) {
                if (!grupo || g === grupo) categorias.push(nombre);
            });
            categorias.sort(function(a, b) {
                return a.localeCompare(b, 'es');
            });

            catSel.innerHTML = '';
            catSel.add(new Option('Todas las categorías', ''));
            categorias.forEach(function(nombre) {
                catSel.add(new Option(nombre, nombre));
            });
            catSel.value = categorias.indexOf(actual) !== -1 ? actual : '';
        }

        function actualizarFiltros(items) {
            const grupoSel = document.getElementById('grupo-selector');
            const catSel = document.getElementById('categoria-selector');
            if (!grupoSel || !catSel) return;

            const grupos = new Set();
            categoriasPorGrupo = new Map();
            items.forEach(function(p) {
                if (p.categoria_grupo) grupos.add(p.categoria_grupo);
                if (p.categoria_nombre) {
                    categoriasPorGrupo.set(p.categoria_nombre, p.categoria_grupo || '');
                }
            });

            const grupoActual = grupoSel.value;
            const categoriaActual = catSel.value;

            grupoSel.innerHTML = '';
            grupoSel.add(new Option('Todos los grupos', ''));
            Array.from(grupos).sort(function(a, b) {
                return a.localeCompare(b, 'es');
            }).forEach(function(grupo) {
                grupoSel.add(new Option(grupo, grupo));
            });
            grupoSel.value = grupos.has(grupoActual) ? grupoActual : '';

            llenarCategorias(grupoSel.value, categoriaActual);
        }

        /* ── Render ──────────────────────────────────────────────────────── */
        function renderGrid(items) {
            productosPorId = {};
            tabla.clear();

            items.forEach(p => {
                productosPorId[p.id] = p;

                const pub = p.estado_publicacion == 1;
                const hasFoto = !!p.foto_url;
                const sucursalId = sucursalActiva(p);
                const stock = stockDeProducto(p, sucursalId);

                let controlHtml = '';
                if (pub) {
                    const sucName = SUCURSALES.find(s => s.id == sucursalId)?.nombre || '—';
                    controlHtml = `<span class="tp-sucursal-badge">${escapeHtml(sucName)}</span>`;
                } else {
                    controlHtml = `<select id="suc-${p.id}" class="sucursal-select">`;
                    if (SUCURSALES.length > 0) {
                        SUCURSALES.forEach(s => {
                            const sel = String(s.id) === String(sucursalId) ? 'selected' : '';
                            controlHtml += `<option value="${s.id}" ${sel}>${escapeHtml(s.nombre)}</option>`;
                        });
                    } else {
                        controlHtml += `<option value="">Sin sucursales</option>`;
                    }
                    controlHtml += `</select>`;
                }

                const reglaMin = Number(p.minimo_cantidad) > 0 ? Number(p.minimo_cantidad) : 1;
                const reglaPaso = Number(p.paso_cantidad) > 0 ? Number(p.paso_cantidad) : 1;
                const reglaHtml = (reglaMin !== 1 || reglaPaso !== 1)
                    ? `<div class="tp-regla-mini"><ion-icon name="options-outline"></ion-icon> Mín. ${reglaMin} · Paso ${reglaPaso}</div>`
                    : '';
                const comboHtml = Number(p.es_combo) === 1
                    ? `<span class="tp-combo-badge"><ion-icon name="layers-outline"></ion-icon> Combo</span>`
                    : '';

                const fila = tabla.row.add([
                    `<div class="tp-foto-check ${hasFoto ? 'has-foto' : 'no-foto'}" title="${hasFoto ? 'Tiene foto' : 'Sin foto'}">
                        <ion-icon name="${hasFoto ? 'image-outline' : 'camera-outline'}"></ion-icon>
                    </div>`,
                    `<div class="tp-nombre" title="${escapeHtml(p.nombre)}">${escapeHtml(p.nombre)}</div>
                     <div class="tp-cod">COD: ${escapeHtml(p.codigo_barras || 'N/A')}</div>
                     ${comboHtml}${reglaHtml}`,
                    controlHtml,
                    stockCelda(p, sucursalId),
                    `<button class="btn btn-sm btn-pub ${pub ? 'btn-outline-success' : 'btn-outline-danger'}"
                            onclick="togglePub(${p.id}, ${pub ? 0 : 1}, this)"
                            title="${pub ? 'Quitar de la tienda' : 'Publicar en la tienda'}">
                        <ion-icon name="${pub ? 'eye-off-outline' : 'eye-outline'}"></ion-icon>
                        ${pub ? 'Quitar' : 'Publicar'}
                    </button>`,
                    `<button class="btn btn-outline-secondary btn-sm" onclick="verDetalle(${p.id})" title="Ver detalle">
                        <ion-icon name="information-circle-outline"></ion-icon> Detalles
                    </button>`,
                    `<button class="btn btn-outline-secondary btn-sm" onclick="abrirFoto(${p.id})" title="${hasFoto ? 'Cambiar foto' : 'Subir foto'}">
                        <ion-icon name="camera-outline"></ion-icon>
                        ${hasFoto ? 'Cambiar' : 'Subir'}
                    </button>`,
                    `${hasFoto ? `<button class="btn btn-outline-danger btn-sm" onclick="borrarFoto(${p.id}, this)" title="Eliminar foto">
                        <ion-icon name="trash-outline"></ion-icon>
                    </button>` : ''}`
                ]);

                $(fila.node()).attr({
                    'data-id': p.id,
                    'data-grupo': p.categoria_grupo || '',
                    'data-categoria': p.categoria_nombre || '',
                    'data-pub': pub ? '1' : '0',
                    'data-stock': String(stock)
                }).toggleClass('publicado', pub);
            });

            actualizarFiltros(items);
            tabla.draw();
        }

        /* ── Cargar productos ────────────────────────────────────────────── */
        function cargar() {
            fetch(`${API}?action=listar`)
                .then(r => r.json())
                .then(data => {
                    if (!data.ok) return;
                    renderGrid(data.data || []);
                })
                .catch(err => {
                    console.error('Error fetching data:', err);
                    toast('Error al cargar productos', 'error');
                });
        }

        /* ── Toggle publicación ─────────────────────────────────────────── */
        function togglePub(productoId, nuevoEstado, btn) {
            let sucursalId = 0;
            if (nuevoEstado === 1) {
                const sel = document.getElementById(`suc-${productoId}`);
                sucursalId = sel ? sel.value : 0;
                if (!sucursalId) {
                    toast('Debes indicar la sucursal', 'error');
                    return;
                }
            }

            apiPost({
                    action: 'toggle',
                    producto_id: productoId,
                    publicado: nuevoEstado,
                    sucursal_id: sucursalId
                })
                .then(r => {
                    if (!r.ok) {
                        toast('Error: ' + r.msg, 'error');
                        return;
                    }
                    toast(nuevoEstado ? 'Publicado en tu tienda' : 'Quitado de la tienda', 'success');
                    cargar();
                });
        }

        /* ── Ver detalle ──────────────────────────────────────────────────── */
        function verDetalle(id) {
            fetch(`${API}?action=detalle&id=${id}`)
                .then(r => r.json())
                .then(r => {
                    console.log('detalle response:', r);
                    if (!r.ok) {
                        toast(r.msg || 'Error', 'error');
                        return;
                    }
                    const d = r.data;
                    if (!d) {
                        toast('Sin datos', 'error');
                        return;
                    }

                    // Foto
                    const fotoEl = document.getElementById('det-foto');
                    if (d.foto_url) {
                        fotoEl.innerHTML = `<img src="${d.foto_url}" alt="${d.nombre || ''}" style="width:100%;height:100%;object-fit:cover;" onerror="this.style.display='none';this.nextElementSibling.style.display='flex';"><div style="display:none;width:100%;height:100%;align-items:center;justify-content:center;"><ion-icon name="image-outline" style="font-size:2.2rem;color:var(--dash-border);"></ion-icon></div>`;
                    } else {
                        fotoEl.innerHTML = `<ion-icon name="image-outline" style="font-size:2.2rem;color:var(--dash-border);"></ion-icon>`;
                    }

                    detalleProductoId = Number(d.id) || 0;
                    document.getElementById('det-nombre').textContent = d.nombre || '—';
                    document.getElementById('det-codigo').textContent = d.codigo ? `COD: ${d.codigo}` : 'Sin código';
                    document.getElementById('det-regla-min').value = d.minimo_cantidad != null ? d.minimo_cantidad : 1;
                    document.getElementById('det-regla-paso').value = d.paso_cantidad != null ? d.paso_cantidad : 1;
                    document.getElementById('det-sucursal').textContent = d.sucursal || '—';
                    document.getElementById('det-stock').textContent = d.stock != null ? d.stock : '—';
                    document.getElementById('det-precio').textContent = d.precio_compra != null ? `$${Number(d.precio_compra).toFixed(2)}` : '—';
                    document.getElementById('det-mayor').textContent = d.mayor == 1 ? 'Sí' : 'No';
                    document.getElementById('det-unidades').textContent = d.unidades || '—';
                    document.getElementById('det-proveedor').textContent = d.proveedor || '—';

                    const estadoEl = document.getElementById('det-estado');
                    if (d.publicado) {
                        estadoEl.innerHTML = '<span class="det-estado-badge pub"><ion-icon name="eye-outline"></ion-icon> Publicado</span>';
                    } else {
                        estadoEl.innerHTML = '<span class="det-estado-badge no-pub"><ion-icon name="eye-off-outline"></ion-icon> No publicado</span>';
                    }

                    $('#modalDetalle').modal('show');
                })
                .catch(err => {
                    console.error('detalle error:', err);
                    toast('Error al cargar detalle', 'error');
                });
        }

        /* ── Guardar reglas de cantidad ────────────────────────────────── */
        function guardarReglasProducto() {
            if (!detalleProductoId) return;

            const minimo = parseFloat(document.getElementById('det-regla-min').value);
            const paso = parseFloat(document.getElementById('det-regla-paso').value);
            if (!isFinite(minimo) || !isFinite(paso) || minimo < 0.1 || paso < 0.1) {
                toast('El mínimo y el paso deben ser 0.1 o mayor', 'error');
                return;
            }

            apiPost({
                    action: 'guardar_reglas',
                    producto_id: detalleProductoId,
                    minimo_cantidad: minimo,
                    paso_cantidad: paso
                })
                .then(r => {
                    if (!r.ok) {
                        toast('Error: ' + (r.msg || 'No se pudieron guardar'), 'error');
                        return;
                    }
                    document.getElementById('det-regla-min').value = r.minimo_cantidad;
                    document.getElementById('det-regla-paso').value = r.paso_cantidad;
                    toast('Reglas guardadas', 'success');
                    cargar();
                })
                .catch(() => toast('Error al guardar las reglas', 'error'));
        }

        /* ── Subir foto ─────────────────────────────────────────────────── */
        let fmSelectedImage = null;
        let fmProductos = [];
        let fmFuse = null;
        let fmProductoActual = null;

        // Cargar JSON de productos para búsqueda
        fetch('../../iseller_store/img_sitema/productos.json')
            .then(r => r.json())
            .then(data => {
                fmProductos = data;
                fmFuse = new Fuse(data, {
                    threshold: 0.35,
                    distance: 50,
                    includeScore: true
                });
            })
            .catch(() => {});

        function abrirFoto(productoId) {
            fmProductoActual = productoId;
            fmSelectedImage = null;
            fmClearPreview();

            // Buscar nombre del producto en la tabla
            const card = document.querySelector(`tr[data-id="${productoId}"]`);
            const nombre = card ? card.querySelector('.tp-nombre')?.textContent || '' : '';

            document.getElementById('fm-title').textContent = nombre || 'Seleccionar imagen';
            document.getElementById('fm-subtitle').textContent = 'Busca, sube o selecciona una foto para tu producto';

            // Pre-llenar búsqueda
            const searchInput = document.getElementById('fm-search');
            searchInput.value = nombre;
            fmDoSearch(nombre);

            // Reset tabs
            fmSwitchTab('buscar', document.querySelector('.fm-tab[data-tab="buscar"]'));

            $('#modalFoto').modal('show');
        }

        function fmSwitchTab(tab, btn) {
            document.querySelectorAll('.fm-tab').forEach(t => t.classList.remove('active'));
            document.querySelectorAll('.fm-panel').forEach(p => p.classList.remove('active'));
            btn.classList.add('active');
            document.getElementById(`fm-panel-${tab}`).classList.add('active');
        }

        function fmDoSearch(query) {
            const container = document.getElementById('fm-results');
            const countEl = document.getElementById('fm-count');

            if (!query || !fmFuse) {
                container.innerHTML = `<div class="fm-empty text-center">
            <ion-icon name="images-outline"></ion-icon>
            <p>Escribe para buscar imágenes de productos</p>
        </div>`;
                countEl.textContent = '';
                return;
            }

            const results = fmFuse.search(query);
            countEl.textContent = `${results.length} resultado${results.length !== 1 ? 's' : ''}`;

            if (results.length === 0) {
                container.innerHTML = `<div class="fm-empty">
            <ion-icon name="search-outline"></ion-icon>
            <p>No se encontraron imágenes para "<strong>${query}</strong>"</p>
        </div>`;
                return;
            }

            container.innerHTML = results.map(r => {
                const nombre = r.item;
                const fileName = nombre.replace(/\s+/g, '-').toLowerCase();
                return `<div class="fm-result-card" onclick="fmSelectImage('${fileName}', this)" title="${nombre}">
            <img src="../../iseller_store/img_sitema/${fileName}.webp" alt="${nombre}"
                 onerror="this.parentElement.style.display='none'">
            <div class="fm-result-name">${nombre}</div>
        </div>`;
            }).join('');
        }

        function fmSelectImage(fileName, el) {
            document.querySelectorAll('.fm-result-card').forEach(c => c.classList.remove('selected'));
            el.classList.add('selected');
            fmSelectedImage = fileName;

            const bar = document.querySelector('.fm-selected-bar');
            bar.classList.add('show');
            bar.querySelector('.fm-selected-info').innerHTML = `Seleccionado: <span>${fileName.replace(/-/g, ' ')}</span>`;
        }

        function fmApplySelected() {
            if (!fmSelectedImage || !fmProductoActual) return;
            toast('Aplicando imagen…', 'success');

            fetch(`../../iseller_store/img_sitema/${fmSelectedImage}.webp`)
                .then(r => {
                    if (!r.ok) throw new Error('Imagen no encontrada');
                    return r.blob();
                })
                .then(blob => {
                    const file = new File([blob], `${fmSelectedImage}.webp`, {
                        type: 'image/webp'
                    });
                    const fd = new FormData();
                    fd.append('action', 'upload_foto');
                    fd.append('producto_id', fmProductoActual);
                    fd.append('foto', file);

                    return fetch(API, {
                        method: 'POST',
                        body: fd
                    });
                })
                .then(r => r.json())
                .then(r => {
                    if (!r.ok) {
                        toast('Error: ' + r.msg, 'error');
                        return;
                    }
                    toast('Foto aplicada con éxito', 'success');
                    $('#modalFoto').modal('hide');
                    cargar();
                })
                .catch(() => toast('Error al aplicar imagen', 'error'));
        }

        // Upload zone
        function fmClearPreview() {
            document.getElementById('fm-upload-preview').style.display = 'none';
            document.getElementById('fm-dropzone').style.display = '';
            document.getElementById('fm-file-input').value = '';
        }

        document.getElementById('fm-search')?.addEventListener('input', function() {
            clearTimeout(this._debounce);
            this._debounce = setTimeout(() => fmDoSearch(this.value), 200);
        });

        document.getElementById('fm-file-input')?.addEventListener('change', function() {
            if (!this.files[0]) return;
            const file = this.files[0];
            const reader = new FileReader();
            reader.onload = e => {
                document.getElementById('fm-preview-img').src = e.target.result;
                document.getElementById('fm-dropzone').style.display = 'none';
                document.getElementById('fm-upload-preview').style.display = '';
            };
            reader.readAsDataURL(file);
        });

        function fmUploadPhoto() {
            const input = document.getElementById('fm-file-input');
            if (!input.files[0] || !fmProductoActual) return;

            const fd = new FormData();
            fd.append('action', 'upload_foto');
            fd.append('producto_id', fmProductoActual);
            fd.append('foto', input.files[0]);
            toast('Subiendo foto…', 'success');

            fetch(API, {
                    method: 'POST',
                    body: fd
                })
                .then(r => r.json())
                .then(r => {
                    if (!r.ok) {
                        toast('Error: ' + r.msg, 'error');
                        return;
                    }
                    toast('Foto guardada con éxito', 'success');
                    $('#modalFoto').modal('hide');
                    cargar();
                });
        }

        // Drag & drop
        const dropzone = document.getElementById('fm-dropzone');
        if (dropzone) {
            dropzone.addEventListener('dragover', e => {
                e.preventDefault();
                dropzone.classList.add('dragover');
            });
            dropzone.addEventListener('dragleave', () => dropzone.classList.remove('dragover'));
            dropzone.addEventListener('drop', e => {
                e.preventDefault();
                dropzone.classList.remove('dragover');
                if (e.dataTransfer.files.length) {
                    document.getElementById('fm-file-input').files = e.dataTransfer.files;
                    document.getElementById('fm-file-input').dispatchEvent(new Event('change'));
                }
            });
        }

        /* ── Borrar foto ─────────────────────────────────────────────────── */
        function borrarFoto(productoId) {
            if (!confirm('¿Eliminar la foto personalizada de este producto?')) return;
            apiPost({
                    action: 'delete_foto',
                    producto_id: productoId
                })
                .then(r => {
                    if (!r.ok) {
                        toast('Error', 'error');
                        return;
                    }
                    toast('Foto eliminada', 'success');
                    cargar();
                });
        }

        /* ── DataTable + filtros ────────────────────────────────────────── */
        tabla = $('#tp-tabla').DataTable({
            dom: 't<"tp-dt-footer"lip>',
            pageLength: 25,
            lengthMenu: [
                [10, 25, 50, -1],
                [10, 25, 50, 'Todos']
            ],
            ordering: false,
            autoWidth: false,
            columnDefs: [{
                targets: [0, 2, 3, 4, 5, 6, 7],
                searchable: false
            }],
            language: {
                lengthMenu: 'Mostrar _MENU_ productos',
                info: 'Mostrando _START_ a _END_ de _TOTAL_ productos',
                infoEmpty: 'Mostrando 0 a 0 de 0 productos',
                infoFiltered: '(filtrado de _MAX_ en total)',
                zeroRecords: 'No se encontraron productos',
                emptyTable: 'No se encontraron productos.',
                paginate: {
                    first: 'Primero',
                    last: 'Último',
                    next: 'Siguiente',
                    previous: 'Anterior'
                }
            }
        });

        $.fn.dataTable.ext.search.push(function(settings, data, dataIndex) {
            if (settings.nTable.id !== 'tp-tabla') return true;

            const tr = settings.aoData[dataIndex] ? settings.aoData[dataIndex].nTr : null;
            if (!tr) return true;

            const grupo = document.getElementById('grupo-selector')?.value || '';
            const categoria = document.getElementById('categoria-selector')?.value || '';
            const pub = document.getElementById('filtro-pub')?.value || '';

            if (grupo && tr.dataset.grupo !== grupo) return false;
            if (categoria && tr.dataset.categoria !== categoria) return false;
            if (pub !== '' && tr.dataset.pub !== pub) return false;
            if (document.getElementById('switch-stock')?.checked && !(parseFloat(tr.dataset.stock || '0') > 0)) return false;
            return true;
        });

        // Búsqueda del encabezado
        let debounce;
        document.getElementById('buscador').addEventListener('input', function() {
            clearTimeout(debounce);
            debounce = setTimeout(() => tabla.search(this.value).draw(), 300);
        });

        document.getElementById('filtro-pub').addEventListener('change', () => tabla.draw(false));
        document.getElementById('switch-stock').addEventListener('change', () => tabla.draw(false));

        document.getElementById('grupo-selector').addEventListener('change', function() {
            llenarCategorias(this.value, document.getElementById('categoria-selector').value);
            tabla.draw(false);
        });
        document.getElementById('categoria-selector').addEventListener('change', () => tabla.draw(false));

        // Cambiar la sucursal de una fila actualiza el stock en esa fila.
        $('#tp-tabla').on('change', '.sucursal-select', function() {
            const tr = this.closest('tr');
            const p = productosPorId[tr ? tr.dataset.id : ''];
            if (!p || !tr) return;

            const stock = stockDeProducto(p, this.value);
            const valueEl = tr.querySelector('.tp-stock-value');
            if (valueEl) {
                valueEl.textContent = formatCantidad(stock);
                valueEl.classList.toggle('agotado', stock <= 0);
            }
            tr.dataset.stock = String(stock);
            if (document.getElementById('switch-stock').checked) {
                tabla.draw(false);
            }
        });

        // Carga inicial
        cargar();
    </script>
    <script src="js/nombre_pagina.js?v=<?php echo @filemtime(__DIR__ . '/js/nombre_pagina.js'); ?>"></script>
</body>

</html>