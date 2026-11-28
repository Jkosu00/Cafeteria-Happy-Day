# Guía de uso y defensa

En Windows, extrae todo el ZIP y abre **Abrir Happy Day.cmd**. Si usas la instalación del Escritorio, abre ese mismo archivo dentro de **Cafeteria Happy Day**. La cuenta de práctica es **demo@happyday.local** con la contraseña **HappyDay-2026!**. Para consultar el acceso al expediente real usa **Ver acceso real.cmd** en esa instalación. El botón de luna y sol recuerda el tema que elijas.

Septiembre de 2026 conserva el control académico. Octubre de 2026 muestra una jornada reconstruida con documentos y operaciones sintéticos. Noviembre sirve para el ejemplo siguiente en una instalación recién creada.

## Compra → asiento → estado financiero

1. En **Contabilidad**, abre noviembre de 2026. En **Hoy**, pulsa **Registrar compra**. Captura proveedor, concepto, fecha e importe de USD 100. Elige **A crédito**, indica el vencimiento y adjunta un comprobante.
2. Pulsa **Revisar registro**. La propuesta carga inventario y abona proveedores. Pulsa **Confirmar registro**. En **Ver en cuenta T**, sigue el importe hasta el mayor. **Ver estados del periodo** abre la situación financiera.
3. Desde el documento, pulsa **Pagar factura**. Confirma un abono de USD 40. El saldo baja de USD 100 a USD 60. Confirma otro de USD 60. El saldo llega a cero y ambos pagos quedan vinculados a la factura. Revisa proveedores y caja en la cuenta T.
4. En el diario, localiza los movimientos importados sin asiento. Si descartas su borrador, aún debes resolver el movimiento o documentar la exclusión antes del cierre. Una corrección anterior que altera el arrastre marca los periodos posteriores para revisión. Los informes emitidos siguen disponibles.

Para explicar el flujo, revisa `RegistroDiario.php`, `PublicarAsiento.php`, `RevisarArrastres.php`, `CerrarPeriodo.php` y `Libro.php` en `app/Services/Contabilidad`. La prueba `JornadaContableTest.php` está en `tests/Feature`.

## Dato del periodo → costo respaldado

1. Abre un mes en **Contabilidad** y entra en **Costos del periodo**. Octubre trae una ficha de práctica.
2. Elige **Calcular con datos del periodo**. Registra materia prima consumida, mano de obra, indirectos y porciones terminadas. Si corresponde, incorpora inventarios y producción en proceso.
3. Si falta una categoría, la ficha indica **Costo parcial**. Si tienes un costo unitario de una fuente, elige ese método, indica su origen y vincula el comprobante. **Ver respaldo** muestra lo utilizado.
4. Consulta lotes existentes desde **Costeo histórico** al pie de la página.

Revisa `app/Services/Contabilidad/CosteoPeriodo.php`, `app/Http/Controllers/CosteoPeriodoController.php` y `tests/Feature/CosteoPeriodoTest.php`.

## Supuesto → flujo → recomendación

1. Abre **Inversiones** y pulsa **Preparar decisión**. Escribe el servicio requerido, agrega las opciones y elige la referencia. Usa el menor costo anual para un servicio equivalente o el mayor VPN antes o después de impuestos.
2. En **Costos y ahorro esperado**, captura un importe mensual, estima el ahorro como kg evitados × costo por kg o guarda el ahorro como desconocido. Un piloto que aumenta la merma se expresa con una cantidad negativa. Registra el periodo, la fuente y si el dato es estimado o medido.
3. En el comparador revisa desembolso, ahorro mensual necesario y condiciones de la recomendación. Abre una opción para ver flujo anual, depreciación, impuesto y fuentes. Aplica sensibilidad al ahorro o a la energía. Puedes volver al escenario original. Con ahorro desconocido puedes calcular el costo equivalente y el umbral si ya tienes los datos de costo.
4. En **Informes**, usa **Ver cálculo** para rastrear las cifras. Puedes emitir el PDF preliminar o abrir **Modo defensa**. Para practicar el contraste independiente usa **revision@happyday.local** con **Revision-HD-2026!**.

Para defender el cálculo, revisa `GuardarCorrida.php`, `FlujoIncremental.php` y `CompararAlternativas.php` en `app/Services/Inversion`, además de `app/Services/Informes/ReportService.php`. Las pruebas están en `tests/Feature/InversionReutilizableTest.php` y `tests/Unit/Inversion/UmbralTest.php`.

## Datos reales por completar

Completa la carta firmada, comprobantes y conciliaciones empresariales, costos atribuibles, cotizaciones, capacidad y equivalencia del servicio. Las mediciones de merma y energía sustentan el ahorro incremental y el escenario de sensibilidad. El impuesto y el valor fiscal al retiro afectan el VPN después de impuestos. Un informe verificado también requiere contraste manual independiente.

## Cómo repetir las pruebas

Los comandos de instalación están en `README.md`. Ejecuta `php artisan test` contra una base PostgreSQL de pruebas. En Windows, `scripts/Verificar-Navegador.ps1` usa una base separada y acepta las rutas de Playwright, Edge y una carpeta de capturas. El archivo `docs/entrega/Decisiones de diseño.md` explica las bibliotecas, dónde se ajusta la interfaz y de dónde provienen las cifras sintéticas.

