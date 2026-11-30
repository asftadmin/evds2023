<?php
/** PostgreSQL aislado; no carga la conexión operativa. Requiere JORNADAS_TEST_DSN. */
if (!getenv('JORNADAS_TEST_DSN')) {
    fwrite(STDERR, "Defina JORNADAS_TEST_DSN hacia una base de pruebas.\n");
    exit(1);
}
class Conectar {
    protected function Conexion() { return $GLOBALS['dbNoLiquidada']; }
}
require_once __DIR__ . '/../models/JornadaContable.php';
require_once __DIR__ . '/../models/JornadaReporteContable.php';
function verificarNoLiquidada($condicion, $mensaje) {
    if (!$condicion) throw new RuntimeException($mensaje);
    echo "OK: $mensaje\n";
}
function rechazarNoLiquidada($accion, $mensaje) {
    try { $accion(); } catch (RuntimeException | InvalidArgumentException | PDOException $e) {
        verificarNoLiquidada(true, $mensaje);
        return;
    }
    throw new RuntimeException('No se rechazó: ' . $mensaje);
}
$dbNoLiquidada = new PDO(getenv('JORNADAS_TEST_DSN'), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$schema = 'test_no_liquidada_' . bin2hex(random_bytes(6));
$dbNoLiquidada->exec('CREATE SCHEMA ' . $schema);
$dbNoLiquidada->exec('SET search_path TO ' . $schema);
try {
    $dbNoLiquidada->exec(<<<'SQL'
CREATE TABLE empleados (id_empl integer PRIMARY KEY, esta_empl integer DEFAULT 1,
 nomb_empl text DEFAULT 'Empleado prueba', cedu_empl text DEFAULT '123', carg_empl integer,
 gene_empl integer, fecha_naci_empl date);
CREATE TABLE cargo (codi_carg integer, nomb_carg text);
CREATE TABLE genero (id_gene integer, desc_gene text);
CREATE TABLE firma_usuario (user_id integer, firma_base64 text);
CREATE TABLE jornada_estados (je_id serial PRIMARY KEY, je_codigo varchar(40) UNIQUE,
 je_nombre text, je_estado integer DEFAULT 1);
ALTER SEQUENCE jornada_estados_je_id_seq RESTART WITH 101;
INSERT INTO jornada_estados (je_codigo, je_nombre) VALUES
 ('PENDIENTE_LIQUIDACION', 'Pendiente de liquidación'), ('LIQUIDADO', 'Liquidada'),
 ('APROBADO', 'Aprobado'), ('BORRADOR', 'Borrador'), ('ANULADO', 'Anulado'), ('RECHAZADO', 'Rechazado');
CREATE TABLE jornadas_trabajo (jornada_id bigserial PRIMARY KEY, empleado_id integer,
 jornada_estado_id integer REFERENCES jornada_estados, jornada_inicio timestamp, jornada_fin timestamp,
 jornada_minutos_ordinarios integer DEFAULT 480, jornada_ubicacion text DEFAULT 'Oficina',
 jornada_actividad text DEFAULT 'Trabajo', jornada_observaciones text DEFAULT '',
 jornada_origen text DEFAULT 'EMPLEADO', jornada_inconsistente integer DEFAULT 0,
 jornada_inconsistencia_detalle text, jornada_fecha_actualizacion timestamp DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE jornada_auditoria (jaud_id bigserial PRIMARY KEY, jornada_id bigint,
 jaud_accion text, jaud_estado_anterior text, jaud_estado_nuevo text, jaud_motivo text,
 jaud_usuario_id integer, CHECK (jaud_motivo <> 'FALLO_PRUEBA'));
CREATE TABLE jornada_conceptos (jcon_id integer PRIMARY KEY, jcon_codigo text, jcon_nombre text, jcon_codigo_contable text);
CREATE TABLE jornada_clasificaciones (jcla_id bigserial PRIMARY KEY, jornada_id bigint,
 jcon_id integer, jcla_inicio timestamp, jcla_fin timestamp, jcla_minutos integer);
CREATE TABLE jornada_lotes_reporte (jlot_id bigserial PRIMARY KEY, jlot_nombre text,
 jlot_fecha_corte date, jlot_estado text DEFAULT 'BORRADOR', jlot_tipo text DEFAULT 'NORMAL',
 jlot_lote_origen_id bigint, jlot_version integer DEFAULT 1, jlot_version_formato text,
 jlot_creado_por integer, jlot_fecha_creacion timestamp DEFAULT CURRENT_TIMESTAMP,
 jlot_cerrado_por integer, jlot_fecha_cierre timestamp);
CREATE TABLE jornada_lote_empleados (jle_id bigserial PRIMARY KEY, jlot_id bigint, empleado_id integer,
 jle_desde date, jle_hasta date, jle_origen_periodo text DEFAULT 'SUGERIDO', jle_motivo_ajuste text,
 jle_estado text, jle_cantidad_jornadas integer, jle_cantidad_pendientes integer,
 jle_minutos_reportables integer, jle_diagnostico text, jle_snapshot jsonb,
 jle_actualizado_por integer, jle_fecha_actualizacion timestamp DEFAULT CURRENT_TIMESTAMP,
 UNIQUE (jlot_id, empleado_id));
CREATE TABLE jornada_lote_auditoria (jlot_id bigint, jle_id bigint, jla_accion text,
 jla_datos_anteriores jsonb, jla_datos_nuevos jsonb, jla_motivo text, jla_usuario_id integer);
CREATE TABLE jornada_aprobaciones (jap_id bigint, jornada_id bigint, jap_empleado_id integer, jap_decision text, jap_fecha timestamp);
CREATE TABLE jornada_reportes_firma (jrf_id bigint, empleado_id integer, jrf_estado text, jrf_firma_base64 text, jrf_fecha_firma timestamp);
CREATE TABLE jornada_reporte_detalle (jrf_id bigint, jornada_id bigint, jrd_snapshot jsonb);
CREATE TABLE jornada_confirmaciones_obra (jco_id bigint, empleado_id integer, jco_estado text, jco_firma_base64 text, jco_fecha_confirmacion timestamp);
CREATE TABLE jornada_confirmacion_obra_detalle (jco_id bigint, jornada_id bigint, jcod_estado text, jcod_snapshot jsonb);
INSERT INTO empleados (id_empl) VALUES (1), (2), (3);
UPDATE empleados SET esta_empl = 0 WHERE id_empl = 3;
INSERT INTO jornada_conceptos VALUES (1, 'ORD', 'Ordinarias', '100');
SQL
    );
    $insertar = $dbNoLiquidada->prepare("INSERT INTO jornadas_trabajo
        (empleado_id, jornada_inicio, jornada_fin, jornada_estado_id)
        SELECT ?, ?::timestamp, ?::timestamp, je_id FROM jornada_estados WHERE je_codigo = ?
        RETURNING jornada_id");
    $nueva = function ($empleado, $dia, $estado) use ($insertar) {
        $insertar->execute([$empleado, "$dia 08:00:00", "$dia 16:00:00", $estado]);
        return (int)$insertar->fetchColumn();
    };
    $pendiente = $nueva(1, '2026-11-01', 'PENDIENTE_LIQUIDACION');
    $liquidada = $nueva(1, '2026-11-05', 'LIQUIDADO');
    $soloExcluida = $nueva(2, '2026-11-02', 'PENDIENTE_LIQUIDACION');
    $dbNoLiquidada->exec("INSERT INTO jornada_clasificaciones (jornada_id, jcon_id, jcla_inicio, jcla_fin, jcla_minutos)
        SELECT jornada_id, 1, jornada_inicio, jornada_fin, 480 FROM jornadas_trabajo");
    $dbNoLiquidada->exec("UPDATE jornadas_trabajo SET jornada_inconsistente = 1 WHERE jornada_id = $pendiente");
    $contable = new JornadaContable();
    $reporte = new JornadaReporteContable();
    $previo = $reporte->crear_lote('Antes de excluir', '2026-11-15', 9);
    $leer = $dbNoLiquidada->prepare('SELECT * FROM jornada_lote_empleados WHERE jlot_id = ? ORDER BY empleado_id');
    $leer->execute([$previo]);
    $filasPrevias = $leer->fetchAll(PDO::FETCH_ASSOC);
    verificarNoLiquidada(count($filasPrevias) === 2 && $filasPrevias[0]['jle_estado'] === 'BLOQUEADO',
        'El lote inicial detecta la jornada inconsistente');
    $antes = $dbNoLiquidada->query("SELECT * FROM jornadas_trabajo WHERE jornada_id=$pendiente")->fetch(PDO::FETCH_ASSOC);
    foreach (['', '  ', str_repeat('á', 1001)] as $motivo) {
        rechazarNoLiquidada(fn() => $contable->marcar_no_liquidada($pendiente, $motivo, 9), 'Rechaza motivo vacío o demasiado largo');
    }
    $contable->marcar_no_liquidada($pendiente, 'No corresponde liquidar esta jornada', 9);
    $contable->marcar_no_liquidada($soloExcluida, 'No corresponde al pago', 9);
    $despues = $dbNoLiquidada->query("SELECT * FROM jornadas_trabajo WHERE jornada_id=$pendiente")->fetch(PDO::FETCH_ASSOC);
    unset($antes['jornada_estado_id'], $antes['jornada_fecha_actualizacion'], $despues['jornada_estado_id'], $despues['jornada_fecha_actualizacion']);
    verificarNoLiquidada($antes === $despues, 'Conserva horarios, actividad y evidencia de la jornada');
    verificarNoLiquidada((int)$dbNoLiquidada->query('SELECT COUNT(*) FROM jornada_clasificaciones')->fetchColumn() === 3,
        'Conserva los segmentos anteriores sin incorporarlos al reporte');
    $audit = $dbNoLiquidada->query('SELECT * FROM jornada_auditoria ORDER BY jaud_id')->fetchAll(PDO::FETCH_ASSOC);
    verificarNoLiquidada(count($audit) === 2 && $audit[0]['jaud_estado_anterior'] === 'PENDIENTE_LIQUIDACION'
        && $audit[0]['jaud_estado_nuevo'] === 'NO_LIQUIDADA' && (int)$audit[0]['jaud_usuario_id'] === 9,
        'Registra transición, motivo y usuario en auditoría');
    rechazarNoLiquidada(fn() => $contable->marcar_no_liquidada($pendiente, 'Reintento', 9), 'No repite la transición ni duplica auditoría');
    rechazarNoLiquidada(fn() => $contable->clasificar_jornada($pendiente, 9), 'No permite liquidar una jornada excluida');
    foreach (['BORRADOR', 'APROBADO', 'LIQUIDADO', 'ANULADO', 'RECHAZADO'] as $estado) {
        $id = $nueva(3, '2026-11-03', $estado);
        rechazarNoLiquidada(fn() => $contable->marcar_no_liquidada($id, 'Motivo', 9), 'Rechaza transición desde ' . $estado);
    }
    rechazarNoLiquidada(fn() => $contable->marcar_no_liquidada(999999, 'Motivo', 9), 'Rechaza jornada inexistente');
    $rollback = $nueva(3, '2026-11-04', 'PENDIENTE_LIQUIDACION');
    rechazarNoLiquidada(fn() => $contable->marcar_no_liquidada($rollback, 'FALLO_PRUEBA', 9), 'Revierte la transición si falla la auditoría');
    $estadoActual = $dbNoLiquidada->query("SELECT e.je_codigo FROM jornadas_trabajo j JOIN jornada_estados e ON e.je_id=j.jornada_estado_id WHERE jornada_id=$rollback")->fetchColumn();
    verificarNoLiquidada($estadoActual === 'PENDIENTE_LIQUIDACION', 'Rollback conserva el estado anterior');
    $reporte->refrescar_lote($previo, 9);
    $leer->execute([$previo]);
    $filas = $leer->fetchAll(PDO::FETCH_ASSOC);
    verificarNoLiquidada($filas[0]['jle_estado'] === 'LISTO' && (int)$filas[0]['jle_cantidad_pendientes'] === 0
        && (int)$filas[0]['jle_minutos_reportables'] === 480 && $filas[0]['jle_desde'] === $filasPrevias[0]['jle_desde'],
        'Revalidar elimina el bloqueo y excluye horas sin alterar el período existente');
    verificarNoLiquidada($filas[1]['jle_estado'] === 'SIN_NOVEDAD' && (int)$filas[1]['jle_cantidad_jornadas'] === 0,
        'Un empleado con solo excluidas deja de bloquear el lote existente');
    $nuevo = $reporte->crear_lote('Después de excluir', '2026-11-15', 9);
    $leer->execute([$nuevo]);
    $filas = $leer->fetchAll(PDO::FETCH_ASSOC);
    verificarNoLiquidada(count($filas) === 1 && $filas[0]['jle_desde'] === '2026-11-05',
        'Un lote nuevo omite empleados con solo excluidas y sugiere la primera jornada elegible');
    verificarNoLiquidada(count($contable->listar_inconsistencias('2026-11-01', '2026-11-15', 1)) === 0,
        'Una jornada excluida no permanece en inconsistencias contables');
    $reporte->cerrar_lote($nuevo, 9);
    $leer->execute([$nuevo]);
    $cerrada = $leer->fetch(PDO::FETCH_ASSOC);
    $snapshot = json_decode($cerrada['jle_snapshot'], true);
    verificarNoLiquidada(array_column($snapshot['jornadas'], 'jornada_id') == [$liquidada]
        && $snapshot['totales'] === ['ORD' => 480], 'El cierre real congela solo la jornada liquidable y sus totales');
    $tardia = $nueva(1, '2026-11-09', 'PENDIENTE_LIQUIDACION');
    rechazarNoLiquidada(fn() => $contable->marcar_no_liquidada($tardia, 'Motivo', 9), 'Protege el período de un lote cerrado');
    $leer->execute([$nuevo]);
    verificarNoLiquidada($leer->fetch(PDO::FETCH_ASSOC)['jle_snapshot'] === $cerrada['jle_snapshot'], 'Conserva intacto el snapshot cerrado');
    $segunda = new PDO(getenv('JORNADAS_TEST_DSN'), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $segunda->exec('SET search_path TO ' . $schema);
    $segunda->beginTransaction();
    $segunda->query("SELECT * FROM jornada_lotes_reporte WHERE jlot_id=$previo FOR UPDATE");
    $dbNoLiquidada->exec("SET lock_timeout = '200ms'");
    rechazarNoLiquidada(fn() => $contable->marcar_no_liquidada($rollback, 'Motivo', 9), 'Serializa exclusión y cierre concurrentes');
    $segunda->rollBack();
    $dbNoLiquidada->exec('SET lock_timeout = 0');
    $migracion = str_replace('public.', $schema . '.', file_get_contents(__DIR__ . '/../database/migrations/20261130_estado_no_liquidada_jornadas.sql'));
    $dbNoLiquidada->exec($migracion);
    $dbNoLiquidada->exec($migracion);
    verificarNoLiquidada((int)$dbNoLiquidada->query("SELECT COUNT(*) FROM jornada_estados WHERE je_codigo='NO_LIQUIDADA'")->fetchColumn() === 1,
        'La migración y el alta desde la acción son compatibles e idempotentes');
} finally {
    if (isset($segunda) && $segunda->inTransaction()) $segunda->rollBack();
    if ($dbNoLiquidada->inTransaction()) $dbNoLiquidada->rollBack();
    $dbNoLiquidada->exec('DROP SCHEMA ' . $schema . ' CASCADE');
}
