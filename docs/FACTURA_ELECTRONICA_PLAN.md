# Plan técnico — Factura electrónica de Hacienda (Costa Rica)

> Integración de comprobantes electrónicos v4.4 del Ministerio de Hacienda (ATV)
> en el sistema del restaurante. Es el faltante **bloqueante** para comercializar
> en Costa Rica: facturar electrónicamente es obligatorio por ley.

Estado al redactar (2026-12-01): el sistema tiene una `FACTURA` **interna** (ticket de
caja), sin ningún componente fiscal. Este plan describe qué construir para emitir
comprobantes legalmente válidos.

> **Estado de la implementación (2026-12-01): construido.** TE, FE y NC v4.4, firma
> XAdES-EPES en PHP, envío/consulta al API, reintentos (`fe:procesar`), panel de
> comprobantes, configuración, CABYS con buscador, correo al cliente y situación
> «sin internet». Actualización 006. Verificado con pruebas (XSD + firma) y sobre
> facturas reales con Hacienda simulada. Las pruebas validan contra dos juegos de XSD:
> `resources/xsd/v4.4` (revisión con los códigos agregados después) y
> `resources/xsd/v4.4-atv` (la publicada en el ATV, `docs/esquemas/2024/v4.4/`, más
> estricta en el teléfono, la clave y la cantidad de firmas). El XML cumple ambos.
>
> **Pendiente (requiere al restaurante o al proveedor):** credenciales del sandbox
> del ATV y llave .p12 para la prueba real; `FE_PROVEEDOR_SISTEMAS` (cédula de
> Arqenta); revisión de un contador de la leyenda y de los CABYS
> de cada menú. No se implementó la contingencia en papel (situación 2), que se
> usa solo cuando el emisor no puede generar comprobantes.

---

## 1. Alcance

Emitir, firmar y enviar a Hacienda los comprobantes que usa un restaurante:

| Documento | Código | Cuándo |
|---|---|---|
| **Tiquete Electrónico (TE)** | `04` | Venta normal en caja sin que el cliente pida factura |
| **Factura Electrónica (FE)** | `01` | El cliente da su identificación para respaldar gasto/crédito fiscal |
| **Nota de Crédito (NC)** | `03` | Anulación o devolución de una FE/TE ya aceptada |

Fuera de alcance por ahora: nota de débito, factura de compra, exportación, factura
de proveedor (compras). Se pueden añadir después con la misma infraestructura.

---

## 2. Marco técnico (resumen)

Cada comprobante sigue este ciclo contra la API del ATV:

1. **Construir XML v4.4** según el esquema oficial (FacturaElectronica / TiqueteElectronico / NotaCreditoElectronica).
2. **Firmar** el XML con **XAdES-EPES** usando la **llave criptográfica** (.p12) que
   Hacienda entrega al contribuyente (distinta de la firma digital personal).
3. **Autenticarse** en el IDP de Hacienda (OAuth2 *password grant*, Keycloak) para
   obtener un *access token*.
4. **Enviar** (`POST /recepcion`) el XML firmado + la clave de 50 dígitos.
5. **Consultar** (`GET /recepcion/{clave}`) hasta recibir `aceptado` o `rechazado` y
   guardar el **XML de respuesta (MensajeHacienda)**.
6. **Entregar** al receptor el XML + una representación PDF por correo.

Ambientes: **sandbox** (`api.comprobanteselectronicos.go.cr/recepcion-sandbox`) para
pruebas y **producción** (`…/recepcion`). Todo debe ser configurable.

> ⚠️ Las URLs, el esquema y los catálogos cambian con cada resolución de Hacienda.
> Verificar contra la documentación vigente del ATV antes de implementar; la versión
> objetivo es **4.4** (vigente desde sep-2025).

---

## 3. Prerrequisitos del cliente (por restaurante)

Sin esto, ningún restaurante puede emitir. Deben pedirse en el *onboarding*:

- [ ] Estar inscrito en el régimen tradicional y al día con Hacienda.
- [ ] **Llave criptográfica** (archivo `.p12`) + su **PIN**, descargada del ATV.
- [ ] **Usuario y contraseña del ATV** (para el token OAuth del API de recepción).
- [ ] **Código de actividad económica** (6 dígitos) — ya cabe en `EMPRESA.actividad_economica`.
- [ ] **Códigos de ubicación** numéricos (provincia, cantón, distrito) del emisor.
- [ ] **Código CABYS** por cada producto del menú (13 dígitos; define el bien/servicio
      y su tarifa de IVA). Para restaurantes suele ser IVA 13 %.

---

## 4. Cambios en la base de datos

Se hacen como una nueva actualización SQL idempotente en
`database/sql/actualizaciones/003_factura_electronica.sql`, aplicada con
`php artisan restaurante:actualizar` (mismo mecanismo que 001 y 002).

### 4.1 `EMPRESA` — datos del emisor que faltan
```sql
ALTER TABLE EMPRESA
  ADD provincia_cod   CHAR(1),        -- código Hacienda (1 dígito)
  ADD canton_cod      CHAR(2),
  ADD distrito_cod    CHAR(2),
  ADD barrio_cod      CHAR(2) NULL,
  ADD fe_ambiente     VARCHAR(10) NOT NULL DEFAULT 'sandbox', -- sandbox|produccion
  ADD fe_usuario_atv  VARCHAR(150) NULL,   -- credencial API recepción
  ADD fe_clave_atv    VARBINARY(512) NULL, -- cifrada (AES, como CLIENTE.cedula)
  ADD fe_p12          VARBINARY(8000) NULL,-- llave .p12 cifrada en la BD o ruta en disco
  ADD fe_p12_pin      VARBINARY(512) NULL, -- PIN cifrado
  ADD fe_activa       BIT NOT NULL DEFAULT 0; -- interruptor maestro de facturación electrónica
```

### 4.2 `PRODUCTO` — código fiscal por línea
```sql
ALTER TABLE PRODUCTO
  ADD cabys       CHAR(13) NULL,                 -- obligatorio para emitir
  ADD tarifa_iva  DECIMAL(5,2) NOT NULL DEFAULT 13.00,
  ADD exonerado   BIT NOT NULL DEFAULT 0;
```
> Migración de datos: poblar `cabys` del menú existente antes de activar. Mientras un
> producto no tenga CABYS, el cobro debe impedir emitir (validación en caja).

### 4.3 `CLIENTE` — tipo de identificación del receptor
```sql
ALTER TABLE CLIENTE
  ADD tipo_identificacion VARCHAR(10) NOT NULL DEFAULT 'FISICA'; -- FISICA|JURIDICA|DIMEX|NITE
```

### 4.4 Nueva tabla `COMPROBANTE_ELECTRONICO` (1:1 con `FACTURA`)
Separa lo fiscal de la factura interna, para no tocar la lógica de caja existente.
```sql
CREATE TABLE COMPROBANTE_ELECTRONICO (
  id_comprobante   INT IDENTITY(1,1) PRIMARY KEY,
  id_factura       INT UNIQUE NOT NULL,          -- FK a FACTURA
  tipo             CHAR(2)  NOT NULL,            -- 01 FE, 04 TE, 03 NC
  clave            CHAR(50) UNIQUE NOT NULL,     -- clave numérica
  consecutivo      CHAR(20) NOT NULL,            -- consecutivo del emisor
  estado           VARCHAR(20) NOT NULL DEFAULT 'pendiente',
                   -- pendiente|firmado|enviado|aceptado|rechazado|error|contingencia
  xml_firmado      VARBINARY(MAX),
  xml_respuesta    VARBINARY(MAX),               -- MensajeHacienda
  detalle_estado   VARCHAR(500),                 -- mensaje de rechazo/error
  intentos         INT NOT NULL DEFAULT 0,
  id_nc_referencia INT NULL,                     -- si es NC, a qué comprobante anula
  creado_en        DATETIME NOT NULL DEFAULT GETDATE(),
  actualizado_en   DATETIME,
  CONSTRAINT FK_COMP_FACTURA FOREIGN KEY (id_factura) REFERENCES FACTURA(id_factura)
);
```
> `IDENTITY/VARBINARY(MAX)/GETDATE` son del script SQL Server; usar el equivalente
> MySQL (`AUTO_INCREMENT`, `LONGBLOB`, `CURRENT_TIMESTAMP`) en el archivo real, como ya
> hacen los scripts 001/002.

