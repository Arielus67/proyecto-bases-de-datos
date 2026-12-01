# Auditoría general de preparación comercial — La Cuchara de Luisón

**Fecha:** 30/11/2026 · **Rama auditada:** `migracion-mysql` (incluye la mejora visual del 30/11, aún sin confirmar en git) · **Modo:** solo lectura. No se modificó código durante la auditoría; solo se crearon estos informes.

## 1. Veredicto

**El sistema NO está listo para venderse.**

Funcionalmente es sólido para operar un restaurante: pedidos por rondas, cocina, caja con pagos mixtos, inventario con recetas, permisos y respaldos. Además, la integridad transaccional está demostrada con pruebas de concurrencia reales.

Sin embargo, tiene:
- **2 hallazgos críticos de seguridad**: la APP_KEY está publicada en un repositorio público y hay archivos internos descargables desde `public/`;
- **no tiene una forma de instalarse ni de actualizarse** en un cliente sin intervención del desarrollador;
- **emite «facturas» sin validez fiscal** en un país donde la facturación electrónica es obligatoria;
- **carece de documentos y mecanismos de protección de datos** (Ley 8968).

**Preparación comercial estimada: 57 %** (cálculo en §4). Es apto para una **demostración controlada** después de la Fase 0 del plan, y para un **piloto con un solo restaurante** después de la Fase 1. Las ventas abiertas requieren la Fase 2.

## 2. Hallazgos por severidad

| Nivel | Cant. | Principales |
|---|---:|---|
| CRÍTICO | 2 | S-01 APP_KEY filtrada (repositorio público, misma clave en uso) · S-02 `public/theme/bk/RestauranteDB.sql` y la plantilla `.zip` descargables (HTTP 200) |
| ALTO | 13 | S-03 `APP_DEBUG=true` · S-04 sin HTTPS ni cookie `Secure` · S-05 la app opera como `rol_administrador` · S-06 contraseña fija de `restaurante_app` en el script · S-07 MySQL en `*` sin TLS · A-01/D-01 sin versionado del esquema · A-02 single-tenant sin configuración de la empresa · D-02 respaldos solo manuales · D-03 no se pueden anonimizar clientes · U-01 contenido simulado en el login · U-02 sin recuperación de contraseña · sin facturación electrónica (riesgo comercial) · sin documentos legales |
| MEDIO | ~25 | Cabeceras de seguridad, bitácora editable, política de contraseñas, restaurar sin mantenimiento, tasas fijas duplicadas en SQL y JS, código muerto, layouts duplicados, CDN, reporte sin paginar, pruebas sobre SQLite, sin CI, 2 pruebas en rojo, licencias de imágenes sin verificar… |
| BAJO | ~10 | `X-Powered-By`, dependencias desactualizadas, dompdf sin uso, SRI, convenciones de nombres… |

Detalle en: [SEGURIDAD](SEGURIDAD.md) · [ARQUITECTURA](ARQUITECTURA.md) · [BASE_DATOS](BASE_DATOS.md) · [UI_UX](UI_UX.md) · [QA_TESTING](QA_TESTING.md) · [INFRAESTRUCTURA](INFRAESTRUCTURA.md) · [LEGAL_COMERCIAL](LEGAL_COMERCIAL.md) · [PLAN_DE_CORRECCION](PLAN_DE_CORRECCION.md).

## 3. Revisión funcional (Fase 4)

| Módulo | Estado | Evidencia |
|---|---|---|
| Inicio y cierre de sesión, sesión única, expiración | CUMPLIDO | Recorrido HTTP real; `SesionUnicaTest` (11) |
| Recuperación de contraseña | **NO EXISTE** | `login.js:51` solo muestra un aviso |
| Roles y permisos configurables | CUMPLIDO | 105 rutas con `can:`; `PermisosTest`, `SeguridadRolesTest` |
| Empleados, clientes, mesas, categorías, productos (con foto), insumos, recetas, métodos de pago | CUMPLIDO (CRUD) | `PanelAdminTest`; pantallas capturadas |
| Salón: pedidos por mesa, rondas, idempotencia | CUMPLIDO | Kit MySQL (concurrencia e idempotencia); recorrido real |
| Cocina: cola por rondas, estados, tiempos | CUMPLIDO | `CocinaTest`; recorrido real. Sin aviso sonoro |
| Caja: turnos, cobro mixto, vuelto, ticket, anulación | CUMPLIDO funcionalmente | `ModulosOperativosTest`; kit (5 cobros simultáneos → 1 factura). Los montos de IVA y servicio no se verifican contra valores esperados |
| Inventario: descuento por receta, alertas, stock nunca negativo | CUMPLIDO | Kit (12 pedidos con stock para 5 → 5) |
| Dashboard y reporte de ventas | CUMPLIDO con observaciones | Reporte sin paginar (416 KB con 362 ventas) |
| Exportación (CSV, Excel, PDF) | **NO EXISTE** | dompdf instalado y sin usar |
| Búsqueda | PARCIAL | Solo en el dashboard |
| Auditoría y bitácora | CUMPLIDO (bitácora alterable) | `AUDITORIA_PEDIDO` solo inserción; `BITACORA_EVENTO` editable |
| Respaldo, verificación y restauración | CUMPLIDO manual | Kit «respaldos» 6/6. No automático |
| Facturación electrónica de Hacienda | **NO EXISTE** (NO APLICA a la versión actual) | — |
| Configuración de la empresa e impuestos | **NO EXISTE** | Tasas fijas en SQL y JS |
| Términos, privacidad, consentimiento | **NO EXISTE** | Mencionados en el login sin enlace |
| Ayuda o manual de usuario dentro del sistema | **NO EXISTE** | Solo el README técnico |

