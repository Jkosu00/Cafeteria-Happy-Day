# QA de Sistemas Contables e Ingeniería Económica

Base revisada: `da19a34`. Criterios: rúbrica unificada, secciones 6.1 y 6.2, y guía del proyecto, secciones 4, 5, 7 y 9 en lo correspondiente a las dos asignaturas. El expediente real y la base PostgreSQL de prueba se mantienen separados.

## Hallazgos registrados antes de corregir

| ID | Criterios | Condición | Corrección |
|---|---|---|---|
| QA-01 | S3, S4, S11 | Al reenviar una factura histórica sin huella, el sistema compara cuatro campos y omite la fecha del asiento vinculado. Una fecha distinta puede recibir confirmación. | Comparar también contra la fecha de contabilización y probar el reenvío exacto y el reenvío modificado. |
| QA-02 | E1, E5, E7, E8, E9 | Si el retiro neto cuesta dinero y se recupera capital de trabajo simultáneamente, el motor compensa ambos antes de repartir beneficios y costos. El VPN se conserva, pero la B/C pierde sus importes separados y puede cambiar. | Separar el retiro neto y la recuperación, conservar el flujo neto y versionar el motor. |
| QA-03 | E5, E9, E11, E13 | El resumen del informe interno solo muestra el VPN fiscal y, para el CAUE previo al impuesto, prioriza el costo sin ahorro aun cuando el control manual contrasta el CAUE del flujo evaluado. | Presentar ambos juegos de indicadores y alinear el CAUE con la verificación cruzada. |
| QA-04 | S10, E13 | El ahorro estructurado y las partidas de activo solo admitían un respaldo adjunto. | Añadir un segundo respaldo, conservar ambos en la corrida y anexos, y exigir fuentes independientes para emitir un informe verificado. |

## Sistemas Contables

| Criterio | Comprobación y estado |
|---|---|
| S1 | El expediente captura equipo y carta fechada, y el informe exige ambos. La ficha final y la firma empresarial requieren el documento real. |
| S2 | El perfil y el informe admiten la descripción del proceso. El dossier de prueba indica cuadernos y revisión semanal. Queda por cotejar con la persona responsable y sus documentos actuales. |
| S3 | Diario, cuenta T, publicación balanceada e importación atómica comprobados con registros de prueba. El diario real requiere cotejo contra sus soportes. |
| S4 | Pruebas de ajustes, revisión de arrastres, conciliación, compra a crédito, abonos, consignación y devoluciones. QA-01 incorpora el control de fecha del asiento al reintentar facturas anteriores. |
| S5 | Se contrastó la hoja de trabajo con los asientos y saldos del periodo académico, incluido el efecto de los ajustes. |
| S6 | Se probaron resultado y situación financiera con balance sin diferencia, más el seguimiento de efectivo y de saldos. Los estados firmados del periodo real requieren cotejo documental. |
| S7 | El caso de control corresponde a servicios de alimentación. El costeo distingue materiales, mano de obra, conversión y costos indirectos según el método aplicado. La caracterización final requiere confirmación empresarial. |
| S8 | Se probaron costeo por lote, métodos del periodo, mermas, rendimiento y conciliación con el mayor. El lote de control totaliza USD 52.50 y USD 1.75 por porción. |
| S9 | Se comprobó el traslado de un gasto publicado a una alternativa y su conservación en la corrida. Queda por validar el costo real de cada opción con sus soportes. |
| S10 | Se comprobó la trazabilidad de insumos, movimientos y anexos en el flujo de prueba. Los datos clave del expediente deben contrastarse individualmente con dos fuentes independientes. QA-04 agrega un segundo respaldo para el ahorro estructurado y para cada partida de activo, y comprueba la independencia antes de emitir un informe verificado. |
| S11 | Se comprobó conciliación de las cifras de control cargadas contra el libro y reutilizadas por Inversiones. La comparación con la entrega contable real requiere acceso a esa entrega. |
| S12 | Se comprobó que las fórmulas de importación quedan como referencia y que el presupuesto de C se muestra estimado. La justificación de estimaciones del caso real requiere sus fuentes. |

## Ingeniería Económica

