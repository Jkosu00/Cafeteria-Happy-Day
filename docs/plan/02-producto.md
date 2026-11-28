# Producto, permisos y navegación
La propietaria necesita saber cuánto tendría que ahorrar al mes para justificar una compra. El responsable contable necesita explicar de dónde salió el costo del pollo descartado. El estudiante de Ingeniería necesita defender por qué la inversión mayor podría rendir menos. Las tres vistas operan sobre el mismo expediente y versión.

| Módulo y ruta de pantalla | Operación y salida observable |
|---|---|
| Inicio /inicio | Seleccionar periodo y espacio. Mostrar siguiente pendiente accionable, cobertura de datos clave y última corrida con fecha. Si aún faltan saldos, abrir captura de apertura |
| Expediente /caso | Editar empresa, giro, proceso actual, pregunta de inversión, alternativas, contacto privado, equipo mixto y responsables. Adjuntar carta y producir ficha B |
| Evidencia /evidencias | Subir respaldo privado, clasificar, localizar página, vincular muchos datos y anotar alcance. Revisar fuentes en paralelo y explicar discrepancias |
| Contabilidad /periodos | Apertura, captura rápida de venta/compra/pago, borrador del asiento generado, importación, diario, mayor en T, conciliación, ajustes, hoja de trabajo, estados y cierre |
| Producción /costos | Crear receta y lote, registrar insumos, horas, porciones y pérdidas. Comparar estándar y real. Rastrear costo de merma y asignar costos por alternativa |
| Bitácora /lotes/{lote}/controles | Anotar etapa, hora, lectura, unidad, instrumento, responsable y evidencia; asociar desviación y descarte medido. Listar controles pendientes del turno. Corregir con motivo y conservar histórico |
| Inversión /alternativas | Crear referencia R, controles con equipo existente C y paquetes A/B definidos en 10. Capturar equipos, supuestos, inversión, costos, capacidad, rescates y documentos; duplicar como escenario sin sobrescribir base |
| Evaluación /evaluaciones | Elegir periodo cerrado o demo, tasa y horizonte, métodos y régimen de simulación. Previsualizar flujo y guardar corrida inmutable con tablas por año |
| Comparador /comparar | Mostrar factibilidad técnica, VPN, CAUE, TIR, B/C, flujo antes/después de impuesto, umbral mensual y diferencia frente a continuar. Abrir fórmula y soportes de una cifra |
| Control /verificacion | Transcribir memoria manual independiente por indicador y alternativa, adjuntar hojas firmadas o revisadas y contrastar diferencias. Resolver observaciones sin editar el histórico |
| Informe /informes | Seleccionar corrida, instantánea del periodo, anexos y conclusiones. Vista previa de PDF, exportación tabular y paquete para defensa con permisos de lectura |
| Administración /equipo | Invitar, asignar roles por caso, revocar acceso, consultar auditoría y archivar casos. Acceso mediante cuentas individuales |

| Rol | Puede hacer | Límite |
|---|---|---|
| Administrador de caso | Gestionar ficha, equipo y acceso | Los permisos contables/económicos se asignan explícitamente |
| Contabilidad | Capturar y conciliar, aprobar asientos, revisar costos y cerrar mes | No cambia cálculos históricos |
| Ingeniería económica | Construir escenarios, calcular y justificar elección | No modifica asientos publicados |
| Propietaria o responsable | Consultar conclusiones y aportar/confirmar evidencias propias | Contactos, sueldos y documentos privados según permiso |
| Revisor/docente | Lectura del caso autorizado y observaciones sobre control | Descarga de anexos sensibles solo con permiso específico |

**Estados.** Periodo abierto → en revisión → cerrado. Se puede devolver a abierto con motivo antes de cerrar. Reabrir un mes cerrado crea revisión e invalida para nuevas emisiones las corridas dependientes; preservar informes ya emitidos con marca de versión anterior. Escenario borrador → calculado → contrastado → publicado. Cambiar una entrada genera nueva versión. Un error posterior a publicación se corrige por sustitución enlazada.

**Tres extras que entran en el producto.** (1) «¿Y si hay menos merma?» duplica un escenario, permite variar beneficio ±20 % y compara ambos sin tocar el original. (2) «Explicar esta cifra» muestra fórmula con números, origen, responsable y salto al asiento o supuesto. (3) «Modo defensa» ofrece una vista de lectura con tipografía grande, cronología de decisión y anexos anonimizados. El expositor puede volver desde el documento al mismo indicador. En móvil, conservar el nombre de la alternativa al desplazarse por indicadores.
