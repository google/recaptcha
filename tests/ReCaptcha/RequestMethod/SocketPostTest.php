<?php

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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReCaptcha\ReCaptcha;
use ReCaptcha\RequestParameters;

/**
 * @internal
 *
 * @coversNothing
 */
class SocketPostTest extends TestCase
{
    public static $mockStreamSocketClient;
    public static $mockStreamSetTimeout;
    public static $lastSocketAddress;
    public static $lastSocketContext;
    public static $lastTimeoutSeconds;
    public static $lastTimeoutMicroseconds;

    protected function tearDown(): void
    {
        self::$mockStreamSocketClient = null;
        self::$mockStreamSetTimeout = null;
        self::$lastSocketAddress = null;
        self::$lastSocketContext = null;
        self::$lastTimeoutSeconds = null;
        self::$lastTimeoutMicroseconds = null;
    }

    public function testSubmitSuccess()
    {
        $socket = $this->createMock(Socket::class);
        $socket->expects($this->once())
            ->method('fsockopen')
            ->willReturn(true)
        ;
        $socket->expects($this->once())
            ->method('fwrite')
        ;
        $socket->expects($this->once())
            ->method('fgets')
            ->willReturn("HTTP/1.0 200 OK\n\nRESPONSEBODY")
        ;
        $socket->expects($this->exactly(2))
            ->method('feof')
            ->willReturnOnConsecutiveCalls(false, true)
        ;
        $socket->expects($this->once())
            ->method('fclose')
            ->willReturn(true)
        ;

        $ps = new SocketPost($socket);
        $response = $ps->submit(new RequestParameters('secret', 'response', 'remoteip', 'version'));
        $this->assertEquals('RESPONSEBODY', $response);
    }

    public function testSubmitSuccessHttp11()
    {
        $socket = $this->createMock(Socket::class);
        $socket->expects($this->once())
            ->method('fsockopen')
            ->willReturn(true)
        ;
        $socket->expects($this->once())
            ->method('fwrite')
        ;
        $socket->expects($this->once())
            ->method('fgets')
            ->willReturn("HTTP/1.1 200 OK\n\nRESPONSEBODY")
        ;
        $socket->expects($this->exactly(2))
            ->method('feof')
            ->willReturnOnConsecutiveCalls(false, true)
        ;
        $socket->expects($this->once())
            ->method('fclose')
            ->willReturn(true)
        ;

        $ps = new SocketPost($socket);
        $response = $ps->submit(new RequestParameters('secret', 'response', 'remoteip', 'version'));
        $this->assertEquals('RESPONSEBODY', $response);
    }

    public function testOverrideSiteVerifyUrl()
    {
        $socket = $this->createMock(Socket::class);
        $socket->expects($this->once())
            ->method('fsockopen')
            ->with('ssl://over.ride', 443, 0, '', 30)
            ->willReturn(true)
        ;
        $socket->expects($this->once())
            ->method('fwrite')
            ->with($this->matchesRegularExpression('/^POST \/some\/path.*Host: over\.ride/s'))
        ;
        $socket->expects($this->once())
            ->method('fgets')
            ->willReturn("HTTP/1.0 200 OK\n\nRESPONSEBODY")
        ;
        $socket->expects($this->exactly(2))
            ->method('feof')
            ->willReturnOnConsecutiveCalls(false, true)
        ;
        $socket->expects($this->once())
            ->method('fclose')
            ->willReturn(true)
        ;

        $ps = new SocketPost($socket, 'https://over.ride/some/path');
        $response = $ps->submit(new RequestParameters('secret', 'response', 'remoteip', 'version'));
        $this->assertEquals('RESPONSEBODY', $response);
    }

