const { chromium }=require(process.env.HAPPY_DAY_PLAYWRIGHT || 'playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs/promises');
const path=require('node:path');

(async()=>{
    const base=process.env.HAPPY_DAY_BROWSER_URL || 'http://127.0.0.1:8766';
    const browser=await chromium.launch(process.env.HAPPY_DAY_BROWSER_EXE ? {executablePath:process.env.HAPPY_DAY_BROWSER_EXE} : {});
    const output=process.env.HAPPY_DAY_SCREENSHOTS;
    if(output) await fs.mkdir(output,{recursive:true});
    const page=await browser.newPage({viewport:{width:1440,height:980},colorScheme:'light',reducedMotion:'reduce'});
    const errors=[],screens=new Map();
    page.on('pageerror',error=>errors.push(error.message));
    const mark='Compra a crédito · prueba de caja';
    const screenshot=async name=>{if(output)await page.screenshot({path:path.join(output,name+'.png')});};
    try {
        await page.goto(base+'/login');
        await page.getByLabel('Correo electrónico').fill(process.env.HAPPY_DAY_BROWSER_EMAIL || 'demo@happyday.local');
        await page.getByLabel('Contraseña',{exact:true}).fill(process.env.HAPPY_DAY_BROWSER_PASSWORD);
        await page.getByRole('button',{name:'Entrar'}).click();
        await page.getByRole('heading',{name:'Hoy en Happy Day'}).waitFor();
        const home=page.url();
        await page.getByRole('navigation').getByRole('link',{name:'Libros y períodos',exact:true}).click();
        await page.getByLabel('Mes contable').fill('2026-11');
        await page.getByRole('button',{name:'Abrir periodo'}).click();
        await page.getByRole('heading',{name:/Diario de noviembre/}).waitFor();
        await page.getByText('Sin movimientos para esta selección.',{exact:false}).first().waitFor();
        await page.goto(home+'/registro?tipo=purchase');
        await page.getByLabel('Proveedor',{exact:true}).fill('Proveedor de aceptación');
        await page.getByLabel('Concepto').fill(mark);
        await page.getByLabel('Fecha',{exact:true}).fill('2026-10-13');
        await page.getByLabel('Importe USD').fill('100');
        await page.getByLabel('Forma de pago').selectOption('credit');
        await page.getByLabel('Fecha de vencimiento').fill('2026-11-29');
        await page.getByRole('button',{name:'Revisar registro'}).click();
        await page.getByText('Abre el periodo de esa fecha antes de registrar la operación.',{exact:true}).first().waitFor();
        assert.equal(await page.getByLabel('Proveedor',{exact:true}).inputValue(),'Proveedor de aceptación');
        assert.equal(await page.getByLabel('Importe USD').inputValue(),'100');
        await page.getByLabel('Fecha',{exact:true}).fill('2026-11-13');
        await page.getByText('Adjuntar comprobante',{exact:true}).click();
        await page.getByLabel('Archivo nuevo').setInputFiles({name:'comprobante.txt',mimeType:'text/plain',buffer:Buffer.from('Prueba académica de proveedor')});
        await page.getByRole('button',{name:'Revisar registro'}).click();
        await page.getByRole('button',{name:'Confirmar registro'}).waitFor();
        const doc=page.url();
        await page.getByRole('button',{name:'Confirmar registro'}).click();
        await page.getByRole('status').filter({hasText:'Operación registrada'}).waitFor();
        const debt=async value=>{const text=await page.getByText('Saldo del documento').innerText();assert.ok(text.includes(value),text);};
        await debt('100.00');
        await screenshot('compra-100');
        for (const [amount,remaining,day] of [[40,'60.00',15],[60,'0.00',20]]) {
            await page.getByRole('link',{name:'Pagar factura',exact:true}).click();
            await page.getByLabel('Concepto').fill('Abono USD '+amount);
            await page.getByLabel('Fecha',{exact:true}).fill('2026-11-'+day);
            await page.getByLabel('Importe USD').fill(String(amount));
            await page.getByRole('button',{name:'Revisar registro'}).click();
            await page.getByRole('button',{name:'Confirmar registro'}).click();
            await page.getByRole('link',{name:'Ver documento original'}).click();
            await debt(remaining);
            await screenshot('saldo-'+amount);
        }
        assert.equal(page.url(),doc);
        await page.getByRole('link',{name:'Ver en cuenta T'}).click();
        await page.getByRole('heading',{name:'Cuenta T',exact:true}).waitFor();
        await page.getByRole('link',{name:mark,exact:true}).waitFor();
        await screenshot('compra-cuenta-t');
        await page.goto(doc);
        await page.getByRole('link',{name:'Ver estados del periodo'}).click();
        await page.getByRole('heading',{name:'Situación financiera'}).waitFor();
        await page.getByRole('link',{name:'Costos del periodo',exact:true}).click();
        await page.getByRole('heading',{name:'Costos del periodo'}).waitFor();

        const paths=[['hoy','', 'Hoy en Happy Day'],['contabilidad','/periodos','Contabilidad'],
            ['documentos','/evidencias','Documentos'],['inversiones','/comparar','Inversiones']];
        for (const width of [1440,390]) {
            await page.setViewportSize({width,height:width===1440 ? 980 : 844});
            for (const color of ['light','dark']) {
                for (const [target,uri,title] of paths) {
                    const response=await page.goto(home+uri);
                    assert.ok(response.ok(),target+' HTTP '+response.status());
                    if (await page.locator('html').getAttribute('data-theme')!==color) await page.locator('[data-theme-toggle]').click();
                    await page.getByRole('heading',{name:title,exact:true,level:1}).waitFor();
                    assert.equal(await page.locator('html').getAttribute('data-theme'),color);
                    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,target+' a '+width);
                    const skip=page.getByRole('link',{name:'Saltar al contenido'});
                    await page.keyboard.press('Tab');
                    await skip.focus();
                    assert.equal(await skip.evaluate(el=>el.matches(':focus-visible')),true);
                    assert.equal(await skip.evaluate(el=>getComputedStyle(el).outlineStyle),'solid');
                    if (target==='documentos') assert.equal(await page.getByText('Adjuntar documento',{exact:true}).evaluate(el=>el.closest('details').open),false);
                    if (target==='inversiones') assert.equal(await page.locator('.hd-inv-update').evaluate(el=>getComputedStyle(el).animationName),'none');
                    if (target==='hoy') assert.ok(await page.getByAltText('Mostrador de Cafetería Happy Day en Jocoro').evaluate(async img=>{await img.decode(); return img.naturalWidth>0 && img.clientHeight>0;}));
                    await skip.blur();
                    await screenshot(target+'-'+width+'-'+color);
                }
            }
        }
        await page.goto(home+'/comparar');
        const dossier=page.getByRole('link',{name:/^Caso base del dossier/}).first();
        if (await dossier.count()) await dossier.click();
        await page.getByRole('cell',{name:'228.31',exact:true}).waitFor();
        await page.getByRole('cell',{name:'175.85',exact:true}).waitFor();
        await page.getByRole('button',{name:'Recalcular sensibilidad'}).click();
        await page.getByRole('cell',{name:'-161.00',exact:true}).waitFor();
        await page.getByRole('cell',{name:'-256.72',exact:true}).waitFor();
        await page.getByRole('link',{name:/Ver la corrida original/}).click();
        await page.getByRole('cell',{name:'228.31',exact:true}).waitFor();
        await page.goto(home+'/informes');
        await page.getByLabel('Audiencia').selectOption('defense');
        await page.getByRole('button',{name:'Guardar informe PDF'}).click();
        const pdfLink=page.getByRole('link',{name:'Descargar PDF',exact:true}).first();
        const pdf=await page.request.get(new URL(await pdfLink.getAttribute('href'),page.url()).href);
        assert.ok(pdf.ok());
        const bytes=await pdf.body();
        assert.equal(bytes.subarray(0,5).toString(),'%PDF-');
        if(process.env.HAPPY_DAY_REPORT) await fs.writeFile(process.env.HAPPY_DAY_REPORT,bytes);
        assert.deepEqual(errors,[]);
        console.log('Navegador: factura USD 100 → USD 60 → USD 0, estado financiero, costeo, cuatro pantallas en ambos temas y tamaños, teclado, movimiento reducido, sensibilidad y PDF de defensa.');
    }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});

