# Changelog

Todos los cambios relevantes de este paquete se documentan aquí. El formato sigue [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/) y el proyecto usa [versionado semántico](https://semver.org/lang/es/).

## [0.1.0] - Sin publicar

### Agregado

- Operaciones gratuitas (`items[].taxCode` 11 a 16, 21 y 31 a 37, solo facturas y sus notas) y `detraction` en facturas; `totals.free`, `totals.freeIgv` y `detraction` en la respuesta.
- `TikkedoClient` con transporte cURL por defecto y adaptador opcional PSR-18 (`Psr18Transport`).
- Recursos `documents` (crear, obtener, listar, anular, XML, CDR, PDF), `despatches` (crear, obtener, listar, XML, CDR, PDF), `series`, `webhookEndpoints` y `status`.
- Recursos `retentions` (comprobantes de retención) y `perceptions` (de percepción): crear, obtener, listar, revertir (`void()`), XML, CDR y PDF (A4 o ticket).
- `Idempotency-Key` automática (UUID v4) en la creación de comprobantes, guías, retenciones y percepciones, reutilizada en los reintentos.
- Reintentos con espera exponencial y *jitter* ante errores de red, `429` (respetando `Retry-After`) y `5xx`.
- Paginación por cursor con `Collection::autoPagingIterator()`.
- Excepciones tipadas por estado HTTP.
- `Webhook::constructEvent()` y `Webhook::verifySignature()` para verificar la firma `X-Tikkedo-Signature`.
- Consultas (`lookups`): `ruc()`, `exchangeRate()`, `ubigeos()` y `ubigeo()`. `RUC_NOT_FOUND`, `EXCHANGE_RATE_NOT_FOUND` y `UBIGEO_NOT_FOUND` llegan como `NotFoundException` y `LOOKUP_UNAVAILABLE` como `ApiException`; se reintentan aunque la consulta de RUC sea POST (parámetro `readOnly` de `request()`).
- `customer.email` (opcional) en `documents->create()`: cuando SUNAT acepta el comprobante, Tikkedo le envía al cliente el PDF y el XML firmado.
- Descuento por línea (`items[].discount`), descuento sobre toda la venta (`discount`) y recargo al consumo (`consumptionCharge`), en monto o en porcentaje; `totals.discount` y `totals.charge` en la respuesta.
- `reference.lines` en las notas de crédito: toma las líneas, descuentos y recargo de un comprobante emitido con Tikkedo. Con él, `items` no se envía.
- `items` (líneas numeradas) en `documents->retrieve()`.
- `simulate` al emitir y `simulation` en la respuesta (solo sandbox). Con una llave `tk_live_`, `SIMULATION_NOT_ALLOWED` llega como `ValidationException`.
- `documentType` y `establishmentCode` en las series.
- `retentions->cancelVoid()` y `perceptions->cancelVoid()`: cancelan una reversión que aún no se envió a SUNAT. `VOID_ALREADY_SENT` y `NO_PENDING_VOID` llegan como `ConflictException`.
