# Auditoría UX/UI — registro de problemas y soluciones

**Fecha:** 03/12/2026 · **Herramienta principal:** Impeccable 4.13 (`impeccable detect` sobre el código, más su piso de calidad) y un recorrido renderizado con Playwright y Edge.

Antes de crear o cambiar un componente, revise este registro para no repetir un problema ya corregido.

## Cómo se auditó

1. **Detector de Impeccable** sobre `resources/views`, `public/css` y `public/js`: 322 hallazgos.
   - 305 son advertencias de «fuera de DESIGN.md» (colores, tamaños y radios). `DESIGN.md` describe la página comercial; el sistema interno usa sus propios tokens (`public/css/sistema/tokens.css`). No son errores; se revisaron uno por uno los que tenían que ver con un patrón genérico.
   - 17 son patrones reales: rebotes, franjas laterales, borde de acento en tarjeta redondeada y fuentes de correo.
2. **Recorrido renderizado:** 50 páginas con sesión iniciada (panel, mesero, cocina, caja, formularios, listados y errores) y 14 páginas públicas sin sesión, cada una a **375, 768 y 1440 px**. Se midieron:
   - el código HTTP;
   - el desborde horizontal;
   - los botones y enlaces sin nombre accesible;
   - los campos sin etiqueta;
   - las imágenes sin `alt`;
   - los objetivos táctiles de menos de 24 px (WCAG 2.5.8);
   - la cantidad de `h1` y los saltos de nivel de encabezado;
   - si hay `<main>`;
   - los errores de consola.
3. **Revisión visual de capturas** contra el piso de calidad de Impeccable: sin antetítulos sobre los titulares, sin franjas de color en un lado de las cajas redondeadas, sin degradados ni brillos decorativos, movimiento con salida suave y texto en el idioma del producto.

**Estado inicial:**
- **Ya bien:** ninguna página desbordaba a lo ancho, no había errores de consola, todas tenían un `h1` y `<main>`, y no había imágenes sin `alt`. La base es sólida: tokens centralizados, componentes de botón y estados vacíos en caja, cocina, panel y listados.
- **Problemas encontrados:** los de la tabla.

## Problemas y soluciones

| # | Problema | Página | Componente | Causa raíz | Solución | Archivos | Prueba | Resultado |
|---|---|---|---|---|---|---|---|---|
| 1 | Los filtros «Estado» y «Fecha» no estaban asociados a su etiqueta: un lector de pantalla no los nombra | Pedidos, Facturas | Barra de filtros | `<label>` sin `for` ni `id` en el campo | `for`/`id` en ambos campos; estados legibles («En preparación» en vez de `EN_PREPARACION`) | `admin/pedidos/index`, `admin/facturas/index` | Recorrido renderizado | 0 campos sin etiqueta |
| 2 | En recetas, los campos de cada línea no tenían nombre; «Quitar» medía 13×22 px y «Agregar insumo» era un enlace de 20 px | Nueva/editar receta | Líneas dinámicas | Filas sin etiqueta visible ni `aria-label`, y botones con clases sueltas | `aria-label` en insumo y cantidad; los botones pasan al componente del sistema (`btn btn--secundario` y `boton-icono boton-icono--peligro`); en el celular la línea reparte el ancho sin cortar la cantidad | `admin/recetas/form`, `sistema/plantilla.css` | Recorrido renderizado a 375 px | 0 objetivos pequeños y sin desborde |
| 3 | Animaciones con rebote (`cubic-bezier(0.34, 1.56, …)`) en más de 10 lugares | Todo el sistema | Token `--curva-rebote`, menú lateral, panel | El token se llamaba «rebote» y se copiaba | El token pasa a una salida exponencial suave; la entrada del menú lateral queda en un desplazamiento corto, sin escala ni desenfoque | `tokens.css`, `menu-lateral.css`, `dashboard.css` | Detector | 0 `bounce-easing` |
| 4 | Franja de color arriba de cada tarjeta de mesa, que repetía lo que ya dicen la pastilla «Disponible» y la leyenda | Mesero | `.mesa-card::before` | Decoración que triplicaba el estado | Se quitó la franja; el estado lo comunican la pastilla, con texto, y el color del icono | `mesero.css` | Captura a 375 px | Tarjetas más limpias, mismo significado |
| 5 | Franja lateral en el aviso del acceso y en el estado de factura electrónica | Acceso, Factura electrónica | Avisos | Patrón «barra en un lado de caja redondeada» | Borde completo y tinte; los colores de factura electrónica pasan a tokens | `login.css`, `facturacion-electronica.css` | Detector | 0 `side-tab` |
| 6 | Brillo radial blanco y degradado decorativo en los paneles oscuros | Caja (cobro), Mesero (ticket), Panel (ventas de hoy), Menú lateral | Encabezados oscuros | Mismo adorno copiado en 4 lugares | Verde hondo plano (`--marca-800` / `--lateral-fondo`) | `caja.css`, `mesero.css`, `dashboard.css`, `menu-lateral.css` | Capturas a 1440 px | Sin cambio de jerarquía; menos ruido |
| 7 | Fondo del acceso con manchas de color y patrón de puntos | Acceso | Fondo de página | Decoración de plantilla | Fondo liso | `login.css` | Captura | — |
| 8 | Antetítulo «HECHO EN CASA» con línea sobre la frase de la foto | Acceso | Leyenda de la foto | Eyebrow (prohibido por el sistema de diseño) | Se quitó; la frase se sostiene sola | `auth/login`, `login.css` | Captura | — |
| 9 | El acceso del personal decía «disfrutar de una experiencia gastronómica única» | Acceso | Subtítulo | Texto genérico de plantilla, escrito para comensales | «Entra con el correo y la contraseña de tu cuenta del restaurante.» | `auth/login` | Captura | — |
| 10 | Pastilla «ERROR 404» encima del titular en todas las páginas de error | 401, 403, 404, 405, 413, 419, 429, 500, 503 | `errors/plantilla` | Eyebrow | El código pasa debajo del mensaje, como dato en texto suave | `errors/plantilla`, `error.css` | Captura a 1440 px | — |
| 11 | Salto de encabezado `h1` → `h3` | Contratar | Ventana de pago | La ventana se reutiliza en el inicio (bajo un `h2`) y en `/contratar` (bajo un `h1`) | Parámetro `nivelSubtitulo` (2 en `/contratar`, 3 en el inicio) | `contratar/ventana`, `contratar/pagina` | Recorrido renderizado | 0 saltos |
| 12 | Objetivos táctiles de menos de 24 px | Contratar (botones −/+ de 15 px de ancho), Legal («Volver», 23 px), Acceso y seguridad de la cuenta («Volver», 22 px), Panel («Ver pedidos», 19 px), Cliente (casilla de 13 px) | Botones y enlaces | El contenedor flexible encogía el botón; los enlaces sueltos no tenían alto mínimo | `flex: 0 0 44px` en −/+; alto mínimo de 44 px en «Volver» y de 32 px en los enlaces del panel; casilla de 18 px que no se encoge | `inicio.css`, `legal.css`, `login.css`, `dashboard.css`, `clientes.css`, `plantilla.css` | Recorrido renderizado a 375 px | Solo quedan casillas de 18 px junto a su etiqueta, que pasan por la excepción de espaciado de WCAG 2.5.8 |
| 13 | El menú decía «Dashboard» en un sistema en español | Panel | Menú lateral y título | Término en inglés | «Panel» | `admin/dashboard/index`, `menu-lateral` | Captura | — |
| 14 | Colores fijos (`#e5e7eb`, `#fafaf7`, `#6b7280`) en el consentimiento del cliente | Cliente | `.consentimiento` | Colores de Tailwind copiados | Tokens `--borde`, `--superficie-suave` y `--texto-suave` | `clientes.css` | Captura | — |

