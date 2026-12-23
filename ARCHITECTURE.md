# Architecture

The general pattern of usage is to instantiate `ReCaptcha` with your secret key,
configure validation rules with the immutable `with*()` builders, and call
`verify()` with the reCAPTCHA response token and user's IP address:

```php
<?php
$recaptcha = (new \ReCaptcha\ReCaptcha($secret))
    ->withExpectedHostname('example.com');

$resp = $recaptcha->verify($gRecaptchaResponse, $remoteIp);
if ($resp->isSuccess()) {
    // Verified!
} else {
    $errors = $resp->getErrorCodes();
}
```

The `ReCaptcha` class automatically selects a transport method based on your
server's capabilities (`CurlPost` when `ext-curl` is available, falling back to
`Post`). See [Alternate request methods](README.md#alternate-request-methods) in
the README for details.

## DTOs & Immutable Builders

- [`RequestParameters`](./src/ReCaptcha/RequestParameters.php) and
  [`Response`](./src/ReCaptcha/Response.php) are immutable `readonly` value
  objects. `RequestParameters` encodes `secret`, `response`, optional
  `remoteip`, and the client library `version` (`ReCaptcha::VERSION`) into the
  `application/x-www-form-urlencoded` POST body sent to `siteverify`. `Response`
  implements `\JsonSerializable` and provides `hasErrorCode()` for ergonomic
  error checks without exceptions on verification or network errors.
- [`ReCaptcha`](./src/ReCaptcha/ReCaptcha.php) uses immutable `with*()` builders
  as its primary configuration API, cloning the client instance so a shared base
  verifier can safely derive route-specific rules. Legacy mutable `set*()`
  methods remain available for single-use instances.
- Clones produced by `with*()` intentionally share the underlying
  `RequestMethod` instance so `CurlPost` preserves connection reuse in
  synchronous runtimes (such as PHP-FPM). In concurrent coroutine or Fiber
  runtimes, inject a coroutine-safe `RequestMethod` implementation.
- When additional validation checks fail locally, `ReCaptcha::verify()` merges
  the local error codes (`E_HOSTNAME_MISMATCH`, `E_APK_PACKAGE_NAME_MISMATCH`,
  `E_ACTION_MISMATCH`, `E_SCORE_THRESHOLD_NOT_MET`, `E_CHALLENGE_TIMEOUT`) after
  any upstream error codes returned by the `siteverify` endpoint.
- `apk_package_name` / `withExpectedApkPackageName()` applies only to the
  discontinued SafetyNet reCAPTCHA Android API (shut down in Q3 2025). Android
  apps should use [`google/cloud-recaptcha-enterprise`](https://github.com/googleapis/google-cloud-php-recaptcha-enterprise)
  with the Google Cloud reCAPTCHA Mobile SDK.

## Security & Transport Invariants (`v2.1`-`v2.3`)

- **Secret redaction**: `ReCaptcha` and `RequestParameters` mark `$secret` with
  `#[\SensitiveParameter]` and wrap it in `\SensitiveParameterValue` inside
  `__debugInfo()`, keeping it out of stack traces, `var_dump()`, and
  `print_r()`. `serialize()` and `var_export()` still include the plaintext
  secret to preserve `2.x` serialization compatibility.
- **No redirects and strict URL checks**: `Post` sets `follow_location => 0` so
  HTTP `307`/`308` redirects cannot forward the POST body containing the secret.
  `SocketPost` requires an `https` scheme and rejects URLs containing CR, LF, or
  NUL characters.
- **No leaked warnings or exceptions**: `Post` and `SocketPost` install a scoped
  error handler (restored in `finally`) that suppresses only `E_WARNING |
  E_NOTICE` while forwarding other errors (such as deprecations) to any
  previously registered handler.
- **Configurable timeouts and HTTP 200 checks**: All three built-in transports
  accept `int $timeout = 60` (failing closed with `E_CONNECTION_FAILED` on
  negative values) and require an HTTP `200` status code (returning
  `E_BAD_RESPONSE` otherwise). `CurlPost` enforces a total request timeout,
  whereas PHP stream timeouts in `Post` and `SocketPost` act as per-read
  inactivity timeouts.
- **Lazy `CurlHandle` reuse**: `CurlPost` lazily creates and reuses its
  `CurlHandle` across requests and clears it in `__clone()`.

## Adding new request methods

Create a class that implements the
[`RequestMethod`](./src/ReCaptcha/RequestMethod.php) interface. The convention
is to name this class `RequestMethod\`_MethodType_`Post`. Take a look at
[`RequestMethod\CurlPost`](./src/ReCaptcha/RequestMethod/CurlPost.php)
with the matching
[`RequestMethod/CurlPostTest`](./tests/ReCaptcha/RequestMethod/CurlPostTest.php)
to see this pattern in action.

### PSR-18 HTTP Client Recipe

To keep runtime dependencies at zero, no PSR-18 package is required by this
library. Applications already using a PSR-18 `ClientInterface` (such as Symfony
HttpClient or Guzzle) can wrap it in a small `RequestMethod` implementation:

> [!WARNING]
> Configure the injected PSR-18 client to **disable HTTP redirects** (for
> example `allow_redirects => false` in Guzzle or `max_redirects => 0` in
> Symfony HttpClient) and to enforce an **explicit request timeout**. Following
> an HTTP `307` or `308` redirect would forward the POST body carrying your
> reCAPTCHA secret key to the redirect target.

```php
<?php

declare(strict_types=1);

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use ReCaptcha\ReCaptcha;
use ReCaptcha\RequestMethod;
use ReCaptcha\RequestParameters;

final readonly class Psr18Post implements RequestMethod
{
    public function __construct(
        private ClientInterface $client,
        private RequestFactoryInterface $requestFactory,
        private StreamFactoryInterface $streamFactory,
        private string $siteVerifyUrl = ReCaptcha::SITE_VERIFY_URL,
    ) {}

    public function submit(RequestParameters $params): string
    {
        $request = $this->requestFactory
            ->createRequest('POST', $this->siteVerifyUrl)
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
            ->withBody($this->streamFactory->createStream($params->toQueryString()));

        try {
            $response = $this->client->sendRequest($request);
        } catch (ClientExceptionInterface) {
            return '{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}';
        }

        if (200 !== $response->getStatusCode()) {
            return '{"success": false, "error-codes": ["'.ReCaptcha::E_BAD_RESPONSE.'"]}';
        }

        return (string) $response->getBody();
    }
}
```

### Error conventions

The client returns the response as provided by the reCAPTCHA service augmented
with additional error codes based on the client's checks. When adding a new
[`RequestMethod`](./src/ReCaptcha/RequestMethod.php), ensure that it returns
`ReCaptcha::E_CONNECTION_FAILED` and `ReCaptcha::E_BAD_RESPONSE` where
appropriate.
