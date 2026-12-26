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

use ReCaptcha\ReCaptcha;
use ReCaptcha\RequestMethod;
use ReCaptcha\RequestParameters;

/**
 * Sends cURL request to the reCAPTCHA service.
 * Note: this requires the cURL extension to be enabled in PHP.
 *
 * @see https://www.php.net/manual/en/book.curl.php
 */
class CurlPost implements RequestMethod
{
    /**
     * Maximum response body size in bytes (64 KiB).
     */
    private const MAX_RESPONSE_BYTES = 65536;

    /**
     * URL for reCAPTCHA siteverify API.
     */
    private readonly string $siteVerifyUrl;

    /**
     * Timeout (in seconds) for the cURL request.
     */
    private int $timeout = 60;

    /**
     * Lazily initialized cURL handle reused across requests.
     */
    private ?object $handle = null;

    /**
     * Only needed if you want to override the defaults.
     *
     * @param null|string $siteVerifyUrl URL for reCAPTCHA siteverify API
     * @param int         $timeout       timeout in seconds for the request (defaults to 60)
     */
    public function __construct(?string $siteVerifyUrl = null, int $timeout = 60)
    {
        $this->siteVerifyUrl = $siteVerifyUrl ?? ReCaptcha::SITE_VERIFY_URL;
        $this->timeout = $timeout;
    }

    /**
     * Reset the lazy cURL handle on clone so cloned instances do not share a handle.
     */
    public function __clone(): void
    {
        $this->handle = null;
    }

    /**
     * Leave the cURL handle out when serializing, as PHP cannot serialize one. The next request opens a new handle.
     *
     * @return array<mixed>
     */
    public function __serialize(): array
    {
        $vars = get_mangled_object_vars($this);
        $vars["\0".self::class."\0handle"] = null;

        return $vars;
    }

    /**
     * Submit the cURL request with the specified parameters.
     *
     * @param RequestParameters $params Request parameters
     *
     * @return string Body of the reCAPTCHA response
     */
    #[\Override]
    public function submit(RequestParameters $params): string
    {
        if ($this->timeout <= 0) {
            return '{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}';
        }

        if (null === $this->handle) {
            $handle = curl_init($this->siteVerifyUrl);
            if (false === $handle) {
                return '{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}';
            }

            $options = [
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
                CURLOPT_CONNECTTIMEOUT => $this->timeout,
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_MAXFILESIZE => self::MAX_RESPONSE_BYTES,
                // Before libcurl 8.4.0, CURLOPT_MAXFILESIZE does not stop a response whose size is not known in advance.
                CURLOPT_NOPROGRESS => false,
                CURLOPT_XFERINFOFUNCTION => static fn (object $curl, int $downloadTotal, int $downloaded): int => $downloaded > self::MAX_RESPONSE_BYTES ? 1 : 0,
            ];

            if (false === curl_setopt_array($handle, $options)) {
                return '{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}';
            }

            $this->handle = $handle;
        }

        $handle = $this->handle;
        if (false === curl_setopt_array($handle, [CURLOPT_POSTFIELDS => $params->toQueryString()])) {
            $this->handle = null;

            return '{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}';
        }

        try {
            $response = curl_exec($handle);

            if (!is_string($response)) {
                return '{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}';
            }

            if (200 !== curl_getinfo($handle, CURLINFO_RESPONSE_CODE)) {
                return '{"success": false, "error-codes": ["'.ReCaptcha::E_BAD_RESPONSE.'"]}';
            }

            return $response;
        } finally {
            if (false === curl_setopt_array($handle, [CURLOPT_POSTFIELDS => ''])) {
                $this->handle = null;
            }
        }
    }
}
