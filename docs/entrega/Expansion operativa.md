# Happy Day · expansión operativa

Revisión **HD-OP-2026.11**. El módulo de facturación de esta revisión representa una factura electrónica y un comprobante de crédito fiscal dentro del expediente de práctica. Los documentos simulados usan identificadores SIM y la leyenda «Simulación académica · sin validez fiscal».

## Abrir y preparar el expediente

En Windows ejecuta **Abrir Happy Day.cmd**. En la instalación de escritorio la dirección habitual es `http://127.0.0.1:8765`. Para capacitarte abre **Demostración Happy Day** con **demo@happyday.local** y **HappyDay-2026!**. El catálogo de práctica usa precios, cantidades, procedencias y resultados académicos sintéticos.

Una instalación de fuente siguiendo el README usa estos comandos después de configurar PostgreSQL y la clave de aplicación.

~~~powershell
php artisan migrate --seed --force
php artisan happyday:demo
php artisan happyday:mostrador-demo
npm ci
npm run build
php artisan serve --host=127.0.0.1 --port=8765
~~~

La migración agrega tablas al esquema existente. Prepara una copia privada con `php artisan happyday:backup RUTA_PRIVADA` y conserva `APP_KEY` por otro medio. `php scripts/Verificar-Restauracion.php RUTA_AL_ZIP --migrate` restaura una base descartable, aplica las migraciones y coteja conteos históricos, huella del respaldo, caja e indicador académico. Usar el PostgreSQL de la instalación y disponer del permiso local de crear bases. Conserva separada la copia de la clave.

## Caja y turno

1. Abre **Mostrador → Abrir turno**. Selecciona la caja y escribe el fondo contado. Para la práctica empieza con USD 20.
2. Selecciona **Combo pollo con bebida** o escribe `COMB` en la búsqueda. El precio sintético del combo es USD 5.65. Pulsa **Todo en efectivo** e ingresa USD 10 entregados. El vuelto es USD 4.35.
3. Pulsa **Cobrar**. El comprobante tiene la misma referencia de la venta, el asiento y el kárdex. Puedes abrir la versión normal o térmica de PDF o descargar los datos académicos. Para pago mixto, abre **Distribuir pago o registrar crédito** y escribe los importes aplicados en los medios correspondientes hasta completar el total.
4. Para una venta a crédito registra el cliente y el vencimiento. Usa **Recibir abono de un cliente** para aplicar efectivo o transferencia y seguir el saldo. Cada abono se vincula al ticket original e impacta el turno y el mayor.
5. En **Contar caja**, introduce primero efectivo, tarjeta y transferencias verificados. El cierre guarda esperado, contado y diferencia. Con diferencia por encima de la tolerancia se requiere comentario y aprobación. Para el relevo, selecciona a la otra persona. Su propia cuenta confirma la recepción al abrir con el fondo contado.
6. La propietaria puede aprobar diferencias y registrar devoluciones desde el ticket, con motivo y destino de lo devuelto. Para movimientos internos de efectivo, usa **Movimiento de efectivo**. Contabilidad registra liquidaciones de tarjeta y comisiones en **Control diario**.

Si falla la impresora, recupera el mismo PDF desde **Mis ventas**. Si la máquina se reinicia, revisa el historial antes de volver a cobrar. El simulador trabaja localmente mientras el navegador alcanza el servidor del local. Si se pierde esa conexión, conserva el pedido y confirma su estado antes de cobrar de nuevo.

## Recepción y preparaciones

1. Abre **Compras e inventario → Preparar pedido**. Selecciona proveedor, fecha prevista, presentación, cantidad y precio. Gerencia autoriza el borrador.
2. Abre el pedido y pulsa **Recibir compra**. Registra ubicación, fecha, unidades aceptadas, rechazadas y motivo. Puedes registrar una segunda etiqueta para el mismo artículo y vincular la factura externa durante la recepción o después.
3. La recepción propia incrementa existencias y reconoce mercancía pendiente de facturar. La factura traslada el importe a **Proveedores**. Sus abonos están en **Contabilidad → Saldos y vencimientos**. Consulta la partida y compara las referencias de los dos asientos.
4. En **Preparaciones de hoy** usa **Empezar preparación**. Selecciona insumos, cantidades y partidas físicas. En **Lista para servir** registra el rendimiento observado y los costos de conversión ya asignados cuando estén sustentados. El retiro de insumos ocurre al preparar. La venta descuenta porciones listas.
5. En el **Kárdex de la partida** puedes trasladar, registrar merma, enviar un conteo o revisar partidas derivadas. La inmovilización de una partida alcanza las existencias derivadas de ella. Cuando se infiere la bandeja por vencimiento, queda indicado en la venta.
6. Al conciliar una tanda, registra las porciones aptas y la disposición de sobrantes. La preparación deja un cierre con fecha, responsable, venta y merma vinculadas.

