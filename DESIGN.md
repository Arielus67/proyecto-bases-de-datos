---
name: Arqenta System
description: Página comercial y trámite de contratación de Arqenta System, con el oficio de una página de precios SaaS limpia.
colors:
  blanco: "#ffffff"
  niebla: "#f5f8f7"
  niebla-honda: "#eaf0ee"
  borde: "#dde6e3"
  borde-fuerte: "#c3d1cd"
  tinta: "#0f3b3a"
  tinta-suave: "#3f5a58"
  tenue: "#5a7270"
  hondo: "#0c2f2e"
  marca: "#0e9f6e"
  accion: "#077a56"
  accion-honda: "#05613f"
  accion-velo: "#e3f4ed"
  accion-sobre-hondo: "#12b07c"
  accion-sobre-hondo-hover: "#3ccb98"
  texto-sobre-accion-clara: "#06261d"
  texto-sobre-hondo: "#d3e6e2"
  tenue-sobre-hondo: "#a9c9c4"
  columna-destacada: "#f1f9f5"
  error: "#b42318"
  error-velo: "#fef3f2"
  prueba: "#8a5a12"
  prueba-velo: "#fbf3e4"
typography:
  display:
    fontFamily: "Schibsted Grotesk, ui-sans-serif, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "clamp(2.375rem, 3.6vw + 1rem, 4rem)"
    fontWeight: 700
    lineHeight: 1.04
    letterSpacing: "-0.035em"
  headline:
    fontFamily: "Schibsted Grotesk, ui-sans-serif, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "clamp(2rem, 2vw + 1.2rem, 2.875rem)"
    fontWeight: 700
    lineHeight: 1.1
    letterSpacing: "-0.03em"
  title:
    fontFamily: "Schibsted Grotesk, ui-sans-serif, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "1.5rem"
    fontWeight: 700
    lineHeight: 1.1
    letterSpacing: "-0.025em"
  body:
    fontFamily: "Schibsted Grotesk, ui-sans-serif, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "1.0625rem"
    fontWeight: 400
    lineHeight: 1.6
  body-small:
    fontFamily: "Schibsted Grotesk, ui-sans-serif, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "0.9375rem"
    fontWeight: 400
    lineHeight: 1.55
  label:
    fontFamily: "Schibsted Grotesk, ui-sans-serif, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 600
    lineHeight: 1.4
  cifra-grande:
    fontFamily: "Martian Mono, ui-monospace, SFMono-Regular, Consolas, monospace"
    fontSize: "2.75rem"
    fontWeight: 600
    lineHeight: 1
    letterSpacing: "-0.02em"
    fontFeature: "tnum"
  cifra:
    fontFamily: "Martian Mono, ui-monospace, SFMono-Regular, Consolas, monospace"
    fontSize: "1rem"
    fontWeight: 400
    lineHeight: 1.4
    letterSpacing: "-0.02em"
    fontFeature: "tnum"
rounded:
  barra: "6px"
  boton: "8px"
  tarjeta: "12px"
  grande: "16px"
  pastilla: "999px"
spacing:
  "4": "4px"
  "8": "8px"
  "12": "12px"
  "16": "16px"
  "24": "24px"
  "28": "28px"
  "32": "32px"
  "48": "48px"
  margen: "clamp(20px, 4vw, 40px)"
  seccion: "clamp(72px, 9vw, 120px)"
  ancho: "1200px"
