# Del cuaderno al flujo de inversión
**Unidad de trabajo.** Empresa, periodo mensual, USD y fecha local. Conservar fecha de operación, devengo y pago cuando difieran. El libro registra hechos ocurridos. Un escenario futuro nunca genera asiento automáticamente. Aceptar cierres diarios agregados con origen identificable. Si un ticket ya integra un cierre, vincularlo como detalle y evitar duplicar ingreso.

| Hecho | Debe | Haber | Prueba de consistencia |
|---|---|---|---|
| Apertura | Activos con saldo deudor | Contraactivos, pasivos y patrimonio según naturaleza | Saldos fechados y comprobados; saldo desconocido queda pendiente |
| Venta contado / crédito | Caja o clientes | Ventas y tributo cobrado cuando aplique | Cobranza posterior cancela clientes |
| Compra de insumo | Inventarios y tributo recuperable aplicable | Bancos/caja o proveedores | Pago posterior cancela proveedor |
| Consumo y producción | Producción en proceso | Inventario de materiales, MOD y CIF aplicados mediante cuentas puente | Costo transferido a terminados y al vender a costo de ventas |
| Pérdida anormal | Pérdida identificada | Inventario correspondiente | Lote y cantidad disponibles; excluirla del costo normal del lote |
| Nómina devengada | Costo de producción o gasto de periodo | Obligaciones laborales | Distribución por horas conciliada con nómina total |
| Depreciación de activo real | CIF o gasto | Depreciación acumulada | Activo, método, fecha de uso y periodo únicos |
| Aporte / retiro | Efectivo / retiros | Capital / efectivo | Excluir de resultados |
| Anticipo y ajuste | Pagos anticipados y luego gasto al consumir | Caja y luego pagos anticipados | Fecha y saldo por aplicar |

Catálogo inicial del libro: 1101 caja, 1102 bancos, 1103 clientes, 1104 inventarios, 1201 equipo, 1202 depreciación acumulada, 2101 proveedores, 2102 obligaciones, 3101 capital, 3102 retiros, 4101 ventas, 5101 costo de ventas y 5102–5105 remuneraciones, servicios/alquiler, otros y depreciación. Añadir cuentas auxiliares para producción en proceso, terminados, pérdida, impuestos y anticipos con naturaleza, padre y agrupación de estado. Registrar reventa comprada por identificación o promedio consistente. Si Lorena confirma consignación, controlar unidades ajenas y liquidación al proveedor; reconocer comisión o ingreso atendiendo al contrato revisado.

**Publicación.** Una cabecera y ≥2 líneas, cada línea tiene un único lado positivo. Debe = haber al centavo, cuenta activa imputable, fecha dentro del periodo abierto y mismo caso. Publicar atómicamente con identificador único. Corrección mediante reversión simétrica enlazada y nuevo asiento. En conciliación bancaria separar partidas en tránsito de diferencias que sí exigen ajuste. Una conciliación fallida obliga a documentar y resolver antes de cerrar.

**Hoja de trabajo.** Por cuenta, presentar pares debe/haber de balanza sin ajustar, ajustes, balanza ajustada, resultados y situación financiera. Transferir utilidad o pérdida entre las dos últimas parejas para cuadrarlas. Mostrar cada cuenta T con apertura, movimientos, contrapartida y saldo acumulado. Emitir resultados, cambios en patrimonio, situación financiera y flujo de efectivo por operación, inversión y financiación. Conciliar activo = pasivo + patrimonio; patrimonio final = inicial + aportes − retiros + resultado; caja inicial + flujo neto = caja final. Nunca compensar diferencias automáticamente contra capital. El residual del ejemplo solo existe en demo.