La cantidad base, el empaque, el proveedor principal y alterno, los días y la vigencia se mantienen en **Catálogo y proveedores**. El artículo conserva su código al archivarlo. El sistema bloquea el cambio de método cuando quedan existencias.

## Sugerencia antes de la próxima entrega

Abre **Qué comprar**. Elige artículo, proveedor, llegada y fin de cobertura. Indica demanda diaria respaldada o estimación desde porciones previstas y dos o más tandas comparables. La segunda modalidad descuenta porciones listas con vigencia documentada antes de convertir el faltante a insumo. Después descuenta el insumo libre y considera entregas a tiempo.

El cálculo ajusta por vencimientos y calcula el primer faltante por fecha. El resultado muestra la cantidad redondeada al empaque, el precio estimado si existe, el faltante residual y el día para solicitar. Revisa **Ver cálculo por día**. Puedes cambiar la cantidad, posponer, descartar o preparar un pedido local. El pedido requiere autorización y la recepción posterior cambia la próxima proyección.

Ejemplo de control. Cuatro kilos al día durante tres días, dos de seguridad, cinco libres y tres en camino a tiempo requieren seis kilos o tres empaques de dos. Si la entrega se retrasa hasta después de la cobertura, se requieren nueve kilos y se proponen cinco empaques.

## Simulador y administración

En **Mostrador → Configurar caja**, el perfil autorizado de práctica selecciona el próximo resultado. La aceptación ordinaria se aplica a datos válidos. Para crédito fiscal de práctica ingresa razón social, actividad y dirección ficticias y un registro con prefijo FICT-. En el ticket puedes recuperar una demora o vincular una corrección al comprobante rechazado. La invalidación conserva el historial académico. El reintegro monetario y el retorno físico se registran en devolución.

En Windows el servidor usa OPcache en memoria compartida con respaldo en disco. Los comandos Artisan del arranque conservan su caché en disco. Extrae el ZIP en una ruta corta y abre el lanzador desde la carpeta extraída.

La recuperación local usa `php artisan happyday:simular-pendientes`. Para ejecución periódica, arranca `php artisan schedule:work` desde la instalación. Un documento académico demorado se recupera desde su ticket. El historial y los identificadores previos siguen disponibles tras reiniciar.

En **Configurar caja → Datos por confirmar** registra estado, fecha, fuente y responsable del relevamiento. Los asuntos por confirmar incluyen equipos, responsables, política contable, etiquetas, frecuencia de conteo, presentaciones y acuerdos de repostería. Los usuarios se asignan desde **Ficha del caso → Administrar accesos**. En la instalación existente un administrador puede asignar **Responsable de la empresa** a la cuenta individual que corresponda. El perfil académico se ensaya en el expediente de demostración.

| Perfil | Acciones y alcance |
|---|---|
| Caja | Mostrador, turno propio, venta propia, abono autorizado de sus ventas, reimpresión, conteo y relevo. Los endpoints de compras, resumen gerencial e informes están restringidos. |
| Gerencia | Configura catálogo, turnos y tolerancias, aprueba pedidos, devoluciones y diferencias, consulta los turnos del expediente y prepara reposición. |
| Recepción y cocina | Ve pedidos autorizados y partidas del expediente, recibe cantidades, prepara porciones, envía conteo y registra merma o movimientos físicos. |
| Contabilidad | Publicación y rectificación contable, conciliaciones, mayor, resúmenes históricos, recepción y obligaciones. |
| Ingeniería económica | Edita supuestos y compara opciones. Puede simular resultados si también tiene acceso al expediente de práctica. |
| Revisión y administración | Revisión de la defensa, controles independientes según rol y gestión de usuarios con permiso de administración. |

## Recorridos para defender

