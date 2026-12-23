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
class ResponseTest extends TestCase
{
    #[DataProvider('provideJson')]
    public function testFromJson($json, $success, $errorCodes, $hostname, $challengeTs, $apkPackageName, $score, $action)
    {
        $response = Response::fromJson($json);
        $this->assertEquals($success, $response->isSuccess());
        $this->assertEquals($errorCodes, $response->getErrorCodes());
        $this->assertEquals($hostname, $response->getHostname());
        $this->assertEquals($challengeTs, $response->getChallengeTs());
        $this->assertEquals($apkPackageName, $response->getApkPackageName());
        $this->assertEquals($score, $response->getScore());
        $this->assertEquals($action, $response->getAction());
    }

    public static function provideJson()
    {
        return [
            [
                '{"success": true}',
                true, [], null, null, null, null, null,
            ],
            [
                '{"success": true, "hostname": "google.com"}',
                true, [], 'google.com', null, null, null, null,
            ],
            [
                '{"success": false, "error-codes": ["test"]}',
                false, ['test'], null, null, null, null, null,
            ],
            [
                '{"success": false, "error-codes": ["test"], "hostname": "google.com"}',
                false, ['test'], 'google.com', null, null, null, null,
            ],
            [
                '{"success": false, "error-codes": ["test"], "hostname": "google.com", "challenge_ts": "timestamp", "apk_package_name": "apk", "score": "0.5", "action": "action"}',
                false, ['test'], 'google.com', 'timestamp', 'apk', 0.5, 'action',
            ],
            [
                '{"success": true, "error-codes": ["test"]}',
                true, ['test'], null, null, null, null, null,
            ],
            [
                '{"success": true, "error-codes": ["test"], "hostname": "google.com"}',
                true, ['test'], 'google.com', null, null, null, null,
            ],
            [
                '{"success": false}',
                false, [ReCaptcha::E_UNKNOWN_ERROR], null, null, null, null, null,
            ],
            [
                '{"success": false, "hostname": "google.com"}',
                false, [ReCaptcha::E_UNKNOWN_ERROR], 'google.com', null, null, null, null,
            ],
            [
                'BAD JSON',
                false, [ReCaptcha::E_INVALID_JSON], null, null, null, null, null,
            ],
        ];
    }

    public function testIsSuccess()
    {
        $response = new Response(true);
        $this->assertTrue($response->isSuccess());

        $response = new Response(false);
        $this->assertFalse($response->isSuccess());

        $response = new Response(true, [], 'example.com');
        $this->assertEquals('example.com', $response->getHostName());
    }

    public function testGetErrorCodes()
    {
        $errorCodes = ['test'];
        $response = new Response(true, $errorCodes);
        $this->assertEquals($errorCodes, $response->getErrorCodes());
    }

    public function testGetHostname()
    {
        $hostname = 'google.com';
        $errorCodes = [];
        $response = new Response(true, $errorCodes, $hostname);
        $this->assertEquals($hostname, $response->getHostname());
    }

    public function testGetChallengeTs()
    {
        $timestamp = 'timestamp';
        $errorCodes = [];
        $response = new Response(true, [], 'hostname', $timestamp);
        $this->assertEquals($timestamp, $response->getChallengeTs());
    }

    public function testGetApkPackageName()
    {
        $apk = 'apk';
        $response = new Response(true, [], 'hostname', 'timestamp', 'apk');
        $this->assertEquals($apk, $response->getApkPackageName());
    }

    public function testGetScore()
    {
        $score = 0.5;
        $response = new Response(true, [], 'hostname', 'timestamp', 'apk', $score);
        $this->assertEquals($score, $response->getScore());
    }

    public function testGetAction()
    {
        $action = 'homepage';
        $response = new Response(true, [], 'hostname', 'timestamp', 'apk', '0.5', 'homepage');
        $this->assertEquals($action, $response->getAction());
    }

    public function testToArray()
    {
        $response = new Response(true, [], 'hostname', 'timestamp', 'apk', '0.5', 'homepage');
        $expected = [
            'success' => true,
            'error-codes' => [],
            'hostname' => 'hostname',
            'challenge_ts' => 'timestamp',
            'apk_package_name' => 'apk',
            'score' => 0.5,
            'action' => 'homepage',
        ];
        $this->assertEquals($expected, $response->toArray());
    }

