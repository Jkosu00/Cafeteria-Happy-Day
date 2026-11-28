# Revisión QA de Happy Day 2.0

Base de trabajo: versión 2.0.0, revisión d331ab2. Este ZIP contiene el código fuente actualizado.

## Sexta revisión de conteos y movimientos de inventario

- Un conteo aprobado se puede reenviar sin aplicar otro ajuste. Si la partida cambió antes de aprobarla, el conteo se marca como desactualizado, sale de los pendientes y la interfaz pide registrar uno nuevo.
- Los traslados y mermas nuevos validan los datos del reintento. Una solicitud idéntica se confirma sin repetir la salida. Cambiar cantidad, destino, motivo o tipo de movimiento con la misma clave muestra un error. Los registros anteriores conservan su comportamiento si no tenían huella.
- Se agregaron regresiones PHP para la doble aprobación, la merma reenviada con datos distintos y el conteo desactualizado. Queda pendiente ejecutarlas con PostgreSQL.

## Quinta revisión de devoluciones

- Un reintento de la solicitud valida contra los datos guardados. Una revisión ya registrada admite el mismo resultado y motivo, y devuelve un error si se intenta cambiar la decisión o su justificación.
- Los reintegros parciales calculan el incremento de cantidad acumulado, para que el truncamiento a cuatro decimales no pierda fracciones al devolver todo el producto. Se rechaza un reintegro físico por debajo de la precisión del inventario.
- El lote devuelto conserva la propiedad del lote original. Un producto en consignación sigue en consignación.
- Se añadió una regresión PHP para reintentos de solicitudes. Su ejecución con PostgreSQL sigue pendiente. El reparto de cantidades se comprobó aparte con aritmética entera.

## Cuarta revisión del rendimiento y el costeo

- Al confirmar porciones útiles, la tanda conserva una huella del rendimiento, la conversión y el vencimiento. El mismo envío confirma el resultado anterior sin generar otro lote ni asiento. Cambiar esos datos después de confirmar produce un mensaje de validación. Las tandas ya finalizadas antes de la migración conservan su tratamiento anterior.
- El rendimiento cero sigue dejando la tanda pendiente. Un registro positivo posterior puede completar la tanda. Cantidades equivalentes como 20 y 20.0000 se aceptan como el mismo resultado.
- La asignación directa del costo de conversión comprueba el historial de salidas de la partida. Aunque una devolución reponga las porciones, la salida anterior sigue requiriendo que Contabilidad documente el ajuste.
- Se añadieron regresiones de rendimiento pendiente, reintento equivalente y cambio de porciones. Queda pendiente ejecutarlas con PHP y PostgreSQL.

## Tercera revisión de compras y cocina

- El inicio de una tanda desde el formulario conserva una clave de solicitud. Un reintento idéntico devuelve la tanda guardada sin retirar insumos por segunda vez. Si cambian los insumos, se muestra un error. Las peticiones de clientes anteriores que no mandan una clave siguen admitidas, pero no se pueden reconocer como reintentos.
- Una recepción con varias filas del mismo artículo ahora acumula el rechazo de las filas anteriores antes de verificar cuánto se puede recibir en esa entrega. El rechazo de una recepción sigue dejando abierta la cantidad pendiente para futuras entregas.
- Se añadieron regresiones PHP para el retiro único de insumos y el rechazo de una recepción excedida. Quedó pendiente ejecutar las pruebas con PostgreSQL, además del recorrido de navegador por perfiles.

## Segunda revisión de Mostrador

- Los abonos y movimientos de efectivo nuevos verifican los datos exactos del reintento. En un retiro, la aplicación comprueba primero si ya se registró y luego valida el saldo de caja para operaciones nuevas.
- El botón Cobrar permanece inactivo si el período contable está cerrado, si el pago no coincide con el total o si falta efectivo. El formulario indica la causa y abre el panel correspondiente cuando un control inválido pertenece a una sección plegada.
- El total a cobrar, el estado del pago y el vuelto tienen jerarquía propia. El campo de efectivo se oculta cuando el pago no incluye efectivo. En pantallas estrechas, el buscador y el botón Cobrar ocupan el ancho disponible.
- Pasaron seis comprobaciones aisladas de la lógica de pago en Node: efectivo insuficiente, vuelto, tarjeta, pago incompleto, exceso aplicado y período cerrado. Se revisaron las reglas CSS y las variables de ambos temas en el código. Queda pendiente el renderizado visual de la versión compilada y la ejecución de las regresiones PHP.

| Área | Cambios incluidos |
|---|---|
| Acceso | Botón para mostrar u ocultar la contraseña, errores junto a sus campos y ajustes de espacio para pantallas estrechas. |
| Identificación de la instalación | Configuración `HAPPY_DAY_INSTANCE_LABEL` para mostrar, por ejemplo, «Defensa» o «Negocio» al ingresar y en la cabecera. |
| Ventas, devoluciones y recepción | Una solicitud nueva conserva una huella de sus datos. Un reintento idéntico recupera el resultado anterior. Reutilizar su clave con otros datos muestra un aviso de validación. Los registros anteriores a la migración conservan el tratamiento anterior porque no tienen huella. |
| Catálogo | Un artículo que ya forma parte de un combo no puede convertirse en otro combo. El formulario indica en cuáles se utiliza. |

## Verificación

- Pasó la comprobación de sintaxis con Node de seis archivos JavaScript y cinco guiones de navegador.
- El control de contraseña pasó una prueba de JavaScript con elementos simulados. Se comprobó su inicialización, alternancia y restauración al enviar el formulario o volver a mostrar la página.
- Se añadieron comprobaciones de reintentos modificados y edición de componentes en `ExpansionOperativaTest.php`. Su ejecución requiere Laravel y PostgreSQL.
- La compilación Vite quedó bloqueada por la falta de dependencias y por el acceso al registro npm. El entorno tampoco dispuso de un PHP utilizable ni de acceso a Docker.

## Aceptación pendiente en Defensa

1. Ejecuta la migración incluida y compila los recursos según el README. Usa una base PostgreSQL independiente terminada en `_test` para la suite PHP.
2. Comprueba el acceso con teclado, los errores, el modo claro y oscuro y el formulario en móvil. Verifica que cada instalación muestre su etiqueta configurada.
3. Ejecuta la suite PHP y los guiones de navegador. Recorre un pedido desde autorización y recepción hasta preparación, cobro, devolución y asiento. Compara cantidades, importes y referencias.
4. Comprueba el acceso correspondiente a cada perfil y revisa la trazabilidad entre compras, inventario, caja, contabilidad y el expediente de defensa.
