<?php

// Evita que avisos PHP o salidas accidentales contaminen la respuesta AJAX.
ob_start();
ini_set('display_errors', '0');

// Todas las respuestas del controlador utilizan JSON y no se almacenan en caché.
function jcf_responder($estado, $datos)
{
    if (ob_get_level() > 0) {
        ob_clean();
    }
    http_response_code($estado);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    $json = json_encode($datos, JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        http_response_code(500);
        $json = '{"success":false,"message":"No fue posible generar la respuesta."}';
    }
    echo $json;
    exit;
}

// Comprueba que la fecha tenga formato ISO y que exista en el calendario.
function jcf_fecha_valida($valor)
{
    if (!is_string($valor)) {
        return false;
    }
    $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
    return $fecha && $fecha->format('Y-m-d') === $valor;
}

try {
    require_once __DIR__ . '/../config/conexion.php';
    require_once __DIR__ . '/../models/JornadaControlFirmas.php';

    $user_id = (int) ($_SESSION['user_id'] ?? 0);
    if ($user_id <= 0) {
        jcf_responder(401, ['success' => false, 'message' => 'Debe iniciar sesión.']);
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    // El alcance general solo se concede mediante el nuevo permiso de menú.
    $modelo = new JornadaControlFirmas();
    if (!$modelo->tiene_acceso($user_id)) {
        jcf_responder(403, ['success' => false, 'message' => 'No tiene permiso para consultar el control general de firmas.']);
    }

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        jcf_responder(405, ['success' => false, 'message' => 'Método no permitido.']);
    }

    if (($_GET['op'] ?? '') !== 'listar') {
        jcf_responder(400, ['success' => false, 'message' => 'Operación no válida.']);
    }

    $fecha_desde = $_GET['fecha_desde'] ?? '';
    $fecha_hasta = $_GET['fecha_hasta'] ?? '';

    // Los filtros se validan antes de invocar la consulta parametrizada.
    if (!jcf_fecha_valida($fecha_desde) || !jcf_fecha_valida($fecha_hasta)
        || $fecha_desde > $fecha_hasta) {
        jcf_responder(422, ['success' => false, 'message' => 'Seleccione un rango de fechas válido.']);
    }

    $filas = $modelo->listar_control_firmas($fecha_desde, $fecha_hasta);
    jcf_responder(200, [
        'success' => true,
        'data' => $filas,
        'fecha_desde' => $fecha_desde,
        'fecha_hasta' => $fecha_hasta
    ]);
} catch (Throwable $e) {
    error_log('Control general de firmas: ' . $e->getMessage());
    jcf_responder(500, [
        'success' => false,
        'message' => 'No fue posible consultar el control general de firmas.'
    ]);
}
