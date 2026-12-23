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
 * Sends POST requests to the reCAPTCHA service.
 */
class Post implements RequestMethod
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
     * Timeout (in seconds) for the HTTP stream context.
     */
    private readonly int $timeout;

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
     * Submit the POST request with the specified parameters.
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

        $options = [
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
                'crypto_method' => STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT,
            ],
            'http' => [
                'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
                'method' => 'POST',
                // A 307 or 308 would re-send the body, which carries the secret, to wherever the redirect points.
                'follow_location' => 0,
                'max_redirects' => 1,
                'content' => $params->toQueryString(),
                'timeout' => $this->timeout,
                'ignore_errors' => true,
            ],
        ];
        $context = stream_context_create($options);

        // A failed request raises a warning, which applications commonly convert into an exception.
        // Anything else, such as a deprecation, still goes to the handler that was already installed.
        $previous = set_error_handler(static function (int $level, string $message, string $file, int $line) use (&$previous): bool {
            if (0 !== ($level & (E_WARNING | E_NOTICE))) {
                return true;
            }

            return is_callable($previous) && false !== $previous($level, $message, $file, $line);
        });

        try {
            http_clear_last_response_headers();
            $response = file_get_contents($this->siteVerifyUrl, false, $context, 0, self::MAX_RESPONSE_BYTES);
        } finally {
            restore_error_handler();
        }

        if (!is_string($response)) {
            return '{"success": false, "error-codes": ["'.ReCaptcha::E_CONNECTION_FAILED.'"]}';
        }

        $headers = http_get_last_response_headers();
        $statusLine = null;
        if (is_array($headers)) {
            foreach ($headers as $header) {
                if (str_starts_with($header, 'HTTP/')) {
                    $statusLine = $header;
                }
            }
        }

        if (null !== $statusLine && 1 !== preg_match('#^HTTP/\d+(?:\.\d+)?[ \t]+200(?:[ \t]|$)#', $statusLine)) {
            return '{"success": false, "error-codes": ["'.ReCaptcha::E_BAD_RESPONSE.'"]}';
        }

        return $response;
    }
}
