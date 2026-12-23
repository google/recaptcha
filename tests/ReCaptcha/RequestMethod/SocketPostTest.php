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
 * Mock stream_socket_client in the ReCaptcha\RequestMethod namespace.
 */
function stream_socket_client(string $address, int &$errno = 0, string &$errstr = '', ?float $timeout = null, int $flags = STREAM_CLIENT_CONNECT, mixed $context = null): false|\stdClass
{
    SocketPostGlobalState::$socketAddress = $address;
    SocketPostGlobalState::$socketTimeout = $timeout;
    SocketPostGlobalState::$socketFlags = $flags;
    if (is_resource($context)) {
        SocketPostGlobalState::$socketContextOptions = stream_context_get_options($context);
    }
    SocketPostGlobalState::warn('stream_socket_client');
    $errno = SocketPostGlobalState::$socketErrno;
    $errstr = SocketPostGlobalState::$socketErrstr;

    return SocketPostGlobalState::$socketConnectSuccess ? new \stdClass() : false;
}

/**
 * Mock fwrite in the ReCaptcha\RequestMethod namespace.
 */
function fwrite(\stdClass $handle, string $string, ?int $length = null): false|int
{
    SocketPostGlobalState::warn('fwrite');

    if (SocketPostGlobalState::$fwriteFails) {
        return false;
    }

    if (SocketPostGlobalState::$fwriteReturnsZero) {
        return 0;
    }

    if (null !== SocketPostGlobalState::$fwriteChunkSize) {
        $chunk = substr($string, 0, SocketPostGlobalState::$fwriteChunkSize);
        SocketPostGlobalState::$fwriteData .= $chunk;

        return strlen($chunk);
    }

    SocketPostGlobalState::$fwriteData .= $string;

    return strlen($string);
}

/**
 * Mock stream_get_contents in the ReCaptcha\RequestMethod namespace.
 */
function stream_get_contents(\stdClass $handle, ?int $length = null, int $offset = -1): false|string
{
    SocketPostGlobalState::$streamGetContentsLength = $length;
    SocketPostGlobalState::warn('stream_get_contents');

    if ([] === SocketPostGlobalState::$streamResponses) {
        return false;
    }

    $result = implode('', SocketPostGlobalState::$streamResponses);
    SocketPostGlobalState::$streamResponses = [];

    return $result;
}

/**
 * Mock stream_get_meta_data in the ReCaptcha\RequestMethod namespace.
 *
 * @return array{timed_out: bool}
 */
function stream_get_meta_data(\stdClass $handle): array
{
    return ['timed_out' => SocketPostGlobalState::$streamTimedOut];
}

/**
 * Mock stream_set_timeout in the ReCaptcha\RequestMethod namespace.
 */
function stream_set_timeout(\stdClass $handle, int $seconds, int $microseconds = 0): bool
{
    SocketPostGlobalState::$streamTimeoutSeconds = $seconds;

    return SocketPostGlobalState::$streamSetTimeoutSuccess;
}

/**
 * Mock fclose in the ReCaptcha\RequestMethod namespace.
 */
function fclose(\stdClass $handle): bool
{
    SocketPostGlobalState::$fcloseCalled = true;

    return true;
}

/**
 * @internal
 */
#[CoversClass(SocketPost::class)]
#[UsesClass(RequestParameters::class)]
class SocketPostTest extends TestCase
{
    protected function setUp(): void
    {
        SocketPostGlobalState::reset();
    }

    protected function tearDown(): void
    {
        SocketPostGlobalState::reset();
    }

    #[DataProvider('failureWarningProvider')]
    public function testFailureWarningDoesNotReachErrorHandler(string $function, bool $connects, bool $writeFails, string $expectedError): void
    {
        SocketPostGlobalState::$warningFrom = $function;
        SocketPostGlobalState::$socketConnectSuccess = $connects;
        SocketPostGlobalState::$fwriteFails = $writeFails;

        $reported = [];
        set_error_handler(static function (int $level, string $message) use (&$reported): bool {
            $reported[] = $message;

            return true;
        });

        try {
            $response = new SocketPost()->submit(new RequestParameters('secret', 'response'));
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $reported);
        $this->assertSame('{"success": false, "error-codes": ["'.$expectedError.'"]}', $response);
        $this->assertSame($connects, SocketPostGlobalState::$fcloseCalled);
    }

