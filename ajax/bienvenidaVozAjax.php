<?php

$peticionAjax = true;

require_once "../config/APP.php";

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'activar' => false, 'mensaje' => 'Método no permitido']);
    exit();
}

session_start(['name' => 'SMP']);

if (!isset($_SESSION['id_smp']) || (int)($_SESSION['rol_smp'] ?? 0) !== 1) {
    session_write_close();
    echo json_encode(['ok' => false, 'activar' => false]);
    exit();
}

if (empty($_SESSION['voz_bienvenida_pendiente'])) {
    session_write_close();
    echo json_encode(['ok' => true, 'activar' => false]);
    exit();
}

// Consumir la bandera de un solo uso antes de liberar la sesión
unset($_SESSION['voz_bienvenida_pendiente']);
session_write_close();

require_once "../controllers/bienvenidaVozController.php";

try {
    $controller = new bienvenidaVozController();
    $payload = $controller->obtener_datos_bienvenida_controller();
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log("Error en bienvenidaVozAjax: " . $e->getMessage());
    echo json_encode([
        'ok'      => false,
        'activar' => false,
        'mensaje' => 'No se pudo obtener el resumen de bienvenida'
    ]);
}
