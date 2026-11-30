<?php

/** Consulta gerencial de solo lectura: la autorizacion por perfil se administra fuera de este modulo. */
ob_start();
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function responderPlannerGerencia(array $datos, int $codigo = 200): never
{
    if (ob_get_length()) {
        ob_clean();
    }
    http_response_code($codigo);
    echo json_encode(
        ['status' => $codigo < 400 ? 'success' : 'error', 'data' => $datos],
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
}

try {
    require_once __DIR__ . '/../config/conexion.php';
    require_once __DIR__ . '/../models/PlannerGerencia.php';

    $actor = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$actor) {
        responderPlannerGerencia(['message' => 'Debe iniciar sesion.'], 401);
    }

    // El sistema existente administra el acceso al modulo desde su tabla de perfiles.
    // Se conserva la autenticacion de sesion y la proteccion CSRF del endpoint AJAX.
    $modelo = new PlannerGerencia();
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        responderPlannerGerencia(['message' => 'Utilice POST.'], 405);
    }
    $csrf = $_POST['csrf_token'] ?? null;
    if (!is_string($csrf) || empty($_SESSION['planner_gerencia_csrf']) ||
        !hash_equals($_SESSION['planner_gerencia_csrf'], $csrf)) {
        responderPlannerGerencia(['message' => 'El formulario vencio. Recargue la pagina.'], 403);
    }
    $op = $_GET['op'] ?? null;
    if (!is_string($op) || !in_array($op, ['inicial', 'consultar'], true)) {
        responderPlannerGerencia(['message' => 'Operacion no valida.'], 400);
    }
    session_write_close();

    if ($op === 'inicial') {
        $empleados = $modelo->empleadosCorporativos();
        responderPlannerGerencia([
            'periodos' => $modelo->periodos(),
            'empleados' => $empleados,
            'tendencia' => $modelo->tendencia($empleados),
        ]);
    }

    $periodo = $_POST['periodo'] ?? null;
    if (!is_string($periodo) || !preg_match('/\A20\d{2}-(?:0[1-9]|1[0-2])-01\z/', $periodo)) {
        responderPlannerGerencia(['message' => 'Periodo invalido.'], 400);
    }
    $resultado = $modelo->resumen($periodo, $modelo->empleadosCorporativos());
    if ($resultado === null) {
        responderPlannerGerencia(['message' => 'El periodo no tiene un plan asociado.'], 404);
    }
    responderPlannerGerencia($resultado);
} catch (Throwable $e) {
    // Nunca mostrar SQL, identificadores de cuentas, secretos ni datos Graph en la respuesta.
    error_log('[PlannerGerencia] Error interno: ' . get_class($e));
    responderPlannerGerencia(['message' => 'No fue posible obtener el informe guardado.'], 500);
}
