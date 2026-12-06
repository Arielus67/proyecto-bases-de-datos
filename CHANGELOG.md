# Cambios

## [Sin publicar] — 2026-12-05 · Centroamérica: país, moneda y tipo de cambio

### Nuevo
- **El sistema trabaja en seis países**: Costa Rica, Panamá, Nicaragua, Honduras, El Salvador y Guatemala (`config/paises.php`). La **bienvenida pregunta primero en qué país está el restaurante** y deja lista su moneda (₡, $, C$, L o Q), el formato de cifras (₡4 200,00 en Costa Rica; Q4,200.00 en el resto), el impuesto (IVA, ITBMS o ISV) con su tasa, el servicio del 10 % y sus formas de pago más comunes (Yappy y Nequi en Panamá, Tigo Money en Nicaragua, Honduras y El Salvador, transferencia en todos).
- **Cobrar en dólares en caja y en la venta rápida**: botón «US$» en cada pago de la caja y campo «En dólares» para el efectivo de mostrador. El monto en moneda local lo calcula el servidor con el tipo de cambio vigente, y la referencia del pago guarda el detalle («US$20.00 × 505,00»).
- **Tipo de cambio automático**: `php artisan tipo-cambio:actualizar` baja cada día a las 06:10 el dólar en colones, córdobas, lempiras y quetzales (servicio público open.er-api.com, sin llave) y lo guarda en `storage/app/tipos-cambio.json`. Si el servicio falla se usa el último por hasta 7 días. El administrador puede fijar el suyo en Administración → Empresa.

### Cambiado
- La **factura electrónica de Hacienda y el catálogo CABYS solo existen en Costa Rica**: en otro país el menú no los muestra, sus rutas responden 404 y nunca se emiten comprobantes. **SINPE Móvil también es solo de Costa Rica**: al elegir otro país se quita (si nunca se usó), la caja no lo ofrece y no se puede crear.
- Montos de todo el sistema (caja, venta rápida, mesero, panel, facturas, tiquetes, reportes) con la moneda del país: `Formato::dinero()` / `@dinero` en PHP y `Restaurante.dinero()` en JavaScript. Los billetes rápidos de la venta de mostrador son los de cada país.
- Administración → Empresa: el país se elige entre los seis; cambiarlo cambia moneda y formas de pago (y las tasas, si no se tocaron en el formulario).
- **Contratar desde cualquiera de los seis países**: el formulario pide el país y muestra solo sus provincias (Costa Rica, Panamá) o departamentos (Nicaragua, Honduras, El Salvador, Guatemala), con códigos ISO 3166-2; sin JavaScript se ven todas agrupadas por país. El servidor valida que la provincia sea del país elegido. La bienvenida propone el país de la contratación. `CONTRATACION.pais` (script `013_contratacion_pais.sql`; en la base central lo agrega `empresas:preparar`).
- Base de cada restaurante: `EMPRESA.tipo_cambio` y los procedimientos `sp_empresa_pais` y `sp_empresa_tipo_cambio`; script `012_paises_tipo_cambio.sql`.

## [Sin publicar] — 2026-12-05 · PayPal, precios en dólares, inglés y editor de planes

### Nuevo
- **Pago con PayPal en dólares** (`App\Support\PayPal`, API Orders v2): al elegir dólares, «Pagar con PayPal» lleva a PayPal y al volver el servidor captura el pago y solo lo da por bueno si quedó COMPLETED con el mismo monto y moneda. Cancelar deja la contratación rechazada; si el cliente no vuelve, `onvo:conciliar` captura la orden aprobada. En colones sigue la tarjeta con ONVO. Variables `PAYPAL_CLIENT_ID`, `PAYPAL_SECRET`, `PAYPAL_MODO` (sandbox/live), `PAYPAL_ACTIVO`, `PAYPAL_SIMULAR`; comprobación con `php artisan paypal:verificar`.
- **Precios en dólares**: cada plan tiene su precio fijo en USD (editable en la consola) y el visitante cambia entre ₡ y $ en la sección de planes.
- **Página comercial en inglés**: botón English/Español en el encabezado (inicio, planes, contratar, legales, inicio de sesión y el comprobante por correo, que sale en el idioma en que se contrató). El sistema interno sigue en español.
- **Consola → Planes → Editar plan**: precios en colones y en dólares, nombre, descripción, beneficios (también en inglés), usuarios incluidos, posición, si se muestra y cuál es el recomendado. **Nuevo plan** con los módulos de un plan de lista, y eliminarlo si ningún restaurante lo usa.
- **Promociones por tiempo limitado**: un descuento (%) hasta una fecha, con etiqueta en español e inglés. Mientras dura se cobra el precio rebajado y la página muestra el de lista tachado; al vencer vuelve solo.

### Cambiado
- **Premium baja a ₡29 000 al mes** (₡290 000 al año). `empresas:preparar` lo aplica también si el precio se había cambiado antes desde la consola.
- Base central: `CONTRATACION.pasarela` (ONVO/PAYPAL) e `idioma`, y `PRECIO_PLAN.datos` (JSON del plan completo); script `011_contratacion_paypal.sql`.

## [Sin publicar] — 2026-12-05 · Dividir la cuenta, pagos combinados y contraseñas desde la consola

### Nuevo
- **Dividir la cuenta** en la caja y en la venta rápida: en partes iguales (2 a 20 personas) o por productos (cada unidad se asigna a una persona; lo que queda en «Todos» se reparte). Cada persona paga su parte con su propio método (efectivo, SINPE, tarjeta…) y sale **una sola factura** con varios pagos (`js/sistema/dividir-cuenta.js`, con pruebas en `tests/js`).
- **Venta rápida: combinar pagos** («Combinar con otro pago», hasta 20) con el faltante o el vuelto siempre a la vista.
- **Consola → Usuario → Restablecer contraseña**: generar una contraseña temporal legible (`xxxx-xxxx-xxxx`, sin caracteres confusos) o escribir una; cierra la sesión del empleado y queda en la auditoría (`contrasena_restablecida`).

### Cambiado
- **Venta rápida**, nueva distribución: el catálogo ocupa la pantalla, la venta es una columna angosta con el total y «Cobrar», y el cobro se abre en un panel lateral. En tablet vertical y celular la venta es una barra fija abajo con «Ver productos» para desplegar las líneas.
- **Comandera**, nueva distribución: control del equipo a la izquierda (estado, interruptor «Imprimir solas», impresora, estaciones), la cola como tiras de papel y lo impreso en una tabla. En el celular la cola va primero.
- **Modalidad de servicio**, nueva distribución: cada pregunta en una fila con sus opciones en lista, la ayuda de la comandera solo cuando está elegida y un resumen en vivo de «Así trabajará su personal».
- Las tres pantallas revisadas en escritorio, tablet (vertical y horizontal) y celular (360–390 px) sin desplazamiento horizontal.

## [Sin publicar] — 2026-12-05 · Entrar sin código y sin volver a iniciar sesión

### Cambiado
- **Verificación en dos pasos apagada**: al entrar basta con el correo y la contraseña, no se exige a los administradores y desaparece el escudo de «Seguridad de la cuenta». Se vuelve a encender con `SEGURIDAD_2FA=true` en el `.env` (los registros guardados se conservan). La consola de la plataforma conserva la suya.
- **La sesión dura 30 días** aunque se cierre el navegador o se apague el equipo (cookie persistente). Se acorta con `SESION_MINUTOS`. «Salir» la cierra como siempre.

## [Sin publicar] — 2026-12-05 · Modalidades de servicio: comandera y venta rápida

### Nuevo
- **Panel → Modalidad de servicio** (`empresa.configurar`): el negocio elige cómo atiende (restaurante con mesas o soda/cafetería de mostrador) y cómo se entera la cocina (pantalla, **comandera impresa** o sin cocina). El menú y la pantalla de inicio de cada rol se ajustan solos.
- **Comandera** (`/comandera`, permiso `comandera.usar`): para cocinas sin pantalla táctil. Cada pedido o ronda nueva genera una comanda por estación (tabla `COMANDA_IMPRESION`, la llena un trigger) que se imprime sola en la impresora térmica del equipo (USB, Bluetooth o serie, guardada aparte de la de la caja) o con la impresora del sistema. Al imprimirse, las líneas pasan a «en preparación». Cada equipo elige qué estaciones imprime; reimpresión de las últimas 3 horas.
- **Venta rápida de mostrador** (`/venta-rapida`, permiso `venta_rapida.usar`): tocar los productos vendidos, nombre opcional para llamar al cliente, efectivo con montos rápidos y vuelto, tarjeta o SINPE, y cobrar en un solo paso (`sp_venta_rapida`, idempotente). Número de orden del día, sin impuesto de servicio, comprobante electrónico si está activo. Con pantalla de cocina, tablero de pedidos para llevar listos para entregar.
- Pedidos de mostrador sin mesa (`PEDIDO.tipo_servicio`, `nombre_cliente`, `id_mesa` opcional) visibles en caja, cocina, pedidos, ticket y reportes (nuevo agrupamiento «Por modalidad»).
- Sin pantalla de cocina, la caja cobra y el mesero entrega pedidos aunque la cocina no los haya marcado listos.
- Actualización de base de datos **010** (`restaurante:actualizar`).

## [Sin publicar] — 2026-12-04 · Precios de los planes desde la consola

### Nuevo
- **Consola → Planes: cambiar los precios** (mensual, anual y usuario extra) de cada plan, con confirmación, validación (el anual no puede pasar de 12 meses) y registro en la auditoría con antes y después. «Volver a los de lista» restaura los de `config/planes.php`.
- Los precios viven en la tabla `PRECIO_PLAN` de la base central y se sobreponen a `config/planes.php` al arrancar (copia en `storage/app/planes-precios.json` para no consultar la base en cada visita). Rigen de inmediato en la página comercial, al contratar y al renovar; lo ya cobrado no cambia.
- `actualizar.sh` ejecuta `empresas:preparar` en las instalaciones multiempresa para crear las tablas nuevas de la base central.

## [Sin publicar] — 2026-12-03 · Auditoría UX/UI (docs/UX_UI_AUDIT.md)

### Interfaz
- Accesibilidad: filtros de Pedidos y Facturas asociados a su etiqueta; líneas de receta con nombre accesible; objetivos táctiles de al menos 24 px (botones −/+ de contratar, «Volver», enlaces del panel, casillas); sin saltos de encabezado en /contratar.
- Sin rebotes en las animaciones (el token `--curva-rebote` ahora es una salida suave).
- Fuera los adornos genéricos: franjas de color en tarjetas y avisos, brillos y degradados en los paneles oscuros, manchas y puntos en el fondo del acceso, antetítulos sobre los titulares (acceso y páginas de error).
- Texto: el acceso le habla al personal; «Dashboard» pasa a «Panel»; estados de pedido legibles en los filtros.

## [Sin publicar] — 2026-12-03 · Auditoría de seguridad (SECURITY_AUDIT_REPORT.md)

### Seguridad
- **Permisos de MySQL huérfanos**: al borrar la base de una empresa se revocan también sus permisos (`AprovisionadorEmpresa::revocarPermisos`); comando `empresas:limpiar-permisos` para los que ya quedaron.
- **Fuerza bruta repartida entre IP**: además del límite por correo + IP, 20 intentos por correo cada 15 minutos.
- **Sin enumeración de cuentas**: el motivo de una empresa suspendida solo se muestra con la contraseña correcta, y un correo sin cuenta tarda lo mismo que una contraseña revisada.
- La empresa del enlace para restablecer la contraseña solo se usa si la firma es válida.
- Reporte de ventas con un rango máximo de 731 días; exportarlo, 10 veces por minuto.
- Sin ruta pública `storage/{path}` (`serve => false`).
- Pruebas `AuditoriaSeguridadTest`: fuerza bruta, inyección SQL, XSS guardado, IDs alterados en formularios, rutas GET destructivas.
- **Un usuario de MySQL por restaurante**: cada empresa entra con `app_eN` y sus roles `rol_*_eN`, que solo ven su base; los roles compartidos pierden los permisos sobre ella. Comando `empresas:usuarios-bd` (lo ejecuta `actualizar.sh`).
- **Permiso «Aplicar descuentos»** (`caja.descuento`, actualización 009): sin él la caja cobra sin descuento.
- ONVO: un cobro sin monto o sin moneda ya no se da por pagado.

## [Sin publicar] — 2026-12-03 · Jerarquía de permisos, insumos en cada empresa y captura de cocina

### Seguridad
- **Nadie administra a alguien con más permisos que él.** Antes, quien solo podía editar empleados podía cambiar el ID en la dirección, abrir la ficha del administrador y cambiarle la contraseña, o asignarse un rol más alto. Ahora editar, eliminar, cerrar la sesión o restablecer la verificación en dos pasos de una persona con permisos que uno no tiene responde 403; la lista de roles solo ofrece los que uno puede asignar, y un rol no se crea ni se amplía con permisos que uno no tiene (`App\Support\Jerarquia`). El administrador, que tiene todos, no cambia.

### Corregido
- **Error al crear insumos en los restaurantes contratados**: `actualizar.sh` solo actualizaba la base principal, así que a las bases de cada empresa no les llegaba la actualización de proveedores (columna `INSUMO.id_proveedor`). Ahora también corre `empresas:ejecutar restaurante:actualizar`.
- El módulo Proveedores aparecía en «Otros» al asignar permisos; ahora está en «Carta e inventario».

### Cambiado
- **Permisos de roles**: los que quien edita no tiene se ven bloqueados (candado, sin poder marcarse); el contador cuenta solo los que puede dar y los interruptores de módulo y «Todos» solo mueven esos.
- **Captura real de la pantalla de cocina** (`img/sistema/cocina.jpg` y WebP) en la galería de la página inicial, la página de comandas y el artículo sobre pedidos de cocina. Se tomó con un restaurante de demostración temporal que se borró después.

## [Sin publicar] — 2026-12-03 · Imágenes WebP y script de publicación

### Nuevo
- **`deploy/ubuntu/publicar-seo.sh`**: en un servidor ya instalado pone el dominio canónico (y GA4 / Search Console si se dan) en el `.env`, agrega gzip y caché del navegador a Nginx (con respaldo y vuelta atrás si la configuración falla), amplía el certificado a `www` y lo redirige con 301 al dominio sin `www`, y revisa canónica, robots, sitemap, gzip, `noindex` y redirección. Es seguro repetirlo.
- **Imagen para redes** de 1200×630 (`img/sistema/social.jpg`); el tamaño de `og:image` se lee del archivo.

