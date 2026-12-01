# Arquitectura y código — La Cuchara de Luisón

## 1. Tecnologías y versiones (verificadas)

| Componente | Versión | Fuente |
|---|---|---|
| PHP | 8.2.12 (XAMPP, ZTS) | `php -v` |
| Laravel | 12.70.0 (12.74.0 disponible) | `artisan --version`, `composer outdated` |
| Composer | 2.10.3 | `composer --version` |
| MySQL | 8.4.8 | servidor local |
| Front-end | Blade + plantilla Tailwind compilada (`public/src/assets/css/theme.css`, Tailwind 4.1.5) + CSS/JS propios en `public/css` y `public/js`, sin proceso de compilación | `public/` |
| Bibliotecas por CDN | Tabler Icons 2.44, Preline 3.0.1, Chart.js 4.4.1, Google Fonts | vistas y `RecursosPlantilla` |
| Dependencias PHP de ejecución | `laravel/framework`, `laravel/tinker`, `barryvdh/laravel-dompdf` (sin uso) | `composer.json` |

## 2. Arquitectura actual

Es un monolito Laravel de un solo restaurante (*single-tenant*) con **la lógica de negocio repartida entre MySQL y PHP**:

- **MySQL (`database/sql/`, 4 605 líneas):**
  - 77 rutinas (procedimientos y funciones), 13 triggers y 6 vistas.
  - Las reglas críticas viven aquí:
    - registrar pedido con idempotencia;
    - descontar inventario;
    - cobrar (IVA y servicio);
    - anular;
    - permisos (`fn_tiene_permiso`);
    - inmutabilidad de facturas y pagos.
- **Laravel:**
  - **Controladores:** 30. Validan, llaman a los procedimientos mediante `App\Support\Sp` y preparan la vista. Los más grandes son `ControllerCaja.php` (369 líneas) y `RespaldoController.php` (310).
  - **Clases de apoyo (`app/Support`):** `Sp`, `SesionUnica`, `ColaCocina`, `RespaldoMysql`, `Acceso`, `Formato`, `TurnoAutomatico`, `CodigoBarras`.
  - **Modelos Eloquent:** solo para lectura y para relaciones en listados.
  - **Vistas:** dos layouts casi idénticos, `layouts/app.blade.php` (administración) y `layouts/operativo.blade.php` (mesero, cocina y caja), más componentes `x-admin.*`.
- **Permisos:** catálogo `PERMISO`/`ROL_PERMISO` en la base, puente a Gates en `AppServiceProvider` y middleware `can:` en cada ruta.

**Evaluación MVC:** se respeta en lo esencial. Los controladores no contienen SQL de escritura, las vistas no consultan la base y las reglas están centralizadas en los procedimientos, que tanto el código como las pruebas usan. Es una decisión válida para un proyecto académico de bases de datos, pero tiene costos comerciales (sección 4).

## 3. Problemas encontrados

