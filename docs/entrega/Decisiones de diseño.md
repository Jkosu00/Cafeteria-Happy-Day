# Interfaz, bibliotecas y personalización

Evalué Tabler, Chart.js, Apache ECharts y Alpine.js. Mantengo Blade y los patrones de navegación, tablas y formularios compatibles con Bootstrap 5. Los componentes y la composición son propios de Happy Day. Tabler se consultó como referencia de patrones de administración y su paquete no se incluyó. [Documentación de Tabler](https://docs.tabler.io/ui/getting-started) · [Licencia](https://tabler.io/license).

Chart.js, con licencia MIT, se usa para series de caja, ventas y gastos, proveedores, composición y sensibilidad. Vite lo pone en un módulo que se solicita en pantallas con gráficas. Se registran los controladores de barra y línea. Cada gráfica conserva su tabla, unidad, periodo y origen. [Documentación y licencia de Chart.js](https://www.chartjs.org/docs/) · [Accesibilidad](https://www.chartjs.org/docs/latest/general/accessibility.html).

Apache ECharts tiene módulos y opciones de accesibilidad. Para estas series de barras y líneas elegí Chart.js. Alpine.js aporta estado declarativo. Los formularios de Happy Day usan eventos nativos y validación en Laravel, con controles HTML que conservan su significado. [Apache ECharts](https://echarts.apache.org/en/index.html) · [Alpine.js](https://alpinejs.dev/start-here).

Las variables y la composición nuevas están en resources/css/jornada.css. Las bases, el tema oscuro existente y los iconos están en resources/css/happy-day.css, noche.css e iconos.css. Las interacciones están en resources/js/jornada.js y graficas.js. Las vistas Blade de cada módulo definen su recorrido. Las variantes optimizadas WebP se encuentran en public/identidad.

El logo y las fotografías proceden del material entregado para Happy Day. El tema recuerda la elección día/noche. El gráfico y las transiciones respetan la preferencia de movimiento reducido. Toda la interfaz compila con Vite y funciona desde el servidor local.

El ejecutable de Windows genera una caché de OPcache en disco dentro del directorio local de cada instalación. Así, el arranque del servidor PHP y de Artisan puede reutilizar código compilado con procesos independientes. [Manual de OPcache en Windows](https://www.php.net/opcache.installation).

## Procedencia del mes de práctica

El control de septiembre conserva las cifras académicas del dossier. Octubre es una reconstrucción sintética para probar la operación diaria. GEM, pp. 70–73, aporta la estimación de ventas y gastos mensuales. SGA, pp. 16 y 99–105, distingue el congelador actual de la instrumentación y describe el presupuesto del piloto. La hoja Base GEM del Excel contiene promedios y fórmulas de apoyo. Las fechas, los documentos por cobrar o pagar, los abonos, la producción y la asignación de costos de octubre son simulados. La prueba usa como arrastre el saldo del mes de control. El expediente real puede recibir cifras y documentos de la cafetería.

