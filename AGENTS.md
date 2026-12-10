# AGENTS.md

Guía para agentes y colaboradores que trabajen en este repositorio.

## Qué es

SDK oficial de PHP para la API de Tikkedo (facturación electrónica SUNAT). Paquete Composer `tikkedo/tikkedo-php`, namespace `Tikkedo\`.

## Reglas

- Código (clases, métodos, variables) en inglés. Comentarios, PHPDoc, mensajes de excepción y README en español formal.
- PHP >= 8.1: no usar funciones de 8.2+ (clases `readonly`, tipos DNF, constantes en traits, etc.).
- Sin dependencias obligatorias más allá de `ext-curl` y `ext-json`. Las dependencias de desarrollo se fijan a versiones exactas publicadas hace al menos dos semanas.
- Estilo PSR-12, `declare(strict_types=1)` en cada archivo.
- La fuente de verdad del contrato es el OpenAPI publicado en https://docs.tikkedo.com. Un endpoint nuevo se agrega como método en el recurso que corresponda (`src/Resource`) con su prueba en `tests/`.
- Las pruebas no usan red: `tests/FakeTransport.php` encola respuestas y registra peticiones.
- Las respuestas se devuelven como arreglos asociativos; no introducir modelos tipados sin acordarlo, porque cambia la API pública.

## Estructura

- `src/TikkedoClient.php`: configuración, autenticación, serialización, reintentos.
- `src/Resource/`: un archivo por recurso de la API.
- `src/Transport/`: `CurlTransport` (por defecto), `Psr18Transport` y la interfaz `TransportInterface`.
- `src/Exception/`: jerarquía de excepciones; el mapeo de estado HTTP a excepción está en `TikkedoException::fromResponse()`.
- `src/Webhook.php`: verificación de firma, idéntica a https://docs.tikkedo.com/webhooks/verify-signature/.
- `examples/smoke.php`: prueba de solo lectura contra una API real.

## Verificación

```bash
composer test
composer analyse
```

Ambos deben pasar antes de proponer un cambio.
