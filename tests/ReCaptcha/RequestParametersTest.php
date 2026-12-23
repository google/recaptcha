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
class RequestParametersTest extends TestCase
{
    #[DataProvider('provideValidData')]
    public function testToArray($secret, $response, $remoteIp, $version, $expectedArray, $expectedQuery)
    {
        $params = new RequestParameters($secret, $response, $remoteIp, $version);
        $this->assertEquals($params->toArray(), $expectedArray);
    }

    #[DataProvider('provideValidData')]
    public function testToQueryString($secret, $response, $remoteIp, $version, $expectedArray, $expectedQuery)
    {
        $params = new RequestParameters($secret, $response, $remoteIp, $version);
        $this->assertEquals($params->toQueryString(), $expectedQuery);
    }

    public static function provideValidData()
    {
        return [
            ['SECRET', 'RESPONSE', 'REMOTEIP', 'VERSION',
                ['secret' => 'SECRET', 'response' => 'RESPONSE', 'remoteip' => 'REMOTEIP', 'version' => 'VERSION'],
                'secret=SECRET&response=RESPONSE&remoteip=REMOTEIP&version=VERSION'],
            ['SECRET', 'RESPONSE', null, null,
                ['secret' => 'SECRET', 'response' => 'RESPONSE'],
                'secret=SECRET&response=RESPONSE'],
        ];
    }

    public function testToQueryStringIgnoresArgSeparatorOutputIni()
    {
        $previous = ini_set('arg_separator.output', '&amp;');

        try {
            $params = new RequestParameters('SECRET', 'RESPONSE', 'REMOTEIP', 'VERSION');
            $this->assertSame(
                'secret=SECRET&response=RESPONSE&remoteip=REMOTEIP&version=VERSION',
                $params->toQueryString()
            );
        } finally {
            if (false !== $previous) {
                ini_set('arg_separator.output', $previous);
            }
        }
    }

    public function testConstructorMarksSecretAsSensitiveParameter()
    {
        $reflection = new \ReflectionMethod(RequestParameters::class, '__construct');
        $params = $reflection->getParameters();
        $this->assertNotEmpty($params[0]->getAttributes(\SensitiveParameter::class));
    }

    public function testDebugOutputDoesNotContainSecret()
    {
        $params = new RequestParameters('TOP_SECRET_VALUE', 'RESPONSE', 'REMOTEIP', 'VERSION');

        ob_start();

        try {
            var_dump($params);
        } finally {
            $dumped = (string) ob_get_clean();
        }

        foreach ([$dumped, print_r($params, true)] as $output) {
            $this->assertStringNotContainsString('TOP_SECRET_VALUE', $output);
            $this->assertStringContainsString('SensitiveParameterValue', $output);
            $this->assertStringContainsString('RESPONSE', $output);
            $this->assertStringContainsString('REMOTEIP', $output);
            $this->assertStringContainsString('VERSION', $output);
        }
    }
}
