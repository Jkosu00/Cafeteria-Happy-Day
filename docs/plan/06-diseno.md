# Identidad de Happy Day aplicada al sistema
**Idea visual.** Reconocer el negocio de Jocoro en la primera pantalla. El logo entregado combina nombre manuscrito verde, bloque verde con letras blancas y un pastel con glaseado rosa, fresa y hojas. Las fotos muestran dos ambientes: mostrador con columnas cálidas y revestimiento de textura pétrea en la sala principal, y mesas y sillas verdes en la secundaria (GEM p. 124; SGA pp. 136–137). La zona de atención tiene vitrinas y superficies metálicas (GEM p. 125). Para la app esto se traduce en encabezado blanco, texto verde intenso, superficies claras y acentos cálidos puntuales.

Abrir [la muestra del comparador](identidad/muestra.html) en un navegador. Incluye el [CSS reutilizable](identidad/tema.css), el logo aportado y una fotografía original extraída de GEM. Se puede abrir sin conexión. Los desplegables muestran la incertidumbre y el origen de un indicador. Es una referencia de maquetación para Blade.

| Familia | Valores | Función |
|---|---|---|
| Verde marca, bosque y jade | #014C37 · #092F29 · #32816E | Ancla junto al logo, profundidad en la cabecera editorial y series del gráfico |
| Papel cálido, blanco y hoja | #FAF7EF · #FFFFFF · #DEEBD8 | Separar fondo, superficies de trabajo y selección |
| Tinta y gris verdoso | #23352D · #505F56 | Texto principal y leyendas |
| Fresa y rosa | #A43759 · #FBE9ED | Foco, énfasis puntual y datos pendientes con etiqueta |
| Arcilla y durazno | #985137 · #FAE6D4 | Contexto del local y estado preliminar |
| Divisor | #D6DFD3 | Estructurar tablas y tarjetas |

**Composición.** La página usa tres planos: fondo marfil con variación suave, tarjetas blancas con sombra corta y una cabecera verde bosque junto a una foto del local. El logo conserva su fondo blanco en la barra superior. El diario y las cuentas T priorizan líneas horizontales y números alineados. Reservar fotografía y titulares grandes para Inicio, Empresa y Comparador. En móvil la fotografía queda debajo del título. Los títulos editoriales usan Georgia; las cifras y los formularios conservan una sans legible.

**Movimiento que debe trasladarse a la aplicación.**

| Interacción | Respuesta visual | Duración y límite |
|---|---|---|
| Abrir el comparador | El título entra con un desplazamiento vertical de 6 px y aparición gradual | 420 ms, una vez al montar la pantalla |
| Cambiar la sensibilidad | El selector marca la opción activa; las barras cambian desde el eje cero. La tabla presenta inmediatamente los valores finales y la conclusión se anuncia al lector de pantalla | Selector 150 ms, barras 260 ms; escala fija al comparar |
| Ver otra foto del local | Botón manual que cambia foto, descripción y procedencia con fundido | 220 ms, exclusivamente al pulsar |
| Inspeccionar evidencia | El procedimiento se despliega en contexto; el foco permanece en el control | 260 ms |
| Guardar un asiento en la app final | Mientras responde el servidor, indicar «Guardando…». Al confirmar, mostrar «Asiento publicado» y enlace al mayor; en error conservar el borrador | Transición de estado de 150 ms; el texto persiste hasta la siguiente acción |

Distribuir las animaciones en los puntos de interacción. Evitar reproducción automática, parallax, cifras que cuenten desde cero y repeticiones en el diario. Cada gráfico conserva una tabla equivalente y valores con signo. Respetar prefers-reduced-motion tanto en CSS como en JavaScript: con movimiento reducido, las operaciones y sus mensajes son instantáneos. Usar los tokens de duración de tema.css para extender el patrón. La muestra ilustra los cuatro primeros comportamientos; publicar un asiento requiere la aplicación Laravel.

**Logo y fotografía.** Usar identidad/logo-original.png a proporción natural, sobre blanco, con espacio libre mínimo de 12 px. El original incluye teléfonos; el contexto privado de defensa muestra encabezado alternativo de texto «Happy Day · Cafetería» al anonimizar. En móvil puede usarse ese encabezado para evitar letras diminutas. En la ficha usar sala-principal.jpeg; para explicar contexto operativo, sala-secundaria.jpeg y mostrador.jpeg. Preservar pie con página y autoría del estudio. Solicitar autorización para publicación pública de imágenes del establecimiento. El PDF de informe debe admitir versión interna y versión anonimizada, excluyendo logo/contactos y anexos privados de esta última.

**Tipografía.** Respetar la rotulación dentro del archivo original. En interfaz usar Source Sans 3 si se distribuye su archivo autorizado, con system-ui de respaldo. En títulos editoriales aplicar la serif descrita arriba. Títulos semibold, números tabulares, 16 px de lectura y 1.5 de interlineado. Separación de 8/16/24/32 px, tarjetas de radio 14–18 px. Usar tablas densas únicamente en libros contables; importes alineados a la derecha con unidad en encabezado.

| Pantalla | Jerarquía y acción |
|---|---|
| Inicio | Nombre y periodo → próxima tarea del expediente → estado del cierre → última comparación. Una fotografía de la sala en la ficha de empresa |
| Captura móvil de lote | Identificación del lote y etapa → lectura o pérdida → evidencia → guardar. Autocompletar fecha/hora editable. Conservar los campos al fallar validación |
| Diario | Filtros por fecha/cuenta → líneas debe/haber → diferencia → publicar. Usar símbolos, etiquetas y texto para los estados |
| Comparador | Ámbito, horizonte, TMAR y versión sobre tabla R/C/A/B. Primera columna fija en tablas largas. Abrir cálculo y fuentes sin perder posición |
| Defensa e impresión | Vista de lectura, fondo blanco, pie con versión, números de anexos y fecha; permiso de audiencia aplicado en servidor |

**Aceptación visual.** Comprobar 360, 768 y 1280 px; desplazamiento local de tablas, objetivos táctiles de 44 px, foco visible y retorno al control al cerrar diálogos, etiqueta accesible por campo y equivalencia textual de gráficos. Probar contraste mínimo 4.5:1 para texto normal y 3:1 para texto grande. Un estado se reconoce por icono y palabra incluso en escala de grises. En ausencia de fotos, conservar el espacio de lectura y mostrar ficha con datos reales.
