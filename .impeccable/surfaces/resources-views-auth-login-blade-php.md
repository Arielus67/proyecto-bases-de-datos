---
version: 1
slug: "resources-views-auth-login-blade-php"
primary_target: "resources/views/auth/login.blade.php"
related_targets: ["resources/views/auth/plantilla.blade.php"]
---

Scope: login del personal (y pantallas de acceso que comparten auth/plantilla). Mode: operate.
Audience: meseros (celular), cajeros (computadora), cocina y administradores al empezar el turno. Job: entrar rápido con correo y contraseña; recuperar la contraseña; instalar la app.

## Direction contract
THESIS: El acceso es la comanda que imprime el restaurante: un tiquete angosto sale de la ranura de la impresora sobre el verde de la casa. Rechaza el login partido en formulario + foto de comida.
OWN-WORLD: Campo verde de la casa (#234C3B) a toda la pantalla; ranura de impresora oscura arriba; tiquete de papel térmico casi blanco frío (#FBFBF8), tinta verde-negra, separadores punteados, borde inferior troquelado en zigzag. Martian Mono para el mobiliario del tiquete (encabezado, fecha, rótulos, botón); Schibsted Grotesk para lo que se lee y escribe. Controles rectos (radio 4px), borde de tinta 1.5px; botón lleno en verde tinta.
STORY: El empleado reconoce su restaurante en el encabezado del tiquete, ve la fecha y hora del turno, escribe correo y contraseña y entra; si olvidó la clave, el enlace está al pie del tiquete.
FIRST VIEWPORT: Tiquete centrado de 400px (100% - 24px en celular) colgando de la ranura en el tercio superior; encabezado con logo y nombre en mayúsculas, línea de fecha·hora, formulario y botón ENTRAR dentro del primer viewport en 360×740; legal y firma bajo el troquel, sobre el verde.
FORM: Comanda (2 de 7 en mi lista); seed:7678b667b4d2f5ad — signature: el tiquete «se imprime» una vez al cargar (sale de la ranura, ease-out exponencial; nada con movimiento reducido).
FINISH: unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance
