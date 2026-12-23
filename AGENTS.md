# AGENTS.md - Contributor & Maintainer Guide for AI Agents

This file provides authoritative context, architectural invariants, branching policies, and verification requirements for AI coding agents and maintainers working on [`google/recaptcha`](https://github.com/google/recaptcha).

---

## 1. Project Identity & Core Constraints

- **Purpose**: Official PHP client library for verifying Google reCAPTCHA (`v2` Checkbox, `v2` Invisible, and `v3`) tokens against the legacy `siteverify` endpoint (`https://www.google.com/recaptcha/api/siteverify`).
- **Scope Boundary**: Google Cloud reCAPTCHA offers Essentials, Standard, and Enterprise tiers with a 10,000 assessments/month free tier. This library targets the `siteverify` API for existing and Cloud-migrated v2/v3 keys using their legacy secret key from Google Cloud Console. New integrations, Android mobile apps (SafetyNet was shut down in Q3 2025), and Google Cloud reCAPTCHA Enterprise features should use [`google/cloud-recaptcha-enterprise`](https://github.com/googleapis/google-cloud-php-recaptcha-enterprise) (`CreateAssessment`).
- **Zero Runtime Dependencies**:
  - `composer.json` `require` MUST only specify `"php": ">=8.4"` (and optional PHP extensions in `suggest` if ever needed). Never add third-party runtime packages to `require`.
  - The library MUST work both via Composer's PSR-4 autoloader (`vendor/autoload.php`) and via the standalone autoloader (`src/autoload.php`) for non-Composer installations.
- **Distribution Cleanliness**:
  - All development, CI, test, documentation, and agent configuration files MUST be listed with `export-ignore` in [`.gitattributes`](.gitattributes) so Composer `--prefer-dist` archives contain only runtime library files (`src/`, `composer.json`, `LICENSE`, `README.md`).

---

## 2. Branching Model & Semantic Versioning (`SemVer`)

### Active Branch
| Branch | Series | PHP Constraint | Type System & Mutability Contract |
| :--- | :--- | :--- | :--- |
| **`main`** | **`2.x`** (`2.4.x-dev`) | `>=8.4` | `declare(strict_types=1)` in all files, strict scalar/return type hints, `readonly` properties on `RequestParameters` and `Response`. |

### Backward Compatibility Enforcement (`roave/backward-compatibility-check`)
- Every push and pull request on `main` runs `roave/backward-compatibility-check` against the latest tagged release in `.github/workflows/php.yml`.
- **Allowed changes in minor/patch releases (`2.4.x`, `2.x.0`)**:
  - Updating the value of `ReCaptcha\ReCaptcha::VERSION` (explicitly allowlisted in [`.roave-backward-compatibility-check.xml`](.roave-backward-compatibility-check.xml)).
  - Internal implementation improvements that do not alter class hierarchies, public/protected method signatures, parameter types, return types, property types/visibility, or constant values.
  - Adding new optional parameters with default values or new public methods/constants (minor release `2.x.0`).
- **Breaking changes (require `3.0.0`)**:
  - Narrowing parameter types, widening return types, changing `readonly` modifiers, removing or renaming public/protected methods/properties/constants, or adding required methods to `ReCaptcha\RequestMethod`.

### Release Checklist
When preparing a new release (`X.Y.Z`):
1. Update `ReCaptcha::VERSION` (`public const VERSION = 'php_X.Y.Z';`) in [`src/ReCaptcha/ReCaptcha.php`](src/ReCaptcha/ReCaptcha.php).
2. Update `- Version: X.Y.Z` in [`README.md`](README.md).
3. If starting a new minor/major series, update `extra.branch-alias.dev-main` in [`composer.json`](composer.json), run `composer update --lock`, and update the series references in Section 2 of [`AGENTS.md`](AGENTS.md).
4. Run all quality gates (`composer validate --strict`, `composer audit --locked`, `composer run lint`, `composer run phpstan`, `composer run test`).
5. Tag `X.Y.Z` on the target branch and publish structured GitHub Release notes (`Overview`, `Breaking Changes` if major, `Bug Fixes` / `What's Changed`, `Compatibility & Upgrade Guide`, and `Full Changelog` compare link).

---

## 3. Architecture & Security Invariants

```
src/
├── autoload.php                       # Standalone PSR-4-equivalent autoloader
└── ReCaptcha/
    ├── ReCaptcha.php                  # Main client & fluent verification builder
    ├── RequestMethod.php              # Transport interface: submit(RequestParameters): string
    ├── RequestParameters.php          # Immutable (readonly) request payload value object
    ├── Response.php                   # Immutable (readonly) parsed siteverify response DTO
    └── RequestMethod/
        ├── CurlPost.php               # Default transport when ext-curl is available
        ├── Post.php                   # Fallback transport using file_get_contents() + stream context
        └── SocketPost.php             # Fallback transport using stream_socket_client('tls://...')
```

### Key Invariants
1. **No Exceptions on Network or Validation Failures**:
   - `ReCaptcha::__construct()` throws `\RuntimeException` if `$secret` is empty (`''`), and PHP throws `\TypeError` if invalid types are passed under `strict_types=1`.
   - `ReCaptcha::verify()` and `RequestMethod::submit()` **never throw** on network errors, malformed JSON, or failed verification checks. Instead, transports return synthetic JSON error payloads (`E_CONNECTION_FAILED`, `E_BAD_RESPONSE`), `Response::fromJson()` returns `E_INVALID_JSON` or `E_UNKNOWN_ERROR`, and `ReCaptcha::verify()` returns a `Response` with `isSuccess() === false` and populated `getErrorCodes()`.
2. **Secret Handling (`v2.1`-`v2.3`)**:
   - `ReCaptcha::__construct()` and `RequestParameters::__construct()` mark `$secret` with `#[\SensitiveParameter]`, and both classes implement `__debugInfo()` using `\SensitiveParameterValue` so `$secret` is kept out of stack traces, `var_dump()`, and `print_r()`.
   - `serialize()` and `var_export()` remain unchanged to preserve `2.x` serialization compatibility.
3. **Transport Security & Resource Management (`v2.1+`)**:
   - **TLS Verification**: Keep peer verification and TLS 1.2/1.3 enabled across all transports (`CURLOPT_SSL_VERIFYPEER => true`, `CURLOPT_SSL_VERIFYHOST => 2`, and `CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2` in `CurlPost`; `verify_peer => true`, `verify_peer_name => true`, `allow_self_signed => false`, and `STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT` in `Post` and `SocketPost` over `tls://`, with `SNI_enabled => true` in `SocketPost`).
   - **Redirect & URL Hardening**: `CurlPost` sets `CURLOPT_FOLLOWLOCATION => false` and `Post` sets `follow_location => 0` with `max_redirects => 1` so HTTP `307`/`308` redirects cannot forward the POST body carrying `$secret`. `SocketPost` requires an `https` scheme and rejects URLs containing control/whitespace bytes (`[\x00-\x20\x7f]`), userinfo (`user`/`pass`), or invalid ports outside `1..65535`.
   - **Error Handler Suppression**: `Post` and `SocketPost` wrap stream/socket operations in a scoped `set_error_handler()` (restored in `finally`) that suppresses only `E_WARNING | E_NOTICE` while forwarding other levels (such as deprecations) to any previous handler.
   - **Configurable Timeouts & Response Size Cap**: All 3 transports accept `int $timeout = 60` seconds, fail closed with `E_CONNECTION_FAILED` on non-positive timeouts (`<= 0`), and cap response bodies at 64 KiB (`MAX_RESPONSE_BYTES`). `CurlPost` enforces total `CURLOPT_TIMEOUT`/`CURLOPT_CONNECTTIMEOUT`; `Post` and `SocketPost` apply per-read stream timeouts (`SocketPost` checks `stream_get_meta_data($handle)['timed_out']`).
   - **HTTP 200 Status Validation**: All 3 transports verify an HTTP `200` status code and return synthetic `E_BAD_RESPONSE` JSON otherwise (`Post` clears stale headers with `http_clear_last_response_headers()` before each request).
   - **Resource Cleanup & Handle Reuse**:
     - `CurlPost` lazily initializes and reuses its `CurlHandle` across requests, resets `$handle = null` in `__clone()`, nulls `$handle` in `__serialize()` so instances remain serializable after a request, clears `CURLOPT_POSTFIELDS` in `finally`, and does **not** call `curl_close()` (`curl_close()` is a no-op since PHP 8.0 and deprecated in PHP 8.5; `CurlHandle` closes automatically when out of scope).
     - `SocketPost` calls `fclose($handle)` in `finally` on every exit path once `stream_socket_client('tls://...')` returns a valid handle (including when `stream_set_timeout()` or `fwrite()` fails).

---

## 4. Testing Architecture & Conventions

- **100% Code Coverage**:
  - The test suite in `tests/ReCaptcha/` maintains **100% statement and method coverage** across `src/ReCaptcha/`, enforced in CI by checking `build/logs/clover.xml` on every push and pull request. Any new code or branch in `src/` MUST have corresponding unit tests maintaining 100% coverage.
- **Strict PHPUnit 13 Metadata**:
  - [`phpunit.xml.dist`](phpunit.xml.dist) enables `failOnAllIssues="true"`, `displayDetailsOnAllIssues="true"`, `requireCoverageMetadata="true"`, `beStrictAboutCoverageMetadata="true"`, and `beStrictAboutOutputDuringTests="true"`.
  - Every test class MUST declare explicit `#[CoversClass(...)]` and `#[UsesClass(...)]` PHPUnit attributes (never `@coversNothing`).
- **Namespace-Scoped Function Mocking**:
  - Because `CurlPost`, `Post`, `SocketPost`, and `ReCaptcha` call unqualified PHP built-in functions (`function_exists`, `curl_init`, `curl_setopt_array`, `curl_exec`, `curl_getinfo`, `file_get_contents`, `http_clear_last_response_headers`, `http_get_last_response_headers`, `stream_socket_client`, `fwrite`, `stream_get_contents`, `stream_get_meta_data`, `stream_set_timeout`, `fclose`) from within the `ReCaptcha` or `ReCaptcha\RequestMethod` namespaces, tests intercept these calls by defining namespace-scoped functions backed by static state classes (`GlobalState`, `CurlPostGlobalState`, `PostTest::$assert`, `SocketPostGlobalState`). The `*GlobalState` helpers live in dedicated PSR-4 files under `tests/ReCaptcha/` and `tests/ReCaptcha/RequestMethod/`.
  - Always reset static mock state in `setUp()` or `tearDown()`.
  - In `src/`, do **not** prefix those mocked built-in functions with a leading backslash (`\curl_exec`, `\file_get_contents`, etc.), as doing so bypasses namespace lookup and breaks the unit test mocks.

---

## 5. Mandatory Quality Gates

Before creating a commit or opening a pull request, run all five checks locally and ensure zero errors or warnings:

```bash
# 1. Validate composer.json and composer.lock
composer validate --strict

# 2. Check for known security vulnerabilities in dependencies
composer audit --locked

# 3. Check code formatting and strict_types enforcement (PHP-CS-Fixer)
composer run lint
# (Use `composer run lint-fix` to automatically format files)

# 4. Run static analysis at max level + strict rules + PHPUnit rules (PHPStan)
composer run phpstan

# 5. Run unit tests with Xdebug coverage and strict PHPUnit 13 checks
composer run test
```

To manually test the interactive example pages locally:
```bash
composer run serve-examples
# Starts PHP built-in server at http://localhost:8080 serving examples/
```