## 4. Puntuación ponderada

**Método:** cada área recibió una nota de 0 a 100 según los hallazgos verificados. Cada CRÍTICO limita la nota del área a 50 como máximo; un ALTO resta entre 5 y 10 puntos; lo que es NO VERIFICADO no suma. La nota final es Σ(nota × peso).

| Área | Peso | Nota | Aporte | Justificación |
|---|---:|---:|---:|---|
| Seguridad | 20 % | 45 | 9,0 | Buen control de acceso, CSRF, sin SQLi ni XSS, cédula cifrada; pero 2 críticos y 5 altos |
| Funcionalidad | 15 % | 70 | 10,5 | El núcleo operativo es completo y probado; faltan recuperación, exportación, configuración de la empresa y facturación electrónica |
| Base de datos | 10 % | 70 | 7,0 | Integridad y concurrencia ejemplares; sin versionado, respaldos manuales, sin anonimización |
| Arquitectura | 10 % | 60 | 6,0 | MVC respetado y reglas centralizadas; single-tenant, sin ruta de actualización, código muerto, duplicación |
| UI/UX | 10 % | 72 | 7,2 | Coherente, responsive en móvil, accesible en lo básico; contenido simulado, sin exportar, tablet no verificada |
| QA | 10 % | 55 | 5,5 | 191 pruebas y kit MySQL 23/23; pero sin CI, pruebas sobre SQLite, 2 en rojo, cobertura no medible |
| Rendimiento | 10 % | 75 | 7,5 | Sin N+1, 26–169 ms; volumen de un año y producción no verificados |
| Infraestructura | 5 % | 20 | 1,0 | Solo entorno de desarrollo; sin despliegue, HTTPS, monitoreo ni respaldos automáticos |
| Documentación | 5 % | 55 | 2,75 | README técnico extenso; sin guía de despliegue, manual de usuario ni CHANGELOG |
| Legal/comercial | 5 % | 15 | 0,75 | Sin documentos legales, sin facturación electrónica, licencias por confirmar |
| **Total** | **100 %** | | **57,2 %** | |

**Limitaciones del cálculo:** las notas son juicio experto sobre evidencia, no una métrica automática. No hubo entorno de producción, análisis dinámico (ZAP), cobertura de código, prueba de volumen ni revisión legal profesional. Esos puntos están marcados NO VERIFICADO y no suman.

## 5. Preparación para un cliente real (Fase 12)

| Pregunta | Respuesta |
|---|---|
| ¿Lo puede instalar alguien que no sea el desarrollador? | No: requiere ejecutar 3 scripts SQL, editar `.env` a mano y cambiar contraseñas por consola |
| ¿Se puede actualizar sin perder datos? | No: los scripts son de instalación limpia |
| ¿Se recupera ante la pérdida del equipo? | Solo si alguien respaldó a mano la base **y** la llave de cifrado fuera del equipo |
| ¿Se adapta a otro restaurante? | No sin tocar código (nombre, tasas, datos del ticket) |
| ¿Cumple las obligaciones fiscales del restaurante? | No: no emite comprobantes electrónicos |
| ¿Tiene soporte, licencia o contrato? | No |

## 6. Estado del repositorio al cerrar la auditoría

- La mejora visual del 30/11 (19 archivos) está **sin confirmar** en `migracion-mysql`. Causa 1 de las 2 pruebas en rojo (QA §3).
- `docs/ICONOS_Y_LICENCIAS.md` está borrado en la copia de trabajo (existe en HEAD).
- El servidor de desarrollo sigue ejecutándose en `127.0.0.1:8000`.

---

> **Actualización 2026-11-30:** las correcciones se aplicaron. El estado de cada punto está en `PLAN_DE_CORRECCION.md` → «Estado de las correcciones».
