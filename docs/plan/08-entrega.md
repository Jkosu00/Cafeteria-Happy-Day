# Cobertura, aceptación y entrega académica
La columna de aceptación describe lo que deberá demostrarse cuando exista la app. Revisar la rúbrica definitiva cuando el docente la publique: en el PDF suministrado figura pendiente. El punto 7 de la lista 5.3 aparece vacío.

| Guía | Función o evidencia de cumplimiento | Prueba para aceptar |
|---|---|---|
| §§3–4, Anexos A/B | Equipo mixto, empresa real, decisión y autorización | Ficha de hasta cuatro integrantes según guía y organización docente, carreras y líderes contable/económico/desarrollo; carta firmada anexada |
| §4.2, §5.3.4 | Respaldo por dato clave | Desde el VPN llegar a costo, documento, página, tipo y origen; el sistema identifica duplicados, datos estimados y pendientes |
| §§5.1, 5.3.2 | Captura/importación y partida doble | Importar registros reales, reproducir diario, cuenta T, ajustes, hoja de trabajo y estados, documentar registro actual |
| §5.1 | Clasificación y sistema de costos | Mostrar proceso/lote, ficha estándar, consumo real, MOD, CIF, costo unitario y diferencia de cada alternativa |
| §5.2 | Equivalencias, tasas y decisión | Reproducir factores, flujo de años 0–5 y comparación contra continuar con unidades y tasa correcta |
| §§5.2, 5.3.3 | Depreciación y evaluación automática | Dos cuadros por activo, saldos inicial/final y acumulado; comparar antes y después de impuesto y analizar reemplazo o justificar faltantes |
| §§5.2, 5.3.3–5 | VPN, TIR, CAUE y B/C | Mostrar cuatro indicadores por alternativa, explicación del criterio, viabilidad técnica y recomendación razonada |
| §§4.2, 5.3.6 | Memoria manual independiente | Fórmula, sustitución, factor, tabla anual, unidad y resultado por indicador y alternativa; cotejo sobre los mismos datos, métodos y fechas |
| §§5.3.1, 6–7 | Software y entregables | Instalación limpia que captura, calcula, persiste y exporta; informe integrado, anexos y defensa conjunta |
| §§8–9 | Informe y evaluación | 15–25 páginas sugeridas más anexos, índices, evidencia numerada por cifra, capturas, manual breve, verificación y rúbricas impresas para cada docente |

**Secuencia de implementación con salidas verificables.**

1. Preparar Laravel/PostgreSQL y acceso. Crear ficha, espacios, roles y evidencias. Entregar recorrido «dato → dos soportes» con PDF privado y prueba de acceso denegado desde otro caso.
2. Entregar un mes demostrativo completo por interfaz y por importación: asientos, ajustes, cuenta T, balanzas y estados. Identificar un descuadre intencional y corregir mediante reversión.
3. Incorporar receta, lote y pérdida. Desde alternativa A abrir el costo del lote que sustenta un beneficio. Las fórmulas precargadas aceptan sustitución por mediciones reales.
4. Desarrollar motor, depreciación, impuestos, equivalencias y retiro. Ejecutar vectores de 05 y las pruebas límite de abajo. Agregar escenarios y recomendación técnica condicionada.
5. Implementar control manual, comparación, informe y modo defensa. Tomar capturas del sistema funcionando y restaurar el respaldo en otra instancia. Con registros reales completar el informe para el jurado.

**Pruebas a automatizar (PHPUnit + pruebas de interfaz).**

