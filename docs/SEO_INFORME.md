# Informe SEO y conversión — Arqenta System

Fecha: 3 de diciembre de 2026 · Rama `migracion-mysql`

Este informe resume la auditoría, lo implementado, lo que falta configurar y la estrategia para los próximos 90 días. La única fuente de los datos de producto es el código del sistema; donde una función no existe, no se promete.

> Nota técnica: el encargo menciona SQL Server, pero el proyecto usa **MySQL** (bases `RestauranteCentral` y una base por empresa). No hizo falta tocar la base de datos para nada de esto.

---

## 1. Auditoría: lo que había y los problemas encontrados

| Tema | Estado antes | Problema |
|---|---|---|
| robots.txt | Dinámico (`SeoController`), bloquea paneles | Bien. La línea `Sitemap:` salía del dominio de la petición |
| sitemap.xml | Inicio + `/privacidad`, `/terminos`, `/condiciones-de-contratacion` | Incluía **plantillas legales de cada restaurante**, que no son contenido de Arqenta |
| Canonical | `route('inicio')` | Sigue al dominio de la petición: en local, `APP_URL` es un túnel de trycloudflare; por `www` o por IP salían canónicas distintas |
| Páginas indexables | Solo la inicial | Sin páginas para las búsquedas de punto de venta, comandas, inventario, factura electrónica o sodas. Sin blog |
| H1 inicial | «Deje la libreta. El pedido llega solo a la cocina.» | No dice qué es ni dónde («software para restaurantes en Costa Rica») |
| Privado | Sin `noindex` explícito | Login, paneles y plantillas legales dependían solo de robots.txt |
| Analítica | Ninguna | Sin forma de medir contactos ni demostraciones |
| Promesas | «Factura electrónica de Hacienda en todos los planes», «pantalla de cocina por estaciones», «cuentas divididas» | **No son ciertas hoy**: la factura v4.4 está programada pero no certificada con el ATV; la cocina no separa por estación; no hay división de cuentas (sí varios métodos de pago en un cobro) |
| Servidor (nginx) | Sin gzip ni caché del navegador | Más bytes y más peticiones repetidas |

## 2. Lo implementado

### SEO técnico
- **Dominio canónico único** (`config/seo.php`, `App\Support\Seo`): canonical, `og:url`, sitemap y robots salen de `SEO_URL_CANONICA` (o `APP_URL`), nunca de la petición. Sin parámetros de consulta.
- **Metadatos en todas las páginas públicas** (`comercial/partials/seo.blade.php`): título y descripción únicos, robots `index, follow, max-image-preview:large`, canonical, `hreflang` es-CR y x-default, Open Graph (con `article:*` en el blog), Twitter, `lang="es-CR"`.
- **Datos estructurados JSON-LD** (un `@graph` por página): `Organization` y `WebSite` en todas; `SoftwareApplication` con los tres planes reales (colones, región Costa Rica) en la inicial; `WebPage` en soluciones; `Blog` y `BlogPosting` en el blog; `ContactPage` en demostración; `BreadcrumbList` en todas las internas. **Sin** `FAQPage` (Google lo limita a sitios de gobierno y salud), **sin** valoraciones ni reseñas.
- **Indexación segura**: middleware `publica` marca lo indexable; todo lo demás recibe `X-Robots-Tag: noindex, nofollow`. La instalación de un restaurante (`PAGINA_COMERCIAL=false`) sigue con `Disallow: /`, sin sitemap y con 404 en todas las páginas nuevas.
- **Sitemap** con 14 URL y `lastmod` real (fecha de los archivos o del artículo). Fuera `/privacidad` y `/terminos`.

