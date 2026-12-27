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

namespace ReCaptcha;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 *
 * @coversNothing
 */
class ReCaptchaTest extends TestCase
{
    #[DataProvider('invalidSecretProvider')]
    public function testExceptionThrownOnInvalidSecret($invalid)
    {
        $this->expectException(\RuntimeException::class);
        $rc = new ReCaptcha($invalid);
    }

    public static function invalidSecretProvider()
    {
        return [
            [''],
            [null],
            [0],
            [new \stdClass()],
            [[]],
        ];
    }

    public function testVerifyReturnsErrorOnMissingResponse()
    {
        $rc = new ReCaptcha('secret');
        $response = $rc->verify('');
        $this->assertFalse($response->isSuccess());
        $this->assertEquals([ReCaptcha::E_MISSING_INPUT_RESPONSE], $response->getErrorCodes());
    }

    public function testDefaultRequestMethod()
    {
        $rc = new ReCaptcha('secret');
        $reflection = new \ReflectionClass($rc);
        $property = $reflection->getProperty('requestMethod');
        $requestMethod = $property->getValue($rc);

        if (function_exists('curl_version')) {
            $this->assertInstanceOf(RequestMethod\CurlPost::class, $requestMethod);
        } else {
            $this->assertInstanceOf(RequestMethod\Post::class, $requestMethod);
        }
    }