    public function testCustomPortQueryAndExactRequestFraming()
    {
        $params = new RequestParameters('secret', 'response');
        $expectedBody = $params->toQueryString();
        $expectedRequest = "POST /some/path?foo=bar HTTP/1.0\r\n"
            ."Host: over.ride:8443\r\n"
            ."Content-Type: application/x-www-form-urlencoded\r\n"
            .'Content-Length: '.strlen($expectedBody)."\r\n"
            ."Connection: close\r\n\r\n"
            .$expectedBody;

        $socket = $this->createMock(Socket::class);
        $socket->expects($this->once())
            ->method('fsockopen')
            ->with('ssl://over.ride', 8443, 0, '', 30)
            ->willReturn(true)
        ;
        $socket->expects($this->once())
            ->method('fwrite')
            ->with($expectedRequest)
            ->willReturn(strlen($expectedRequest))
        ;
        $socket->expects($this->once())
            ->method('fgets')
            ->willReturn("HTTP/1.1 200\r\n\r\nRESPONSEBODY")
        ;
        $socket->expects($this->exactly(2))
            ->method('feof')
            ->willReturnOnConsecutiveCalls(false, true)
        ;
        $socket->expects($this->once())
            ->method('fclose')
            ->willReturn(true)
        ;

        $ps = new SocketPost($socket, 'https://over.ride:8443/some/path?foo=bar');
        $this->assertSame('RESPONSEBODY', $ps->submit($params));
    }

    public function testMissingPathDefaultsToSlash()
    {
        $socket = $this->createMock(Socket::class);
        $socket->expects($this->once())
            ->method('fsockopen')
            ->with('ssl://over.ride', 443, 0, '', 30)
            ->willReturn(true)
        ;
        $socket->expects($this->once())
            ->method('fwrite')
            ->with($this->stringStartsWith("POST / HTTP/1.0\r\nHost: over.ride\r\n"))
        ;
        $socket->expects($this->once())
            ->method('fgets')
            ->willReturn("HTTP/1.1 200 OK\r\n\r\nRESPONSEBODY")
        ;
        $socket->expects($this->exactly(2))
            ->method('feof')
            ->willReturnOnConsecutiveCalls(false, true)
        ;
        $socket->expects($this->once())
            ->method('fclose')
            ->willReturn(true)
        ;

        $ps = new SocketPost($socket, 'https://over.ride');
        $this->assertSame('RESPONSEBODY', $ps->submit(new RequestParameters('secret', 'response')));
    }

    #[DataProvider('provideInvalidUrls')]
    public function testInvalidUrlReturnsConnectionFailedWithoutConnecting($url)
    {
        $socket = $this->createMock(Socket::class);
        $socket->expects($this->never())
            ->method('fsockopen')
        ;

        $ps = new SocketPost($socket, $url);
        $response = $ps->submit(new RequestParameters('secret', 'response'));
        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
    }

    public static function provideInvalidUrls()
    {
        return [
            'plain http' => ['http://www.google.com/recaptcha/api/siteverify'],
            'crlf injection' => ["https://www.google.com/recaptcha\r\nX-Injected: 1"],
            'space in url' => ['https://www.google.com/recaptcha api'],
            'null byte' => ["https://www.google.com/recaptcha\x00"],
            'del char' => ["https://www.google.com/recaptcha\x7f"],
            'embedded user' => ['https://user@www.google.com/recaptcha/api/siteverify'],
            'embedded user and pass' => ['https://user:pass@www.google.com/recaptcha/api/siteverify'],
            'missing host' => ['https:///recaptcha/api/siteverify'],
            'port zero' => ['https://www.google.com:0/recaptcha/api/siteverify'],
            'malformed' => ['https://:443/path'],
        ];
    }

    public function testSubmitBadResponse()
    {
        $socket = $this->createMock(Socket::class);
        $socket->expects($this->once())
            ->method('fsockopen')
            ->willReturn(true)
        ;
        $socket->expects($this->once())
            ->method('fwrite')
        ;
        $socket->expects($this->once())
            ->method('fgets')
            ->willReturn('HTTP/1.0 500 NOPEn\nBOBBINS')
        ;
        $socket->expects($this->exactly(2))
            ->method('feof')
            ->willReturnOnConsecutiveCalls(false, true)
        ;
        $socket->expects($this->once())
            ->method('fclose')
            ->willReturn(true)
        ;

        $ps = new SocketPost($socket);
        $response = $ps->submit(new RequestParameters('secret', 'response', 'remoteip', 'version'));
        $this->assertEquals('{"success": false, "error-codes": ["'.ReCaptcha::E_BAD_RESPONSE.'"]}', $response);
    }

