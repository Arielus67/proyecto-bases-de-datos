---
name: Arqenta System
description: Página comercial pública de Arqenta System, trazada como un piso de baldosa hidráulica a compás y regla.
colors:
  cemento: "#dcdfdc"
  cemento-claro: "#eceeec"
  cal: "#f7f8f7"
  junta: "#bfc4c1"
  tinta: "#0f3b3a"
  tinta-suave: "#3b5654"
  pigmento: "#0b6b60"
  pigmento-hondo: "#07514a"
  pigmento-vivo: "#14b8a6"
  pigmento-velo: "#d3e6e1"
  ocre: "#b7791f"
  ocre-hondo: "#8a5a12"
  ocre-velo: "#f1e3c8"
typography:
  display:
    fontFamily: "Schibsted Grotesk, ui-sans-serif, system-ui, sans-serif"
    fontSize: "clamp(2.5rem, 4.2vw + 1rem, 4.6rem)"
    fontWeight: 800
    lineHeight: 1.01
    letterSpacing: "-0.035em"
  headline:
    fontFamily: "Schibsted Grotesk, ui-sans-serif, system-ui, sans-serif"
    fontSize: "clamp(2rem, 2.6vw + 1rem, 3.25rem)"
    fontWeight: 800
    lineHeight: 1.08
    letterSpacing: "-0.035em"
  title:
    fontFamily: "Schibsted Grotesk, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.75rem"
    fontWeight: 800
    lineHeight: 1.08
    letterSpacing: "-0.03em"
  body:
    fontFamily: "Schibsted Grotesk, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.0625rem"
    fontWeight: 400
    lineHeight: 1.6
  label:
    fontFamily: "Schibsted Grotesk, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1rem"
    fontWeight: 700
    lineHeight: 1.2
  cifra-grande:
    fontFamily: "Martian Mono, ui-monospace, monospace"
    fontSize: "clamp(2.6rem, 2vw + 1.8rem, 3.4rem)"
    fontWeight: 600
    lineHeight: 0.95
    letterSpacing: "-0.05em"
    fontFeature: "tnum"
  cifra:
    fontFamily: "Martian Mono, ui-monospace, monospace"
    fontSize: "0.9rem"
    fontWeight: 600
    letterSpacing: "-0.02em"
    fontFeature: "tnum"
rounded:
  recto: "0px"
  esquina: "2px"
spacing:
  xs: "8px"
  sm: "12px"
  md: "16px"
  lg: "24px"
  xl: "32px"
  xxl: "48px"
  seccion: "clamp(72px, 9vw, 128px)"
  baldosa: "96px"
components:
  boton-pigmento:
    backgroundColor: "{colors.pigmento}"
    textColor: "{colors.cal}"
    typography: "{typography.label}"
    rounded: "{rounded.esquina}"
    padding: "12px 22px"
    height: "48px"
  boton-pigmento-hover:
    backgroundColor: "{colors.pigmento-hondo}"
    textColor: "{colors.cal}"
  boton-tinta:
    backgroundColor: "{colors.tinta}"
    textColor: "{colors.cal}"
    typography: "{typography.label}"
    rounded: "{rounded.esquina}"
    padding: "12px 22px"
    height: "48px"
  boton-tinta-hover:
    backgroundColor: "{colors.pigmento-hondo}"
    textColor: "{colors.cal}"
  boton-trazo:
    backgroundColor: "transparent"
    textColor: "{colors.tinta}"
    typography: "{typography.label}"
    rounded: "{rounded.esquina}"
    padding: "12px 22px"
    height: "48px"
  boton-trazo-hover:
    backgroundColor: "{colors.tinta}"
    textColor: "{colors.cal}"
  boton-cal:
    backgroundColor: "{colors.cal}"
    textColor: "{colors.pigmento-hondo}"
    typography: "{typography.label}"
    rounded: "{rounded.esquina}"
    padding: "12px 22px"
    height: "48px"
  boton-grande:
    padding: "12px 28px"
    height: "56px"
  boton-compacto:
    padding: "10px 16px"
    height: "44px"
  placa:
    backgroundColor: "{colors.cemento-claro}"
    textColor: "{colors.tinta}"
    rounded: "{rounded.recto}"
    padding: "clamp(28px, 3.4vw, 48px)"
  modulo:
    backgroundColor: "{colors.cal}"
    textColor: "{colors.tinta}"
    rounded: "{rounded.recto}"
    padding: "26px"
  modulo-resultado:
    backgroundColor: "{colors.pigmento}"
    textColor: "{colors.cal}"
    padding: "18px 22px 20px"
  pieza:
    backgroundColor: "{colors.cal}"
    rounded: "{rounded.recto}"
    size: "14px"
  pieza-llena:
    backgroundColor: "{colors.pigmento}"
    size: "14px"
  pieza-extra:
    backgroundColor: "{colors.ocre}"
    size: "14px"
  contador-boton:
    backgroundColor: "transparent"
    textColor: "{colors.tinta}"
    size: "44px"
  contador-boton-hover:
    backgroundColor: "{colors.tinta}"
    textColor: "{colors.cal}"
  periodo-opcion:
    backgroundColor: "{colors.cal}"
    textColor: "{colors.tinta}"
    typography: "{typography.label}"
    padding: "8px 20px"
    height: "48px"
  periodo-opcion-activa:
    backgroundColor: "{colors.tinta}"
    textColor: "{colors.cal}"
  insignia:
    backgroundColor: "{colors.pigmento}"
    textColor: "{colors.cal}"
    padding: "5px 10px"
  ahorro:
    backgroundColor: "{colors.ocre-velo}"
    textColor: "{colors.ocre-hondo}"
    padding: "3px 8px"
  navegacion-enlace:
    textColor: "{colors.tinta}"
    padding: "12px 0"
---

# Design System: Arqenta System

> **Alcance.** Este sistema gobierna solo la página comercial pública en «/» (`resources/views/inicio/*`, `public/css/paginas/inicio.css`, `public/js/paginas/inicio.js`). El panel interno del restaurante tiene su propio estilo anterior (`public/css/sistema/*`, con Cormorant Garamond y DM Sans) y no se rige por este documento; no se mezclan tokens entre ambos.

## Overview

**Creative North Star: "El piso de baldosa trazado a compás"**

La página es un piso de baldosa hidráulica dibujado como plano técnico: cemento claro con juntas finas, módulos cuadrados de esquina recta y pigmento verde azulado profundo que cubre bandas y módulos completos. Cada plan es un módulo y su personal llena las piezas; el visitante arma su equipo por rol y ve qué plan le alcanza, en USD y con IVA. El tono es técnico y preciso, como el logotipo monolineal de la marca: trazos de grosor único, terminaciones cuadradas, un nodo en el centro.

La densidad es de ficha técnica, no de folleto: titulares pesados y apretados sobre placas de cemento, cifras en monoespaciada tabular, listas con rombos pequeños en vez de íconos decorativos. La profundidad es casi nula; el orden lo dan los trazos (1,5 px de tinta) y las juntas (1 px), no las sombras. La firma interactiva es que las piezas se llenan al sumar personal, tanto en el elegidor «Arme su equipo» como en cada plan.

Rechaza el héroe SaaS con vidrio, manchas de color y filas de tarjetas iguales con íconos.

**Key Characteristics:**
- Fondo de cemento con patrón de baldosa trazada (96 px) de borde a borde en héroe y planes.
- Esquinas rectas; el único redondeo es el de 2 px de los botones.
- Pigmento en superficies enteras (bandas, resultado, botón principal), nunca en degradados.
- Ocre solo como señal: el nodo de la baldosa, el usuario extra y el ahorro anual.
- Schibsted Grotesk pesada para palabras; Martian Mono para toda cifra.

## Colors

Un piso mineral: cemento y cal neutros, un pigmento verde azulado profundo y un ocre escaso, todo escrito con la tinta verde oscura del logotipo.