### Páginas nuevas
| URL | Palabra clave principal | Notas |
|---|---|---|
| `/` | software para restaurantes Costa Rica | H1 con la palabra clave **y** el eslogan; nueva sección «Soluciones» |
| `/sistema-punto-de-venta` | sistema punto de venta restaurante | Caja, pagos mixtos, IVA y 10 % de servicio, reportes |
| `/sistema-comandas-restaurantes` | sistema de comandas | Pantalla de cocina, rondas, notas, minutos de espera que cambian de color a los 10 y 20 min |
| `/control-inventario-restaurantes` | control de inventario restaurante | Recetas que rebajan insumos, alertas, proveedores. Aviso: planes Profesional y Premium |
| `/facturacion-electronica-restaurantes` | facturación electrónica restaurantes | **«En certificación»**, sin prometer que ya emite comprobantes válidos |
| `/software-para-sodas` | software para sodas | Precio del plan Esencial tomado de `config/planes.php` |
| `/blog` + 4 guías | informacionales | Ver sección 9 |
| `/demostracion` | — | Formulario que llega por correo; si el correo falla, ofrece WhatsApp con los datos |
| `/aviso-de-privacidad` | — | Privacidad del **sitio** de Arqenta (Ley 8968, cookies) |

No se creó `/software-restaurantes` (competiría con la página inicial por la misma búsqueda) ni `/software-para-cafeterias` (el sistema no tiene venta de mostrador ni «para llevar»; se hará cuando exista). Tampoco páginas por provincia (serían contenido casi duplicado).

### Conversión (UX y llamados)
- «Pedir una demostración» en el encabezado, el héroe, cada solución, cada artículo y el cierre; WhatsApp con mensaje prellenado según la página; «Ver planes y precios» siempre a mano.
- Formulario de demostración: 7 provincias, tipo de negocio, horario, permiso explícito de privacidad, campo trampa contra robots, límite de 5 envíos cada 10 minutos, mensajes de error en español y accesibles.

### Analítica (GA4, opcional)
- Se activa con `GOOGLE_ANALYTICS_ID`. Sin ID no se carga nada ni aparece el aviso.
- **Consentimiento previo**: `gtag.js` solo se descarga después de «Aceptar». La decisión se guarda en el navegador y se cambia con «Preferencias de cookies» en el pie.
- La CSP solo abre los dominios de Google en páginas públicas y solo si hay ID; los paneles nunca.
- No se usa Google Tag Manager: exigiría `unsafe-inline`/`unsafe-eval` en la CSP.
- Eventos: `contacto_whatsapp`, `contacto_correo`, `clic_demostracion`, `clic_planes`, `clic_contratar` (plan y periodo), `formulario_whatsapp`, `formulario_demostracion`, `solicitud_demostracion` (conversión principal), `inicio_pago`. Ninguno envía datos personales.

### Rendimiento (Core Web Vitals)
- Imagen principal precargada con `fetchpriority="high"`; el resto `loading="lazy"`; todas con `width`/`height` (sin saltos de diseño).
- Fuentes locales precargadas; sin librerías nuevas. CSS nuevo: 15 KB; JS de analítica: 7 KB (ninguno bloquea el render: `defer`).
- nginx (instalador Ubuntu): gzip para texto, 30 días de caché para imágenes y fuentes, 1 hora para CSS/JS, `sw.js` sin caché.
- **Capturas en WebP** con `<picture>` y el JPG de respaldo: pesan la mitad (salón 93 → 47 KB, caja 125 → 69 KB). La imagen principal se precarga en WebP.
- **Imagen para redes** de 1200×630 (`img/sistema/social.jpg`, recorte de la captura real del salón); el ancho y alto de `og:image` se leen del archivo.

## 3. Archivos

**Nuevos:** `config/seo.php`, `config/soluciones.php`, `config/blog.php`, `app/Support/Seo.php`, `app/Support/Comercial.php`, `app/Http/Middleware/PaginaPublica.php`, `app/Http/Controllers/{Solucion,Blog,Demostracion}Controller.php`, `resources/views/layouts/comercial.blade.php`, `resources/views/comercial/**`, `resources/views/soluciones/*`, `resources/views/blog/**`, `resources/views/demostracion/formulario.blade.php`, `resources/views/legal/sitio.blade.php`, `public/css/paginas/comercial.css`, `public/js/paginas/analitica.js`, `tests/Feature/DemostracionTest.php`.

