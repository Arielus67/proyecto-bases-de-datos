# Requisitos legales y comerciales — evaluación preliminar (Costa Rica)

> **Advertencia:** esta es una evaluación técnica preliminar hecha a partir del código. **No es asesoría legal ni una certificación de cumplimiento.** Todo lo marcado «requiere validación profesional» debe revisarlo un abogado especialista en protección de datos o un contador o asesor tributario. Las referencias normativas deben confirmarse en su versión vigente.

## 1. Datos personales que trata el sistema (verificado en el esquema)

| Titular | Datos | Dónde | Protección | Quién accede |
|---|---|---|---|---|
| Clientes | nombre, apellido, **cédula** (cifrada AES-256 y con huella aparte), teléfono, correo | `CLIENTE` | Solo la cédula está cifrada; teléfono y correo van en claro | Roles con `clientes.ver` (por defecto, Administrador) y la vista `vw_cliente`, que descifra |
| Clientes | historial de consumo vinculado a facturas | `FACTURA.id_cliente` | — | Roles con `facturas.ver` |
| Empleados | nombre, apellido, correo, hash de contraseña, rol, fecha de ingreso | `EMPLEADO` | Contraseña con bcrypt | Administrador |
| Empleados | **dirección IP y navegador** de cada sesión | `SESION_ACTIVA` | — | Administrador (pantalla de empleados) |
| Empleados | acciones con usuario y hora | `AUDITORIA_PEDIDO`, `BITACORA_EVENTO`, `TIEMPO_COCINA` | Auditoría de solo inserción; la bitácora se puede editar (SEGURIDAD S-09) | Administrador |
| Ambos | copias completas en los respaldos `.sql` | `C:\RespaldosRestaurante\` | Sin cifrado del archivo. La cédula viaja cifrada y la llave no va en el respaldo | Quien tenga acceso al disco |

## 2. Ley 8968 y su reglamento — puntos a revisar

| Punto | Estado en el software | Observación |
|---|---|---|
| Consentimiento informado al recolectar datos del cliente | **No existe** | El formulario de clientes no informa la finalidad ni registra el consentimiento |
| Política de privacidad | **No existe** | El login la menciona (`login.blade.php:87`), pero no hay documento ni enlace |
| Derecho de acceso | Parcial | El administrador puede ver la ficha; no hay exportación para entregar al titular |
| Rectificación | CUMPLIDO técnicamente | El cliente se puede editar |
| Supresión | **No se puede** si el cliente tiene facturas (`sp_cliente_eliminar` → 50102) | Hace falta anonimizar y conservar la factura por obligación tributaria (BASE_DATOS D-03) |
| Conservación y plazos | **No definidos** | No hay política de retención (BASE_DATOS D-04) |
| Seguridad de los datos | Parcial | Hay cédula cifrada y control de acceso. Faltan HTTPS, respaldos cifrados y las demás correcciones de SEGURIDAD.md |
| Transferencias a terceros | A revisar | El navegador del usuario contacta Google Fonts y jsDelivr (envía su IP). No se envían datos de clientes a terceros (NO VERIFICADO para servicios futuros) |
| Inscripción ante PRODHAB | **Requiere validación profesional** | El registro obligatorio se orienta a bases de datos con fines de distribución, difusión o comercialización. Una base interna de clientes de un restaurante podría estar exceptuada, pero depende del uso real (p. ej. mercadeo) y de cómo se interprete en el momento |
| Rol del proveedor del software | Requiere validación | Si se vende como servicio alojado (SaaS), el proveedor sería encargado del tratamiento: hace falta un contrato de encargo con cada restaurante |

## 3. Facturación electrónica

- **El sistema NO genera comprobantes electrónicos.** Emite registros internos llamados «Factura» (`FACTURA`, numeración `FAC-00000001`, `ticket.blade.php:41` muestra «Factura FAC-…»). No hay:
  - clave numérica;
  - consecutivo de Hacienda;
  - XML;
  - firma digital;
  - envío ni respuesta de aceptación o rechazo;
  - notas de crédito o débito electrónicas.
- Por lo tanto, la verificación de esquemas XML, firma, envío y contingencia es **NO APLICA** al software actual. Se clasifica como **requisito de integración futura**.
- **Riesgo comercial (ALTO):** en Costa Rica los contribuyentes deben emitir comprobantes electrónicos por sus ventas. Un restaurante que adopte el sistema debería seguir emitiéndolos con otra herramienta, o el sistema debería integrarse con Hacienda o con un proveedor autorizado. Llamar «Factura» a un documento sin validez fiscal puede confundir al cliente final. **Requiere validación profesional:** la versión vigente de los comprobantes (referencia a confirmar: versión 4.4, Resolución MH-DGT-RES-0027-2024), el tratamiento del 10 % de servicio y del IVA, y el régimen del restaurante.
- **Recomendación inmediata:** renombrar el documento a «Comprobante interno», «Pre-cuenta» o similar, con la leyenda «No es un comprobante electrónico», hasta que exista la integración.

## 4. Propiedad intelectual

| Recurso | Licencia | Uso comercial | Observación |
|---|---|---|---|
| Laravel y dependencias de Composer | MIT, en su mayoría | Sí | NO VERIFICADO paquete por paquete (`composer licenses` pendiente) |
| Tabler Icons, Chart.js, Tailwind, DM Sans, JetBrains Mono, Cormorant Garamond | MIT / OFL 1.1 | Sí | Según `docs/ICONOS_Y_LICENCIAS.md` (en HEAD; borrado en la copia de trabajo local) |
| Preline UI 3.0.1 | MIT + *Fair Use License* | Sí, con condiciones | Revisar que el producto no «compita» con Preline según su licencia |
| **Plantilla de administración** | **Inconsistente** | Requiere verificación | El README y el inventario dicen «MaterialM (WrapPixel)», pero `public/README.md` y `public/LICENSE` corresponden a **TailwindAdmin de Codescandy/ThemeWagon (MIT, 2023)**, y en `public/` hay un `tailwindadmin-v1.0.0.zip`. Hay que confirmar qué plantilla se usa y conservar su aviso de licencia |
| `public/img/acceso/platillo.jpg` (foto del login) | **Desconocida** | **Sin verificar** | No figura en el inventario de licencias |
| Fotos de productos subidas (`public/img/productos/*.jpg|webp`, 8 archivos) | **Desconocida** | **Sin verificar** | El propio inventario las marca «Revisar» |
| Ilustraciones de platos y marca | Propias | Sí | Según el inventario |
| Nombre y logo «La Cuchara de Luisón» | — | Requiere validación | Si se vende el software, el nombre del restaurante del proyecto no debería ser la marca del producto; considerar registrar una marca propia |
| Código propio | Sin licencia declarada | — | No hay `LICENSE` en la raíz ni contrato de licencia de uso (EULA) |

## 5. Comercialización — lo que existe y lo que falta

| Aspecto | Estado |
|---|---|
| Funciones vendibles | Pedidos por mesa con rondas, cocina en tiempo real, caja con pagos mixtos y turnos, inventario con recetas y alertas, roles y permisos configurables, auditoría, respaldos |
| Sistema de licencias o activación | No existe |
| Planes de suscripción, pagos, cancelación | No existen (NO APLICA si se vende por instalación) |
| Gestión de clientes del proveedor, soporte, canal de reporte de errores | No existen |
| Términos y condiciones, EULA, política de privacidad, SLA | No existen |
| Configuración por cliente (empresa, impuestos, marca) | No existe (ARQUITECTURA A-02) |
| Multi-restaurante | No (single-tenant) |

## 6. Obligaciones empresariales que requieren validación profesional

- Inscripción tributaria del vendedor del software y actividad económica correspondiente.
- Emisión de comprobantes electrónicos por las licencias o servicios vendidos.
- IVA aplicable a la venta de software o servicios digitales.
- Formalización de la actividad (persona física o jurídica).
- Contratos comerciales con cada restaurante: licencia, soporte, encargo del tratamiento de datos y limitación de responsabilidad.

No se afirma que el software cumpla ninguna de estas obligaciones.