components:
  button-accion:
    backgroundColor: "{colors.accion}"
    textColor: "{colors.blanco}"
    typography: "{typography.body}"
    rounded: "{rounded.boton}"
    padding: "10px 20px"
    height: "44px"
  button-accion-hover:
    backgroundColor: "{colors.accion-honda}"
    textColor: "{colors.blanco}"
  button-accion-grande:
    backgroundColor: "{colors.accion}"
    textColor: "{colors.blanco}"
    rounded: "{rounded.boton}"
    padding: "14px 26px"
    height: "52px"
  button-accion-sobre-hondo:
    backgroundColor: "{colors.accion-sobre-hondo}"
    textColor: "{colors.texto-sobre-accion-clara}"
    rounded: "{rounded.boton}"
    padding: "14px 26px"
    height: "52px"
  button-accion-sobre-hondo-hover:
    backgroundColor: "{colors.accion-sobre-hondo-hover}"
    textColor: "{colors.texto-sobre-accion-clara}"
  button-oscuro:
    backgroundColor: "{colors.tinta}"
    textColor: "{colors.blanco}"
    rounded: "{rounded.boton}"
    padding: "10px 20px"
    height: "44px"
  button-oscuro-hover:
    backgroundColor: "{colors.hondo}"
    textColor: "{colors.blanco}"
  button-borde:
    backgroundColor: "{colors.blanco}"
    textColor: "{colors.tinta}"
    rounded: "{rounded.boton}"
    padding: "10px 20px"
    height: "44px"
  button-claro:
    backgroundColor: "{colors.blanco}"
    textColor: "{colors.tinta}"
    rounded: "{rounded.boton}"
    padding: "14px 26px"
    height: "52px"
  button-claro-hover:
    backgroundColor: "{colors.accion-velo}"
    textColor: "{colors.tinta}"
  enlace-navegacion:
    textColor: "{colors.tinta-suave}"
    rounded: "{rounded.boton}"
    padding: "10px 12px"
  enlace-navegacion-hover:
    backgroundColor: "{colors.niebla}"
    textColor: "{colors.tinta}"
  pestana-galeria:
    textColor: "{colors.tinta-suave}"
    rounded: "{rounded.pastilla}"
    padding: "8px 18px"
    height: "40px"
  pestana-galeria-activa:
    backgroundColor: "{colors.tinta}"
    textColor: "{colors.blanco}"
  segmentado:
    backgroundColor: "{colors.niebla-honda}"
    rounded: "{rounded.pastilla}"
    padding: "4px"
  segmentado-opcion-activa:
    backgroundColor: "{colors.blanco}"
    textColor: "{colors.tinta}"
    rounded: "{rounded.pastilla}"
    padding: "8px 18px"
    height: "40px"
  insignia:
    backgroundColor: "{colors.accion-velo}"
    textColor: "{colors.accion-honda}"
    rounded: "{rounded.pastilla}"
    padding: "4px 10px"
  tarjeta-plan:
    backgroundColor: "{colors.blanco}"
    rounded: "{rounded.grande}"
    padding: "32px 28px"
  tarjeta-plan-recomendado:
    backgroundColor: "{colors.blanco}"
    rounded: "{rounded.grande}"
    padding: "32px 28px"
  armador-resultado:
    backgroundColor: "{colors.hondo}"
    textColor: "{colors.blanco}"
    padding: "clamp(28px, 4vw, 48px)"
  contador:
    backgroundColor: "{colors.niebla}"
    textColor: "{colors.tinta}"
    rounded: "{rounded.tarjeta}"
    padding: "12px 12px 12px 16px"
  paso-numero:
    backgroundColor: "{colors.blanco}"
    textColor: "{colors.tinta}"
    typography: "{typography.cifra}"
    rounded: "{rounded.boton}"
    height: "44px"
  opcion-plan:
    backgroundColor: "{colors.blanco}"
    textColor: "{colors.tinta}"
    rounded: "{rounded.tarjeta}"
    padding: "12px 16px"
  campo:
    backgroundColor: "{colors.blanco}"
    textColor: "{colors.tinta}"
    rounded: "{rounded.boton}"
    padding: "10px 12px"
    height: "46px"
  aviso:
    backgroundColor: "{colors.niebla}"
    textColor: "{colors.tinta-suave}"
    rounded: "{rounded.boton}"
    padding: "12px 14px"
  aviso-error:
    backgroundColor: "{colors.error-velo}"
    textColor: "{colors.error}"
    rounded: "{rounded.boton}"
    padding: "12px 14px"
  aviso-prueba:
    backgroundColor: "{colors.prueba-velo}"
    textColor: "{colors.prueba}"
    rounded: "{rounded.boton}"
    padding: "12px 14px"
  desglose-total:
    textColor: "{colors.tinta}"
    typography: "{typography.cifra}"
    padding: "14px 0 5px"
  dialogo-pago:
    backgroundColor: "{colors.blanco}"
    textColor: "{colors.tinta}"
    rounded: "{rounded.grande}"
    width: "min(100% - 32px, 1040px)"
  resumen-pago:
    backgroundColor: "{colors.niebla}"
    padding: "28px"
---

# Design System: Arqenta System

