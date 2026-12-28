# reCAPTCHA PHP client library


[![Latest stable version](https://poser.pugx.org/google/recaptcha/v/stable.svg)](https://packagist.org/packages/google/recaptcha)
[![PHP version required](https://poser.pugx.org/google/recaptcha/require/php)](https://packagist.org/packages/google/recaptcha)
[![Coverage Status](https://coveralls.io/repos/github/google/recaptcha/badge.svg?branch=main)](https://coveralls.io/github/google/recaptcha?branch=main)
[![Total downloads](https://poser.pugx.org/google/recaptcha/downloads.svg)](https://packagist.org/packages/google/recaptcha)
[![License](https://poser.pugx.org/google/recaptcha/license.svg)](https://packagist.org/packages/google/recaptcha)

Google Cloud reCAPTCHA protects websites from spam and abuse across Essentials,
Standard, and Enterprise tiers, with a free tier of 10,000 assessments per
month. This PHP library wraps the server-side `siteverify` API for existing and
Cloud-migrated reCAPTCHA v2 and v3 keys using their legacy secret key.

- reCAPTCHA: https://cloud.google.com/security/products/recaptcha
- Cloud Console: https://console.cloud.google.com/security/recaptcha
- This repo: https://github.com/google/recaptcha
- Hosted demo: https://recaptcha-demo.appspot.com/
- Version: 2.4.1
- License: BSD, see [LICENSE](LICENSE)

> [!IMPORTANT]
> For **new integrations**, Android mobile apps, or Google Cloud reCAPTCHA
> Enterprise features, use the [Google Cloud reCAPTCHA Enterprise PHP
> client](https://github.com/googleapis/google-cloud-php-recaptcha-enterprise)
> (`google/cloud-recaptcha-enterprise`) and the `CreateAssessment` API instead
> of `siteverify`.

## Installation

### Composer (recommended)

Use [Composer](https://getcomposer.org) to install this library from Packagist:
[`google/recaptcha`](https://packagist.org/packages/google/recaptcha)

Run the following command from your project directory to add the dependency:

```sh
composer require google/recaptcha "^2.0"
```

Alternatively, add the dependency directly to your `composer.json` file:

```json
"require": {
    "google/recaptcha": "^2.0"
}
```

### Supported versions

Only the current `2.x` release series receives active updates and fixes.
`1.6.0` is the final end-of-life release of the `1.x` line.

| Version | PHP Requirement | Supported |
| :--- | :--- | :--- |
| `2.x` | `>=8.4` | Yes |
| `1.4` - `1.6` | `>=8.4` | No (`1.6.0` is final `1.x` EOL release) |
| `1.3` | `>=8.0` | No |
| `1.2` and earlier | `>=5.5` | No |

### Direct download

Download the [ZIP file](https://github.com/google/recaptcha/archive/main.zip)
and extract into your project. A standalone autoloader script is provided in
`src/autoload.php` which you can require into your script. For example:

```php
require_once '/path/to/recaptcha/src/autoload.php';
$recaptcha = new \ReCaptcha\ReCaptcha($secret);
```

The classes in the project are structured according to the
[PSR-4](https://www.php-fig.org/psr/psr-4/) standard, so you can also use your
own autoloader or require the needed files directly in your code.

## Upgrading from 1.x

The `1.x` series is end-of-life (`1.6.0` is the final release) and receives no
further updates. Active development is on `2.x` (PHP `>=8.4`).

**Applications on PHP `>=8.4` (`1.3.x` - `1.6.x`):** Upgrading is typically
drop-in (use `^2.4` to require the latest minor release):

```sh
composer require google/recaptcha "^2.0"
```

**Libraries and framework bundles supporting PHP `8.0` to `8.3` alongside
`8.4+`:** Standard `ReCaptcha::verify()` usage is source-compatible across
`1.3+` and `2.x`. Widen your `composer.json` constraint so Composer installs
`2.x` on PHP `8.4+` while keeping `1.3.x` on older PHP versions:

```json
"require": {
    "google/recaptcha": "^1.3 || ^2.0"
}
```

**Breaking changes between `1.x` and `2.x`:**

- Requires PHP `>=8.4` (raised from `>=8.0` in `1.4.0`) with
  `declare(strict_types=1)` and strict parameter and return types. Custom
  `RequestMethod` implementations must declare
  `submit(RequestParameters $params): string`, and
  `ReCaptcha::verify(string $response, ...)` rejects `null` (coalesce nullable
  inputs such as `$_POST[...] ?? ''`).
- `Response` and `RequestParameters` are `readonly` classes (`Response` cannot
  be mocked with PHPUnit's `createMock()`; instantiate `new Response(...)`
  directly or mock `RequestMethod`).
- Internal `RequestMethod\Curl` and `RequestMethod\Socket` wrapper classes were
  removed (`CurlPost` and `SocketPost` constructors now take
  `(?string $siteVerifyUrl = null, int $timeout = 60)`).
- When upgrading from `1.3.x` or earlier, `ReCaptcha::__construct()` defaults
  to `CurlPost` when `ext-curl` is available (changed from `Post` in `1.4.2`;
  see [Alternate request methods](#alternate-request-methods)).

## Usage

Manage your reCAPTCHA v2 or v3 keys in the [Google Cloud
Console](https://console.cloud.google.com/security/recaptcha). For existing or
Cloud-migrated keys, open the key details in Cloud Console and choose **Use
legacy key** under **Integration** to retrieve the secret key required by
`siteverify`.

Follow the [integration guide on the developer
site](https://developers.google.com/recaptcha/intro) to add the reCAPTCHA widget
or script to your frontend.

On the PHP side, instantiate `ReCaptcha` with your secret key, configure
validation rules using the immutable `with*()` builder methods, and call
`verify()` with the user response token (usually from
`$_POST[\ReCaptcha\ReCaptcha::RESPONSE_KEY]` for v2 forms or `grecaptcha.execute()`
for v3) and the user's IP address:

```php
<?php
$baseRecaptcha = (new \ReCaptcha\ReCaptcha($secret))
    ->withExpectedHostname('example.com')
    ->withChallengeTimeout(60);

$resp = $baseRecaptcha
    ->withExpectedAction('homepage')
    ->withScoreThreshold(0.5)
    ->verify($gRecaptchaResponse, $remoteIp);

if ($resp->isSuccess()) {
    // Verified!
} else {
    $errors = $resp->getErrorCodes();
}
```

Each `with*()` method returns a cloned `ReCaptcha` instance without mutating
the original, making it safe to share a configured base instance in a dependency
injection container or persistent worker runtime:

- `withExpectedHostname(string $hostname)`: verifies that the returned hostname
  matches (case-insensitive). Required if "Domain/Package Name Validation" is
  disabled for your key. If you allow multiple hostnames, omit this method and
  check `$resp->getHostname()` against your allowlist after calling `verify()`.
- `withExpectedAction(string $action)`: verifies that the v3 action matches
  (compared case-insensitively with `strcasecmp()`). Action names may contain
  `[A-Za-z0-9/_]` and should identify a flow or page rather than a specific
  user.
- `withScoreThreshold(float $threshold)`: requires the v3 score (`0.0` to `1.0`)
  to be greater than or equal to `$threshold`.
- `withChallengeTimeout(int $timeoutSeconds)`: checks elapsed time since
  `challenge_ts` (the challenge load timestamp). Google already expires tokens
  after 2 minutes (`timeout-or-duplicate`), so use this method only to enforce
  a stricter window (`< 120` seconds).
- `withExpectedApkPackageName(string $apkPackageName)` (and mutable
  `setExpectedApkPackageName()`): verifies the Android APK package name.
  **Deprecated (SafetyNet only):** `apk_package_name` applies only to the
  discontinued SafetyNet reCAPTCHA Android API (shut down in Q3 2025) and is
  scheduled for removal in `3.0.0`. Android applications should migrate to
  [`google/cloud-recaptcha-enterprise`](https://github.com/googleapis/google-cloud-php-recaptcha-enterprise)
  with the Google Cloud reCAPTCHA Mobile SDK.

Mutable counterparts (`setExpectedHostname()`, `setExpectedAction()`,
`setScoreThreshold()`, and `setChallengeTimeout()`) remain supported for
single-use instances and mutate `$this` in place before returning it.

> [!NOTE]
> **Transport sharing across `with*()` clones:** Cloned `ReCaptcha` instances
> share the underlying `RequestMethod` instance so `CurlPost` can reuse
> connections in synchronous runtimes such as PHP-FPM. In concurrent coroutine
> or Fiber runtimes, inject a coroutine-safe `RequestMethod` implementation.

> [!NOTE]
> **Secret handling:** `#[\SensitiveParameter]` and `__debugInfo()` keep the
> secret key out of stack traces, `var_dump()`, and `print_r()` output.
> `serialize()` and `var_export()` still include the secret in plaintext to
> preserve `2.x` serialization compatibility, so avoid serializing `ReCaptcha`
> or `RequestParameters` instances to logs or untrusted storage.

### Reading the response

`verify()` always returns a `ReCaptcha\Response` object (it never throws on
network errors, invalid JSON, or failed verification checks). `Response`
implements `\JsonSerializable` and exposes the following methods:

| Method | Return type | Description |
| :--- | :--- | :--- |
| `isSuccess()` | `bool` | Whether upstream and local checks all passed |
| `getErrorCodes()` | `array<string>` | Upstream and local error codes |
| `hasErrorCode(string $errorCode)` | `bool` | Whether a specific error code is present |
| `getHostname()` | `string` | Hostname where the challenge was solved |
| `getChallengeTs()` | `string` | ISO-8601 timestamp of challenge load |
| `getScore()` | `?float` | Score (`0.0` to `1.0`) for v3 responses, or `null` |
| `getAction()` | `string` | Action name for v3 responses |
| `getApkPackageName()` | `string` | Android APK package name (deprecated; legacy SafetyNet only) |
| `toArray()` | `array` | Associative array representation (also returned by `jsonSerialize()`) |

Error code constants are defined on `ReCaptcha` for both library-generated
checks (for example `ReCaptcha::E_HOSTNAME_MISMATCH`) and official `siteverify`
API errors (`ReCaptcha::E_MISSING_INPUT_SECRET`,
`ReCaptcha::E_INVALID_INPUT_SECRET`, `ReCaptcha::E_MISSING_INPUT_RESPONSE`,
`ReCaptcha::E_INVALID_INPUT_RESPONSE`, `ReCaptcha::E_BAD_REQUEST`, and
`ReCaptcha::E_TIMEOUT_OR_DUPLICATE`), and can be tested with
`$resp->hasErrorCode(\ReCaptcha\ReCaptcha::E_HOSTNAME_MISMATCH)`.

### Service behavior and local testing notes

- **Over-quota fail-open (v3 / Essentials):** On keys without billing enabled,
  exceeding the 10,000 assessments/month free tier causes `siteverify` to fail
  open with `"success": true`, a static `"score": 0.9`, and an over-quota entry
  in the JSON `"error-codes"` field. `Response::fromJson()` preserves
  `"error-codes"` in `getErrorCodes()` even when `isSuccess()` is `true`, so
  inspect `getErrorCodes()` and monitor quota usage in Google Cloud Console.
- **Local development and test keys:** Register `localhost` on your key for
  local testing (or configure an allowlist in development). Official v2 test
  keys return `hostname: testkey.google.com`.
- **Internationalized domain names (IDNs):** `siteverify` returns hostnames in
  Punycode (ASCII), so pass the Punycode form to `withExpectedHostname()`.

### Alternate request methods

> [!NOTE]
> As of version 1.4.2, the default behavior has changed.

By default, the library uses [cURL](https://www.php.net/curl) via
[`RequestMethod\CurlPost`](./src/ReCaptcha/RequestMethod/CurlPost.php). If cURL
is not available, it falls back to
[`stream_context_create()`](https://www.php.net/stream_context_create) and
[`file_get_contents()`](https://www.php.net/file_get_contents) via
[`RequestMethod\Post`](./src/ReCaptcha/RequestMethod/Post.php).

You can also pass an explicit [`RequestMethod`](./src/ReCaptcha/RequestMethod.php)
instance as the second constructor argument:

```php
<?php
// Explicit cURL transport
$recaptcha = new \ReCaptcha\ReCaptcha($secret, new \ReCaptcha\RequestMethod\CurlPost());

// Explicit file_get_contents() stream transport
$recaptcha = new \ReCaptcha\ReCaptcha($secret, new \ReCaptcha\RequestMethod\Post());

// Explicit stream_socket_client() TLS socket transport
$recaptcha = new \ReCaptcha\ReCaptcha($secret, new \ReCaptcha\RequestMethod\SocketPost());
```

Each built-in `RequestMethod` accepts an optional custom verify URL (such as
`ReCaptcha::SITE_VERIFY_URL_ALTERNATIVE` when `www.google.com` is not
accessible) and an optional timeout in seconds (default `60`):

```php
<?php
$recaptcha = new \ReCaptcha\ReCaptcha(
    $secret,
    new \ReCaptcha\RequestMethod\CurlPost(\ReCaptcha\ReCaptcha::SITE_VERIFY_URL_ALTERNATIVE, 10)
);
```

- When using `ReCaptcha::SITE_VERIFY_URL_ALTERNATIVE`
  (`https://www.recaptcha.net/recaptcha/api/siteverify`), also load the
  client-side script from `https://www.recaptcha.net/recaptcha/api.js`.
- `CurlPost` enforces a total request timeout (`CURLOPT_TIMEOUT` and
  `CURLOPT_CONNECTTIMEOUT`), whereas PHP stream timeouts in `Post` and
  `SocketPost` act as per-read inactivity timeouts.

For more details on usage and structure, see [ARCHITECTURE](ARCHITECTURE.md).

### Examples

You can see examples of each reCAPTCHA type in [examples/](examples/). You can
run the examples locally by using the Composer script:

```sh
composer run-script serve-examples
```

This makes use of the built-in PHP dev server to host the examples at
http://localhost:8080/

These are also hosted on Google App Engine Standard environment at
https://recaptcha-demo.appspot.com/. This is configured by
[`app.yaml`](./app.yaml) which you can also use to [deploy to your own App Engine
project](https://cloud.google.com/appengine/docs/standard/php-gen2/runtime).

## Contributing

No one ever has enough engineers, so we're very happy to accept contributions
via Pull Requests. For details, see [CONTRIBUTING](CONTRIBUTING.md).

Local development requires PHP `>=8.4` and either Xdebug or PCOV (for code
coverage in `composer run test`). Install development dependencies with:

```bash
composer install
```

If you add new dependencies to the project, make sure you commit the lock file:

```bash
composer update
git add composer.json composer.lock
```

Before committing code, run all five CI quality gates locally:

```bash
composer validate --strict
composer audit
composer run lint
composer run phpstan
composer run test
```

Use `composer run lint-fix` to automatically fix code-style issues flagged by
`composer run lint`.
