# Plan de actualización de EVDS 2023

Actualizado: 2026-11-30 (America/Bogota).

## Alcance de esta revisión

Estado obtenido del código local, las dependencias, el historial Git y los cambios sin versionar. La revisión documental inicial no acredita el estado operativo de PostgreSQL, Microsoft Graph, Apache ni el Programador de tareas. Las pruebas históricas conservan su fecha original. La implementación posterior de No liquidada y sus pruebas aisladas se detallan a continuación.

Último commit observado: `3f8fc6b`, del 2026-11-24, externalización de credenciales SMTP y FTP. Los registros anteriores de este documento se conservan después del plan vigente como evidencia histórica. Si difieren sobre disponibilidad o despliegue, se requiere comprobar el entorno antes de darlos por resueltos.

## Estado funcional actual

| Área | Código disponible | Seguimiento |
| --- | --- | --- |
| Personal y permisos | Empleados, cargos, grupos, usuarios, roles, menús, permisos, bandejas y consulta mensual gerencial. | Validar los flujos afectados al desplegar cambios. |
| Evaluación de desempeño | Evaluaciones, consultas por período y reporte individual TCPDF. | Mantener pendiente la generación con datos reales indicada en el historial. |
| Jornadas | Registro propio y de equipo, aprobaciones, confirmaciones, firmas, liquidación, lotes, PDF/Excel y cruce BioTime. | Completar correcciones de Gestión Humana y resolución persistente de inconsistencias. |
| Control de firmas | Vista de seguimiento, consulta por jefe/equipo, confirmación del empleado y descarga individual PDF. | Validar con sesión real los ajustes incorporados hasta el 24 de noviembre. |
| BioTime | Dashboard, balance contra permisos, marcaciones personales y PDF institucional. | Validación integral del cruce y ajustes con el servicio real. |
| Soporte Nómina | Carga XLSX, tarifas, borradores y contabilización. | Validación visual con Excel real; liquidación y vistas gerenciales pendientes según el alcance histórico. |
| Tickets de Sistemas | Creación y consulta con soportes mediante la API de preoperacional. | Comprobar despliegue coordinado, token e integración real de los soportes. |
| Microsoft 365 | Transporte Graph y vinculación de usuarios corporativos. | Revisar vinculaciones y duplicados con administración. |
| Planner administrativo | Consulta mensual, asociación de planes, puntuación y persistencia/cierre por CLI. | Verificar despliegue y programación; el estado operativo no se consultó en esta revisión. |
| Planner gerencial | Nuevo dashboard local que consulta capturas y cierres guardados. | Archivos sin versionar; pendiente validación funcional, acceso por perfil e incorporación al despliegue. |

## Cambios recientes identificados

### Liquidación: excluir jornadas como No liquidada (2026-11-30)

Estado: implementado y validado con PostgreSQL aislado y Chrome/API simulada; sin modificaciones de jornadas ni lotes operativos durante el desarrollo.

- En Liquidación, una fila con estado de jornada PENDIENTE_LIQUIDACION ofrece Acciones → Marcar como no liquidada. Solicita confirmación y motivo de hasta 1000 caracteres; conserva la jornada y sus segmentos anteriores como evidencia. No incluye reversión ni cambio masivo de estado.
- El endpoint marcarNoLiquidada de controller/jornada_contable.php exige Contabilidad, permiso de menú liquidacion, POST, sesión y CSRF. El modelo valida nuevamente el estado bajo bloqueo y registra usuario de sesión, motivo y transición en jornada_auditoria.
- NO_LIQUIDADA queda fuera de candidatos y fecha inicial sugerida de nuevos lotes, pendientes, inconsistencias y totales contables. No puede clasificarse ni generar segmentos nuevos. Los snapshots ya usan una lista de estados elegibles que la excluye; los segmentos anteriores no entran al reporte.
- Un lote existente en borrador se actualiza mediante Validar de nuevo; mantiene fechas y ajustes previos del empleado. Si solo quedan jornadas excluidas, pasa a SIN_NOVEDAD. Los nuevos lotes omiten empleados cuya única actividad elegible haya sido excluida.
- La operación se serializa con los cierres mediante un bloqueo transaccional breve de jornada_lotes_reporte. Se rechaza el cambio cuando la fecha de la jornada pertenece al período del empleado en un lote CERRADO; sus snapshots permanecen intactos.
- Se añaden los filtros de jornada No liquidada y clasificación No aplica. Las filas excluidas no participan en selección/liquidación masiva. Se corrigió el clic de las casillas para que Responsive no restablezca su valor antes del evento de selección.
- database/migrations/20261130_estado_no_liquidada_jornadas.sql registra el estado de forma idempotente. La primera acción válida también lo registra dentro de su transacción, siguiendo el mecanismo existente de LIQUIDADO; abrir o consultar la pantalla no crea estados.
- Validación: tests/jornadas_no_liquidada.php (26 comprobaciones: transición, auditoría, rollback, estados rechazados, lotes anteriores/nuevos, cierre real, snapshot y concurrencia), tests/jornadas_no_liquidada_http.php (11 escenarios de despacho y acceso) y tests/jornadas_no_liquidada_vista.cjs (Chrome, escritorio/móvil, confirmación, errores, POST/CSRF, filtros y selección). Regresión tests/jornadas_reporte_inicio.php satisfactoria; sintaxis PHP/JavaScript correcta.

### Liquidación: selector de períodos correspondientes (2026-11-30)

- Liquidación carga `periodo_jornadas.js` y utiliza ciclos completos del día 16 al 15, con período anterior inicial y accesos a período actual, anterior y hace dos períodos. Otro período se normaliza al ciclo de su fecha inicial.
- Restablecer vuelve al ciclo anterior. Se recuperan únicamente rangos guardados que correspondan a ciclos completos; los rangos libres anteriores se descartan conservando trabajador y estados. El input es de solo lectura para seleccionar desde el calendario y el ciclo actual no se recorta a la fecha de hoy.
- Validado con `tests/jornadas_periodos.cjs`, sintaxis PHP/JavaScript y Chrome con API simulada: inicio, selección de ciclo actual completo, parámetros de consulta, restablecimiento y recuperación de filtros válidos/inválidos. Regresión de la acción No liquidada satisfactoria.

### Mis jornadas: período del reporte para firma (2026-11-30)

- `inicializarRangoReporteFirma()` utiliza `JornadasPeriodo.inicializar()` para el input `reporte_fechas`: ciclo 16–15, período anterior inicial, opciones actual/anteriores y normalización de otro período. Se retira el límite de hoy para conservar completo el ciclo actual y el input queda de solo lectura.
- Validado con sintaxis PHP/JavaScript, pruebas de cortes y Chrome/API simulada: período inicial, actual completo, parámetros de consulta y limpieza del reporte/firma disponible al cambiar de ciclo. Regresión del PDF desde Historial satisfactoria.

### Jornadas y control de firmas (20 al 24 de noviembre)

- Se incorporó `view/MntJornadas/control_firmas.php` con su JavaScript y la operación `listarControlFirmas` en `controller/jornada.php`; `Jornada::listar_control_firmas()` concentra la consulta del equipo del jefe.
- La vista distingue confirmación del empleado y firma del reporte, permite filtros y ofrece PDF individual mediante `controller/jornada_exportar.php?tipo=pdf_borrador_equipo`.
- `view/MntJornadas/periodo_jornadas.js` centraliza ciclos del día 16 al 15 y selecciona inicialmente el período anterior. Existe la prueba `tests/jornadas_periodos.cjs`.
- El historial Git registra correcciones de carga de inconsistencias, identificación del empleado en equipo individual y consulta/presentación de confirmaciones y firmas. No se repitieron pruebas funcionales en esta revisión.

### Configuración SMTP y FTP (24 de noviembre)