### Cambiado
- **Capturas en WebP** con `<picture>` y el JPG de respaldo (la mitad del peso); la imagen principal se precarga en WebP.
- `.env.production.example` trae `SEO_URL_CANONICA`, `GOOGLE_ANALYTICS_ID` y `GOOGLE_SITE_VERIFICATION`.

## [Sin publicar] — 2026-12-03 · Precios en colones

### Cambiado
- **Los planes se cobran en colones y bajan de precio** (más IVA): Esencial ₡12 900/mes (antes $29), Profesional ₡24 900 (antes $59) y Premium ₡46 900 (antes $109). El anual sigue equivaliendo a 10 meses: ₡129 000, ₡249 000 y ₡469 000. Usuario extra: ₡2 900, ₡2 500 y ₡1 900 al mes.
- Los montos se muestran al estilo de Costa Rica (₡12 900, ₡14 577,50) en la página, la ventana de pago, «Mi plan», el comprobante por correo y la consola (`Formato::monto`, y el mismo criterio en `inicio.js`, `pago.js` y `panel.js`). Cada cobro ya hecho se muestra en su propia moneda.
- ONVO recibe `currency: CRC`. En la consola, los totales cobrados y la gráfica de ingresos suman solo los cobros en la moneda vigente, para no mezclar dólares con colones.
- Condiciones de contratación, preguntas frecuentes y pie: «precios en colones». Sin colones no aplica el aviso de cargos por compras en otra moneda.

## [Sin publicar] — 2026-12-03 · SEO y páginas comerciales

### Nuevo
- **Páginas de soluciones** con contenido propio, capturas reales, preguntas frecuentes y enlaces entre sí: `/sistema-punto-de-venta`, `/sistema-comandas-restaurantes`, `/control-inventario-restaurantes`, `/facturacion-electronica-restaurantes` (anunciada «en certificación») y `/software-para-sodas`. Se definen en `config/soluciones.php`.
- **Blog** (`/blog`) con cuatro guías: elegir un software para restaurante, controlar el inventario, organizar los pedidos de cocina y administrar una soda. Se listan en `config/blog.php`.
- **Pedir una demostración** (`/demostracion`): formulario con provincia, tipo de negocio y horario que llega por correo a ventas (sin tablas nuevas). Tiene campo trampa contra robots, límite de 5 envíos cada 10 minutos y, si el correo falla, ofrece WhatsApp con los datos ya escritos.
- **Aviso de privacidad del sitio** (`/aviso-de-privacidad`), distinto de la plantilla de privacidad de cada restaurante.
- **Google Analytics 4 opcional y con consentimiento** (`GOOGLE_ANALYTICS_ID`): no se carga nada hasta que la persona acepta en el aviso de cookies. Mide clics en WhatsApp, correo, demostración, planes y contratación, y los formularios enviados (`public/js/paginas/analitica.js`). La CSP abre los dominios de Google solo en las páginas públicas y solo si hay ID.
- **Verificación de Search Console** por etiqueta (`GOOGLE_SITE_VERIFICATION`), solo en la página inicial.

### Cambiado
- **URL canónicas** desde `SEO_URL_CANONICA` (o `APP_URL`), nunca desde el dominio de la petición: canonical, Open Graph, sitemap y robots ya no cambian si se entra por `www`, por IP o por un túnel.
- **Metadatos y datos estructurados en todas las páginas públicas** (`comercial/partials/seo`): título y descripción únicos, Open Graph, Twitter, `hreflang` es-CR, Organization, WebSite, SoftwareApplication con los planes, BreadcrumbList, BlogPosting y WebPage. No se usa FAQPage ni valoraciones.
- **Página inicial**: el H1 dice «Software para restaurantes en Costa Rica» sin perder el eslogan; nueva sección de soluciones; botón «Pedir una demostración»; encabezado y pie compartidos con las demás páginas (`layouts/comercial`).
- **Condiciones de contratación** pasan al diseño comercial, con metadatos.
- **Sitemap** con las páginas nuevas y sus fechas. Salen `/privacidad` y `/terminos`, que son plantillas de cada restaurante.
- **Lo que no es público lleva `X-Robots-Tag: noindex, nofollow`** (inicio de sesión, paneles, plantillas legales de restaurante…). Las páginas públicas se marcan con el middleware `publica`.
- **Textos corregidos para no prometer lo que no hay**: la factura electrónica figura «en certificación» (no «en todos los planes»); la pantalla de cocina ya no dice «por estaciones»; en `PRODUCT.md`, «cuentas divididas» pasa a «varios métodos de pago en un cobro».
- **Instalador Ubuntu**: compresión gzip y caché del navegador para imágenes y fuentes (30 días) y CSS/JS (1 hora); `sw.js` sin caché.

