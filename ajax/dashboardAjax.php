<?php
require_once '../config/APP.php';
session_start(['name' => 'SMP']);
header('Content-Type: application/json; charset=utf-8');

$peticionAjax = true;
require_once '../controllers/dashboardController.php';

$response = ['success' => false, 'data' => null, 'message' => ''];

// Validar sesión mínima
if (!isset($_SESSION['id_smp'])) {
    echo json_encode(['success' => false, 'message' => 'Sesión expirada']);
    exit();
}

session_write_close();

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $su_id = null;
        $rol = (int)($_SESSION['rol_smp'] ?? 0);
        if (in_array($rol, [2, 3])) {
            $su_id = isset($_SESSION['sucursal_smp']) && $_SESSION['sucursal_smp'] !== '' ? (int)$_SESSION['sucursal_smp'] : null;
        } elseif ($rol === 1) {
            // admin: puede filtrar por sucursal desde el select; 'todas' => todas (null)
            $su_id_param = isset($_GET['su_id']) && $_GET['su_id'] !== '' && $_GET['su_id'] !== 'todas'
                ? (int) $_GET['su_id'] : null;
            $su_id = $su_id_param;
        }

        if (isset($_GET['dashboardAjax'])) {
            $action = $_GET['dashboardAjax'];

            $periodo = $_GET['periodo'] ?? '30d';
            $fecha_desde = $_GET['fecha_desde'] ?? null;
            $fecha_hasta = $_GET['fecha_hasta'] ?? null;

            // validar rango de fechas custom
            if ($periodo === 'custom' && ((!empty($fecha_desde) != !empty($fecha_hasta)))) {
                $response = ['success' => false, 'message' => 'Rango de fechas incompleto'];
                echo json_encode($response);
                exit();
            }

            if ($action === 'obtener_vencimientos_ajax') {
                $data = dashboardController::contar_vencimientos_por_estado_controller($su_id);
                $formatted = [];
                foreach ($data as $item) {
                    $formatted[$item['estado']] = (int)$item['cantidad'];
                }
                $response = [
                    'success' => true,
                    'data' => [
                        'expirados' => $formatted['expirado'] ?? 0,
                        'proximos' => $formatted['proximo'] ?? 0,
                        'disponibles' => $formatted['disponible'] ?? 0
                    ]
                ];
            } elseif ($action === 'obtener_stock_minimo_ajax') {
                $data = dashboardController::obtener_stock_minimo_controller($su_id);
                $response = ['success' => true, 'data' => $data ?? []];
            } elseif ($action === 'obtener_productos_vendidos_ajax') {
                $data = dashboardController::obtener_productos_mas_vendidos_controller($su_id);
                $response = ['success' => true, 'data' => $data ?? []];
            } elseif ($action === 'obtener_ventas_mensuales_ajax') {
                $data = dashboardController::obtener_ventas_mensuales_controller($su_id);
                $response = ['success' => true, 'data' => $data ?? []];
            } elseif ($action === 'obtener_ventas_margen_ajax') {
                $data = dashboardController::obtener_ventas_margen_diario_controller($su_id, $periodo, $fecha_desde, $fecha_hasta);
                $response = ['success' => true, 'data' => $data ?? []];
            } elseif ($action === 'obtener_kpis_ajax') {
                $data = dashboardController::obtener_kpis_periodo_controller($su_id, $periodo, $fecha_desde, $fecha_hasta);
                $response = ['success' => true, 'data' => $data];
            } elseif ($action === 'obtener_alertas_ajax') {
                $data = dashboardController::obtener_alertas_controller($su_id, 20);
                $response = ['success' => true, 'data' => $data ?? []];
            } elseif ($action === 'obtener_top_margen_ajax') {
                $data = dashboardController::obtener_top_margen_controller($su_id, $periodo, $fecha_desde, $fecha_hasta, 15);
                $response = ['success' => true, 'data' => $data ?? []];
            } elseif ($action === 'obtener_top_unidades_ajax') {
                $data = dashboardController::obtener_top_unidades_vendidas_controller($su_id, $periodo, $fecha_desde, $fecha_hasta, 15);
                $response = ['success' => true, 'data' => $data ?? []];
            } elseif ($action === 'obtener_comparativo_sucursales_ajax') {
                if ($rol === 1) {
                    $data = dashboardController::obtener_comparativo_sucursales_controller($periodo, $fecha_desde, $fecha_hasta);
                    $response = ['success' => true, 'data' => $data ?? []];
                } else {
                    $response = ['success' => false, 'message' => 'No autorizado'];
                }
            } elseif ($action === 'obtener_ultimas_compras_ajax') {
                $data = dashboardController::obtener_ultimas_compras_controller($su_id, $periodo, $fecha_desde, $fecha_hasta, 50);
                $response = ['success' => true, 'data' => $data ?? []];
            } elseif ($action === 'obtener_mermas_ajax') {
                $data = dashboardController::obtener_mermas_periodo_controller($su_id, $periodo, $fecha_desde, $fecha_hasta, 15);
                $response = ['success' => true, 'data' => $data ?? []];
            } elseif ($action === 'obtener_cajas_cerradas_ajax') {
                $data = dashboardController::obtener_cajas_cerradas_controller($su_id, $periodo, $fecha_desde, $fecha_hasta, 10);
                $response = ['success' => true, 'data' => $data ?? []];
            }
        }
    }
} catch (Exception $e) {
    $response = [
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ];
}

echo json_encode($response);
?>