    /**
     * @return array<string, array{string, bool, bool, string}>
     */
    public static function failureWarningProvider(): array
    {
        return [
            'connect' => ['stream_socket_client', false, false, ReCaptcha::E_CONNECTION_FAILED],
            'write' => ['fwrite', true, true, ReCaptcha::E_CONNECTION_FAILED],
            'read' => ['stream_get_contents', true, false, ReCaptcha::E_BAD_RESPONSE],
        ];
    }

    public function testOtherErrorLevelsStillReachErrorHandler(): void
    {
        SocketPostGlobalState::$deprecationFrom = 'stream_get_contents';
        SocketPostGlobalState::$streamResponses = [
            "HTTP/1.0 200 OK\r\n",
            "\r\n",
            'RESPONSEBODY',
        ];

        $reported = [];
        set_error_handler(static function (int $level, string $message) use (&$reported): bool {
            $reported[] = [$level, $message];

            return true;
        });

        try {
            $response = new SocketPost()->submit(new RequestParameters('secret', 'response'));
        } finally {
            restore_error_handler();
        }

        $this->assertSame([[E_USER_DEPRECATED, 'stream_get_contents(): something is deprecated']], $reported);
        $this->assertSame('RESPONSEBODY', $response);
        $this->assertTrue(SocketPostGlobalState::$fcloseCalled);
    }

    public function testSubmit(): void
    {
        SocketPostGlobalState::$streamResponses = [
            "HTTP/1.0 200 OK\r\n",
            "Content-Type: application/json\r\n",
            "\r\n",
            'RESPONSEBODY',
        ];

        $sp = new SocketPost();
        $response = $sp->submit(new RequestParameters('secret', 'response'));

        $this->assertSame('tls://www.google.com:443', SocketPostGlobalState::$socketAddress);
        $this->assertSame(STREAM_CLIENT_CONNECT, SocketPostGlobalState::$socketFlags);
        $this->assertSame(60.0, SocketPostGlobalState::$socketTimeout);
        $this->assertSame(60, SocketPostGlobalState::$streamTimeoutSeconds);
        $this->assertSame(65536, SocketPostGlobalState::$streamGetContentsLength);

        $this->assertIsArray(SocketPostGlobalState::$socketContextOptions);
        $this->assertArrayHasKey('ssl', SocketPostGlobalState::$socketContextOptions);
        $this->assertSame(
            [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
                'SNI_enabled' => true,
                'crypto_method' => STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT,
            ],
            SocketPostGlobalState::$socketContextOptions['ssl']
        );

        $expectedBody = 'secret=secret&response=response';
        $expectedRequest = "POST /recaptcha/api/siteverify HTTP/1.0\r\n"
            ."Host: www.google.com\r\n"
            ."Content-Type: application/x-www-form-urlencoded\r\n"
            .'Content-Length: '.strlen($expectedBody)."\r\n"
            ."Connection: close\r\n\r\n"
            .$expectedBody;
        $this->assertSame($expectedRequest, SocketPostGlobalState::$fwriteData);
        $this->assertSame('RESPONSEBODY', $response);
        $this->assertTrue(SocketPostGlobalState::$fcloseCalled);
    }

    public function testCustomTimeout(): void
    {
        SocketPostGlobalState::$streamResponses = [
            "HTTP/1.0 200 OK\r\n",
            "Content-Type: application/json\r\n",
            "\r\n",
            'RESPONSEBODY',
        ];

        $sp = new SocketPost(null, 10);
        $response = $sp->submit(new RequestParameters('secret', 'response'));

        $this->assertSame(10.0, SocketPostGlobalState::$socketTimeout);
        $this->assertSame(10, SocketPostGlobalState::$streamTimeoutSeconds);
        $this->assertSame('RESPONSEBODY', $response);
        $this->assertTrue(SocketPostGlobalState::$fcloseCalled);
    }

    public function testOverrideSiteVerifyUrl(): void
    {
        SocketPostGlobalState::$streamResponses = [
            "HTTP/1.0 200 OK\r\n",
            "Content-Type: application/json\r\n",
            "\r\n",
            'RESPONSEBODY',
        ];

        $url = 'https://custom.recaptcha.net/recaptcha/api/siteverify';
        $sp = new SocketPost($url);
        $response = $sp->submit(new RequestParameters('secret', 'response'));

        $this->assertSame('tls://custom.recaptcha.net:443', SocketPostGlobalState::$socketAddress);
        $this->assertStringContainsString('POST /recaptcha/api/siteverify HTTP/1.0', SocketPostGlobalState::$fwriteData);
        $this->assertStringContainsString('secret=secret', SocketPostGlobalState::$fwriteData);
        $this->assertStringContainsString('response=response', SocketPostGlobalState::$fwriteData);
        $this->assertSame('RESPONSEBODY', $response);
        $this->assertTrue(SocketPostGlobalState::$fcloseCalled);
    }

