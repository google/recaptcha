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

/**
 * Global state for mocking socket functions.
 *
 * @internal
 */
class SocketPostGlobalState
{
    public static ?string $socketAddress = null;
    public static ?int $socketFlags = null;
    public static ?float $socketTimeout = null;

    /**
     * @var null|array<mixed>
     */
    public static ?array $socketContextOptions = null;

    public static int $socketErrno = 0;
    public static string $socketErrstr = '';
    public static bool $socketConnectSuccess = true;
    public static string $fwriteData = '';
    public static ?int $fwriteChunkSize = null;
    public static bool $fwriteFails = false;
    public static bool $fwriteReturnsZero = false;
    public static ?int $streamGetContentsLength = null;

    /**
     * @var array<int, string>
     */
    public static array $streamResponses = [];

    public static bool $streamTimedOut = false;
    public static bool $fcloseCalled = false;
    public static bool $streamSetTimeoutSuccess = true;
    public static ?int $streamTimeoutSeconds = null;

    /**
     * Name of the mocked function that should raise a warning, as the real one does on failure.
     */
    public static ?string $warningFrom = null;

    /**
     * Name of the mocked function that should raise a deprecation, which is not a level the transport handles.
     */
    public static ?string $deprecationFrom = null;

    public static function reset(): void
    {
        self::$socketAddress = null;
        self::$socketFlags = null;
        self::$socketTimeout = null;
        self::$socketContextOptions = null;
        self::$socketErrno = 0;
        self::$socketErrstr = '';
        self::$socketConnectSuccess = true;
        self::$fwriteData = '';
        self::$fwriteChunkSize = null;
        self::$fwriteFails = false;
        self::$fwriteReturnsZero = false;
        self::$streamGetContentsLength = null;
        self::$streamResponses = [];
        self::$streamTimedOut = false;
        self::$fcloseCalled = false;
        self::$streamSetTimeoutSuccess = true;
        self::$streamTimeoutSeconds = null;
        self::$warningFrom = null;
        self::$deprecationFrom = null;
    }

    public static function warn(string $function): void
    {
        if ($function === self::$warningFrom) {
            // Raises a genuine E_WARNING, as the real function does on failure.
            fopen('php://invalid', 'r');
        }

        if ($function === self::$deprecationFrom) {
            trigger_error($function.'(): something is deprecated', E_USER_DEPRECATED);
        }
    }
}
