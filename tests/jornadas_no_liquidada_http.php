<?php
/** Despacho y autorización reales con dependencias simuladas; no usa la base operativa. */
if (($argv[1] ?? '') === '--caso') {
    $caso = $argv[2];
    class Jornada {
        public function obtener_empleado_por_usuario($id) {
            return ['id_empl' => 1, 'esta_empl' => $GLOBALS['caso'] === 'inactivo' ? 0 : 1,
                'rol_nomb' => $GLOBALS['caso'] === 'otro_rol' ? 'Empleado' : 'Contabilidad'];
        }
        public function tiene_permiso_menu($rol, $menu, $jefe) {
            return $menu === 'liquidacion' && $GLOBALS['caso'] !== 'sin_menu';
        }
    }
    class JornadaContable {
        public function marcar_no_liquidada($id, $motivo, $actor) {
            return ['jornada_id' => $id, 'motivo' => $motivo, 'actor' => $actor];
        }
    }
    class JornadaReporteContable {}
    $_SESSION = ['user_id' => 9, 'user_rol' => 2, 'csrf_jornadas' => 'token-valido'];
    if ($caso === 'sin_sesion') $_SESSION = [];
    if ($caso === 'sin_rol') unset($_SESSION['user_rol']);
    $_GET = ['op' => 'marcarNoLiquidada'];
    $_POST = ['jornada_id' => '10', 'csrf_token' => 'token-valido', 'motivo' => 'No corresponde', 'user_id' => '999'];
    $_SERVER['REQUEST_METHOD'] = $caso === 'get' ? 'GET' : 'POST';
    if ($caso === 'csrf') $_POST['csrf_token'] = 'incorrecto';
    if ($caso === 'sin_csrf') unset($_POST['csrf_token']);
    if ($caso === 'id') $_POST['jornada_id'] = '-1';
    if ($caso === 'id_array') $_POST['jornada_id'] = ['10'];
    register_shutdown_function(static function () { fwrite(STDERR, (string)http_response_code()); });
    $fuente = file_get_contents(__DIR__ . '/../controller/jornada_contable.php');
    $fuente = preg_replace('/^require_once .*;\r?$/m', '', $fuente);
    eval(substr($fuente, 5));
    exit;
}
$casos = ['sin_sesion' => 401, 'sin_rol' => 401, 'otro_rol' => 403, 'inactivo' => 403,
    'sin_menu' => 403, 'get' => 405, 'csrf' => 419, 'sin_csrf' => 419, 'id' => 422,
    'id_array' => 422, 'correcto' => 200];
foreach ($casos as $caso => $esperado) {
    $proceso = proc_open([PHP_BINARY, __FILE__, '--caso', $caso],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($proceso)) throw new RuntimeException('No se pudo iniciar el caso.');
    fclose($pipes[0]);
    $respuesta = stream_get_contents($pipes[1]);
    $status = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $codigo = proc_close($proceso);
    $json = json_decode($respuesta, true, 512, JSON_THROW_ON_ERROR);
    if ($codigo !== 0 || $status !== (string)$esperado || $json['success'] !== ($esperado === 200)) {
        throw new RuntimeException('Fallo de autorización/despacho: ' . $caso . ' / ' . $status);
    }
    if ($caso === 'correcto' && ($json['data'] !== ['jornada_id' => 10, 'motivo' => 'No corresponde', 'actor' => 9])) {
        throw new RuntimeException('El actor debe proceder de la sesión.');
    }
    echo "OK: $caso -> $esperado\n";
}