**Sistema de costos elegido.** Costeo por proceso controlado por lote con ficha estándar por receta. Separar materia prima (MP), mano de obra directa (MOD), costos indirectos de fabricación (CIF), administración y venta. Clasificar fijo/variable y evitable/no evitable por rubro. Medir MP por kg o unidad base; validar conversiones del mismo insumo (1 kg = 1,000 g). MOD = horas directas × costo/hora. Distribuir CIF de producción por horas de cocina: tasa predeterminada = presupuesto de CIF / horas de capacidad normal; CIF aplicado = tasa × horas del lote. Mostrar CIF real, aplicado y diferencia. Registrar la porción de energía, alquiler y nómina destinada a producción una vez. Asignar empaques al canal para llevar si se conoce. Consumo periódico de control = inventario inicial + compras netas − inventario final, ajustado por traslados; separar WIP y terminados si quedan al cierre. Merma normal queda absorbida por porciones buenas; anormal se segrega. Si quedan porciones sin terminar, trasladar su costo a proceso con porcentaje de avance documentado para conversión y materiales incorporados. No dividir todo entre porciones terminadas cuando quedan costos en proceso.

**Caso del dossier.** 30 porciones aptas, MP $37.50, MOD 2.8 h × $3 = $8.40, CIF $4.50, diez empaques × $0.21 = $2.10. Costo total con empaque $52.50; promedio $1.75. Desglosado por canal, porción sin empaque $1.68 y para llevar $1.89. Prueba: 20 × 1.68 + 10 × 1.89 = 52.50. Comparar costo real con costo estándar permitido para la producción efectiva, guardar variaciones de precio, cantidad, eficiencia y CIF.

**Puente económico.** Desde cada pérdida enlazar lote, unidades, costo recuperable y causa. Beneficio anual = costo evitable por incidente × frecuencia documentada × fracción evitada × periodos/año. Para una venta adicional usar margen incremental, limitado por capacidad y demanda. Una misma porción no puede contarse simultáneamente como pérdida evitada y venta a precio completo. Costos asignados como alquiler no desaparecen por reducir la merma. Cada alternativa hereda el costo verificado y agrega sus diferencias de energía, mantenimiento, manejo y salvamento.

## Aplicación del costeo a las dos inversiones

| Costo incremental anual del proceso | A · GF230 | B · GF300 | Regla para sustituir el supuesto |
|---|---:|---:|---|
| Electricidad | 144.54 | 168.63 | kWh/día medidos × días de operación × tarifa incremental |
| Mantenimiento y calibración | 60.00 | 72.00 | Plan del proveedor, frecuencia y precio por servicio |
| Insumos recurrentes | 48.00 | 48.00 | Cantidad adicional × costo unitario por periodo |
| Tiempo de control imputado | 78.00 | 78.00 | 0.5 h/semana × 52 × $3.00, marcar si existe pago incremental |
| Total costo económico recurrente | 330.54 | 366.63 | Conciliar con costos anuales del flujo |
| Merma evitada esperada | 540.00 | 600.00 | Reemplazar hipótesis por datos de pérdida y eficiencia medida |
| Beneficio operativo neto | 209.46 | 233.37 | Alimentar los años 1 a 5 antes de rescate |

Si se necesita costo por porción bajo A o B, capturar volumen anual comparable Q de porciones aptas y costo anual base del mismo proceso. Mostrar (costo base + costos incrementales − merma recuperada)/Q si el costo base ya incluye esa merma. Si Q falta, calcular el total anual y señalar la cantidad pendiente. El total de 30 porciones corresponde a un lote de prueba, no al volumen anual.

**Lectura del mes modelo.** Si las compras son el único costo variable y se consumen en el mes, margen de contribución = (13,500−7,150)/13,500 = 47.04 %. Costos fijos asumidos = 3,690 + 2,000. Ventas de equilibrio = costos fijos / margen de contribución ≈ $12,096.85 por mes. El panel debe distinguir este equilibrio del negocio del ahorro mínimo que justifica un congelador. Si el margen es cero o negativo, mostrar que no existe ese umbral positivo.