Alcance: la página comercial pública «/» y las páginas de contratación (`/contratar`, resultado del pago, simulador). El panel interno del restaurante (`public/css/sistema/*`) tiene su propio sistema y queda fuera de este documento. Fuente de verdad: `public/css/paginas/inicio.css` (tokens en `:root`).

## Overview

**Creative North Star: "La hoja de precios bien hecha"**

Una página de precios de SaaS para restaurantes con el oficio de Stripe y Toast: blanca, aireada, el producto real a la vista y un camino de pago sin fricción. Las secciones alternan bandas de blanco y de niebla gris verdosa muy clara; el texto va en la tinta del logo y hay un solo verde que significa «actuar». La profundidad se reserva para lo que el comprador debe mirar: el producto, la calculadora, el plan recomendado y la ventana de pago.

La densidad es de página de producto, no de panel: secciones de 72 a 120 px de alto de respiro, contenedor de 1200 px, titulares grandes y apretados, cuerpo de 17 px con interlineado amplio. Toda cifra (precios, totales, contadores, número de orden) va en Martian Mono con números tabulares, así los montos se leen como un recibo y se alinean al cambiar. El resto es Schibsted Grotesk.

Rechazos confirmados: patrones de fondo, texturas, degradados decorativos y ornamento. El mundo anterior («baldosa hidráulica») se descartó por recargado y nada de él sobrevive.