## [Sin publicar] — 2026-12-03 · Proveedores

### Nuevo
- **Carta e inventario → Proveedores**: alta, edición, búsqueda (nombre, cédula, contacto, teléfono, correo) y baja de proveedores, con persona de contacto, teléfono, correo, dirección, notas (días de entrega, condiciones) y estado activo o inactivo. El listado muestra cuántos insumos abastece cada uno y la ficha, cuáles son y si están con stock bajo.
- **Proveedor habitual de cada insumo**: se elige en el formulario del insumo (solo proveedores activos, más el que ya tenía) y aparece en el listado de insumos, que también busca por proveedor. Un proveedor que abastece insumos no se puede eliminar: se desactiva.
- Actualización 008: tabla `PROVEEDOR` (nombre y cédula únicos; la cédula se guarda sin guiones), `INSUMO.id_proveedor`, `sp_proveedor_insertar` / `actualizar` / `eliminar` / `consultar` y los permisos `proveedores.ver` / `crear` / `editar` / `eliminar` para el rol Administrador. Se aplica con `php artisan restaurante:actualizar`.

## [Sin publicar] — 2026-12-02 · Consola de superadministración

### Nuevo
- **Verificación en dos pasos obligatoria** para entrar a la consola, cierre de sesión por inactividad y protección del último operador activo.
- **Panel** con indicadores de restaurantes, cuentas y suscripciones, alertas (vencidos, en gracia, por vencer, suspendidos, bases sin respuesta, intentos fallidos) y gráficas de crecimiento, cobros, situación y actividad, todo calculado con datos reales.
- **Restaurantes**: búsqueda por nombre, número, propietario o correo; filtros combinables; exportación CSV; ficha con contacto, registro, última actividad y propietarios; desactivar, suspender o bloquear por horas (con motivo y cierre de sesiones), cambio de plan que advierte de las consecuencias, **eliminación lógica** (conserva la base, los pagos y la auditoría) y restauración.
- **Usuarios** de todos los restaurantes con filtros por restaurante, rol, estado y fecha de ingreso; ficha con último acceso y sesión; editar datos y rol, bloquear por un tiempo, cerrar su sesión y eliminar (el sistema lo impide si tiene pedidos, turnos o facturas).
- **Sesiones** abiertas de todos los restaurantes, con cierre real en el servidor; **Planes** con restaurantes por plan y vencimientos; **Auditoría** de solo lectura con antes y después, filtros y CSV; **Operadores**; búsqueda global.

### Seguridad
- La bitácora de la plataforma no se puede modificar ni borrar (triggers en la base). Límites de peticiones propios para la consola, por operador y por tipo de acción.

## [Sin publicar] — 2026-12-02 · Plataforma multiempresa

### Nuevo
- **Multiempresa con una base por empresa**: cada restaurante tiene su propia base (`RestauranteDB_e<id>`) y la base central `RestauranteCentral` guarda empresas, planes, contrataciones y a qué empresa pertenece cada correo. El inicio de sesión, la recuperación de contraseña, la caché, los respaldos y las tareas programadas usan la base de la empresa. `php artisan empresas:preparar` convierte la instalación actual en la empresa 1.
- **La empresa se crea al pagar**: base con el esquema completo y los catálogos iniciales (sin datos de demostración) y la cuenta del administrador; la página del resultado y el correo traen «Crear mi contraseña». La primera vez que entra, el administrador escribe el **nombre de su empresa**.
- **Lo que permite cada plan**: los módulos que el plan no incluye se ocultan del menú y responden 403 (`config/planes.php` → `restricciones`), y los empleados activos se limitan a los incluidos por rol más los usuarios extra. **Control → Mi plan** muestra vigencia, uso y lo que falta, y lleva a renovar o cambiar de plan.
- **Vencimiento**: aviso 7 días antes, 7 días de gracia y luego solo consulta hasta renovar.
- **Consola de la plataforma** (`/plataforma`), con su propio inicio de sesión (`php artisan plataforma:operador`): todos los restaurantes con plan, vigencia, usuarios e ingreso mensual recurrente; alta manual sin pago; cambio de plan, usuarios extra y vencimiento; suspender y reactivar (cierra las sesiones); agregar personal a cualquier restaurante, activarlo o desactivarlo y generar su enlace de contraseña; lista de contrataciones; bitácora de cada acción.

## [Sin publicar] — 2026-12-01 · Factura electrónica de Hacienda (v4.4)

### Nuevo
- **Comprobantes electrónicos v4.4** emitidos desde la caja: tiquete electrónico (04) en cada cobro, o factura electrónica (01) si el cliente tiene cédula; **nota de crédito** (03) al anular una factura cuyo comprobante no fue rechazado. El servicio del 10 % va como «otro cargo» (código 06), el descuento se reparte por línea y los medios de pago (efectivo, tarjeta, SINPE Móvil) se descuentan del vuelto. Los totales del XML cuadran exactos con la caja (verificado sobre 13 334 facturas).
- **Firma XAdES-EPES en PHP puro** (`App\Support\Fe\Firmador`, openssl + DOM) con la política de Hacienda: no requiere Java ni Node. Los XML firmados se validan en las pruebas contra los **XSD v4.4** (`resources/xsd/v4.4`) y contra los publicados en el ATV (`resources/xsd/v4.4-atv`), más estrictos en algunos campos.
- **Envío y consulta al API de Hacienda** (`App\Support\Fe\Hacienda`): token OAuth del ATV en caché, `POST /recepcion` y consulta del estado con el MensajeHacienda. `fe:procesar` corre cada minuto y reintenta con espera creciente si Hacienda no responde. Con PHP-FPM el envío se intenta además justo después de responder a la caja. La caja nunca se detiene por Hacienda.
- **Control → Facturación electrónica**: ambiente (pruebas/producción), sucursal y terminal, usuario y contraseña del ATV, llave .p12 y PIN (se valida al subirla y se muestra su titular y vencimiento), «Probar conexión». Solo se activa con los datos del emisor completos.
- **Ventas → Comprobantes electrónicos**: estado de cada comprobante (pendiente, enviado, aceptado, rechazado, error), motivo del rechazo, descarga del XML firmado y de la respuesta de Hacienda, y «Procesar ahora» o «Volver a firmar y enviar».
- **Código CABYS** en Productos, con **buscador del catálogo de Hacienda** (API pública, a través del servidor y en caché); con la emisión activa la caja no cobra productos sin CABYS. El menú de ejemplo trae sus códigos.
- **Comprobante por correo al cliente** cuando Hacienda lo acepta (si dio correo): resumen en el cuerpo y adjuntos el XML firmado y la respuesta de Hacienda. «Enviar/Reenviar al cliente» en el detalle del comprobante.
- **Situación «sin internet»** (3 en la clave) para los comprobantes generados mientras no hay conexión con Hacienda; se envían solos al volver.
- El ticket muestra el tipo de comprobante, el consecutivo, la clave numérica y, en pruebas, «sin validez fiscal».
- **Clientes en la caja**: al cobrar se busca el cliente por nombre (sin importar tildes) o por cédula, en lugar de elegirlo de una lista con todos. «Registrar cliente nuevo» consulta la cédula en el padrón del Registro Civil (GoMeta, con Hacienda de respaldo) y llena nombre y apellidos; el cajero agrega el correo, el consentimiento de privacidad y lo guarda sin salir del cobro. Si la cédula ya estaba registrada, se elige ese cliente. El cajero solo ve los últimos 4 dígitos de la cédula y el correo parcial. Actualización 007 (`sp_cliente_buscar` y permisos del cajero). Variable opcional `PADRON_GOMETA_LLAVE`.

### Corregido
- Caja: guardar un cliente nuevo fallaba en el navegador (error 419) porque la plantilla operativa no tiene `<meta name="csrf-token">`; el componente lleva ahora su propio token. Las pruebas automáticas no lo detectaban porque Laravel no verifica CSRF al probar; se encontró en la prueba en Edge.
- Factura electrónica: las cédulas jurídicas que empiezan con 2 (Gobierno Central) o 4 (instituciones autónomas) se declaraban como NITE; ahora van como jurídicas.
- **Los meseros no podían registrar comandas** (ni los cajeros cobrar): al restaurar un respaldo, MySQL vuelve a crear los procedimientos y borra sus permisos `EXECUTE`, que `mysqldump` no guarda. `RespaldoMysql::restaurar` ahora los vuelve a otorgar (`otorgarPermisosRutinas`), tomándolos de los scripts del proyecto.

### Base de datos
- Actualización 006: `FE_CONFIGURACION` (secretos cifrados con `APP_KEY`, solo legible por el rol administrador), `PRODUCTO.cabys`, `CONSECUTIVO_FE` (consecutivo reservado con bloqueo, sin duplicados entre cajas) y `COMPROBANTE_ELECTRONICO` (con `correo_enviado`). Variable `FE_PROVEEDOR_SISTEMAS`.

## [Sin publicar] — 2026-11-30 · Correcciones de la auditoría comercial

### Nuevo
- **Formulario de tarjeta de ONVO dentro del sitio** (`/contratar/pagar/{orden}`): el servidor crea el cobro (`POST /v1/payment-intents`) y la página muestra el formulario de ONVO (SDK en un iframe de `sdk.onvopay.com`) junto al resumen del plan, con aviso de modo de prueba y mensajes claros si el banco rechaza la tarjeta. Solo esa página permite en la CSP el script y el iframe de ONVO y sus estilos en línea; el resto del sitio sigue estricto. Nueva variable `ONVO_PUBLIC_KEY`.