### Primary
- **Pigmento verde azulado** (`pigmento`): botón principal, banda de resultado del elegidor, pétalos de la baldosa, piezas incluidas, insignia «Recomendado», número de paso, rombos de lista. Cubre superficies completas.
- **Pigmento hondo** (`pigmento-hondo`): hover de botones con fondo, enlaces de texto, fondo del cierre y de la baldosa de nivel 3, nota alternativa dentro del resultado.
- **Pigmento vivo** (`pigmento-vivo`): el extremo claro del degradado de marca; vive en el logotipo, no en la interfaz. No se usa como texto ni como fondo de botón.
- **Velo de pigmento** (`pigmento-velo`): texto secundario sobre pigmento (rótulos «Le alcanza el plan», unidades).

### Secondary
- **Ocre de nodo** (`ocre`): nodo central de la baldosa, pieza de usuario extra y la etiqueta de ahorro cuando «Anual» está activo.
- **Ocre hondo** (`ocre-hondo`): texto sobre velo de ocre.
- **Velo de ocre** (`ocre-velo`): fondo de la etiqueta «meses gratis» y de la fila «Usuario extra» de cada plan.

### Neutral
- **Tinta del logo** (`tinta`): texto principal, trazos estructurales de 1,5 px, botón de tinta, opción activa del selector de periodo, anillo de foco.
- **Tinta suave** (`tinta-suave`): bajadas, descripciones, notas y pie.
- **Cemento** (`cemento`): fondo de página y del encabezado fijo.
- **Cemento claro** (`cemento-claro`): placas de texto sobre el piso, cabecera de tabla, hover del resumen plegable.
- **Cal** (`cal`): módulos (elegidor, planes, recorrido, tabla, cierre), texto sobre pigmento y tinta.
- **Junta** (`junta`): líneas de 1 px, bordes de placa, piezas vacías, separadores punteados, estados deshabilitados.

### Named Rules
**The Pigmento Entero Rule.** El pigmento se aplica como superficie completa o como trazo; nunca en degradado, mancha, brillo ni transparencia decorativa.

**The Ocre Escaso Rule.** El ocre solo marca el nodo y lo que se suma por encima del plan (usuario extra, ahorro). Si el ocre aparece en un botón o un titular, sobra.

## Typography

**Display Font:** Schibsted Grotesk (con ui-sans-serif, system-ui, sans-serif), variable 400–900, servida localmente.
**Body Font:** Schibsted Grotesk.
**Label/Mono Font:** Martian Mono (con ui-monospace, monospace), variable 100–800, servida localmente.

**Character:** Una grotesca pesada y compacta, de rotulación técnica, para todo lo que se lee; una monoespaciada de ancho generoso para todo lo que se cuenta. La pareja hace que cada precio y cada contador parezca medido.

### Hierarchy
- **Display** (800, clamp(2.5rem → 4.6rem), 1.01, −0.035em): solo el titular del héroe, máximo 13ch, sobre la placa.
- **Headline** (800, clamp(2rem → 3.25rem), 1.08, −0.035em): títulos de sección y del cierre.
- **Title** (800, 1.35–1.75rem, −0.03em): nombre del plan, paso del recorrido, título del elegidor.
- **Body** (400, 1.0625rem, 1.6): texto corrido; bajadas a 52–58ch, respuestas a 62ch. Secundario en `tinta-suave`.
- **Label** (600–700, 0.875–1rem): botones, navegación, contadores, garantías.
- **Cifra grande** (Martian Mono 600, clamp(2.6rem → 3.4rem), 0.95, −0.05em): precio de cada plan.
- **Cifra** (Martian Mono 600, 0.85–1.05rem, −0.02em, tabular): precios con IVA, valores de contador, cantidades, teléfono.

### Named Rules
**The Cifra Medida Rule.** Toda cifra que el comprador compara (precio, IVA, cantidad de usuarios, contador) va en Martian Mono con números tabulares. Las palabras nunca van en mono.

