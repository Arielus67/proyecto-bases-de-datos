---
version: 1
slug: "resources-views-inicio-pagina-blade-php"
primary_target: "resources/views/inicio/pagina.blade.php"
related_targets: ["public/css/paginas/inicio.css","public/js/paginas/inicio.js"]
---

# Página comercial de planes («/»)

Modo: Persuade. Público: dueños de sodas y restaurantes en Costa Rica, sobre todo en celular. Acción: elegir plan (correo o WhatsApp). Prueba: capturas reales del sistema (datos de demostración) y cuentas del personal por rol. Restricciones: no tocar lógica de negocio (config/planes.php), CSP sin estilos ni scripts en línea, WCAG 2.2 AA.

## Direction contract

THESIS: La página es un piso de baldosa hidráulica trazado a compás y regla; cada plan es un módulo y su personal llena las piezas. Rechaza el héroe SaaS con vidrio, manchas y filas de tarjetas iguales con íconos.

OWN-WORLD: Fondo cemento claro con juntas finas, pigmento verde azulado profundo que cubre bandas y módulos enteros, ocre solo en el nodo, tinta verde oscura del logo. Esquinas rectas, trazo monolineal de 1,5 px, baldosa de cuatro cuartos de círculo con nodo central. Schibsted Grotesk pesada para titulares, Martian Mono para cifras.

STORY: El visitante entiende que salón, cocina y caja quedan conectados; arma su equipo por rol y ve qué plan le alcanza, en USD y con IVA; elige por correo o WhatsApp sin sorpresas.

FIRST VIEWPORT: Piso de baldosas trazadas de borde a borde. Titular grande a la izquierda sobre una placa de cemento; a la derecha, un módulo cuadrado «Arme su equipo» con contadores de meseros, cajeros y cocina cuyas piezas se llenan, y el resultado: plan, precio, total con IVA y botón «Ver este plan». «Ver planes» siempre visible en el encabezado.

FORM: baldosa hidráulica dibujada como plano; posición 5 de la lista ordenada; seed:c85a8c5eb5eba590. Interacción firma: las piezas se llenan al sumar personal, en el elegidor y en cada plan.

FINISH: unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance
