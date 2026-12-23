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
class CurlPostTest extends TestCase
{
    public static $mockHttpCode;
    public static $getinfoCalled = false;

    protected function setUp(): void
    {
        self::$mockHttpCode = null;
        self::$getinfoCalled = false;
        if (!extension_loaded('curl')) {
            $this->markTestSkipped(
                'The cURL extension is not available.'
            );
        }
    }

    protected function tearDown(): void
    {
        self::$mockHttpCode = null;
        self::$getinfoCalled = false;
    }

    public function testSubmit()
    {
        $curl = $this->getMockBuilder(Curl::class)
            ->disableOriginalConstructor()
            ->getMock()
        ;
        $curl->expects($this->once())
            ->method('init')
            ->with(ReCaptcha::SITE_VERIFY_URL)
            ->willReturn(new \stdClass())
        ;
        $curl->expects($this->once())
            ->method('setoptArray')
            ->with(
                $this->isInstanceOf(\stdClass::class),
                [
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => 'secret=secret&response=response',
                    CURLOPT_HTTPHEADER => [
                        'Content-Type: application/x-www-form-urlencoded',
                    ],
                    CURLINFO_HEADER_OUT => false,
                    CURLOPT_HEADER => false,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_SSL_VERIFYHOST => 2,
                    CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2,
                    CURLOPT_CONNECTTIMEOUT => 60,
                    CURLOPT_TIMEOUT => 60,
                    CURLOPT_MAXFILESIZE => 65536,
                ]
            )
            ->willReturn(true)
        ;
        $curl->expects($this->once())
            ->method('exec')
            ->willReturn('RESPONSEBODY')
        ;

        $pc = new CurlPost($curl);
        $response = $pc->submit(new RequestParameters('secret', 'response'));
        $this->assertEquals('RESPONSEBODY', $response);
        $this->assertFalse(self::$getinfoCalled);
    }

    public function testOverrideSiteVerifyUrl()
    {
        $url = 'OVERRIDE';

        $curl = $this->getMockBuilder(Curl::class)
            ->disableOriginalConstructor()
            ->getMock()
        ;
        $curl->expects($this->once())
            ->method('init')
            ->with($url)
            ->willReturn(new \stdClass())
        ;
        $curl->expects($this->once())
            ->method('setoptArray')
            ->willReturn(true)
        ;
        $curl->expects($this->once())
            ->method('exec')
            ->willReturn('RESPONSEBODY')
        ;

        $pc = new CurlPost($curl, $url);
        $response = $pc->submit(new RequestParameters('secret', 'response'));
        $this->assertEquals('RESPONSEBODY', $response);
    }

    public function testConnectionFailureReturnsError()
    {
        $curl = $this->getMockBuilder(Curl::class)
            ->disableOriginalConstructor()
            ->getMock()
        ;
        $curl->expects($this->once())
            ->method('init')
            ->willReturn(new \stdClass())
        ;
        $curl->expects($this->once())
            ->method('setoptArray')
            ->willReturn(true)
        ;
        $curl->expects($this->once())
            ->method('exec')
            ->willReturn(false)
        ;

        $pc = new CurlPost($curl);
        $response = $pc->submit(new RequestParameters('secret', 'response'));
        $this->assertEquals('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
    }

    public function testInitFailureReturnsError()
    {
        $curl = $this->getMockBuilder(Curl::class)
            ->disableOriginalConstructor()
            ->getMock()
        ;
        $curl->expects($this->once())
            ->method('init')
            ->willReturn(false)
        ;
        $curl->expects($this->never())
            ->method('setoptArray')
        ;
        $curl->expects($this->never())
            ->method('exec')
        ;

        $pc = new CurlPost($curl);
        $response = $pc->submit(new RequestParameters('secret', 'response'));
        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
    }

    public function testSetoptArrayFailureReturnsError()
    {
        $curl = $this->getMockBuilder(Curl::class)
            ->disableOriginalConstructor()
            ->getMock()
        ;
        $curl->expects($this->once())
            ->method('init')
            ->willReturn(new \stdClass())
        ;
        $curl->expects($this->once())
            ->method('setoptArray')
            ->willReturn(false)
        ;
        $curl->expects($this->never())
            ->method('exec')
        ;

        $pc = new CurlPost($curl);
        $response = $pc->submit(new RequestParameters('secret', 'response'));
        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
    }

    public function testRealCurlHandleHttp200ReturnsBody()
    {
        $handle = \curl_init();
        $this->assertInstanceOf(\CurlHandle::class, $handle);
        self::$mockHttpCode = 200;

        $curl = $this->getMockBuilder(Curl::class)
            ->disableOriginalConstructor()
            ->getMock()
        ;
        $curl->expects($this->once())
            ->method('init')
            ->willReturn($handle)
        ;
        $curl->expects($this->once())
            ->method('setoptArray')
            ->willReturn(true)
        ;
        $curl->expects($this->once())
            ->method('exec')
            ->willReturn('RESPONSEBODY')
        ;

        $pc = new CurlPost($curl);
        $response = $pc->submit(new RequestParameters('secret', 'response'));
        $this->assertSame('RESPONSEBODY', $response);
        $this->assertTrue(self::$getinfoCalled);
    }

    #[DataProvider('provideBadHttpCodes')]
    public function testRealCurlHandleNon200ReturnsBadResponse($httpCode)
    {
        $handle = \curl_init();
        $this->assertInstanceOf(\CurlHandle::class, $handle);
        self::$mockHttpCode = $httpCode;

        $curl = $this->getMockBuilder(Curl::class)
            ->disableOriginalConstructor()
            ->getMock()
        ;
        $curl->expects($this->once())
            ->method('init')
            ->willReturn($handle)
        ;
        $curl->expects($this->once())
            ->method('setoptArray')
            ->willReturn(true)
        ;
        $curl->expects($this->once())
            ->method('exec')
            ->willReturn('RESPONSEBODY')
        ;

        $pc = new CurlPost($curl);
        $response = $pc->submit(new RequestParameters('secret', 'response'));
        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_BAD_RESPONSE.'"]}', $response);
        $this->assertTrue(self::$getinfoCalled);
    }

    public static function provideBadHttpCodes()
    {
        return [
            '500' => [500],
            '403' => [403],
            '302' => [302],
            '0' => [0],
        ];
    }
}

function curl_getinfo($handle, $option = null)
{
    CurlPostTest::$getinfoCalled = true;
    if (null !== CurlPostTest::$mockHttpCode) {
        return CurlPostTest::$mockHttpCode;
    }

    return \curl_getinfo($handle, $option);
}
