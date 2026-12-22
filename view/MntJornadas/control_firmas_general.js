(function () {
    'use strict';

    let tabla = null;
    let datos = [];
    let consultando = false;

    // Los códigos proceden de la consulta SQL; los textos y colores son de presentación.
    const estados = {
        FIRMADO: ['Firmado', 'success', 5],
        FIRMA_PARCIAL: ['Firma parcial', 'warning', 3],
        SIN_FIRMAR: ['Sin firmar', 'danger', 2],
        NO_APLICA: ['No aplica', 'secondary', 6],
        NO_DISPONIBLE: ['No disponible', 'secondary', 6],
        PENDIENTE_CONFIRMACION: ['Pendiente confirmación', 'warning', 2],
        PENDIENTE_APROBACION: ['Pendiente aprobación', 'warning', 3],
        PENDIENTE_FIRMA: ['Pendiente firma final', 'danger', 4],
        COMPLETADO: ['Completado', 'success', 5],
        REVISAR_FIRMA: ['Revisar firma', 'danger', 1]
    };

    const origenes = {
        REGISTRO_JEFE: 'Registro jefe',
        AUTOREGISTRO: 'Registro propio',
        MIXTO: 'Mixto',
        OTRO: 'Otro'
    };

    const cards = {
        PENDIENTE_CONFIRMACION: '#card-pendiente-confirmacion',
        PENDIENTE_APROBACION: '#card-pendiente-aprobacion',
        PENDIENTE_FIRMA: '#card-pendiente-firma',
        COMPLETADO: '#card-completados',
        REVISAR_FIRMA: '#card-revisar'
    };

    // Convierte los contadores PostgreSQL, que PDO puede retornar como texto.
    function numero(valor) {
        const n = Number(valor);
        return Number.isFinite(n) ? n : 0;
    }

    function renderEstado(codigo, tipo) {
        const estado = estados[codigo] || ['Desconocido', 'secondary', 99];

        if (tipo === 'sort' || tipo === 'type') return estado[2];
        if (tipo !== 'display') return estado[0];

        return '<span class="badge badge-' + estado[1] + '">' + estado[0] + '</span>';
    }

    // Mantiene el orden cronológico real y muestra fechas en formato local.
    function renderFecha(valor, tipo) {
        if (tipo === 'sort' || tipo === 'type') return valor || '';
        if (!valor) return '—';

        const fecha = moment(valor, 'YYYY-MM-DD HH:mm:ss');
        if (!fecha.isValid()) return '—';
        return fecha.format('DD/MM/YYYY HH:mm');
    }

    function renderConfirmacion(fila, tipo) {
        const estado = fila.estado_confirmacion;
        if (tipo !== 'display') return renderEstado(estado, tipo);

        if (estado === 'NO_APLICA') return renderEstado(estado, tipo);
        return renderEstado(estado, tipo) +
            '<div class="small text-muted text-nowrap">' +
            numero(fila.jornadas_confirmadas) + ' / ' +
            numero(fila.jornadas_registro_jefe) + '</div>';
    }

    function renderFirmaReporte(fila, tipo) {
        const estado = fila.estado_firma_reporte;
        if (tipo !== 'display') return renderEstado(estado, tipo);

        return renderEstado(estado, tipo) +
            '<div class="small text-muted text-nowrap">' +
            numero(fila.jornadas_firmadas_reporte) + ' / ' +
            numero(fila.total_jornadas) + '</div>';
    }

    // Reutiliza el cálculo de ciclos vigente en la aplicación.
    // No llama a inicializar() del helper porque su callback normaliza rangos
    // personalizados a ciclos completos; aquí se conserva el rango elegido.
    function inicializarFiltros() {
        const actual = JornadasPeriodo.obtener();
        const anterior = JornadasPeriodo.predeterminado();

        $('#empleado_id, #estado_general').select2({
            theme: 'bootstrap4',
            width: '100%'
        });

        $('#filtro_fechas').daterangepicker({
            startDate: anterior.inicio.clone(),
            endDate: anterior.fin.clone(),
            alwaysShowCalendars: true,
            showDropdowns: true,
            ranges: {
                'Periodo actual': [actual.inicio.clone(), actual.fin.clone()],
                'Periodo anterior': [anterior.inicio.clone(), anterior.fin.clone()]
            },
            locale: {
                format: 'YYYY-MM-DD',
                separator: ' - ',
                applyLabel: 'Aplicar',
                cancelLabel: 'Cancelar',
                fromLabel: 'Desde',
                toLabel: 'Hasta',
                customRangeLabel: 'Rango personalizado',
                daysOfWeek: ['Do', 'Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sa'],
                monthNames: [
                    'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
                    'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'
                ],
                firstDay: 1
            }
        });

        // La consulta se ejecuta con el botón; los otros filtros son locales.
        $('#btn-consultar').on('click', consultar);
        $('#empleado_id, #estado_general').on('change', aplicarFiltros);
    }

    // Inicializa DataTables una sola vez. Todas las etiquetas variables se escapan.
    function inicializarTabla() {
        const texto = $.fn.dataTable.render.text();

        tabla = $('#tabla-control-firmas-general').DataTable({
            data: [],
            autoWidth: false,
            responsive: true,
            pageLength: 25,
            order: [[9, 'asc'], [0, 'asc']],
            language: {
                processing: 'Procesando...',
                search: 'Buscar:',
                lengthMenu: 'Mostrar _MENU_ registros',
                info: 'Mostrando _START_ a _END_ de _TOTAL_ empleados',
                infoEmpty: 'Mostrando 0 a 0 de 0 empleados',
                infoFiltered: '(filtrado de _MAX_ empleados)',
                loadingRecords: 'Cargando...',
                zeroRecords: 'No se encontraron empleados',
                emptyTable: 'No hay empleados para mostrar',
                paginate: {
                    first: 'Primero', previous: 'Anterior',
                    next: 'Siguiente', last: 'Último'
                },
                aria: {
                    sortAscending: ': ordenar ascendente',
                    sortDescending: ': ordenar descendente'
                }
            },
            columns: [
                { data: 'empleado', defaultContent: '', render: texto },
                { data: 'documento', defaultContent: '', render: texto },
                {
                    data: 'origen',
                    render: function (valor) { return origenes[valor] || 'Otro'; }
                },
                {
                    data: 'total_jornadas', className: 'text-center',
                    render: numero
                },
                {
                    data: null, className: 'text-center',
                    render: function (data, tipo, fila) {
                        return renderConfirmacion(fila, tipo);
                    }
                },
                {
                    data: 'jornadas_aprobadas', className: 'text-center',
                    render: function (valor, tipo, fila) {
                        if (tipo !== 'display') return numero(valor);
                        return numero(valor) + ' / ' + numero(fila.total_jornadas);
                    }
                },
                {
                    data: null, className: 'text-center',
                    render: function (data, tipo, fila) {
                        return renderFirmaReporte(fila, tipo);
                    }
                },
                { data: 'fecha_ultima_confirmacion', render: renderFecha, defaultContent: '—' },
                { data: 'fecha_ultima_firma_reporte', render: renderFecha, defaultContent: '—' },
                { data: 'estado_general', className: 'text-center', render: renderEstado }
            ]
        });
    }

    // Cada empleado tiene un único estado general, por lo que las tarjetas suman el total.
    function actualizarCards(valido) {
        $('#card-total').text(valido ? datos.length : '—');
        Object.keys(cards).forEach(function (codigo) {
            const cantidad = datos.filter(function (fila) {
                return fila.estado_general === codigo;
            }).length;
            $(cards[codigo]).text(valido ? cantidad : '—');
        });
    }

    // El selector contiene todos los empleados del periodo, sin depender del filtro de estado.
    function actualizarEmpleados() {
        const selector = $('#empleado_id');
        const previo = selector.val();
        const ordenados = datos.slice().sort(function (a, b) {
            return String(a.empleado || '').localeCompare(String(b.empleado || ''), 'es');
        });

        selector.empty().append(new Option('Todos los empleados', ''));
        ordenados.forEach(function (fila) {
            const nombre = String(fila.empleado || '');
            const documento = fila.documento ? ' — ' + fila.documento : '';
            selector.append(new Option(nombre + documento, String(fila.empleado_id)));
        });

        const existe = datos.some(function (fila) {
            return String(fila.empleado_id) === previo;
        });
        selector.val(existe ? previo : '').trigger('change.select2');
    }

    // Filtra el conjunto ya consultado; no altera los indicadores generales del periodo.
    function aplicarFiltros() {
        if (!tabla) return;
        const empleado = $('#empleado_id').val();
        const estado = $('#estado_general').val();

        const filas = datos.filter(function (fila) {
            return (!empleado || String(fila.empleado_id) === empleado) &&
                (!estado || fila.estado_general === estado);
        });

        tabla.clear().rows.add(filas).draw();
    }

    // Consulta de solo lectura con el rango exacto seleccionado por el usuario.
    function consultar() {
        if (consultando) return;

        const picker = $('#filtro_fechas').data('daterangepicker');
        if (!picker || picker.startDate.isAfter(picker.endDate, 'day')) {
            Swal.fire({ icon: 'warning', title: 'Periodo inválido', text: 'Seleccione un rango válido.' });
            return;
        }
        const desde = picker.startDate.format('YYYY-MM-DD');
        const hasta = picker.endDate.format('YYYY-MM-DD');
        consultando = true;

        $('#btn-consultar').prop('disabled', true)
            .html('<i class="fas fa-spinner fa-spin mr-1"></i> Consultando...');
        $('#periodo-consultado').text('Consultando...');

        // Limpia el resultado previo para no mostrar información de otro periodo si falla.
        datos = [];
        actualizarCards(false);
        aplicarFiltros();

        $.ajax({
            url: '../../controller/jornada_control_firmas.php?op=listar',
            type: 'GET',
            dataType: 'json',
            cache: false,
            data: { fecha_desde: desde, fecha_hasta: hasta }
        }).done(function (respuesta) {
            if (!respuesta || respuesta.success !== true || !Array.isArray(respuesta.data)) {
                actualizarEmpleados();
                $('#periodo-consultado').text('Consulta no disponible');
                Swal.fire({
                    icon: 'error', title: 'Error de consulta',
                    text: respuesta && respuesta.message ? respuesta.message : 'Respuesta no válida.'
                });
                return;
            }

            datos = respuesta.data;
            actualizarCards(true);
            actualizarEmpleados();
            aplicarFiltros();
            $('#periodo-consultado').text(
                moment(respuesta.fecha_desde, 'YYYY-MM-DD').format('DD/MM/YYYY') +
                ' - ' + moment(respuesta.fecha_hasta, 'YYYY-MM-DD').format('DD/MM/YYYY')
            );
        }).fail(function (xhr) {
            actualizarEmpleados();
            $('#periodo-consultado').text('Consulta no disponible');
            const mensaje = xhr.responseJSON && xhr.responseJSON.message
                ? xhr.responseJSON.message : 'No fue posible consultar el control general de firmas.';
            Swal.fire({ icon: 'error', title: 'Error de consulta', text: mensaje });
        }).always(function () {
            consultando = false;
            $('#btn-consultar').prop('disabled', false)
                .html('<i class="fas fa-search mr-1"></i> Consultar');
        });
    }

    // Carga la vista con el último periodo cerrado.
    $(document).ready(function () {
        inicializarFiltros();
        inicializarTabla();
        consultar();
    });
}());