- `config/MailHelper.php` obtiene la configuración de correo desde `MAIL_HOST`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_PORT` y `MAIL_FROM_NAME`.
- Los adjuntos FTP utilizan `FTP_HOST`, `FTP_USERNAME` y `FTP_PASSWORD`.
- Verificar que esas variables estén disponibles en el proceso PHP/Apache del entorno de destino. Esta actualización no comprueba envíos ni descargas FTP.

### Planner: cambios locales presentes al 30 de noviembre

- `models/Planner.php` restringe la consulta de empleados al correo con dominio exacto `asfaltart.com`, normalizado sin espacios externos y sin distinguir mayúsculas. Incluye usuarios sin Object ID para señalar vinculaciones pendientes.
- `view/MntMicrosoft365/cumplimiento.js` aplica el conjunto de empleados corporativos a las filas e indicadores. El detalle inicia con cinco tareas y permite tamaños 5, 10, 15, 20, 50 y 100; `public/css/planner.css` añade su presentación.
- `view/MntPlannerGerencia/dashboard.php` y `dashboard.js`, `controller/planner_gerencia.php`, `models/PlannerGerencia.php` y `public/css/dashboard.css` forman el dashboard nuevo, actualmente sin versionar.
- El dashboard gerencial lee únicamente PostgreSQL: última captura del mes abierto o informe consolidado de un período cerrado. Lista hasta 60 períodos asociados y construye una tendencia con los 12 más recientes. Ofrece filtros, tarjetas, ranking, seguimiento y detalle de tareas; los períodos sin evidencia no reciben cifras calculadas.
- El cumplimiento agregado se pondera por tareas evaluables: `(puntuales + 0.5 * tardías) / evaluables * 100`. Sin evaluables se presenta sin calificación. La consulta no modifica las notas ni las evidencias guardadas.
- El endpoint gerencial exige sesión, POST y CSRF. El código delega el acceso por perfil al mecanismo externo del sistema y no contiene una comprobación explícita del permiso gerencial; debe verificarse antes de habilitarlo.
- También hay cambios locales en `config/conexion.php`, `config/config.js` y presentación de `view/MntPermisosp/permiso.php`. Se documenta su existencia sin copiar valores de conexión ni sobrescribir esos archivos.

## Trabajo pendiente priorizado

1. **Validar y completar la entrega local de Planner.** Revisar el acceso gerencial por perfil, su entrada en el menú y las regresiones del filtro corporativo; probar meses abiertos, cerrados y sin evidencia, tareas excluidas y empleados sin vinculación. Versionar el conjunto completo después de validarlo.
2. **Comprobar la operación de Planner.** Inspeccionar tablas, asociaciones y cierres existentes antes de aplicar cambios. El historial del 17 de noviembre contiene una asociación noviembre/octubre incompatible y registros distintos sobre la disponibilidad de tablas; su estado actual no fue consultado. Verificar el Programador de tareas, su entorno Graph/PHP y el primer cierre real. Usar los procedimientos CLI existentes según el estado comprobado.
3. **Validar jornadas con datos reales.** Revisar control de firmas, confirmaciones, PDF individual, ciclos 16–15 y cruce BioTime. Completar el flujo de correcciones de Gestión Humana y la resolución persistente de inconsistencias.
4. **Cerrar validaciones funcionales pendientes.** Reporte de desempeño con datos, carga/contabilización de nómina y soportes de tickets con el proyecto preoperacional desplegado.
5. **Alinear instalación y documentación.** El `composer.lock` actual exige PHP 8.2 de 64 bits por PhpSpreadsheet/ZipStream, frente a PHP 7.4 todavía indicado en README. Verificar extensiones y variables de entorno descritas en `STRUCTURE.md`, y actualizar README en una entrega posterior.

## Validación de esta actualización documental

- Se revisaron rutas, dependencias, módulos nuevos y diferencias locales de Git.
- La revisión inicial actualizó solo `PLAN.md` y `STRUCTURE.md`. La implementación posterior de No liquidada modifica únicamente el flujo contable descrito arriba y conserva los cambios funcionales preexistentes de otros módulos.
- No se ejecutan migraciones, cierres, tareas programadas ni pruebas que escriban en servicios o bases operativas. La comprobación de esta entrega se limita al contenido, referencias locales y formato de los documentos.

## Registro histórico de implementaciones

Las secciones siguientes conservan los reportes anteriores. Sus afirmaciones de pruebas, consultas y despliegue corresponden a la fecha y al entorno de cada entrega; no constituyen una verificación operativa al 2026-11-30.

## Consulta gerencial permisos por mes

Estado: implementado.

- Crear vista `view/MntInboxT/consulta_permisos_mes.php`.
- Crear JS `view/MntInboxT/consulta_permisos_mes.js`.
- Crear `controller/informes.php` para endpoints JSON limpios.
- Extender `models/Informes.php` con el SQL de colaboradores y permisos mensuales.
- Consultar BioTime unicamente mediante `controller/curl.php`.
- Agregar acceso en `view/MntInboxT/carpetas.php`.
- Mostrar resumen por cards y detalle en DataTable ordenado por fecha descendente.

## Reporte individual de evaluacion de desempeno

Estado: implementado, pendiente de validacion funcional con datos reales.

- Crear la vista `view/MntRpteDesempeno/reporte_desempeno.php` y su logica AJAX en `reporte_desempeno.js`.
- Consultar periodos desde `evaluacion_desempeno.evde_anio` y empleados activos desde `empleados.esta_empl = 1`.
- Extender `controller/evaluacion.php` con tres respuestas JSON limpias para periodos, empleados y validacion del reporte.
- Extender `models/Evaluacion.php` con consultas estrictas por empleado y periodo sobre el nuevo modulo.
- Crear `view/PDF/evaluacion_desempeno_pdf.php` con TCPDF, encabezado y pie institucionales, detalle por bloques, consolidado 5/5/90, interpretacion, cierre y firmas fisicas.
- Pruebas realizadas: lint PHP, validacion de endpoints JSON, busqueda de empleados activos, validacion de parametros y rechazo de PDF sin evaluaciones.
- Pendiente conocido: la tabla `evaluacion_desempeno` esta vacia en el ambiente consultado; faltan pruebas de generacion con tres tipos, sin coevaluacion y textos largos.
- Pendiente conocido: no se encontro el PDF visual indicado en los adjuntos, por lo que se conservaron los metadatos y estilo institucional del reporte anterior del proyecto.

## Registro, aprobacion y liquidacion de jornadas

Estado: registro, aprobacion de jefe, liquidacion, reportes contables y cruce informativo BioTime con ajustes auditados implementados; flujo de correcciones de Gestion Humana pendiente.

- Crear migracion versionada con tablas de jornadas, horarios, reglas, festivos, estados, auditoria, correcciones y clasificacion.
- Mantener el esquema existente de permisos por rol y menu, sin permisos por accion.
- Conservar el rol principal del usuario y heredar menus del rol Jefe Inmediato cuando exista una relacion activa en `empleado_jefe`.
- Implementar el modelo y controlador base con JSON limpio, validacion de sesion, permiso de menu, CSRF, propiedad y superposiciones.
- Implementar `Mis Jornadas` con borradores, historial, edicion y envio a aprobacion, sin mostrar conceptos contables.
- Calcular las horas ordinarias exclusivamente en el servidor como la diferencia entre entrada y salida, sin topes diarios y sin permitir su edicion manual.
- Descontar una hora de almuerzo cuando la fecha inicial sea de lunes a viernes; sabados y domingos conservan la duracion completa.
- Permitir indicar expresamente que la salida corresponde al dia siguiente para soportar intervalos superiores a 24 horas, como sabado 15:00 a domingo 16:00.
- Implementar la bandeja `Aprobaciones de Jornadas` para jefes activos, con consulta exclusiva de sus empleados relacionados.
- Aprobar o rechazar mediante transacciones, motivo obligatorio para rechazo, historial en `jornada_aprobaciones` y auditoria; la primera decision cierra la jornada cuando existen varios jefes.
- Permitir que el jefe registre jornadas para subordinados activos desde `Jornadas de mi Equipo`; estos registros quedan aprobados automaticamente con origen, aprobacion y auditoria diferenciados.
- Publicar para el rol Contabilidad las vistas de liquidacion, inconsistencias y reporte contable, con validacion de rol y menu repetida en el servidor.
- Consultar jornadas aprobadas, avance de clasificacion, segmentos contables, inconsistencias y consolidados sin exponer estos conceptos en endpoints de empleados o jefes.
- Clasificar o recalcular individualmente una jornada aprobada desde Contabilidad, cubriendo cada minuto con un unico concepto, reemplazando atomica y auditablemente el calculo anterior.
- Bloquear la liquidacion de jornadas inconsistentes o superpuestas y enviarlas a la bandeja de inconsistencias.
- En dias habiles, cuando una jornada inicia antes de las 06:00, asignar sus primeras ocho horas como tiempo ordinario: RN durante la franja nocturna y ORD durante la franja diurna; clasificar como extra el tiempo posterior.
- Permitir que Contabilidad administre fechas especiales mediante altas, edicion, activacion e inactivacion auditadas; invalidar clasificaciones que atraviesen una fecha modificada.
- Mantener opcional la descripcion de las fechas especiales; la fecha y el estado activo determinan su aplicacion.
- Parametrizar la jornada diurna habil de 06:00 a 15:00; representar el descuento abstracto de almuerzo con NO_LIQ al final del tramo ordinario y comenzar HED desde las 15:00.
- Reestructurar el reporte contable mediante lotes documentales con una fecha de corte comun y periodos sugeridos individualmente por empleado.
- Tomar como inicio del primer reporte la primera jornada válida hasta el corte. Después de un cierre, buscar la primera jornada válida desde el día siguiente al último jle_hasta cerrado; ese día es un límite de búsqueda, no el inicio obligatorio.
- Mostrar por empleado los estados Listo, Sin novedad, Pendiente, Bloqueado o Sin base; impedir el cierre mientras existan pendientes o inconsistencias.
- Permitir ajustes manuales del periodo solo en borrador, con motivo obligatorio, auditoria y validacion contra periodos cerrados superpuestos.
- Congelar al cerrar el lote un snapshot JSON de empleado, jornadas, aprobadores, segmentos y totales para reproducibilidad documental.
- Exportar el formato GH-F-19 v3 como PDF individual por empleado y como PDF multipagina por lote, aplicando la franja nocturna vigente 19:00-06:00.
- Exportar un Excel consolidado compatible con hojas Control, Detalle, Totales y Novedades, sin requerir dependencias adicionales.
- Permitir corregir un lote cerrado mediante una nueva version completa en borrador; admitir la superposicion exclusivamente contra el lote origen.
- Mantener vigente el lote original mientras se prepara la correccion y marcarlo como Reemplazado solamente cuando la nueva version se cierre correctamente.
- Conservar la exportacion de lotes reemplazados para auditoria e identificar tipo, version y lote origen en PDF y Excel.
- Ajustar el PDF GH-F-19 al encabezado institucional con logo, titulo, version 3, fecha documental, codigo, tipo de documento y paginacion por empleado.
- Presentar en el encabezado PDF Nombre, Cedula, Cargo, Periodo, Edad y Sexo; excluir del documento visible el nombre/version del lote y la franja nocturna.
- Mantener deshabilitados los menus de fases posteriores hasta que existan sus vistas y endpoints, evitando enlaces con error 404.
- Pruebas realizadas en fase 1: lint PHP de archivos afectados, `node --check` del JavaScript y revision de whitespace del diff.
- La fase de jefes incluye registro delegado, consulta historica del equipo y bandeja de decisiones.
- Pendiente fase 3: completar Gestion Humana y correcciones. El cruce BioTime de Contabilidad ya está implementado mediante `controller/curl.php`.
- Pruebas de reportes realizadas: migracion aplicada, lint PHP, validacion JavaScript, creacion y limpieza de lote temporal, cierre con snapshot y verificacion binaria de PDF y Excel.
- Pendiente fase 4: completar la resolución persistente de inconsistencias y el flujo de correcciones; el diagnóstico y los ajustes BioTime se describen a continuación.

### Inicio sugerido del lote según jornadas reales (2026-10-29)

Estado: implementado y validado en PostgreSQL con esquema temporal.

- models/JornadaReporteContable.php / calcular_inicio_sugerido(): el día posterior al MAX(jle_hasta) de lotes CERRADO es solo la fecha mínima de búsqueda. Devuelve MIN(jornada_inicio::date) de jornadas del empleado desde esa base hasta el corte común, ambos inclusive.
- Sin cierres previos, conserva la primera jornada válida registrada hasta el corte. En ambos casos resuelve el estado por je_codigo y excluye ANULADO y RECHAZADO.
- crear_lote() conserva empleados activos, omite candidatos sin jornada elegible y guarda jle_desde real, jle_hasta igual al corte y jle_origen_periodo = SUGERIDO. Se alinea la consulta de candidatos para excluir también RECHAZADO.
- La regla se aplica al crear lotes y al incorporar empleados faltantes mediante Validar de nuevo en borradores normales. Los periodos existentes no se vuelven a sugerir. Las correcciones siguen copiando empleados y periodos del lote original.
- Se conserva recalcular_fila(), diagnóstico contable, horas, clasificaciones, cierre, snapshots, PDF y Excel. No requiere modificar la vista ni el esquema.
- Prueba: php tests/jornadas_reporte_inicio.php con JORNADAS_TEST_DSN. Ejecutada satisfactoriamente con PostgreSQL aislado; el esquema de prueba se elimina al terminar.
- Escenarios verificados: cierre 2026-10-15 e inicio real el 16, 17 o 20; falta de jornadas hasta el corte; estados excluidos; primer reporte; fecha de corte inclusiva; base posterior al corte; lotes no cerrados ignorados; empleados inactivos; creación de filas SUGERIDO; conservación de periodos/snapshots históricos y de las correcciones.

### Validar de nuevo: empleados faltantes (2026-10-29)

Estado: implementado y validado en PostgreSQL temporal.

- agregar_empleados_sugeridos() centraliza la búsqueda e inserción de empleados faltantes y se reutiliza desde crear_lote() y refrescar_lote(), sin duplicar la regla de inicio sugerido.
- En borradores NORMAL, Validar de nuevo incorpora empleados activos con jornadas elegibles hasta el corte, incluidos registros posteriores a la creación del lote. Usa la primera jornada real desde el cierre anterior, origen SUGERIDO y el corte común como Hasta.
- Las filas existentes se conservan: no cambia Desde, Hasta, origen ni motivo manual. Recalcula únicamente el diagnóstico y los conteos mediante el método existente.
- Excluye ANULADO/RECHAZADO y candidatos sin actividad nueva hasta el corte. NOT EXISTS y la unicidad por lote/empleado evitan duplicados al repetir la validación.
- Las correcciones revalidan exclusivamente sus filas originales. Cerrados, reemplazados y anulados continúan bloqueados para esta acción.
- La operación mantiene el bloqueo del lote y la transacción; registra AGREGAR_EMPLEADOS cuando hay incorporaciones y devuelve empleados_agregados. El controlador informa ese número en el mensaje existente de la interfaz.
- tests/jornadas_reporte_inicio.php: incorporación tardía con Desde 23/09 y Hasta 15/10, exclusiones, conservación de ajustes, repetición sin duplicados, auditoría, correcciones y rollback/reintento ante una falla. Las pruebas usan un esquema desechable, sin agregar empleados a lotes reales.

### Descarga histórica de lotes anulados (2026-10-29)

- Despliegue verificado el 2026-10-29: la base activa todavía excluía ANULADO del CHECK de jornada_lotes_reporte. Se aplicó database/migrations/20261023_anulacion_lotes_jornadas.sql; habilita BORRADOR, CERRADO, REEMPLAZADO y ANULADO. Verificado que no cambiaron los estados de los lotes ni los snapshots. Otras instalaciones deben aplicar esta migración antes de anular.

Estado: implementado y validado con snapshots sintéticos y PostgreSQL temporal.

- [x] Conservar PDF individual, PDF por lote y Excel consolidado de lotes ANULADO que tengan snapshots de un cierre anterior. No reconstruir reportes desde jornadas actuales ni habilitar exportaciones de borradores anulados sin copia histórica.
- [x] Mantener las descargas en la interfaz sin habilitar edición, recálculo, cierre, corrección ni nueva anulación. Identificar el detalle como ANULADO (consulta histórica).
- [x] Mostrar ANULADO - SOLO CONSULTA HISTÓRICA en todas las páginas PDF y en las cuatro hojas Excel. Prefijar los nombres de descarga con ANULADO_; conservar los snapshots y la auditoría.
- [x] Mantener las exportaciones de CERRADO y REEMPLAZADO, el diseño de borradores/firmas y la autorización exclusiva de Contabilidad con permiso reporte_contable.
- Archivos: models/JornadaReporteContable.php, controller/jornada_exportar.php, view/PDF/jornadas_formato.php y view/MntJornadas/reporte_contable.js. Sin migraciones nuevas ni anulación de lotes reales durante este ajuste.
- Pruebas: tests/jornadas_anulados_exportacion.php genera PDF/Excel reales y valida snapshots, estados y auditoría en PostgreSQL aislado mediante JORNADAS_TEST_DSN; tests/jornadas_anulados_vista.cjs comprueba botones y renderers con API simulada; tests/jornadas_pdf_borrador.php verifica regresiones de páginas y firmas. Sintaxis PHP/JavaScript validada. Pendiente comprobación visual y descarga con sesión real en navegador.

### Firmas en el PDF contable (2026-10-29)

Estado: implementado; PostgreSQL aislado, generación PDF y consulta real de solo lectura verificados.

- Jornada::obtener_firmas_pdf() comparte la recuperación de firmas entre Mis jornadas / Historial y el reporte contable. Valida propietario, vigencia y coincidencia con las jornadas del documento; no usa firmas de otros empleados ni de datos distintos.
- Al cerrar un lote, construir_snapshot() incluye jefe, firma del jefe, firma del trabajador, fecha y cantidad de jornadas firmadas, además de jornada_minutos_ordinarios. Las firmas quedan congeladas junto con los datos contables.
- El PDF utiliza mostrar_firmas independientemente de borrador: presenta trabajador y jefe en la segunda hoja por empleado, sin cambiar conceptos, totales ni cálculos de liquidación.
- Para snapshots antiguos sin firmas, la exportación completa solo la presentación: verifica soportes contra las jornadas congeladas y, si existe fecha de cierre, descarta firmas posteriores. Los snapshots anteriores no guardaban jornada_minutos_ordinarios; en ese caso se contrastan los demás campos documentales disponibles.
- La recuperación histórica se identifica en el pie del PDF; los jefes se identifican mediante las aprobaciones efectivas hasta el cierre, y sus imágenes recuperadas corresponden a las firmas configuradas de esos aprobadores. No se sobrescriben snapshots persistidos ni firmas ya congeladas; si falta soporte se conserva la indicación de firma pendiente/no configurada.
- Pruebas: tests/jornadas_firma_unica.php verifica firmas compartidas, datos alterados, límite de fecha, recuperación histórica sin escritura y conservación de firmas congeladas; tests/jornadas_pdf_borrador.php incluye contable firmado de dos/tres hojas y regresiones de Historial, lote y BioTime. Exportación de anulados y sintaxis PHP verificadas.

### PDF contable: horas netas y aprobadores reales (2026-10-29)

Estado: implementado; generación PDF, pruebas PostgreSQL aisladas y consulta de solo lectura del lote real verificados.

- La columna Horas ordinarias del PDF y su total muestran las horas netas laboradas, no únicamente el concepto liquidado ORD. Se utiliza jornada_minutos_ordinarios cuando está congelado; para snapshots antiguos se toma el intervalo guardado menos los segmentos NO_LIQ. No introduce descuentos nuevos ni altera clasificaciones, conceptos o Excel.
- Caso verificado: 16/09, 03:53–18:27, sin NO_LIQ en el snapshot, muestra 14:34 netas en lugar de 05:53 del concepto ORD. RN y extras conservan su desglose liquidado.
- Jornada::obtener_aprobadores_pdf() resuelve la aprobación efectiva por jornada mediante jornada_aprobaciones, decisión APROBADO, orden por fecha/ID y fecha límite del cierre cuando existe. La firma se busca por el empleado que aprobó; no selecciona el primer jefe de empleado_jefe ni exige que siga activo actualmente.
- Si hay varios aprobadores, firmas_jefes conserva sus identidades, imágenes y jornadas aprobadas. El PDF identifica cada JEFE APROBADOR. Si no hay aprobación o firma disponible, no la sustituye por otro jefe.
- Los cierres nuevos congelan aprobado_por_id por jornada y firmas_jefes. Los snapshots antiguos sin esta identificación se completan solo en la respuesta, verificando el aprobador contra la identidad guardada, sin cambiar horas ni JSON persistido. Las firmas ya congeladas con aprobadores identificados permanecen intactas.
- Pruebas: columna y total netos, descuento NO_LIQ, respeto del neto guardado, jefe asignado distinto del aprobador, varios aprobadores, ausencia de aprobación y corrección de presentación histórica sin escritura. Regresiones de Historial, firmas, páginas, lotes y exportación histórica.

## Cruce informativo BioTime para Contabilidad

Estado al 2026-10-29: implementado; pruebas aisladas y validación PostgreSQL temporal realizadas. Pendiente validación integral de las últimas reglas con sesión real, navegador y BioTime.

- Consulta independiente de reportes FIRMADO mediante jornada_reporte_detalle.jrd_snapshot. Conserva la copia firmada y no requiere tablas, columnas ni migraciones nuevas.
- Acceso exclusivo de Contabilidad con permiso del menú Inconsistencias. El diagnóstico no condiciona Liquidaciones ni persiste resultados o marca jornada_inconsistente.
- Consulta externa mediante controller/curl.php, con departments=1 y areas=2. Una respuesta incompleta genera error, nunca ausencia.
- Agrupa por documento y días abarcados, deduplica eventos y ordena las jornadas. La tolerancia solo clasifica las diferencias después de asociar; no selecciona ni descarta marcas por ese valor.
- No aplica reglas distintas por Planta, Mantenimiento u Obras ni recalcula conceptos de liquidación. Contabilidad decide sobre las diferencias.
- El cruce incluye solo jornadas de reportes firmados. La detección de marcaciones sin reporte y la resolución persistente integral siguen pendientes.

### Reglas vigentes de asociación y continuidad

- [x] Respetar los pares reales compatibles por jornada. Con dos marcas en los días correspondientes, conservar ambas aunque estén lejos del horario firmado. Caso de regresión: 04:17–20:31 frente a 08:00–13:00, diferencias -223 y +451 minutos.
- [x] Formar bloques cuando la salida firmada coincide exactamente con la siguiente entrada del mismo empleado, a cualquier hora y con vecinos únicos. Huecos, duplicados y superposiciones no justifican continuidad automática.
- [x] Incluir mediante consulta recursiva los vecinos firmados fuera del filtro para comparar el bloque completo. Ampliar el intervalo BioTime conservando los límites de consulta.
- [x] Comparar los extremos del bloque y mantener las filas diarias. Un corte interno sin marca muestra su hora firmada y diferencia 00:00 solo cuando el par valida la continuidad; un extremo faltante no se sustituye con una marca interna.
- [x] Usar una marca real exacta en un corte como límite compartido de las filas vecinas, contado una sola vez. Mostrar Límite compartido y calcular el resultado con las diferencias propias de cada jornada.
- [x] Si una jornada firmada termina a las 00:00 posteriores al último día del periodo y un par válido demuestra salida posterior, mostrar Corte de periodo y diferencia 00:00. Conservar salida_bio_real en el detalle como soporte del periodo siguiente; no crear jornadas ni trasladar horas automáticamente.
- [x] Comparar extremos únicos de cualquier grupo, incluidos turnos separados sin continuidad, manteniendo las marcas adicionales visibles y señaladas. No elegir entre extremos empatados o que compitan con otros turnos; una cantidad impar no bloquea por sí sola todas las comparaciones.
- [x] Agregar una marca aislada asociable a una jornada individual sin resolver cuando el grupo ya tiene pares resueltos; puede quedar después de la salida firmada si pertenece a sus días y no compite con otro turno. Mostrar posición provisional por cercanía como Marcación incompleta; si hay empate o competencia, Marcación pendiente de identificar. Mantener intactos los pares y cortes anteriores, sin inventar el otro extremo.
- Estados: Horario correcto, Diferencia de horario, Marcación incompleta, Sin marcaciones, Revisión de marcaciones, Jornada modificada, Marcación adicional por revisar, Marcaciones adicionales por revisar y Marcación pendiente de identificar.
- Sin marcaciones no implica ausencia laboral. Las propuestas por cercanía requieren confirmar si la marca es entrada o salida.

### Ajustes explícitos y evidencia

- [x] Confirmar un ajuste de entrada o salida desde el detalle de Contabilidad y modificar únicamente ese extremo de la jornada actual.
- [x] Validar CSRF, evidencia HMAC privada de sesión con vencimiento, usuario, versión, estado, horario actual y hash del snapshot firmado. Operar en transacción con bloqueo por empleado/fila, control de superposición y auditoría; reconsultar después de guardar.
- [x] Conservar firmas y snapshots; no recalcular horas ordinarias, conceptos ni descuentos como parte del cruce o del ajuste.
- [x] Excluir de ajustes los cortes virtuales, cortes de periodo, límites compartidos y propuestas provisionales, con protección en servidor y botones deshabilitados en la interfaz.
- El diagnóstico no persiste una resolución operativa; los ajustes confirmados sí se guardan con su auditoría.

### Presentación

- [x] Eliminar Reporte / jornada de la tabla y separar fecha y hora en las entradas/salidas firmadas y BioTime. Conservar los identificadores internos para detalle y evidencia; ordenar por fecha y hora de entrada firmada descendentes.
- [x] Mostrar diferencias con signo en HH:MM, manteniendo minutos numéricos para cálculos y ordenamiento. Ejemplos: -223 → -03:43; 451 → +07:31; 0 → 00:00. Sin evidencia se muestra —; las fracciones se redondean solo al presentar.
- [x] Distinguir Corte por continuidad, Corte de periodo, Límite compartido y Pendiente de confirmar. Usar textos breves y señalar marcas adicionales/pendientes en la lista sin repetirlas en párrafos.
- Frontend Bootstrap 4 / AdminLTE 3 con jQuery AJAX, DataTables, Select2, DateRangePicker y SweetAlert2; conserva la bandeja existente.

### Archivos y validación

- Archivos: models/JornadaCruceBiotime.php, controller/jornada_contable.php, view/MntJornadas/inconsistencias.php, inconsistencias_biotime.php e inconsistencias_biotime.js.
- Pruebas: php tests/jornadas_cruce_biotime.php; php tests/jornadas_ajuste_biotime.php; sintaxis PHP/JavaScript y revisión de diferencias.
- La integración opcional de ajustes usa JORNADAS_TEST_DSN y un esquema PostgreSQL desechable. Sin la variable se ejecutan las comprobaciones aisladas y se informa la integración pendiente.
- PostgreSQL temporal ya validado para selección de vecinos fuera del periodo a las 00:00, 07:00 y 16:00, aislamiento por empleado, ajustes, versiones, auditoría y rollback. La validación integral de la última regla con sesión real, navegador y BioTime sigue pendiente.
- Regresiones: 241/245/246 (pares reales junto a medianoche); 261/262 (cierre de periodo); 2 de octubre (05:55 / 08:04 / 15:17); 434/435 (bloque con marcas de otros horarios); 427/428/429 (cortes a las 00:00 y 07:00); 00:24 aislada; 31/32 (marca real compartida); Edinson, 5–6 de octubre (dos pares en turnos separados y una salida nocturna pendiente). Incluyen orden determinístico, competencia, empates, evidencias no ajustables y conservación de resultados anteriores.

## Soporte Nómina: tarifas, borradores y contabilización

Estado: implementado; pendiente validación visual y de uso en navegador.

- Se revisaron PLAN.md, STRUCTURE.md y el respaldo encontrado en C:/Users/Cristian/Downloads/Telegram Desktop/evds2023.sql. El respaldo no contiene las tablas nuevas; sus columnas, escalas y claves únicas se verificaron directamente en PostgreSQL.
- Tarifas: listado histórico, creación y edición por mes/año; importes positivos con hasta dos decimales, periodo único protegido también por PostgreSQL, sin eliminación física.
- Se conserva el lector PhpSpreadsheet y la validación por empleados.cedu_empl; el nombre proviene de empleados.nomb_empl. Se ignoran auxilios <= 0 y se muestran las cédulas inexistentes como inconsistencias, sin persistirlas. Cédulas repetidas en el archivo o ambiguas en empleados se rechazan.
- Clasificación verificada: empleados.carg_empl = cargo.codi_carg, cargo.grem_carg = grupoempleados.codi_grem. Solo los grupos 4 (OBRAS) y 6 (OPERADORES DE MAQUINARIA) dividen los días cuando DíasBase > 15. El grupo 7 (OBRA ADMINISTRACION) sigue la regla general.
- El motor permanece en backend y aplica la fórmula corregida por el usuario: Otros = TotalAuxilio - ValorAlimentación - ValorHospedaje. No redondea días antes de calcular importes ni expone fórmulas/clasificación en la vista.
- Límite del esquema existente: los días son NUMERIC(10,2) y los importes NUMERIC(12,2). PostgreSQL aplica esa escala al guardar los resultados ya calculados. No se alteraron tablas ni columnas; conservar más decimales de días persistidos requeriría una decisión posterior sobre el esquema.
- La tarifa activa del periodo es obligatoria. La carga es transaccional, guarda estado 1 y origen ARCHIVO, y conserva los registros existentes (borradores o contabilizados), informando cuántos omitió. No reemplaza importes ni genera duplicados.
- La consulta por periodo recupera el histórico sin Excel y sin recalcularlo. Cambiar una tarifa no modifica resultados ya guardados.
- Procesar seleccionados requiere confirmación SweetAlert2 y actualiza únicamente IDs del periodo que aún están en estado 1 hacia estado 2. La selección se conserva entre páginas del DataTable; contabilizados no se seleccionan ni se reprocesan. Cancelar no escribe. Se recarga el detalle por AJAX.
- AJAX tarifas: listar, mostrar, guardar, actualizar; AJAX soporte: validar_archivo, consultar_periodo, procesar. JSON limpio, autenticación de sesión y CSRF en escrituras; SQL exclusivamente en modelos.
- Validación: 69 verificaciones aisladas en tests/soporte_nomina.php; 17 comprobaciones de integración sobre copias temporales de las tablas en PostgreSQL (tarifas, umbral, fracciones, inconsistencias, duplicados, histórico, estados y rollback), sin modificar datos reales; sintaxis PHP/JavaScript y seis comprobaciones de JSON en controladores (lectura, sesión, periodo, CSRF y tarifa inválida).
- Pendientes de esta entrega: prueba visual del flujo completo con sesión real y Excel del usuario. Liquidación sigue visible y pendiente; Gerencia, consolidado, gráficas y dashboard quedan para otra etapa.

### Corrección de carga XLSX: extensión ZIP

- Causa confirmada en el log de Apache: Class "ZipArchive" not found al validar Excel. La extensión existente estaba comentada en C:/xampp/php/php.ini.
- Se habilitó extension=zip y se verificó en PHP CLI mediante creación y lectura de un XLSX temporal con PhpSpreadsheet.
- controller/soporte_nomina.php ahora detecta la ausencia de ZipArchive para XLSX y responde JSON con la acción necesaria, en lugar del mensaje genérico.
- Apache debe reiniciarse desde el panel XAMPP para cargar la extensión. El reinicio por servicio no está disponible: no existe un servicio instalado llamado Apache2.4.

### Corrección confirmada de Otros

- La confirmación del usuario sustituye la fórmula anterior: Otros = TotalAuxilio - ValorAlimentación - ValorHospedaje.
- Se calculan los importes con días sin redondear y se llevan a centavos antes de descontarlos, para que el saldo concilie con los valores persistidos y visibles.
- Caso validado: 1.253.494,50 - 626.747,25 - 522.289,38 = 104.457,87.
- Se corrigieron cuatro borradores ARCHIVO de mayo de 2026 mediante corregirOtrosBorradores; solo cambió Otros en registros que coincidían con la fórmula anterior. No se modificaron contabilizados, días, tarifas ni otros periodos.
- Validación: 72 verificaciones aisladas, sintaxis PHP y prueba PostgreSQL temporal de corrección idempotente con protección de contabilizados y otros periodos.

### Indicador al procesar seleccionados

- El botón muestra spinner y Guardando... durante la solicitud de contabilización, después de confirmar. Permanece deshabilitado y recupera su contenido al finalizar, incluso si falla la solicitud.
- Validación: sintaxis JavaScript correcta.

## Marcaciones personales BioTime al ingresar

Estado: implementado; validación del backend en PostgreSQL aislado y de la interfaz con API simulada.

- Mostrar automáticamente las marcaciones del empleado autenticado en view/home/home2.php.
- Resolver la identidad mediante empleados.user_empl = user_id de la sesión; no aceptar empleados/documentos enviados por el navegador.
- Conservar el transporte BioTime existente con departments=1 y areas=2. La API consultada ignora emp_code; filtrar por documento en el servidor antes de construir la respuesta.
- Resumen diario: primera y última marcación y tiempo bruto. Todas las entradas y salidas: una fila por marcación con Fecha, Hora, Empleado, Cargo y Grupo; sin documento, orden descendente y formato DD-MM-YYYY / hh:mm:ss AM-PM. Cargo/grupo desde las relaciones reales empleados.carg_empl, cargo.grem_carg y grupoempleados.codi_grem. No usar punch_state ni descontar almuerzo.
- Selector de marcaciones con opciones tradicionales: Hoy, Ayer, Esta semana, Últimos 7 días, Últimos 30 días, Este mes, Mes anterior y Rango personalizado. Semana actual (lunes hasta hoy) por defecto para reducir la consulta al iniciar sesión, sin normalizar al ciclo 16 al 15. Advertir sobre días con marcaciones impares.
- AJAX jQuery, Select2, DataTables, daterangepicker y SweetAlert2; JavaScript externo y SQL exclusivamente en el modelo.
- Conservar el dashboard existente por rol y los demás flujos de jornadas, firmas, BioTime del jefe y liquidación.
- Verificar las columnas reales en PostgreSQL mientras no se disponga de la ruta de evds2023.sql; no modificar el esquema.
- Actualizar STRUCTURE.md y PLAN.md junto con los cambios.

- Revisión de integración real: consulta BioTime satisfactoria para un empleado autenticable, con resumen y detalle coherentes; sin modificar datos reales.

- Dashboard: ubicar las tarjetas de Evaluación Mensual, Evaluación Anual, Aprobaciones y Solicitudes debajo del título Panel General del Sistema, antes de Mis marcaciones BioTime.

- Marcaciones personales: botones Copiar, CSV, Excel, PDF, Imprimir y Columnas en los dos DataTables, exportando resultados filtrados de todas las páginas y columnas visibles. Validación en Chrome con descarga CSV correcta y sin documento.

- Dashboard: padding inferior pb-4 (1.5rem) entre la tarjeta de marcaciones y el footer; validación de sintaxis PHP satisfactoria.

## Exportación PDF de marcaciones personales BioTime

Estado: implementado y validado.

- Habilitar Exportar PDF GH-F-19 solo tras consultar un periodo con datos; deshabilitar durante consultas, errores o periodos vacíos.
- Generar mediante AJAX un JSON limpio con el PDF en base64, sin recibir empleado/documento desde el navegador.
- Reutilizar el formato institucional de horas extras mediante view/PDF/jornadas_formato.php, conservando las exportaciones previas individuales y por lote.
- Mostrar resumen diario con tiempo bruto real de BioTime, sin liquidación, descuentos ni generación de estados/aprobaciones. No inventar salidas faltantes, obra, actividades o firmas.
- Mantener el SQL y preparación de datos en models/MarcacionesEmpleado.php; controlador valida sesión, operación y periodo.
- Pruebas satisfactorias: PostgreSQL aislado, JSON con PDF real, descarga y habilitación en Chrome, formato GH-F-19 de dos hojas y regresiones de firmas/lotes. Revisión visual del PDF generada con datos sintéticos.
- STRUCTURE.md y PLAN.md actualizados con archivos, bloques y alcance.

- [x] Reubicar Exportar PDF GH-F-19 junto a las exportaciones del DataTable de Mis marcaciones BioTime, conservando su habilitación por periodo y su acción al cambiar de vista.

- [x] Trasladar el botón independiente Exportar PDF GH-F-19 a Mis jornadas > Reporte para firma, después de Consultar reporte, utilizando el periodo seleccionado y conservando la consulta y firma existentes. Retirar botón y leyenda de Mis marcaciones BioTime. Verificar descarga, parámetros sin identidad, manejo de errores y exportaciones del DataTable.

  Validación: jornadas_vista.cjs --pdf-biotime y marcaciones_empleado_vista.cjs verifican descarga, rango, errores y exportaciones. La ejecución general de jornadas_vista.cjs se detiene en una expectativa antigua de validación de fecha duplicada (línea 138); no se modifica ese flujo en este ajuste.

- [x] Corrección de ubicación: Exportar PDF GH-F-19 en Historial después de Restablecer, usando el periodo filtro_fechas. Retirado de Reporte para firma. Prueba específica ajustada al periodo del historial.

- [x] Sustituir la conexión equivocada del botón del Historial: exportar exclusivamente las jornadas de horas extras del trabajador autenticado mediante jornada.php / exportarMisJornadasPdf y Jornada::obtener_reporte_propio_pdf, con periodo y estado del historial. SQL en modelo, permiso mis_jornadas, identidad de sesión, JSON limpio y descarga AJAX. No modifica estados ni firmas. Sin llamadas a BioTime en este botón. Verificación: jornadas_vista.cjs --pdf-jornadas y jornadas_firma_unica.php (PostgreSQL aislado, jornadas propias, firmas, filtros y generación real del PDF).

## Carga de soportes de Tickets de Sistemas

Estado: implementado; validado con PostgreSQL temporal y Chrome con API simulada. Pendiente prueba con sesión real del usuario.

- Esquemas revisados: evds2023.sql y preoperacional_schema.sql, proporcionados en la raíz. No contienen soportes de tickets de Sistemas. Se propuso explícitamente la ampliación antes de programarla.
- Migración: database/migrations/20261026_preoperacional_tickets_soportes.sql, destinada a la base propietaria de tickets. Crea tickets_sistemas_soportes, FK a tickets_sistemas.ticket_id, propietario, token temporal, nombre, ruta privada, MIME, tamaño y fecha; índices y límites de MIME/tamaño.
- Migración aplicada en preoperacional_prueba, base actualmente configurada por la API. No se insertaron tickets reales durante la validación.
- Interfaz: view/MntTicketsSistemas/tickets_sistemas.php y tickets_sistemas.js. Dropzone local, JPG/JPEG/PNG/PDF, 10 MB y 10 archivos máximo; carga previa, eliminación confirmada en servidor, conservación del formulario con soportes al cerrar, espera de cargas/eliminaciones y conservación ante errores de creación. Lista y descarga en el detalle; textos externos escapados.
- Controller local: controller/tickets_sistemas.php. Operaciones prepararSoportes, subirSoporte, eliminarSoporte, listarSoportes y descargarSoporte; token por formulario limitado a la sesión/24 horas e identidad exclusivamente del modelo de empleados. Conserva JSON y transporte API existentes, sin SQL.
- API dependiente modificada en C:/xampp/htdocs/preoperacional: api/tickets.php, api/controller/TicketsSistemas.php y api/model/TicketsSistemas.php; nuevo api/model/TicketsSoportes.php. Asociación de soportes en la transacción de creación y reintento del mismo lote con soportes sin duplicar ticket. Se completó detalle, invocado por la vista pero ausente de la API, con comprobación de propietario.
- Archivos en C:/xampp/storage/tickets_sistemas por defecto, fuera de htdocs, con claves aleatorias. Configuración opcional TICKETS_SOPORTES_DIR. Se conserva la experiencia de carga de permisos, sin reutilizar sus tablas ni sus credenciales FTP. No se modificó el módulo de permisos.
- API recibe JSON con base64 por el transporte existente; PostgreSQL conserva solo metadatos. Descargas JSON/base64 autorizadas por propietario. Eliminación solo de temporales. Cargas posteriores limpian temporales abandonados del mismo propietario con más de 24 horas; para usuarios que no regresan no hay limpieza periódica configurada.
- Pruebas: tests/tickets_soportes.php, 23 verificaciones con tablas temporales y archivos de prueba aislados: MIME/tamaño, nombres repetidos, acceso de otro propietario, eliminación, asociación, descarga, reintento, máximo de archivos, limpieza y rollback. El error SQL registrado durante la prueba es intencional para verificar rollback.
- tests/tickets_soportes_vista.cjs: Chrome con API simulada verifica carga, bloqueo durante pendientes, eliminación fallida/correcta, conservación al fallar creación, reintento, asociación, escape de nombres y descarga. Requiere playwright en NODE_PATH y Chrome.
- Respuestas HTTP de rechazo sin sesión y sin credencial API verificadas como JSON limpio; sintaxis PHP/JavaScript validada.
- STRUCTURE.md y PLAN.md de ambos proyectos actualizados. Conservados cambios previos de Ubicación/Equipo. Pendiente: prueba de integración con sesión real y configuración TICKETS_API_TOKEN del servidor; cualquier otra instalación debe ejecutar la migración en su base de preoperacional y desplegar también los cambios de API.

### Corrección de Select2 en Nuevo ticket

- view/MntTicketsSistemas/tickets_sistemas.js: inicializa los cuatro Select2 del formulario en shown.bs.modal, después de la transición de Bootstrap; mantiene una sola instancia y usa .modal-content como dropdownParent para mantener los desplegables dentro del formulario. El filtro de estado conserva su inicialización exterior.
- tests/tickets_soportes_vista.cjs: incorpora CSS de AdminLTE, Select2 y tema Bootstrap 4; espera el fin real de las transiciones, verifica apertura repetida de los cuatro selectores, búsqueda, selección, filtro exterior y reapertura del modal sin duplicar instancias. Conserva las verificaciones de soportes.
- Validación: Chrome/API simulada satisfactoria y sintaxis JavaScript correcta. Sin cambios en controladores, modelos ni base de datos.

## HU-01: Microsoft Graph mediante cURL (2026-11-11)

Estado actualizado durante HU-02: finalizada y revalidada. OAuth, 133 usuarios y paginación confirmados en CLI; consulta autenticada confirmada bajo Apache/XAMPP. Los resultados iniciales siguientes se conservan como antecedente, ya resuelto.

- `controller/curl.php`: incorpora en `CurlController` los métodos `obtenerTokenMicrosoftGraph()` (privado) y `requestMicrosoftGraph($url, $method, $data = null)` (público), más auxiliares privados de validación de URL y transporte. Los tres métodos anteriores permanecen idénticos a HEAD, verificado por comparación de contenido.
- OAuth Client Credentials mediante POST form-urlencoded al tenant, scope `https://graph.microsoft.com/.default`. Variables obligatorias: `MS_GRAPH_TENANT_ID`, `MS_GRAPH_CLIENT_ID`, `MS_GRAPH_CLIENT_SECRET`. Se usa `getenv()`, como la integración existente; no se incorpora un cargador `.env` ni se guardan tokens en disco.
- Solo GET sin cuerpo: `$data` reservado como `null`; otros métodos se rechazan antes de autenticar. Admite recursos JSON de v1.0, sin limitarse a usuarios ni filtrar correos. Retorno `stdClass`, colecciones en `->value`, objetos individuales sin cambios.
- Paginación: usa literalmente cada URL `@odata.nextLink`, acumula `value`, conserva metadatos de la primera página y elimina el enlace al finalizar. Detecta ciclos y un límite de 10.000 páginas; cualquier error aborta toda la consulta. Reutiliza el token y permite una renovación ante 401 por consulta.
- HTTPS con certificado/host verificados, sin redirecciones, únicamente `graph.microsoft.com` en v1.0 para consultas. Timeouts de conexión/solicitud: 10/30 s. Hasta tres reintentos por solicitud para 429/5xx, `Retry-After` en segundos o fecha HTTP; fallback exponencial 1/2/4 s. Presupuesto acumulado de espera de 60 s por solicitud: si el servidor pide más, se aborta sin adelantar el reintento. Logs con mensajes locales y códigos técnicos, sin cuerpos remotos, URLs, usuarios ni secretos.
- Sin SQL, cambios de base de datos, interfaces, endpoints HTTP de prueba, sincronización ni cambios de permisos Entra. Se mantiene el permiso de aplicación `User.Read.All` indicado como ya autorizado.

