const { chromium } = require(process.env.HAPPY_DAY_PLAYWRIGHT || 'playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');
const { randomUUID } = require('node:crypto');

(async () => {
    const base = process.env.HAPPY_DAY_BROWSER_URL || 'http://127.0.0.1:8766';
    const output = process.env.HAPPY_DAY_SCREENSHOTS;
    if (output) await fs.mkdir(output,{recursive:true});
    const browser = await chromium.launch({executablePath:process.env.HAPPY_DAY_BROWSER_EXE});
    try {
        const context = await browser.newContext({viewport:{width:1440,height:1000},reducedMotion:'reduce'});
        const page = await context.newPage();
        page.setDefaultTimeout(12000);
        const errors = [], network = [], samples = [];
        page.on('pageerror',error=>errors.push(error.message));
        page.on('request',request=>{if(/^https?:/.test(request.url()) && new URL(request.url()).origin!==base) network.push(request.url());});
        const shot=async name=>{if(output) await page.screenshot({path:path.join(output,name+'.png')});};
        await page.goto(base+'/login');
        await page.getByLabel('Correo electrónico').fill(process.env.HAPPY_DAY_BROWSER_EMAIL || 'demo@happyday.local');
        await page.getByLabel('Contraseña').fill(process.env.HAPPY_DAY_BROWSER_PASSWORD || 'HappyDay-2026!');
        await page.getByRole('button',{name:'Entrar',exact:true}).click();
        await page.waitForURL(/\/casos\/\d+$/);
        const home=page.url();
        await page.getByRole('link',{name:'Mostrador',exact:true}).click();
        await page.getByLabel('Fondo contado USD').fill('20');
        await page.getByRole('button',{name:'Abrir turno'}).click();
        await page.getByRole('heading',{name:'Pedido actual'}).waitFor();
        const saleUrl=home+'/mostrador';
        const search=page.getByLabel('Buscar por nombre o código');
        const lookupStart=performance.now();
        await search.fill('COMB');
        await page.getByRole('button',{name:/Combo pollo con bebida/}).click();
        const searchMs=performance.now()-lookupStart;
        await search.clear();
        await page.getByRole('button',{name:'Todo en efectivo'}).click();
        await page.getByLabel('Efectivo entregado USD').fill('10');
        assert.equal(await page.locator('[data-pos-change]').textContent(),'USD 4.35');
        await shot('01-carrito-y-vuelto');
        const posted=page.waitForRequest(request=>request.url().endsWith('/cobrar') && request.method()==='POST');
        const start=performance.now();
        await page.getByRole('button',{name:'Cobrar',exact:true}).click();
        const accepted=await posted;
        await page.getByRole('heading',{name:/^Venta #/}).waitFor();
        samples.push(performance.now()-start);
        await page.getByText('Simulación académica · sin validez fiscal').first().waitFor();
        const ticket=page.url();
        const duplicate=await context.request.post(accepted.url(),{data:accepted.postData(),headers:{'content-type':'application/x-www-form-urlencoded'}});
        assert.equal(duplicate.url(),ticket);
        await shot('02-ticket-academico');
        const pdf=await page.request.get(new URL(await page.getByRole('link',{name:'Descargar PDF',exact:true}).getAttribute('href'),ticket).href);
        const bytes=await pdf.body();
        assert.equal(bytes.subarray(0,5).toString(),'%PDF-');
        if(output) await fs.writeFile(path.join(output,'ticket-academico.pdf'),bytes);

        await page.goto(saleUrl);
        const item=page.getByRole('button',{name:/Bebida fría/});
        await item.click();
        await page.getByText('Distribuir pago o registrar crédito',{exact:true}).click();
        await page.getByLabel('Efectivo USD',{exact:true}).fill('0.50');
        await page.getByLabel('Tarjeta USD',{exact:true}).fill('1');
        const mixed=performance.now();
        await page.getByRole('button',{name:'Cobrar',exact:true}).click();
        await page.getByRole('heading',{name:/^Venta #/}).waitFor();
        samples.push(performance.now()-mixed);
        await page.getByText('Tarjeta · USD 1.00').waitFor();

        for (let i=0;i<10;i++) {
            await page.goto(saleUrl);
            await page.getByRole('button',{name:/Venta de control IVA/}).click();
            await page.getByRole('button',{name:'Todo con tarjeta'}).click();
            const started=performance.now();
            await page.getByRole('button',{name:'Cobrar',exact:true}).click();
            await page.getByRole('heading',{name:/^Venta #/}).waitFor();
            samples.push(performance.now()-started);
        }
        await page.goto(saleUrl);
        await page.getByLabel('Efectivo contado USD').fill('26.15');
        await page.getByLabel('Tarjeta verificada USD').fill('114');
        await page.getByLabel('Transferencia verificada USD').fill('0');
        await page.getByRole('button',{name:'Enviar conteo'}).click();
        await page.getByRole('heading',{name:'Último conteo'}).waitFor();
        await page.getByText(/Cerrado/).first().waitFor();
        await shot('03-cierre-exacto');

        await page.goto(home+'/inventario');
        await page.getByText('Preparar pedido',{exact:true}).click();
        await page.locator('select[name="supplier"]').selectOption({label:'Distribuidor de bebidas de práctica'});
        await page.locator('select[name="lines[0][item]"]').selectOption({label:'Bebida fría · caja'});
        await page.getByLabel('Cantidad',{exact:true}).fill('2');
        await page.getByLabel('Precio por presentación USD').fill('12');
        await page.getByRole('button',{name:'Guardar pedido'}).click();
        await page.getByRole('button',{name:'Autorizar pedido'}).click();
        await page.getByLabel('Aceptado',{exact:true}).first().fill('1');
        await page.getByLabel('Rechazado',{exact:true}).first().fill('1');
        await page.getByLabel('Motivo de rechazo').first().fill('Envase de prueba roto');
        await page.getByRole('button',{name:'Guardar recepción'}).click();
        await page.getByText('Envase de prueba roto',{exact:false}).waitFor();
        await shot('04-recepcion-parcial');
        const peer=process.env.HAPPY_DAY_BROWSER_PEER;
        const sendPair=async (url,build) => {
            const csrf=await page.locator('input[name="_token"]').first().inputValue();
            const other=peer+new URL(url).pathname;
            const headers={'X-CSRF-TOKEN':csrf,Accept:'application/json'};
            const responses=await Promise.all([url,other].map(endpoint=>context.request.post(endpoint,{data:build(),headers,maxRedirects:0})));
            return responses.map(response=>response.status()).sort((a,b)=>a-b);
        };
        let competingReceipts, competingSales;
        if(peer){
            const form=page.locator('form[action$="/recibir"]');
            const endpoint=await form.getAttribute('action');
            const location=Number(await form.locator('select[name="location"]').inputValue());
            const item=Number(await form.locator('input[name="lines[0][item]"]').inputValue());
            const on=await form.locator('[name=on]').inputValue();
            competingReceipts=await sendPair(endpoint,()=>({key:randomUUID(),location,on,lines:[{item,accepted:'1'}]}));
            assert.deepEqual(competingReceipts,[302,409]);
        }
        const traceUrl = await page.getByRole('link',{name:/Ver partida #/}).first().getAttribute('href');
        await page.goto(new URL(traceUrl,page.url()).href);
        await page.getByRole('heading',{name:'Kárdex de la partida'}).waitFor();
        await shot('05-kardex');
        await page.goto(home+'/inventario/que-comprar');
        await page.locator('select[name="item"]').selectOption({label:'Muslos crudos · kg'});
        await page.getByLabel('Consumo diario estimado').fill('4');
        await page.getByLabel('Existencia de seguridad').fill('2');
        await page.getByLabel('Precio por empaque USD').fill('6');
        await page.getByLabel('Origen del consumo y del precio').fill('Caso sintético de tres jornadas');
        await page.getByRole('button',{name:'Calcular sugerencia'}).click();
        await page.getByRole('heading',{name:/Muslos crudos ·/}).waitFor();
        await shot('06-que-comprar');

        await page.setViewportSize({width:360,height:800});
        await page.goto(saleUrl);
        await page.locator('[data-theme-toggle]').click();
        await page.getByRole('button',{name:'Menú',exact:true}).click();
        assert.equal(await page.locator('html').getAttribute('data-theme'),'dark');
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
        await page.getByRole('button',{name:'Menú',exact:true}).click();
        await page.getByRole('button',{name:'Abrir turno'}).click();
        await page.getByRole('heading',{name:'Productos'}).waitFor();
        await page.keyboard.press('Tab');
        await page.getByLabel('Buscar por nombre o código').focus();
        assert.equal(await page.getByLabel('Buscar por nombre o código').evaluate(el=>el.matches(':focus-visible')),true);
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
        await shot('07-caja-movil-noche');
        if(peer){
            const form=page.locator('[data-pos-form]');
            const endpoint=await form.getAttribute('action');
            const shift=Number(await form.locator('[name=shift]').inputValue());
            const item=page.getByRole('button',{name:/Porción de pastel/});
            const product=Number(await item.getAttribute('data-item'));
            const version=Number(await item.getAttribute('data-version'));
            competingSales=await sendPair(endpoint,()=>({key:randomUUID(),shift,lines:[{item:product,version,quantity:'12'}],
                payments:[{method:'cash',applied:'24.00'}]}));
            assert.deepEqual(competingSales,[302,422]);
        }
        assert.deepEqual(errors,[]);
        assert.deepEqual(network,[]);
        const sorted=[...samples].sort((a,b)=>a-b);
        const result={ventas:samples.length,p95_ms:Math.round(sorted[Math.ceil(sorted.length*.95)-1]),primer_filtro_y_click_ms:Math.round(searchMs),
            equipo:'Edge local, PHP y PostgreSQL en el mismo equipo, siete artículos sintéticos',red_externa:network.length,recepciones_concurrentes:competingReceipts,ventas_concurrentes:competingSales};
        if(output) await fs.writeFile(path.join(output,'medicion.json'),JSON.stringify(result,null,2));
        console.log(JSON.stringify(result));
    } finally {
        await browser.close();
    }
})().catch(error=>{console.error(error);process.exitCode=1;});