| Entrada/acción | Resultado esperado |
|---|---|
| Asiento 100.00 contra 99.99; cuenta inactiva; asiento fuera de mes | 422, sin publicación ni movimientos parciales |
| Dos publicaciones simultáneas, carga repetida del XLSX | Un asiento o lote efectivo, numeración sin colisión |
| Una fila inválida en lote de importación | Indicar fila, columna y remedio; no confirmar parcialmente |
| Saldo ausente, mes sin movimientos o cuenta con saldo cero | Distinguir «Pendiente», «Sin movimientos» y «0.00» |
| Mes demo completo y lote de 30 porciones | Caja 860, resultado 660, balance 25,860 y costo promedio 1.75 |
| Merma mayor a existencias o rendimiento cero | Rechazar egreso; impedir costo unitario indefinido |
| Tasa 0 %, tres años, -300 + 100/año | VPN 0, factores P/A=3 y A/P=1/3, TIR 0 % |
| Egresos puros; flujos −100,+230,−132 | Primer flujo sin TIR; segundo ambiguo (raíces 10 % y 20 %), advertencia y VPN |
| B/C con denominador 0; horizonte 0; rescate contable mayor que costo | Indicar sin razón calculable; rechazar los dos últimos |
| A y B de 05 e impuesto de prueba | Reproducir ambos cuadros y VPN antes/después. Método por dígitos termina exactamente en 55 y 75 |
| Mismo equipo A con $78 de oportunidad excluido de caja | Flujo operativo de caja antes de impuesto 287.46/año, conservar 209.46 como referencia económica |
| Vida económica de prueba: I=100, i=0, rescates por edad 80/50, O&M 10/30 | CAUE(1)=30, CAUE(2)=45; elegir un año bajo repetición comparable |
| Cambio de tasa, energía o evidencia tras publicar | Versión anterior reproducible; indicar revisión pendiente para nueva emisión |
| Usuario de otro caso solicita PDF o anexo directo | Denegar; exportación de defensa sin archivos privados |
| Simulación con una sola fuente, dos copias o cartas pendientes | Permitir análisis preliminar con marca, bloquear sello verificado y listar causas |
| Navegación por teclado, móvil y error de red durante guardado | Foco visible, sin pérdida de campos; reintento idempotente |

**Control cruzado.** Capturar cálculo elaborado fuera del motor; otra persona revisa la misma versión de entradas. Diferencia = app − manual. Umbrales propuestos: USD 0.01, TIR 0.01 puntos porcentuales, B/C 0.001. Comparar unidades homogéneas y registrar si excede tolerancia. Si discrepa, revisar signos, t=0, rescate, tasa y precisión de factores. Para emitir el informe verificado exigir responsable y diferencia resuelta por indicador y alternativa. El software puede imprimir el procedimiento calculado con etiqueta «aplicación» y mantener por separado la memoria independiente.

**Informe y defensa.** Portada, índice, introducción, marco conceptual, empresa y registro actual, desarrollo contable, análisis económico, aplicación con capturas/manual, resultados de verificación, recomendación, conclusiones y anexos. Generar índice de anexos y referencias desde cada cifra. Adjuntar carta firmada, ficha de roles, registros y evidencias permitidos, memoria manual y cuadro comparativo. Preparar rúbricas oficiales individual, grupal y de proyecto para cada docente. Nota de la guía: 50 % proyecto y 50 % defensa; dentro de defensa, 70 % individual y 30 % integración grupal. Calendario sugerido: semana 9 registro/carta; 10 cierre; 10–11 costos; 11–12 datos e inicio de app; 13–14 cálculo; 15 contraste; 16 informe; 17 defensa. 

**Guion de aceptación presencial.** El revisor importa un movimiento, abre su asiento, recorre el lote y rastrea el beneficio esperado a una pérdida documentada. Cambia la tarifa en una copia, compara la nueva decisión y abre la memoria de la corrida original. El equipo explica por qué varía el resultado y qué evidencia permitiría sostenerlo ante la propietaria.

## Integración de las investigaciones originales en la versión final
Seguir el contrato de datos y alternativas de 10 y los recorridos de código de 11. Para cerrar la entrega real, demostrar en este orden: (1) cierre de periodo con respaldos, (2) costo de lote y mediciones con equipo existente, (3) presupuesto actualizado de C y cotizaciones de A/B, (4) evaluación comparable y sensibilidad, (5) memoria independiente por alternativa calculada y (6) emisión del informe con versión y anexos. Conservar la demostración del dossier para regresión aun después de disponer de datos reales. La prueba de instalación incluye abrir la app desde una base vacía, sustituir el logo y la tarifa en sus ubicaciones documentadas y repetir los indicadores. 