**Key Characteristics:**
- Bandas de blanco (#ffffff) y niebla (#f5f8f7) separadas por bordes de 1 px gris verdoso.
- Un solo verde de acción para botones y enlaces; el verde de marca solo como acento no textual.
- Cifras en Martian Mono tabular; todo lo demás en Schibsted Grotesk.
- Pantallas reales del sistema en marcos de navegador sobrios.
- Esquinas suaves: 8 px en controles, 12 px en tarjetas pequeñas, 16 px en tarjetas grandes y diálogos.
- Sombras solo en cuatro lugares; el resto es plano.

## Colors

Paleta de tinta verde azulada sobre blanco y niebla, con un único verde de acción y un fondo hondo para los bloques de cierre y resultado.

### Primary
- **Verde Acción** (`accion`): el único color de acción. Fondo de los botones principales («Ver planes», «Pagar con tarjeta», «Contratar»), color de los enlaces, borde del plan recomendado, borde y anillo de la opción de plan elegida, marcas de «sí» en la comparación y color de la casilla. Cumple 4.5:1 con texto blanco.
- **Verde Acción Hondo** (`accion-honda`): estado hover de la acción y de los enlaces; texto de insignias sobre velo verde.
- **Velo de Acción** (`accion-velo`): fondo de la insignia «Recomendado», de la pastilla «2 meses gratis», del hover del botón claro y del icono de pago aprobado.
- **Verde Marca** (`marca`): el verde del logo. Solo para acentos que no son texto: palomitas de las listas, contorno de foco (3 px), anillo de foco de los campos. Nunca texto corrido ni fondo de botón: no da 4.5:1 sobre blanco.

### Secondary
- **Verde Claro sobre Hondo** (`accion-sobre-hondo`, hover `accion-sobre-hondo-hover`, texto `texto-sobre-accion-clara`): la versión de la acción que vive solo sobre el fondo hondo de la calculadora, con texto casi negro para mantener contraste. Es la misma acción traducida a fondo oscuro, no un segundo acento.

### Neutral
- **Blanco** (`blanco`): fondo de página, tarjetas, campos y diálogo.
- **Niebla** (`niebla`): bandas alternas, columna de resumen del pago, contadores, avisos, hover de enlaces y controles, fondo del trámite `/contratar`.
- **Niebla Honda** (`niebla-honda`): carril del control segmentado y fondo del icono neutro de resultado.
- **Borde** (`borde`): toda línea divisoria y contorno de tarjeta de 1 px.
- **Borde Fuerte** (`borde-fuerte`): contorno de campos, del paso numérico y del botón con borde; estados deshabilitados y marcas de «no».
- **Tinta** (`tinta`): el texto oscuro del logo; titulares, cuerpo, botón oscuro, pestaña activa.
- **Tinta Suave** (`tinta-suave`): bajadas, descripciones, enlaces de navegación.
- **Tenue** (`tenue`): notas, unidades («USD al mes + IVA»), ayudas y textos legales cortos.
- **Hondo** (`hondo`): bloque de resultado de la calculadora y banda de cierre; también el velo del fondo del diálogo (55 %).
- **Texto sobre Hondo** (`texto-sobre-hondo`) y **Tenue sobre Hondo** (`tenue-sobre-hondo`): texto secundario sobre el fondo hondo.
- **Columna Destacada** (`columna-destacada`): fondo de la columna del plan recomendado en la tabla de comparación.

### Estados
- **Error** (`error`, velo `error-velo`): bordes de campo inválido, mensajes de campo, aviso de error y pago rechazado.
- **Prueba** (`prueba`, velo `prueba-velo`): aviso de modo de prueba o simulador de pago.

### Named Rules
**The One Action Green Rule.** Todo lo que se toca para avanzar es Verde Acción (#077a56). El Verde Marca (#0e9f6e) nunca lleva texto: solo palomitas, foco y anillos.

**The Ink, Not Black Rule.** No hay negro ni gris neutro: los textos son tinta, tinta suave o tenue, todos de la familia verde azulada del logo.

## Typography

**Display Font:** Schibsted Grotesk (con ui-sans-serif, system-ui, Segoe UI)
**Body Font:** Schibsted Grotesk
**Label/Mono Font:** Martian Mono (con ui-monospace, SFMono-Regular, Consolas), solo para cifras

**Character:** Una grotesca firme y apretada en los titulares, legible en el cuerpo, y una monoespaciada técnica que convierte cada precio en dato de recibo. Fuentes servidas localmente.

### Hierarchy
- **Display** (700, clamp(2.375rem → 4rem), 1.04, -0.035em): el titular del héroe, centrado, en dos líneas a 1440 px.
- **Headline** (700, clamp(2rem → 2.875rem), 1.1, -0.03em): títulos de sección; la calculadora y el cierre usan la misma voz algo menor (hasta 2.375rem y 2.75rem). En `/contratar` el h1 va hasta 2.5rem.
- **Title** (700, 1.5rem, 1.1): nombre del plan, título del diálogo de pago; 1.375rem en la galería, 1.125rem en el subtítulo «Datos del restaurante».
- **Body** (400, 1.0625rem / 1rem en celular, 1.6): texto corrido; bajadas de sección a 1.125rem; héroe hasta 1.25rem con 62ch de ancho máximo; respuestas a 68ch.
- **Body small** (400, 0.9375rem, 1.55): descripciones de plan, listas de incluye, navegación, desglose.
- **Label** (600, 0.875rem): etiquetas de campo y de grupo en el pago. Sin mayúsculas sostenidas ni tracking abierto.
- **Cifra** (Martian Mono, tabular, -0.02em): precio del plan a 2.75rem/600, resultado de la calculadora a 2.25rem/600, total del desglose a 1.5rem, cifras en línea a 1rem.

Todos los h1–h3 llevan `text-wrap: balance`.

### Named Rules
**The Mono Means Money Rule.** Martian Mono aparece solo en cifras (precios, totales, contadores, número de orden). Nunca en etiquetas, titulares ni botones.

**The No Eyebrow Rule.** Ningún titular lleva una etiqueta pequeña encima (kicker o eyebrow). El titular empieza la sección.

## Layout

Contenedor centrado de 1200 px con margen lateral `clamp(20px, 4vw, 40px)`; las secciones tienen `clamp(72px, 9vw, 120px)` de relleno vertical y alternan blanco y niebla. Las cabeceras de sección miden hasta 640 px, centradas en planes y en la galería.

Orden de la página: encabezado fijo (72 px, blanco al 96 %, borde inferior al desplazarse) → héroe centrado con la pantalla del salón a todo el ancho del contenedor, cortada por el borde inferior sobre una banda de niebla → galería con pestañas en pastilla (caja, menú, inventario, reportes) → calculadora en dos columnas (1.25fr / 1fr) → planes en tres columnas iguales con 24 px de separación → comparación plegable → preguntas en dos columnas (1fr / 1.6fr) → cierre hondo (1.3fr / 1fr) → pie.

Ritmo interno en pasos de 4: 4, 8, 12, 16, 24, 28, 32, 48 px. Separadores de lista y bloques con borde superior de 1 px y 24 px de relleno.

Ventana de pago: diálogo de hasta 1040 × 920 px en dos columnas (resumen en niebla 1fr / datos 1.1fr, 28 px de relleno), cabecera fija. `/contratar` reutiliza el mismo formulario en una tarjeta de 1040 px sobre fondo niebla; los resultados usan un contenedor estrecho de 640 px.

Responsivo:
- **≤ 960 px:** se oculta la navegación; calculadora, preguntas, cierre y pago pasan a una columna; los planes se apilan a 520 px máximo con el recomendado primero.
- **≤ 640 px:** cuerpo a 1rem; botones del héroe a todo el ancho; campos en una columna; el diálogo de pago ocupa toda la pantalla sin esquinas; aparece una barra fija inferior con «Contratar».

## Elevation & Depth

Sistema plano por defecto con bordes de 1 px; la sombra es una señal de importancia, no un decorado. Todas las sombras están teñidas de tinta (rgb 15 59 58), nunca negras.

### Shadow Vocabulary
- **Sombra** (`0 1px 2px rgb(15 59 58 / .06), 0 8px 24px -12px rgb(15 59 58 / .18)`): la calculadora y las tarjetas del trámite en `/contratar` (la ventana de pago sin JavaScript y su recibo).
- **Sombra alta** (`0 2px 6px rgb(15 59 58 / .06), 0 28px 64px -28px rgb(15 59 58 / .38)`): el plan recomendado y el diálogo de pago.
- **Sombra de producto** (`0 1px 3px rgb(15 59 58 / .08), 0 40px 80px -40px rgb(15 59 58 / .45)`): los marcos de navegador con pantallas reales.

Microsombras funcionales que no cuentan como elevación: el labio del botón de acción, la pastilla elegida del segmentado (`0 1px 3px`), la línea del encabezado al desplazarse y la barra fija del celular.

### Named Rules
**The Four Lifts Rule.** Solo se elevan el plan recomendado, la calculadora, los marcos de producto y la ventana de pago (con su tarjeta en `/contratar`). Cualquier otra tarjeta queda plana con borde de 1 px.

## Shapes

Esquinas suaves y consistentes: 8 px (`boton`) en botones, campos, paso numérico, avisos y enlaces de navegación; 12 px (`tarjeta`) en marcos de navegador, contadores y opciones de plan; 16 px (`grande`) en tarjetas de plan, calculadora, comparación, diálogo y tarjetas del trámite; pastilla (999 px) en pestañas, segmentado e insignias; 6 px en la barra de dirección del marco de navegador. El marco del héroe pierde las esquinas inferiores porque se corta con la vista. Bordes siempre de 1 px; solo el plan recomendado usa 2 px en Verde Acción. Iconos de trazo en SVG a 1.15em.

## Components

### Buttons
Firmes y sobrios, sin degradados.
- **Shape:** esquinas suaves (8 px); altura mínima 44 px, 40 px en compacto, 52 px en grande.
- **Acción:** Verde Acción con texto blanco, 600, un labio de sombra mínimo; hover a Verde Acción Hondo; al presionar baja 1 px.
- **Oscuro:** tinta con texto blanco; botón de los planes no recomendados. Hover a hondo.
- **Borde:** blanco con borde fuerte y texto tinta; acción secundaria del héroe.
- **Claro / Transparente:** sobre la banda honda del cierre (blanco; o transparente con borde blanco al 45 %).
- **Acción sobre hondo:** dentro del resultado de la calculadora la acción se aclara a `accion-sobre-hondo` con texto casi negro.
- **Focus:** contorno de 3 px en Verde Marca a 2 px de distancia. Deshabilitado a 60 % de opacidad.

### Chips
- **Insignia «Recomendado» y pastilla «2 meses gratis»:** velo de acción, texto acción honda, 600, pastilla.

### Cards / Containers
- **Tarjeta de plan:** blanca, 16 px, borde de 1 px, relleno 32 × 28 px, plana. Precio en cifra grande; listas de usuarios por rol e incluye separadas por borde superior.
- **Plan recomendado:** borde de 2 px en Verde Acción y sombra alta.
- **Marco de navegador:** blanco, 12 px, barra de 36 px en niebla con tres puntos grises y la dirección en una pastilla; captura 16:10 recortada desde arriba; sombra de producto.
- **Comparación:** tarjeta blanca de 16 px con `summary` centrado; tabla con bordes de 1 px y la columna recomendada en `columna-destacada`.
- **Preguntas:** lista plegable con bordes de 1 px arriba y abajo, signo «+» que gira 45°.

### Inputs / Fields
- **Campo:** blanco, borde fuerte de 1 px, 8 px, 46 px de alto, etiqueta en Label encima. Hover: borde tinta suave.
- **Focus:** borde Verde Acción y anillo de 3 px de Verde Marca al 25 %.
- **Error:** borde y mensaje en rojo de error (0.8125rem); anillo rojo al 18 % en foco.
- **Casilla:** 20 px con `accent-color` Verde Acción.
- **Paso numérico (− n +):** grupo con borde fuerte y 8 px; botones de 44 × 44 px, valor central en cifra separado por bordes de 1 px; hover a niebla; deshabilitado en borde fuerte.
- **Segmentado (mensual / anual):** carril niebla honda en pastilla, 4 px de relleno; la opción elegida es blanca con texto tinta y microsombra. En el diálogo ocupa todo el ancho.
- **Opción de plan:** fila radio a todo el ancho, blanca, 12 px, borde de 1 px; nombre en 600, precio en cifra a la derecha, usuarios en tenue debajo. Elegida: borde y anillo de 1 px en Verde Acción.

### Navigation
- **Encabezado:** fijo, blanco al 96 %, 72 px; logo de 140 px (120 px en celular), enlaces en tinta suave 0.9375rem/500 con hover en niebla, y «Ver planes» como botón de acción compacto. Al desplazarse gana borde inferior.
- **Pestañas de la galería:** grupo en pastilla blanca con borde; pestaña activa en tinta con texto blanco.
- **Barra móvil:** fija abajo en ≤ 640 px, blanca con borde superior, sube al pasar el héroe.

### Ventana de pago (signature)
Diálogo nativo blanco de 16 px con sombra alta y velo hondo al 55 %; entra subiendo 16 px en 0.35 s. Cabecera fija con título y botón cerrar de 44 px. A la izquierda el resumen en niebla: opciones de plan, segmentado, paso numérico de usuarios extra y el **desglose** (filas de 0.9375rem con montos en cifra a la derecha; subtotal e IVA en tinta suave; total en 700 con cifra de 1.5rem tras un borde superior). A la derecha los datos del restaurante en rejilla de dos columnas, el botón de acción ancho y la nota de seguridad de Tilopay. Los **avisos** (niebla, error o prueba) son bloques de 8 px con icono y texto de 0.875rem.

### Calculadora «¿Qué plan le alcanza?» (signature)
Tarjeta de 16 px con sombra en dos columnas: contadores por rol en filas niebla de 12 px con paso numérico, y un bloque hondo con el plan sugerido, el precio en cifra de 2.25rem y la acción aclarada sobre hondo. El resultado reaparece con un desplazamiento de 8 px al cambiar.

### Resultado del pago
Tarjeta centrada de 16 px con sombra, icono en círculo de 64 px (velo de acción si se pagó, velo de error si se rechazó, niebla honda si está en revisión), titular, bajada y desglose como recibo.

## Do's and Don'ts

### Do:
- **Do** usar Verde Acción (#077a56) para todo botón principal y enlace; hover a #05613f.
- **Do** reservar el Verde Marca (#0e9f6e) para palomitas, contornos de foco y anillos: acentos no textuales.
- **Do** poner toda cifra en Martian Mono con números tabulares, y nada más en esa fuente.
- **Do** separar secciones alternando blanco y niebla (#f5f8f7) con bordes de 1 px en `borde`.
- **Do** mostrar pantallas reales del sistema dentro del marco de navegador con sombra de producto.
- **Do** mantener objetivos táctiles de 44 px y el contorno de foco de 3 px.
- **Do** teñir de tinta (rgb 15 59 58) cualquier sombra.

### Don't:
- **Don't** poner etiquetas pequeñas encima de los titulares (eyebrows o kickers).
- **Don't** usar texturas, patrones de fondo ni degradados decorativos.
- **Don't** elevar con sombra nada fuera del plan recomendado, la calculadora, los marcos de producto y la ventana de pago.
- **Don't** escribir texto en Verde Marca ni usarlo como fondo de botón.
- **Don't** introducir un segundo color de acción; el verde claro sobre hondo es solo la traducción de la acción al fondo oscuro.
- **Don't** usar negro puro ni grises neutros para el texto.
