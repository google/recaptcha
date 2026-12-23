<?php

declare(strict_types=1);

/**
 * This is a PHP library that handles calling reCAPTCHA.
 *
 * BSD 3-Clause License
 *
 * @copyright (c) 2019, Google Inc.
 *
 * @see https://www.google.com/recaptcha
 * All rights reserved.
 *
 * Redistribution and use in source and binary forms, with or without
 * modification, are permitted provided that the following conditions are met:
 * 1. Redistributions of source code must retain the above copyright notice, this
 *    list of conditions and the following disclaimer.
 *
 * 2. Redistributions in binary form must reproduce the above copyright notice,
 *    this list of conditions and the following disclaimer in the documentation
 *    and/or other materials provided with the distribution.
 *
 * 3. Neither the name of the copyright holder nor the names of its
 *    contributors may be used to endorse or promote products derived from
 *    this software without specific prior written permission.
 *
 * THIS SOFTWARE IS PROVIDED BY THE COPYRIGHT HOLDERS AND CONTRIBUTORS "AS IS"
 * AND ANY EXPRESS OR IMPLIED WARRANTIES, INCLUDING, BUT NOT LIMITED TO, THE
 * IMPLIED WARRANTIES OF MERCHANTABILITY AND FITNESS FOR A PARTICULAR PURPOSE ARE
 * DISCLAIMED. IN NO EVENT SHALL THE COPYRIGHT HOLDER OR CONTRIBUTORS BE LIABLE
 * FOR ANY DIRECT, INDIRECT, INCIDENTAL, SPECIAL, EXEMPLARY, OR CONSEQUENTIAL
 * DAMAGES (INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF SUBSTITUTE GOODS OR
 * SERVICES; LOSS OF USE, DATA, OR PROFITS; OR BUSINESS INTERRUPTION) HOWEVER
 * CAUSED AND ON ANY THEORY OF LIABILITY, WHETHER IN CONTRACT, STRICT LIABILITY,
 * OR TORT (INCLUDING NEGLIGENCE OR OTHERWISE) ARISING IN ANY WAY OUT OF THE USE
 * OF THIS SOFTWARE, EVEN IF ADVISED OF THE POSSIBILITY OF SUCH DAMAGE.
 */

namespace ReCaptcha\RequestMethod;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReCaptcha\ReCaptcha;
use ReCaptcha\RequestParameters;

/**
 * @internal
 */
#[CoversClass(Post::class)]
#[UsesClass(RequestParameters::class)]
class PostTest extends TestCase
{
    /**
     * @var null|callable(array<int, mixed>): mixed
     */
    public static $assert;

    /**
     * Headers populated by the mocked file_get_contents() call.
     *
     * @var null|array<int, string>
     */
    public static ?array $responseHeaders = ['HTTP/1.1 200 OK'];

    /**
     * Simulated process-global last response headers read by http_get_last_response_headers().
     *
     * @var null|array<int, string>
     */
    public static ?array $lastResponseHeaders = null;

    public static int $clearHeadersCount = 0;
    public static bool $headersClearedBeforeRequest = false;
    protected RequestParameters $parameters;
    protected int $runcount = 0;

    protected function setUp(): void
    {
        $this->parameters = new RequestParameters('secret', 'response', 'remoteip', 'version');
        $this->runcount = 0;
        self::$assert = null;
        self::$responseHeaders = ['HTTP/1.1 200 OK'];
        self::$lastResponseHeaders = null;
        self::$clearHeadersCount = 0;
        self::$headersClearedBeforeRequest = false;
    }

    protected function tearDown(): void
    {
        self::$assert = null;
        self::$responseHeaders = ['HTTP/1.1 200 OK'];
        self::$lastResponseHeaders = null;
        self::$clearHeadersCount = 0;
        self::$headersClearedBeforeRequest = false;
    }

    public function testHTTPContextOptions(): void
    {
        $req = new Post();
        self::$assert = [$this, 'httpContextOptionsCallback'];
        $req->submit($this->parameters);
        $this->assertSame(1, $this->runcount, 'The assertion was ran');
        $this->assertSame(1, self::$clearHeadersCount);
        $this->assertTrue(self::$headersClearedBeforeRequest);
    }

    public function testOverrideVerifyUrl(): void
    {
        $req = new Post('https://over.ride/some/path');
        self::$assert = [$this, 'overrideUrlOptions'];
        $req->submit($this->parameters);
        $this->assertSame(1, $this->runcount, 'The assertion was ran');
    }

    public function testUnserializingAClientStoredBy200UsesTheDefaultTimeout(): void
    {
        // What serialize(new Post()) produced on 2.0.0, where the class had no timeout property yet.
        $stored = "O:28:\"ReCaptcha\\RequestMethod\\Post\":1:{s:43:\"\0ReCaptcha\\RequestMethod\\Post\0siteVerifyUrl\";s:47:\"https://www.google.com/recaptcha/api/siteverify\";}";

        $restored = unserialize($stored);
        $this->assertInstanceOf(Post::class, $restored);

        self::$assert = [$this, 'httpContextOptionsCallback'];
        $restored->submit($this->parameters);
        $this->assertSame(1, $this->runcount, 'The assertion was ran');
    }

