# Arquitectura que debe construir el agente
**Base comprobada directamente en SmartAulaUES** en el commit afb3a84cc009c70f4a9c2f94f50a5896700eda5c. composer.json exige PHP ^8.4, Laravel ^13.17, Fortify ^1.41, DOMPDF ^3.1, BCMath, intl, mbstring, pdo_pgsql y zip. package.json usa Node 24, Bootstrap 5.3.8, Sass y Vite 8. compose.yaml fija PostgreSQL 17. Adoptar monolito MVC con Blade, componentes reutilizables, Eloquent, migraciones, autenticación por sesión, Docker Compose y PHPUnit 12. Crear proyecto propio con esos patrones y registrar sus lockfiles. El repo original declara licencia propietaria. La asistencia universitaria, QR y entidades de aula no pertenecen al producto.

**Adiciones propuestas.** PhpSpreadsheet para lectura XLSX con listas permitidas y lectura de valores literales; CSV nativo para plantillas masivas. Chart.js para sensibilidad y flujos con tabla HTML equivalente. DOMPDF para informes privados y CSS de impresión propio. Comprobar compatibilidad con PHP/Node al resolver dependencias. Evitar una segunda implementación financiera en JavaScript: la previsualización solicita el motor PHP.

| Entidad (PK id salvo pivotes) | Relaciones, campos e invariantes |
|---|---|
| cases, memberships, periods | empresa, ámbito, moneda, zona; unique(caso,usuario,rol); periodo inicio/fin, estado, revisión; impedir solapes por caso |
| evidence, inputs, input_sources | archivo privado, hash, origen primario, clase, localizador, autor, fecha y visibilidad; dato tipado con valor nullable, unidad, vigencia, naturaleza y versión; pivote dato↔evidencia con qué confirma |
| movements, accounts, entries, lines | movimiento externo único por caso y fuente, fecha/devengo/pago; cuenta única por caso+código; asiento con tipo, fecha, estado y reversión; líneas de débito/crédito y FK al origen |
| reconciliations, stock_counts | periodo, saldo libro/observado, ajustes y responsable; conteos fechados por insumo, ubicación, unidad y cantidad |
| items, recipes, batches, batch_lines, losses | unidad base, conversión, versión de receta, lote, porciones buenas, WIP, MP/MOD/CIF, causa y cantidad descartada; FK al costo y evidencia |
| alternatives, scenario_versions, assets, flow_items | ámbito y caso, referencia/base, alternativa, horizonte, TMAR, moneda y perspectiva; activo capitalizable y vidas; cada flujo tiene t, categoría, importe, variable y fuente |
| runs, run_inputs, annual_rows, indicators | congelar entradas, procedencia, método y versión de motor; fila anual por corrida/alternativa/año/método/perspectiva. Indicador conserva fórmula y dependencias |
| controls, reports, audit_events, import_batches | corrida y resultado manual independiente, tolerancia, diferencia y revisor; reporte con instantánea, hash y estado; auditoría append-only; lote de importación con hash y resultado |

Montos contables numeric(18,2), cantidades numeric(18,6), tasas/factores con al menos 10 decimales internos. Fechas contables DATE, eventos timestamp con zona. En tablas dependientes usar FK compuesta caso + id o garantías equivalentes contra cruces. Índices por caso/periodo/fecha, FK y código de anexo. IDs técnicos no son números de asiento. Numeración por periodo al publicar con bloqueo. Privacidad: nominalizar nómina con códigos y mantener contacto solo en ficha restringida.

**Recorrido en Laravel.** Ruta con auth → Policy del caso/acción → FormRequest (forma y unidades) → servicio de aplicación (transacción y reglas de estado) → Eloquent/PostgreSQL. Motor económico puro recibe DTO de entradas normalizadas y devuelve flujos, factores, advertencias e indicadores. ReportService lee el snapshot calculado. No recalcular cifras históricas con datos actuales. Seeders separados para catálogo y demostración. Validar server-side cada transición.

| Acción | Método y ruta orientativa | Respuesta/semántica |
|---|---|---|
| Cargar y confirmar importación | POST /casos/{c}/importaciones; POST /importaciones/{id}/confirmar | Previsualización con errores por hoja/fila y hash; confirmar una vez, todo o nada |
| Publicar y revertir | POST /asientos/{id}/publicar o /revertir | Transacción, control de versión e idempotencia; rechazar periodo cerrado |
| Cerrar y revisar | POST /periodos/{id}/cerrar o /reabrir | Validar saldos, conciliaciones, ajustes y permisos; reabrir exige motivo |
| Simular y fijar versión | POST /escenarios/{id}/calcular | Snapshot con referencias y hash de entradas; reintento devuelve misma corrida |
| Anotar control | POST /corridas/{id}/controles | Valor, unidad, adjunto, autor y diferencia calculada |
| Emitir y consultar | POST /corridas/{id}/informes; GET /indicadores/{id}/origen | PDF privado / cadena completa de fuentes autorizadas |

Errores JSON o equivalentes Blade: 422 campo/causa/remedio, 403 permiso, 404 recurso fuera de alcance, 409 versión obsoleta o transición conflictiva. Al guardar usar versión optimista y bloqueo al cambiar estado. Auditoría incluye usuario, fecha, motivo y cambios. Sesiones y CSRF de Laravel, consultas parametrizadas, políticas también en descargas, MIME detectado y tamaño limitado (propuesta 10 MB por evidencia); archivos privados con nombres generados. Escapar datos en Blade y neutralizar fórmulas en exportaciones CSV. El modo defensa excluye datos privados en servidor.

**Importación del libro recibido.** Encabezados en fila 4. «Inicio» es índice. «Base GEM», «Estados modelo» e «Inversion» alimentan únicamente la demo; recalcular derivados. «Movimientos» acepta ID, fecha, concepto, monto, pago/pendiente, tipo y evidencias. «Diario» agrupa líneas por ID de asiento, valida cuenta y vínculo a movimiento; la columna diferencia se recalcula. «Balanza» aporta catálogo y aperturas revisadas, sus fórmulas son controles. «Evidencias» crea pendientes; una columna de soporte solicitado jamás cuenta como documento recibido. Ignorar filas vacías con fórmulas de plantilla, descartar macros/enlaces externos y no ejecutar fórmulas del archivo. No generar un asiento por movimiento si ya entró su diario. Permitir CSV UTF-8 con las mismas cabeceras para captura nueva. Vista previa indica altas, coincidencias y conflictos antes de confirmar.

**Operación.** Servicios app, postgres, worker y frontend de compilación. Variables de entorno para credenciales, APP_KEY, zona y disco privado. Migración y seed de catálogo al instalar; demo por comando explícito. CI levanta PostgreSQL real, ejecuta pruebas de dominio, integración y build de assets. Respaldar BD y documentos en conjunto, restaurar en una instalación limpia y verificar un hash, un asiento y una corrida antes de la defensa.