**The Titular Apretado Rule.** Los titulares usan peso 800 con tracking negativo y `text-wrap: balance`; no hay titulares en peso regular ni en mayúsculas sostenidas.

## Layout

Contenedor de 1200 px con márgenes laterales `clamp(20px, 4vw, 40px)`. El héroe y el cierre usan una rejilla de 12 columnas con separación de 24 px: placa de titular en 7 columnas, elegidor en 5. Las secciones respiran `clamp(72px, 9vw, 128px)` en vertical; las cabeceras de sección se limitan a 46rem.

Los grupos de módulos se ensamblan como baldosas contiguas: el recorrido (3 columnas) y los planes (3 columnas) comparten trazos, sin espacio entre piezas; el plan destacado sobresale 14 px arriba y abajo con borde de 3 px en pigmento. El ritmo de espaciado observado es 8 · 12 · 16 · 24 · 32 · 48 px.

Puntos de quiebre: a 1080 px la placa y el elegidor ocupan todo el ancho (el elegidor en dos columnas); a 900 px recorrido, planes (máx. 34rem, el destacado primero) y preguntas pasan a una columna; a 720 px se oculta la navegación, el encabezado baja a 64 px, los botones del héroe se apilan, el patrón de baldosa baja a 72 px y aparece una barra fija inferior con el plan recomendado. La primera pantalla del celular deja asomar el título del elegidor y su primer contador.

## Elevation & Depth

Plano por defecto. La profundidad se construye con trazos y con el cambio de material (cemento → cemento claro → cal → pigmento), no con capas flotantes. Hay sombra solo en tres piezas que deben leerse "sobre" el piso.

### Shadow Vocabulary
- **Módulo asentado** (`box-shadow: 0 1px 0 rgb(15 59 58 / .08), 0 12px 32px -18px rgb(15 59 58 / .45)`, token `--sombra`): el elegidor «Arme su equipo» y el plan destacado.
- **Placa de cierre** (`box-shadow: 0 24px 60px -30px rgb(0 0 0 / .55)`): la placa de cal sobre el piso de pigmento hondo del cierre.
- **Barra fija** (`box-shadow: 0 -10px 30px -20px rgb(15 59 58 / .6)`): barra inferior en celulares.

### Named Rules
**The Trazo Antes Que Sombra Rule.** Un módulo se separa del piso con 1,5 px de tinta; la sombra `--sombra` se reserva para el módulo que decide (elegidor y plan destacado).

## Shapes

Esquinas rectas en todo: placas, módulos, piezas, selector, tabla, insignias. La única excepción son los botones, con 2 px (`--esquina`), apenas un canto pulido. El trazo estructural es monolineal de 1,5 px (`--trazo`) en tinta; las juntas y separadores internos son de 1 px en `junta`, punteados en las listas de usuarios.

La geometría madre es la baldosa de 40 unidades: cuatro cuartos de círculo en las esquinas, un rombo central y un nodo ocre, con junta perimetral. Se usa en tres niveles: nivel 1 solo trazo sobre cal, nivel 2 pétalos llenos de pigmento, nivel 3 fondo de pigmento hondo con rombo de cal y nodo ocre. Las viñetas son rombos de 7–8 px (cuadrados girados 45°) en pigmento. Los íconos son trazos lineales de 24 px forzados a terminación cuadrada e inglete.

## Components

### Buttons
Rectos, firmes y sin adorno; el ícono de flecha avanza 3 px al pasar el cursor.
- **Shape:** canto apenas pulido (2 px), trazo de 1,5 px.
- **Pigmento (principal):** fondo `pigmento`, texto `cal`, 700, 48 px de alto, 12 × 22 px. Hover a `pigmento-hondo`.
- **Tinta:** fondo `tinta`; acción de los planes no destacados. Hover a `pigmento-hondo`.
- **Trazo (secundario):** transparente con borde `tinta`; hover rellena de tinta.
- **Cal:** sobre superficies de pigmento (resultado del elegidor); hover a tinta.
- **Tamaños:** grande 56 px (héroe y cierre), normal 48 px, compacto 44 px (encabezado y barra fija). Al presionar baja 1 px. Transiciones de 0,2 s con `--salida`.

