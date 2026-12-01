---
version: 1
slug: "resources-views-inicio-pagina-blade-php"
primary_target: "resources/views/inicio/pagina.blade.php"
related_targets: ["public/css/paginas/inicio.css","public/js/paginas/inicio.js"]
---

# Página comercial de planes («/») y ventana de pago

Modo: Persuade. Público: dueños de sodas y restaurantes en Costa Rica, sobre todo en celular. Acción: elegir plan y pagarlo con tarjeta en la ventana de pago (Tilopay); correo y WhatsApp quedan como alternativa. Prueba: pantallas completas reales del sistema (datos de demostración) y cuentas del personal por rol. Restricciones: no tocar lógica de negocio (config/planes.php), CSP sin estilos ni scripts en línea, WCAG 2.2 AA, el número de tarjeta nunca toca el servidor. Vara de calidad: Toast / Square for Restaurants y Linear / Stripe. El usuario descartó el mundo de baldosa por recargado y eligió el estándar de la categoría.

## Direction contract

THESIS: La página de precios de un SaaS para restaurantes, hecha con el oficio de Stripe y Toast: blanca, aireada, el producto real a la vista y un camino de pago sin fricción. Rechaza patrones de fondo, texturas y ornamento.

OWN-WORLD: Fondo blanco y gris niebla muy claro por bandas, tinta #0F3B3A del logo para texto, verde de marca #0E9F6E como único color de acción, verde hondo para el plan recomendado. Esquinas suaves de 12 px en tarjetas y 8 px en botones, bordes de 1 px gris verdoso, sombra amplia solo en la ventana de pago y el plan recomendado. Schibsted Grotesk para todo, Martian Mono para cifras.

STORY: El visitante entiende en una vista que salón, cocina y caja quedan conectados; ve las pantallas reales; arma su equipo y ve el plan que le alcanza con IVA; toca «Pagar con tarjeta», revisa el resumen en la ventana de pago, llena los datos del restaurante y paga en el formulario seguro de Tilopay.

FIRST VIEWPORT: Encabezado blanco con logo, enlaces y «Ver planes». Titular centrado grande en dos líneas (a 1440 px) con la bajada y dos botones; debajo, a todo el ancho del contenedor, la pantalla completa del salón con un pedido armado en un marco de navegador que se corta con el borde inferior de la vista. El salón vive solo en el héroe; las pestañas de «Cada puesto con su pantalla» muestran caja, menú, inventario y reportes. El panel del dueño se dejó fuera porque, sin ventas del día en la base local, sería un estado vacío.

FORM: estándar de la categoría (canon) elegido por el usuario; seed:1f9768054ad176f6.

FINISH: unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance
