# Licencias de recursos de terceros

Todos los recursos de terceros se sirven desde el propio servidor (`public/vendor`), sin CDN. Cada carpeta incluye el texto de su licencia.

| Recurso | Ubicación | Licencia | Uso comercial | Obligación | Estado |
|---|---|---|---|---|---|
| Tabler Icons 2.44.0 (webfont) | `public/vendor/tabler-icons/` | MIT | Sí | Conservar `LICENSE.txt` junto a los archivos | Aprobado |
| Preline UI (`preline.js`) | `public/vendor/preline/` | MIT + Preline UI Fair Use License | Sí | Conservar los avisos; no usarlo para crear un producto que compita con Preline | Aprobado |
| Chart.js 4 | `public/vendor/chartjs/` | MIT | Sí | Conservar `LICENSE.md` | Aprobado |
| Tailwind CSS (compilado en `public/src/assets/css/theme.css`) | — | MIT | Sí | El aviso está en la cabecera del CSS | Aprobado |
| Plantilla TailwindAdmin (Codescandy) | `public/src/assets/` (solo `theme.css`, `theme.js` y `theme/app.*.js`) | MIT | Sí | Conservar el aviso: copia en `docs/licencias/TailwindAdmin-LICENSE.txt` | Aprobado. El resto de la plantilla (HTML de demostración, imágenes, zip) se eliminó de `public/` |
| DM Sans, JetBrains Mono, Cormorant Garamond | `public/vendor/fuentes/` | SIL Open Font License 1.1 | Sí | No se pueden vender las fuentes por separado | Aprobado |
| Schibsted Grotesk y Martian Mono (página comercial) | `public/vendor/fuentes/` | SIL Open Font License 1.1 | Sí | No se pueden vender las fuentes por separado | Aprobado |
| Plus Jakarta Sans (en desuso, se conserva registrada) | `public/vendor/fuentes/` | SIL Open Font License 1.1 | Sí | No se pueden vender las fuentes por separado | Aprobado |
| Trazos de íconos Lucide (página comercial) | `resources/views/inicio/icono.blade.php` | ISC | Sí | Conservar el aviso de licencia | Aprobado |
| Marca, emblema, logo y favicon (`public/img/marca/`) | — | Propios del proyecto | Sí | — | Aprobado |
| Ilustraciones de platos (`public/img/productos/predeterminadas/*.svg`) y `producto-sin-imagen.svg` | — | Propias del proyecto | Sí | — | Aprobado |
| Foto de la pantalla de acceso (`public/img/acceso/platillo.jpg`) | — | **Desconocida** | **Sin verificar** | — | **Revisar**: confirme su origen o reemplácela por una foto propia o con licencia antes de vender el sistema |
| Fotos de productos subidas desde el panel (`public/img/productos/*.jpg`, `*.webp`) | — | **Desconocida** | **Sin verificar** | — | **Revisar**: las cargaron usuarios. Cada restaurante debe usar fotos propias. No incluya estas fotos en una instalación para otro cliente |
| Logo de la empresa subido en **Control → Empresa** (`public/img/empresa/`) | — | Del cliente | — | El cliente declara tener derecho a usarlo | — |

## Verificación en dos pasos

| Paquete | Licencia |
|---|---|
| `pragmarx/google2fa` | MIT |
| `paragonie/constant_time_encoding` | MIT |
| `bacon/bacon-qr-code` y `dasprid/enum` | BSD-2-Clause (uso comercial permitido; conservar el aviso de copyright) |

## Datos de ubicaciones (`resources/data/ubicaciones`)

| Archivo | Origen | Licencia |
|---|---|---|
| `paises.json` | [umpirsky/country-list](https://github.com/umpirsky/country-list), nombres en español | MIT (Copyright © Saša Stamenković) |
| `CR.json` | División territorial administrativa de Costa Rica (datos públicos), obtenida de ubicaciones.paginasweb.cr y corregida a mano | Datos oficiales de uso público |

## Dependencias de PHP

Las dependencias de Composer (Laravel y sus paquetes) son MIT o compatibles. Para revisarlas:

```bash
composer licenses
```

## Notas

- La licencia MIT de la plantilla y de las librerías permite el uso comercial y la redistribución siempre que se conserven los avisos de copyright.
- Este inventario es técnico y no sustituye una revisión legal.