| ID | Nivel | Problema | Evidencia |
|---|---|---|---|
| A-01 | ALTO | **No hay ruta de actualización de la base.** Los scripts son de «instalación limpia» (README §10). Las migraciones de Laravel existentes son las de ejemplo (`users`, `cache`, `jobs`) y no describen el esquema real. No hay forma de actualizar un cliente ya instalado sin perder datos ni de saber qué versión de esquema tiene | `database/migrations/` (3 archivos de ejemplo), `database/sql/*.sql` |
| A-02 | ALTO | **Single-tenant con datos de la empresa fijos en el código.** El nombre sale de `APP_NAME`; «Luisón» está escrito a mano en `login.blade.php:23`. No existe una tabla ni pantalla de configuración de la empresa (razón social, cédula jurídica, dirección, teléfono, logo) y el ticket solo muestra `config('app.name')` | `cajero/facturas/ticket.blade.php:71`, `auth/login.blade.php:23` |
| A-03 | MEDIO | **Reglas fiscales duplicadas y fijas.** IVA 13 % y servicio 10 % aparecen en `2_RestauranteDB_programacion.sql:3187-3188` y otra vez en `public/js/modulos/caja.js:79-80`. Cambiar una tasa exige editar SQL y JS a la vez | idem |
| A-04 | MEDIO | **Código muerto y archivos abandonados:** `layouts/base.blade.php`, `layouts/css.blade.php`, `layouts/partials/head.blade.php`, `welcome.blade.php`; `public/css/sistema/layout.css`, `entrada.css` y `cristal.css`; `public/js/sondeo.js` (copia idéntica de `public/js/sistema/sondeo.js`); `public/theme/` (Bootstrap y DataTables sin uso, más un `.sql`); `public/tailwindadmin-v1.0.0.zip`; los archivos de la plantilla en la raíz de `public/`; `app/Models/User.php` y la migración `users`; `tests/Unit/ExampleTest.php`; `cambios_completos.patch` en la raíz | verificado por búsqueda de referencias (`grep`) y `cmp` |
| A-05 | MEDIO | **Dos layouts duplicados.** `app.blade.php` y `operativo.blade.php` comparten casi todo el marcado (cabecera, barra superior, pie, scripts). Cualquier cambio debe hacerse dos veces, como ocurrió en la mejora visual | ambos archivos |
| A-06 | MEDIO | **Recursos de la interfaz inyectados desde un *view composer*.** `RecursosPlantilla` agrega CSS y JS a los layouts con `startPrepend`. Es difícil de descubrir: los layouts no muestran qué hojas cargan | `app/View/Composers/RecursosPlantilla.php` |
| A-07 | MEDIO | **Dependencia de servicios externos en tiempo de ejecución.** Iconos, gráficos y fuentes vienen de CDN; sin internet, el dashboard y los iconos fallan | README §19 lo reconoce |
| A-08 | BAJO | Convenciones mezcladas: `ControllerMesa`, `ControllerCaja` y `ControllerCocina` frente a `ProductoController`; tablas en MAYÚSCULAS, que en Windows se guardan en minúsculas (`lower_case_table_names=1`). Mover la base a Linux exige revisar mayúsculas y minúsculas | `app/Http/Controllers/` |
| A-09 | BAJO | Comando de pruebas grande (`PruebasMysql.php`, 638 líneas) mezclado con el código de la aplicación | `app/Console/Commands/` |
| A-10 | BAJO | `.gitattributes` y `.editorconfig` existen, pero no hay analizador estático (PHPStan/Larastan) ni formateador obligatorio (Pint está instalado y no se usa en CI) | `composer.json` |

## 4. Mantenibilidad y escalabilidad

- **Mantenibilidad: media.**
  - A favor: nombres en español coherentes, comentarios útiles, reglas centralizadas en procedimientos con códigos de error estables (50xxx) y 191 pruebas automáticas.
  - En contra:
    - la lógica está partida entre 3 700 líneas de SQL procedural y PHP;
    - no hay migraciones versionadas;
    - hay código muerto;
    - los layouts están duplicados;
    - las pruebas de PHPUnit corren sobre SQLite y por eso no ejercitan los procedimientos reales (ver QA).
- **Escalabilidad vertical: adecuada para un restaurante.** Con unos 380 pedidos, cada pantalla hace entre 8 y 20 consultas y responde en menos de 170 ms (medido; ver INFRAESTRUCTURA §rendimiento).
- **Escalabilidad horizontal: limitada.**
  - Las sesiones y la caché usan archivos (`SESSION_DRIVER=file`, `CACHE_STORE=file`).
  - Las fotos se guardan en disco local (`public/img/productos`) y los respaldos en una carpeta local.
  - Dos servidores web no comparten nada de eso.
- **Multi-tenant: NO APLICA en el diseño actual.** Si el modelo comercial es SaaS (varios restaurantes en un servidor), hace falta un rediseño. La opción más simple y coherente con este diseño es una base por cliente, porque los procedimientos, roles y la llave de cifrado son por base. Si el modelo es una instalación por cliente, no es necesario.

## 5. Recomendaciones (sin sobrediseñar)

1. **Versionar el esquema.** Mantener los scripts SQL como fuente, pero agregar una tabla `VERSION_ESQUEMA` y scripts incrementales `database/sql/actualizaciones/NNN_descripcion.sql`, aplicados por un comando `restaurante:actualizar`. Es más simple que reescribir todo como migraciones de Laravel y respeta el diseño basado en procedimientos.
2. **Configuración de la empresa.** Crear una tabla `EMPRESA` (o `CONFIGURACION`) con razón social, cédula jurídica, dirección, teléfono, logo, tasas de IVA y servicio, y su pantalla de administración. El ticket y `sp_cobrar_cuenta` deben leer de ahí.
3. **Una sola fuente para las tasas.** El JS de caja debe recibir las tasas desde el servidor, no tenerlas fijas.
4. **Unificar layouts** en uno con secciones opcionales y eliminar el código muerto de A-04.
5. **Servir localmente** los recursos que hoy vienen de CDN.
6. **No se recomienda** introducir repositorios, CQRS ni microservicios: el tamaño del sistema no lo justifica.
