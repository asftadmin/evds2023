<?php
require_once __DIR__ . '/../../config/conexion.php';

// El acceso por perfil se gestiona mediante el mecanismo existente del proyecto.
if (empty($_SESSION['user_id'])) {
    header('Location: ../../index.php');
    exit;
}
if (empty($_SESSION['planner_gerencia_csrf'])) {
    $_SESSION['planner_gerencia_csrf'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <?php require_once __DIR__ . '/../MainHead/head.php'; ?>
    <link rel="stylesheet" href="../../public/css/dashboard.css">
    <title>Dashboard Gerencial - Cumplimiento Planner</title>
</head>

<body class="hold-transition sidebar-mini layout-fixed">
    <div class="wrapper">
        <?php require_once __DIR__ . '/../MainNav/nav.php'; ?>
        <?php require_once __DIR__ . '/../MainMenu/menu.php'; ?>

        <div class="content-wrapper">
            <section class="content-header pb-1">
                <div class="container-fluid">
                    <div class="row mb-2 align-items-center">
                        <div class="col-sm-8">
                            <h1 class="mb-1">Dashboard de cumplimiento Planner</h1>
                            <p class="text-muted mb-0">Seguimiento mensual de actividades por colaborador</p>
                        </div>
                        <div class="col-sm-4 text-sm-right mt-2 mt-sm-0">
                            <span id="pg_estado" class="badge badge-secondary pg-badge-estado">Sin cargar</span>
                        </div>
                    </div>
                    <input type="hidden" id="pg_csrf"
                        value="<?= htmlspecialchars($_SESSION['planner_gerencia_csrf'], ENT_QUOTES, 'UTF-8') ?>">
                </div>
            </section>

            <section class="content">
                <div class="container-fluid pb-3">
                    <!-- La Gerencia solo selecciona periodo o empleado; no hay controles Graph ni de asociacion. -->
                    <div class="card card-outline card-primary pg-filtros">
                        <div class="card-body pb-2">
                            <div class="row align-items-end">
                                <div class="col-lg-3 col-md-5 form-group">
                                    <label for="pg_periodo">Per&iacute;odo mensual</label>
                                    <select id="pg_periodo" class="form-control" style="width:100%"></select>
                                </div>
                                <div class="col-lg-5 col-md-7 form-group">
                                    <label for="pg_empleado">Colaborador</label>
                                    <select id="pg_empleado" class="form-control" style="width:100%">
                                        <option value="">Todos los colaboradores</option>
                                    </select>
                                </div>
                                <div class="col-lg-4 form-group text-lg-right">
                                    <button type="button" id="pg_recargar" class="btn btn-outline-primary">
                                        <i class="fas fa-sync-alt mr-1" aria-hidden="true"></i> Actualizar
                                        visualizaci&oacute;n
                                    </button>
                                </div>
                            </div>
                            <div class="d-flex flex-wrap justify-content-between align-items-center pg-meta">
                                <span id="pg_plan" class="text-muted">Plan mensual: —</span>
                                <span id="pg_fecha" class="text-muted">&Uacute;ltima captura: —</span>
                            </div>
                        </div>
                    </div>

                    <div id="pg_aviso" class="alert alert-info" role="status" aria-live="polite">
                        Cargando per&iacute;odos disponibles...
                    </div>

                    <!-- Indicadores calculados con el mismo informe guardado por la HU-03. -->
                    <div class="row" id="pg_indicadores" aria-live="polite">
                        <div class="col-xl-3 col-md-6">
                            <div class="info-box pg-kpi pg-kpi-principal shadow-sm">
                                <span class="info-box-icon bg-primary"><i class="fas fa-chart-line"
                                        aria-hidden="true"></i></span>
                                <div class="info-box-content">
                                    <span class="info-box-text">Cumplimiento general</span>
                                    <span id="pg_kpi_cumplimiento" class="info-box-number">—</span>
                                    <small>Seg&uacute;n tareas evaluables</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-xl-3 col-md-6">
                            <div class="info-box pg-kpi shadow-sm">
                                <span class="info-box-icon bg-success"><i class="fas fa-check-circle"
                                        aria-hidden="true"></i></span>
                                <div class="info-box-content">
                                    <span class="info-box-text">Tareas puntuales</span>
                                    <span id="pg_kpi_puntuales" class="info-box-number">—</span>
                                    <small>Calificadas al 100 %</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-xl-3 col-md-6">
                            <div class="info-box pg-kpi shadow-sm">
                                <span class="info-box-icon bg-warning"><i class="fas fa-clock"
                                        aria-hidden="true"></i></span>
                                <div class="info-box-content">
                                    <span class="info-box-text">Tareas tard&iacute;as</span>
                                    <span id="pg_kpi_tardias" class="info-box-number">—</span>
                                    <small>Calificadas al 50 %</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-xl-3 col-md-6">
                            <div class="info-box pg-kpi shadow-sm">
                                <span class="info-box-icon bg-danger"><i class="fas fa-exclamation-circle"
                                        aria-hidden="true"></i></span>
                                <div class="info-box-content">
                                    <span class="info-box-text">Incumplidas</span>
                                    <span id="pg_kpi_incumplidas" class="info-box-number">—</span>
                                    <small>Calificadas al 0 %</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-lg-4 col-md-6">
                            <div class="small-box bg-white pg-mini shadow-sm">
                                <div class="inner">
                                    <h3 id="pg_kpi_evaluables">—</h3>
                                    <p>Tareas evaluables</p>
                                </div>
                                <div class="icon"><i class="fas fa-tasks" aria-hidden="true"></i></div>
                            </div>
                        </div>
                        <div class="col-lg-4 col-md-6">
                            <div class="small-box bg-white pg-mini shadow-sm">
                                <div class="inner">
                                    <h3 id="pg_kpi_excluidas">—</h3>
                                    <p>Por revisar (excluidas)</p>
                                </div>
                                <div class="icon"><i class="fas fa-clipboard-list" aria-hidden="true"></i></div>
                            </div>
                        </div>
                        <div class="col-lg-4 col-md-12">
                            <div class="small-box bg-white pg-mini shadow-sm">
                                <div class="inner">
                                    <h3 id="pg_kpi_pendientes">—</h3>
                                    <p>En proceso (mes abierto)</p>
                                </div>
                                <div class="icon"><i class="fas fa-hourglass-half" aria-hidden="true"></i></div>
                            </div>
                        </div>
                    </div>

                    <!-- Paneles de análisis gerencial -->
                    <div class="row">

                        <!-- Evolución mensual -->
                        <div class="col-12 mb-3">
                            <div class="card pg-panel mb-0">

                                <div class="card-header">
                                    <h3 class="card-title font-weight-bold">
                                        Evolución mensual global
                                    </h3>
                                </div>

                                <div class="card-body">
                                    <p class="text-muted small mb-3">
                                        Cumplimiento global de meses con evidencia disponible.
                                    </p>

                                    <div id="pg_tendencia" class="pg-tendencia"></div>
                                </div>

                            </div>
                        </div>

                        <!-- Ranking de colaboradores -->
                        <div class="col-12 mb-3">
                            <div class="card pg-panel mb-0">

                                <div class="card-header">
                                    <h3 class="card-title font-weight-bold">
                                        Ranking de cumplimiento
                                    </h3>
                                </div>

                                <div class="card-body">
                                    <p class="text-muted small mb-3">
                                        Los cinco colaboradores con mayor porcentaje
                                        de cumplimiento del período seleccionado.
                                    </p>

                                    <div id="pg_riesgos"></div>

                                    <p id="pg_sin_calificacion" class="text-muted small mt-3 mb-0"></p>
                                </div>

                            </div>
                        </div>

                    </div>
                    <div class="card pg-panel mt-3">
                        <div class="card-header d-flex align-items-center">
                            <h2 class="card-title font-weight-bold">Cumplimiento por colaborador</h2>
                            <span class="ml-auto text-muted small">Datos de solo lectura</span>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table id="pg_tabla" class="table table-hover pg-tabla" style="width:100%">
                                    <thead>
                                        <tr>
                                            <th>Colaborador</th>
                                            <th>Asignadas</th>
                                            <th>Evaluables</th>
                                            <th>Puntuales</th>
                                            <th>Tard&iacute;as</th>
                                            <th>Incumplidas</th>
                                            <th>Por revisar</th>
                                            <th>Cumplimiento</th>
                                            <th>Detalle</th>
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
        <?php require_once __DIR__ . '/../MainFooter/footer.php'; ?>
    </div>

    <!-- Detalle de tareas por empleado, exclusivamente informativo. -->
    <div class="modal fade" id="pg_modal" tabindex="-1" role="dialog" aria-labelledby="pg_modal_titulo"
        aria-hidden="true">
        <div class="modal-dialog modal-xl" role="document">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="pg_modal_titulo">Detalle de tareas</h5>
                    <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <p id="pg_modal_subtitulo" class="text-muted"></p>
                    <div class="table-responsive">
                        <table id="pg_detalle" class="table table-hover pg-tabla-detalle" style="width:100%">
                            <thead>
                                <tr>
                                    <th>Tarea</th>
                                    <th>Fecha l&iacute;mite</th>
                                    <th>Finalizaci&oacute;n</th>
                                    <th>Estado</th>
                                    <th>Calificaci&oacute;n</th>
                                    <th>Observaci&oacute;n</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php require_once __DIR__ . '/../MainJS/JS.php'; ?>
    <script src="dashboard.js"></script>
</body>

</html>