    public function testCustomTimeout(): void
    {
        $req = new Post(null, 10);
        self::$assert = [$this, 'customTimeoutOptionsCallback'];
        $req->submit($this->parameters);
        $this->assertSame(1, $this->runcount, 'The assertion was ran');
    }

    /**
     * @param array<int, mixed> $args
     */
    public function customTimeoutOptionsCallback(array $args): void
    {
        ++$this->runcount;

        /** @var resource $context */
        $context = $args[2];
        $options = stream_context_get_options($context);

        /** @var array<string, mixed> $httpOptions */
        $httpOptions = $options['http'];
        $this->assertSame(10, $httpOptions['timeout']);
    }

    public function testConnectionFailureReturnsError(): void
    {
        $req = new Post('https://bad.connection/');
        self::$assert = [$this, 'connectionFailureResponse'];
        $response = $req->submit($this->parameters);
        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
    }

    public function testConnectionFailureWarningDoesNotReachErrorHandler(): void
    {
        $reported = [];
        set_error_handler(static function (int $level, string $message) use (&$reported): bool {
            $reported[] = $message;

            return true;
        });

        try {
            $req = new Post('https://bad.connection/');
            self::$assert = static function (): bool {
                // Raises a genuine E_WARNING, as file_get_contents() does when the request fails.
                fopen('php://invalid', 'r');

                return false;
            };
            $response = $req->submit($this->parameters);
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $reported);
        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
    }

    public function testOtherErrorLevelsStillReachErrorHandler(): void
    {
        $reported = [];
        set_error_handler(static function (int $level, string $message) use (&$reported): bool {
            $reported[] = [$level, $message];

            return true;
        });

        try {
            $req = new Post();
            self::$assert = static function (): string {
                trigger_error('something is deprecated', E_USER_DEPRECATED);

                return 'RESPONSEBODY';
            };
            $response = $req->submit($this->parameters);
        } finally {
            restore_error_handler();
        }

        $this->assertSame([[E_USER_DEPRECATED, 'something is deprecated']], $reported);
        $this->assertSame('RESPONSEBODY', $response);
    }

