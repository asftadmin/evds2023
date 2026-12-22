<?php
require_once '../../config/conexion.php';
require_once '../../models/JornadaControlFirmas.php';

if (empty($_SESSION['user_id'])) {
    header('location:' . Conectar::ruta() . 'index.php');
    exit;
}

// Verifica el permiso tanto al abrir la pantalla como en el controlador AJAX.
try {
    $modelo = new JornadaControlFirmas();
    if (!$modelo->tiene_acceso((int) $_SESSION['user_id'])) {
        http_response_code(403);
        exit('No tiene permiso para consultar el control general de firmas.');
    }
} catch (Throwable $e) {
    error_log('Control general de firmas (vista): ' . $e->getMessage());
    http_response_code(500);
    exit('No fue posible abrir el control general de firmas.');
}

// Indicadores exclusivos según el estado general calculado por el modelo.
$indicadores = [
    ['total', 'Empleados del periodo', 'info', 'users'],
    ['pendiente-confirmacion', 'Pend. confirmación', 'warning', 'signature'],
    ['pendiente-aprobacion', 'Pend. aprobación', 'warning', 'user-check'],
    ['pendiente-firma', 'Pend. firma final', 'danger', 'file-signature'],
    ['completados', 'Completados', 'success', 'check-circle'],
    ['revisar', 'Revisar firma', 'secondary', 'exclamation-triangle']
];
?>
<!DOCTYPE html>
<html lang="es">
<?php require_once '../MainHead/head.php'; ?>
<title>Control general de firmas</title>
<link rel="stylesheet" href="jornadas.css">
</head>

<body class="hold-transition sidebar-mini layout-fixed">
    <div class="wrapper">
        <?php require_once '../MainNav/nav.php'; ?>
        <?php require_once '../MainMenu/menu.php'; ?>

        <div class="content-wrapper">
            <section class="content-header">
                <div class="container-fluid">
                    <h1>Control general de firmas</h1>
                </div>
            </section>

            <section class="content pb-3">
                <div class="container-fluid">
                    <!-- Filtros para consultar el periodo y localizar empleados. -->
                    <div class="card card-outline card-dark">
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="form-group mb-md-0">
                                        <label for="filtro_fechas">Periodo</label>
                                        <input type="text" id="filtro_fechas" class="form-control"
                                            autocomplete="off" readonly>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group mb-md-0">
                                        <label for="empleado_id">Empleado</label>
                                        <select id="empleado_id" class="form-control select2" style="width: 100%;">
                                            <option value="">Todos los empleados</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group mb-md-0">
                                        <label for="estado_general">Estado general</label>
                                        <select id="estado_general" class="form-control select2" style="width: 100%;">
                                            <option value="">Todos</option>
                                            <option value="PENDIENTE_CONFIRMACION">Pendiente confirmación</option>
                                            <option value="PENDIENTE_APROBACION">Pendiente aprobación</option>
                                            <option value="PENDIENTE_FIRMA">Pendiente firma final</option>
                                            <option value="COMPLETADO">Completado</option>
                                            <option value="REVISAR_FIRMA">Revisar firma</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group mb-0">
                                        <label class="d-block">&nbsp;</label>
                                        <button type="button" id="btn-consultar" class="btn btn-info btn-block">
                                            <i class="fas fa-search mr-1"></i> Consultar
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Indicadores del periodo completo, independientes de filtros de tabla. -->
                    <div class="row align-items-center mb-2">
                        <div class="col">
                            <h2 class="h6 mb-0">Indicadores del periodo</h2>
                        </div>
                        <div class="col-auto">
                            <small class="text-muted" id="periodo-consultado" aria-live="polite">Sin consultar</small>
                        </div>
                    </div>
                    <div class="row">
                        <?php foreach ($indicadores as $indicador): ?>
                            <div class="col-xl-2 col-md-4 col-6">
                                <div class="small-box bg-<?= $indicador[2] ?>">
                                    <div class="inner">
                                        <h3 id="card-<?= $indicador[0] ?>">—</h3>
                                        <p class="mb-0"><?= $indicador[1] ?></p>
                                    </div>
                                    <div class="icon"><i class="fas fa-<?= $indicador[3] ?>"></i></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Una fila por empleado; ambas firmas y sus fechas independientes. -->
                    <div class="card card-outline card-danger mb-2">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="fas fa-list mr-1"></i> Estado de firmas por empleado
                            </h3>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table id="tabla-control-firmas-general"
                                    class="table table-bordered table-striped table-hover" style="width:100%">
                                    <thead>
                                        <tr>
                                            <th>Empleado</th>
                                            <th>Documento</th>
                                            <th>Origen</th>
                                            <th>Jornadas</th>
                                            <th>Confirmación</th>
                                            <th>Aprobadas</th>
                                            <th>Firma reporte</th>
                                            <th>Fecha confirmación</th>
                                            <th>Fecha firma reporte</th>
                                            <th>Estado general</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <?php require_once '../MainFooter/footer.php'; ?>
    </div>

    <?php require_once '../MainJS/JS.php'; ?>
    <script src="periodo_jornadas.js"></script>
    <script src="control_firmas_general.js"></script>
</body>
</html>
