# QA y pruebas — La Cuchara de Luisón

## 1. Pruebas ejecutadas en esta auditoría

| Ejecución | Comando | Resultado |
|---|---|---|
| Suite PHPUnit (sin Node.js en el PATH) | `php artisan test` | **191 aprobadas, 7 omitidas, 0 fallidas** (1 308 aserciones) |
| Suite PHPUnit con Node.js en el PATH | `php artisan test --filter JavascriptVistasTest` | **3 aprobadas, 2 FALLIDAS** (ver §3) |
| Kit real sobre MySQL (copia `RestauranteDB_Pruebas`) | `php artisan restaurante:pruebas-mysql` | **23/23** (5 y 10 usuarios, 5 s) |
| Recorrido HTTP real | login → salón → segunda ronda → cocina → entrega → cobro → logout | correcto (verificado el 30/11/2026) |
| Conteo de consultas por pantalla | script de medición (19 pantallas, 4 roles) | 8 a 20 consultas, ≤ 169 ms, sin N+1 |
| Capturas de interfaz | Edge sin interfaz, escritorio y móvil | ver UI_UX.md |

**Cobertura de código: NO VERIFICADA.** PHP no tiene Xdebug ni PCOV (`php -m`), así que no se puede medir el porcentaje.

## 2. Inventario de la suite

| Archivo | Pruebas | Qué cubre |
|---|---:|---|
| `Feature/ModulosOperativosTest.php` | 31 | Salón, cocina, caja, cobros, turnos |
| `Feature/PermisosTest.php` | 15 | Acceso por permiso, 403 por URL directa |
| `Feature/SeguridadRolesTest.php` | 14 | Roles, último administrador de roles |
| `Feature/RespaldosTest.php` | 13 | Respaldos, verificación, restauración |
| `Feature/SesionUnicaTest.php` | 11 | Sesión única, expiración, cierre por administrador |
| `Feature/PanelAdminTest.php` | 8 | CRUD del panel |
| `Feature/CocinaTest.php` | 6 | Cola de cocina por rondas |
| `Feature/TurnoAutomaticoTest.php` | 5 | Apertura automática de turno |
| `Feature/JavascriptVistasTest.php` | 5 | Sintaxis JS y estructura de vistas (requiere Node.js) |
| `Feature/ImagenesProductoTest.php` | 4 | Fotos de productos (2 requieren MySQL) |
| `Unit/ScriptsSqlTest.php` | 8 | Análisis estático de los scripts SQL |
| `Unit/DeteccionDuplicadosTest.php` | 4 | Mensajes de duplicado |
| `Unit/RolTipoTest.php` / `ExampleTest.php` | 1 / 1 | — / plantilla de Laravel (sin valor) |

## 3. Matriz de resultados y fallas

| Prueba | Funcionalidad | Resultado | Error encontrado | Prioridad | Estado |
|---|---|---|---|---|---|
| `JavascriptVistasTest::test_las_tarjetas_de_cristal_solo_se_cargan_en_administracion` | Estilos del panel | **FALLA** | Exige `css/sistema/cristal.css`, que la mejora visual del 30/11 dejó de cargar a propósito | Alta (la suite queda en rojo apenas haya Node) | Abierto: actualizar la prueba al diseño nuevo |
| `JavascriptVistasTest::test_las_vistas_usan_la_plantilla_original` | Estructura de vistas | **FALLA** | Busca «La Cuchara de Luison» sin tilde; `APP_NAME` lleva tilde. La prueba depende del `.env` local | Media | Abierto, **anterior** a esta auditoría (oculto porque se omitía sin Node) |
| 5 pruebas de `JavascriptVistasTest` | JS y CSS | OMITIDAS sin Node | La prueba omite en silencio si falta `node` | Media | En una integración continua deberían fallar, no omitirse |
| `ImagenesProductoTest` (2) | Guardar productos con foto | OMITIDAS | Requieren MySQL; la suite usa SQLite | Media | Sin cobertura automática de PHPUnit |
| Kit `restaurante:pruebas-mysql` | Concurrencia, aislamiento, estrés, respaldos, fallos | 23/23 | — | — | Cumplido |
| Recorrido HTTP completo | Flujo de negocio | Correcto | — | — | Cumplido |

## 4. Problemas de la estrategia de pruebas

1. **La suite PHPUnit no ejercita la base real.** `tests/Concerns/EsquemaSqlite.php` reemplaza la conexión `mysql` por SQLite, donde `Sp::disponibles()` es falso. Los controladores toman una ruta alternativa sin procedimientos. Las reglas de negocio más importantes (cobro, IVA, inventario, idempotencia, permisos en SQL) **solo** se prueban con el comando `restaurante:pruebas-mysql`, que no es parte de `php artisan test` ni produce un resultado que bloquee nada.
2. **No hay integración continua.** No existe `.github/workflows/` ni otro pipeline, así que nadie ejecuta las pruebas antes de fusionar.
3. **Las pruebas dependen del entorno local:** `APP_NAME` se lee del `.env` (no está fijado en `phpunit.xml`); Node.js se busca en el PATH; los registros de las pruebas van al mismo `storage/logs/laravel.log` que la aplicación (10 243 líneas, mezcla de `local` y `testing`).
4. **Omisiones silenciosas:** las pruebas que requieren Node o MySQL se marcan como omitidas y el resultado sale verde.

## 5. Funcionalidades críticas sin cobertura automática en PHPUnit

| Funcionalidad | ¿Cubierta por el kit MySQL? |
|---|---|
| Cálculo de IVA 13 %, servicio 10 % y descuento en `sp_cobrar_cuenta` | Parcial (cobro sí; los montos exactos no se comparan contra valores esperados) |
| Anulación de factura y devolución de inventario | No verificado en el kit |
| Cifrado y descifrado de cédula con la llave real | Verificado manualmente; no está en las pruebas automáticas |
| Permisos de `fn_tiene_permiso` desde los procedimientos | Parcial |
| Restauración desde la interfaz con usuarios conectados | No |
| Responsive y accesibilidad | No hay pruebas automáticas (solo capturas manuales de esta auditoría) |
| Regresión visual | No |

## 6. Pruebas pendientes recomendadas

1. Ejecutar PHPUnit contra MySQL real en una base de pruebas (Docker o servicio en CI), además de SQLite.
2. Pruebas de los montos del cobro con casos fijos (descuento 0, descuento parcial, pago mixto, vuelto).
3. Hacer que falten Node o MySQL sea un **error** en CI.
4. Fijar `APP_NAME` y un canal de log propio en `phpunit.xml`.
5. Pruebas de navegador (Playwright o Dusk) para los flujos de salón, cocina y caja, en escritorio y móvil.
6. Prueba de volumen: un año de datos y medición de reportes y dashboard.
7. Eliminar `tests/Unit/ExampleTest.php`.
