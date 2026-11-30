/* Dashboard Gerencial Planner. Todas las operaciones son AJAX de solo lectura. */
$(function () {
    'use strict';

    let informe = null;
    let periodos = [];
    let solicitud = 0;
    const meses = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
        'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
    const escapar = $.fn.dataTable.render.text();
    const opcionesTabla = {
        autoWidth: false,
        pageLength: 5,
        lengthMenu: [[5, 10, 15, 20, 50, 100], [5, 10, 15, 20, 50, 100]],
        language: {
            emptyTable: 'No hay resultados para este periodo',
            search: 'Buscar:', lengthMenu: 'Mostrar _MENU_ registros',
            info: 'Mostrando _START_ a _END_ de _TOTAL_', infoEmpty: 'Sin registros',
            zeroRecords: 'Sin coincidencias',
            paginate: { first: 'Primero', last: 'Ultimo', next: 'Siguiente', previous: 'Anterior' }
        }
    };

    /** Fecha del periodo en la zona de calendario, sin conversion horaria por Date.parse. */
    function nombrePeriodo(periodo) {
        const partes = String(periodo || '').split('-');
        const mes = Number(partes[1]);
        return mes >= 1 && mes <= 12 ? `${meses[mes - 1]} ${partes[0]}` : 'Periodo desconocido';
    }

    /** Formato de capturas en la zona horaria colombiana. */
    function fechaColombia(iso, soloFecha = false) {
        if (!iso) { return '\u2014'; }
        const fecha = new Date(iso);
        if (Number.isNaN(fecha.getTime())) { return '\u2014'; }
        return new Intl.DateTimeFormat('es-CO', {
            timeZone: 'America/Bogota', day: '2-digit', month: '2-digit', year: 'numeric',
            ...(soloFecha ? {} : { hour: '2-digit', minute: '2-digit', hour12: true })
        }).format(fecha);
    }

    function porcentaje(valor) {
        return valor === null || valor === undefined || !Number.isFinite(Number(valor))
            ? 'Sin calificaci\u00f3n'
            : `${Number(valor).toLocaleString('es-CO', { maximumFractionDigits: 2 })} %`;
    }

    /** La puntuacion es numerica; el HTML de la barra no incluye datos externos. */
    function columnaCumplimiento(valor, tipo) {
        const numero = valor === null || valor === undefined ? null : Number(valor);
        if (tipo === 'sort' || tipo === 'type') { return numero === null ? 101 : numero; }
        if (numero === null) { return '<span class="text-muted">Sin calificaci\u00f3n</span>'; }
        const ancho = Math.max(0, Math.min(100, numero));
        const color = numero < 50 ? '#dc3545' : numero < 80 ? '#e0a12f' : '#28a745';
        return `<strong>${porcentaje(numero)}</strong><div class="pg-progreso"><span style="width:${ancho}%;background:${color}"></span></div>`;
    }

    function columnaNota(valor, tipo) {
        if (tipo === 'sort' || tipo === 'type') { return valor === null ? -1 : Number(valor); }
        return escapar.display(valor === null ? 'Excluida' : `${valor} %`);
    }

    const columnas = claves => claves.map(data => ({ data, render: escapar, defaultContent: '\u2014' }));
    const tabla = $('#pg_tabla').DataTable({
        ...opcionesTabla,
        order: [[7, 'asc']],
        columns: [
            { data: 'nomb_empl', render: escapar },
            ...columnas(['asignadas', 'evaluables', 'puntuales', 'tardias', 'incumplidas', 'excluidas']),
            { data: 'cumplimiento', render: columnaCumplimiento },
            {
                data: null, orderable: false, searchable: false, defaultContent:
                    '<button type="button" class="btn btn-outline-primary btn-sm pg-ver-detalle">Ver detalle</button>'
            }
        ]
    });
    const detalle = $('#pg_detalle').DataTable({
        ...opcionesTabla,
        order: [],
        columns: [
            { data: 'nombre', render: escapar },
            { data: 'vencimiento', render: (v, tipo) => tipo === 'sort' || tipo === 'type' ? (v || '') : fechaColombia(v, true) },
            { data: 'finalizacion', render: (v, tipo) => tipo === 'sort' || tipo === 'type' ? (v || '') : fechaColombia(v) },
            { data: 'estado', render: escapar },
            { data: 'nota', render: columnaNota },
            { data: 'motivo', render: escapar }
        ]
    });

    $('#pg_periodo,#pg_empleado').select2({ theme: 'bootstrap4', width: '100%' });

    /** Peticiones POST con sesion activa y CSRF; el acceso por perfil es externo al modulo. */
    async function api(op, parametros = {}) {
        try {
            const respuesta = await $.ajax({
                url: `../../controller/planner_gerencia.php?op=${op}`,
                method: 'POST', dataType: 'json',
                data: { csrf_token: $('#pg_csrf').val(), ...parametros }
            });
            if (respuesta.status !== 'success') {
                throw new Error(respuesta.data?.message || 'No fue posible obtener los datos.');
            }
            return respuesta.data;
        } catch (e) {
            throw new Error(e.responseJSON?.data?.message || e.message || 'Error de conexion.');
        }
    }

    function aviso(mensaje, tipo = 'info') {
        $('#pg_aviso').removeClass('alert-info alert-warning alert-danger alert-success')
            .addClass(`alert-${tipo}`).text(mensaje);
    }

    function limpiar() {
        informe = null;
        tabla.clear().draw();
        $('#pg_indicadores .info-box-number,#pg_kpi_evaluables,#pg_kpi_excluidas,#pg_kpi_pendientes').text('\u2014');
        $('#pg_riesgos').empty();
        $('#pg_sin_calificacion').empty();
        $('#pg_plan').text('Plan mensual: \u2014');
        $('#pg_fecha').text('Ultima captura: \u2014');
        $('#pg_estado').text('Sin datos').attr('class', 'badge badge-secondary pg-badge-estado');
    }

    /** Indicadores siempre sobre los mismos colaboradores que aparecen tras filtrar. */
    function filasVisibles() {
        const id = String($('#pg_empleado').val() || '');
        return (informe?.empleados || []).filter(e => !id || String(e.id_empl) === id);
    }

    function estadisticas(filas) {
        const claves = ['asignadas', 'evaluables', 'puntuales', 'tardias',
            'incumplidas', 'pendientes', 'excluidas'];
        const total = {};
        claves.forEach(c => { total[c] = filas.reduce((a, e) => a + Number(e[c] || 0), 0); });
        total.cumplimiento = total.evaluables
            ? Math.round((total.puntuales + total.tardias * 0.5) / total.evaluables * 10000) / 100
            : null;
        return total;
    }

    function pintarRiesgos(filas) {
        const contenedor = $('#pg_riesgos').empty();
        const evaluados = filas.filter(e => e.cumplimiento !== null && Number(e.evaluables) > 0)
            .sort((a, b) => Number(a.cumplimiento) - Number(b.cumplimiento)).slice(0, 5);
        if (!evaluados.length) {
            contenedor.append($('<div class="pg-sin-datos">').text('Sin colaboradores evaluables en este periodo.'));
        }
        evaluados.forEach(e => {
            const item = $('<div class="pg-riesgo">');
            const fila = $('<div class="d-flex justify-content-between align-items-center">');
            fila.append($('<span class="pg-riesgo-nombre">').text(e.nomb_empl));
            fila.append($('<span class="pg-riesgo-puntos">').text(porcentaje(e.cumplimiento)));
            item.append(fila);
            item.append($('<small>').text(`${e.evaluables} tareas evaluables; ${e.incumplidas} incumplidas; ${e.tardias} tardias`));
            contenedor.append(item);
        });
        const noCalificados = filas.filter(e => e.cumplimiento === null).length;
        $('#pg_sin_calificacion').text(noCalificados
            ? `${noCalificados} colaborador(es) sin tareas evaluables; no se califican con 0 %.` : '');
    }

    /** Mantiene la tabla y los indicadores en el mismo alcance de filtro. */
    function pintar() {
        const filas = filasVisibles();
        tabla.clear().rows.add(filas).draw();
        if (!informe?.tiene_datos) {
            $('#pg_riesgos').empty().append(
                $('<p class="text-muted">').text(
                    'No hay información disponible para el período seleccionado.'
                )
            );
            $('#pg_sin_calificacion').empty();
            return;
        }
        const t = estadisticas(filas);
        $('#pg_kpi_cumplimiento').text(porcentaje(t.cumplimiento));
        ['puntuales', 'tardias', 'incumplidas', 'evaluables', 'excluidas', 'pendientes'].forEach(c => {
            $(`#pg_kpi_${c}`).text(t[c]);
        });
        // Ordenar colaboradores de mayor a menor cumplimiento.
        const prioridades = filas
            .filter(e =>
                e.cumplimiento !== null &&
                e.cumplimiento !== undefined &&
                Number(e.evaluables) > 0
            )
            .slice()
            .sort((a, b) =>
                Number(b.cumplimiento) - Number(a.cumplimiento)
            )
            .slice(0, 5);

        // Contar colaboradores sin calificación.
        const sinEvaluables = filas.filter(
            e => e.cumplimiento === null
        ).length;

        // Mostrar ranking horizontal.
        renderPrioridadSeguimiento(
            prioridades,
            sinEvaluables
                ? `${sinEvaluables} colaborador(es) sin tareas evaluables; no se califican con 0 %.`
                : ''
        );


        // Dibujar las barras horizontales.
        renderPrioridadSeguimiento(
            prioridades,
            sinEvaluables
                ? `${sinEvaluables} colaborador(es) sin tareas evaluables; no se califican con 0 %.`
                : ''
        );
        tabla.columns.adjust();
    }

    /** Dibuja barras mensuales y una meta horizontal fija al 100 %, sin librerías adicionales. */
    function pintarTendencia(puntos) {
        const panel = $('#pg_tendencia').empty();
        // Las capturas ausentes o sin calificación no deben aparecer falsamente como un 0 %.
        const validos = (Array.isArray(puntos) ? puntos : [])
            .filter(p => p && p.tiene_datos && p.cumplimiento !== null &&
                p.cumplimiento !== undefined && Number.isFinite(Number(p.cumplimiento)) &&
                Number(p.cumplimiento) >= 0 && Number(p.cumplimiento) <= 100)
            .sort((a, b) => String(a.periodo).localeCompare(String(b.periodo)));

        if (!validos.length) {
            panel.append($('<div class="pg-sin-datos">').text(
                'No hay capturas o cierres con calificación disponibles para graficar.'));
            return;
        }

        const namespace = 'http://www.w3.org/2000/svg';
        // Obtener el ancho real del contenedor del gráfico.
        const anchoDisponible = Math.floor(
            panel[0].getBoundingClientRect().width
        );

        // Adaptar el gráfico al ancho de la tarjeta.
        const ancho = Math.max(
            460,
            anchoDisponible,
            validos.length * 76 + 85
        );
        const alto = 295;
        const margen = { izq: 48, der: 20, sup: 34, inf: 55 };
        const anchoArea = ancho - margen.izq - margen.der;
        const altoArea = alto - margen.sup - margen.inf;
        const base = margen.sup + altoArea;
        const yPorcentaje = valor => base - altoArea * valor / 100;
        const grafico = document.createElementNS(namespace, 'svg');
        grafico.setAttribute('viewBox', `0 0 ${ancho} ${alto}`);
        grafico.setAttribute('width', String(ancho));
        grafico.setAttribute('height', String(alto));
        grafico.setAttribute('role', 'img');
        grafico.setAttribute('aria-label', 'Evolución mensual de cumplimiento con meta del 100 por ciento');

        // Construye elementos SVG seguros: los datos nunca se interpretan como HTML.
        function elemento(tipo, atributos = {}, texto = null, padre = grafico) {
            const nodo = document.createElementNS(namespace, tipo);
            Object.entries(atributos).forEach(([clave, valor]) => nodo.setAttribute(clave, String(valor)));
            if (texto !== null) { nodo.textContent = String(texto); }
            padre.appendChild(nodo);
            return nodo;
        }

        [0, 25, 50, 75].forEach(valor => {
            const y = yPorcentaje(valor);
            elemento('line', {
                x1: margen.izq, y1: y, x2: ancho - margen.der, y2: y,
                stroke: '#e5e9ef', 'stroke-width': 1
            });
            elemento('text', {
                x: margen.izq - 9, y: y + 4, 'text-anchor': 'end',
                fill: '#6c757d', 'font-size': 11
            }, `${valor} %`);
        });

        // Meta gerencial como línea horizontal roja sólida al 100 %.
        const yMeta = yPorcentaje(100) + 1;
        elemento('line', {
            x1: margen.izq, y1: yMeta, x2: ancho - margen.der,
            y2: yMeta, stroke: '#dc3545', 'stroke-width': 3
        });
        elemento('text', {
            x: margen.izq - 9, y: yMeta + 4, 'text-anchor': 'end',
            fill: '#dc3545', 'font-size': 11, 'font-weight': 700
        }, '100 %');
        elemento('text', {
            x: ancho - margen.der, y: yMeta - 10, 'text-anchor': 'end',
            fill: '#dc3545', 'font-size': 12, 'font-weight': 700
        }, 'Meta 100 %');

        const espacio = anchoArea / validos.length;
        const anchoBarra = Math.min(48, espacio * 0.58);
        validos.forEach((p, indice) => {
            const valor = Number(p.cumplimiento);
            const x = margen.izq + espacio * (indice + 0.5);
            const y = yPorcentaje(valor);
            const altura = Math.max(2, base - y);
            const barra = elemento('rect', {
                x: x - anchoBarra / 2, y: base - altura, width: anchoBarra, height: altura,
                rx: 3, fill: valor === 100 ? '#28a745' : '#007bff'
            });
            elemento('title', {}, `${nombrePeriodo(p.periodo)}: ${porcentaje(valor)}. Meta: 100 %.`, barra);
            const dentro = y < margen.sup + 23;
            elemento('text', {
                x, y: dentro ? y + 17 : y - 8, 'text-anchor': 'middle',
                'font-size': 12, 'font-weight': 700, fill: dentro ? '#ffffff' : '#344054'
            },
                porcentaje(valor));
            const partes = String(p.periodo).split('-');
            const mes = Number(partes[1]);
            const mesCorto = mes >= 1 && mes <= 12 ? meses[mes - 1].slice(0, 3) : 'Mes';
            elemento('text', {
                x, y: base + 20, 'text-anchor': 'middle',
                fill: '#495057', 'font-size': 12
            }, mesCorto);
            elemento('text', {
                x, y: base + 36, 'text-anchor': 'middle',
                fill: '#6c757d', 'font-size': 11
            }, partes[0]);
        });

        // El desplazamiento horizontal evita comprimir doce meses en una tarjeta estrecha.
        const desplazamiento = $('<div>').css({ overflowX: 'auto', width: '100%' });
        desplazamiento.append(grafico);
        panel.append(desplazamiento);
        panel.append($('<p class="text-muted small mb-0 text-center">').text(
            'Meta mensual: 100 %. Se muestran únicamente períodos con evidencia y calificación.'));
        panel.append($('<div class="sr-only">').text(validos.map(p =>
            `${nombrePeriodo(p.periodo)}: ${porcentaje(p.cumplimiento)}`).join('; ')));
    }

    function escaparHtml(texto) {
        return String(texto || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function claseBarraCumplimiento(valor) {
        const porcentaje = parseFloat(valor) || 0;

        if (porcentaje < 50) {
            return 'bg-danger';
        }

        if (porcentaje < 80) {
            return 'bg-warning';
        }

        return 'bg-success';
    }

    /**
 * Muestra el ranking de cumplimiento con barras horizontales.
 * Recibe los colaboradores previamente ordenados.
 */
    function renderPrioridadSeguimiento(prioridades, sinEvaluablesTexto = '') {

        const contenedor = $('#pg_riesgos').empty();
        const nota = $('#pg_sin_calificacion');

        if (!contenedor.length) {
            console.error('No existe el contenedor #pg_riesgos');
            return;
        }

        if (!Array.isArray(prioridades) || !prioridades.length) {
            contenedor.append(
                $('<p class="text-muted">').text(
                    'No existen colaboradores con tareas evaluables para este período.'
                )
            );
        } else {

            prioridades.forEach(function (e) {

                const valor = Math.max(
                    0,
                    Math.min(100, Number(e.cumplimiento) || 0)
                );

                const clase = valor < 50
                    ? 'bg-danger'
                    : valor < 80
                        ? 'bg-warning'
                        : 'bg-success';

                const item = $('<div class="mb-3 p-3 border rounded">');

                const encabezado = $(
                    '<div class="d-flex justify-content-between align-items-center mb-2">'
                );

                encabezado.append(
                    $('<strong class="mr-2">').text(e.nomb_empl)
                );

                encabezado.append(
                    $('<strong>').text(porcentaje(valor))
                );

                // Barra horizontal.
                const barra = $('<div class="progress">')
                    .css({
                        height: '14px',
                        borderRadius: '8px'
                    });

                const avance = $('<div class="progress-bar">')
                    .addClass(clase)
                    .css('width', valor + '%')
                    .attr({
                        role: 'progressbar',
                        'aria-valuenow': valor,
                        'aria-valuemin': 0,
                        'aria-valuemax': 100
                    });

                barra.append(avance);

                // Detalle de actividades.
                const detalle = $('<small class="d-block text-muted mt-2">')
                    .text(
                        `${e.evaluables} evaluables · ` +
                        `${e.puntuales} puntuales · ` +
                        `${e.tardias} tardías · ` +
                        `${e.incumplidas} incumplidas`
                    );

                item.append(encabezado, barra, detalle);

                if (valor === 0) {
                    item.append(
                        $('<small class="text-danger font-weight-bold">')
                            .text('Sin avance')
                    );
                }

                contenedor.append(item);
            });
        }

        nota.text(sinEvaluablesTexto);
    }

    async function consultarPeriodo() {
        const periodo = $('#pg_periodo').val();
        if (!periodo) { limpiar(); aviso('No existen periodos asociados. El administrador debe configurar el plan mensual.', 'warning'); return; }
        const actual = ++solicitud;
        $('#pg_periodo,#pg_recargar').prop('disabled', true);
        limpiar();
        aviso('Cargando la ultima evidencia guardada...');
        try {
            const resultado = await api('consultar', { periodo });
            if (actual !== solicitud) { return; }
            informe = resultado;
            $('#pg_plan').text(`Plan mensual: ${resultado.plan_nombre}`);
            $('#pg_fecha').text(`Ultima captura: ${fechaColombia(resultado.actualizado_en)}`);
            let clase = 'badge-info';
            if (resultado.estado !== 'Abierto') { clase = resultado.estado === 'Cerrado con observaciones' ? 'badge-warning' : 'badge-success'; }
            $('#pg_estado').text(resultado.estado).attr('class', `badge ${clase} pg-badge-estado`);
            if (!resultado.tiene_datos) {
                aviso(`El periodo ${nombrePeriodo(periodo)} esta asociado, pero aun no tiene una captura o cierre disponible. No se presentaran cifras inventadas.`, 'warning');
                return;
            }
            if (resultado.estado === 'Abierto') {
                aviso('Informacion provisional de la ultima captura. Las tareas pueden haber cambiado desde entonces.', 'info');
            } else if (resultado.origen === 'Historico reconstruido' || resultado.origen === 'Hist\u00f3rico reconstruido') {
                aviso('Historico reconstruido: el estado observado puede diferir del que existia en la fecha de corte.', 'warning');
            } else if (resultado.observacion) {
                aviso(resultado.observacion, 'warning');
            } else {
                aviso('Resultados consolidados conservados en PostgreSQL. Consulta de solo lectura.', 'success');
            }
            pintar();
        } catch (e) {
            if (actual !== solicitud) { return; }
            limpiar();
            aviso('No se pudo cargar el informe. ' + e.message, 'danger');
            Swal.fire({ icon: 'error', title: 'Dashboard Planner', text: e.message });
        } finally {
            if (actual === solicitud) { $('#pg_periodo,#pg_recargar').prop('disabled', false); }
        }
    }

    $('#pg_periodo').on('change', consultarPeriodo);
    $('#pg_empleado').on('change', pintar);
    $('#pg_recargar').on('click', consultarPeriodo);
    $('#pg_tabla').on('click', '.pg-ver-detalle', function () {
        let filaTr = $(this).closest('tr');
        if (filaTr.hasClass('child')) { filaTr = filaTr.prev(); }
        const empleado = tabla.row(filaTr).data();
        if (!empleado) { return; }
        $('#pg_modal_titulo').text(`Tareas: ${empleado.nomb_empl}`);
        $('#pg_modal_subtitulo').text(`Periodo: ${nombrePeriodo(informe.periodo)}. Plan: ${informe.plan_nombre}. Fechas de Colombia.`);
        detalle.clear().rows.add(empleado.tareas || []).draw();
        $('#pg_modal').modal('show');
    });
    $('#pg_modal').on('shown.bs.modal', () => detalle.columns.adjust());

    /** Al ingresar, Gerencia ve el periodo mas reciente con datos sin validar asociaciones. */
    async function iniciar() {
        try {
            const r = await api('inicial');
            periodos = r.periodos || [];
            const selector = $('#pg_periodo').empty();
            periodos.forEach(p => selector.append(new Option(
                `${nombrePeriodo(p.periodo)}${p.tiene_datos ? '' : ' (sin captura)'}`,
                p.periodo
            )));
            const empleados = $('#pg_empleado');
            (r.empleados || []).forEach(e => empleados.append(new Option(e.nomb_empl, e.id_empl)));
            empleados.val('').trigger('change.select2');
            pintarTendencia(r.tendencia || []);
            const elegido = periodos.find(p => p.tiene_datos) || periodos[0];
            if (elegido) { selector.val(elegido.periodo).trigger('change.select2'); await consultarPeriodo(); }
            else { limpiar(); aviso('No hay planes mensuales asociados. Solicite al administrador registrar un periodo.', 'warning'); }
        } catch (e) {
            limpiar();
            aviso(e.message, 'danger');
            Swal.fire({ icon: 'error', title: 'Dashboard Planner', text: e.message });
        }
    }
    iniciar();
});