### Corregido
- **Impresión del ticket**: salía en hoja carta estirada porque `@page { size: 80mm auto }` no es CSS válido. Ahora la hoja tiene el ancho del rollo (80 o 58 mm) y el largo del ticket, en una sola página; en 58 mm los montos ya no se parten en dos líneas.
- El service worker pide a la red los archivos sin versión (`?v=`), para no mostrar un estilo o script viejo después de una actualización.
- **La pasarela de pago pasa de Tilopay a ONVO Pay**: la ventana crea una sesión de cobro en ONVO (monto en centavos calculado en el servidor, correo del cliente y número de orden) y lleva a su formulario seguro. Al volver, o al llegar el webhook firmado (`/contratar/webhook/onvo`, HMAC con `ONVO_WEBHOOK_SECRET`), el resultado se confirma consultando la sesión y el cobro en ONVO; un pago confirmado gana aunque antes se hubiera cancelado. Actualización 005 (`sesion_pasarela`). Variables `ONVO_SECRET_KEY`, `ONVO_WEBHOOK_SECRET` y `ONVO_SIMULAR` en lugar de las de Tilopay.
- **Aplicación instalable (PWA)**: el sistema se instala en celulares, tablets y computadoras con el nombre del restaurante (`/manifest.webmanifest`, íconos en `public/img/pwa/`). El ingreso ofrece «Instalar la aplicación» (o explica cómo hacerlo en iPhone). El service worker (`public/sw.js`) guarda solo archivos estáticos y la pantalla «Sin conexión»; las pantallas con pedidos, cuentas o existencias siempre se piden al servidor. Requiere HTTPS (o `localhost`).
- **Comprobante por correo al cliente** al confirmarse el pago: personalizado con su nombre, restaurante, plan, desglose con IVA, orden, tarjeta, próximo cobro y pasos siguientes, con «responder a» ventas y el enlace «Ver mi plan».
- **Verificación del correo antes de cobrar**: el dominio tiene que poder recibir correo (registros MX o A/AAAA en el DNS; «MX nulo» se rechaza). Si se parece a uno común («gmial.com»), se sugiere la corrección y se pide confirmarlo una vez. Se vuelve a verificar antes de enviar el comprobante.
- **«Mi plan»**: quien ya pagó queda reconocido en ese dispositivo (cookie cifrada con el número de orden) o con el enlace firmado del comprobante (90 días). En «/» ve su plan, vigencia, quién pagó y cómo pedir ayuda; la página de planes solo aparece si la pide («Ver planes y precios»). «Dejar de reconocer este dispositivo» para equipos compartidos.
- **Ventana de pago con tarjeta (Tilopay)** en la página comercial: elige plan, mensual o anual y usuarios extra; muestra el desglose con IVA y el total; pide los datos del restaurante y lleva al formulario seguro de Tilopay. El monto se calcula en el servidor (`App\Support\Cotizacion`), la orden se guarda en `CONTRATACION` (actualización 004) y el resultado se confirma consultando a Tilopay, nunca con los parámetros del retorno; un monto aprobado distinto no se da por pagado. Página `/contratar` sin JavaScript, páginas de resultado (pagado, rechazado, en revisión), aviso a ventas por correo y pasarela simulada solo para desarrollo (`TILOPAY_SIMULAR`). Variables `TILOPAY_API_USER`, `TILOPAY_API_PASSWORD`, `TILOPAY_KEY`; la CSP permite enviar el formulario a Tilopay.
- **Nuevo estilo de la página comercial**: el estándar de las páginas de precios SaaS (blanco, aireado, un solo verde de acción), en lugar de la «baldosa hidráulica». Pantallas completas reales del sistema (salón en el héroe; caja, menú, inventario y reportes en pestañas), en lugar de recortes.
- **Rediseño de la página comercial** («baldosa hidráulica»): piso de baldosas trazado a compás, esquinas rectas y trazo monolineal como el logotipo; elegidor «Arme su equipo» que recomienda el plan según meseros, cajeros y cocina (con usuarios extra e IVA); capturas reales del sistema; precios con moneda e IVA visibles junto al selector; tarjetas más cortas y comparación plegada; plan recomendado primero y barra fija en celulares; WhatsApp de ventas (`SISTEMA_MARCA_WHATSAPP`). Sin cambios en planes ni precios.
- **Página comercial en «/»** con 3 planes (Esencial, Profesional, Premium), pago mensual o anual (2 meses gratis), usuarios incluidos por rol y usuario extra; comparación y preguntas frecuentes. Precios en `config/planes.php`; se apaga con `PAGINA_COMERCIAL=false`.
- **Instalación automática en Ubuntu Server 26.04** (`deploy/ubuntu/instalar-servidor.sh`): PHP-FPM, MySQL 8.4 local, Nginx, HTTPS, firewall, fail2ban, cron, permisos mínimos y verificación final; `actualizar.sh` para versiones nuevas. `deploy/windows/asegurar-equipo-local.ps1` para el equipo de desarrollo.
- **Configuración de la empresa** (Control → Empresa): nombre comercial, razón social, identificación, actividad económica, contacto, dirección, logo, moneda, tasas de IVA y servicio, mensaje del ticket, responsable de datos y retención de bitácora. El nombre y el logo se usan en menú, login, tickets y páginas legales; las tasas, en el cobro.
- `restaurante:instalar`: instalación guiada con contraseña aleatoria para `restaurante_app`, administrador propio y cuentas de prueba desactivadas.
- `restaurante:actualizar` y `database/sql/actualizaciones/` con la tabla `VERSION_ESQUEMA`.
- Respaldo automático diario con rotación, copia externa cifrada (AES-256-GCM) y `restaurante:descifrar`.
- `restaurante:depurar`: retención de bitácora y sesiones.
- Recuperación de contraseña por correo (enlace firmado, 30 minutos, un solo uso).
- Páginas `/privacidad` y `/terminos` (plantillas), consentimiento de clientes, exportación y anonimización.
- Exportación CSV del reporte de ventas y paginación.
- Páginas de error propias (403, 404, 419, 429, 500, 503).
- `restaurante:historial`: un año de ventas ficticias y coherentes para pruebas de volumen.
- Términos y condiciones completos (cuentas, uso, supervisión, comprobantes, propiedad intelectual, ley aplicable); siguen pendientes de revisión legal.
- País de la empresa y ubicación en cascada (país → provincia → cantón → distrito) con API interna `/api/ubicaciones` y datos locales (actualización 002).
- Marca del software «Arqenta System» (`SISTEMA_MARCA`) como firma en login, panel, páginas legales, errores, correo y ticket.
- Pantalla de permisos rediseñada (secciones, tarjetas por módulo, búsqueda, permisos sensibles) y menú lateral que conserva su posición.
- Fase `montos` en el kit de MySQL y flujo de CI en GitHub Actions.

