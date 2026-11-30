/* Chrome y API simulada; requiere Playwright en NODE_PATH. No consulta PostgreSQL. */
const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');

(async () => {
    const browser = await chromium.launch({ channel: 'chrome', headless: true });
    try {
        const page = await browser.newPage({ viewport: { width: 1600, height: 1000 } });
        const errors = [];
        page.on('pageerror', e => errors.push(e.message));
        const base = { empleado: 'Empleado prueba', documento: '123', fecha: '2026-11-05',
            entrada: '08:00', fecha_salida: '2026-11-05', salida: '16:00', horas_ordinarias: '08:00',
            ubicacion: 'Oficina', segmentos: 0, resumen_conceptos: [], clasificacion_completa: false };
        const rows = ['PENDIENTE_LIQUIDACION', 'APROBADO', 'LIQUIDADO', 'NO_LIQUIDADA', 'BORRADOR']
            .map((estado, i) => ({ ...base, jornada_id: i + 1, estado_codigo: estado, estado_nombre: estado }));
        let failure = false;
        let unauthorized = false;
        const requests = [];
        const scripts = ['jquery/jquery.min.js', 'bootstrap/js/bootstrap.bundle.min.js',
            'datatables/jquery.dataTables.min.js', 'datatables-bs4/js/dataTables.bootstrap4.min.js',
            'datatables-responsive/js/dataTables.responsive.min.js', 'datatables-responsive/js/responsive.bootstrap4.min.js',
            'daterangepicker/moment.min.js', 'daterangepicker/daterangepicker.js',
            'select2/js/select2.full.min.js', 'sweetalert2/sweetalert2.min.js']
            .map(file => '<script src="/public/plugins/' + file + '"></script>').join('\n');
        const styles = ['css/adminlte.min.css', 'datatables-bs4/css/dataTables.bootstrap4.min.css',
            'datatables-responsive/css/responsive.bootstrap4.min.css', 'select2/css/select2.min.css',
            'sweetalert2/sweetalert2.min.css'].map(file => '<link rel="stylesheet" href="/public/plugins/' + file + '">').join('');
        const html = fs.readFileSync(path.join(root, 'view/MntJornadas/liquidacion.php'), 'utf8')
            .replace(/<\?php\s+require_once\("\.\.\/MainJS\/JS.php"\);\s*\?>/, scripts)
            .replace(/<\?php[\s\S]*?\?>/g, '')
            .replace('<html lang="es">', '<html lang="es"><head><meta charset="utf-8">' + styles);
        await page.route('http://liquidacion.test/**', async route => {
            const url = new URL(route.request().url());
            const op = url.searchParams.get('op');
            const json = (data, status = 200) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(data) });
            if (url.pathname === '/controller/jornada_contable.php') {
                if (op === 'contextoLiquidacion') return unauthorized
                    ? json({ success: false, message: 'Acceso denegado' }, 403)
                    : json({ success: true, data: { empleado: 'Contabilidad' } });
                if (op === 'listarEmpleados') return json({ success: true, data: [] });
                if (op === 'listarLiquidacion') return json({ success: true, data: rows });
                if (op === 'marcarNoLiquidada') {
                    requests.push({ method: route.request().method(), body: Object.fromEntries(new URLSearchParams(route.request().postData())) });
                    if (failure) return json({ success: false, message: 'La jornada pertenece al período de un lote cerrado.' }, 409);
                    rows[0].estado_codigo = rows[0].estado_nombre = 'NO_LIQUIDADA';
                    return json({ success: true, message: 'La jornada quedó como no liquidada. En el borrador pulse Validar de nuevo.' });
                }
                throw new Error('Operación inesperada: ' + op);
            }
            if (url.pathname === '/view/MntJornadas/liquidacion.php') return route.fulfill({ contentType: 'text/html', body: html });
            const file = path.join(root, decodeURIComponent(url.pathname));
            if (fs.existsSync(file) && fs.statSync(file).isFile()) return route.fulfill({ path: file });
            return route.fulfill({ status: 404, body: '' });
        });
        await page.goto('http://liquidacion.test/view/MntJornadas/liquidacion.php');
        await page.waitForFunction(() => lcAutorizado && tablaLiquidacion && tablaLiquidacion.rows().count() === 5);
        await page.evaluate(() => $('#csrf_token').val('token-prueba'));
        assert.equal(await page.locator('.btn-no-liquidada').count(), 1);
        assert.equal(await page.locator('.lc-seleccionar').count(), 3);
        const open = async () => {
            await page.locator('#tabla-liquidacion .dropdown-toggle').click();
            await page.locator('.btn-no-liquidada').click();
            await page.locator('.swal2-textarea').waitFor();
        };
        await open();
        await page.locator('.swal2-cancel').click();
        await page.waitForFunction(() => !lcEnCurso);
        assert.equal(requests.length, 0);
        await page.setViewportSize({ width: 390, height: 844 });
        await page.evaluate(() => tablaLiquidacion.columns.adjust().responsive.recalc());
        await open();
        await page.locator('.swal2-confirm').click();
        await page.locator('.swal2-validation-message').waitFor({ state: 'visible' });
        assert.equal(requests.length, 0);
        failure = true;
        await page.locator('.swal2-textarea').fill('No corresponde liquidar');
        await page.locator('.swal2-confirm').click();
        await page.locator('.swal2-title', { hasText: 'No se pudo cambiar el estado' }).waitFor();
        assert.match(await page.locator('.swal2-html-container').textContent(), /lote cerrado/);
        await page.locator('.swal2-confirm').click();
        await page.waitForFunction(() => !lcEnCurso);
        assert.equal(await page.locator('.btn-no-liquidada').count(), 1);
        failure = false;
        await page.locator('.swal2-container').waitFor({ state: 'detached' });
        await page.locator('.lc-seleccionar[data-id="1"]').check();
        await open();
        await page.locator('.swal2-textarea').fill('  No corresponde al pago  ');
        await page.locator('.swal2-confirm').click();
        await page.locator('.swal2-title', { hasText: 'Estado actualizado' }).waitFor();
        await page.locator('.swal2-confirm').click();
        await page.waitForFunction(() => !lcEnCurso && document.querySelectorAll('.btn-no-liquidada').length === 0);
        assert.deepEqual(requests[1], { method: 'POST', body: { csrf_token: 'token-prueba', jornada_id: '1', motivo: 'No corresponde al pago' } });
        assert.equal(await page.locator('#conteo-liquidacion').textContent(), '0 seleccionadas');
        assert.equal(await page.locator('.lc-seleccionar').count(), 2);
        await page.locator('#estado_jornada').selectOption('NO_LIQUIDADA');
        await page.waitForFunction(() => tablaLiquidacion.rows().count() === 2);
        assert.equal(await page.locator('#tabla-liquidacion tbody .badge-secondary', { hasText: 'No aplica' }).count(), 2);
        await page.locator('#estado_jornada').selectOption('');
        await page.locator('#estado_liquidacion').selectOption('PENDIENTE');
        await page.waitForFunction(() => tablaLiquidacion.rows().count() === 3);
        await page.locator('#estado_liquidacion').selectOption('NO_APLICA');
        await page.waitForFunction(() => tablaLiquidacion.rows().count() === 2);
        await page.setViewportSize({ width: 390, height: 844 });
        await page.evaluate(() => tablaLiquidacion.columns.adjust().responsive.recalc());
        assert.equal(await page.locator('#btn-liquidar-seleccionadas').isDisabled(), true);
        assert.deepEqual(errors, []);
        console.log('OK: acciones por estado, cancelar, motivo obligatorio, conflicto, POST/CSRF, éxito, selección y filtros');
        unauthorized = true;
        await page.reload();
        await page.waitForFunction(() => document.querySelector('#texto-contexto').textContent === 'Acceso denegado');
        assert.equal(await page.locator('#btn-consultar').isDisabled(), true);
        assert.equal(requests.length, 2);
        console.log('OK: acceso denegado mantiene las acciones deshabilitadas');
    } finally {
        await browser.close();
    }
})().catch(e => { console.error(e); process.exit(1); });
