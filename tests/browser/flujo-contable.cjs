const { chromium } = require(process.env.HAPPY_DAY_PLAYWRIGHT || 'playwright');
const assert = require('node:assert/strict');
const path = require('node:path');
const fs = require('node:fs/promises');

(async () => {
    const base = process.env.HAPPY_DAY_BROWSER_URL || 'http://127.0.0.1:8765';
    const browser = await chromium.launch(process.env.HAPPY_DAY_BROWSER_EXE ? {executablePath:process.env.HAPPY_DAY_BROWSER_EXE} : {});
    const context = await browser.newContext({viewport:{width:1440,height:1000}, locale:'es-SV'});
    const page = await context.newPage();
    const unexpected = [];
    page.on('pageerror', error => unexpected.push(error.message));
    const month = process.env.HAPPY_DAY_BROWSER_MONTH || '2030-11';
    const marker = 'QA-'+Date.now();
    const screenshot = process.env.HAPPY_DAY_SCREENSHOTS;
    if (screenshot) await fs.mkdir(screenshot,{recursive:true});
    try {
        await page.goto(base+'/login');
        await page.getByRole('heading',{name:'Iniciar sesión'}).waitFor();
        if (screenshot) await page.screenshot({path:path.join(screenshot,'01-acceso.png')});
        await page.getByLabel('Correo electrónico').fill(process.env.HAPPY_DAY_BROWSER_EMAIL || 'demo@happyday.local');
        await page.getByLabel('Contraseña').fill(process.env.HAPPY_DAY_BROWSER_PASSWORD || 'HappyDay-2026!');
        await page.getByRole('button',{name:'Entrar'}).click();
        await page.getByRole('heading',{name:'Resumen del expediente'}).waitFor();
        if (screenshot) await page.screenshot({path:path.join(screenshot,'02-resumen.png')});
        await page.getByRole('navigation').getByRole('link',{name:'Contabilidad'}).click();
        await page.getByLabel('Mes contable').fill(month);
        await page.getByRole('button',{name:'Abrir periodo'}).click();
        await page.getByRole('status').filter({hasText:'Periodo abierto'}).waitFor();

        await page.getByRole('link',{name:'Cuenta T',exact:true}).click();
        const saldo = async () => Number((await page.getByText('Saldo final USD').innerText()).replace('Saldo final USD ','').replaceAll(',',''));
        const initial = await saldo();
        await page.getByRole('link',{name:'Diario',exact:true}).click();
        const capture = async (credit, suffix) => {
            await page.getByRole('link',{name:'Nueva operación'}).click();
            await page.getByLabel('Referencia única').fill(marker+suffix);
            await page.getByLabel('Fecha contable').fill(month+'-07');
            await page.getByLabel('Concepto').fill(marker+suffix+' Venta de prueba');
            await page.getByLabel('Subir evidencia').setInputFiles({name:'evidencia-demo.txt',mimeType:'text/plain',buffer:Buffer.from('Soporte de prueba académico Happy Day '+marker)});
            await page.locator('[name="lines[0][account_id]"]').selectOption({label:'1101 · Caja'});
            await page.locator('[name="lines[1][account_id]"]').selectOption({label:'4101 · Ventas'});
            await page.getByLabel('Debe USD').first().fill('100.00');
            await page.getByLabel('Haber USD').last().fill(credit);
            await page.getByRole('button',{name:'Guardar borrador'}).click();
            await page.getByRole('heading',{name:marker+suffix+' Venta de prueba'}).waitFor();
        };

        await capture('100.00','-1');
        await page.getByRole('link',{name:'Descargar evidencia'}).waitFor();
        await page.getByRole('button',{name:'Publicar asiento'}).click();
        await page.getByRole('status').filter({hasText:'Asiento publicado'}).waitFor();
        await page.getByRole('link',{name:'Ver en cuenta T'}).click();
        await page.getByRole('heading',{name:'Cuenta T',exact:true}).waitFor();
        assert.equal(await saldo(),initial+100);
        if (screenshot) await page.screenshot({path:path.join(screenshot,'03-cuenta-t.png')});

        await page.getByRole('link',{name:'Diario',exact:true}).click();
        await capture('99.99','-2');
        await page.getByRole('button',{name:'Publicar asiento'}).click();
        await page.getByRole('alert').filter({hasText:'Asiento descuadrado. Diferencia de USD 0.01'}).waitFor();
        if (screenshot) await page.screenshot({path:path.join(screenshot,'04-rechazo.png')});
        await page.getByRole('link',{name:'Volver al diario'}).click();
        await page.getByRole('link',{name:'Cuenta T',exact:true}).click();
        assert.equal(await saldo(),initial+100);
        assert.equal(await page.getByText(marker+'-2',{exact:false}).count(),0);

        for (const width of [768,360]) {
            await page.setViewportSize({width,height:850});
            assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth <= window.innerWidth),true,'Desbordamiento a '+width);
            await page.getByRole('button',{name:'Menú',exact:true}).click();
            await page.getByRole('navigation').getByRole('link',{name:'Inicio'}).waitFor();
            await page.getByRole('button',{name:'Menú',exact:true}).click();
        }
        assert.deepEqual(unexpected,[]);
        console.log('Flujo de navegador correcto: acceso, periodo, evidencia, publicación, cuenta T, rechazo por USD 0.01 y revisión móvil.');
    } finally {
        await browser.close();
    }
})().catch(error => {console.error(error);process.exitCode=1;});