    #[DataProvider('provideInvalidJson')]
    public function testFromJsonRejectsInvalidOrNonObjectJson($json)
    {
        $response = Response::fromJson($json);
        $this->assertFalse($response->isSuccess());
        $this->assertSame([ReCaptcha::E_INVALID_JSON], $response->getErrorCodes());
    }

    public static function provideInvalidJson()
    {
        return [
            'empty string' => [''],
            'malformed json' => ['BAD JSON'],
            'empty array' => ['[]'],
            'indexed array' => ['[1, 2, 3]'],
            'string scalar' => ['"true"'],
            'int scalar' => ['123'],
            'bool true scalar' => ['true'],
            'bool false scalar' => ['false'],
            'null scalar' => ['null'],
            'non-string input' => [null],
            'exceeds max depth' => [str_repeat('{"a":', 20).'1'.str_repeat('}', 20)],
        ];
    }

    #[DataProvider('provideNonStrictSuccess')]
    public function testFromJsonRequiresStrictTrueSuccess($json)
    {
        $response = Response::fromJson($json);
        $this->assertFalse($response->isSuccess());
        $this->assertSame([ReCaptcha::E_UNKNOWN_ERROR], $response->getErrorCodes());
    }

    public static function provideNonStrictSuccess()
    {
        return [
            'string false' => ['{"success": "false"}'],
            'string true' => ['{"success": "true"}'],
            'integer one' => ['{"success": 1}'],
            'non-empty array' => ['{"success": ["yes"]}'],
            'empty object' => ['{}'],
        ];
    }

    public function testFromJsonPreservesFilteredErrorCodesOnSuccess()
    {
        $response = Response::fromJson('{"success": true, "error-codes": ["over-quota", 123, null, ["nested"], "another-code"]}');
        $this->assertTrue($response->isSuccess());
        $this->assertSame(['over-quota', 'another-code'], $response->getErrorCodes());
    }

    #[DataProvider('provideEmptyErrorCodesOnFailure')]
    public function testFromJsonFallsBackToUnknownErrorWhenFilteredErrorCodesEmpty($json)
    {
        $response = Response::fromJson($json);
        $this->assertFalse($response->isSuccess());
        $this->assertSame([ReCaptcha::E_UNKNOWN_ERROR], $response->getErrorCodes());
    }

    public static function provideEmptyErrorCodesOnFailure()
    {
        return [
            'empty array' => ['{"success": false, "error-codes": []}'],
            'only non-string entries' => ['{"success": false, "error-codes": [123, null, true, []]}'],
            'non-array error-codes' => ['{"success": false, "error-codes": "timeout-or-duplicate"}'],
        ];
    }

    public function testFromJsonValidatesFieldTypesAndFiniteScore()
    {
        $response = Response::fromJson('{"success": true, "hostname": ["bad"], "challenge_ts": 123, "apk_package_name": true, "action": {}, "score": "not-numeric"}');
        $this->assertTrue($response->isSuccess());
        $this->assertSame('', $response->getHostname());
        $this->assertSame('', $response->getChallengeTs());
        $this->assertSame('', $response->getApkPackageName());
        $this->assertNull($response->getScore());
        $this->assertSame('', $response->getAction());
    }

    #[DataProvider('provideNonFiniteScores')]
    public function testFromJsonNormalizesNonFiniteScoreToNull($json)
    {
        $response = Response::fromJson($json);
        $this->assertTrue($response->isSuccess());
        $this->assertNull($response->getScore());
    }

    public static function provideNonFiniteScores()
    {
        return [
            'overflow float literal' => ['{"success": true, "score": 1e309}'],
            'overflow numeric string' => ['{"success": true, "score": "1e309"}'],
            'negative overflow numeric string' => ['{"success": true, "score": "-1e309"}'],
            'boolean score' => ['{"success": true, "score": true}'],
        ];
    }

    #[DataProvider('provideConstructorNonFiniteScores')]
    public function testConstructorNormalizesNonFiniteOrInvalidScoreToNull($score)
    {
        $response = new Response(true, [], '', '', '', $score);
        $this->assertNull($response->getScore());
    }

    public static function provideConstructorNonFiniteScores()
    {
        return [
            'INF' => [INF],
            '-INF' => [-INF],
            'NAN' => [NAN],
            'overflow string' => ['1e309'],
            'non-numeric string' => ['abc'],
        ];
    }
}