Pruebas ejecutadas:

- `C:\xampp\php\php.exe -l controller/curl.php` y `C:\xampp\php\php.exe -l tests/microsoft_graph.php`: correctas con PHP 8.2.12.
- `C:\xampp\php\php.exe tests/microsoft_graph.php`: 180 verificaciones aisladas satisfactorias. cURL simulado sobre el código real: OAuth, codificación del secreto, campos nulos, varias páginas, páginas vacías, enlaces intactos, token reutilizado/renovado, destinos rechazados, ciclos, fallos intermedios, HTTP 400/401/403/429/5xx, JSON inválido, timeout y límites de espera. No constituye una conexión autenticada real.
- Sondeo de usuarios desde PHP mediante el transporte nuevo sin Authorization: HTTP 401 real, confirmando alcance HTTPS y validación TLS. El primer intento restringido falló con cURL 7; el sondeo fuera del sandbox sí alcanzó Graph. No confirma autenticación ni devuelve usuarios.
- `C:\xampp\php\php.exe tests/microsoft_graph.php --live`: ejecutado; termina con código 1 y error controlado por ausencia de `MS_GRAPH_TENANT_ID`, antes de contactar OAuth. Las tres variables están ausentes en PHP CLI y Windows (usuario/máquina); no se encontraron referencias en la configuración Apache revisada. cURL habilitado y archivo CA configurado presentes.
- Apache no estaba ejecutándose. Se revisó su configuración del módulo PHP de XAMPP, pero no se ha comprobado `getenv()` ni una solicitud autenticada dentro del SAPI Apache. No se probaron conexiones reales a SIESA, BioTime o Control de Equipos; sus implementaciones no cambiaron.

