# Interfaz y experiencia de usuario — La Cuchara de Luisón

**Método:** capturas reales con Microsoft Edge sin interfaz (puppeteer-core), en escritorio (1440×900) y móvil (390×844, escala 2), con los 4 roles y datos de `RestauranteDB_Pruebas`. Se consultó el skill `ui-ux-pro-max` para las reglas de accesibilidad, navegación y tablas.

**Nota:** el 30/11/2026 se hizo una mejora visual que todavía no está confirmada en git:
- se eliminó el fondo fotográfico;
- se unificó el formato de moneda;
- se agregó el menú tipo cajón en móvil;
- se corrigió el desborde horizontal del formulario de producto.

Esta evaluación es sobre el estado **posterior** a esa mejora.

## 1. Evaluación visual

| Aspecto | Estado | Observación |
|---|---|---|
| Colores | CUMPLIDO | Paleta de marca en `public/css/sistema/tokens.css` (verde bosque, dorado, crema) usada en todos los módulos |
| Tipografía | CUMPLIDO | DM Sans en todo el sistema; cifras tabulares. El login usa Cormorant Garamond en los títulos, a propósito |
| Jerarquía y espaciado | CUMPLIDO | Títulos de página, tarjetas y tablas con espaciado de tokens |
| Botones y formularios | CUMPLIDO con observaciones | Estilos coherentes. Las confirmaciones destructivas usan `confirm()` nativo (`layouts/js.blade.php:15-16`), no un diálogo propio |
| Tablas | MEDIO | Bien en escritorio. En móvil se desplazan horizontalmente dentro de la tarjeta (aceptable), pero el nombre del producto ocupa 5 o 6 líneas |
| Dashboard | CUMPLIDO | KPIs, gráfica, plano del salón con desplazamiento propio, últimos pedidos y ranking |
| Estados vacíos | CUMPLIDO | «Selecciona una mesa…», «Todo el inventario está sobre el mínimo», «No hay ventas cobradas…» |
| Estados de carga | PARCIAL | El sondeo de cocina y salón muestra la hora de la última actualización; los formularios no deshabilitan el botón al enviar (NO VERIFICADO en todos) |
| Mensajes de error | CUMPLIDO | Los errores 50xxx de MySQL llegan en español al usuario (`Controller::mensajeSql`) |

## 2. Problemas de usabilidad

| ID | Nivel | Pantalla | Problema | Recomendación |
|---|---|---|---|---|
| U-01 | ALTO | Login | **Contenido simulado:** la insignia «Abierto · Cenas» se calcula solo con la hora (`login.blade.php:3,94`), no con el estado real del local. «Términos de uso» y «Política de privacidad» se mencionan (`:87`) pero no existen ni enlazan a nada | Quitar la insignia o conectarla a un horario real. Crear y enlazar los documentos legales |
| U-02 | ALTO | Login | «¿Olvidaste tu contraseña?» solo muestra un aviso (`login.js:51`) | Flujo real de recuperación (ver SEGURIDAD S-11) |
| U-03 | MEDIO | Reporte de ventas | Lista todas las ventas en una sola página (362 filas, 416 KB); sin exportación | Paginación, totales arriba, exportar a CSV o Excel |
| U-04 | MEDIO | Login | La marca «Luisón» está escrita a mano (`login.blade.php:23`): otro restaurante vería otro nombre | Sacarla de la configuración de la empresa |
| U-05 | MEDIO | Todas | Eliminar usa `confirm()` del navegador: no dice qué se va a eliminar ni sus consecuencias | Diálogo propio con el nombre del registro |
| U-06 | MEDIO | Caja / salón | La caja muestra «IVA (13%)» y «Servicio (10%)» fijos; el mesero ve «Impuestos» sin desglose | Etiquetas desde la configuración |
| U-07 | BAJO | Panel | El grupo «Ventas» del menú queda al final y hay que desplazarse para verlo en pantallas de 900 px de alto | Contraer grupos o mover «Ventas» más arriba |
| U-08 | BAJO | Panel en móvil | Las tablas anchas obligan a desplazarse horizontalmente | Vista de tarjetas por fila debajo de 640 px |

## 3. Responsive

| Dispositivo | Estado | Evidencia |
|---|---|---|
| Escritorio 1440 px | CUMPLIDO | Capturas de las 4 áreas |
| Móvil 390 px | CUMPLIDO con observaciones | Menú tipo cajón (botón ☰, Escape y velo verificados), cabecera compacta, sin desborde de página (`scrollWidth = 1440` en todas las pantallas medidas). Tablas con desplazamiento interno |
| Tablet 768–1023 px | NO VERIFICADO | El menú pasa a riel de iconos (CSS en `menu-lateral.css:336`), pero no se capturó |
| Modales | NO VERIFICADO | Los paneles de cobro y turno no se probaron en móvil |

## 4. Accesibilidad

| Control | Estado | Evidencia |
|---|---|---|
| Idioma del documento | CUMPLIDO | `<html lang="es">` en todos los layouts |
| Imágenes con `alt` | CUMPLIDO | `grep "<img"` sin `alt`: 0 |
| Foco visible con teclado | CUMPLIDO | `superficies.css` (contorno de 2 px en enlaces y botones) |
| Áreas táctiles de al menos 44 px | CUMPLIDO en la barra superior | Botón de menú y «Salir» en móvil |
| Movimiento reducido | CUMPLIDO | `prefers-reduced-motion` en `animaciones.css`, `superficies.css` y otros |
| Contraste | CUMPLIDO en lo revisado | Al eliminar el fondo fotográfico, el texto gris queda sobre blanco o crema. No se midió con una herramienta automática en todas las pantallas → parcialmente NO VERIFICADO |
| Etiquetas de formulario | MEDIO | Los componentes `x-admin.input/select` llevan etiqueta. Las cantidades de la receta (`admin/recetas/form.blade.php:45`) no tienen etiqueta asociada |
| Lectores de pantalla | NO VERIFICADO | No se probó con NVDA ni Narrador. Hay `aria-live` en las notificaciones y `aria-label` en los botones de icono |
| Estados solo por color | MEDIO | Las mesas del dashboard distinguen ocupada y libre por color e icono, pero no por texto visible |

## 5. Recomendaciones por pantalla

- **Login:** quitar el estado simulado; enlazar los documentos legales; agregar recuperación de contraseña; tomar la marca de la configuración.
- **Dashboard:** etiqueta textual en el plano de mesas; rango de fechas seleccionable en la gráfica.
- **Productos, insumos y pedidos:** vista de tarjetas en móvil; búsqueda por texto (hoy solo hay filtros por estado y fecha en pedidos).
- **Reporte de ventas:** paginación y exportación.
- **Caja:** tasas desde la configuración; aviso visible de que el ticket **no es un comprobante electrónico** mientras no exista esa integración (ver LEGAL_COMERCIAL).
- **Cocina:** sonido o aviso para comandas nuevas (hoy depende de mirar la pantalla).
