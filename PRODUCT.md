# Product

Arqenta System: software para restaurantes (punto de venta y gestión) que conecta salón, cocina y caja. Este repositorio es a la vez la instalación de un restaurante (panel interno) y la página comercial pública de Arqenta System en «/».

## Platform

web

## Stack

Laravel 13 (PHP 8.6) con vistas Blade, CSS y JavaScript sin compilación (archivos en `public/css` y `public/js`), MySQL 8.4. Política de seguridad estricta (CSP `script-src 'self'; style-src 'self'`): nada de código ni estilos en línea; fuentes servidas localmente.

## Users

- **Comprador (página comercial):** dueño o administrador de una soda, cafetería o restaurante pequeño o mediano en Costa Rica y Centroamérica. Decide solo o con su socio, compara precios en el celular entre servicios, piensa en colones y se comunica por WhatsApp. Necesita saber cuánto le sale al mes con todo y si alcanza para su personal.
- **Personal (sistema):** administradores, meseros (celular o tablet en el salón), cocina (pantalla por estación) y cajeros (computadora en la caja), con permisos por rol.

## Product Purpose

Que el restaurante deje la libreta: el mesero toma el pedido en la mesa, la cocina lo ve al instante, la caja cobra con IVA (13 %) y servicio (10 %) calculados, y el dueño ve ventas e inventario en tiempo real.

## Positioning

Tres planes (Esencial, Profesional, Premium) con pago mensual o anual (equivale a 2 meses gratis). Lo distintivo: cada plan incluye **cuentas del personal por rol** (administrador, mesero, cajero, cocina) y se agregan usuarios extra de cualquier rol. Precios en colones (CRC) más IVA, definidos en `config/planes.php` (fuente de verdad; no se cambian desde el diseño).

## Operating Context

Restaurantes con ritmo de servicio intenso; conectividad variable; personal con distinta familiaridad digital. La página comercial se ve sobre todo en celular.

## Capabilities and Constraints

Capacidades reales: pedidos por mesa, pantalla de cocina con todas las comandas (todavía no separa por estación), comandera impresa por estación para cocinas sin pantalla, venta rápida de mostrador para sodas y cafeterías sin mesero (cobro inmediato, número de orden, sin 10 % de servicio), modalidad de servicio configurable por el administrador, caja (efectivo, tarjeta y SINPE Móvil combinables en un cobro, tiquetes), menú con categorías y fotos, inventario con recetas que descuentan insumos, alertas de existencias, turnos de caja, clientes, reportes, roles y permisos, verificación en dos pasos, bitácora de auditoría, respaldos cifrados. No hay prueba gratuita automatizada. La contratación se paga con tarjeta en la ventana de pago de la página comercial, a través del formulario seguro de ONVO Pay (el número de tarjeta nunca toca este servidor; el resultado se confirma consultando a ONVO); el plan mensual cobra el primer mes y el anual los 12 meses. El correo arqentasystem@gmail.com y el WhatsApp de ventas siguen como alternativa.

## Brand Commitments

- Marca «Arqenta System»: logotipo monolineal geométrico (trazos de grosor único, terminaciones cuadradas, regla de base, nodo en la Q), degradado #0E9F6E → #14B8A6, texto oscuro #0F3B3A. Es la firma del software, distinta de la marca de cada restaurante.
- Tono de la página comercial elegido por el usuario: **técnico y preciso**.
- Estilo visual de la página comercial elegido por el usuario (2026-12-01): **el estándar de la categoría** (página de precios SaaS limpia), con la vara de acabado de Toast / Square for Restaurants y Linear / Stripe. Se descartó el mundo «baldosa hidráulica» por recargado.
- Idioma: español de Costa Rica, trato de «usted» en la página comercial.

## Evidence on Hand

Sin testimonios, clientes ni cifras de uso reales todavía: no se inventan. Hay capturas reales posibles del sistema (meseros, cocina, caja) con datos de prueba.

## Product Principles

- Probar con el producto real, no con promesas.
- Precio claro: moneda, IVA y total visibles al decidir.
- Nada de lógica de negocio en el diseño: planes y precios vienen de configuración.

## Accessibility & Inclusion

WCAG 2.2 AA: contraste 4.5:1, objetivos táctiles de 44 px, foco visible, navegación por teclado, lectores de pantalla y movimiento reducido. Sin diálogos nativos del navegador.