| Criterio | Comprobación y estado |
|---|---|
| E1 | R, C, A y B se evalúan con horizonte común, desembolso, ahorro, operación y salida. C marca datos pendientes y el comparador deja pendiente la decisión global. |
| E2 | Factores y tasa cero comprobados. Contraste independiente a TMAR del 12 % para el caso de control. La justificación de la TMAR real depende de sus soportes. |
| E3 | Lineal y suma de dígitos comprobados contra el valor residual en A y B. |
| E4 | VPN antes y después de impuesto contrastado para A y B. La selección por VPN se somete a factibilidad. |
| E5 | CAUE contrastado con costo presente neto por A/P. QA-03 alinea el resumen interno con el valor de la verificación cruzada cuando la corrida tiene flujo completo. |
| E6 | TIR de A y B contrastada. Suite de flujos incrementales y de casos sin TIR o con flujo no convencional. |
| E7 | B/C contrastada con beneficios presentes entre costos presentes. QA-02 verifica su cálculo con retiro oneroso y recuperación de capital. |
| E8 | Se comprobó la selección de vida económica por CAUE y la separación de la salida terminal. La aplicabilidad definitiva del reemplazo se determina con información del activo real. |
| E9 | Se contrastaron indicadores fiscales con la hipótesis académica del 25 %. QA-03 hace visibles los cuatro indicadores después de impuesto en el informe interno. |
| E10 | Se ejecutó el cálculo independiente de control descrito abajo. La memoria completa de cada alternativa real requiere los flujos verificados y anexos del equipo. |
| E11 | Se probó el registro independiente de resultados, anexo, tolerancia, explicación de diferencias y valores indeterminados. Falta el contraste sobre el expediente real. |
| E12 | Se comprobó que una reducción del 20 % del beneficio lleva el VPN a USD −161.00 en A y USD −256.72 en B, conservando la corrida original. No se declara ganadora global con una opción pendiente. |
| E13 | Se comprobó la emisión de PDF interno y de defensa con los datos de control. La versión interna conserva anexos y resultados del contraste. El informe final requiere referencias comprobadas del caso real. |

## Cálculo independiente del escenario de control

Se usaron las entradas A y B del dossier académico y se recalcularon en Python con sumas descontadas explícitas. Horizonte 5 años, TMAR 12 %, P/A = 3.6047762023 y P/F del año 5 = 0.5674268557. Flujos al cierre de año, sin impuesto terminal en la hipótesis académica.

| Opción | Inversión | Ahorro anual | Costo anual | Rescate | Cuota lineal | Impuesto anual de control |
|---|---:|---:|---:|---:|---:|---:|
| A | 557.95 | 540.00 | 330.54 | 55.00 | 65.80 | 35.9150 |
| B | 707.95 | 600.00 | 366.63 | 75.00 | 89.80 | 35.8925 |

El VPN se obtuvo como −inversión + (ahorro − costo − impuesto) × P/A + rescate × P/F. La TIR es la raíz de ese VPN. El CAUE es (inversión + VP de costos e impuesto − VP de rescate) × A/P. La B/C divide VP de ahorros y rescate entre VP de inversión, costos e impuesto. Para el cálculo previo, el impuesto es cero.

| Opción y base | VPN USD | TIR % | CAUE USD/año | B/C |
|---|---:|---:|---:|---:|
| A antes de impuesto | 228.31 | 26.97 | 476.66 | 1.1305 |
| A después de impuesto | 98.85 | 18.67 | 512.58 | 1.0526 |
| B antes de impuesto | 175.85 | 21.24 | 551.22 | 1.0866 |
| B después de impuesto | 46.47 | 14.50 | 587.11 | 1.0215 |

QA-02 usa TMAR cero durante un año, desembolso inicial USD 100, retiro neto USD 30 y recuperación USD 50. Resultado esperado: VPN USD −80, CAUE USD 80 y B/C = 50/130 ≈ 0.384615. La versión anterior calculaba 20/100 = 0.20 al compensar ambas partidas.

## Alcance de la evidencia real

Los adjuntos son la rúbrica y la guía. La validación del caso real requiere la carta firmada, ficha definitiva, diario y estados del periodo, cotizaciones, fuente de la TMAR, soportes de costos y memoria independiente. Los datos académicos sirven como control reproducible y se mantuvieron en bases descartables.

La ejecución en navegador detectó que el guion de jornada encontraba tanto el campo de contraseña como el botón Mostrar contraseña. Se ajustaron el selector de contraseña y el enlace Libros y períodos a los nombres actuales de la interfaz.

En el incremento B − A, el desembolso adicional es USD 150. El flujo anual incremental antes de impuesto es USD 23.91 más USD 20 de rescate adicional en el quinto año. El ΔVPN es USD −52.46 y la TIR incremental −2.16 %. Después de impuesto el ΔVPN es USD −52.38 y la TIR incremental −2.13 %.

## Verificación en navegador local

Se ejecutó Laravel en loopback y Edge mediante Playwright con una base PostgreSQL exclusiva de navegador. El recorrido registró una compra a crédito de USD 100, verificó los saldos USD 100 → USD 60 → USD 0, consultó la cuenta T y la situación financiera, abrió Costos del periodo, recalculó sensibilidad y volvió a la corrida original. Generó el PDF de defensa. El recorrido adicional abrió el lote histórico de control y verificó USD 52.50 total y USD 1.75 por porción. Se descargó el PDF interno y se contrastaron sus cuatro indicadores fiscales para A y B con los valores del control.

## Resultado de la ejecución

- PHPUnit sobre PostgreSQL 17, base `happy_day_academic_test`: 61 pruebas y 1,074 aserciones aprobadas.
- Las regresiones de fecha de factura histórica, retiro con recuperación y tabla fiscal se reprodujeron contra la versión base. La prueba de doble respaldo comprobó el bloqueo con una sola fuente, el rechazo de un duplicado y la conservación de ambos anexos cuando las fuentes son independientes.
- Edge con Playwright y base `happy_day_academic_browser_test`: recorrido de jornada contable, cuenta T, estados, comparación económica, sensibilidad y PDF de defensa aprobado. El recorrido adicional de lote e informe interno también pasó.
- Se revisó la página de indicadores del PDF interno y se cotejaron los importes extraídos contra el cálculo independiente. La revisión funcional cubre el escenario académico y la verificación documental de la empresa queda pendiente.

## Prueba manual en el equipo

Se abrió la interfaz local en el navegador de Codex con PostgreSQL descartable. El diario de septiembre mostró el ajuste de inventario. La hoja y los estados cuadraron, con resultado de USD 660.00, efectivo final de USD 860.00 y diferencia de balance de USD 0.00. El lote mostró USD 52.50 de costo total y USD 1.75 por porción. La sensibilidad del −20 % reprodujo VPN de USD −161.00 y USD −256.72, y el enlace a la corrida original devolvió el VPN base. La emisión verificada de la simulación se bloqueó y mostró los motivos.

**QA-05 (S3, S4, S11).** Un borrador con USD 0.01 de diferencia fue rechazado al publicar, como correspondía. Al editar el haber y guardar, la interfaz devolvió HTTP 409 aunque nadie hubiera modificado el asiento. El formulario envía la versión como texto y el controlador la comparaba estrictamente con el entero de PostgreSQL. Se normalizará la versión validada y se conservará el bloqueo para versiones obsoletas.

**Resultado de QA-05.** Tras corregir el controlador, se volvió al mismo borrador desde el navegador, se guardó con USD 100.00 en cada lado, se publicó y se comprobó el movimiento en la cuenta T. La regresión también confirmó que reenviar una versión obsoleta conserva el HTTP 409. Se emitió un informe interno preliminar con la corrida base. La suite seleccionada aprobó 33 pruebas y 506 aserciones sobre una segunda base PostgreSQL de prueba.

## Cotejo con los documentos disponibles en el equipo

Se revisaron la carta PDF de Descargas, el diagnóstico GEM, el estudio SGA y el paquete `Proyecto_Cafeteria_Happy_Day.zip`. El ZIP aporta base documental, anexo, estados de trabajo y la plantilla original Excel. No se encontró una instalación ni un volumen PostgreSQL de Happy Day en las ubicaciones documentadas.

- **S1.** La carta disponible es un formulario con campos de empresa y firma en blanco. Queda pendiente la copia firmada y fechada.
- **S2–S6, S11–S12.** GEM pp. 70–73 y los estados de trabajo reproducen USD 13,500 de ingresos, USD 12,840 de costos y gastos y USD 660 de resultado del mes tipo. El balance, la hoja de trabajo y el diario del PDF están declarados ilustrativos. El Excel original contiene cero movimientos capturados, cero líneas de diario, cero saldos de apertura capturados y cero referencias de soportes recibidos. La diferencia aritmética es cero. Falta el libro del período real para conciliación documental.
- **S7–S10 y E1–E13.** El dossier pp. 10–13 y la hoja Inversion usan TMAR ilustrativa del 12 %, desembolsos, costos, ahorros y rescates estimados. Estos datos permiten el contraste de fórmulas con el caso de control. El anexo identifica los soportes por reunir. La TMAR real, costos de opciones, merma evitable y memoria independiente sobre cifras reales quedan pendientes de evidencia.

**QA-06 (S3, S10, S11).** La plantilla original trae una matriz de evidencias pendientes sin movimientos ni asientos capturados. La confirmación del lote anunciaba que había guardado asientos como borradores aunque se importara únicamente esa matriz. También se podía confirmar desde el servidor un lote sin contenido importable. Se ajustará el mensaje al contenido revisado y se rechazará la confirmación vacía.

**Resultado de QA-06.** Se reprodujo el mensaje incorrecto con la plantilla de Descargas antes del cambio. Después, en el navegador local, el mismo archivo mostró 0 movimientos, 0 asientos, 0 coincidencias y 7 respaldos por reunir. La confirmación anunció únicamente los datos pendientes y el diario quedó vacío. La prueba automatizada confirmó que un archivo vacío queda sin confirmar y devuelve un mensaje específico. Pasaron 64 pruebas y 1,107 aserciones en PostgreSQL; la suite se ejecutó con el XLSX original disponible.

El recálculo independiente de la hoja Inversion dio VPN de USD 228.31 y 175.85, CAUE de USD 476.66 y 551.22 y B/C de 1.1305 y 1.0866 para A y B. Coinciden con el escenario académico del sistema. Cada archivo original se leyó sin editarlo y la importación se ejecutó sobre una base descartable.