### Seguridad
- **Verificación en dos pasos (TOTP)**: obligatoria para quien tiene permisos administrativos (`SEGURIDAD_2FA_OBLIGATORIA`), opcional para el resto. Secreto cifrado con APP_KEY, 8 códigos de respaldo de un solo uso (guardados como HMAC), protección contra reutilización de códigos, límite de intentos y desafío que vence en 5 minutos. Pantalla «Seguridad de la cuenta» y restablecimiento por un administrador. Actualización 003.
- **CSP estricta**: `script-src 'self'` y `style-src 'self'` sin `'unsafe-inline'`; los estilos y scripts en línea pasaron a archivos y una prueba impide reintroducirlos.
- APP_KEY rotada; `restaurante_app` ya no tiene una contraseña fija en el script.
- Contraseñas de 12+ caracteres con mayúsculas, minúsculas y números; se cierran las sesiones al cambiar contraseña, rol o estado.
- Cabeceras de seguridad (CSP, X-Frame-Options, nosniff, Referrer-Policy, HSTS con HTTPS).
- `rol_administrador` ya no puede borrar facturas ni pagos ni modificar la bitácora.
- `DB_IMPERSONAR_ROLES=true` por defecto; corregido que con roles activos los procedimientos no se encontraban (MySQL oculta su firma en `information_schema` cuando el permiso viene de un rol) y que la cabecera de sesión fallara para cajeros (el rol del empleado se carga antes de `SET ROLE`).
- Bloqueo de escrituras (503) mientras se restaura un respaldo.
- Fotos y logos re-codificados (sin EXIF ni contenido incrustado).
- Sin CDN: íconos, fuentes y librerías servidos desde `public/vendor`.
- Limpieza de `public/` (plantilla de demostración, zip, archivos de compilación) y reglas en `.htaccess`.
- Dependencias actualizadas (Laravel 12.74, Symfony 7.4.2x); `composer audit` sin avisos. Eliminado `barryvdh/laravel-dompdf` (sin uso).
- En producción, `APP_DEBUG=true` se ignora y se registra.

### Cambios
- **PHP 8.6 y Laravel 13** (13.44, PHPUnit 12, Symfony 8.x): sin avisos de obsolescencia; mínimo PHP 8.4. `config/database.php` usa `Pdo\Mysql::ATTR_SSL_CA` en PHP 8.5+.
- El ticket se identifica como **comprobante interno** y muestra los datos fiscales de la empresa.
- El cobro toma el IVA y el servicio de la configuración de la empresa.
- Logs diarios (`LOG_STACK=daily`).

### Eliminado
- Código sin uso: `User`, `UserFactory`, layouts y estilos antiguos, `sondeo.js`, fondos fotográficos.