Requisitos iniciales de cierre HU-01 (resueltos y revalidados durante HU-02):

1. Configurar las tres variables privadamente en el entorno del proceso o con `SetEnv` en configuración Apache fuera de `htdocs` y Git, incluida por Apache. No pegar valores en este documento ni en el chat. Reiniciar Apache/XAMPP. Un archivo `.env` por sí solo no se carga. CLI no hereda los `SetEnv` de Apache: configurar también su entorno privado para `--live`.
2. Verificar en PHP ejecutado por Apache la presencia de las variables (solo booleanos), cURL y certificados; ejecutar la consulta desde un contexto administrativo privado, sin publicar un endpoint de diagnóstico.
3. Ejecutar `tests/microsoft_graph.php --live`: compara la consulta solicitada con otra usando `$top=2`, comprueba los cuatro campos, igualdad de IDs y ausencia de duplicados; solo imprime el conteo. Requiere más de dos usuarios para confirmar varias páginas; si el directorio cambia entre lecturas, repetir la prueba. Documentar el resultado real y la validación bajo Apache antes de marcar esta fase completa.

Referencias: [Client Credentials](https://learn.microsoft.com/en-us/entra/identity-platform/v2-oauth2-client-creds-grant-flow), [paginación](https://learn.microsoft.com/en-us/graph/paging), [Retry-After](https://learn.microsoft.com/en-us/graph/throttling) y [consulta de usuarios/permisos](https://learn.microsoft.com/en-us/graph/api/user-list?view=graph-rest-1.0).

## HU-02: Sincronización de usuarios Microsoft 365 (2026-11-11)

Estado: implementada, menú registrado y validada con PostgreSQL aislado, Chrome y consultas reales bajo Apache. Las vinculaciones productivas quedan a cargo de la confirmación manual del administrador; durante las pruebas no se modificó ningún `user_graph_id` real.

- Vista `view/MntMicrosoft365/sincronizacion.php` y JavaScript externo: consulta manual, cuatro indicadores dinámicos, DataTables responsive en español, búsqueda/paginación/orden, filtro Select2, Guardar con SweetAlert2, modal Editar informativo y confirmación de sustitución. Revisar explica conflictos; un vinculado sin diferencias no envía una escritura. Los fallos invalidan la comparación visible.
- `controller/microsoft365.php`: operaciones `consultar`, `guardar`, `editar`, JSON consistente `status/message/data`, Content-Type UTF-8 y no-store. Verifica sesión, permiso vigente en BD, POST y CSRF antes de llamar Graph. Reutiliza exclusivamente `CurlController::requestMicrosoftGraph('users?$select=id,displayName,mail,userPrincipalName', 'GET')`; también vuelve a consultar todas las cuentas antes de cada escritura. No contiene SQL.
- `models/Usuarios.php`: verificación del esquema, autorización administrativa, normalización de correo, UUID/IDs, comparación y escritura transaccional. SQL parametrizado; relación exacta `e.user_empl = u.user_id`. Solo muestra empleados `esta_empl = 1`, usuario relacionado y correo de dominio exacto `asfaltart.com`. No infiere que id_empl y user_id coincidan.
- Estados: Nuevo (único match sin ID local, Guardar), Vinculado (mismo ID, Editar sin UPDATE), Cambio detectado (ID distinto, Editar confirmado), Sin coincidencia (Revisar), Conflicto (Revisar, escrituras bloqueadas). Prioridad visual mail; UPN como alternativa. La unión de coincidencias debe identificar una sola cuenta: mail/UPN distintos o varias cuentas nunca se resuelven arbitrariamente.
- Duplicidades: correos locales, usuario compartido por empleados corporativos, cuenta Graph candidata a varios registros y Object ID asignado a cualquier otro usuario, incluso fuera del listado. Por seguridad los duplicados locales inactivos también requieren revisión, aunque no se muestran como empleados activos. Caso real verificado: usuario 10 activo y usuario 28 inactivo comparten el correo conocido, ambos sin ID; el listado muestra al 10 en Conflicto. Ninguna regla depende de esos IDs y no se corrigen sus correos/estados automáticamente.
- Antes de guardar se compara de nuevo la cuenta Graph verificada y el estado local confirmado (empleado, usuario, correo, ID actual y propuesto). Se revalida el permiso dentro de la transacción. Solo se actualiza `usuarios.user_graph_id` de un usuario. Una edición idéntica devuelve éxito sin UPDATE; una precondición obsoleta o conflicto produce 409.
- Concurrencia sin cambios de esquema: `SHARE ROW EXCLUSIVE` sobre usuarios y `SHARE` sobre empleados durante la comprobación y UPDATE, con espera máxima de lock de 5 s. Impide que dos escritores validen simultáneamente el mismo ID y que cambien correo/relación/estado durante la escritura. No mantiene bloqueos durante llamadas Graph. Este bloqueo breve serializa escrituras de usuarios; ante contención se aborta y debe repetirse la consulta.
- Esquema verificado directamente tras actualizar el usuario la conexión: `empleados.email_empl` text, `esta_empl` integer y `usuarios.user_graph_id` UUID nullable existentes. El respaldo `C:/Users/Cristian/Downloads/Telegram Desktop/evds2023.sql` es anterior a email_empl, user_graph_id y agrupación del menú. No se ejecutó ninguna migración ni se crearon columnas.

Intervención administrativa aplicada:

- `Menu::registrar_microsoft365()` y CLI `others/registrar_microsoft365.php --aplicar`: registro idempotente por identificador/ruta, grupo Administración y rol Administrador resueltos por nombre, sin IDs fijos. SQL únicamente en el modelo; el comando verifica el esquema primero y rechaza acceso HTTP.
- En la base actualmente configurada se creó `menu_id = 33`, nombre Sincronización Microsoft 365, ruta `../MntMicrosoft365/`, identificador `sincronizacion`, dentro del grupo Administración (6). Se crearon seis permisos: Administrador habilitado; Recurso Humano, Gerencia, Empleado, Jefe Inmediato y Contabilidad sin acceso. No se alteraron permisos de otros menús. Segunda ejecución confirmó `creado: false` y conservó permisos.
- Acceso exige rol real Administrador activo, empleado activo, menú/grupo activos y `perm_usua = 'Si'`/`perm_esta = 1`. No se heredan permisos de jefe ni se confía en el rol enviado por el navegador. La vista usa la misma comprobación que AJAX.

Pruebas realizadas y criterios:

- PHP 8.2.12: `php -l` correcto para los modelos y todos los PHP nuevos; `node --check` correcto para la interfaz y suite CJS. Comprobación de whitespace de los archivos de HU-02 correcta. Los cambios de configuración efectuados por el usuario se conservaron.
- `php tests/microsoft365.php`: 19 comprobaciones de los estados, dominio exacto, normalización, UPN nulo/mail alternativo, duplicados locales/Graph, caso 10/28, propietarios externos, UUID y entradas inválidas.
- `php tests/microsoft365.php --db`: 37 comprobaciones totales con tablas vacías copiadas del esquema real, secuencias propias y roles/IDs sintéticos. Guardar modifica solo el campo de un usuario; xmin confirma que Editar sin diferencias no hace UPDATE; sustitución correcta, conflictos y rollback, autorización, menú idempotente y bloqueo concurrente con dos conexiones. Esquema eliminado al terminar; cero esquemas de prueba restantes.
- `php tests/microsoft365_http.php`: 11 escenarios del controlador real con servicios simulados: 401, 403, 405, CSRF, operación inválida, Graph fallido/incompleto, consulta, guardado, edición y edición sin cambios. JSON válido, sin filtrar errores remotos.
- `node tests/microsoft365_vista.cjs`: Chrome con API sintética; consulta solo al pulsar, carga, tarjetas, filtro Select2, escape XSS, cancelación, guardado, edición, revisión, error Graph, conflicto concurrente, recuperación, botones al paginar y viewport móvil; sin errores JavaScript. Playwright se instaló únicamente en `.cache/m365-tools` (ignorada por Git) para ejecutar pruebas; sin dependencias nuevas de la aplicación. La suite acepta `PLAYWRIGHT_MODULE` o el Playwright del entorno.
- HU-01: 180 comprobaciones aisladas siguen pasando; `php tests/microsoft_graph.php --live` recuperó 133 usuarios y verificó paginación con `$top=2`. Para esta sesión CLI se heredaron en memoria las variables Machine de Windows, sin imprimirlas ni escribirlas en archivos. No se modificó `controller/curl.php` durante HU-02.
- `php tests/microsoft365_integracion.php --live`: Apache real; sesión administrativa temporal, rechazo sin sesión/permiso/CSRF y escritura GET, vista autorizada/denegada, consulta real repetida. Hash de user_id/user_graph_id antes y después idéntico. Resultado observado: 18 empleados corporativos, 1 Vinculado, 15 Nuevos y 2 para revisión. Sesiones de prueba eliminadas; cero archivos de sesión HU-02 restantes. No se probaron escrituras productivas.
- CA-01 a CA-25 cubiertos por implementación y pruebas anteriores. La validación de escrituras usa datos sintéticos aislados; la integración productiva se limita deliberadamente a lectura y controles de acceso.

Pendientes operativos:

- Resolver administrativamente las duplicidades de datos, incluido el correo compartido de 10/28, antes de vincular esas filas; esta historia no autoriza modificar correos, empleados o estados.
- Guardar/Editar vinculaciones reales únicamente desde el módulo y con confirmación del administrador. Para otra instalación, verificar el esquema existente y ejecutar el registro CLI del menú; no se incluyen migraciones de estructura.
- Planner y Evaluación de Desempeño permanecen fuera del alcance. No se alteraron autenticación, contraseñas, roles de usuarios, integraciones existentes ni datos de empleados.

Commit propuesto: `feat(microsoft365): agregar vinculación manual segura de usuarios con Microsoft Entra`.


### Ajuste responsive y orden de Microsoft 365 (2026-11-11)

- La tabla usa un contenedor Bootstrap table-responsive, permite envolver texto y recalcula anchos/columnas responsive después de recibir los datos AJAX. Prioriza ID, acciones, empleado y estado; las columnas restantes se pliegan según el espacio.
- Orden inicial numérico por ID usuario ascendente, manteniendo la posibilidad de ordenar otras columnas.
- Validado con php -l, node --check y Chrome/API simulada con nombres/correos largos y UUID completos: tabla dentro de la tarjeta en escritorio y móvil, acciones accesibles y orden 1, 2, 3, 4, 10, 28. Sin cambios en consultas o vinculaciones.

## HU-03: Cumplimiento mensual Microsoft Planner (2026-11-17)

Estado: consulta/cálculo implementados y validados; histórico implementado y probado en esquema desechable. **HU-03 pendiente de despliegue autorizado y verificación del Programador real.** No se aplicó la migración sobre la base operativa, no se guardaron asociaciones y no se crearon cierres productivos.

Revisión previa y alcance:
- Revisados STRUCTURE.md, PLAN.md, controller/curl.php (HU-01), controller/microsoft365.php, models/Usuarios.php, vista/JS y pruebas de HU-02. No hay AGENTS.md aplicables. evds2023.sql no está disponible en el proyecto ni se encontró en htdocs: no se afirma haberlo revisado. Se contrastó el esquema real mediante others/planner.php esquema, exclusivamente SELECT a information_schema: usuarios.user_graph_id UUID nullable, empleados.id_empl/nomb_empl/user_empl y usuarios.user_id confirmados; no existían tablas planner_.
- El cambio preexistente en controller/microsoft365.php se conservó sin editarlo. HU-01/HU-02 mantienen transporte, autenticación y vinculaciones. Solo se añade a la vista de sincronización un enlace al reporte independiente.
- Acceso: Administración > Sincronización Microsoft 365 > Cumplimiento mensual Planner; URL view/MntMicrosoft365/cumplimiento.php. Reutiliza autorización administrativa vigente de HU-02 (rol real, menú/permisos y empleado activo), POST y CSRF propio. No crea permisos nuevos ni amplía acceso a otros roles.

Archivos nuevos:
- models/Planner.php: todo el SQL de esquema, empleados, asociación validada, bloqueo, capturas, cierre transaccional, resultados y bitácora. Incluye despliegue explícito de migración desde CLI, nunca HTTP.
- controller/PlannerService.php: descubrimiento Graph, pertenencia grupo/plan, evaluación pura y lógica compartida de captura/cierre. Reutiliza exclusivamente CurlController::requestMicrosoftGraph. Sin SQL ni autenticación duplicada.
- controller/planner.php: inicial/grupos/planes/consultar/asociar, parámetros estrictos, sesión/permiso/CSRF, salida JSON limpia, errores saneados. No expone cierre, migración ni cambios de Planner.
- view/MntMicrosoft365/cumplimiento.php y cumplimiento.js: Bootstrap 4/AdminLTE 3, Select2 año/mes/empleado/grupo/plan, seis indicadores, DataTables principal/excepciones/detalle, AJAX, SweetAlert2 y escape de datos. Ninguna función JavaScript en la vista PHP. Cambiar período invalida resultados; errores limpian filas anteriores. Las fechas del detalle incluyen -05:00.
- database/migrations/20261117_planner_cumplimiento.sql: migración transaccional explícita de cinco tablas, índices, claves y triggers de inmutabilidad. No modifica tablas existentes ni Evaluación de Desempeño.
- others/planner.php: CLI esquema, sondeo de grupos/planes, programado y migrar --aplicar. No accesible mediante HTTP.
- others/instalar_planner.ps1: vista previa predeterminada; -Aplicar registra tarea cada minuto, ejecutable/rutas absolutas, S4U sin sesión interactiva/contraseña almacenada, IgnoreNew, ejecución máxima 15 minutos, StartWhenAvailable y tres reinicios. No reemplaza una tarea existente.
- tests/planner.php, planner_integracion.php, planner_vista.cjs y planner_programado.ps1: reglas, PostgreSQL aislado, integración HTTP/Graph real optativa, Chrome y prueba temporal del Programador.

Funcionamiento y cálculo:
- Los grupos Microsoft 365 y planes se consultan dinámicamente, sin identificadores fijos ni inferir años de MARZO/SEPTIEMBRE o createdDateTime. Se muestran nombre e ID completo. El administrador selecciona explícitamente grupo/plan y confirma su correspondencia con año/mes. La consulta previa no conserva esta asociación y se identifica como tal; Validar la conserva una sola vez. Una asociación diferente o plan ya usado en otro período requiere revisión; no se sustituye silenciosamente.
- Se verifican grupo, colección completa de planes, detalle del plan y todas sus tareas. El transporte HU-01 sigue nextLink, aborta ante páginas fallidas y controla 429/5xx. No se truncan tareas a cien. Una colección incompleta/duplicada no produce un cierre exitoso.
- Se utiliza exclusivamente assignments y user_graph_id; cada responsable recibe la nota individual. Object IDs ambiguos/no vinculados y tareas sin asignación se listan como excepciones; nunca se usa createdBy/completedBy para atribuirlas. Se leen también empleados inactivos para evitar ocultar identidades ambiguas e históricos.
- Fechas ISO con zona explícita y calendario válido, convertidas a America/Bogota. Regla corregida: fecha Y-m-d de entrega <= fecha Y-m-d de vencimiento en Colombia y entrega < corte obtiene 100; fecha posterior al día de vencimiento antes del corte obtiene 50 fijo; pendiente al cierre o finalización >= corte obtiene 0. Pendiente en mes abierto: En proceso, aporte provisional cero dentro del denominador. Sin vencimiento, fecha inválida o finalización inconsistente: sin nota y fuera de numerador/denominador, con excepción visible. Una finalización en el futuro respecto de la consulta es inconsistente.
- Porcentaje: (puntuales + tardías * 0.5) / evaluables * 100, dos decimales; sin evaluables: Sin calificación. La tarjeta general pondera asignaciones evaluables, no promedia porcentajes individuales. La tarjeta Por revisar cuenta excepciones (puede incluir asignaciones no vinculadas o cambios detectados); la columna Excluidas cuenta tareas excluidas del empleado.

Persistencia histórica e impacto para autorización:
- planner_periodos: fecha mensual PK, nombres/IDs de grupo/plan, validador FK a usuarios, momento real de validación, estado, consolidación, referencia de captura y JSONB del informe. Plan único por período y uso único de plan. Asociación protegida contra sustituciones.
- planner_capturas: cada lectura conserva inicio/fin, todas las tareas originales de Graph, assignments, empleados/Object ID observados, notas y excepciones en JSONB. Índice período/fin para recuperar la última captura anterior al corte. No hay eliminación automática de evidencias.
- planner_resultados: PK período/empleado, Object ID y JSONB con nombre/identidad, asignadas/evaluables/puntuales/tardías/incumplidas/pendientes/excluidas, porcentaje y detalle completo. Sin FK mutable a empleados, de modo que los datos conservados no dependen de cambios posteriores del nombre o vinculación.
- planner_ejecuciones: período, captura/cierre, éxito/fallo reintentable/sin asociación e inicio/fin reales. Sin credenciales, cuerpos Graph ni argumentos de excepciones. La ausencia de asociación produce aviso de consola y código CLI no cero, además de bitácora.
- planner_revisiones: anexos auditables previstos con autorización de usuario, motivo mínimo, evidencia y fecha. Esta entrega no implementa modificación/recalificación de históricos ni editor de revisiones. Cualquier regularización requiere un procedimiento posterior autorizado y conservar valor original y motivo; los triggers bloquean UPDATE/DELETE de evidencias/resultados y cambios de un período cerrado.
- Impacto: cinco tablas y dos funciones trigger nuevas en public, con índices y restricciones; escritura/crecimiento periódico de evidencia por minuto. No elimina/actualiza datos existentes, no modifica user_graph_id y no crea tareas en Microsoft. Requiere copia de seguridad, espacio en disco y seguimiento de crecimiento/bitácora. El despliegue falla si ya existen tablas planner_, sin sobrescribirlas.

Cierre y fidelidad temporal:
- La tarea programada captura el mes actual cada minuto y cierra abiertos vencidos; siempre revisa el mes recién terminado aunque no esté asociado. Reintenta abiertos de meses anteriores. El reintento a minuto siguiente complementa los reintentos de transporte; no hay bucles de reintento ilimitados dentro de una solicitud.
- Bloqueo advisory por año/mes compartido entre captura/cierre, PKs y UPDATE condicionado a Abierto: un duplicado devuelve ya_cerrado. Resultados y período se publican juntos dentro de una transacción. Fallo Graph no publica resultados ni cierra. Los cerrados se consultan exclusivamente desde PostgreSQL, aunque Graph cambie o deje de estar disponible.
- Planner no ofrece una instantánea atómica verificable del corte. Las capturas conservan estados observados durante el mes; no pueden recuperar una tarea eliminada antes de la primera captura ni asegurar el instante de una reasignación entre dos capturas. Se conservan la última evidencia previa y la captura posterior usada; tareas ausentes/modificadas respecto de la previa generan observaciones visibles. Sus valores anteriores permanecen íntegros en la captura.
- Por esta limitación, todos los cierres de este mecanismo se etiquetan conservadoramente Histórico reconstruido y Cerrado con observaciones, incluso si no hay excepciones de fechas. No se afirma que sean cierres originales exactos. La puntuación refleja el estado leído después del corte; los cambios detectados requieren revisión administrativa y no se regularizan automáticamente. Intervalo nominal cercano al corte: un minuto, sujeto a duración de Graph, red y disponibilidad del servidor; los tiempos reales quedan conservados.

Despliegue pendiente (no ejecutar migración sin autorización del administrador):
1. Revisar y autorizar database/migrations/20261117_planner_cumplimiento.sql. Confirmar base destino: actualmente config/conexion.php apunta a evds_prueba. Hacer copia de seguridad.
2. Una vez autorizado: C:\xampp\php\php.exe others\planner.php migrar --aplicar. No requiere pegar credenciales ni ejecutar SQL desde el controlador.
3. Desde la vista, validar administrativamente los planes del mes actual y mes anterior que correspondan. No elegir un plan solo por su nombre; resolver los períodos ambiguos con el responsable.
4. Verificar las tres variables MS_GRAPH_* en el entorno privado del usuario que ejecutará la tarea, sin imprimir valores. SetEnv de Apache no se hereda automáticamente en PHP CLI. El sondeo CLI real ya funcionó en esta sesión, pero hay que comprobar el entorno efectivo de S4U. Mantener equipo encendido, reloj/zona America/Bogota y salida HTTPS disponible.
5. Abrir PowerShell con permisos para registrar tareas y ejecutar powershell.exe -NoProfile -ExecutionPolicy Bypass -File tests\planner_programado.ps1. Esta prueba crea una tarea temporal S4U, ejecuta PHP y la suite con PostgreSQL sintético, y elimina solo sus recursos temporales.
6. Ver vista previa: powershell.exe -NoProfile -ExecutionPolicy Bypass -File others\instalar_planner.ps1. Instalar: powershell.exe -NoProfile -ExecutionPolicy Bypass -File others\instalar_planner.ps1 -Aplicar. Se inicia de inmediato y luego cada minuto. S4U no requiere contraseña en archivos ni sesión del administrador abierta.
7. Verificar Get-ScheduledTaskInfo -TaskName ControlPersonal-Planner-HU03, LastTaskResult=0, capturas y bitácora real. Comprobar primer cierre, intento duplicado y continuidad tras fallo de red. El código 1 también puede indicar un período aún sin asociación validada; consultar bitácora. Controlar eventos del Programador, disponibilidad, espacio y permisos del ejecutable/archivos privados. El instalador no copia secretos ni los escribe en logs.

Pruebas ejecutadas el 2026-11-17:
- PHP 8.2.12: sintaxis correcta de archivos nuevos/modificados; JavaScript validado con node --check; git diff --check sin problemas.
- php tests/planner.php --db: 50 comprobaciones satisfactorias. Casos de 100/50/0, 23:59:59.9999999 frente a 00:00:00 Colombia, prioridad del cierre, calendario inválido/bisiesto/cambio de año, pendientes, exclusiones, 70% del ejemplo, tareas compartidas, duplicados/no vinculados, 250 tareas y rechazo de colección incompleta. Migración ejecutada sobre esquema sintético hu03_test_*, FK/índices/triggers reales, asociación/duplicado, concurrencia de dos conexiones, captura previa, fallo Graph sin cierre, recuperación, cierre único, lectura histórica sin Graph e inmutabilidad. Esquema desechable eliminado; no se migró public.
- tests/planner_vista.cjs: Chrome/API sintética satisfactorios: filtros/indicadores, tabla, detalle y fechas, Sin calificación, escape XSS, limpieza tras error/cambio mensual, cancelar/confirmar asociación, móvil. No escribe en PostgreSQL.
- others/planner.php sondeo: consulta Graph real por CLI, 90 grupos y 67 planes. No imprime IDs, títulos ni credenciales.
- php tests/planner_integracion.php --live: Apache real, JSON limpio, 401 sin sesión, 405 por GET, 403 CSRF inválido, inicialización con 151 empleados, 90 grupos, cinco consultas previas hasta encontrar un plan con cinco tareas. Sin asociaciones ni escrituras productivas. Se elimina la sesión sintética al salir. La consulta de prueba no certifica que el plan seleccionado corresponda a junio: permanece sin validar y se identifica como reconstruida.
- Regresión HU-01: 180 comprobaciones del transporte. HU-02: 37 verificaciones PostgreSQL, 11 escenarios HTTP y Chrome/API sintética satisfactorios. controller/curl.php y models/Usuarios.php sin cambios.
- others/instalar_planner.ps1 sin -Aplicar: vista previa correcta, tarea de un minuto y rutas absolutas. Servicio Schedule activo.
- tests/planner_programado.ps1: ejecución intentada; Register-ScheduledTask rechazó con HRESULT 0x80070005, Acceso denegado. No quedó una tarea ni runner temporal. **La ejecución mediante el Programador aún NO está verificada.** Se requiere una sesión Windows autorizada para registrar tareas; no puede darse HU-03 por finalizada hasta resolverlo y comprobar la tarea real.

Pendientes: autorización/aplicación de migración; asociaciones mensuales reales; permisos Windows y validación S4U/entorno efectivo; ejecución programada y primer cierre reales; respaldo evds2023.sql no disponible; procedimiento autorizado de regularizaciones anexas y política de retención/monitorización. No hay certificación de estado exacto al corte por las limitaciones descritas. No se integran estos valores en Evaluación de Desempeño.

Commit propuesto (excluir el cambio previo de controller/microsoft365.php):
feat(planner): agregar consulta mensual, evidencias y cierre CLI idempotente

### Corrección HU-03: vencimiento por día en Colombia (2026-11-17)

Esta corrección sustituye la comparación de horas para puntualidad de la entrega inicial. No requiere migración, cambios de Object ID, permisos nuevos ni modificaciones de HU-01/HU-02.

- controller/PlannerService.php, evaluar(): convierte ambas fechas a America/Bogota con el validador existente y compara únicamente format('Y-m-d') para 100/50. El empleado dispone de todo el día de vencimiento, incluidas entregas a las 23:59:59. Se elimina el auxiliar de comparación de microsegundos, que ya no representa la regla definitiva. La comprobación del instante de cierre permanece primero: una finalización exactamente a las 00:00 del mes siguiente sigue obteniendo 0, incluso si el vencimiento es posterior. Pendientes y datos insuficientes mantienen sus estados/exclusiones. Las fechas y horas reales se conservan para auditoría en el detalle y en tareas_graph.
- Consulta AJAX y captura/cierre automático ya reutilizan evaluar() mediante calcular(); no se duplica puntuación ni se cambia el controlador HTTP o el comando programado.
- view/MntMicrosoft365/cumplimiento.js: renderizadores DataTables para Fecha límite dd-mm-yyyy y Finalización dd-mm-yyyy hh:mm am/pm, con America/Bogota explícita. Datos originales se conservan; ordenación por instante numérico, no por cadena dd-mm-yyyy. Fechas vacías o inválidas muestran raya. No se recalculan notas en JavaScript.
- models/Planner.php, historicos(): lectura de cierres para auditoría de impacto, sin recalcular/escribir valores originales. tests/planner_historicos.php --live simula la nueva regla con tareas, identidades y momento de consulta congelados y presenta valores anterior/propuesto sin guardarlos. Para una regularización futura se requiere autorización explícita y revisión anexa con evidencia, motivo, valores anterior/nuevo y responsable; no se eliminan los triggers de inmutabilidad.
- Histórico operativo inspeccionado: las tablas Planner ya existen en la base configurada, pero hay cero períodos cerrados; octubre de 2026 no tiene asociación persistida. Por tanto, no hay cierres consolidados afectados en la base revisada. Esta constatación de solo lectura actualiza el estado previo de infraestructura, sin afirmar que la tarea Windows esté registrada/verificada. No se aplicó ninguna migración ni se modificaron asociaciones durante la corrección.

Pruebas de la corrección:
- php tests/planner.php --db: 63 comprobaciones satisfactorias. Nuevos casos: mismo día aunque la hora/fracción sea posterior, 30/10 a las 23:42 -> 100, 21/10 con vencimiento 20/10 -> 50, 01/11 -> 0 para octubre, cambio UTC/Colombia, 23:59:59.9999999 del último día, medianoche exacta del día siguiente, exclusión sin vencimiento, consolidado ponderado y hora original conservada. La ruta compartida de cierre guarda 100 para una tarea completada después de la hora de vencimiento en el mismo día; duplicados/fallos/concurrencia siguen pasando. Un cierre sintético anterior con 50 se devuelve sin alteraciones con la nueva versión; auditoría de solo lectura lista cierres. El esquema de prueba fue eliminado.
- tests/planner_vista.cjs: Chrome/API sintética satisfactorios con navegador en Asia/Tokyo. Comprueba Fecha límite 30-10-2026 y Finalización 30-10-2026 11:42 pm a partir de UTC; no hay ISO visible en el detalle. Verifica fechas vacías/inválidas, orden cronológico, XSS, filtros, indicadores, detalle, errores, confirmación/cancelación y móvil. La preparación de HTML de prueba tolera espacios del formateador PHP existente.
- php tests/planner_octubre.php --live: Graph real, grupo y plan llamados OCTUBRE 2026, empleado local Cristian Giovanny Arciniegas Portilla con Object ID ya vinculado. Siete tareas asignadas; siete finalizadas el mismo día de vencimiento colombiano y siete con nota 100. Cumplimiento individual recalculado: 100%. Ejemplo verificado: vencimiento 30/10/2026 a las 05:00 Colombia y finalización 30/10/2026 a las 23:42:08 -> 100. Las otras seis entregas ocurrieron el 29, 28, 26, 23, 22 y 19 de octubre, respectivamente, en sus mismos días de vencimiento. No se guardan identidades, asociaciones ni resultados en esta validación; no se asigna año a grupos ambiguos.
- php tests/planner_historicos.php --live: cero cierres revisados, históricos conservados, sin modificaciones. No depende del estado actual de Graph para auditar cierres guardados.
- Sintaxis PHP/JavaScript correcta y git diff --check sin errores de espacios. Integraciones HU-01/HU-02 y cambios previos del usuario conservados.

Archivos de la corrección: controller/PlannerService.php, models/Planner.php, view/MntMicrosoft365/cumplimiento.js, tests/planner.php, tests/planner_vista.cjs; nuevos tests/planner_octubre.php y tests/planner_historicos.php; PLAN.md y STRUCTURE.md actualizados. El despliegue/verificación del Programador y las asociaciones mensuales reales siguen siendo pendientes de la HU original; no forman parte de esta corrección de puntuación.

Commit correctivo propuesto: fix(planner): evaluar puntualidad por día colombiano y formatear fechas del detalle

### Corrección HU-03: asociación inequívoca del período del plan (2026-11-17)

Problema corregido: validarPlan comprobaba pertenencia grupo/plan, pero no contrastaba el título con año/mes. consultar también podía ignorar el plan seleccionado cuando existía otra asociación guardada. Ahora guardar y consultar usan la misma validación backend del período; una confirmación administrativa nunca omite una incompatibilidad inequívoca.

Implementación:
- controller/PlannerService.php: periodoDelPlan() identifica meses completos/abreviados en español e inglés, años explícitos y formatos mensuales numéricos YYYY-MM/MM-YYYY. Rechaza meses/años incompatibles y evita mezclar parejas de meses/años distintos o usar un año incidental para omitir la pareja explícita. La ausencia de un mes/año único se considera ambigua. No se consulta createdDateTime ni se infiere el año desde el grupo.
- validarPlan(grupo, plan, periodo) conserva las lecturas Graph existentes, verifica nombre/período y consulta el uso previo del Plan ID en el modelo. asociar() coordina la confirmación para planes ambiguos y su motivo (15–2000 caracteres) antes de pedir la escritura. consultar() aplica las mismas comprobaciones antes de solicitar tareas; una selección diferente de la asociación guardada no se ignora. Un cierre cuyo nombre conservado contradiga el período se rechaza sin cambiarlo y sin consultar Graph; los cierres válidos siguen devolviéndose desde PostgreSQL.
- models/Planner.php: verificarPlanDisponible() detecta uso del Plan ID en otro período, con mensaje que indica mes/año; confirmacionPeriodo() exige una decisión para ese período, grupo, Plan ID y título exacto. asociar() conserva las asociaciones existentes y guarda altas/decisiones en una transacción con bloqueo breve de planner_periodos y lock_timeout de 5 s, sin HTTP bajo bloqueo. La restricción UNIQUE(plan_id) permanece como defensa final; SQLSTATE 23505 se convierte en un mensaje local comprensible, sin SQL remoto.
- La decisión ambigua se guarda en la tabla existente planner_revisiones: autorizado_por y creado_en, motivo y evidencia JSONB con tipo validacion_periodo_plan, período, IDs y nombres originales de Graph. Guardar asociación y revisión es atómico; repetir una confirmación ya guardada no duplica la revisión ni actualiza asociación/resultados. Una asociación ambigua anterior necesita esta decisión explícita antes de consultar; la confirmación puede agregarse como revisión sin reemplazar la asociación.
- controller/planner.php: mantiene sesión, permiso administrativo, POST/CSRF y JSON limpio. Las respuestas de ambigüedad son HTTP 409 con code confirmacion_periodo_requerida y solo los datos necesarios del plan. Los rechazos inequívocos no ofrecen un código de confirmación que permita omitirlos.
- view/MntMicrosoft365/cumplimiento.js: SweetAlert2 informa conflictos mensuales/Plan ID utilizado. Para una consulta previa ambigua, solicita un motivo y avisa que Validar y guardar asociación registrará la decisión; solo después reintenta la consulta. Cancelar no guarda ni muestra tareas. El mismo flujo de motivo se aplica al botón Validar asociación. El backend sigue siendo la autoridad, aunque el navegador envíe IDs o confirmaciones manipulados.
- asociaciones() en el modelo permite inspeccionar asociaciones previas sin modificarlas. No se añaden tablas, columnas ni migraciones. Se mantienen CurlController/HU-01, HU-02 y la regla de puntuación por día colombiano sin cambios.

Datos operativos encontrados y preservados:
- Existe una asociación abierta de NOVIEMBRE 2026 con grupo/plan llamados OCTUBRE 2026. No se actualizó ni eliminó. Sus consultas y el cierre automático quedan bloqueados por la incompatibilidad del nombre con noviembre.
- El Plan ID sigue ocupado por esa asociación, por lo que tampoco se permite reutilizarlo en octubre mientras exista el conflicto. Su regularización debe solicitarse y autorizarse por separado, documentar el motivo, las identidades y valores previos, y respetar las protecciones de la base. Esta corrección no implementa ni ejecuta una sustitución automática.
- La inspección histórica confirma cero períodos cerrados. No se cambiaron resultados ni evidencias históricas; no se ejecutó una migración ni una nueva asociación productiva.

Pruebas y resultados:
- php tests/planner.php --db: 73 comprobaciones satisfactorias. Conserva reglas de puntuación/fechas/cierre, idempotencia, fallos, concurrencia e históricos. Añade rechazo de Plan ID reutilizado sin crear período parcial, confirmación obligatoria de plan ambiguo, registro de autor/motivo/período/evidencia, idempotencia de la decisión y rechazo de reutilizar una decisión con otro título. Se usa exclusivamente un esquema desechable que se elimina al terminar.
- Nuevo tests/planner_asociacion.php: 37 verificaciones satisfactorias; reconocimiento de nombres españoles/ingleses, abreviados y numéricos, nombres sin año, múltiples períodos, año incidental y parejas incompatibles. Incluye 18 escenarios del controlador real con Graph/modelo simulados: OCTUBRE 2026/octubre permitido; OCTUBRE 2026/noviembre rechazado al consultar y asociar; Plan ID ocupado; ambigüedad con/sin confirmación/motivo; confirmación existente; histórico válido sin Graph y mal rotulado rechazado; sesión, permiso, POST, CSRF y errores Graph saneados. Sin escrituras productivas.
- tests/planner_vista.cjs: Chrome/API sintética satisfactorios. SweetAlert2 por conflicto, limpieza de filas del período anterior, cancelación de consulta ambigua sin guardar, validación de motivo mínimo y envío de período/IDs/motivo/confirmación antes de reintentar. Conserva formato de fechas, zona Colombia desde navegador en Tokio, ordenación, XSS, filtros, indicadores, detalle y móvil.
- php tests/planner_integracion.php --live: Apache/Graph reales. 90 grupos y 151 empleados; se verifica el plan real OCTUBRE 2026. Consultar noviembre devuelve 409; asociarlo a noviembre con confirmar_periodo=1 y motivo también devuelve 409. Consultar octubre informa 409 porque el Plan ID ya está usado por noviembre. Las asociaciones antes/después son idénticas; cero escrituras productivas. No se obtienen tareas para esos períodos rechazados. El script deja de usar planes arbitrarios como si fueran junio y elimina su sesión temporal.
- php tests/planner_historicos.php --live: cero cierres revisados, históricos conservados. El diagnóstico tests/planner_octubre.php usa ahora la firma con período de validarPlan; con la asociación incompatible actual quedará correctamente bloqueado hasta una regularización autorizada, sin omitir la defensa de uso único.
- Sintaxis PHP/JavaScript y git diff --check correctos. No se modificaron funciones de transporte Graph, controller/microsoft365.php ni las reglas de cálculo durante esta corrección.

Archivos de esta corrección: controller/PlannerService.php, controller/planner.php, models/Planner.php, view/MntMicrosoft365/cumplimiento.js, tests/planner.php, tests/planner_vista.cjs, tests/planner_integracion.php y tests/planner_octubre.php; nuevo tests/planner_asociacion.php; PLAN.md/STRUCTURE.md actualizados.

Commit propuesto: fix(planner): validar período del plan y registrar decisiones administrativas ambiguas

### Ajuste de interfaz HU-03: empleados múltiples y detalle separado (2026-11-17)

- view/MntMicrosoft365/cumplimiento.php: Empleado admite selección múltiple con Select2 y opción Todos. Consultar grupos Microsoft 365 se ubica primero, junto a Consultar, fuera del desplegable de asociación. Consultar comienza deshabilitado y se habilita tras una carga correcta de grupos.
- view/MntMicrosoft365/cumplimiento.js: filtra tabla, indicadores y excepciones por varios empleados. Todos es excluyente; quitar todas las selecciones también muestra todos. Mantiene la fórmula ponderada y la visibilidad de excepciones sin empleado. La carga de grupos fallida no habilita Consultar; durante la consulta de planes se bloquea temporalmente para evitar peticiones simultáneas con datos incompletos.
- El detalle elimina únicamente la columna visible Object ID, conserva Fecha límite y presenta Fecha de finalización dd-mm-yyyy y Hora de finalización hh:mm am/pm en columnas independientes, siempre en America/Bogota. Las fechas y Object ID originales permanecen en los datos recibidos/auditoría; no se modifican backend ni registros. El listado de excepciones conserva su Object ID, al no formar parte del cambio solicitado en el detalle.
- tests/planner_vista.cjs: Chrome/API sintética satisfactorios. Verifica orden de botones, bloqueo inicial y tras fallo de grupos, habilitación tras éxito, selección múltiple con totales ponderados, opción Todos y selección individual mediante Select2 real, separación fecha/hora desde UTC con navegador en Tokio, ausencia de Object ID en detalle, valores sin fecha, ordenación, errores, confirmación administrativa y móvil. Sintaxis PHP/JavaScript y git diff --check correctos.
- Alcance: únicamente vista, JavaScript, prueba existente y documentación. Sin cambios de SQL, asociaciones, histórico, validación de períodos, puntuación, Graph, proceso programado ni HU-01/HU-02.
