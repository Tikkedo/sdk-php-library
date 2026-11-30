# Tikkedo PHP

SDK oficial de PHP para la [API de Tikkedo](https://docs.tikkedo.com): emisión de facturas, boletas, notas de crédito y débito, guías de remisión y comprobantes de retención y de percepción electrónicos ante SUNAT (Perú).

- PHP 8.1 o superior, con `ext-curl` y `ext-json`.
- Sin dependencias obligatorias. Opcionalmente, puede usar su propio cliente PSR-18.
- Reintentos automáticos seguros, con `Idempotency-Key`.
- Paginación por cursor con iterador automático.
- Verificación de la firma de los webhooks.

Documentación completa de la API: <https://docs.tikkedo.com>

## Instalación

Este paquete **todavía no está publicado en Packagist**: si aparece ahí uno con este nombre antes de que esta nota desaparezca, no es nuestro. Mientras tanto, instálalo desde GitHub:

```bash
composer config repositories.tikkedo vcs https://github.com/Tikkedo/sdk-php-library
composer require tikkedo/tikkedo-php:dev-main
```

## Inicio rápido: emitir una factura

```php
<?php

require __DIR__ . '/vendor/autoload.php';

$tikkedo = new \Tikkedo\TikkedoClient(['api_key' => getenv('TIKKEDO_API_KEY')]);

$factura = $tikkedo->documents->create([
    'documentType' => '01',
    'series' => 'F001',
    'currency' => 'PEN',
    'customer' => [
        'documentType' => '6',
        'documentNumber' => '20123456789',
        'name' => 'Comercial Andina SAC',
        'email' => 'compras@andina.pe', // opcional: recibe el PDF y el XML cuando SUNAT acepta
    ],
    'items' => [
        ['description' => 'Servicio de soporte', 'quantity' => 1, 'unitPrice' => 118.00, 'taxCode' => '10'],
    ],
], ['idempotency_key' => 'pedido-1042']);

echo $factura['number'], ' ', $factura['status'], PHP_EOL; // F001-128 accepted
```

Las respuestas son arreglos asociativos con los mismos campos que documenta la API (`id`, `number`, `status`, `totals`, `sunat`, `links`, ...).

### Opciones del cliente

| Opción | Por defecto | Descripción |
|---|---|---|
| `api_key` | — | Llave de API (`tk_test_…` o `tk_live_…`). Obligatoria para las rutas `/v1`. |
| `base_url` | `https://api.tikkedo.com` | URL base de la API. |
| `timeout` | `60` | Segundos máximos por intento. La creación de comprobantes espera unos segundos la respuesta de SUNAT. |
| `max_retries` | `2` | Reintentos automáticos (ver [Reintentos](#reintentos)). `0` los desactiva. |
| `transport` | `CurlTransport` | Implementación de `Tikkedo\Transport\TransportInterface`. |
| `sleeper` | `usleep` | `callable(float $segundos): void` usado entre reintentos (útil en pruebas). |

También puede pasar solo la llave: `new \Tikkedo\TikkedoClient('tk_test_…')`.

## Sandbox y producción

El ambiente lo define la llave:

- `tk_test_…`: sandbox. Los comprobantes van a la beta de SUNAT y no tienen validez tributaria.
- `tk_live_…`: producción. Hoy la emisión con estas llaves responde `403 PRODUCTION_NOT_ENABLED` (`PermissionException`).

Cada ambiente tiene sus propios comprobantes, series, endpoints de webhook y llaves de idempotencia. Ver [Sandbox](https://docs.tikkedo.com/sandbox/).

## Boleta

```php
$boleta = $tikkedo->documents->create([
    'documentType' => '03',
    'series' => 'B001',
    'customer' => ['documentType' => '1', 'documentNumber' => '12345678', 'name' => 'Juan Pérez Quispe'],
    'items' => [
        ['description' => 'Café americano', 'quantity' => 3, 'unitPrice' => 12.50],
        ['description' => 'Libro: Historia del Perú', 'quantity' => 1, 'unitPrice' => 45.00, 'taxCode' => '20'],
    ],
], ['idempotency_key' => 'ticket-55012']);

// Las boletas quedan en "awaiting_summary" hasta el resumen diario.
```

## Descuentos y recargo al consumo

```php
$factura = $tikkedo->documents->create([
    'documentType' => '01',
    'series' => 'F001',
    'customer' => ['documentType' => '6', 'documentNumber' => '20123456789', 'name' => 'Comercial Andina SAC'],
    'items' => [
        ['description' => 'Menú ejecutivo', 'quantity' => 3, 'unitPrice' => 118, 'discount' => ['percent' => 10]],
        ['description' => 'Libro de recetas', 'quantity' => 1, 'unitPrice' => 50, 'taxCode' => '20'],
    ],
    'discount' => ['percent' => 5],           // toda la venta
    'consumptionCharge' => ['percent' => 10], // restaurantes y hoteles
], ['idempotency_key' => 'pedido-1050']);
// $factura['totals']: discount 46, charge 30.4, total 380.57
```

Cada ajuste lleva `amount` o `percent`. El `amount` de un descuento va con IGV si los precios son `unitPrice` y sin IGV si son `unitValue`; el recargo nunca lleva IGV. Ver [Descuentos y recargo](https://docs.tikkedo.com/emitir/descuentos-y-recargo/).

## Nota de crédito

```php
$nota = $tikkedo->documents->create([
    'documentType' => '07',
    'series' => 'FC01',
    'reference' => ['documentType' => '01', 'number' => 'F001-128'],
    'reasonCode' => '01',
    'customer' => ['documentType' => '6', 'documentNumber' => '20123456789', 'name' => 'Comercial Andina SAC'],
    'items' => [
        ['description' => 'Servicio de soporte', 'quantity' => 1, 'unitPrice' => 118.00, 'taxCode' => '10'],
    ],
], ['idempotency_key' => 'anulacion-pedido-1042']);
```

Si el comprobante se emitió con Tikkedo, `reference.lines` toma sus líneas, descuentos y recargo, en vez de `items`:

```php
$detalle = $tikkedo->documents->retrieve($factura['id']); // $detalle['items'][0]['line']

$tikkedo->documents->create([
    'documentType' => '07',
    'series' => 'FC01',
    'reference' => ['documentType' => '01', 'number' => $factura['number'], 'lines' => [['line' => 1, 'quantity' => 1]]], // o 'lines' => 'all'
    'reasonCode' => '07',
    'customer' => ['documentType' => '6', 'documentNumber' => '20123456789', 'name' => 'Comercial Andina SAC'],
], ['idempotency_key' => 'devolucion-pedido-1050']);
```

## Guía de remisión

```php
$guia = $tikkedo->despatches->create([
    'despatchType' => '09',
    'series' => 'T001',
    'recipient' => ['documentType' => '6', 'documentNumber' => '20123456789', 'name' => 'Comercial Andina SAC'],
    'transfer' => [
        'reasonCode' => '01',
        'mode' => '01',
        'startDate' => '2026-11-28',
        'grossWeight' => 120.5,
        'origin' => ['ubigeo' => '150101', 'address' => 'Av. Argentina 1450, Lima'],
        'destination' => ['ubigeo' => '040101', 'address' => 'Calle Mercaderes 210, Arequipa'],
    ],
    'carrier' => ['ruc' => '20456789012', 'name' => 'Transportes del Sur SAC'],
    'items' => [
        ['description' => 'Caja de café molido 250 g x 24', 'quantity' => 6, 'unitCode' => 'BX'],
    ],
], ['idempotency_key' => 'despacho-2207']);

// En sandbox la guía no se envía a SUNAT: su estado final es "validated".
```

## Comprobantes de retención y de percepción

Los montos retenidos o percibidos no se envían: los calcula la API.

```php
$retencion = $tikkedo->retentions->create([
    'series' => 'R001',
    'supplier' => ['documentType' => '6', 'documentNumber' => '20123456789', 'name' => 'Comercial Andina SAC'],
    'items' => [[
        'documentType' => '01', 'number' => 'F001-128', 'issueDate' => '2026-11-27', 'total' => '1180.00',
        'payment' => ['number' => 1, 'amount' => '1180.00', 'date' => '2026-11-27'],
    ]],
], ['idempotency_key' => 'pago-3310']);
// $retencion['totals']: ['retained' => 35.4, 'paid' => 1144.6]

$percepcion = $tikkedo->perceptions->create([
    'series' => 'P001',
    'customer' => ['documentType' => '1', 'documentNumber' => '45678912', 'name' => 'Juan Pérez'],
    'items' => [[
        'documentType' => '03', 'number' => 'B001-9', 'issueDate' => '2026-11-27', 'total' => '1180.00',
        'payment' => ['number' => 1, 'amount' => '1180.00', 'date' => '2026-11-27'],
    ]],
], ['idempotency_key' => 'cobro-8120']);
// $percepcion['totals']: ['perceived' => 23.6, 'collected' => 1203.6]

// Reversión ante SUNAT, cuando el comprobante está aceptado.
$tikkedo->retentions->void($retencion['id'], ['reason' => 'Error en el proveedor']);
```

Ver [Comprobante de retención](https://docs.tikkedo.com/emitir/comprobante-de-retencion/) y [Comprobante de percepción](https://docs.tikkedo.com/emitir/comprobante-de-percepcion/).

## Referencia de métodos

| Método | Endpoint |
|---|---|
| `documents->create(array $params, array $options = [])` | `POST /v1/documents` |
| `documents->retrieve(string $id)` | `GET /v1/documents/{id}` |
| `documents->all(array $params = [])` | `GET /v1/documents` |
| `documents->void(string $id, ['reason' => '…'])` | `POST /v1/documents/{id}/void` |
| `documents->xml(string $id)` / `cdr($id)` / `pdf($id, ['format' => 'ticket'])` | `GET /v1/documents/{id}/xml\|cdr\|pdf` |
| `despatches->create()` / `retrieve()` / `all()` / `xml()` / `cdr()` / `pdf()` | `/v1/despatches…` |
| `retentions->create()` / `retrieve()` / `all()` / `void()` / `cancelVoid()` / `xml()` / `cdr()` / `pdf()` | `/v1/retentions…` |
| `perceptions->create()` / `retrieve()` / `all()` / `void()` / `cancelVoid()` / `xml()` / `cdr()` / `pdf()` | `/v1/perceptions…` |
| `series->all(string $issuerRuc)` | `GET /v1/series` |
| `series->setLastNumber(['issuerRuc' => …, 'series' => …, 'lastNumber' => …])` | `POST /v1/series` |
| `webhookEndpoints->create(['url' => …, 'events' => […]])` | `POST /v1/webhook-endpoints` |
| `webhookEndpoints->all()` | `GET /v1/webhook-endpoints` |
| `webhookEndpoints->disable(string $id)` | `DELETE /v1/webhook-endpoints/{id}` |
| `status->summary()` | `GET /status/v1/summary` (no requiere llave) |
| `lookups->ruc(string $ruc)` | `POST /v1/lookups/ruc` |
| `lookups->exchangeRate(?string $date = null)` | `GET /v1/exchange-rate` |
| `lookups->ubigeos(string $q, ?int $limit = null)` | `GET /v1/lookups/ubigeos` |
| `lookups->ubigeo(string $code)` | `GET /v1/lookups/ubigeos/{code}` |

Opciones de `create()`:

- `idempotency_key`: ver [Idempotencia](#idempotencia).
- `respond_async`: `true` envía `Prefer: respond-async`; la API responde `202` sin esperar a SUNAT y el resultado llega por webhook.

Los métodos de archivos devuelven los bytes como `string`:

```php
file_put_contents('F001-128.pdf', $tikkedo->documents->pdf($factura['id']));
file_put_contents('F001-128.xml', $tikkedo->documents->xml($factura['id']));
file_put_contents('R-F001-128.zip', $tikkedo->documents->cdr($factura['id']));
```

### Anular un comprobante

```php
$documento = $tikkedo->documents->void($factura['id'], ['reason' => 'Error en el RUC del cliente']);
// $documento['void']['status'] === 'requested'; el resultado llega con document.voided o document.void_rejected.
```

### Consultas: RUC, tipo de cambio y ubigeos

Datos públicos, con llave `tk_test_` o `tk_live_`. Son de solo lectura y el cliente los reintenta.

```php
$ruc = $tikkedo->lookups->ruc('20100047218');
echo $ruc['name'], PHP_EOL; // BANCO DE CREDITO DEL PERU

$tc = $tikkedo->lookups->exchangeRate('2026-11-27'); // sin fecha: hoy en Lima
echo $tc['buy'], ' ', $tc['sell'], PHP_EOL;          // texto con 3 decimales: 3.470 3.484

$distritos = $tikkedo->lookups->ubigeos('lince', 5);
$lince = $tikkedo->lookups->ubigeo('150116');
```

Si no existe, `NotFoundException` con `getErrorCode()` `RUC_NOT_FOUND`, `EXCHANGE_RATE_NOT_FOUND` o `UBIGEO_NOT_FOUND`. Si el servicio de consultas no responde, `ApiException` con `LOOKUP_UNAVAILABLE`: reintenta en unos segundos.

### Última respuesta HTTP

`$tikkedo->getLastResponse()` devuelve la última respuesta (`status`, `headers`, `body`). Por ejemplo, para saber si un `create()` devolvió un comprobante ya existente:

```php
$replayed = $tikkedo->getLastResponse()?->header('Idempotent-Replayed') === 'true';
```

## Paginación

`all()` devuelve una página (`Tikkedo\Collection`) con `data`, `hasMore` y `nextCursor`. Recorrer la página solo trae sus elementos; `autoPagingIterator()` pide las páginas siguientes a medida que se necesitan:

```php
// Solo la primera página
$pagina = $tikkedo->documents->all(['limit' => 50, 'status' => 'accepted']);
foreach ($pagina as $doc) {
    echo $doc['number'], PHP_EOL;
}

// Todas las páginas
foreach ($tikkedo->documents->all(['documentType' => '01,03', 'issueDateFrom' => '2026-11-01'])->autoPagingIterator() as $doc) {
    echo $doc['number'], PHP_EOL;
}

// Página por página
$siguiente = $pagina->nextPage(); // null si no hay más
```

## Errores

Todos los errores extienden `Tikkedo\Exception\TikkedoException`:

| Excepción | Cuándo |
|---|---|
| `ValidationException` | `400 INVALID_JSON`, `413`, `415` y `422` (`VALIDATION_ERROR`, `SIMULATION_NOT_ALLOWED`, `INVALID_IDEMPOTENCY_KEY`, `ISSUER_REQUIRED`, `UNKNOWN_ISSUER`, `INVALID_CURSOR`, `VOID_DEADLINE_PASSED`, `HTTPS_REQUIRED`). |
| `AuthenticationException` | `401 UNAUTHORIZED`, o falta `api_key` al llamar una ruta `/v1`. |
| `PermissionException` | `403`, por ejemplo `PRODUCTION_NOT_ENABLED`. |
| `NotFoundException` | `404 NOT_FOUND` o `NOT_AVAILABLE` (archivo aún no disponible). |
| `ConflictException` | `409`: `IDEMPOTENCY_KEY_REUSED`, `NUMBER_IN_USE`, `VOID_IN_PROGRESS`, `ALREADY_VOIDED`, `NOT_VOIDABLE`, `VOID_ALREADY_SENT`, `NO_PENDING_VOID`. |
| `RateLimitException` | `429 RATE_LIMITED`. `getRetryAfter()` devuelve los segundos de `Retry-After`. |
| `ApiException` | `5xx` u otro estado inesperado (`INTERNAL_ERROR`, `PDF_UNAVAILABLE`). |
| `ConnectionException` | No hubo respuesta: DNS, conexión, TLS o timeout. |
| `SignatureVerificationException` | Firma de webhook inválida (ver [Webhooks](#webhooks)). |

```php
use Tikkedo\Exception\ConflictException;
use Tikkedo\Exception\ValidationException;

try {
    $tikkedo->documents->create($params, ['idempotency_key' => 'pedido-1042']);
} catch (ValidationException $e) {
    foreach ($e->getDetails() as $detalle) {
        echo $detalle['field'], ': ', $detalle['message'], PHP_EOL;
    }
} catch (ConflictException $e) {
    if ($e->getErrorCode() === 'NUMBER_IN_USE') {
        // Fije el último número emitido con series->setLastNumber() y reintente.
    }
}
```

Cada excepción expone `getStatus()`, `getErrorCode()` (código estable, úselo en su código), `getMessage()` (texto para personas; puede cambiar), `getDetails()`, `getRequestId()`, `getHeaders()` y `getBody()`.

Que SUNAT rechace un comprobante **no** es una excepción: `create()` responde normalmente con `status: "rejected"` y el código de SUNAT en `sunat.code`. Ver [Errores](https://docs.tikkedo.com/referencia/errores/).

## Idempotencia

Envíe siempre una `idempotency_key` que identifique **la venta** en su sistema (el id del pedido o del ticket), no la petición. Así, si su sistema repite la llamada tras un corte, recibe el comprobante original en lugar de un número nuevo.

- Si no envía `idempotency_key`, el SDK genera un UUID v4 y lo reutiliza en sus propios reintentos automáticos. Eso protege los reintentos del SDK, pero no los de su sistema.
- El SDK serializa el cuerpo una sola vez y reenvía exactamente los mismos bytes en cada reintento: la API compara el JSON campo por campo y en el mismo orden.
- Use una llave distinta para cada comprobante de la misma venta (`pedido-1042` para la factura, `anulacion-pedido-1042` para su nota de crédito). Las llaves se comparten entre `/v1/documents`, `/v1/despatches`, `/v1/retentions` y `/v1/perceptions`.

Ver [Idempotencia](https://docs.tikkedo.com/conceptos/idempotencia/).

## Reintentos

El SDK reintenta hasta `max_retries` veces (2 por defecto), con espera exponencial y *jitter* (0,5 s, 1 s, 2 s, … hasta 8 s):

- `429 RATE_LIMITED`, siempre, esperando lo que indica `Retry-After`.
- Errores de red y `5xx`, solo en peticiones seguras de repetir: `GET`, `DELETE` y la creación de comprobantes, guías, retenciones y percepciones (que siempre llevan `Idempotency-Key`).

No se reintentan `void()`, `cancelVoid()`, `series->setLastNumber()` ni `webhookEndpoints->create()` ante errores de red o `5xx`, porque podrían aplicarse dos veces; ni ningún `4xx` distinto de `429`.

## Webhooks

Verifique la firma de **cada** entrega con el cuerpo crudo de la petición, antes de convertirlo a JSON. `Webhook::constructEvent()` comprueba la cabecera `X-Tikkedo-Signature` (HMAC-SHA256, comparación en tiempo constante, tolerancia de 300 s) y devuelve el evento como arreglo:

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use Tikkedo\Exception\SignatureVerificationException;
use Tikkedo\Webhook;

$payload = file_get_contents('php://input');
$firma = $_SERVER['HTTP_X_TIKKEDO_SIGNATURE'] ?? null;

try {
    $evento = Webhook::constructEvent($payload, $firma, getenv('TIKKEDO_WEBHOOK_SECRET'));
} catch (SignatureVerificationException $e) {
    http_response_code(400);
    exit('firma inválida');
}

// Descarte duplicados por $evento['id'] y procese el evento fuera de la petición.
http_response_code(200);
```

Si solo necesita saber si la firma es válida, use `Webhook::verifySignature($payload, $firma, $secreto)`, que devuelve `bool`. Ver [Verificar la firma](https://docs.tikkedo.com/webhooks/verificar-firma/).

## Laravel

No necesita un *service provider*. Configure la llave en `.env` y en `config/services.php`:

```dotenv
TIKKEDO_API_KEY=tk_test_...
TIKKEDO_WEBHOOK_SECRET=whsec_...
```

```php
// config/services.php
'tikkedo' => [
    'api_key' => env('TIKKEDO_API_KEY'),
    'webhook_secret' => env('TIKKEDO_WEBHOOK_SECRET'),
],
```

Registre el cliente como *singleton* en `App\Providers\AppServiceProvider::register()` para inyectarlo donde lo necesite:

```php
$this->app->singleton(\Tikkedo\TikkedoClient::class, fn () => new \Tikkedo\TikkedoClient([
    'api_key' => config('services.tikkedo.api_key'),
]));
```

Webhook: lea el cuerpo crudo con `$request->getContent()` y excluya la ruta de la verificación CSRF (en Laravel 11+, `$middleware->validateCsrfTokens(except: ['webhooks/tikkedo'])` en `bootstrap/app.php`; o defina la ruta en `routes/api.php`).

```php
use Illuminate\Http\Request;
use Tikkedo\Exception\SignatureVerificationException;
use Tikkedo\Webhook;

Route::post('/webhooks/tikkedo', function (Request $request) {
    try {
        $evento = Webhook::constructEvent(
            $request->getContent(),
            $request->header('X-Tikkedo-Signature'),
            config('services.tikkedo.webhook_secret'),
        );
    } catch (SignatureVerificationException $e) {
        return response('firma inválida', 400);
    }

    // Descarte duplicados por $evento['id'] y despache un job para procesarlo.
    return response()->noContent();
});
```

## Cliente HTTP propio (PSR-18)

```php
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Tikkedo\Transport\Psr18Transport;

$factory = new HttpFactory();
$tikkedo = new \Tikkedo\TikkedoClient([
    'api_key' => getenv('TIKKEDO_API_KEY'),
    'transport' => new Psr18Transport(new Client(['timeout' => 60]), $factory, $factory),
]);
```

Con `Psr18Transport`, el timeout lo controla su cliente PSR-18.

## Desarrollo

```bash
composer install
composer test      # PHPUnit
composer analyse   # PHPStan nivel 8
composer cs        # Estilo PSR-12 (php-cs-fixer); composer cs-fix lo corrige
```

## Licencia

MIT. Ver [LICENSE](LICENSE).
