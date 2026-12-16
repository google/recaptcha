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
     * @var null|array<int, string>
     */
    public static ?array $responseHeaders = ['HTTP/1.1 200 OK'];
    protected RequestParameters $parameters;
    protected int $runcount = 0;

    public function setUp(): void
    {
        $this->parameters = new RequestParameters('secret', 'response', 'remoteip', 'version');
        self::$responseHeaders = ['HTTP/1.1 200 OK'];
    }

    public function tearDown(): void
    {
        self::$assert = null;
        self::$responseHeaders = ['HTTP/1.1 200 OK'];
    }

    public function testHTTPContextOptions(): void
    {
        $req = new Post();
        self::$assert = [$this, 'httpContextOptionsCallback'];
        $req->submit($this->parameters);
        $this->assertEquals(1, $this->runcount, 'The assertion was ran');
    }

    public function testOverrideVerifyUrl(): void
    {
        $req = new Post('https://over.ride/some/path');
        self::$assert = [$this, 'overrideUrlOptions'];
        $req->submit($this->parameters);
        $this->assertEquals(1, $this->runcount, 'The assertion was ran');
    }

    public function testCustomTimeout(): void
    {
        $req = new Post(null, 10);
        self::$assert = [$this, 'customTimeoutOptionsCallback'];
        $req->submit($this->parameters);
        $this->assertEquals(1, $this->runcount, 'The assertion was ran');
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
        $this->assertEquals('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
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
        $this->assertEquals('{"success": false, "error-codes": ["'.ReCaptcha::E_BAD_RESPONSE.'"]}', $response);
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

    public function testNegativeTimeoutReturnsError(): void
    {
        $req = new Post(null, -1);
        $response = $req->submit($this->parameters);
        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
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
        $this->assertEquals('https://over.ride/some/path', $args[0]);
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
        $this->assertEquals('POST', $httpOptions['method']);

        $this->assertArrayHasKey('content', $httpOptions);
        $this->assertEquals($this->parameters->toQueryString(), $httpOptions['content']);

        $this->assertArrayHasKey('follow_location', $httpOptions);
        $this->assertSame(0, $httpOptions['follow_location']);

        $this->assertArrayHasKey('header', $httpOptions);

        /** @var string $header */
        $header = $httpOptions['header'];
        $this->assertStringContainsStringIgnoringCase('Content-type: application/x-www-form-urlencoded', $header);

        $this->assertArrayHasKey('timeout', $httpOptions);
        $this->assertEquals(60, $httpOptions['timeout']);
        $this->assertArrayHasKey('ignore_errors', $httpOptions);
        $this->assertTrue((bool) $httpOptions['ignore_errors']);

        $this->assertArrayHasKey('verify_peer', $sslOptions);
        $this->assertTrue((bool) $sslOptions['verify_peer']);
        $this->assertArrayHasKey('verify_peer_name', $sslOptions);
        $this->assertTrue((bool) $sslOptions['verify_peer_name']);
    }

    /**
     * @param array<int, mixed> $args
     */
    protected function assertCommonOptions(array $args): void
    {
        $this->assertCount(3, $args);

        /** @var string $url */
        $url = $args[0];
        $this->assertStringStartsWith('https://www.google.com/', $url);
        $this->assertFalse($args[1]);
        $this->assertTrue(is_resource($args[2]), 'The context options should be a resource');
    }
}

/**
 * @return null|array<int, string>
 */
function http_get_last_response_headers(): ?array
{
    return PostTest::$responseHeaders;
}

function file_get_contents(string $filename, bool $use_include_path = false, mixed $context = null, int $offset = 0, ?int $length = null): false|string
{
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
