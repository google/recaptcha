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
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReCaptcha\ReCaptcha;
use ReCaptcha\RequestParameters;

/**
 * Global state for mocking curl functions.
 */
class CurlPostGlobalState
{
    public static ?string $initUrl = null;
    public static int $initCount = 0;
    public static bool $initFails = false;

    /**
     * Hand out a genuine CurlHandle, which PHP refuses to serialize, instead of a stand-in object.
     */
    public static bool $initReturnsRealHandle = false;
    public static int $httpCode = 200;

    /**
     * @var null|array<int, mixed>
     */
    public static ?array $setoptArrayOptions = null;

    public static bool|string $execResponse = 'RESPONSEBODY';
}

/**
 * Mock curl_init in the ReCaptcha\RequestMethod namespace.
 */
function curl_init(?string $url = null): false|object
{
    ++CurlPostGlobalState::$initCount;
    CurlPostGlobalState::$initUrl = $url;

    if (CurlPostGlobalState::$initFails) {
        return false;
    }

    return CurlPostGlobalState::$initReturnsRealHandle ? \curl_init() : new \stdClass();
}

/**
 * Mock curl_setopt_array in the ReCaptcha\RequestMethod namespace.
 *
 * @param array<int, mixed> $options
 */
function curl_setopt_array(object $ch, array $options): bool
{
    CurlPostGlobalState::$setoptArrayOptions = $options;

    return true;
}

/**
 * Mock curl_exec in the ReCaptcha\RequestMethod namespace.
 */
function curl_exec(object $ch): bool|string
{
    return CurlPostGlobalState::$execResponse;
}

/**
 * Mock curl_getinfo in the ReCaptcha\RequestMethod namespace.
 */
function curl_getinfo(object $ch, ?int $option = null): mixed
{
    return CurlPostGlobalState::$httpCode;
}

/**
 * A subclass with private state of its own, one property sharing a name with a private property of CurlPost.
 */
class CurlPostWithOwnState extends CurlPost
{
    private int $timeout = 99;

    public function __construct(private string $label)
    {
        parent::__construct('https://over.ride/some/path', 10);
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getOwnTimeout(): int
    {
        return $this->timeout;
    }
}

/**
 * @internal
 */
#[CoversClass(CurlPost::class)]
#[UsesClass(RequestParameters::class)]
class CurlPostTest extends TestCase
{
    protected function setUp(): void
    {
        CurlPostGlobalState::$initUrl = null;
        CurlPostGlobalState::$initCount = 0;
        CurlPostGlobalState::$initFails = false;
        CurlPostGlobalState::$initReturnsRealHandle = false;
        CurlPostGlobalState::$httpCode = 200;
        CurlPostGlobalState::$setoptArrayOptions = null;
        CurlPostGlobalState::$execResponse = 'RESPONSEBODY';
    }

    public function testSubmit(): void
    {
        $pc = new CurlPost();
        $response = $pc->submit(new RequestParameters('secret', 'response'));

        $this->assertEquals(ReCaptcha::SITE_VERIFY_URL, CurlPostGlobalState::$initUrl);

        /** @var array<int, mixed> $options */
        $options = CurlPostGlobalState::$setoptArrayOptions;
        $this->assertTrue($options[CURLOPT_POST]);
        $this->assertTrue($options[CURLOPT_SSL_VERIFYPEER]);
        $this->assertSame(2, $options[CURLOPT_SSL_VERIFYHOST]);
        $this->assertSame(60, $options[CURLOPT_CONNECTTIMEOUT]);
        $this->assertSame(60, $options[CURLOPT_TIMEOUT]);
        $this->assertEquals('RESPONSEBODY', $response);
    }

    public function testHandleIsReusedAcrossMultipleSubmissions(): void
    {
        $pc = new CurlPost();
        $this->assertSame('RESPONSEBODY', $pc->submit(new RequestParameters('secret', 'response1')));
        $this->assertSame('RESPONSEBODY', $pc->submit(new RequestParameters('secret', 'response2')));
        $this->assertSame(1, CurlPostGlobalState::$initCount);
    }

    public function testCloneResetsHandle(): void
    {
        $pc = new CurlPost();
        $this->assertSame('RESPONSEBODY', $pc->submit(new RequestParameters('secret', 'response1')));

        $cloned = clone $pc;
        $this->assertSame('RESPONSEBODY', $cloned->submit(new RequestParameters('secret', 'response2')));
        $this->assertSame(2, CurlPostGlobalState::$initCount);
    }

    #[RequiresPhpExtension('curl')]
    public function testSerializingAfterARequestLeavesTheHandleOut(): void
    {
        CurlPostGlobalState::$initReturnsRealHandle = true;

        $pc = new CurlPost('https://over.ride/some/path', 10);
        $this->assertSame('RESPONSEBODY', $pc->submit(new RequestParameters('secret', 'response1')));

        $restored = unserialize(serialize($pc));
        $this->assertInstanceOf(CurlPost::class, $restored);

        $this->assertSame('RESPONSEBODY', $pc->submit(new RequestParameters('secret', 'response2')));
        $this->assertSame(1, CurlPostGlobalState::$initCount);

        CurlPostGlobalState::$initUrl = null;
        CurlPostGlobalState::$setoptArrayOptions = null;
        $this->assertSame('RESPONSEBODY', $restored->submit(new RequestParameters('secret', 'response3')));

        $this->assertSame(2, CurlPostGlobalState::$initCount);
        $this->assertSame('https://over.ride/some/path', CurlPostGlobalState::$initUrl);
        $this->assertIsArray(CurlPostGlobalState::$setoptArrayOptions);
        $this->assertSame(10, CurlPostGlobalState::$setoptArrayOptions[CURLOPT_TIMEOUT]);
    }

    #[RequiresPhpExtension('curl')]
    public function testSerializingASubclassKeepsItsPrivateProperties(): void
    {
        CurlPostGlobalState::$initReturnsRealHandle = true;

        $pc = new CurlPostWithOwnState('label');
        $this->assertSame('RESPONSEBODY', $pc->submit(new RequestParameters('secret', 'response1')));

        $restored = unserialize(serialize($pc));
        $this->assertInstanceOf(CurlPostWithOwnState::class, $restored);
        $this->assertSame('label', $restored->getLabel());
        $this->assertSame(99, $restored->getOwnTimeout());

        CurlPostGlobalState::$initUrl = null;
        CurlPostGlobalState::$setoptArrayOptions = null;
        $this->assertSame('RESPONSEBODY', $restored->submit(new RequestParameters('secret', 'response2')));

        $this->assertSame(2, CurlPostGlobalState::$initCount);
        $this->assertSame('https://over.ride/some/path', CurlPostGlobalState::$initUrl);
        $this->assertIsArray(CurlPostGlobalState::$setoptArrayOptions);
        $this->assertSame(10, CurlPostGlobalState::$setoptArrayOptions[CURLOPT_TIMEOUT]);
    }

    public function testUnserializingAClientStoredBy200UsesTheDefaultTimeout(): void
    {
        // What serialize(new CurlPost()) produced on 2.0.0, where the class had no timeout property yet.
        $stored = "O:32:\"ReCaptcha\\RequestMethod\\CurlPost\":1:{s:47:\"\0ReCaptcha\\RequestMethod\\CurlPost\0siteVerifyUrl\";s:47:\"https://www.google.com/recaptcha/api/siteverify\";}";

        $restored = unserialize($stored);
        $this->assertInstanceOf(CurlPost::class, $restored);
        $this->assertSame('RESPONSEBODY', $restored->submit(new RequestParameters('secret', 'response')));

        $this->assertSame(ReCaptcha::SITE_VERIFY_URL, CurlPostGlobalState::$initUrl);
        $this->assertIsArray(CurlPostGlobalState::$setoptArrayOptions);
        $this->assertSame(60, CurlPostGlobalState::$setoptArrayOptions[CURLOPT_TIMEOUT]);
    }

    public function testNegativeTimeoutReturnsError(): void
    {
        $pc = new CurlPost(null, -1);
        $response = $pc->submit(new RequestParameters('secret', 'response'));

        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
        $this->assertSame(0, CurlPostGlobalState::$initCount);
    }

    public function testCustomTimeout(): void
    {
        $pc = new CurlPost(null, 10);
        $response = $pc->submit(new RequestParameters('secret', 'response'));

        /** @var array<int, mixed> $options */
        $options = CurlPostGlobalState::$setoptArrayOptions;
        $this->assertSame(10, $options[CURLOPT_CONNECTTIMEOUT]);
        $this->assertSame(10, $options[CURLOPT_TIMEOUT]);
        $this->assertEquals('RESPONSEBODY', $response);
    }

    public function testOverrideSiteVerifyUrl(): void
    {
        $url = 'OVERRIDE';
        $pc = new CurlPost($url);
        $response = $pc->submit(new RequestParameters('secret', 'response'));

        $this->assertEquals($url, CurlPostGlobalState::$initUrl);
        $this->assertEquals('RESPONSEBODY', $response);
    }

    public function testCurlInitFailureReturnsError(): void
    {
        CurlPostGlobalState::$initFails = true;
        $pc = new CurlPost();
        $response = $pc->submit(new RequestParameters('secret', 'response'));

        $this->assertEquals('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
    }

    public function testConnectionFailureReturnsError(): void
    {
        CurlPostGlobalState::$execResponse = false;
        $pc = new CurlPost();
        $response = $pc->submit(new RequestParameters('secret', 'response'));

        $this->assertEquals('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
    }

    public function testBadHttpStatusReturnsError(): void
    {
        CurlPostGlobalState::$httpCode = 500;
        $pc = new CurlPost();
        $response = $pc->submit(new RequestParameters('secret', 'response'));

        $this->assertEquals('{"success": false, "error-codes": ["'.ReCaptcha::E_BAD_RESPONSE.'"]}', $response);
    }
}
