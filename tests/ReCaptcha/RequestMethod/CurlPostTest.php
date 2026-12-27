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
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReCaptcha\ReCaptcha;
use ReCaptcha\RequestParameters;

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

    $handle = CurlPostGlobalState::$initReturnsRealHandle ? \curl_init() : new \stdClass();
    if (false === $handle) {
        return false;
    }

    CurlPostGlobalState::$initHandles[] = $handle;

    return $handle;
}

/**
 * Mock curl_setopt_array in the ReCaptcha\RequestMethod namespace.
 *
 * @param array<int, mixed> $options
 */
function curl_setopt_array(object $ch, array $options): bool
{
    CurlPostGlobalState::$setoptCalls[] = [
        'handle' => $ch,
        'options' => $options,
    ];

    if (count(CurlPostGlobalState::$setoptCalls) === CurlPostGlobalState::$setoptFailOnCall) {
        return false;
    }

    return true;
}

/**
 * Mock curl_exec in the ReCaptcha\RequestMethod namespace.
 */
function curl_exec(object $ch): bool|string
{
    CurlPostGlobalState::$execHandle = $ch;

    return CurlPostGlobalState::$execResponse;
}

/**
 * Mock curl_getinfo in the ReCaptcha\RequestMethod namespace.
 */
function curl_getinfo(object $ch, ?int $option = null): mixed
{
    CurlPostGlobalState::$getinfoHandle = $ch;
    CurlPostGlobalState::$getinfoOption = $option;

    return CurlPostGlobalState::$httpCode;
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
        CurlPostGlobalState::reset();
    }

    protected function tearDown(): void
    {
        CurlPostGlobalState::reset();
    }

    public function testSubmit(): void
    {
        $pc = new CurlPost();
        $response = $pc->submit(new RequestParameters('secret', 'response'));

        $this->assertSame(ReCaptcha::SITE_VERIFY_URL, CurlPostGlobalState::$initUrl);
        $this->assertCount(1, CurlPostGlobalState::$initHandles);
        $handle = CurlPostGlobalState::$initHandles[0];

        $this->assertCount(3, CurlPostGlobalState::$setoptCalls);
        $this->assertSame($handle, CurlPostGlobalState::$setoptCalls[0]['handle']);
        $options = CurlPostGlobalState::$setoptCalls[0]['options'];
        $this->assertArrayHasKey(CURLOPT_XFERINFOFUNCTION, $options);
        unset($options[CURLOPT_XFERINFOFUNCTION]);
        $this->assertSame(
            [
                CURLOPT_POST => true,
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
                CURLOPT_NOPROGRESS => false,
            ],
            $options
        );

        $this->assertSame($handle, CurlPostGlobalState::$setoptCalls[1]['handle']);
        $this->assertSame(
            [CURLOPT_POSTFIELDS => 'secret=secret&response=response'],
            CurlPostGlobalState::$setoptCalls[1]['options']
        );

        $this->assertSame($handle, CurlPostGlobalState::$setoptCalls[2]['handle']);
        $this->assertSame(
            [CURLOPT_POSTFIELDS => ''],
            CurlPostGlobalState::$setoptCalls[2]['options']
        );

        $this->assertSame($handle, CurlPostGlobalState::$execHandle);
        $this->assertSame($handle, CurlPostGlobalState::$getinfoHandle);
        $this->assertSame(CURLINFO_RESPONSE_CODE, CurlPostGlobalState::$getinfoOption);
        $this->assertSame('RESPONSEBODY', $response);
    }

    public function testProgressCallbackAbortsOnceResponseExceedsLimit(): void
    {
        $pc = new CurlPost();
        $pc->submit(new RequestParameters('secret', 'response'));

        $callback = CurlPostGlobalState::$setoptCalls[0]['options'][CURLOPT_XFERINFOFUNCTION] ?? null;
        $this->assertIsCallable($callback);

        // The download total is 0 when the server does not announce a size. A non-zero return aborts the transfer.
        $handle = CurlPostGlobalState::$initHandles[0];
        $this->assertSame(0, $callback($handle, 0, 0, 0, 0));
        $this->assertSame(0, $callback($handle, 0, 65536, 0, 0));
        $this->assertSame(1, $callback($handle, 0, 65537, 0, 0));
    }

    public function testHandleIsReusedAcrossMultipleSubmissions(): void
    {
        $pc = new CurlPost();
        $this->assertSame('RESPONSEBODY', $pc->submit(new RequestParameters('secret', 'response1')));
        $this->assertSame('RESPONSEBODY', $pc->submit(new RequestParameters('secret', 'response2')));

        $this->assertSame(1, CurlPostGlobalState::$initCount);
        $this->assertCount(1, CurlPostGlobalState::$initHandles);
        $handle = CurlPostGlobalState::$initHandles[0];

        // Static options are only set once; subsequent requests set and clear CURLOPT_POSTFIELDS.
        $this->assertCount(5, CurlPostGlobalState::$setoptCalls);
        foreach (CurlPostGlobalState::$setoptCalls as $call) {
            $this->assertSame($handle, $call['handle']);
        }
        $this->assertSame([CURLOPT_POSTFIELDS => 'secret=secret&response=response1'], CurlPostGlobalState::$setoptCalls[1]['options']);
        $this->assertSame([CURLOPT_POSTFIELDS => ''], CurlPostGlobalState::$setoptCalls[2]['options']);
        $this->assertSame([CURLOPT_POSTFIELDS => 'secret=secret&response=response2'], CurlPostGlobalState::$setoptCalls[3]['options']);
        $this->assertSame([CURLOPT_POSTFIELDS => ''], CurlPostGlobalState::$setoptCalls[4]['options']);
        $this->assertSame($handle, CurlPostGlobalState::$execHandle);
        $this->assertSame($handle, CurlPostGlobalState::$getinfoHandle);
    }

    public function testCloneResetsHandle(): void
    {
        $pc = new CurlPost();
        $this->assertSame('RESPONSEBODY', $pc->submit(new RequestParameters('secret', 'response1')));

        $cloned = clone $pc;
        $this->assertSame('RESPONSEBODY', $cloned->submit(new RequestParameters('secret', 'response2')));

        $this->assertSame(2, CurlPostGlobalState::$initCount);
        $this->assertCount(2, CurlPostGlobalState::$initHandles);
        $this->assertNotSame(CurlPostGlobalState::$initHandles[0], CurlPostGlobalState::$initHandles[1]);
        $this->assertSame(CurlPostGlobalState::$initHandles[1], CurlPostGlobalState::$execHandle);
        $this->assertSame(CurlPostGlobalState::$initHandles[1], CurlPostGlobalState::$getinfoHandle);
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

        CurlPostGlobalState::clearRecordedCalls();
        $this->assertSame('RESPONSEBODY', $restored->submit(new RequestParameters('secret', 'response3')));

        $this->assertSame(2, CurlPostGlobalState::$initCount);
        $this->assertSame('https://over.ride/some/path', CurlPostGlobalState::$initUrl);
        $this->assertCount(3, CurlPostGlobalState::$setoptCalls);
        $this->assertSame(10, CurlPostGlobalState::$setoptCalls[0]['options'][CURLOPT_TIMEOUT]);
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

        CurlPostGlobalState::clearRecordedCalls();
        $this->assertSame('RESPONSEBODY', $restored->submit(new RequestParameters('secret', 'response2')));

        $this->assertSame(2, CurlPostGlobalState::$initCount);
        $this->assertSame('https://over.ride/some/path', CurlPostGlobalState::$initUrl);
        $this->assertCount(3, CurlPostGlobalState::$setoptCalls);
        $this->assertSame(10, CurlPostGlobalState::$setoptCalls[0]['options'][CURLOPT_TIMEOUT]);
    }

    public function testUnserializingAClientStoredBy200UsesTheDefaultTimeout(): void
    {
        // What serialize(new CurlPost()) produced on 2.0.0, where the class had no timeout property yet.
        $stored = "O:32:\"ReCaptcha\\RequestMethod\\CurlPost\":1:{s:47:\"\0ReCaptcha\\RequestMethod\\CurlPost\0siteVerifyUrl\";s:47:\"https://www.google.com/recaptcha/api/siteverify\";}";

        $restored = unserialize($stored);
        $this->assertInstanceOf(CurlPost::class, $restored);
        $this->assertSame('RESPONSEBODY', $restored->submit(new RequestParameters('secret', 'response')));

        $this->assertSame(ReCaptcha::SITE_VERIFY_URL, CurlPostGlobalState::$initUrl);
        $this->assertCount(3, CurlPostGlobalState::$setoptCalls);
        $this->assertSame(60, CurlPostGlobalState::$setoptCalls[0]['options'][CURLOPT_TIMEOUT]);
    }

    #[DataProvider('nonPositiveTimeoutProvider')]
    public function testNonPositiveTimeoutReturnsError(int $timeout): void
    {
        $pc = new CurlPost(null, $timeout);
        $response = $pc->submit(new RequestParameters('secret', 'response'));

        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
        $this->assertSame(0, CurlPostGlobalState::$initCount);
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

    public function testCustomTimeout(): void
    {
        $pc = new CurlPost(null, 10);
        $response = $pc->submit(new RequestParameters('secret', 'response'));

        $this->assertCount(3, CurlPostGlobalState::$setoptCalls);
        $options = CurlPostGlobalState::$setoptCalls[0]['options'];
        $this->assertSame(10, $options[CURLOPT_CONNECTTIMEOUT]);
        $this->assertSame(10, $options[CURLOPT_TIMEOUT]);
        $this->assertSame('RESPONSEBODY', $response);
    }

    public function testOverrideSiteVerifyUrl(): void
    {
        $url = 'OVERRIDE';
        $pc = new CurlPost($url);
        $response = $pc->submit(new RequestParameters('secret', 'response'));

        $this->assertSame($url, CurlPostGlobalState::$initUrl);
        $this->assertSame('RESPONSEBODY', $response);
    }

    public function testCurlInitFailureReturnsError(): void
    {
        CurlPostGlobalState::$initFails = true;
        $pc = new CurlPost();
        $response = $pc->submit(new RequestParameters('secret', 'response'));

        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
        $this->assertSame([], CurlPostGlobalState::$setoptCalls);
    }

    public function testStaticSetoptFailureReturnsErrorAndDoesNotCacheHandle(): void
    {
        CurlPostGlobalState::$setoptFailOnCall = 1;
        $pc = new CurlPost();
        $response = $pc->submit(new RequestParameters('secret', 'response1'));

        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
        $this->assertSame(1, CurlPostGlobalState::$initCount);
        $this->assertNull(CurlPostGlobalState::$execHandle);

        CurlPostGlobalState::$setoptFailOnCall = null;
        $this->assertSame('RESPONSEBODY', $pc->submit(new RequestParameters('secret', 'response2')));
        $this->assertSame(2, CurlPostGlobalState::$initCount);
    }

    public function testPostfieldsSetoptFailureReturnsErrorAndResetsHandle(): void
    {
        $pc = new CurlPost();
        $this->assertSame('RESPONSEBODY', $pc->submit(new RequestParameters('secret', 'response1')));
        $this->assertSame(1, CurlPostGlobalState::$initCount);

        CurlPostGlobalState::$setoptFailOnCall = 4;
        $response = $pc->submit(new RequestParameters('secret', 'response2'));
        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);

        CurlPostGlobalState::$setoptFailOnCall = null;
        $this->assertSame('RESPONSEBODY', $pc->submit(new RequestParameters('secret', 'response3')));
        $this->assertSame(2, CurlPostGlobalState::$initCount);
    }

    public function testCleanupSetoptFailureResetsHandle(): void
    {
        CurlPostGlobalState::$setoptFailOnCall = 3;
        $pc = new CurlPost();
        $this->assertSame('RESPONSEBODY', $pc->submit(new RequestParameters('secret', 'response1')));
        $this->assertSame(1, CurlPostGlobalState::$initCount);

        CurlPostGlobalState::$setoptFailOnCall = null;
        $this->assertSame('RESPONSEBODY', $pc->submit(new RequestParameters('secret', 'response2')));
        $this->assertSame(2, CurlPostGlobalState::$initCount);
    }

    public function testConnectionFailureReturnsError(): void
    {
        CurlPostGlobalState::$execResponse = false;
        $pc = new CurlPost();
        $response = $pc->submit(new RequestParameters('secret', 'response'));

        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}', $response);
        $this->assertCount(3, CurlPostGlobalState::$setoptCalls);
        $this->assertSame([CURLOPT_POSTFIELDS => ''], CurlPostGlobalState::$setoptCalls[2]['options']);
    }

    public function testBadHttpStatusReturnsError(): void
    {
        CurlPostGlobalState::$httpCode = 500;
        $pc = new CurlPost();
        $response = $pc->submit(new RequestParameters('secret', 'response'));

        $this->assertSame('{"success": false, "error-codes": ["'.ReCaptcha::E_BAD_RESPONSE.'"]}', $response);
        $this->assertSame(CURLINFO_RESPONSE_CODE, CurlPostGlobalState::$getinfoOption);
        $this->assertCount(3, CurlPostGlobalState::$setoptCalls);
        $this->assertSame([CURLOPT_POSTFIELDS => ''], CurlPostGlobalState::$setoptCalls[2]['options']);
    }
}
