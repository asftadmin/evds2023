<?php

/**
 * Consulta administrativa de firmas de jornadas.
 * No modifica jornadas, confirmaciones, reportes ni el control por jefe.
 */
class JornadaControlFirmas extends Conectar
{
    // Autoriza exclusivamente por el rol real del usuario y el menú específico.
    // No hereda permisos de Jefe Inmediato ni exige pertenecer a un equipo.
    public function tiene_acceso($user_id)
    {
        $db = parent::Conexion();
        parent::set_names();

        $sql = "SELECT CASE WHEN EXISTS (
                    SELECT 1
                    FROM public.usuarios u
                    INNER JOIN public.rol r ON r.rol_id = u.user_rol
                    INNER JOIN public.permisos p ON p.perm_rol = r.rol_id
                    INNER JOIN public.menu m ON m.menu_id = p.perm_menu
                    WHERE u.user_id = :user_id
                      AND r.rol_esta = 1
                      AND p.perm_esta = 1
                      AND p.perm_usua = 'Si'
                      AND m.menu_esta = 1
                      AND m.menu_ruta = '../MntJornadas/'
                      AND m.menu_ident = 'control_firmas_general'
                ) THEN 1 ELSE 0 END";

        $stmt = $db->prepare($sql);
        $stmt->bindValue(':user_id', (int) $user_id, PDO::PARAM_INT);
        $stmt->execute();

