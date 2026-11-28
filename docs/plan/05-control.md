# Caso reproducible · control independiente de la demostración

Datos de la Base documental, pp. 10–13. Todas las proyecciones son hipótesis del expediente. Este control reproduce sus convenciones y sirve para pruebas de aceptación. En el expediente real el equipo debe hacer otra memoria desde sus propios datos y adjuntarla sin copiar resultados de la app.

| Entrada USD salvo indicación | A · GF230 | B · GF300 |
|---|---:|---:|
| Precio + instalación | 339 + 45 | 459 + 65 |
| Medición + protección + reserva | 98.70 + 40.25 + 35 | 98.70 + 40.25 + 45 |
| kWh/día × 365 × $0.22 | 1.80 | 2.10 |
| Mantenimiento + insumos + control anual | 60 + 48 + 78 | 72 + 48 + 78 |
| Beneficio anual por merma | 45/mes × 12 | 50/mes × 12 |
| Rescate / capital de trabajo | 55 / 0 | 75 / 0 |

Cada flujo llega al final del año. Factor P/A = 3.6047762, P/F = 0.5674269; el inverso de P/A convierte valor presente en anualidad. La inversión económica contiene consumibles y reserva; para depreciar se toma únicamente compra e instalación.

## Alternativa A

| Año | Flujo | P/F al 12 % | Valor presente | Lineal | Dígitos | Libro final por dígitos |
|---:|---:|---:|---:|---:|---:|---:|
| 0 | -557.95 | 1.000000 | -557.9500 | 0.00 | 0.00 | 384.00 |
| 1 | 209.46 | 0.892857 | 187.0179 | 65.80 | 109.67 | 274.33 |
| 2 | 209.46 | 0.797194 | 166.9802 | 65.80 | 87.73 | 186.60 |
| 3 | 209.46 | 0.711780 | 149.0895 | 65.80 | 65.80 | 120.80 |
| 4 | 209.46 | 0.635518 | 133.1156 | 65.80 | 43.87 | 76.93 |
| 5 | 264.46 | 0.567427 | 150.0617 | 65.80 | 21.93 | 55.00 |

1. VPN = −557.95 + 209.46 × P/A + 55 × P/F = **$228.31**.
2. TIR: ensayar 20 % (VPN 90.57) y 30 % (VPN -32.98). Dividir el intervalo y conservar la mitad donde cambia el signo hasta VPN ≈ 0. TIR **26.97 %**.
3. CAUE = (557.95 + 330.54 × P/A − 55 × P/F) / P/A = **$476.66/año**. Valor anual neto = 63.34.
4. B/C = (540 × P/A + 55 × P/F) / (557.95 + 330.54 × P/A) = **1.131**.
5. Simulación fiscal lineal: flujo operativo = 209.46 − 0.25 × (209.46 − 65.80) = 173.5450. VPN = −557.95 + 173.5450 × P/A + 55 × P/F = **$98.85**. Conservar decimales de flujo al descontar.
6. Si cae el beneficio 20 %, VPN = -161.00. Beneficio mínimo mensual = CAUE / 12 = **$39.72**.

## Alternativa B

| Año | Flujo | P/F al 12 % | Valor presente | Lineal | Dígitos | Libro final por dígitos |
|---:|---:|---:|---:|---:|---:|---:|
| 0 | -707.95 | 1.000000 | -707.9500 | 0.00 | 0.00 | 524.00 |
| 1 | 233.37 | 0.892857 | 208.3661 | 89.80 | 149.67 | 374.33 |
| 2 | 233.37 | 0.797194 | 186.0411 | 89.80 | 119.73 | 254.60 |
| 3 | 233.37 | 0.711780 | 166.1082 | 89.80 | 89.80 | 164.80 |
| 4 | 233.37 | 0.635518 | 148.3109 | 89.80 | 59.87 | 104.93 |
| 5 | 308.37 | 0.567427 | 174.9774 | 89.80 | 29.93 | 75.00 |

1. VPN = −707.95 + 233.37 × P/A + 75 × P/F = **$175.85**.
2. TIR: ensayar 20 % (VPN 20.11) y 30 % (VPN -119.36). Dividir el intervalo y conservar la mitad donde cambia el signo hasta VPN ≈ 0. TIR **21.24 %**.
3. CAUE = (707.95 + 366.63 × P/A − 75 × P/F) / P/A = **$551.22/año**. Valor anual neto = 48.78.
4. B/C = (600 × P/A + 75 × P/F) / (707.95 + 366.63 × P/A) = **1.087**.
5. Simulación fiscal lineal: flujo operativo = 233.37 − 0.25 × (233.37 − 89.80) = 197.4775. VPN = −707.95 + 197.4775 × P/A + 75 × P/F = **$46.47**. Conservar decimales de flujo al descontar.
6. Si cae el beneficio 20 %, VPN = -256.72. Beneficio mínimo mensual = CAUE / 12 = **$45.93**.

## Resultado parcial para R/A/B en la demostración

La alternativa C de la reevaluación requiere mediciones adicionales. Este control del dossier conserva tres opciones. En el escenario de referencia, A crea $52.46 más de valor presente que B. El equipo B exige $150 adicionales al inicio. Para igualar A, B necesita beneficio bruto adicional anual de (150 − 20 × P/F)/P/A + (366.63 − 330.54) ≈ $74.55; el caso propone $60. Con merma evitada 20 % menor, continuar tiene VPN incremental cero y supera a ambos. La validación de capacidad y merma puede cambiar el orden.

## Control contable del mes modelo

Cargar únicamente en demo. Apertura: caja 200 + equipo 25,000 contra capital 25,200. Venta de contado 13,500. Compra de contado a inventario 7,150 y ajuste de consumo de 7,150. Nómina pagada 3,690 y gastos generales de contado 2,000. Últimos dos pagos se cargan a gasto. Resultados: ventas 13,500 − 12,840 = 660. Caja 200 + 660 = 860. Activo y patrimonio final 25,860. Balanza ajustada antes de cierre de resultados 38,700 por lado. El supuesto de consumo total y la apertura por residual pertenecen exclusivamente a este control.
