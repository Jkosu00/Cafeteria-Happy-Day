# Flujos operativos y pruebas

## Compra, producción y venta

1. Administración crea y autoriza un pedido. Recepción registra los artículos aceptados, los rechazos y el lote. Una entrega parcial deja el pendiente disponible en el historial.
2. Contabilidad abre el pedido y vincula la factura externa a la recepción registrada. El saldo por pagar queda asociado a ese proveedor. La factura no origina una segunda entrada física.
3. Cocina toma existencias de las partidas, declara rendimiento, registra sobrantes y clasifica la merma. Contabilidad puede asignar conversión respaldada antes de que la tanda tenga salidas.
4. Caja vende el producto. El combo descuenta sus componentes configurados. La venta conserva su clave de reintento y su referencia. Una reimpresión conserva el identificador del comprobante.
5. Caja entrega el cierre. Administración aprueba diferencias y devoluciones solicitadas. Contabilidad coteja efectivo, tarjeta y transferencia. Las diferencias conciliadas conservan el respaldo y el responsable.

## Reposición

Qué comprar proyecta existencias con consumo, caducidad, entregas autorizadas, reservas, presentación, costo y presupuesto. El pedido generado al aceptar una sugerencia pasa por autorización. Un precio faltante impide estimar el desembolso de compra. Una presentación pendiente impide transformar el faltante a paquetes de forma fiable.

## Fuentes y datos pendientes

GEM pp. 29, 64–71 y SGA pp. 14–21 sustentan la oferta, proveedores, horarios y conservación. Los cuatro combos estudiantiles y sus variantes conservan precios históricos de GEM. La presentación de compra vigente, las cantidades disponibles, el costo de conversión, la comisión bancaria y la atribución de merma requieren respaldo. Los promedios de GEM no forman parte de las ventas ni de las cuentas por pagar.

## Prueba por responsabilidad

| Cuenta | Acción válida | Control negativo de servidor |
| --- | --- | --- |
| Administración | Autorizar un pedido | Abrir el mayor o activar una incidencia académica |
| Recepción y cocina | Registrar recepción parcial y terminar tanda | Autorizar pedido, cambiar precio o registrar factura |
| Caja | Registrar una venta y descargar el comprobante | Acceder al catálogo de Administración o al ticket de otro cajero |
| Contabilidad | Conciliar los tres medios de un turno cerrado | Declarar porciones o aprobar el cierre gerencial |
| Análisis | Comparar alternativas y emitir informe | Publicar asiento o aprobar la decisión de la propietaria |
| Revisión | Guardar comprobación independiente | Modificar el escenario o los costos de origen |

## Archivos para explicar el sistema

- Puestos y autenticación. `BusinessWorkspace.php`, `CaseFilePolicy.php`, `CasoController.php` y `PrepareBusiness.php`.
- Compra, inventario y costos. `Compras.php`, `AbastecimientoController.php`, `Kardex.php`, `ControlExistencias.php` y `Reposicion.php`.
- Caja y comprobantes. `CobrarVenta.php`, `CobrarSaldo.php`, `Caja.php`, `SolicitudesDevolucion.php` y `FacturacionAcademica.php`.
- Contabilidad. `MayorOperativo.php`, `PublicarAsiento.php`, `Libro.php` y `OperacionController.php`.
- Inversión y defensa. `EvaluacionController.php`, `GuardarCorrida.php`, `FlujoIncremental.php` y `ReportService.php`.
- Instalación. `Arrancar-Portable.ps1`, `Actualizar-HappyDay.ps1`, `compose.yaml` y `scripts/docker-iniciar.sh`.