    public function testVerifyReturnsResponse()
    {
        $method = $this->getMockRequestMethod('{"success": true}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->verify('response');
        $this->assertTrue($response->isSuccess());
    }

    public function testVerifyReturnsInitialResponseWithoutAdditionalChecks()
    {
        $method = $this->getMockRequestMethod('{"success": true}');
        $rc = new ReCaptcha('secret', $method);
        $initialResponse = $rc->verify('response');
        $this->assertEquals($initialResponse, $rc->verify('response'));
    }

    public function testVerifyHostnameMatch()
    {
        $method = $this->getMockRequestMethod('{"success": true, "hostname": "host.name"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setExpectedHostname('host.name')->verify('response');
        $this->assertTrue($response->isSuccess());
    }

    public function testVerifyHostnameMisMatch()
    {
        $method = $this->getMockRequestMethod('{"success": true, "hostname": "host.NOTname"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setExpectedHostname('host.name')->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertEquals([ReCaptcha::E_HOSTNAME_MISMATCH], $response->getErrorCodes());
    }

    public function testVerifyApkPackageNameMatch()
    {
        $method = $this->getMockRequestMethod('{"success": true, "apk_package_name": "apk.name"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setExpectedApkPackageName('apk.name')->verify('response');
        $this->assertTrue($response->isSuccess());
    }

    public function testVerifyApkPackageNameMisMatch()
    {
        $method = $this->getMockRequestMethod('{"success": true, "apk_package_name": "apk.NOTname"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setExpectedApkPackageName('apk.name')->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertEquals([ReCaptcha::E_APK_PACKAGE_NAME_MISMATCH], $response->getErrorCodes());
    }

    public function testVerifyActionMatch()
    {
        $method = $this->getMockRequestMethod('{"success": true, "action": "action/name"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setExpectedAction('action/name')->verify('response');
        $this->assertTrue($response->isSuccess());
    }

    public function testVerifyActionMisMatch()
    {
        $method = $this->getMockRequestMethod('{"success": true, "action": "action/NOTname"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setExpectedAction('action/name')->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertEquals([ReCaptcha::E_ACTION_MISMATCH], $response->getErrorCodes());
    }

    public function testVerifyAboveThreshold()
    {
        $method = $this->getMockRequestMethod('{"success": true, "score": "0.9"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setScoreThreshold('0.5')->verify('response');
        $this->assertTrue($response->isSuccess());
    }

    public function testVerifyBelowThreshold()
    {
        $method = $this->getMockRequestMethod('{"success": true, "score": "0.1"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setScoreThreshold('0.5')->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertEquals([ReCaptcha::E_SCORE_THRESHOLD_NOT_MET], $response->getErrorCodes());
    }

    public function testVerifyWithinTimeout()
    {
        // Responses come back like 2018-07-31T13:48:41Z
        $challengeTs = gmdate('Y-m-d\TH:i:s\Z', time());
        $method = $this->getMockRequestMethod('{"success": true, "challenge_ts": "'.$challengeTs.'"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setChallengeTimeout('1000')->verify('response');
        $this->assertTrue($response->isSuccess());
    }

    public function testVerifyOverTimeout()
    {
        // Responses come back like 2018-07-31T13:48:41Z
        $challengeTs = gmdate('Y-m-d\TH:i:s\Z', time() - 600);
        $method = $this->getMockRequestMethod('{"success": true, "challenge_ts": "'.$challengeTs.'"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setChallengeTimeout('60')->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertEquals([ReCaptcha::E_CHALLENGE_TIMEOUT], $response->getErrorCodes());
    }

    public function testVerifyMergesErrors()
    {
        $method = $this->getMockRequestMethod('{"success": false, "error-codes": ["initial-error"], "score": "0.1"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setScoreThreshold('0.5')->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertEquals(['initial-error', ReCaptcha::E_SCORE_THRESHOLD_NOT_MET], $response->getErrorCodes());
    }

    public function testVersionConstant()
    {
        $this->assertSame('php_1.6.0', ReCaptcha::VERSION);
    }

    public function testConstructorMarksSecretAsSensitiveParameter()
    {
        $reflection = new \ReflectionMethod(ReCaptcha::class, '__construct');
        $params = $reflection->getParameters();
        $this->assertNotEmpty($params[0]->getAttributes(\SensitiveParameter::class));
    }

    public function testDebugOutputDoesNotContainSecret()
    {
        $rc = new ReCaptcha('TOP_SECRET_KEY', $this->getMockRequestMethod('{"success": true}'));

        ob_start();

        try {
            var_dump($rc);
        } finally {
            $dumped = (string) ob_get_clean();
        }

        foreach ([$dumped, print_r($rc, true)] as $output) {
            $this->assertStringNotContainsString('TOP_SECRET_KEY', $output);
            $this->assertStringContainsString('SensitiveParameterValue', $output);
        }
    }

    public function testEmptyExpectedHostnameFailsClosed()
    {
        $method = $this->getMockRequestMethod('{"success": true}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setExpectedHostname('')->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertSame([ReCaptcha::E_HOSTNAME_MISMATCH], $response->getErrorCodes());
    }

    public function testEmptyExpectedApkPackageNameFailsClosed()
    {
        $method = $this->getMockRequestMethod('{"success": true}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setExpectedApkPackageName('')->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertSame([ReCaptcha::E_APK_PACKAGE_NAME_MISMATCH], $response->getErrorCodes());
    }

    public function testEmptyExpectedActionFailsClosed()
    {
        $method = $this->getMockRequestMethod('{"success": true}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setExpectedAction('')->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertSame([ReCaptcha::E_ACTION_MISMATCH], $response->getErrorCodes());
    }

    #[DataProvider('invalidThresholdProvider')]
    public function testInvalidScoreThresholdFailsClosed($threshold)
    {
        $method = $this->getMockRequestMethod('{"success": true, "score": 1.0}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setScoreThreshold($threshold)->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertSame([ReCaptcha::E_SCORE_THRESHOLD_NOT_MET], $response->getErrorCodes());
    }

    public static function invalidThresholdProvider()
    {
        return [
            'NAN' => [NAN],
            'negative' => [-0.1],
            'above one' => [1.1],
            'INF' => [INF],
            '-INF' => [-INF],
        ];
    }

    public function testScoreThresholdFailsClosedWhenScoreMissing()
    {
        $method = $this->getMockRequestMethod('{"success": true}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setScoreThreshold(0.0)->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertSame([ReCaptcha::E_SCORE_THRESHOLD_NOT_MET], $response->getErrorCodes());
    }

    #[DataProvider('validChallengeTsProvider')]
    public function testVerifyAcceptsValidIso8601ChallengeTimestamp($challengeTs)
    {
        $method = $this->getMockRequestMethod('{"success": true, "challenge_ts": "'.$challengeTs.'"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setChallengeTimeout(1000)->verify('response');
        $this->assertTrue($response->isSuccess());
    }

    public static function validChallengeTsProvider()
    {
        $now = time();

        return [
            'UTC Z' => [gmdate('Y-m-d\TH:i:s\Z', $now)],
            'numeric offset' => [new \DateTimeImmutable('@'.$now)->setTimezone(new \DateTimeZone('+02:00'))->format(\DateTimeInterface::ATOM)],
            'compact numeric offset' => [gmdate('Y-m-d\TH:i:s', $now).'+0000'],
            'fractional microseconds Z' => [gmdate('Y-m-d\TH:i:s', $now).'.123456Z'],
            'fractional milliseconds Z' => [gmdate('Y-m-d\TH:i:s', $now).'.123Z'],
        ];
    }

    #[DataProvider('invalidChallengeTsProvider')]
    public function testVerifyRejectsInvalidChallengeTimestamp($challengeTs)
    {
        $method = $this->getMockRequestMethod('{"success": true, "challenge_ts": "'.$challengeTs.'"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setChallengeTimeout(1000)->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertSame([ReCaptcha::E_CHALLENGE_TIMEOUT], $response->getErrorCodes());
    }

    public static function invalidChallengeTsProvider()
    {
        return [
            'empty' => [''],
            'relative keyword' => ['now'],
            'relative offset' => ['+1 hour'],
            'missing timezone' => [gmdate('Y-m-d\TH:i:s', time())],
            'month name' => [gmdate('Y-M-d\TH:i:s\Z', time())],
            'overflowing date' => ['2026-02-31T00:00:00Z'],
            'seconds overflow' => [gmdate('Y-m-d\TH:i', time()).':60Z'],
            'null byte' => [gmdate('Y-m-d\TH:i:s', time()).'Z\u0000'],
            'timezone name' => [gmdate('Y-m-d\TH:i:s', time()).'UTC'],
            'offset without minutes' => [gmdate('Y-m-d\TH:i:s', time()).'+00'],
            'trailing newline' => [gmdate('Y-m-d\TH:i:s', time()).'Z\n'],
            'epoch zero' => ['1970-01-01T00:00:00Z'],
            'pre-epoch' => ['1969-12-31T23:59:59Z'],
        ];
    }

    #[DataProvider('invalidChallengeTimeoutProvider')]
    public function testVerifyRejectsInvalidChallengeTimeout($timeout)
    {
        $challengeTs = gmdate('Y-m-d\TH:i:s\Z', time());
        $method = $this->getMockRequestMethod('{"success": true, "challenge_ts": "'.$challengeTs.'"}');
        $rc = new ReCaptcha('secret', $method);
        $response = $rc->setChallengeTimeout($timeout)->verify('response');
        $this->assertFalse($response->isSuccess());
        $this->assertSame([ReCaptcha::E_CHALLENGE_TIMEOUT], $response->getErrorCodes());
    }

    public static function invalidChallengeTimeoutProvider()
    {
        return [
            'negative int' => [-1],
            'negative string' => ['-5'],
            'non-numeric string' => ['invalid'],
            'NAN' => [NAN],
            'INF' => [INF],
            '-INF' => [-INF],
            'overflow string' => ['1e309'],
        ];
    }

    #[DataProvider('disabledCurlFunctionProvider')]
    public function testDefaultRequestMethodFallsBackToPostWhenCurlFunctionDisabled($disabledFunction)
    {
        ReCaptchaTestState::$disabledFunctions = [$disabledFunction => true];

        try {
            $rc = new ReCaptcha('secret');
            $reflection = new \ReflectionClass($rc);
            $property = $reflection->getProperty('requestMethod');
            $this->assertInstanceOf(RequestMethod\Post::class, $property->getValue($rc));
        } finally {
            ReCaptchaTestState::$disabledFunctions = [];
        }
    }

    public static function disabledCurlFunctionProvider()
    {
        return [
            'curl_version' => ['curl_version'],
            'curl_init' => ['curl_init'],
            'curl_setopt_array' => ['curl_setopt_array'],
            'curl_exec' => ['curl_exec'],
            'curl_getinfo' => ['curl_getinfo'],
        ];
    }

    private function getMockRequestMethod($responseJson)
    {
        $method = $this->createStub(RequestMethod::class);
        $method->method('submit')
            ->willReturn($responseJson)
        ;

        return $method;
    }
}

/**
 * @internal
 */
class ReCaptchaTestState
{
    public static $disabledFunctions = [];
}

function function_exists($function)
{
    if (isset(ReCaptchaTestState::$disabledFunctions[$function])) {
        return false;
    }

    return \function_exists($function);
}