El **consecutivo** y la **clave** se generan de forma atómica. Reservar un contador
por tipo de documento y sucursal/terminal: tabla `CONSECUTIVO_FE(tipo, terminal, valor)`
actualizada dentro de la misma transacción del cobro para evitar huecos/duplicados.

---

## 5. Componentes de software (nuevos)

Todo bajo `app/Support/Fe/` (o `app/Services/Fe/`), sin tocar el flujo de caja salvo
el punto de enganche del paso 6.

| Clase | Responsabilidad |
|---|---|
| `Fe\ClaveGenerador` | Arma la clave de 50 díg (país, fecha, cédula emisor, consecutivo, situación, código seguridad) |
| `Fe\XmlBuilder` | Genera el XML v4.4 desde una `Factura` + líneas + `EMPRESA`; calcula impuestos por línea |
| `Fe\Firmador` | Firma XAdES-EPES con la `.p12`. **Decisión clave**: PHP puro no firma XAdES con comodidad → usar un microservicio/CLI (p. ej. un binario Java/.NET probado, o `node` con `xadesjs`) invocado por `Process`, o una librería dedicada. Aislar detrás de esta interfaz |
| `Fe\HaciendaClient` | Token OAuth (con caché/refresh), `POST /recepcion`, `GET /recepcion/{clave}` |
| `Fe\PdfRepresentacion` | PDF legal del comprobante (reutiliza el ticket actual + clave, consecutivo y leyenda) |
| `Fe\Emisor` | Orquesta: construir → firmar → encolar envío → persistir estado |

**Procesamiento asíncrono:** el envío a Hacienda **no debe bloquear el cobro**. Usar un
**Job en cola** (`EnviarComprobanteJob`) con reintentos exponenciales. La caja cobra y
cierra la cuenta al instante; el comprobante viaja en segundo plano y su estado se
refleja luego. Hoy `QUEUE_CONNECTION=sync`; para esto se necesita un worker
(`database` o `redis`) + `php artisan queue:work` como servicio.

---

## 6. Flujo de emisión (enganche en caja)

Punto de enganche: justo después de que `sp_cobrar_cuenta` crea la `FACTURA` (en el
cobro de `FacturaController` / el servicio de caja).

```
Cobro en caja
  └─► FACTURA creada (como hoy)
       └─► si EMPRESA.fe_activa:
            1. Generar consecutivo + clave  (transacción)
            2. Crear COMPROBANTE_ELECTRONICO (estado: pendiente)
            3. XmlBuilder → Firmador  (estado: firmado)
            4. dispatch(EnviarComprobanteJob)  ── asíncrono ──┐
       └─► Imprimir ticket con clave y consecutivo            │
                                                              ▼
                                   HaciendaClient: token → POST /recepcion
                                   → poll GET /recepcion/{clave}
                                   → estado: aceptado | rechazado
                                   → correo al receptor (XML + PDF)
```

Si `fe_activa = 0`, el sistema funciona como hoy (solo ticket interno): útil para
demos y para clientes aún no inscritos.

---

## 7. Anulación → Nota de Crédito

Hoy anular una `FACTURA` solo cambia su `estado` a `ANULADA`. Con factura electrónica,
anular una FE/TE **ya aceptada** exige emitir una **Nota de Crédito** que la referencie
(mismo ciclo construir→firmar→enviar). La anulación interna queda condicionada a que la
NC sea aceptada por Hacienda.

---

## 8. Configuración y administración