    public function testBadHttpStatusReturnsError(): void
    {
        $req = new Post();
        self::$responseHeaders = ['HTTP/1.1 502 Bad Gateway'];
        self::$assert = static fn (): string => '<html>Bad Gateway</html>';
        $response = $req->submit($this->parameters);
        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_BAD_RESPONSE.'"]}', $response);
    }

    public function testMalformed200StatusReturnsError(): void
    {
        $req = new Post();
        self::$responseHeaders = ['HTTP/1.1 200-foo'];
        self::$assert = static fn (): string => 'RESPONSEBODY';
        $response = $req->submit($this->parameters);
        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_BAD_RESPONSE.'"]}', $response);
    }

    public function testHttp2StatusReturnsResponse(): void
    {
        $req = new Post();
        self::$responseHeaders = ['HTTP/2 200'];
        self::$assert = static fn (): string => 'RESPONSEBODY';
        $response = $req->submit($this->parameters);
        $this->assertSame('RESPONSEBODY', $response);
    }

    public function testRedirectStatusReturnsError(): void
    {
        $req = new Post();
        self::$responseHeaders = [
            'HTTP/1.1 307 Temporary Redirect',
            'Location: https://elsewhere.example/recaptcha/api/siteverify',
        ];
        self::$assert = static fn (): string => '';
        $response = $req->submit($this->parameters);
        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_BAD_RESPONSE.'"]}', $response);
    }

    public function testMultipleStatusLinesUsesFinalStatus(): void
    {
        $req = new Post();
        self::$responseHeaders = [
            'HTTP/1.1 302 Found',
            'Location: https://www.google.com/recaptcha/api/siteverify',
            'HTTP/1.1 200 OK',
        ];
        self::$assert = static fn (): string => 'RESPONSEBODY';
        $response = $req->submit($this->parameters);
        $this->assertSame('RESPONSEBODY', $response);
    }

    public function testMissingResponseHeadersAllowsStreamWrapperResponse(): void
    {
        $req = new Post();
        self::$responseHeaders = null;
        self::$assert = static fn (): string => 'RESPONSEBODY';
        $response = $req->submit($this->parameters);
        $this->assertSame('RESPONSEBODY', $response);
    }

    public function testClearsStaleResponseHeadersBeforeRequest(): void
    {
        $req = new Post();
        self::$lastResponseHeaders = ['HTTP/1.1 500 Internal Server Error'];
        self::$responseHeaders = null;
        self::$assert = static fn (): string => 'RESPONSEBODY';
        $response = $req->submit($this->parameters);

        $this->assertSame('RESPONSEBODY', $response);
        $this->assertSame(1, self::$clearHeadersCount);
        $this->assertTrue(self::$headersClearedBeforeRequest);
    }

    #[DataProvider('nonPositiveTimeoutProvider')]
    public function testNonPositiveTimeoutReturnsError(int $timeout): void
    {
        $called = false;
        self::$assert = static function () use (&$called): bool {
            $called = true;

            return false;
        };

        $req = new Post(null, $timeout);
        $response = $req->submit($this->parameters);

        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
        $this->assertFalse($called);
        $this->assertSame(0, self::$clearHeadersCount);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function nonPositiveTimeoutProvider(): array
    {
        return [
            'negative' => [-1],
            'zero' => [0],
        ];
    }

    public function connectionFailureResponse(): bool
    {
        return false;
    }

    /**
     * @param array<int, mixed> $args
     */
    public function overrideUrlOptions(array $args): void
    {
        ++$this->runcount;
        $this->assertSame('https://over.ride/some/path', $args[0]);
    }

    /**
     * @param array<int, mixed> $args
     */
    public function httpContextOptionsCallback(array $args): void
    {
        ++$this->runcount;
        $this->assertCommonOptions($args);

        /** @var resource $context */
        $context = $args[2];
        $options = stream_context_get_options($context);
        $this->assertArrayHasKey('http', $options);
        $this->assertArrayHasKey('ssl', $options);

        /** @var array<string, mixed> $httpOptions */
        $httpOptions = $options['http'];

        /** @var array<string, mixed> $sslOptions */
        $sslOptions = $options['ssl'];

        $this->assertArrayHasKey('method', $httpOptions);
        $this->assertSame('POST', $httpOptions['method']);

        $this->assertArrayHasKey('content', $httpOptions);
        $this->assertSame($this->parameters->toQueryString(), $httpOptions['content']);

        $this->assertArrayHasKey('follow_location', $httpOptions);
        $this->assertSame(0, $httpOptions['follow_location']);

        $this->assertArrayHasKey('max_redirects', $httpOptions);
        $this->assertSame(1, $httpOptions['max_redirects']);

        $this->assertArrayHasKey('header', $httpOptions);
        $this->assertSame("Content-Type: application/x-www-form-urlencoded\r\n", $httpOptions['header']);

        $this->assertArrayHasKey('timeout', $httpOptions);
        $this->assertSame(60, $httpOptions['timeout']);
        $this->assertArrayHasKey('ignore_errors', $httpOptions);
        $this->assertTrue($httpOptions['ignore_errors']);

        $this->assertArrayHasKey('verify_peer', $sslOptions);
        $this->assertTrue($sslOptions['verify_peer']);
        $this->assertArrayHasKey('verify_peer_name', $sslOptions);
        $this->assertTrue($sslOptions['verify_peer_name']);
        $this->assertArrayHasKey('allow_self_signed', $sslOptions);
        $this->assertFalse($sslOptions['allow_self_signed']);
        $this->assertArrayHasKey('crypto_method', $sslOptions);
        $this->assertSame(STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT, $sslOptions['crypto_method']);
    }

    /**
     * @param array<int, mixed> $args
     */
    protected function assertCommonOptions(array $args): void
    {
        $this->assertCount(5, $args);
        $this->assertSame(ReCaptcha::SITE_VERIFY_URL, $args[0]);
        $this->assertFalse($args[1]);
        $this->assertTrue(is_resource($args[2]), 'The context options should be a resource');
        $this->assertSame(0, $args[3]);
        $this->assertSame(65536, $args[4]);
    }
}

function http_clear_last_response_headers(): void
{
    ++PostTest::$clearHeadersCount;
    PostTest::$lastResponseHeaders = null;
}

/**
 * @return null|array<int, string>
 */
function http_get_last_response_headers(): ?array
{
    return PostTest::$lastResponseHeaders;
}

function file_get_contents(string $filename, bool $use_include_path = false, mixed $context = null, int $offset = 0, ?int $length = null): false|string
{
    PostTest::$headersClearedBeforeRequest = null === PostTest::$lastResponseHeaders && PostTest::$clearHeadersCount > 0;
    PostTest::$lastResponseHeaders = PostTest::$responseHeaders;

    $args = func_get_args();
    if (null !== PostTest::$assert) {
        $assert = PostTest::$assert;
        $result = call_user_func($assert, $args);
        if (null === $result) {
            return '';
        }

        if (is_string($result)) {
            return $result;
        }

        if (false === $result) {
            return $result;
        }

        return false;
    }

    // Since we can't represent maxlen in userland...
    $result = call_user_func_array('\file_get_contents', $args);
    if (is_string($result)) {
        return $result;
    }

    if (false === $result) {
        return $result;
    }

    return false;
}
