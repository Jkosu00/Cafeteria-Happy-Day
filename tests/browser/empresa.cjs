const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { randomUUID } = require('node:crypto');
const { chromium } = require(process.env.HAPPY_DAY_PLAYWRIGHT || 'playwright');

const base = process.env.HAPPY_DAY_BROWSER_URL;
const accounts = JSON.parse(fs.readFileSync(process.env.HAPPY_DAY_ACCESS_FILE, 'utf8'));
const output = process.env.HAPPY_DAY_SCREENSHOTS;
fs.mkdirSync(output, { recursive: true });

const profile = {
    owner: ['01-administracion', 'Resumen del negocio', '/periodos'],
    stock: ['02-recepcion-y-cocina', 'Trabajo de hoy', '/mostrador'],
    cashier: ['03-caja', 'Mi turno', '/inventario/catalogo'],
    accounting: ['04-contabilidad', 'Pendientes de conciliación', '/mostrador/configuracion'],
    engineering: ['05-analisis', 'Decisiones de inversión', '/periodos'],
    reviewer: ['06-revision', 'Expediente de defensa', '/inversion'],
};
const pairs = {};
const refs = {};

async function login(browser, role, screenshot = true) {
    const context = await browser.newContext({ viewport: { width: 1440, height: 960 }, locale: 'es-SV' });
    const page = await context.newPage();
    const [name, heading, denied] = profile[role];
    await page.goto(base + '/login');
    await page.getByLabel('Correo electrónico').fill(accounts[role].correo);
    await page.getByLabel('Contraseña', { exact: true }).fill(accounts[role]['contraseña']);
    await page.getByRole('button', { name: /Entrar/ }).click();
    await page.locator('h1', { hasText: heading }).waitFor();
    const root = new URL(page.url()).pathname.match(/^\/casos\/\d+/)[0];
    const error = await page.request.get(base + root + denied);
    assert.equal(error.status(), 403, role + ' recibe el rechazo del servidor');
    assert.equal(await page.getByRole('button', { name: 'Cambiar espacio' }).count(), 0);
    if (screenshot) await page.screenshot({ path: path.join(output, name + '.png') });
    return { page, root, context };
}

async function go(user, url, expected) {
    const response = await user.page.goto(base + user.root + url);
    assert.equal(response.status(), 200, url);
    if (expected) assert.match(await user.page.locator('main').innerText(), expected);
}

async function send(user, url, data, { method = 'POST', status = 302 } = {}) {
    const token = await user.page.locator('input[name="_token"]').first().inputValue();
    const response = await user.page.request.fetch(base + user.root + url, {
        method, form: { _token: token, ...data }, maxRedirects: 0,
        headers: { 'X-CSRF-TOKEN': token, Referer: user.page.url(), Accept: 'application/json' },
    });
    assert.equal(response.status(), status, url + ' → ' + (response.status() === status ? '' : (await response.text()).slice(0, 650)));
    return response.headers().location;
}