    public function testPathlessHttpsUrlDefaultsPathToSlash(): void
    {
        SocketPostGlobalState::$streamResponses = [
            "HTTP/1.0 200 OK\r\n",
            "\r\n",
            'RESPONSEBODY',
        ];

        $sp = new SocketPost('https://custom.recaptcha.net');
        $response = $sp->submit(new RequestParameters('secret', 'response'));

        $this->assertSame('tls://custom.recaptcha.net:443', SocketPostGlobalState::$socketAddress);
        $this->assertStringStartsWith("POST / HTTP/1.0\r\n", SocketPostGlobalState::$fwriteData);
        $this->assertSame('RESPONSEBODY', $response);
        $this->assertTrue(SocketPostGlobalState::$fcloseCalled);
    }

    public function testPathlessHttpsUrlWithQueryStringDefaultsPathToSlash(): void
    {
        SocketPostGlobalState::$streamResponses = [
            "HTTP/1.0 200 OK\r\n",
            "\r\n",
            'RESPONSEBODY',
        ];

        $sp = new SocketPost('https://custom.recaptcha.net?foo=bar');
        $response = $sp->submit(new RequestParameters('secret', 'response'));

        $this->assertSame('tls://custom.recaptcha.net:443', SocketPostGlobalState::$socketAddress);
        $this->assertStringStartsWith("POST /?foo=bar HTTP/1.0\r\n", SocketPostGlobalState::$fwriteData);
        $this->assertSame('RESPONSEBODY', $response);
        $this->assertTrue(SocketPostGlobalState::$fcloseCalled);
    }

    public function testSubmitReturnsResponseWhenHttp11(): void
    {
        SocketPostGlobalState::$streamResponses = [
            "HTTP/1.1 200 OK\r\n",
            "Content-Type: application/json\r\n",
            "\r\n",
            'RESPONSEBODY',
        ];

        $sp = new SocketPost();
        $response = $sp->submit(new RequestParameters('secret', 'response'));

        $this->assertSame('RESPONSEBODY', $response);
        $this->assertTrue(SocketPostGlobalState::$fcloseCalled);
    }

    public function testStreamTimeoutFailureReturnsError(): void
    {
        SocketPostGlobalState::$streamSetTimeoutSuccess = false;
        $sp = new SocketPost();
        $response = $sp->submit(new RequestParameters('secret', 'response'));

        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
        $this->assertTrue(SocketPostGlobalState::$fcloseCalled);
    }

    public function testReadTimeoutReturnsConnectionFailed(): void
    {
        SocketPostGlobalState::$streamTimedOut = true;
        SocketPostGlobalState::$streamResponses = [
            "HTTP/1.0 200 OK\r\n",
        ];

        $sp = new SocketPost();
        $response = $sp->submit(new RequestParameters('secret', 'response'));

        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
        $this->assertTrue(SocketPostGlobalState::$fcloseCalled);
    }

    public function testConnectionFailureWithNonZeroErrnoReturnsError(): void
    {
        SocketPostGlobalState::$socketConnectSuccess = true;
        SocketPostGlobalState::$socketErrno = 1;
        SocketPostGlobalState::$socketErrstr = '';
        $sp = new SocketPost();
        $response = $sp->submit(new RequestParameters('secret', 'response'));

        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
        $this->assertTrue(SocketPostGlobalState::$fcloseCalled);
    }

    public function testConnectionFailureWithNonEmptyErrstrReturnsError(): void
    {
        SocketPostGlobalState::$socketConnectSuccess = true;
        SocketPostGlobalState::$socketErrno = 0;
        SocketPostGlobalState::$socketErrstr = 'Connection refused';
        $sp = new SocketPost();
        $response = $sp->submit(new RequestParameters('secret', 'response'));

        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
        $this->assertTrue(SocketPostGlobalState::$fcloseCalled);
    }

