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
 * Mock function_exists in the ReCaptcha namespace.
 */
function function_exists(string $function): bool
{
    if (array_key_exists($function, GlobalState::$functionExistsOverrides)) {
        return GlobalState::$functionExistsOverrides[$function];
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
    protected function setUp(): void
    {
        GlobalState::reset();
    }

    protected function tearDown(): void
    {
        GlobalState::reset();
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
        $method = $this->createMock(RequestMethod::class);
        $method->expects($this->never())
            ->method('submit')
        ;

        $rc = new ReCaptcha('secret', $method);
        $response = $rc->verify('');
        $this->assertFalse($response->isSuccess());
        $this->assertSame([ReCaptcha::E_MISSING_INPUT_RESPONSE], $response->getErrorCodes());
    }

    public function testVerifyPassesExactRequestParametersWithoutRemoteIp(): void
    {
        $method = $this->createMock(RequestMethod::class);
        $method->expects($this->once())
            ->method('submit')
            ->willReturnCallback(function (RequestParameters $params): string {
                $this->assertSame(
                    [
                        'secret' => 'site-secret',
                        'response' => 'user-token',
                        'version' => ReCaptcha::VERSION,
                    ],
                    $params->toArray()
                );

                return '{"success": true}';
            })
        ;

        $rc = new ReCaptcha('site-secret', $method);
        $response = $rc->verify('user-token');
        $this->assertTrue($response->isSuccess());
    }

    public function testVerifyPassesExactRequestParametersWithRemoteIp(): void
    {
        $method = $this->createMock(RequestMethod::class);
        $method->expects($this->once())
            ->method('submit')
            ->willReturnCallback(function (RequestParameters $params): string {
                $this->assertSame(
                    [
                        'secret' => 'site-secret',
                        'response' => 'user-token',
                        'remoteip' => '203.0.113.10',
                        'version' => ReCaptcha::VERSION,
                    ],
                    $params->toArray()
                );

                return '{"success": true}';
            })
        ;

        $rc = new ReCaptcha('site-secret', $method);
        $response = $rc->verify('user-token', '203.0.113.10');
        $this->assertTrue($response->isSuccess());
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
        GlobalState::$functionExistsOverrides = [
            'curl_version' => true,
            'curl_init' => true,
            'curl_setopt_array' => true,
            'curl_exec' => true,
            'curl_getinfo' => true,
        ];
        $rc = new ReCaptcha('secret');
        $reflection = new \ReflectionClass($rc);
        $property = $reflection->getProperty('requestMethod');
        $requestMethod = $property->getValue($rc);

        $this->assertInstanceOf(RequestMethod\CurlPost::class, $requestMethod);
    }

    #[DataProvider('disabledCurlFunctionProvider')]
    public function testDefaultRequestMethodWithoutCurl(string $disabledFunction): void
    {
        GlobalState::$functionExistsOverrides = [
            'curl_version' => true,
            'curl_init' => true,
            'curl_setopt_array' => true,
            'curl_exec' => true,
            'curl_getinfo' => true,
        ];
        GlobalState::$functionExistsOverrides[$disabledFunction] = false;

        $rc = new ReCaptcha('secret');
        $reflection = new \ReflectionClass($rc);
        $property = $reflection->getProperty('requestMethod');
        $requestMethod = $property->getValue($rc);

        $this->assertInstanceOf(RequestMethod\Post::class, $requestMethod);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function disabledCurlFunctionProvider(): array
    {
        return [
            'curl_version' => ['curl_version'],
            'curl_init' => ['curl_init'],
            'curl_setopt_array' => ['curl_setopt_array'],
            'curl_exec' => ['curl_exec'],
            'curl_getinfo' => ['curl_getinfo'],
        ];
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
        $this->assertSame($initialResponse->toArray(), $rc->verify('response')->toArray());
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
        $this->assertSame([ReCaptcha::E_HOSTNAME_MISMATCH], $response->getErrorCodes());
    }

    public function testVerifyEmptyExpectedHostnameFails(): void
    {
        $methodWithoutHostname = $this->getMockRequestMethod('{"success": true}');
        $response = new ReCaptcha('secret', $methodWithoutHostname)->setExpectedHostname('')->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertSame([ReCaptcha::E_HOSTNAME_MISMATCH], $response->getErrorCodes());

        $methodWithHostname = $this->getMockRequestMethod('{"success": true, "hostname": "host.name"}');
        $response = new ReCaptcha('secret', $methodWithHostname)->setExpectedHostname('')->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertSame([ReCaptcha::E_HOSTNAME_MISMATCH], $response->getErrorCodes());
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
        $this->assertSame([ReCaptcha::E_APK_PACKAGE_NAME_MISMATCH], $response->getErrorCodes());
    }

    public function testVerifyEmptyExpectedApkPackageNameFails(): void
    {
        $method = $this->getMockRequestMethod('{"success": true}');
        $response = new ReCaptcha('secret', $method)->setExpectedApkPackageName('')->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertSame([ReCaptcha::E_APK_PACKAGE_NAME_MISMATCH], $response->getErrorCodes());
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
        $this->assertSame([ReCaptcha::E_ACTION_MISMATCH], $response->getErrorCodes());
    }

    public function testVerifyEmptyExpectedActionFails(): void
    {
        $method = $this->getMockRequestMethod('{"success": true}');
        $response = new ReCaptcha('secret', $method)->setExpectedAction('')->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertSame([ReCaptcha::E_ACTION_MISMATCH], $response->getErrorCodes());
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
        $this->assertSame([ReCaptcha::E_SCORE_THRESHOLD_NOT_MET], $response->getErrorCodes());
    }

    public function testVerifyWithinTimeout(): void
    {
        // Responses come back like 2018-07-31T13:48:41Z
        $challengeTs = gmdate('Y-m-d\TH:i:s\Z', time());
        $method = $this->getMockRequestMethod('{"success": true, "challenge_ts": "'.$challengeTs.'"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setChallengeTimeout(1000)->verify('response');
        $this->assertTrue($response->isSuccess());
    }

    public function testVerifyWithinTimeoutWithExplicitOffsetAndFractionalSeconds(): void
    {
        $offsetTs = gmdate('Y-m-d\TH:i:s', time()).'+00:00';
        $methodWithOffset = $this->getMockRequestMethod('{"success": true, "challenge_ts": "'.$offsetTs.'"}');
        $responseWithOffset = new ReCaptcha('secret', $methodWithOffset)->setChallengeTimeout(1000)->verify('response');
        $this->assertTrue($responseWithOffset->isSuccess());

        $compactOffsetTs = gmdate('Y-m-d\TH:i:s', time()).'+0000';
        $methodWithCompactOffset = $this->getMockRequestMethod('{"success": true, "challenge_ts": "'.$compactOffsetTs.'"}');
        $responseWithCompactOffset = new ReCaptcha('secret', $methodWithCompactOffset)->setChallengeTimeout(1000)->verify('response');
        $this->assertTrue($responseWithCompactOffset->isSuccess());

        $fractionalTs = gmdate('Y-m-d\TH:i:s', time()).'.123Z';
        $methodWithFraction = $this->getMockRequestMethod('{"success": true, "challenge_ts": "'.$fractionalTs.'"}');
        $responseWithFraction = new ReCaptcha('secret', $methodWithFraction)->setChallengeTimeout(1000)->verify('response');
        $this->assertTrue($responseWithFraction->isSuccess());

        $microsecondTs = gmdate('Y-m-d\TH:i:s', time()).'.123456Z';
        $methodWithMicroseconds = $this->getMockRequestMethod('{"success": true, "challenge_ts": "'.$microsecondTs.'"}');
        $responseWithMicroseconds = new ReCaptcha('secret', $methodWithMicroseconds)->setChallengeTimeout(1000)->verify('response');
        $this->assertTrue($responseWithMicroseconds->isSuccess());
    }

    public function testVerifyOverTimeout(): void
    {
        // Responses come back like 2018-07-31T13:48:41Z
        $challengeTs = gmdate('Y-m-d\TH:i:s\Z', time() - 600);
        $method = $this->getMockRequestMethod('{"success": true, "challenge_ts": "'.$challengeTs.'"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setChallengeTimeout(60)->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertSame([ReCaptcha::E_CHALLENGE_TIMEOUT], $response->getErrorCodes());
    }

    public function testAlternativeSiteVerifyUrlConstant(): void
    {
        $constant = new \ReflectionClassConstant(ReCaptcha::class, 'SITE_VERIFY_URL_ALTERNATIVE');
        $this->assertSame('https://www.recaptcha.net/recaptcha/api/siteverify', $constant->getValue());
    }

    #[DataProvider('officialErrorCodeConstantsProvider')]
    public function testOfficialSiteVerifyErrorCodeConstants(string $constantName, string $expectedValue): void
    {
        $constant = new \ReflectionClassConstant(ReCaptcha::class, $constantName);
        $this->assertSame($expectedValue, $constant->getValue());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function officialErrorCodeConstantsProvider(): array
    {
        return [
            'missing-input-secret' => ['E_MISSING_INPUT_SECRET', 'missing-input-secret'],
            'invalid-input-secret' => ['E_INVALID_INPUT_SECRET', 'invalid-input-secret'],
            'invalid-input-response' => ['E_INVALID_INPUT_RESPONSE', 'invalid-input-response'],
            'bad-request' => ['E_BAD_REQUEST', 'bad-request'],
            'timeout-or-duplicate' => ['E_TIMEOUT_OR_DUPLICATE', 'timeout-or-duplicate'],
        ];
    }

    #[DataProvider('invalidChallengeTsProvider')]
    public function testVerifyWithInvalidChallengeTsAndTimeout(string $challengeTs): void
    {
        $method = $this->getMockRequestMethod('{"success": true, "challenge_ts": "'.$challengeTs.'"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setChallengeTimeout(60)->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertSame([ReCaptcha::E_CHALLENGE_TIMEOUT], $response->getErrorCodes());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidChallengeTsProvider(): array
    {
        return [
            'garbage' => ['invalid-timestamp'],
            'relative phrase' => ['now'],
            'missing timezone' => [gmdate('Y-m-d\TH:i:s', time())],
            'calendar overflow' => ['2026-02-31T12:00:00Z'],
            'unix epoch zero' => ['1970-01-01T00:00:00Z'],
            'seconds overflow' => [gmdate('Y-m-d\TH:i', time()).':60Z'],
            'null byte' => [gmdate('Y-m-d\TH:i:s', time()).'Z\u0000'],
            'timezone name' => [gmdate('Y-m-d\TH:i:s', time()).'UTC'],
            'offset without minutes' => [gmdate('Y-m-d\TH:i:s', time()).'+00'],
            'offset hours out of range' => [gmdate('Y-m-d\TH:i:s', time()).'-24:00'],
            'offset minutes out of range' => [gmdate('Y-m-d\TH:i:s', time()).'-00:60'],
            'offset hours and minutes out of range' => [gmdate('Y-m-d\TH:i:s', time()).'-99:99'],
        ];
    }

    public function testVerifyWithMissingChallengeTsAndTimeout(): void
    {
        $method = $this->getMockRequestMethod('{"success": true}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setChallengeTimeout(60)->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertSame([ReCaptcha::E_CHALLENGE_TIMEOUT], $response->getErrorCodes());
    }

    public function testVerifyZeroThresholdFailsWhenScoreIsMissing(): void
    {
        $method = $this->getMockRequestMethod('{"success": true}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setScoreThreshold(0.0)->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertSame([ReCaptcha::E_SCORE_THRESHOLD_NOT_MET], $response->getErrorCodes());

        $methodWithZeroScore = $this->getMockRequestMethod('{"success": true, "score": 0.0}');
        $rcWithZeroScore = new ReCaptcha('secret', $methodWithZeroScore);
        $responseWithZeroScore = $rcWithZeroScore->setScoreThreshold(0.0)->verify('response');
        $this->assertTrue($responseWithZeroScore->isSuccess());

        $methodWithMaxScore = $this->getMockRequestMethod('{"success": true, "score": 1.0}');
        $responseWithMaxScore = new ReCaptcha('secret', $methodWithMaxScore)->setScoreThreshold(1.0)->verify('response');
        $this->assertTrue($responseWithMaxScore->isSuccess());
    }

    #[DataProvider('outOfRangeThresholdProvider')]
    public function testVerifyOutOfRangeThresholdFails(float $threshold): void
    {
        $method = $this->getMockRequestMethod('{"success": true, "score": 1.0}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setScoreThreshold($threshold)->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertSame([ReCaptcha::E_SCORE_THRESHOLD_NOT_MET], $response->getErrorCodes());
    }

    /**
     * @return array<string, array{float}>
     */
    public static function outOfRangeThresholdProvider(): array
    {
        return [
            'NAN' => [NAN],
            'negative' => [-0.1],
            '-INF' => [-INF],
            'above one' => [1.1],
            'INF' => [INF],
        ];
    }

    public function testVerifyNegativeChallengeTimeoutFails(): void
    {
        $challengeTs = gmdate('Y-m-d\TH:i:s\Z', time());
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
        $this->assertSame([ReCaptcha::E_HOSTNAME_MISMATCH], $withHostname->verify('response')->getErrorCodes());
        $this->assertSame([ReCaptcha::E_APK_PACKAGE_NAME_MISMATCH], $withApk->verify('response')->getErrorCodes());
        $this->assertSame([ReCaptcha::E_ACTION_MISMATCH], $withAction->verify('response')->getErrorCodes());
        $this->assertSame([ReCaptcha::E_SCORE_THRESHOLD_NOT_MET], $withThreshold->verify('response')->getErrorCodes());
        $this->assertSame([ReCaptcha::E_CHALLENGE_TIMEOUT], $withTimeout->verify('response')->getErrorCodes());
    }

    /**
     * @param array<string> $expectedErrorCodes
     */
    #[DataProvider('failedSiteVerifyShortCircuitProvider')]
    public function testVerifyShortCircuitsLocalChecksWhenSiteVerifyFails(string $rawJson, array $expectedErrorCodes): void
    {
        $method = $this->getMockRequestMethod($rawJson);
        $rc = new ReCaptcha('secret', $method)
            ->withExpectedHostname('example.com')
            ->withExpectedApkPackageName('com.example.app')
            ->withExpectedAction('login')
            ->withScoreThreshold(0.5)
            ->withChallengeTimeout(60)
        ;

        $response = $rc->verify('response');

        $this->assertFalse($response->isSuccess());
        $this->assertSame($expectedErrorCodes, $response->getErrorCodes());
    }

    /**
     * @return array<string, array{string, array<string>}>
     */
    public static function failedSiteVerifyShortCircuitProvider(): array
    {
        return [
            'upstream timeout-or-duplicate' => [
                '{"success": false, "error-codes": ["timeout-or-duplicate"]}',
                [ReCaptcha::E_TIMEOUT_OR_DUPLICATE],
            ],
            'failed without error-codes' => [
                '{"success": false}',
                [ReCaptcha::E_UNKNOWN_ERROR],
            ],
            'transport connection-failed' => [
                '{"success": false, "error-codes": ["connection-failed"]}',
                [ReCaptcha::E_CONNECTION_FAILED],
            ],
            'transport bad-response' => [
                '{"success": false, "error-codes": ["bad-response"]}',
                [ReCaptcha::E_BAD_RESPONSE],
            ],
            'invalid json' => [
                'not json',
                [ReCaptcha::E_INVALID_JSON],
            ],
        ];
    }

    public function testVerifyShortCircuitPreservesFailedResponseMetadata(): void
    {
        $method = $this->getMockRequestMethod(
            '{"success": false, "error-codes": ["initial-error"], "hostname": "other.host", "apk_package_name": "other.apk", "action": "other", "score": "0.1", "challenge_ts": "2018-01-01T00:00:00Z"}'
        );
        $rc = new ReCaptcha('secret', $method)
            ->withExpectedHostname('example.com')
            ->withExpectedApkPackageName('com.example.app')
            ->withExpectedAction('login')
            ->withScoreThreshold(0.5)
            ->withChallengeTimeout(60)
        ;

        $response = $rc->verify('response');

        $this->assertSame(
            [
                'success' => false,
                'hostname' => 'other.host',
                'challenge_ts' => '2018-01-01T00:00:00Z',
                'apk_package_name' => 'other.apk',
                'score' => 0.1,
                'action' => 'other',
                'error-codes' => ['initial-error'],
            ],
            $response->toArray()
        );
    }

    public function testVerifyMergesLocalErrorsWhenSiteVerifySucceedsWithErrorCodes(): void
    {
        $method = $this->getMockRequestMethod('{"success": true, "error-codes": ["over-quota"], "score": "0.1"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setScoreThreshold(0.5)->verify('response');

        $this->assertFalse($response->isSuccess());
        $this->assertSame(['over-quota', ReCaptcha::E_SCORE_THRESHOLD_NOT_MET], $response->getErrorCodes());
    }

    public function testStandaloneAutoloaderLoadsClassesAndRejectsInvalidNamesInIsolatedProcess(): void
    {
        $autoloadPath = dirname(__DIR__, 2).'/src/autoload.php';
        $script = <<<'PHP'
            $preloaded = class_exists('ReCaptcha\ReCaptcha', false);
            require $argv[1];

            $results = [
                'preloaded' => $preloaded,
                'recaptcha' => class_exists('ReCaptcha\ReCaptcha'),
                'nested' => class_exists('ReCaptcha\RequestMethod\CurlPost'),
                'missing' => class_exists('ReCaptcha\NonExistentClass'),
                'other_namespace' => class_exists('NonExistentVendor\NonExistentClass'),
            ];

            $includedBeforeTests = count(get_included_files());
            $results['test_class'] = class_exists('ReCaptcha\GlobalState');
            $results['nested_test_class'] = class_exists('ReCaptcha\RequestMethod\CurlPostGlobalState');
            $results['no_test_files_included'] = count(get_included_files()) === $includedBeforeTests;

            $includedBeforeInvalid = count(get_included_files());
            $results['traversal_composer'] = class_exists('ReCaptcha\..\composer');
            $results['traversal_autoload'] = class_exists('ReCaptcha\..\autoload');
            $results['traversal_slash'] = class_exists('ReCaptcha\../composer');
            $results['invalid_digit'] = class_exists('ReCaptcha\123Invalid');
            $results['trailing_newline'] = class_exists("ReCaptcha\\ReCaptcha\n");
            $results['bare_namespace'] = class_exists('ReCaptcha');
            $results['no_files_included_on_invalid'] = count(get_included_files()) === $includedBeforeInvalid;

            echo json_encode($results, JSON_THROW_ON_ERROR);
            PHP;

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open([PHP_BINARY, '-r', $script, '--', $autoloadPath], $descriptors, $pipes);
        $this->assertIsResource($process);
        $this->assertArrayHasKey(0, $pipes);
        $this->assertArrayHasKey(1, $pipes);
        $this->assertArrayHasKey(2, $pipes);

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);

        $this->assertSame(0, $exitCode, 'Subprocess failed with stderr: '.(is_string($stderr) ? $stderr : ''));
        $this->assertSame('', $stderr);
        $this->assertIsString($stdout);
        $this->assertSame(
            [
                'preloaded' => false,
                'recaptcha' => true,
                'nested' => true,
                'missing' => false,
                'other_namespace' => false,
                'test_class' => false,
                'nested_test_class' => false,
                'no_test_files_included' => true,
                'traversal_composer' => false,
                'traversal_autoload' => false,
                'traversal_slash' => false,
                'invalid_digit' => false,
                'trailing_newline' => false,
                'bare_namespace' => false,
                'no_files_included_on_invalid' => true,
            ],
            json_decode($stdout, true, 16, JSON_THROW_ON_ERROR)
        );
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