async function upload(user, title, kind, text) {
    await go(user, '/evidencias');
    const token = await user.page.locator('input[name="_token"]').first().inputValue();
    const upload = await user.page.request.post(base + user.root + '/evidencias', {
        multipart: { _token: token, title, kind, origin: 'Copia independiente de defensa', locator: title, document_date: refs.day,
            file: { name: 'respaldo.txt', mimeType: 'text/plain', buffer: Buffer.from(text) } },
        headers: { 'X-CSRF-TOKEN': token, Referer: user.page.url(), Accept: 'application/json' }, maxRedirects: 0,
    });
    assert.equal(upload.status(), 302, (await upload.text()).slice(0, 450));
    await go(user, '/evidencias');
    return (await user.page.getByRole('row', {name:new RegExp(title)}).first().innerText()).match(/#(\d+)/)[1];
}

async function run() {
    const browser = await chromium.launch({ executablePath: process.env.HAPPY_DAY_BROWSER_EXE, headless: true });
    try {
        for (const role of Object.keys(profile)) pairs[role] = await login(browser, role);
        const { owner, stock, cashier, accounting, engineering, reviewer } = pairs;
        const key = randomUUID();
        await go(owner, '/inventario', /Pedidos por recibir/);
        await owner.page.getByText('Preparar pedido', { exact: true }).click();
        const orderForm = owner.page.locator('form[action$="/inventario/pedidos"]');
        refs.day = await orderForm.locator('input[name="expected_on"]').inputValue();
        await go(accounting, '/periodos', /Abrir un periodo/);
        const month = refs.day.slice(0,7);
        if (await accounting.page.getByRole('link', { name: /revisión/i }).count() === 0) {
            await accounting.page.getByLabel('Mes contable').fill(month);
            await accounting.page.getByRole('button', { name: 'Abrir periodo' }).click();
            await accounting.page.getByText('Periodo abierto.', { exact: true }).waitFor();
            refs.period = accounting.page.url().split('/').at(-1);
        } else {
            refs.period = (await accounting.page.getByRole('link', { name: /revisión/i }).first().getAttribute('href')).split('/').at(-1);
        }
        const muslo = await orderForm.locator('select[name="lines[0][item]"]').getByRole('option', { name: /Muslo de pollo/ }).getAttribute('value');
        const bebida = await orderForm.locator('select[name="lines[0][item]"]').getByRole('option', { name: /Bebida para combo/ }).getAttribute('value');
        const supplier = await orderForm.locator('select[name="supplier"]').getByRole('option', { name: 'Despensa La Oriental' }).getAttribute('value');
        await orderForm.locator('[name="supplier"]').selectOption(supplier);
        await orderForm.locator('[name="lines[0][item]"]').selectOption(muslo);
        await orderForm.locator('[name="lines[0][quantity]"]').fill('12');
        await orderForm.locator('[name="lines[0][price]"]').fill('1.00');
        await orderForm.getByText('Agregar más artículos al pedido', { exact: true }).click();
        await orderForm.locator('[name="lines[1][item]"]').selectOption(bebida);
        await orderForm.locator('[name="lines[1][quantity]"]').fill('6');
        await orderForm.locator('[name="lines[1][price]"]').fill('0.50');
        await orderForm.getByRole('button', { name: 'Guardar pedido' }).click();
        await owner.page.waitForURL(/\/inventario\/pedidos\/\d+$/);
        refs.order = owner.page.url().split('/').at(-1);
        const orderUrl = '/inventario/pedidos/' + refs.order;
        const forbidden = await stock.page.request.post(base + stock.root + orderUrl + '/autorizar', {
            form: { _token: await stock.page.locator('input[name="_token"]').first().inputValue() },
        });
        assert.equal(forbidden.status(), 403);
        await owner.page.getByRole('button', { name: 'Autorizar pedido' }).click();
        await owner.page.getByText('Pedido autorizado para recibir.', { exact: true }).waitFor();

        await go(stock, orderUrl, /Recibir compra/);
        await stock.page.locator('select[name="location"]').selectOption({ label: 'Congelador actual' });
        await stock.page.locator('[name="lines[0][accepted]"]').fill('10');
        await stock.page.locator('[name="lines[0][rejected]"]').fill('2');
        await stock.page.locator('[name="lines[0][reason]"]').fill('Dos unidades pendientes de reposición');
        await stock.page.locator('[name="lines[0][external_lot]"]').fill('HD-LOTE-MUSLO');
        await stock.page.locator('[name="lines[2][accepted]"]').fill('6');
        await stock.page.locator('[name="lines[2][external_lot]"]').fill('HD-LOTE-BEBIDA');
        await stock.page.getByRole('button', { name: 'Guardar recepción' }).click();
        await stock.page.getByText('Entrega registrada. Revisa las cantidades pendientes.', { exact: true }).waitFor();
        assert.match(await stock.page.locator('main').innerText(), /Recepción parcial/);
        assert.doesNotMatch(await stock.page.locator('main').innerText(), /Precio USD/);
        refs.receipt = (await stock.page.getByRole('heading', { name: /Recepción #/ }).first().innerText()).match(/#(\d+)/)[1];
        refs.lot = (await stock.page.getByRole('link', { name: /Ver partida/ }).first().getAttribute('href')).split('/').at(-1);
        await stock.page.screenshot({ path: path.join(output, '07-recepcion-parcial.png') });
        await go(stock, '/inventario/historial/partidas?q=HD-LOTE-MUSLO&status=available', /HD-LOTE-MUSLO/);
        await go(stock, '/inventario', /Trabajo de hoy/);
        await stock.page.getByText('Empezar preparación', { exact: true }).click();
        const prepForm = stock.page.locator('form[action$="/inventario/preparaciones"]');
        await prepForm.getByLabel('Nombre de la tanda').fill('Tanda de pollo para la defensa');
        await prepForm.locator('[name="output"]').selectOption({ label: 'Porción de pollo frito' });
        await prepForm.locator('[name="location"]').selectOption({ label: 'Exhibición y servicio' });
        await prepForm.locator('[name="ingredients[0][item]"]').selectOption({ label: 'Muslo de pollo · unidad' });
        await prepForm.locator('[name="ingredients[0][quantity]"]').fill('8');
        await prepForm.locator('[name="ingredients[0][lot]"]').selectOption(refs.lot);
        await prepForm.getByRole('button', { name: 'Confirmar insumos' }).click();
        await stock.page.getByText('Preparación iniciada. Registra el rendimiento al terminar.', { exact: true }).waitFor();
        const prep = await stock.page.getByRole('link', { name: 'Tanda de pollo para la defensa' }).getAttribute('href');
        refs.preparation = prep.split('/').at(-1);
        await stock.page.getByLabel('Porciones útiles', { exact: true }).fill('8');
        await stock.page.getByRole('button', { name: 'Lista para servir' }).click();
        await stock.page.getByText('Rendimiento guardado.', { exact: true }).waitFor();
        await go(stock, '/inventario/preparaciones/' + refs.preparation, /Porciones útiles 8/);
        await go(stock, '/inventario/partidas/' + refs.lot);
        await send(stock, '/inventario/partidas/' + refs.lot + '/waste', { key:randomUUID(), quantity:'1', stage:'storage', reason:'Merma de almacenamiento registrada para la defensa' });

        const invoiceEvidence = await upload(accounting, 'Factura externa HD-DEF-001','invoice','EJEMPLO DE DEFENSA\nMuslos USD 10.00 y bebidas USD 3.00. Total USD 13.00.');
        refs.invoiceEvidence = invoiceEvidence;
        await go(accounting, orderUrl, /Vincular factura externa/);
        await send(accounting,'/inventario/recepciones/' + refs.receipt + '/factura',
            { folio:'HD-DEF-001', total:'13.00', on:refs.day, due_on:refs.day, evidence:invoiceEvidence });
        await go(accounting, orderUrl, /Factura HD-DEF-001.*13.00/);

        await cashier.page.getByLabel('Fondo contado USD').fill('20.00');
        await cashier.page.getByRole('button', { name:'Abrir turno' }).click();
        await cashier.page.locator('h1', { hasText:'Vender' }).waitFor();
        const checkout = cashier.page.locator('[data-pos-form]');
        refs.shift = await checkout.locator('input[name="shift"]').inputValue();
        const combo = cashier.page.getByRole('button', { name: /Combo estudiantil pollo frito con bebida/ });
        const comboId = await combo.getAttribute('data-item');
        const comboVersion = await combo.getAttribute('data-version');
        await combo.click();
        await checkout.getByText('Distribuir pago o registrar crédito').click();
        await checkout.locator('[data-pos-tender="cash"]').fill('1.00');
        await checkout.locator('[data-pos-tender="card"]').fill('1.00');
        await checkout.locator('[data-pos-tender="transfer"]').fill('1.00');
        await checkout.getByLabel('Efectivo entregado USD').fill('2.00');
        assert.match(await checkout.locator('[data-pos-change]').innerText(), /1.00/);
        const saleKey = await checkout.locator('input[name="key"]').inputValue();
        await checkout.getByRole('button',{name:'Cobrar'}).click();
        await cashier.page.waitForURL(/\/mostrador\/ventas\/\d+$/);
        refs.sale = cashier.page.url().split('/').at(-1);
        const ticket = '/mostrador/ventas/' + refs.sale;
        const legend = 'Simulación académica · sin validez fiscal';
        await cashier.page.getByText(legend, { exact: true }).first().waitFor();
        const retry = { shift:refs.shift, key:saleKey, 'lines[0][item]':comboId,'lines[0][version]':comboVersion,'lines[0][quantity]':'1',
            'payments[0][method]':'cash','payments[0][applied]':'1.00','payments[0][received]':'2.00','payments[1][method]':'card','payments[1][applied]':'1.00','payments[2][method]':'transfer','payments[2][applied]':'1.00' };
        assert.match(await send(cashier,'/mostrador/cobrar',retry), new RegExp(ticket + '$'));
        for (const thermal of ['', '?thermal=1']) {
            const print = await cashier.page.request.get(base + cashier.root + ticket + '/pdf' + thermal);
            assert.equal(print.status(),200);
            assert.equal((await print.body()).subarray(0,5).toString(),'%PDF-');
        }
        const download = await cashier.page.getByRole('link',{name:'Descargar datos académicos'}).getAttribute('href');
        const json = await (await cashier.page.request.get(download)).json();
        assert.equal(json.notice,legend);
        assert.equal(json.academic.totals.total,300);
        refs.receiptId = json.identifier;
        await cashier.page.screenshot({path:path.join(output,'08-venta-comprobante.png')});
        await go(cashier, '/mostrador');
        await cashier.page.getByLabel('Efectivo contado USD').fill('20.50');
        await cashier.page.getByLabel('Tarjeta verificada USD').fill('1.00');
        await cashier.page.getByLabel('Transferencia verificada USD').fill('1.00');
        await cashier.page.getByLabel('Comentario').fill('Diferencia de cincuenta centavos para revisión');
        await cashier.page.getByRole('button',{name:'Enviar conteo'}).click();
        await cashier.page.getByText('El último conteo requiere revisión de gerencia.').waitFor();

        await go(owner, '/mostrador/resumen', /Revisión de diferencia/);
        await owner.page.getByLabel('Motivo de aprobación').fill('Conteo y comprobantes cotejados en defensa');
        await owner.page.getByRole('button',{name:'Aprobar diferencia'}).click();
        await owner.page.getByText('Cierre revisado y aprobado.').waitFor();
        await go(stock, '/inventario');
        await stock.page.getByText('Conciliar y cerrar tanda',{exact:true}).click();
        await stock.page.getByLabel('Porciones que permanecen aptas').fill('6');
        await stock.page.getByLabel('Porciones que salen ahora').fill('1');
        await stock.page.getByLabel('Observación y destino').fill('Descarte de una porción en exhibición');
        await stock.page.getByRole('button',{name:'Registrar cierre de tanda'}).click();
        await stock.page.getByText('Tanda conciliada y cierre guardado.').waitFor();

        const bank = await upload(accounting,'Cotejo bancario de la venta','book','EJEMPLO DE DEFENSA\nTarjeta USD 1.00, transferencia USD 1.00.');
        await go(accounting,'/conciliaciones',/Pendientes de conciliación/);
        for (const [method, observed] of [['cash','20.50'],['card','1.00'],['transfer','1.00']]) {
            await send(accounting,'/mostrador/turnos/' + refs.shift + '/conciliar',
                { method, observed, evidence:bank, note:'Revisión independiente del medio de pago' });
        }
        await go(accounting,'/conciliaciones',/Diferencia por resolver/);
        await accounting.page.screenshot({path:path.join(output,'09-conciliacion.png')});
        await go(accounting,ticket,/Ver asiento/);
        refs.entry=(await accounting.page.getByRole('link',{name:'Ver asiento',exact:true}).getAttribute('href')).split('/').at(-1);
        await go(accounting,'/asientos/' + refs.entry,/Venta de mostrador/);
        await go(accounting,'/periodos/' + refs.period + '/mayor',/Venta de mostrador/);

        await go(engineering,'/inversion',/Almacenamiento/);
        assert.match(await engineering.page.locator('main').innerText(),/Exhibición/);
        assert.match(await engineering.page.locator('main').innerText(),/Tanda de pollo para la defensa/);
        const runResult=await send(engineering,'/inversion/corridas',{name:'Defensa · alternativa del congelador',
            rate:'12',rate_basis:'real',years:'5',perspective:'economic'});
        refs.run=runResult.split('/').at(-1);
        await go(engineering,'/comparar/' + refs.run,/VPN/);
        await send(engineering,'/corridas/' + refs.run + '/informes',{state:'preliminary',audience:'defense'});
        const memory = await upload(reviewer,'Memoria independiente R','manual',
            'VPN de la referencia R. Inversión incremental cero y cinco flujos netos de cero a una tasa de 12 %. Resultado USD 0.00.');
        refs.memory = memory;
        await go(reviewer,'/informes?run=' + refs.run,/Verificación cruzada/);
        await send(reviewer,'/corridas/' + refs.run + '/controles',{alternative:'R',indicator:'vpn',manual:'0',
            evidence_id:memory,procedure:'VPN = -0 + suma de cinco flujos de cero descontados al 12 %. Resultado independiente USD 0.00.'});
        await go(reviewer,'/informes?run=' + refs.run,/Cumple Anexo/);
        await reviewer.page.screenshot({path:path.join(output,'10-revision-independiente.png')});
        await go(owner,'/comparar/' + refs.run,/Recomendación de inversión/);
        await send(owner,'/comparar/' + refs.run + '/aprobar',{
            alternative:'C',decision:'hold',reason:'Faltan mediciones de capacidad, merma y cotización documentada' });
        await go(owner,'/comparar/' + refs.run,/En espera/);

        await cashier.page.setViewportSize({width:390,height:844});
        await go(cashier,'/mostrador',/Mi turno/);
        assert.equal(await cashier.page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true);
        await cashier.page.getByRole('button',{name:'Menú',exact:true}).click();
        await cashier.page.getByRole('navigation').getByRole('link',{name:'Mostrador'}).waitFor();
        await cashier.page.keyboard.press('Tab');
        await cashier.page.screenshot({path:path.join(output,'11-caja-movil.png')});
        fs.writeFileSync(path.join(output,'referencias.json'), JSON.stringify(refs,null,2));
        console.log(JSON.stringify({verificado:Object.keys(profile),refs}));
    } finally {
        await browser.close();
    }
}
run().catch((error) => { console.error(error.message); process.exitCode=1; });