### Chips
- **Insignia «Recomendado»:** rectángulo de pigmento con texto cal, 0.8rem 800.
- **Ahorro «meses gratis»:** velo de ocre con ocre hondo; al activar «Anual» pasa a ocre lleno con tinta.

### Cards / Containers
- **Placa:** cemento claro con borde de junta de 1 px, sobre el piso trazado; aloja titulares y cabeceras de sección.
- **Módulo:** cal con trazo de 1,5 px en tinta y una banda de baldosa (40–62 px) como cabecera. Los planes son módulos contiguos.
- **Corner Style:** recto.
- **Internal Padding:** 22–26 px; placa `clamp(28px, 3.4vw, 48px)`.

### Inputs / Fields
- **Contador:** grupo con borde de tinta de 1 px: botón −, valor en Martian Mono (52 px), botón +; cada botón de 44 × 44 px. Hover rellena de tinta; deshabilitado en color junta.
- **Selector de periodo:** dos opciones contiguas de 48 px separadas por trazo; la activa en tinta con texto cal. Foco con contorno de pigmento hacia dentro.
- **Foco general:** contorno de 2 px en tinta con 3 px de separación.

### Navigation
Encabezado fijo de 72 px (64 px en celular) sobre cemento con junta inferior. Enlaces en tinta 600; al pasar el cursor una línea de pigmento de 1,5 px crece de izquierda a derecha. «Ver planes» (botón pigmento compacto) siempre visible. En celular se oculta la navegación y aparece la barra fija inferior al salir del héroe.

### Piezas (signature)
Cuadrados de 14 px (10 px dentro de cada plan) separados 3 px: vacía en cal con junta, llena en pigmento (incluida en el plan), extra en ocre (usuario por encima del plan). Se llenan en cascada de 20 ms por pieza al cambiar un contador. Son decorativas (`aria-hidden`); la cifra y el texto llevan la información.

### Banda de baldosa (signature)
SVG en línea con patrón de 40 unidades, en tres niveles de pigmento, que corona cada módulo y forma el piso del cierre. El nivel sube con el plan: Esencial 1, Profesional 2, Premium 3.

### Elegidor «Arme su equipo» (signature)
Módulo de cal en el héroe con banda de nivel 2, tres contadores con sus piezas y un bloque de resultado en pigmento con plan, precio en Martian Mono, detalle con IVA y botón cal. El resultado se anuncia con `aria-live` y se asienta con un desplazamiento de 6 px en 0,45 s.

## Do's and Don'ts

### Do:
- **Do** construir cada superficie nueva como placa (cemento claro) o módulo (cal con trazo de 1,5 px en tinta) sobre el piso de cemento.
- **Do** escribir toda cifra comparable en Martian Mono tabular y mostrar USD e IVA junto al precio.
- **Do** usar las piezas (pigmento = incluido, ocre = extra) cuando se cuente personal por rol.
- **Do** coronar módulos importantes con la banda de baldosa, subiendo de nivel con la jerarquía.
- **Do** mantener objetivos táctiles de 44 px como mínimo y el foco de 2 px en tinta.
- **Do** usar la curva `--salida` (`cubic-bezier(.16, 1, .3, 1)`) para transiciones y respetar `prefers-reduced-motion`.

### Don't:
- **Don't** usar vidrio, manchas difusas, brillos ni degradados de fondo; el degradado de marca vive solo en el logotipo.
- **Don't** armar filas de tarjetas iguales con un ícono encima de cada título.
- **Don't** redondear esquinas de placas, módulos o piezas; solo los botones llevan 2 px.
- **Don't** usar ocre para acciones, titulares o el plan recomendado.
- **Don't** reutilizar tokens ni fuentes del panel interno (`public/css/sistema/*`) en la página comercial, ni viceversa.
