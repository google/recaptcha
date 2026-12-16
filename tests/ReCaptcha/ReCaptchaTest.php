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

namespace ReCaptcha;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Global state for mocking functions in the ReCaptcha namespace.
 */
class GlobalState
{
    public static ?bool $isCurlAvailable = null;
}

/**
 * Mock function_exists in the ReCaptcha namespace.
 */
function function_exists(string $function): bool
{
    if ('curl_version' === $function && !is_null(GlobalState::$isCurlAvailable)) {
        return GlobalState::$isCurlAvailable;
    }

    return \function_exists($function);
}

/**
 * @internal
 */
#[CoversClass(ReCaptcha::class)]
#[UsesClass(RequestMethod\CurlPost::class)]
#[UsesClass(RequestMethod\Post::class)]
#[UsesClass(RequestParameters::class)]
#[UsesClass(Response::class)]
class ReCaptchaTest extends TestCase
{
    protected function tearDown(): void
    {
        GlobalState::$isCurlAvailable = null;
    }

    #[DataProvider('invalidSecretProvider')]
    public function testExceptionThrownOnInvalidSecretType(mixed $invalid): void
    {
        $this->expectException(\TypeError::class);

        /** @phpstan-ignore argument.type */
        $rc = new ReCaptcha($invalid);
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    public static function invalidSecretProvider(): array
    {
        return [
            [null],
            [new \stdClass()],
            [[]],
            [0],
        ];
    }

    #[DataProvider('emptySecretProvider')]
    public function testExceptionThrownOnEmptySecret(mixed $emptySecret): void
    {
        $this->expectException(\RuntimeException::class);

        /** @phpstan-ignore argument.type */
        $rc = new ReCaptcha($emptySecret);
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    public static function emptySecretProvider(): array
    {
        return [
            [''],
        ];
    }

    public function testVerifyReturnsErrorOnMissingResponse(): void
    {
        $rc = new ReCaptcha('secret');
        $response = $rc->verify('');
        $this->assertFalse($response->isSuccess());
        $this->assertEquals([ReCaptcha::E_MISSING_INPUT_RESPONSE], $response->getErrorCodes());
    }

    public function testZeroAsStringIsValidSecret(): void
    {
        $rc = new ReCaptcha('0');
        $reflection = new \ReflectionClass($rc);
        $property = $reflection->getProperty('secret');
        $this->assertSame('0', $property->getValue($rc));
    }

    public function testDebugOutputDoesNotContainSecret(): void
    {
        $rc = new ReCaptcha('SITE-SECRET-VALUE', $this->getMockRequestMethod('{"success": true}'))
            ->setExpectedHostname('expected.example')
        ;

        ob_start();

        try {
            var_dump($rc);
        } finally {
            $dumped = (string) ob_get_clean();
        }

        foreach ([$dumped, print_r($rc, true)] as $output) {
            $this->assertStringNotContainsString('SITE-SECRET-VALUE', $output);
            $this->assertStringContainsString('SensitiveParameterValue', $output);
            $this->assertStringContainsString('expected.example', $output);
        }
    }

    public function testZeroAsStringIsValidResponse(): void
    {
        $method = $this->getMockRequestMethod('{"success": true}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->verify('0');
        $this->assertTrue($response->isSuccess());
    }

    public function testDefaultRequestMethodWithCurl(): void
    {
        GlobalState::$isCurlAvailable = true;
        $rc = new ReCaptcha('secret');
        $reflection = new \ReflectionClass($rc);
        $property = $reflection->getProperty('requestMethod');
        $requestMethod = $property->getValue($rc);

        $this->assertInstanceOf(RequestMethod\CurlPost::class, $requestMethod);
    }

    public function testDefaultRequestMethodWithoutCurl(): void
    {
        GlobalState::$isCurlAvailable = false;
        $rc = new ReCaptcha('secret');
        $reflection = new \ReflectionClass($rc);
        $property = $reflection->getProperty('requestMethod');
        $requestMethod = $property->getValue($rc);

        $this->assertInstanceOf(RequestMethod\Post::class, $requestMethod);
    }

    public function testVerifyReturnsResponse(): void
    {
        $method = $this->getMockRequestMethod('{"success": true}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->verify('response');
        $this->assertTrue($response->isSuccess());
    }

    public function testVerifyReturnsInitialResponseWithoutAdditionalChecks(): void
    {
        $method = $this->getMockRequestMethod('{"success": true}');
        $rc = new ReCaptcha('secret', $method);
        $initialResponse = $rc->verify('response');
        $this->assertEquals($initialResponse, $rc->verify('response'));
    }

    public function testVerifyHostnameMatch(): void
    {
        $method = $this->getMockRequestMethod('{"success": true, "hostname": "host.name"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setExpectedHostname('host.name')->verify('response');
        $this->assertTrue($response->isSuccess());
    }

    public function testVerifyHostnameMisMatch(): void
    {
        $method = $this->getMockRequestMethod('{"success": true, "hostname": "host.NOTname"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setExpectedHostname('host.name')->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertEquals([ReCaptcha::E_HOSTNAME_MISMATCH], $response->getErrorCodes());
    }

    public function testVerifyHostnameMatchCaseInsensitive(): void
    {
        $method = $this->getMockRequestMethod('{"success": true, "hostname": "host.name"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setExpectedHostname('HOST.NAME')->verify('response');
        $this->assertTrue($response->isSuccess());

        $method = $this->getMockRequestMethod('{"success": true, "hostname": "HOST.NAME"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setExpectedHostname('host.name')->verify('response');
        $this->assertTrue($response->isSuccess());
    }

    public function testVerifyApkPackageNameMatch(): void
    {
        $method = $this->getMockRequestMethod('{"success": true, "apk_package_name": "apk.name"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setExpectedApkPackageName('apk.name')->verify('response');
        $this->assertTrue($response->isSuccess());
    }

    public function testVerifyApkPackageNameMisMatch(): void
    {
        $method = $this->getMockRequestMethod('{"success": true, "apk_package_name": "apk.NOTname"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setExpectedApkPackageName('apk.name')->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertEquals([ReCaptcha::E_APK_PACKAGE_NAME_MISMATCH], $response->getErrorCodes());
    }

    public function testVerifyActionMatch(): void
    {
        $method = $this->getMockRequestMethod('{"success": true, "action": "action/name"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setExpectedAction('action/name')->verify('response');
        $this->assertTrue($response->isSuccess());
    }

    public function testVerifyActionMisMatch(): void
    {
        $method = $this->getMockRequestMethod('{"success": true, "action": "action/NOTname"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setExpectedAction('action/name')->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertEquals([ReCaptcha::E_ACTION_MISMATCH], $response->getErrorCodes());
    }

    public function testVerifyAboveThreshold(): void
    {
        $method = $this->getMockRequestMethod('{"success": true, "score": "0.9"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setScoreThreshold(0.5)->verify('response');
        $this->assertTrue($response->isSuccess());
    }

    public function testVerifyBelowThreshold(): void
    {
        $method = $this->getMockRequestMethod('{"success": true, "score": "0.1"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setScoreThreshold(0.5)->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertEquals([ReCaptcha::E_SCORE_THRESHOLD_NOT_MET], $response->getErrorCodes());
    }

    public function testVerifyWithinTimeout(): void
    {
        // Responses come back like 2018-07-31T13:48:41Z
        $challengeTs = date('Y-m-d\TH:i:s\Z', time());
        $method = $this->getMockRequestMethod('{"success": true, "challenge_ts": "'.$challengeTs.'"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setChallengeTimeout(1000)->verify('response');
        $this->assertTrue($response->isSuccess());
    }

    public function testVerifyOverTimeout(): void
    {
        // Responses come back like 2018-07-31T13:48:41Z
        $challengeTs = date('Y-m-d\TH:i:s\Z', time() - 600);
        $method = $this->getMockRequestMethod('{"success": true, "challenge_ts": "'.$challengeTs.'"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setChallengeTimeout(60)->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertEquals([ReCaptcha::E_CHALLENGE_TIMEOUT], $response->getErrorCodes());
    }

    public function testAlternativeSiteVerifyUrlConstant(): void
    {
        $constant = new \ReflectionClassConstant(ReCaptcha::class, 'SITE_VERIFY_URL_ALTERNATIVE');
        $this->assertSame('https://www.recaptcha.net/recaptcha/api/siteverify', $constant->getValue());
    }

    public function testVerifyWithInvalidChallengeTsAndTimeout(): void
    {
        $method = $this->getMockRequestMethod('{"success": true, "challenge_ts": "invalid-timestamp"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setChallengeTimeout(60)->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertEquals([ReCaptcha::E_CHALLENGE_TIMEOUT], $response->getErrorCodes());
    }

    public function testVerifyWithMissingChallengeTsAndTimeout(): void
    {
        $method = $this->getMockRequestMethod('{"success": true}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setChallengeTimeout(60)->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertEquals([ReCaptcha::E_CHALLENGE_TIMEOUT], $response->getErrorCodes());
    }

    public function testVerifyZeroThresholdFailsWhenScoreIsMissing(): void
    {
        $method = $this->getMockRequestMethod('{"success": true}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setScoreThreshold(0.0)->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertEquals([ReCaptcha::E_SCORE_THRESHOLD_NOT_MET], $response->getErrorCodes());

        $methodWithZeroScore = $this->getMockRequestMethod('{"success": true, "score": 0.0}');
        $rcWithZeroScore = new ReCaptcha('secret', $methodWithZeroScore);
        $responseWithZeroScore = $rcWithZeroScore->setScoreThreshold(0.0)->verify('response');
        $this->assertTrue($responseWithZeroScore->isSuccess());
    }

    public function testVerifyNanThresholdFails(): void
    {
        $method = $this->getMockRequestMethod('{"success": true, "score": 0.9}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setScoreThreshold(NAN)->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertSame([ReCaptcha::E_SCORE_THRESHOLD_NOT_MET], $response->getErrorCodes());
    }

    public function testVerifyNegativeChallengeTimeoutFails(): void
    {
        $challengeTs = date('Y-m-d\TH:i:s\Z', time());
        $method = $this->getMockRequestMethod('{"success": true, "challenge_ts": "'.$challengeTs.'"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setChallengeTimeout(-1)->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertSame([ReCaptcha::E_CHALLENGE_TIMEOUT], $response->getErrorCodes());
    }

    public function testImmutableWithMethodsDoNotMutateOriginalInstance(): void
    {
        $method = $this->getMockRequestMethod('{"success": true, "hostname": "other.host", "apk_package_name": "other.apk", "action": "other/action", "score": 0.2}');
        $base = new ReCaptcha('secret', $method);

        $withHostname = $base->withExpectedHostname('expected.host');
        $withApk = $base->withExpectedApkPackageName('expected.apk');
        $withAction = $base->withExpectedAction('expected/action');
        $withThreshold = $base->withScoreThreshold(0.8);
        $withTimeout = $base->withChallengeTimeout(60);

        $this->assertNotSame($base, $withHostname);
        $this->assertNotSame($base, $withApk);
        $this->assertNotSame($base, $withAction);
        $this->assertNotSame($base, $withThreshold);
        $this->assertNotSame($base, $withTimeout);

        // Original $base instance remains unmutated and passes verification
        $this->assertTrue($base->verify('response')->isSuccess());

        // Derived instances enforce their respective rules
        $this->assertEquals([ReCaptcha::E_HOSTNAME_MISMATCH], $withHostname->verify('response')->getErrorCodes());
        $this->assertEquals([ReCaptcha::E_APK_PACKAGE_NAME_MISMATCH], $withApk->verify('response')->getErrorCodes());
        $this->assertEquals([ReCaptcha::E_ACTION_MISMATCH], $withAction->verify('response')->getErrorCodes());
        $this->assertEquals([ReCaptcha::E_SCORE_THRESHOLD_NOT_MET], $withThreshold->verify('response')->getErrorCodes());
        $this->assertEquals([ReCaptcha::E_CHALLENGE_TIMEOUT], $withTimeout->verify('response')->getErrorCodes());
    }

    public function testVerifyMergesErrors(): void
    {
        $method = $this->getMockRequestMethod('{"success": false, "error-codes": ["initial-error"], "score": "0.1"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setScoreThreshold(0.5)->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertEquals(['initial-error', ReCaptcha::E_SCORE_THRESHOLD_NOT_MET], $response->getErrorCodes());
    }

    public function testStandaloneAutoloaderHandlesClassesCleanly(): void
    {
        require __DIR__.'/../../src/autoload.php';
        $autoloaders = spl_autoload_functions();
        $this->assertNotEmpty($autoloaders);

        $standaloneLoader = end($autoloaders);
        $this->assertIsCallable($standaloneLoader);

        try {
            // Non-ReCaptcha namespace exits early without error
            $standaloneLoader('NonExistentVendor\NonExistentClass');
            // Existing ReCaptcha src and test classes resolve cleanly via require_once
            $standaloneLoader(ReCaptcha::class);
            $standaloneLoader(self::class);
            // Non-existent ReCaptcha class completes without error
            $standaloneLoader('ReCaptcha\NonExistentClass');
            $this->assertTrue(class_exists(ReCaptcha::class, false));
        } finally {
            spl_autoload_unregister($standaloneLoader);
        }
    }

    private function getMockRequestMethod(string $responseJson): RequestMethod
    {
        $method = $this->createStub(RequestMethod::class);
        $method->method('submit')
            ->willReturn($responseJson)
        ;

        return $method;
    }
}