## Revisados y aceptados (no son errores)

- **Borde superior de color en las comandas de cocina** (`border-accent-on-rounded` en `cocina.css`). En la pantalla de cocina, el color del estado tiene que leerse a distancia y de un vistazo; es funcional, no decorativo. Se deja.
- **Arial en los correos** (`overused-font` en `correos/*`). Los clientes de correo no cargan fuentes web; Arial es la elección correcta allí.
- **Enlaces de imagen del blog «sin nombre».** Tienen `aria-hidden="true"` y `tabindex="-1"` porque duplican el enlace del título; es intencional (falso positivo de la medición).
- **Casillas de permisos de 1×1 px** en roles. Son entradas ocultas detrás de un interruptor visible con su etiqueta.
- **El número del panel que «rueda» al cargar.** Es el único momento animado del panel y respeta `prefers-reduced-motion`.

## Pendiente (sistémico, no se cambió en esta pasada)

1. **Dos sistemas de botones conviven.** Uno es el componente `.btn` / `.btn--primario` / `.boton-icono`; el otro, clases al estilo Tailwind (`rounded-md bg-primary px-4 py-2…`) traducidas a mano en `plantilla.css`. Se ven casi iguales porque `plantilla.css` las iguala, pero cada pantalla nueva puede elegir cualquiera de los dos.
   - **Solución reusable:** migrar las vistas de `admin/*` al componente `x-admin.*` y a `.btn`, pantalla por pantalla, con su captura antes y después.
   - **Por qué no se hizo ahora:** toca unas 40 vistas y su comportamiento (envíos, confirmaciones). Debe hacerse como un cambio propio, verificado pantalla por pantalla.
2. **Colores fijos en CSS de módulos.** Quedan unos 150 avisos de color fuera de tokens, concentrados en `sin-conexion.css`, `superficies.css` y `ticket.css` (este último imita papel térmico a propósito). Conviene pasarlos a tokens cuando se toque cada archivo.
3. **Los filtros y la búsqueda de Pedidos y Facturas son dos formularios con dos botones** («Filtrar» y «Buscar»). Unirlos en una sola barra mejoraría la tarea, pero cambia cómo se combinan los parámetros; se deja documentado.
4. **No se probaron con lector de pantalla real** (NVDA o VoiceOver) ni con zoom de texto al 200 %. La medición automática no reemplaza esa prueba.

## Verificación final

- Recorrido renderizado después de los cambios (50 páginas con sesión y 4 públicas, a 375, 768 y 1440 px):
  - 0 desbordes horizontales;
  - 0 errores de consola;
  - 0 campos sin etiqueta;
  - 0 saltos de encabezado;
  - 0 imágenes sin `alt`.
- Suite de pruebas: 384 pasan, 0 fallan.
- Las capturas de antes y después quedaron en la carpeta temporal de la sesión, no en el repositorio.