**Modificados:** `routes/web.php` (rutas nuevas; ninguna existente se quitó ni cambió de URL), `bootstrap/app.php`, `CabecerasSeguridad.php`, `SeoController.php`, `LegalController.php`, `inicio/pagina.blade.php`, `legal/contratacion.blade.php`, `config/planes.php`, `PRODUCT.md`, `.env.example`, `deploy/ubuntu/instalar-servidor.sh`, `tests/Feature/{SeoTest,PermisosTest,PaginaInicialTest}.php`, `CHANGELOG.md`.

## 4. Pruebas

- `SeoTest` (15 pruebas): robots, sitemap exacto, cada URL del sitemap responde 200 sin `X-Robots-Tag`, canonical igual a su URL, un solo H1, títulos ≤ 70 y descripciones ≤ 170 caracteres **únicos**, imágenes con `alt` y dimensiones, JSON-LD válido, canonical estable con `www`/IP/túnel, H1 con palabra clave y eslogan, BlogPosting y migas, factura «en certificación», `noindex` en lo privado, GA4 solo con ID válido y solo en páginas públicas, verificación de Search Console solo en la inicial.
- `DemostracionTest` (6): envío y confirmación, validación, campo trampa, caída del correo → WhatsApp, etiquetas accesibles, límite de envíos.
- Suite completa: todas pasan (las 2 omitidas ya lo estaban antes de este cambio).
- Revisión visual en Edge a 1366 px y 504 px: soluciones, artículo, demostración e inicio.

## 5. Lo que debe hacer usted para publicar

1. **Actualizar el servidor** con el código nuevo: `sudo bash /var/www/restaurante/deploy/ubuntu/actualizar.sh migracion-mysql` (o la rama que use en producción).
2. **Un solo comando para lo demás del servidor** (`deploy/ubuntu/publicar-seo.sh`; es seguro repetirlo):
   ```
   sudo bash /var/www/restaurante/deploy/ubuntu/publicar-seo.sh --dominio arqentasystem.tech --correo SU-CORREO \
        [--ga4 G-XXXXXXXXXX] [--verificacion CODIGO]
   ```
   Pone `SEO_URL_CANONICA` (y GA4 / Search Console si los da) en el `.env`; agrega gzip y caché a Nginx (con copia de respaldo y vuelta atrás si `nginx -t` falla); amplía el certificado a `www` y redirige `www` → dominio sin `www` con 301 (solo si el DNS de `www` ya apunta al servidor; si no, avisa); refresca la caché de Laravel y revisa canónica, robots, sitemap, gzip, `noindex` del login y la redirección.
   Si todavía no tiene el código de Search Console o el ID de GA4, ejecútelo sin esas opciones y vuelva a ejecutarlo cuando los tenga.
3. **Prueba de cobro en colones**: con las llaves `onvo_test_…`, contratar el plan Esencial mensual y comprobar en el panel de ONVO un cobro de **₡14 577**. La documentación de ONVO confirma que `amount` va en céntimos para `CRC` (su ejemplo: `1000000` = ₡10 000,00), que es lo que hace el sistema.
4. Comprobar que el correo sale (`MAIL_*` en `.env`): el formulario de demostración lo usa. Si falla, el formulario ofrece WhatsApp, pero se pierde el aviso automático.
5. Revisar con un abogado el **aviso de privacidad** y las condiciones de contratación.
6. **Google Search Console**
   1. Entrar a <https://search.google.com/search-console> y «Agregar propiedad».
   2. Recomendado: propiedad de **dominio** (`arqentasystem.tech`) verificada con un registro TXT en el DNS; cubre `www` y `http`. Alternativa: propiedad de prefijo de URL `https://arqentasystem.tech/` con «Etiqueta HTML»: copiar solo el valor de `content="…"` en `GOOGLE_SITE_VERIFICATION`.
   3. En «Sitemaps», enviar `https://arqentasystem.tech/sitemap.xml`.
   4. «Inspección de URL» → pedir indexación de la inicial y de las 5 soluciones.
   5. Revisar a la semana «Páginas» (indexadas / excluidas) y «Experiencia» (Core Web Vitals).
7. **Google Analytics 4** (opcional): crear la propiedad y un flujo web, copiar el ID `G-…` en `GOOGLE_ANALYTICS_ID`. En Administrar → Eventos, marcar `solicitud_demostracion`, `contacto_whatsapp` e `inicio_pago` como **eventos clave**. Vincular GA4 con Search Console.

## 6. Perfil de Empresa de Google (SEO local)

Google solo admite perfiles de negocios con atención presencial o que **van donde el cliente**. Arqenta no tiene oficina abierta al público: si da instalación o capacitación en el local del restaurante, puede crearse como **empresa de área de servicio** (sin dirección visible, área: Costa Rica o las provincias que atienda de verdad). Si todo es remoto, Google puede rechazarlo, y es mejor no crearlo que inventar una dirección. No se agregó ninguna dirección ni teléfono fijo al sitio.

## 7. Pendiente o fuera de alcance

- **Certificación de la factura electrónica** con el ATV (ambiente de pruebas) y `FE_PROVEEDOR_SISTEMAS`. Cuando esté, cambiar los textos «en certificación» (inicio, `config/planes.php`, `soluciones/facturacion`) y su prueba.
- **Captura de la pantalla de cocina**: no hay ninguna en `public/img/sistema`; la página de comandas usa la del menú. Tomar una real (con datos de prueba) mejoraría esa página.
- **Página de cafeterías** cuando exista venta de mostrador / para llevar.
- Testimonios o casos: solo con clientes reales y su permiso.

## 8. Estrategia de 90 días

| Semanas | Acción | Medida |
|---|---|---|
| 1 | Publicar, configurar `.env`, Search Console y sitemap; pedir indexación | 14 URL enviadas, 0 errores |
| 1–2 | Redirección `www`, GA4 con eventos clave, prueba real del formulario | Primer `solicitud_demostracion` registrado |
| 2–4 | Escribir 2 de los artículos propuestos (abajo) | Indexados en ≤ 2 semanas |
| 3–6 | Perfil de Empresa (si aplica); pedir a los primeros clientes una mención o enlace en su sitio o redes | Primeros enlaces externos |
| 4–8 | Revisar en Search Console las búsquedas con impresiones y CTR bajo; ajustar títulos y descripciones de esas páginas | CTR de las 5 soluciones |
| 6–10 | Los otros 2 artículos; captura de cocina; WebP | Core Web Vitals «buenas» en móvil |
| 8–12 | Si la certificación de Hacienda se completa: actualizar textos y anunciarlo (artículo + página) | Demos desde `/facturacion-electronica-restaurantes` |
| 12 | Revisión: páginas que traen demos, búsquedas nuevas, decidir los siguientes 4 artículos | Demos por mes y por página |

Publicar un artículo útil cada 2–3 semanas rinde más que muchos cortos. Cada uno debe enlazar a 1–2 soluciones y terminar en la demostración.

## 9. Blog

**Publicados (4):**
1. Cómo elegir un software para su restaurante: 10 preguntas antes de pagar
2. Cómo controlar el inventario de un restaurante paso a paso
3. Cómo organizar los pedidos de cocina en un restaurante
4. Cómo mejorar la administración de una soda

**Propuestos, sin escribir (4):**
5. Ventajas de un punto de venta para restaurantes frente a la caja registradora
6. Errores comunes al administrar un restaurante (y cómo evitarlos)
7. Cómo calcular y controlar el costo de los platos
8. Qué debe tener un buen sistema para restaurantes en Costa Rica

Para agregar uno: una entrada en `config/blog.php` y su vista en `resources/views/blog/articulos/<slug>.blade.php`. El sitemap, el índice y los datos estructurados se actualizan solos.