    #[DataProvider('provideMalformedResponses')]
    public function testMalformedResponseReturnsBadResponseWithoutWarning($rawResponse)
    {
        $socket = $this->createMock(Socket::class);
        $socket->expects($this->once())
            ->method('fsockopen')
            ->willReturn(true)
        ;
        $socket->expects($this->once())
            ->method('fwrite')
        ;
        $socket->expects($this->once())
            ->method('fgets')
            ->willReturn($rawResponse)
        ;
        $socket->expects($this->exactly(2))
            ->method('feof')
            ->willReturnOnConsecutiveCalls(false, true)
        ;
        $socket->expects($this->once())
            ->method('fclose')
            ->willReturn(true)
        ;

        $ps = new SocketPost($socket);
        $response = $ps->submit(new RequestParameters('secret', 'response'));
        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_BAD_RESPONSE.'"]}', $response);
    }

    public static function provideMalformedResponses()
    {
        return [
            'headers only without separator' => ['HTTP/1.1 200 OK'],
            'status 2000' => ["HTTP/1.1 2000 Weird\r\n\r\nBODY"],
            'status 200-foo' => ["HTTP/1.0 200-foo\r\n\r\nBODY"],
            'http 2' => ["HTTP/2.0 200 OK\r\n\r\nBODY"],
            'empty' => [''],
        ];
    }

    public function testBodyContainingBlankLinesIsPreserved()
    {
        $socket = $this->createMock(Socket::class);
        $socket->expects($this->once())
            ->method('fsockopen')
            ->willReturn(true)
        ;
        $socket->expects($this->once())
            ->method('fwrite')
        ;
        $socket->expects($this->once())
            ->method('fgets')
            ->willReturn("HTTP/1.1 200 OK\r\nContent-Type: application/json\r\n\r\nline1\r\n\r\nline2")
        ;
        $socket->expects($this->exactly(2))
            ->method('feof')
            ->willReturnOnConsecutiveCalls(false, true)
        ;
        $socket->expects($this->once())
            ->method('fclose')
            ->willReturn(true)
        ;

        $ps = new SocketPost($socket);
        $this->assertSame("line1\r\n\r\nline2", $ps->submit(new RequestParameters('secret', 'response')));
    }

    public function testConnectionFailureReturnsError()
    {
        $socket = $this->createMock(Socket::class);
        $socket->expects($this->once())
            ->method('fsockopen')
            ->willReturn(false)
        ;
        $socket->expects($this->never())
            ->method('fclose')
        ;
        $ps = new SocketPost($socket);
        $response = $ps->submit(new RequestParameters('secret', 'response', 'remoteip', 'version'));
        $this->assertEquals('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
    }

    public function testPartialFwriteLoopsUntilComplete()
    {
        $writtenData = '';
        $socket = $this->createMock(Socket::class);
        $socket->expects($this->once())
            ->method('fsockopen')
            ->willReturn(true)
        ;
        $socket->expects($this->atLeast(2))
            ->method('fwrite')
            ->willReturnCallback(static function ($chunk) use (&$writtenData) {
                $part = substr($chunk, 0, 16);
                $writtenData .= $part;

                return strlen($part);
            })
        ;
        $socket->expects($this->once())
            ->method('fgets')
            ->willReturn("HTTP/1.0 200 OK\r\n\r\nRESPONSEBODY")
        ;
        $socket->expects($this->exactly(2))
            ->method('feof')
            ->willReturnOnConsecutiveCalls(false, true)
        ;
        $socket->expects($this->once())
            ->method('fclose')
            ->willReturn(true)
        ;

        $ps = new SocketPost($socket);
        $this->assertSame('RESPONSEBODY', $ps->submit(new RequestParameters('secret', 'response')));
        $this->assertStringContainsString('secret=secret&response=response', $writtenData);
    }

    #[DataProvider('provideFwriteFailures')]
    public function testFwriteFailureClosesSocketAndReturnsConnectionFailed($failureReturn)
    {
        $socket = $this->createMock(Socket::class);
        $socket->expects($this->once())
            ->method('fsockopen')
            ->willReturn(true)
        ;
        $socket->expects($this->once())
            ->method('fwrite')
            ->willReturn($failureReturn)
        ;
        $socket->expects($this->once())
            ->method('fclose')
            ->willReturn(true)
        ;

        $ps = new SocketPost($socket);
        $response = $ps->submit(new RequestParameters('secret', 'response'));
        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
    }

    public static function provideFwriteFailures()
    {
        return [
            'false' => [false],
            'zero' => [0],
        ];
    }

    public function testFgetsFailureBeforeEofReturnsConnectionFailedAndClosesSocket()
    {
        $socket = $this->createMock(Socket::class);
        $socket->expects($this->once())
            ->method('fsockopen')
            ->willReturn(true)
        ;
        $socket->expects($this->once())
            ->method('fwrite')
        ;
        $socket->expects($this->once())
            ->method('fgets')
            ->willReturn(false)
        ;
        $socket->expects($this->exactly(2))
            ->method('feof')
            ->willReturn(false)
        ;
        $socket->expects($this->once())
            ->method('fclose')
            ->willReturn(true)
        ;

        $ps = new SocketPost($socket);
        $response = $ps->submit(new RequestParameters('secret', 'response'));
        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
    }

    public function testFgetsReturningFalseAtEofSucceeds()
    {
        $socket = $this->createMock(Socket::class);
        $socket->expects($this->once())
            ->method('fsockopen')
            ->willReturn(true)
        ;
        $socket->expects($this->once())
            ->method('fwrite')
        ;
        $socket->expects($this->exactly(2))
            ->method('fgets')
            ->willReturnOnConsecutiveCalls("HTTP/1.1 200 OK\r\n\r\nRESPONSEBODY", false)
        ;
        $socket->expects($this->exactly(3))
            ->method('feof')
            ->willReturnOnConsecutiveCalls(false, false, true)
        ;
        $socket->expects($this->once())
            ->method('fclose')
            ->willReturn(true)
        ;

        $ps = new SocketPost($socket);
        $this->assertSame('RESPONSEBODY', $ps->submit(new RequestParameters('secret', 'response')));
    }

    public function testResponseReadIsCappedAt64KiB()
    {
        $socket = $this->createMock(Socket::class);
        $socket->expects($this->once())
            ->method('fsockopen')
            ->willReturn(true)
        ;
        $socket->expects($this->once())
            ->method('fwrite')
        ;
        $calls = 0;
        $socket->method('feof')->willReturn(false);
        $socket->method('fgets')->willReturnCallback(static function ($length) use (&$calls) {
            ++$calls;
            if (1 === $calls) {
                return "HTTP/1.1 200 OK\r\n\r\n".str_repeat('a', 4000);
            }

            return str_repeat('b', max(1, $length - 1));
        });
        $socket->expects($this->once())
            ->method('fclose')
            ->willReturn(true)
        ;

        $ps = new SocketPost($socket);
        $body = $ps->submit(new RequestParameters('secret', 'response'));
        $this->assertSame(65536 - strlen("HTTP/1.1 200 OK\r\n\r\n"), strlen($body));
        $this->assertLessThanOrEqual(20, $calls);
    }

    public function testErrorHandlerSuppressesWarningsForwardsDeprecationsAndClosesSocket()
    {
        $forwarded = [];
        set_error_handler(static function ($level, $message) use (&$forwarded) {
            $forwarded[] = [$level, $message];

            return true;
        });

        try {
            $socket = $this->createMock(Socket::class);
            $socket->expects($this->once())
                ->method('fsockopen')
                ->willReturn(true)
            ;
            $socket->expects($this->once())
                ->method('fwrite')
                ->willReturnCallback(static function () {
                    // Emit native E_WARNING and E_USER_DEPRECATED
                    fopen('php://filter/invalid/resource=php://memory', 'r');
                    trigger_error('socket deprecation', E_USER_DEPRECATED);

                    return false;
                })
            ;
            $socket->expects($this->once())
                ->method('fclose')
                ->willReturn(true)
            ;

            $ps = new SocketPost($socket);
            $response = $ps->submit(new RequestParameters('secret', 'response'));
            $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
            $this->assertSame([[E_USER_DEPRECATED, 'socket deprecation']], $forwarded);
        } finally {
            restore_error_handler();
        }
    }

    public function testSocketWrapperUsesExplicitTlsContextAndStreamTimeout()
    {
        $mem = fopen('php://memory', 'r+');
        self::$mockStreamSocketClient = static function ($address, &$errno, &$errstr, $timeout, $flags, $context) use ($mem) {
            SocketPostTest::$lastSocketAddress = $address;
            SocketPostTest::$lastSocketContext = $context;
            $errno = 0;
            $errstr = '';

            return $mem;
        };
        self::$mockStreamSetTimeout = static function ($stream, $seconds, $microseconds = 0) {
            SocketPostTest::$lastTimeoutSeconds = $seconds;
            SocketPostTest::$lastTimeoutMicroseconds = $microseconds;

            return true;
        };

        $socket = new Socket();
        $errno = 0;
        $errstr = '';
        $handle = $socket->fsockopen('ssl://www.google.com', 443, $errno, $errstr, 30);

        $this->assertSame($mem, $handle);
        $this->assertSame('tls://www.google.com:443', self::$lastSocketAddress);
        $this->assertSame(30, self::$lastTimeoutSeconds);
        $this->assertSame(0, self::$lastTimeoutMicroseconds);

        $options = stream_context_get_options(self::$lastSocketContext);
        $this->assertArrayHasKey('ssl', $options);
        $this->assertTrue($options['ssl']['verify_peer']);
        $this->assertTrue($options['ssl']['verify_peer_name']);
        $this->assertFalse($options['ssl']['allow_self_signed']);
        $this->assertTrue($options['ssl']['SNI_enabled']);
        $this->assertSame(
            STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT,
            $options['ssl']['crypto_method']
        );

        $socket->fclose();
    }

    public function testSocketWrapperClosesHandleWhenStreamSetTimeoutFails()
    {
        $mem = fopen('php://memory', 'r+');
        self::$mockStreamSocketClient = static function ($address, &$errno, &$errstr) use ($mem) {
            $errno = 0;
            $errstr = '';

            return $mem;
        };
        self::$mockStreamSetTimeout = static function () {
            return false;
        };

        $socket = new Socket();
        $errno = 0;
        $errstr = '';
        $this->assertFalse($socket->fsockopen('ssl://www.google.com', 443, $errno, $errstr, 30));
        $this->assertFalse(is_resource($mem));
    }

    public function testSocketWrapperClosesHandleWhenErrnoNonZero()
    {
        $mem = fopen('php://memory', 'r+');
        self::$mockStreamSocketClient = static function ($address, &$errno, &$errstr) use ($mem) {
            $errno = 110;
            $errstr = 'Connection timed out';

            return $mem;
        };

        $socket = new Socket();
        $errno = 0;
        $errstr = '';
        $this->assertFalse($socket->fsockopen('ssl://www.google.com', 443, $errno, $errstr, 30));
        $this->assertFalse(is_resource($mem));
    }

    public function testSocketWrapperSkipsStreamSetTimeoutWhenTimeoutIsInfinite()
    {
        $mem = fopen('php://memory', 'r+');
        $setTimeoutCalled = false;
        self::$mockStreamSocketClient = static function ($address, &$errno, &$errstr) use ($mem) {
            $errno = 0;
            $errstr = '';

            return $mem;
        };
        self::$mockStreamSetTimeout = static function () use (&$setTimeoutCalled) {
            $setTimeoutCalled = true;

            return true;
        };

        $socket = new Socket();
        $errno = 0;
        $errstr = '';
        $this->assertSame($mem, $socket->fsockopen('ssl://www.google.com', 443, $errno, $errstr, INF));
        $this->assertFalse($setTimeoutCalled);

        $socket->fclose();
    }
}

function stream_socket_client($address, &$error_code = null, &$error_message = null, $timeout = null, $flags = STREAM_CLIENT_CONNECT, $context = null)
{
    if (null !== SocketPostTest::$mockStreamSocketClient) {
        return (SocketPostTest::$mockStreamSocketClient)($address, $error_code, $error_message, $timeout, $flags, $context);
    }

    return \stream_socket_client($address, $error_code, $error_message, $timeout, $flags, $context);
}

function stream_set_timeout($stream, $seconds, $microseconds = 0)
{
    if (null !== SocketPostTest::$mockStreamSetTimeout) {
        return (SocketPostTest::$mockStreamSetTimeout)($stream, $seconds, $microseconds);
    }

    return \stream_set_timeout($stream, $seconds, $microseconds);
}
