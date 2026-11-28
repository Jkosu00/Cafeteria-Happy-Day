# Cafetería Happy Day

Happy Day reúne el registro diario de caja, los libros contables, el costeo por periodo y la evaluación de inversiones. La aplicación usa PHP 8.4, Laravel, Blade, PostgreSQL 17 y Vite con Node 24. Los importes se registran en USD y las fechas siguen la hora de El Salvador.

## Abrir en Windows

En la instalación del Escritorio, ejecuta **Abrir Happy Day.cmd**. La aplicación responde de forma local en http://127.0.0.1:8765. Para practicar usa demo@happyday.local y HappyDay-2026!. La cuenta revisora demo es revision@happyday.local y Revision-HD-2026!. Abre **Ver acceso real.cmd** para consultar el acceso de operación real.

Para una instalación nueva sin herramientas de desarrollo, extrae **Happy-Day-Windows.zip** en una carpeta con permiso de escritura y ejecuta el mismo archivo **Abrir Happy Day.cmd**. En el primer inicio se crean la base PostgreSQL, la clave de Laravel y una cuenta operadora local con contraseña aleatoria. El portal muestra en consola su dirección local. Usa Windows x64 con el entorno de ejecución de Microsoft Visual C++ compatible con PHP 8.4. Las dependencias y los recursos frontend vienen compilados. La base y el disco privado se guardan bajo %LOCALAPPDATA%\CafeteriaHappyDayPortatil.

Conserva el archivo .env de cada instalación para conservar su APP_KEY y el acceso a la base. El archivo **Ver acceso real.cmd** abre las credenciales generadas de esa instalación. Usa cuentas individuales y asigna el rol Caja para el registro guiado o Contabilidad para la edición avanzada.

## Operación de mostrador

Abre **Mostrador** en el expediente de práctica para iniciar turno, cobrar y consultar el comprobante académico. Ejecuta `php artisan happyday:mostrador-demo` después de `php artisan happyday:demo` para preparar el catálogo sintético. **Compras e inventario** concentra pedidos, recepción y preparación. **Qué comprar** guarda el cálculo de demanda y un borrador de pedido. **Control diario** reúne turnos, cobros y conciliaciones.

La facturación de práctica se ejecuta en la propia aplicación. Las representaciones llevan la leyenda de simulación y usan identificadores SIM. Ejecuta `php artisan happyday:simular-pendientes` para recuperar solicitudes locales tras reiniciar. `php artisan schedule:work` mantiene la recuperación periódica durante la operación.

El manual de esta ampliación se encuentra en `docs/entrega/Expansion operativa.md`.

## Código fuente e instalación con Docker

**Happy-Day-Codigo-Fuente.zip** contiene las migraciones, Blade, servicios, pruebas y archivos de dependencias. Las credenciales, los datos y los respaldos se generan en cada instalación. Extrae la carpeta, copia .env.example a .env y define DB_PASSWORD. Para precargar la demostración define también HAPPY_DAY_DEMO_PASSWORD con al menos 12 caracteres.

~~~powershell
Copy-Item .env.example .env
docker compose up -d db
docker compose build app
docker compose run --rm app php artisan key:generate --show
# Guarda la clave devuelta en APP_KEY dentro de .env.
docker compose run --rm app php artisan migrate --seed --force
docker compose run --rm app php artisan happyday:demo
docker compose run --rm app php artisan happyday:mostrador-demo
docker compose run --rm app php artisan happyday:operator equipo@happyday.local
docker compose up -d app
~~~

Para una segunda instancia usa un nombre de proyecto distinto en Compose y configura HAPPY_DAY_PG_PORT, HAPPY_DAY_HTTP_PORT y APP_URL con puertos libres. El contenedor app se conecta a db:5432. Para instalación nativa usa Composer, PHP 8.4 con BCMath, archivos, gd, intl, mbstring, pdo_pgsql y zip, más PostgreSQL 17 y Node 24. Ejecuta composer install, php artisan key:generate, php artisan migrate --seed, npm ci y npm run build. Arranca con php artisan serve apuntando a localhost. La app sirve los recursos de Vite desde su propia instalación.

## Pruebas y mantenimiento

En la instalación del Escritorio usa **scripts/Pruebas-HappyDay.ps1**. Para Docker Compose crea una base de pruebas y selecciona su nombre al lanzar la suite. Sustituye happy_day por el usuario PostgreSQL que hayas elegido en .env.

~~~powershell
docker compose exec -T db createdb -U happy_day happy_day_test
docker compose run --rm -T -e DB_DATABASE=happy_day_test -e APP_ENV=testing app sh -ec 'touch .env && php artisan test'
~~~

En una instalación nativa prepara los recursos con npm ci y npm run build, crea happy_day_test y ejecuta php artisan test con esa base. El script **scripts/Verificar-Navegador.ps1** crea la base separada happy_day_browser. Acepta la ruta del paquete Playwright con -Playwright y la de Chromium o Edge con -Navegador.

El comando happyday:demo precarga septiembre de control, octubre de práctica y el dossier económico. El mes operativo distribuye las ventas estimadas entre 30 días y declara el detalle sintético. Los lotes se conservan en **Costeo histórico** y la precarga opcional usa happyday:demo --historico. Las evaluaciones anteriores conservan sus nombres e importes.

Para respaldar, ejecuta php artisan happyday:backup seguido de una carpeta privada. El ZIP contiene la base y el disco privado. Conserva aparte la clave APP_KEY original. Para comprobar la restauración de una copia con demostración usa scripts/Verificar-Restauracion.php.

El recorrido de uso y los puntos para la defensa están en docs/entrega/Guia de uso y defensa.md. La evaluación de bibliotecas, atribuciones y ubicación de estilos está en docs/entrega/Decisiones de diseño.md.