- **`.env`**: `FE_IDP_URL`, `FE_RECEPCION_URL`, timeouts, y ambiente por defecto.
- **`config/factura_electronica.php`**: URLs por ambiente, catálogos, rutas del firmador.
- **Pantalla Admin → Empresa**: subir `.p12`, PIN, credenciales ATV, actividad
  económica, códigos de ubicación, y el interruptor **“Activar facturación electrónica”**
  (con prueba de conexión al sandbox antes de permitir producción).
- **Pantalla Producto**: campo CABYS (con buscador del catálogo) y tarifa de IVA.
- **Secretos**: `.p12`, PIN y clave ATV se guardan **cifrados** (mismo patrón AES que
  `CLIENTE.cedula`), nunca en texto plano ni en el repositorio.

---

## 9. Contingencia y resiliencia (requisito legal)

- Si Hacienda no responde, el comprobante se emite igual en **modo contingencia**
  (situación `3` en la clave) y se reintenta el envío después. El negocio no puede
  dejar de vender porque la API esté caída.
- `EnviarComprobanteJob` con reintentos y *backoff*; panel de **comprobantes pendientes
  / rechazados** para que el administrador los reprocese.
- Un comando `php artisan fe:reintentar` para la cola de rezagados.

---

## 10. Pruebas

- **Sandbox de Hacienda** de punta a punta: emitir FE, TE y NC y confirmar `aceptado`.
- **Unit**: `ClaveGenerador` (50 díg correctos), cálculo de impuestos por línea del
  `XmlBuilder` (redondeos), generación de consecutivo sin huecos bajo concurrencia.
- **Feature**: cobro con `fe_activa=1` crea el `COMPROBANTE_ELECTRONICO` y encola el job;
  anulación genera NC; validar que un producto sin CABYS bloquea el cobro.
- Validar el XML contra el **XSD oficial** v4.4 en CI.
- Mantener la suite actual verde (hoy: 265 pasan).

---

## 11. Fases y estimación aproximada

| Fase | Entregable | Esfuerzo |
|---|---|---|
| 0 | Prerrequisitos, cuenta sandbox, catálogos CABYS/ubicaciones | 2–3 días |
| 1 | BD (script 003) + campos CABYS/IVA en Producto + UI Empresa/Producto | 3–4 días |
| 2 | `XmlBuilder` + `ClaveGenerador` + validación XSD | 4–6 días |
| 3 | `Firmador` XAdES-EPES (decidir microservicio/CLI) | 4–7 días ⚠️ mayor riesgo |
| 4 | `HaciendaClient` (OAuth + recepción + consulta) + Job en cola + worker | 4–5 días |
| 5 | Enganche en caja + ticket/PDF con clave + correo al receptor | 3–4 días |
| 6 | Nota de Crédito (anulación) | 2–3 días |
| 7 | Contingencia, panel de pendientes, reintentos | 2–3 días |
| 8 | Pruebas sandbox E2E + unit/feature + endurecimiento | 3–5 días |

**Total estimado: ~4–6 semanas** de una persona, siendo la **firma XAdES** (fase 3) el
mayor riesgo técnico. Recomendación: validar la firma contra el sandbox **antes** de
construir el resto.

---

## 12. Decisiones abiertas

1. **Firmador**: ¿microservicio Java/.NET, librería Node (`xadesjs`), o proveedor
   externo? Afecta despliegue (otra dependencia a instalar en cada cliente).
2. **¿Propio o pasarela?** Integrar un proveedor certificado (p. ej. una API de
   facturación electrónica como servicio) reduce el riesgo de las fases 2–4 y 9 a
   cambio de un costo por documento. Para salir al mercado rápido puede ser la vía
   más segura; lo propio da independencia y margen. **Recomendado evaluar esto en la
   fase 0**, porque cambia por completo el alcance del resto.
3. **Multi-terminal**: definir numeración de consecutivos si hay varias cajas.

---

_Referencias a verificar antes de implementar: documentación del ATV / Hacienda
(esquemas XSD v4.4, catálogo CABYS, estructura de la clave, API de recepción y el IDP)._
