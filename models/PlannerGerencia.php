<?php

/** Lecturas del dashboard gerencial; toda consulta SQL permanece en el modelo. */
class PlannerGerencia extends Conectar
{
    private ?PDO $conexionGerencia = null;

    private function db(): PDO
    {
        if ($this->conexionGerencia === null) {
            $this->conexionGerencia = parent::Conexion();
            $this->conexionGerencia->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        }
        return $this->conexionGerencia;
    }

    /** Registros locales con dominio corporativo exacto; incluye aun sin Object ID. */
    public function empleadosCorporativos(): array
    {
        $sql = "SELECT e.id_empl, e.nomb_empl
                FROM public.empleados e
                INNER JOIN public.usuarios u ON u.user_id = e.user_empl
                WHERE LOWER(BTRIM(e.email_empl)) ~ '^[^@[:space:]]+@asfaltart[.]com$'
                ORDER BY e.nomb_empl, e.id_empl";
        return $this->db()->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Lista solo los periodos asociados por Administracion; nunca crea asociaciones. */
    public function periodos(): array
    {
        $sql = "SELECT p.periodo::text AS periodo, p.plan_nombre, p.estado,
                    CASE WHEN p.estado <> 'Abierto'
                         THEN p.informe IS NOT NULL
                         ELSE c.evidencia IS NOT NULL END AS tiene_datos,
                    CASE WHEN p.estado <> 'Abierto' THEN p.consolidado_en
                         ELSE c.fin END AS actualizado_en
                FROM public.planner_periodos p
                LEFT JOIN LATERAL (
                    SELECT evidencia, fin
                    FROM public.planner_capturas
                    WHERE periodo = p.periodo
                    ORDER BY fin DESC, captura_id DESC LIMIT 1
                ) c ON TRUE
                ORDER BY p.periodo DESC LIMIT 60";
        $datos = $this->db()->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        foreach ($datos as &$p) {
            $p['tiene_datos'] = in_array($p['tiene_datos'], [true, 't', '1', 1], true);
        }
        unset($p);
        return $datos;
    }

    /** Recupera el cierre inmutable o la ultima captura del mes abierto: NUNCA consulta Graph. */
    public function informeGuardado(string $periodo): ?array
    {
        $sql = "SELECT p.periodo::text AS periodo, p.plan_nombre, p.estado,
                    CASE WHEN p.estado <> 'Abierto' THEN p.informe ELSE c.evidencia END AS evidencia,
                    CASE WHEN p.estado <> 'Abierto' THEN p.consolidado_en ELSE c.fin END AS actualizado_en
                FROM public.planner_periodos p
                LEFT JOIN LATERAL (
                    SELECT evidencia, fin FROM public.planner_capturas
                    WHERE periodo = p.periodo
                    ORDER BY fin DESC, captura_id DESC LIMIT 1
                ) c ON TRUE
                WHERE p.periodo = CAST(:periodo AS date)";
        $consulta = $this->db()->prepare($sql);
        $consulta->execute(['periodo' => $periodo]);
        $fila = $consulta->fetch(PDO::FETCH_ASSOC);
        if (!$fila) {
            return null;
        }
        $texto = $fila['evidencia'];
        unset($fila['evidencia']);
        $fila['informe'] = $texto === null ? null : json_decode($texto, true, 512, JSON_THROW_ON_ERROR);
        return $fila;
    }

    /** Calcula el resumen sin cambiar notas ni tareas ya evaluadas por el servicio Planner. */
    public function resumen(string $periodo, array $corporativos): ?array
    {
        $guardado = $this->informeGuardado($periodo);
        if ($guardado === null) {
            return null;
        }
        $permitidos = [];
        foreach ($corporativos as $e) {
            $permitidos[(string)$e['id_empl']] = $e['nomb_empl'];
        }
        $reporte = $guardado['informe'];
        $filas = [];
        $totales = [
            'colaboradores' => 0, 'sin_calificacion' => 0, 'asignadas' => 0,
            'evaluables' => 0, 'puntuales' => 0, 'tardias' => 0,
            'incumplidas' => 0, 'pendientes' => 0, 'excluidas' => 0,
            'cumplimiento' => null,
        ];

        if (is_array($reporte) && is_array($reporte['empleados'] ?? null)) {
            foreach ($reporte['empleados'] as $e) {
                $id = (string)($e['id_empl'] ?? '');
                if (!array_key_exists($id, $permitidos)) {
                    continue;
                }
                $fila = ['id_empl' => $id, 'nomb_empl' => $permitidos[$id]];
                foreach (['asignadas','evaluables','puntuales','tardias','incumplidas','pendientes','excluidas'] as $clave) {
                    $fila[$clave] = max(0, (int)($e[$clave] ?? 0));
                    $totales[$clave] += $fila[$clave];
                }
                $fila['cumplimiento'] = $fila['evaluables'] > 0
                    ? round(($fila['puntuales'] + $fila['tardias'] * 0.5) / $fila['evaluables'] * 100, 2)
                    : null;
                $fila['tareas'] = [];
                foreach (is_array($e['tareas'] ?? null) ? $e['tareas'] : [] as $t) {
                    $fila['tareas'][] = [
                        'nombre' => (string)($t['nombre'] ?? '(Sin titulo)'),
                        'vencimiento' => $t['vencimiento'] ?? null,
                        'finalizacion' => $t['finalizacion'] ?? null,
                        'estado' => (string)($t['estado'] ?? ''),
                        'nota' => $t['nota'] ?? null,
                        'motivo' => (string)($t['motivo'] ?? ''),
                    ];
                }
                $filas[] = $fila;
                $totales['colaboradores']++;
                if ($fila['cumplimiento'] === null) {
                    $totales['sin_calificacion']++;
                }
            }
        }
        if ($totales['evaluables'] > 0) {
            $totales['cumplimiento'] = round(
                ($totales['puntuales'] + $totales['tardias'] * 0.5) / $totales['evaluables'] * 100,
                2
            );
        }

        // Nunca revelar a Gerencia el informe Graph crudo, Object IDs ni otros empleados.
        return [
            'periodo' => $guardado['periodo'],
            'plan_nombre' => $guardado['plan_nombre'],
            'estado' => $guardado['estado'],
            'actualizado_en' => $guardado['actualizado_en'],
            'origen' => is_array($reporte) ? ($reporte['origen'] ?? null) : null,
            'observacion' => is_array($reporte) ? ($reporte['observacion_temporal'] ?? null) : null,
            'tiene_datos' => is_array($reporte),
            'totales' => $totales,
            'empleados' => $filas,
        ];
    }

    /** Tendencia mensual calculada solo de evidencia ya conservada y empleados corporativos. */
    public function tendencia(array $corporativos): array
    {
        $lista = array_slice($this->periodos(), 0, 12);
        $puntos = [];
        foreach (array_reverse($lista) as $p) {
            $resultado = $p['tiene_datos'] ? $this->resumen($p['periodo'], $corporativos) : null;
            $puntos[] = [
                'periodo' => $p['periodo'],
                'estado' => $p['estado'],
                'cumplimiento' => $resultado['totales']['cumplimiento'] ?? null,
                'tiene_datos' => $p['tiene_datos'],
            ];
        }
        return $puntos;
    }
}
