# Cómo implementar, modificar y defender el código

Una instalación Laravel, una base PostgreSQL, una interfaz Blade y un motor PHP. La contabilidad y la evaluación comparten identificadores de caso, periodo y evidencia. Conservar las tablas de 07 porque representan hechos diferentes. Mantener cortos los recorridos entre esas tablas. Un controlador por recurso, modelos Eloquent para persistencia, servicios concretos para reglas con significado contable o económico. Usar Policies, FormRequests y migraciones propias de Laravel. Incorporar una interfaz PHP solo cuando existan implementaciones alternativas reales.

| Responsabilidad | Ubicación propuesta | Ejemplo de cambio localizado |
|---|---|---|
| Navegación y permisos | routes/web.php, app/Policies, recursos Blade | Añadir «Bitácora» al menú sin tocar el motor |
| Presentación | resources/views/{contabilidad,costos,inversion,informes}, resources/css/happy-day.css | Ajustar los colores copiando los tokens de identidad/tema.css |
| Validación de entrada | app/Http/Requests, por ejemplo GuardarLecturaRequest | Permitir otra unidad compatible en un instrumento |
| Partida doble y cierre | app/Services/Contabilidad/PublicarAsiento.php y CerrarPeriodo.php | Cambiar validación de cierre y probar un mes descuadrado |
| Costo de producción | app/Services/Costos/CostearLote.php | Cambiar base de reparto de CIF; repetir prueba de $52.50 |
| Economía | app/Services/Inversion/FlujoIncremental.php, Depreciacion.php, Indicadores.php, CompararAlternativas.php | Cambiar regla de rescate o agregar método de depreciación sin editar formularios de asientos |
| Guardar y leer resultados | app/Http/Controllers/EvaluacionController.php, modelo Corrida, relaciones a filas e indicadores | Versionar motor y guardar entradas/fuentes en una sola transacción |
| Pruebas | tests/Unit/Inversion y tests/Feature | Primero verificar números sin HTTP; después comprobar permisos, persistencia y exportación |

**Tres recorridos para la defensa.**

1. *Publicar un asiento.* Formulario con débito y crédito → POST a publicar → Policy y FormRequest → PublicarAsiento bloquea cabecera y periodo, comprueba las líneas y cuadra ambos lados → commit → el mayor se consulta por suma de líneas publicadas. Mostrar que un centavo de diferencia revierte la operación entera.
2. *Explicar por qué gana una alternativa.* Seleccionar periodo y alternativas → controlador reúne los supuestos versionados → FlujoIncremental construye años 0…n → Indicadores descuenta y calcula → CompararAlternativas comprueba servicio, factibilidad y VPN → guardar corrida → Blade presenta el resultado. Para explicar un valor, abrir su fila anual y seguir la dependencia hasta el lote, la tarifa o la cotización. En la prueba 05 cambiar beneficio −20 % y ejecutar como versión nueva. Abrir la versión original para demostrar reproducibilidad.
3. *Registrar una pérdida.* Pantalla del lote → guardar evento con causa y kg en la misma transacción que su línea de pérdida cuando corresponda → CostearLote valora según etapa → enlace al supuesto económico con fracción evitable confirmada. Un lote sin desperdicio puede tener muchas lecturas. Una lectura fuera de rango exige seguimiento humano; por sí sola no genera un gasto ni una venta.

**Modelo adicional mínimo.** batch_events(id, case_id, batch_id, event_key, kind, stage, observed_at, value, unit, instrument, actor_id, evidence_id, correction_of); unique(case_id,event_key). Para cobertura registrar controles esperados por etapa/lote con indicador de realizado. losses.event_id es opcional y único si el evento crea una pérdida. Para evaluar capacidad usar alternative_checks(alternative_id, scenario_version_id, criterion, state, evidence_id, note). Las reglas usan la colección de alternativas de la corrida. Agregar C o un futuro modelo por formulario no requiere una clase PHP nueva. Añadir índices y controles de pertenencia al caso según 07.

**Parámetros modificables sin desplegar.** TMAR, vidas útiles, rescate, tarifa, merma, horizonte, régimen hipotético, precios y fuentes pertenecen a la versión del escenario. Color y tipografía se cambian en CSS. Los algoritmos y reglas de cierre son código con pruebas y versión. Las vistas reciben resultados ya calculados. Trabajar con migraciones incrementales, conservar snapshots anteriores y etiquetar la versión presentada.

**Arranque previsto para el repositorio final.** Entregar .env.example, compose.yaml con app y db (worker cuando los informes se encolen), README con los nombres efectivos de servicios, preparación de dependencias, APP_KEY, migraciones, compilación, cuenta de demostración y comando de pruebas. Probar desde un clon limpio. No reutilizar credenciales ni contenido de SmartAulaUES. La guía de instalación del código final debe contener los comandos que el equipo haya ejecutado.

**Pruebas de aceptación específicas de esta revisión.**

- R/C/A/B aparecen desde datos. C con subtotal 138.95 y mantenimiento desconocido muestra la celda pendiente; el comparador permite ver A/B y evita publicar un ganador global.
- Al cambiar A por un modelo con otra capacidad se conserva la corrida histórica y se recalculan únicamente escenarios nuevos.
- Dos mediciones válidas del mismo lote y un único descarte producen una sola pérdida. Un reintento con el mismo ID tampoco duplica costos.
- Si C y A alcanzan el mismo beneficio y C tiene costos presentes totales menores para igual servicio, gana C. Si ninguna satisface el servicio requerido, mostrar «Revisar alternativas».
- Con un evento observado de dos programados, cobertura = 50 %. Con cero programados, mostrar «Sin base». Una causa ajena a almacenamiento queda excluida del beneficio atribuido al congelador.
