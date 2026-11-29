# Cafetería Happy Day

Aplicación de caja, compras, cocina, inventario, contabilidad y evaluación de inversiones. Usa Laravel, Blade, Vite y PostgreSQL. Trabaja en USD, con la hora de El Salvador y tema claro u oscuro.

## Windows

1. Para instalar, extrae todo el paquete Windows x64 en una carpeta con permiso de escritura. Para actualizar, respalda los datos y conserva la ubicación de la instalación, su archivo `.env` y su directorio privado. En una instalación de desarrollo con Git, actualiza el código y sigue usando su iniciador.
2. Abre **Abrir Happy Day.cmd**. El iniciador prepara PostgreSQL, aplica las migraciones de la versión, crea los perfiles iniciales y abre el navegador. Los comprobantes pendientes se procesan en segundo plano mientras se ejecuta el servicio.
3. La persona responsable abre **Ver acceso real.cmd** y entrega cada acceso de forma individual. En el negocio, Administración puede habilitar usuarios personales y asignar o retirar cada responsabilidad en **Accesos del equipo**. Cada persona puede cambiar su contraseña desde el candado de la cabecera.
4. En **Libros y períodos**, Contabilidad abre el mes de la primera jornada. Administración confirma el catálogo actual, sus presentaciones y precios, y Contabilidad valida el criterio de impuesto del comprobante académico. Las existencias ingresan mediante una recepción o un saldo inicial documentado.

En una instalación portátil los datos se guardan en `%LOCALAPPDATA%\CafeteriaHappyDayPortatil`, en una carpeta asociada a la ruta de extracción. En la instalación de desarrollo del Escritorio se guardan en `%LOCALAPPDATA%\CafeteriaHappyDay`. Los accesos iniciales se guardan en `accesos\inicio.json` dentro de ese directorio, con acceso para el usuario de Windows que realizó la instalación. Las contraseñas ya cambiadas se restablecen desde Administración. Cuando ningún administrador puede entrar, el responsable de la instalación puede usar el comando local `php artisan happyday:empresa <ruta-privada-del-archivo> --recuperar=owner` para recuperar la cuenta inicial. El resultado se guarda en el archivo privado.

## Docker

Copia `.env.example` como `.env`. Establece una contraseña PostgreSQL y una clave de aplicación persistente. Se puede generar la clave con `docker run --rm php:8.4-cli php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"` y asignarla a `APP_KEY`. Para actualizar conserva el archivo, los volúmenes y un respaldo vigente. Ejecuta `docker compose up --build -d`. Usa la dirección local configurada en `APP_URL`. El servicio `scheduler` revisa pendientes automáticamente.

La persona responsable puede copiar `/app/storage/access/inicio.json` del servicio `app` con `docker compose cp` a un destino privado. Conserva el volumen `access-files` y no incluyas este archivo en repositorios ni entregables.

## Controles y documentación

- [Guía por puesto y defensa](docs/entrega/Guia%20de%20uso%20y%20defensa.md)
- [Flujos y pruebas operativas](docs/entrega/Expansion%20operativa.md)
- [Arquitectura y defensa](docs/plan/11-codigo-y-defensa.md)

Los comprobantes de mostrador indican **Simulación académica · sin validez fiscal**. Las facturas comerciales originales se adjuntan como evidencia externa. El programa genera el comprobante localmente. Las cifras de diagnóstico, como el promedio diario de ventas, se guardan como referencias estimadas. Los movimientos nuevos para la defensa se registran en una instalación separada, con sus propias credenciales, base y archivos.

## Desarrollo y pruebas

Define `HAPPY_DAY_INSTANCE_LABEL` como `Negocio` o `Defensa` en el `.env` de cada instalación para identificarla en la pantalla de acceso y en la cabecera. En Docker, pasa la variable al servicio de aplicación. Si la configuración está en caché, vuelve a generarla después del cambio.

Con PHP y Composer, ejecuta `composer install`. Con Node y npm, ejecuta `npm ci` y `npm run build`. Usa una base **PostgreSQL separada** cuyo nombre termine en `_test`. En el Escritorio, ejecuta `powershell -File .\scripts\Pruebas-HappyDay.ps1`. Configura una base independiente antes de correr pruebas en Docker.

Los comandos `happyday:demo` y `happyday:mostrador-demo` requieren el entorno de pruebas y una base aislada. `scripts/Verificar-Navegador.ps1` configura una base de navegador y genera sus credenciales en memoria. Para la recuperación de una copia anterior usa `scripts/Verificar-Restauracion.php` con un respaldo y `--migrate`.