| Recorrido | Ruta, clases, tablas y cálculo |
|---|---|
| Venta → turno → informe diario | POST `/casos/{case}/mostrador/cobrar`, CobrarRequest y CobrarVenta. `pos_sales`, `pos_sale_lines`, `pos_tenders`, `stock_moves`, `entries` y `academic_documents`. El precio total se guarda en centavos y el cierre suma el efectivo aplicado neto del vuelto. |
| Recepción → existencia → recomendación | POST `/inventario/pedidos/{order}/recibir`, Compras y Kardex. `stock_orders`, `stock_receipts`, `stock_lots`, `stock_moves` y `stock_suggestions`. Presentación × cantidad aceptada. Reposicion resta existencia utilizable y pedidos a tiempo de la demanda más seguridad. |
| Supuesto → flujo → indicador | POST `/inversion/corridas`, GuardarCorrida, FlujoIncremental, CompararAlternativas y ReportService. `scenario_versions`, `annual_rows`, `indicators` y `reports`. El VPN descuenta el flujo de cada año con la TMAR. El umbral iguala el VPN de referencia y, con costo evitable respaldado, también se presenta en kg/mes. |

La pantalla **Contabilidad → Cuenta T** permite abrir el asiento originado en recibo, ticket o ajuste. El servicio MayorOperativo enlaza `operational_sources` con movimientos. La vista de defensa conserva los resultados de una versión guardada.

## Cobertura y procedencia

| Requisito | Fuente y aplicación | Comprobación |
|---|---|---|
| Comida a la vista, combos y venta rápida | Estudio GEM pp. 19–39 y 63–68. Catálogo sintético, mostrador y ejemplos de bebida y porciones. | Pruebas de caja en PostgreSQL y recorrido Edge. |
| Compras, plazos y seguimiento de pollo | GEM tabla 8 pp. 28–29, SGA pp. 14–19. Proveedor, presentación, recepción, partida y preparación. | Recepción parcial y concurrente, dos partidas crudas y disposición de porciones. |
| Medición de merma y ahorro | SGA pp. 99–105. Pérdida fechada, trazabilidad y supuestos de inversión versionados. | Caso de tanda, inmovilización y escenarios académicos. |
| DTE de práctica | Documentación de DGII y reforma, consulta del portal el 27/11/2026. Los campos de receptor y bases sirven a una representación académica. Versión interna **HD-SIM-1** para factura y crédito fiscal simulados. | Aceptación, rechazo, corrección, demora, invalidación, PDF y JSON. |
| Conciliación y cierre | Guía UES y dossier. Partida doble, cuenta T, estados, conciliación y snapshot. | Suite anterior más cierre exacto, diferencia aprobada y borrador de recepción. |
| Roles, aislamiento y continuidad | Encargo §§4, 12 y 13. Policies y claves por expediente. | Suite PostgreSQL, copia restaurada y accesos directos por perfil. |

Fuentes externas consultadas. [Normativa DGII](https://www.transparenciafiscal.gob.sv/downloads/pdf/700-DGII-MN-2023-002.pdf) · [Reforma DTE publicada por Hacienda](https://www.mh.gob.sv/wp-content/uploads/2022/10/Reformas-DTE-D.O.-20-09-2022.pdf) · [Portal de documentación](https://factura.gob.sv/2020/09/02/ent1/) · [Recuento en Loyverse](https://help.loyverse.com/es/help/how-work-inventory-count). El enlace original de libros IVA respondía 404 en la consulta. Los libros de práctica siguen el desglose interno de las ventas y del mayor.

## Validación abierta

El equipo debe confirmar físicamente el procedimiento de recepción, las etiquetas usadas por cocina, los límites de conservación, precios y conversiones reales, el contrato de repostería, la impresora del local y el tratamiento contable. Primer dato por confirmar en una migración real es el saldo inicial conciliado. Los lotes de análisis de versiones anteriores permanecen como antecedentes de costo.

La salida digital usa costo por partida y el kárdex muestra todas sus entradas y salidas. El promedio móvil y una política fiscal empresarial requieren confirmación contable. Un reembolso superior a la obligación pendiente de un proveedor requiere tramitar separadamente su recuperación. La ficha de materias conserva la carta y la memoria independiente como requisitos de defensa. Para completar la exposición real aún se necesitan las firmas, respaldos y valores observados de la cafetería.

