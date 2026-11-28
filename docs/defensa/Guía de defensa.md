# Guía de defensa · Cafetería Happy Day

Abre **Cafeteria Happy Day** en el Escritorio y ejecuta **Abrir Happy Day.cmd**. La app usa http://127.0.0.1:8765 y arranca con el caso académico reproducible. Para la demostración usa **demo@happyday.local** y **HappyDay-2026!**. La cuenta revisora de ese espacio es **revision@happyday.local**, clave **Revision-HD-2026!**. Para el expediente empresarial abre **Ver acceso real.cmd** dentro de la carpeta.

## Recorrido recomendado

1. **Contabilidad.** Abre un mes de práctica. Adjunta un comprobante de ensayo a una venta de USD 100. Carga Caja al debe y Ventas al haber. Guarda el borrador, publícalo y abre *Ver en cuenta T*. Caja aumenta USD 100.00 respecto a su saldo anterior. En un segundo borrador, ingresa haber por USD 99.99 y comprueba el rechazo de USD 0.01. El saldo de Caja se conserva. Revisa el mes cerrado de septiembre 2026 para explicar el ajuste de consumo, la balanza y los estados.
2. **Producción.** Abre el lote LOTE-DEMO-030. Explica por qué MP, MOD, CIF y empaque dan USD 52.50, cómo cambia el costo por canal y cómo la bitácora evita duplicar descartes. Abre el respaldo desde una línea de costo.
3. **Evaluación.** Abre *Caso base del dossier* en Comparador. Explica el papel de R, por qué C sigue pendiente y qué miden VPN, TIR, CAUE y B/C. En A, abre el flujo anual, la fuente de la tarifa y ambos cuadros de depreciación. Recalcula la merma al −20 % y vuelve a la corrida original para mostrar el versionado.
4. **Verificación.** La persona revisora calcula fuera de la app. Adjunta su memoria y registra unidades, procedimiento y resultado. El sistema calcula la diferencia y aplica USD 0.01, 0.01 puntos porcentuales o 0.001 según el indicador. Usa la vista de defensa para mostrar los números sin datos de contacto ni anexos privados.
5. **Expediente real.** Explica qué datos cambian la decisión. C necesita un presupuesto completo, carga útil y merma medida. A y B necesitan cotizaciones vigentes, kWh, tarifa, mantenimiento y diferencia atribuible. El informe real requiere carta firmada, cuentas del periodo, respaldos empresariales y revisión independiente.

## Archivos para revisar

| Tema | Ubicación en la carpeta del Escritorio |
|---|---|
| Acceso y permisos | app/Providers/AppServiceProvider.php y app/Policies/CaseFilePolicy.php |
| Publicación y cuenta T | app/Services/Contabilidad/PublicarAsiento.php y app/Services/Contabilidad/Libro.php |
| Cierre e importación | app/Services/Contabilidad/CerrarPeriodo.php y app/Services/Contabilidad/ImportarLibro.php |
| Lote y bitácora | app/Services/Costos/CostearLote.php y app/Services/Costos/RegistrarEvento.php |
| Evaluación y trazabilidad | app/Services/Inversion/FlujoIncremental.php, Indicadores.php, CompararAlternativas.php y GuardarCorrida.php |
| Informes y control | app/Services/Informes/ReportService.php y app/Http/Controllers/InformeController.php |
| Tema día/noche | resources/css/noche.css, resources/js/tema.js y resources/views/layouts/theme-head.blade.php |
| Pruebas | tests/Feature, tests/Unit/Inversion y tests/browser |

El método de depreciación fiscal, el tratamiento del retiro y toda estimación aplicada al local requieren documentación del equipo responsable. El PDF preliminar aporta las tablas y el índice de anexos para preparar el informe de la UES.


## Pruebas ejecutadas

- **Acceso, contabilidad e importación.** Se probó el inicio de sesión, el aislamiento entre expedientes, la subida y descarga autorizada de evidencia, la publicación idempotente y el rechazo de USD 0.01. La cuenta T excluyó el borrador. El XLSX original y los CSV se revisaron sin ejecutar fórmulas, y una fila incorrecta impidió confirmar su lote.
- **Producción.** El lote de control reprodujo USD 52.50 y USD 1.75 por porción. Las pruebas rechazaron cero porciones o mermas superiores al peso procesado y comprobaron que un reintento no duplique el descarte.
- **Inversión.** Se contrastaron los indicadores de A y B, ambos métodos de depreciación, tasa cero, TIR no concluyente, sensibilidad, factibilidad y costo anual de reemplazo. La corrida original conservó su resultado.
- **Informes y recuperación.** Se comprobó el control independiente, el bloqueo de la emisión verificada sin evidencia suficiente, la exportación y el acceso a cada PDF. Una restauración independiente cotejó la huella SHA-256 de un anexo, Caja USD 860.00 y VPN de A USD 228.31.
- **Navegador.** Los recorridos pasaron en Microsoft Edge con vistas de escritorio, tableta y 360 px. Se verificó que el tema elegido persista al recargar y navegar. Los recursos del comparador sumaron aproximadamente 51 KB y se sirvieron desde la propia aplicación. La fuente de iconos quedó en 12 KB.

La suite final contiene 15 pruebas y 196 verificaciones. Puedes reproducirlas con el script de prueba descrito en README.md.