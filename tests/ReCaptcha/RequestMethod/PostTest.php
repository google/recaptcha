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
class PostTest extends TestCase
{
    public static $assert;
    public static $responseHeaders = ['HTTP/1.1 200 OK'];
    public static $lastResponseHeaders;
    public static $clearHeadersCount = 0;
    public static $headersClearedBeforeRequest = false;
    protected $parameters;
    protected $runcount = 0;

    public function setUp(): void
    {
        $this->parameters = new RequestParameters('secret', 'response', 'remoteip', 'version');
        $this->runcount = 0;
        self::$assert = null;
        self::$responseHeaders = ['HTTP/1.1 200 OK'];
        self::$lastResponseHeaders = null;
        self::$clearHeadersCount = 0;
        self::$headersClearedBeforeRequest = false;
    }

    public function tearDown(): void
    {
        self::$assert = null;
        self::$responseHeaders = ['HTTP/1.1 200 OK'];
        self::$lastResponseHeaders = null;
        self::$clearHeadersCount = 0;
        self::$headersClearedBeforeRequest = false;
    }

    public function testHTTPContextOptions()
    {
        $req = new Post();
        self::$assert = [$this, 'httpContextOptionsCallback'];
        $req->submit($this->parameters);
        $this->assertEquals(1, $this->runcount, 'The assertion was ran');
        $this->assertSame(1, self::$clearHeadersCount);
        $this->assertTrue(self::$headersClearedBeforeRequest);
    }

    public function testSSLContextOptions()
    {
        $req = new Post();
        self::$assert = [$this, 'sslContextOptionsCallback'];
        $req->submit($this->parameters);
        $this->assertEquals(1, $this->runcount, 'The assertion was ran');
    }

    public function testOverrideVerifyUrl()
    {
        $req = new Post('https://over.ride/some/path');
        self::$assert = [$this, 'overrideUrlOptions'];
        $req->submit($this->parameters);
        $this->assertEquals(1, $this->runcount, 'The assertion was ran');
    }

    public function testConnectionFailureReturnsError()
    {
        $req = new Post('https://bad.connection/');
        self::$assert = [$this, 'connectionFailureResponse'];
        $response = $req->submit($this->parameters);
        $this->assertEquals('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
    }

    #[DataProvider('provideSuccessStatusLines')]
    public function testValidHttp200StatusReturnsBody($headers)
    {
        $req = new Post();
        self::$responseHeaders = $headers;
        self::$assert = static function () {
            return 'RESPONSEBODY';
        };
        $response = $req->submit($this->parameters);
        $this->assertSame('RESPONSEBODY', $response);
    }

    public static function provideSuccessStatusLines()
    {
        return [
            'HTTP/1.1 200 OK' => [['HTTP/1.1 200 OK']],
            'HTTP/1.1 200 no reason' => [['HTTP/1.1 200']],
            'HTTP/2 200' => [['HTTP/2 200']],
            '100 Continue then 200 OK' => [['HTTP/1.1 100 Continue', 'HTTP/1.1 200 OK']],
            'no response headers' => [null],
        ];
    }

    #[DataProvider('provideBadStatusLines')]
    public function testNon200HttpStatusReturnsBadResponse($headers)
    {
        $req = new Post();
        self::$responseHeaders = $headers;
        self::$assert = static function () {
            return 'RESPONSEBODY';
        };
        $response = $req->submit($this->parameters);
        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_BAD_RESPONSE.'"]}', $response);
    }

    public static function provideBadStatusLines()
    {
        return [
            '500' => [['HTTP/1.1 500 Internal Server Error']],
            '403' => [['HTTP/1.1 403 Forbidden']],
            '302 redirect' => [['HTTP/1.1 302 Found']],
            '2000 malformed' => [['HTTP/1.1 2000 Weird']],
            '200-foo malformed' => [['HTTP/1.1 200-foo']],
            '200 then 500' => [['HTTP/1.1 200 OK', 'HTTP/1.1 500 Internal Server Error']],
        ];
    }

    public function testClearsStaleResponseHeadersBeforeRequest()
    {
        $req = new Post();
        self::$lastResponseHeaders = ['HTTP/1.1 500 Internal Server Error'];
        self::$responseHeaders = null;
        self::$assert = static function () {
            return 'RESPONSEBODY';
        };
        $response = $req->submit($this->parameters);
        $this->assertSame('RESPONSEBODY', $response);
        $this->assertSame(1, self::$clearHeadersCount);
        $this->assertTrue(self::$headersClearedBeforeRequest);
    }

    public function testErrorHandlerSuppressesWarningsAndForwardsDeprecations()
    {
        $forwarded = [];
        set_error_handler(static function ($level, $message) use (&$forwarded) {
            $forwarded[] = [$level, $message];

            return true;
        });

        try {
            $req = new Post();
            self::$assert = static function () {
                trigger_error('simulated warning', E_USER_WARNING);
                // Emit native E_WARNING and E_USER_DEPRECATED
                fopen('php://filter/invalid/resource=php://memory', 'r');
                trigger_error('simulated deprecation', E_USER_DEPRECATED);

                return false;
            };
            $response = $req->submit($this->parameters);
            $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
            $this->assertSame([
                [E_USER_WARNING, 'simulated warning'],
                [E_USER_DEPRECATED, 'simulated deprecation'],
            ], $forwarded);
        } finally {
            restore_error_handler();
        }
    }

    public function connectionFailureResponse()
    {
        return false;
    }

    public function overrideUrlOptions(array $args)
    {
        ++$this->runcount;
        $this->assertEquals('https://over.ride/some/path', $args[0]);
    }

    public function httpContextOptionsCallback(array $args)
    {
        ++$this->runcount;
        $this->assertCommonOptions($args);

        $options = stream_context_get_options($args[2]);
        $this->assertArrayHasKey('http', $options);

        $this->assertArrayHasKey('method', $options['http']);
        $this->assertEquals('POST', $options['http']['method']);

        $this->assertArrayHasKey('content', $options['http']);
        $this->assertEquals($this->parameters->toQueryString(), $options['http']['content']);

        $this->assertArrayHasKey('header', $options['http']);
        $this->assertSame("Content-Type: application/x-www-form-urlencoded\r\n", $options['http']['header']);

        $this->assertArrayHasKey('follow_location', $options['http']);
        $this->assertSame(0, $options['http']['follow_location']);

        $this->assertArrayHasKey('max_redirects', $options['http']);
        $this->assertSame(1, $options['http']['max_redirects']);

        $this->assertArrayHasKey('timeout', $options['http']);
        $this->assertSame(60, $options['http']['timeout']);

        $this->assertArrayHasKey('ignore_errors', $options['http']);
        $this->assertTrue($options['http']['ignore_errors']);
    }

    public function sslContextOptionsCallback(array $args)
    {
        ++$this->runcount;
        $this->assertCommonOptions($args);

        $options = stream_context_get_options($args[2]);
        $this->assertArrayHasKey('ssl', $options);
        $this->assertArrayHasKey('verify_peer', $options['ssl']);
        $this->assertTrue($options['ssl']['verify_peer']);
        $this->assertArrayHasKey('verify_peer_name', $options['ssl']);
        $this->assertTrue($options['ssl']['verify_peer_name']);
        $this->assertArrayHasKey('allow_self_signed', $options['ssl']);
        $this->assertFalse($options['ssl']['allow_self_signed']);
        $this->assertArrayHasKey('crypto_method', $options['ssl']);
        $this->assertSame(STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT, $options['ssl']['crypto_method']);
    }

    protected function assertCommonOptions(array $args)
    {
        $this->assertCount(5, $args);
        $this->assertStringStartsWith('https://www.google.com/', $args[0]);
        $this->assertFalse($args[1]);
        $this->assertTrue(is_resource($args[2]), 'The context options should be a resource');
        $this->assertSame(0, $args[3]);
        $this->assertSame(65536, $args[4]);
    }
}

function http_clear_last_response_headers()
{
    ++PostTest::$clearHeadersCount;
    PostTest::$lastResponseHeaders = null;
}

function http_get_last_response_headers()
{
    return PostTest::$lastResponseHeaders;
}

function file_get_contents()
{
    PostTest::$headersClearedBeforeRequest = null === PostTest::$lastResponseHeaders && PostTest::$clearHeadersCount > 0;
    PostTest::$lastResponseHeaders = PostTest::$responseHeaders;

    if (PostTest::$assert) {
        return call_user_func(PostTest::$assert, func_get_args());
    }

    // Since we can't represent maxlen in userland...
    return call_user_func_array('file_get_contents', func_get_args());
}