    public function testSubmitWithCustomPortAndQueryString(): void
    {
        SocketPostGlobalState::$streamResponses = [
            "HTTP/1.1 200\r\n",
            "Content-Type: application/json\r\n",
            "\r\n",
            'RESPONSEBODY',
        ];

        $sp = new SocketPost('https://custom.recaptcha.net:8443/recaptcha/api/siteverify?foo=bar');
        $response = $sp->submit(new RequestParameters('secret', 'response'));

        $this->assertSame('tls://custom.recaptcha.net:8443', SocketPostGlobalState::$socketAddress);
        $this->assertStringContainsString('POST /recaptcha/api/siteverify?foo=bar HTTP/1.0', SocketPostGlobalState::$fwriteData);
        $this->assertStringContainsString("Host: custom.recaptcha.net:8443\r\n", SocketPostGlobalState::$fwriteData);
        $this->assertStringEndsWith('secret=secret&response=response', SocketPostGlobalState::$fwriteData);
        $this->assertSame('RESPONSEBODY', $response);
        $this->assertTrue(SocketPostGlobalState::$fcloseCalled);
    }

    public function testSubmitWithIpv6Host(): void
    {
        SocketPostGlobalState::$streamResponses = [
            "HTTP/1.0 200 OK\r\n",
            "\r\n",
            'RESPONSEBODY',
        ];

        $sp = new SocketPost('https://[::1]/recaptcha/api/siteverify');
        $response = $sp->submit(new RequestParameters('secret', 'response'));

        $this->assertSame('tls://[::1]:443', SocketPostGlobalState::$socketAddress);
        $this->assertStringContainsString("Host: [::1]\r\n", SocketPostGlobalState::$fwriteData);
        $this->assertSame('RESPONSEBODY', $response);
        $this->assertTrue(SocketPostGlobalState::$fcloseCalled);
    }

    #[DataProvider('invalidUrlProvider')]
    public function testInvalidUrlReturnsError(string $url): void
    {
        $sp = new SocketPost($url);
        $response = $sp->submit(new RequestParameters('secret', 'response'));

        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
        $this->assertNull(SocketPostGlobalState::$socketAddress);
        $this->assertFalse(SocketPostGlobalState::$fcloseCalled);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidUrlProvider(): array
    {
        return [
            'non-https' => ['http://www.google.com/recaptcha/api/siteverify'],
            'malformed' => ['invalid_url'],
            'crlf' => ["https://example.com/path\r\nInjected: 1"],
            'nul' => ["https://example.com/path\0"],
            'space' => ['https://example.com/path with space'],
            'tab' => ["https://example.com/path\tfoo"],
            'del' => ["https://example.com/path\x7f"],
            'user' => ['https://user@example.com/path'],
            'user and pass' => ['https://user:pass@example.com/path'],
            'pass only' => ['https://:pass@example.com/path'],
            'port zero' => ['https://example.com:0/path'],
            'port too high' => ['https://example.com:65536/path'],
        ];
    }

    public function testUnserializingAClientStoredBy200UsesTheDefaultTimeout(): void
    {
        SocketPostGlobalState::$streamResponses = [
            "HTTP/1.0 200 OK\r\n",
            "\r\n",
            'RESPONSEBODY',
        ];

        // What serialize(new SocketPost()) produced on 2.0.0, where the class had no timeout property yet.
        $stored = "O:34:\"ReCaptcha\\RequestMethod\\SocketPost\":1:{s:49:\"\0ReCaptcha\\RequestMethod\\SocketPost\0siteVerifyUrl\";s:47:\"https://www.google.com/recaptcha/api/siteverify\";}";

        $restored = unserialize($stored);
        $this->assertInstanceOf(SocketPost::class, $restored);
        $this->assertSame('RESPONSEBODY', $restored->submit(new RequestParameters('secret', 'response')));

        $this->assertSame('tls://www.google.com:443', SocketPostGlobalState::$socketAddress);
        $this->assertSame(60.0, SocketPostGlobalState::$socketTimeout);
        $this->assertSame(60, SocketPostGlobalState::$streamTimeoutSeconds);
    }

    #[DataProvider('nonPositiveTimeoutProvider')]
    public function testNonPositiveTimeoutReturnsError(int $timeout): void
    {
        $sp = new SocketPost(null, $timeout);
        $response = $sp->submit(new RequestParameters('secret', 'response'));

        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
        $this->assertNull(SocketPostGlobalState::$socketAddress);
        $this->assertFalse(SocketPostGlobalState::$fcloseCalled);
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

    public function testMalformedResponseReturnsError(): void
    {
        SocketPostGlobalState::$streamResponses = [
            "HTTP/1.0 200 OK\r\n",
            "Content-Type: application/json\r\n",
        ];

        $sp = new SocketPost();
        $response = $sp->submit(new RequestParameters('secret', 'response'));

        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_BAD_RESPONSE.'"]}', $response);
        $this->assertTrue(SocketPostGlobalState::$fcloseCalled);
    }

    public function testMalformed200StatusReturnsError(): void
    {
        SocketPostGlobalState::$streamResponses = [
            "HTTP/1.0 200-foo\r\n",
            "\r\n",
            'RESPONSEBODY',
        ];

        $sp = new SocketPost();
        $response = $sp->submit(new RequestParameters('secret', 'response'));

        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_BAD_RESPONSE.'"]}', $response);
        $this->assertTrue(SocketPostGlobalState::$fcloseCalled);
    }