        return (int) $stmt->fetchColumn() === 1;
    }

    // Devuelve una sola fila por empleado con jornadas dentro del periodo.
    // La fecha del periodo corresponde a la jornada, no a la fecha de firma.
    public function listar_control_firmas($fecha_desde, $fecha_hasta)
    {
        $db = parent::Conexion();
        parent::set_names();

        $sql = "
            WITH base AS (
                SELECT
                    j.jornada_id, j.empleado_id, j.jornada_origen, e.je_codigo
                FROM public.jornadas_trabajo j
                INNER JOIN public.jornada_estados e
                    ON e.je_id = j.jornada_estado_id
                WHERE j.jornada_inicio::date BETWEEN
                    CAST(:fecha_desde AS date) AND CAST(:fecha_hasta AS date)
                  AND e.je_codigo NOT IN ('ANULADO', 'RECHAZADO')
            ),

            -- Confirma únicamente las jornadas cargadas por el jefe.
            confirmaciones AS (
                SELECT
                    d.jornada_id,
                    MAX(c.jco_fecha_confirmacion) AS fecha_confirmacion
                FROM public.jornada_confirmacion_obra_detalle d
                INNER JOIN public.jornada_confirmaciones_obra c
                    ON c.jco_id = d.jco_id
                INNER JOIN base b
                    ON b.jornada_id = d.jornada_id
                   AND b.empleado_id = c.empleado_id
                WHERE c.jco_estado = 'VIGENTE'
                  AND d.jcod_estado = 'VIGENTE'
                  AND b.jornada_origen = 'REGISTRO_JEFE'
                  AND TRIM(COALESCE(c.jco_firma_base64, '')) <> ''
                GROUP BY d.jornada_id
            ),

            -- La firma del reporte consolidado aplica a ambos orígenes.
            firmas_reporte AS (
                SELECT
                    d.jornada_id,
                    MAX(r.jrf_fecha_firma) AS fecha_firma
                FROM public.jornada_reporte_detalle d
                INNER JOIN public.jornada_reportes_firma r
                    ON r.jrf_id = d.jrf_id
                INNER JOIN base b
                    ON b.jornada_id = d.jornada_id
                   AND b.empleado_id = r.empleado_id
                WHERE r.jrf_estado = 'FIRMADO'
                  AND TRIM(COALESCE(r.jrf_firma_base64, '')) <> ''
                GROUP BY d.jornada_id
            ),

            -- Agrupa las evidencias por empleado sin duplicar jornadas.
            resumen AS (
                SELECT
                    emp.id_empl AS empleado_id,
                    emp.cedu_empl AS documento,
                    emp.nomb_empl AS empleado,
                    COUNT(*) AS total_jornadas,

                    COUNT(*) FILTER (
                        WHERE b.jornada_origen = 'REGISTRO_JEFE'
                    ) AS jornadas_registro_jefe,

                    COUNT(*) FILTER (
                        WHERE b.jornada_origen = 'AUTOREGISTRO'
                    ) AS jornadas_registro_propio,

                    COUNT(*) FILTER (
                        WHERE c.jornada_id IS NOT NULL
                    ) AS jornadas_confirmadas,

                    COUNT(*) FILTER (
                        WHERE b.jornada_origen = 'REGISTRO_JEFE'
                          AND c.jornada_id IS NULL
                    ) AS pendientes_confirmacion,

                    COUNT(*) FILTER (
                        WHERE b.je_codigo IN ('APROBADO', 'PENDIENTE_LIQUIDACION', 'LIQUIDADO')
                    ) AS jornadas_aprobadas,

                    COUNT(*) FILTER (
                        WHERE b.je_codigo NOT IN ('APROBADO', 'PENDIENTE_LIQUIDACION', 'LIQUIDADO')
                    ) AS pendientes_aprobacion,

                    COUNT(*) FILTER (
                        WHERE f.jornada_id IS NOT NULL
                    ) AS jornadas_firmadas_reporte,

                    COUNT(*) FILTER (
                        WHERE f.jornada_id IS NULL
                    ) AS pendientes_firma_reporte,

                    COUNT(*) FILTER (
                        WHERE b.je_codigo = 'APROBADO' AND f.jornada_id IS NULL
                    ) AS aprobadas_sin_firma,

                    COUNT(*) FILTER (
                        WHERE b.je_codigo IN ('PENDIENTE_LIQUIDACION', 'LIQUIDADO')
                          AND f.jornada_id IS NULL
                    ) AS jornadas_sin_evidencia_firma,

                    MAX(c.fecha_confirmacion) AS fecha_ultima_confirmacion,
                    MAX(f.fecha_firma) AS fecha_ultima_firma_reporte

                FROM base b
                INNER JOIN public.empleados emp ON emp.id_empl = b.empleado_id
                LEFT JOIN confirmaciones c ON c.jornada_id = b.jornada_id
                LEFT JOIN firmas_reporte f ON f.jornada_id = b.jornada_id
                GROUP BY emp.id_empl, emp.cedu_empl, emp.nomb_empl
            ),

            control AS (
                SELECT *,
                    CASE
                        WHEN jornadas_registro_jefe > 0 AND jornadas_registro_propio > 0
                            THEN 'MIXTO'
                        WHEN jornadas_registro_jefe > 0 THEN 'REGISTRO_JEFE'
                        WHEN jornadas_registro_propio > 0 THEN 'AUTOREGISTRO'
                        ELSE 'OTRO'
                    END AS origen,

                    CASE
                        WHEN jornadas_registro_jefe = 0 THEN 'NO_APLICA'
                        WHEN jornadas_confirmadas = jornadas_registro_jefe THEN 'FIRMADO'
                        WHEN jornadas_confirmadas = 0 THEN 'SIN_FIRMAR'
                        ELSE 'FIRMA_PARCIAL'
                    END AS estado_confirmacion,

                    CASE
                        WHEN jornadas_firmadas_reporte = total_jornadas THEN 'FIRMADO'
                        WHEN jornadas_sin_evidencia_firma > 0 THEN 'REVISAR_FIRMA'
                        WHEN jornadas_firmadas_reporte > 0 THEN 'FIRMA_PARCIAL'
                        WHEN aprobadas_sin_firma > 0 THEN 'PENDIENTE_FIRMA'
                        ELSE 'NO_DISPONIBLE'
                    END AS estado_firma_reporte,

                    -- Prioriza la primera etapa pendiente del empleado.
                    CASE
                        WHEN jornadas_firmadas_reporte = total_jornadas THEN 'COMPLETADO'
                        WHEN jornadas_sin_evidencia_firma > 0 THEN 'REVISAR_FIRMA'
                        WHEN pendientes_confirmacion > 0 THEN 'PENDIENTE_CONFIRMACION'
                        WHEN pendientes_aprobacion > 0 THEN 'PENDIENTE_APROBACION'
                        ELSE 'PENDIENTE_FIRMA'
                    END AS estado_general

                FROM resumen
            )

            SELECT *
            FROM control
            ORDER BY
                CASE estado_general
                    WHEN 'REVISAR_FIRMA' THEN 1
                    WHEN 'PENDIENTE_CONFIRMACION' THEN 2
                    WHEN 'PENDIENTE_APROBACION' THEN 3
                    WHEN 'PENDIENTE_FIRMA' THEN 4
                    WHEN 'COMPLETADO' THEN 5
                    ELSE 6
                END, empleado";

        $stmt = $db->prepare($sql);
        $stmt->bindValue(':fecha_desde', $fecha_desde, PDO::PARAM_STR);
        $stmt->bindValue(':fecha_hasta', $fecha_hasta, PDO::PARAM_STR);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
