<?php

declare(strict_types=1);

/**
 * BSD 3-Clause License.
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

// Resolve the expected hostname against an explicit allowlist.
// In production applications, hardcode or load your application's canonical
// hostname from trusted configuration rather than deriving it from Host or
// SERVER_NAME headers.
function recaptchaExampleExpectedHostname(): string
{
    $allowedHostnames = ['recaptcha-demo.appspot.com', 'localhost', '127.0.0.1'];
    $configured = getenv('RECAPTCHA_ALLOWED_HOSTNAMES');
    if (is_string($configured) && '' !== trim($configured)) {
        $parsed = [];
        foreach (explode(',', $configured) as $entry) {
            $candidate = strtolower(trim($entry));
            if ('' !== $candidate && 1 === preg_match('/^[a-z0-9.-]+$/D', $candidate)) {
                $parsed[] = $candidate;
            }
        }
        if ([] !== $parsed) {
            $allowedHostnames = $parsed;
        }
    }

    $rawHost = '';
    if (isset($_SERVER['HTTP_HOST']) && is_string($_SERVER['HTTP_HOST']) && '' !== trim($_SERVER['HTTP_HOST'])) {
        $rawHost = $_SERVER['HTTP_HOST'];
    } elseif (isset($_SERVER['SERVER_NAME']) && is_string($_SERVER['SERVER_NAME'])) {
        $rawHost = $_SERVER['SERVER_NAME'];
    }

    $trimmed = trim($rawHost);
    if ('' !== $trimmed && !str_contains($trimmed, '@')) {
        $host = preg_replace('/:\d+$/', '', $trimmed);
        if (is_string($host) && 1 === preg_match('/^[A-Za-z0-9.-]+$/D', $host)) {
            foreach ($allowedHostnames as $allowed) {
                if (0 === strcasecmp($allowed, $host)) {
                    return $allowed;
                }
            }
        }
    }

    return $allowedHostnames[0];
}