    public function testConnectionFailureReturnsError(): void
    {
        SocketPostGlobalState::$socketConnectSuccess = false;
        $sp = new SocketPost();
        $response = $sp->submit(new RequestParameters('secret', 'response'));

        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
        $this->assertFalse(SocketPostGlobalState::$fcloseCalled);
    }

    public function testBadResponseReturnsError(): void
    {
        SocketPostGlobalState::$streamResponses = [
            "HTTP/1.0 500 Internal Server Error\r\n",
            "\r\n",
            'FAIL',
        ];

        $sp = new SocketPost();
        $response = $sp->submit(new RequestParameters('secret', 'response'));

        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_BAD_RESPONSE.'"]}', $response);
        $this->assertTrue(SocketPostGlobalState::$fcloseCalled);
    }

    public function testStreamGetContentsReturnsFalse(): void
    {
        SocketPostGlobalState::$streamResponses = [];

        $sp = new SocketPost();
        $response = $sp->submit(new RequestParameters('secret', 'response'));

        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_BAD_RESPONSE.'"]}', $response);
        $this->assertTrue(SocketPostGlobalState::$fcloseCalled);
    }

    public function testBadResponseReturnsErrorWhenHttp11(): void
    {
        SocketPostGlobalState::$streamResponses = [
            "HTTP/1.1 500 Internal Server Error\r\n",
            "\r\n",
            'FAIL',
        ];

        $sp = new SocketPost();
        $response = $sp->submit(new RequestParameters('secret', 'response'));

        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_BAD_RESPONSE.'"]}', $response);
        $this->assertTrue(SocketPostGlobalState::$fcloseCalled);
    }

    public function testBadResponseReturnsErrorWhenHttp2(): void
    {
        SocketPostGlobalState::$streamResponses = [
            "HTTP/2.0 200 OK\r\n",
            "Content-Type: application/json\r\n",
            "\r\n",
            'RESPONSEBODY',
        ];

        $sp = new SocketPost();
        $response = $sp->submit(new RequestParameters('secret', 'response'));

        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_BAD_RESPONSE.'"]}', $response);
        $this->assertTrue(SocketPostGlobalState::$fcloseCalled);
    }

    public function testPartialSocketWritesCompleteFullRequest(): void
    {
        SocketPostGlobalState::$fwriteChunkSize = 16;
        SocketPostGlobalState::$streamResponses = [
            "HTTP/1.0 200 OK\r\n",
            "Content-Type: application/json\r\n",
            "\r\n",
            'RESPONSEBODY',
        ];

        $sp = new SocketPost();
        $response = $sp->submit(new RequestParameters('secret', 'response'));

        $this->assertStringContainsString('secret=secret&response=response', SocketPostGlobalState::$fwriteData);
        $this->assertSame('RESPONSEBODY', $response);
        $this->assertTrue(SocketPostGlobalState::$fcloseCalled);
    }

    public function testFwriteFailureClosesHandleAndReturnsError(): void
    {
        SocketPostGlobalState::$fwriteFails = true;

        $sp = new SocketPost();
        $response = $sp->submit(new RequestParameters('secret', 'response'));

        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
        $this->assertTrue(SocketPostGlobalState::$fcloseCalled);
    }

    public function testFwriteReturningZeroClosesHandleAndReturnsError(): void
    {
        SocketPostGlobalState::$fwriteReturnsZero = true;

        $sp = new SocketPost();
        $response = $sp->submit(new RequestParameters('secret', 'response'));

        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
        $this->assertTrue(SocketPostGlobalState::$fcloseCalled);
    }
}
