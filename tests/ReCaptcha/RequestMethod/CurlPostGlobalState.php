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
 * Global state for mocking curl functions.
 *
 * @internal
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

    /**
     * @var list<object>
     */
    public static array $initHandles = [];

    public static int $httpCode = 200;
    public static ?object $getinfoHandle = null;
    public static ?int $getinfoOption = null;
    public static ?object $execHandle = null;

    /**
     * @var list<array{handle: object, options: array<int, mixed>}>
     */
    public static array $setoptCalls = [];

    public static ?int $setoptFailOnCall = null;
    public static bool|string $execResponse = 'RESPONSEBODY';

    public static function reset(): void
    {
        self::$initUrl = null;
        self::$initCount = 0;
        self::$initFails = false;
        self::$initReturnsRealHandle = false;
        self::$initHandles = [];
        self::$httpCode = 200;
        self::$getinfoHandle = null;
        self::$getinfoOption = null;
        self::$execHandle = null;
        self::$setoptCalls = [];
        self::$setoptFailOnCall = null;
        self::$execResponse = 'RESPONSEBODY';
    }

    public static function clearRecordedCalls(): void
    {
        self::$initUrl = null;
        self::$setoptCalls = [];
    }
}
