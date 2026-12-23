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

namespace ReCaptcha\RequestMethod;

/**
 * Convenience wrapper around native socket and file functions to allow for
 * mocking.
 *
 * @deprecated since 1.6.0; the 1.x series is end-of-life. Upgrade to google/recaptcha ^2.4 (PHP >=8.4).
 */
class Socket
{
    private $handle;

    /**
     * fsockopen.
     *
     * @see http://php.net/fsockopen
     *
     * @param string $hostname
     * @param int    $port
     * @param int    $errno
     * @param string $errstr
     * @param float  $timeout
     *
     * @return resource
     */
    public function fsockopen($hostname, $port = -1, &$errno = 0, &$errstr = '', $timeout = null)
    {
        $effectiveTimeout = is_null($timeout) ? (float) ini_get('default_socket_timeout') : (float) $timeout;

        if (is_string($hostname) && (0 === strncasecmp($hostname, 'ssl://', 6) || 0 === strncasecmp($hostname, 'tls://', 6))) {
            $target = substr($hostname, 6);
            if ($port > 0) {
                $target .= ':'.$port;
            }
            $context = stream_context_create([
                'ssl' => [
                    'verify_peer' => true,
                    'verify_peer_name' => true,
                    'allow_self_signed' => false,
                    'SNI_enabled' => true,
                    'crypto_method' => STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT,
                ],
            ]);
            $this->handle = stream_socket_client(
                'tls://'.$target,
                $errno,
                $errstr,
                $effectiveTimeout,
                STREAM_CLIENT_CONNECT,
                $context
            );
        } else {
            $this->handle = fsockopen($hostname, $port, $errno, $errstr, $effectiveTimeout);
        }

        if (false != $this->handle && 0 === $errno && '' === $errstr) {
            if (is_finite($effectiveTimeout) && $effectiveTimeout > 0) {
                $seconds = (int) floor($effectiveTimeout);
                $microseconds = (int) round(($effectiveTimeout - $seconds) * 1000000);
                if ($microseconds >= 1000000) {
                    ++$seconds;
                    $microseconds = 0;
                }
                if (false === stream_set_timeout($this->handle, $seconds, $microseconds)) {
                    fclose($this->handle);
                    $this->handle = false;

                    return false;
                }
            }

            return $this->handle;
        }

        if (is_resource($this->handle)) {
            fclose($this->handle);
            $this->handle = false;
        }

        return false;
    }

    /**
     * fwrite.
     *
     * @see http://php.net/fwrite
     *
     * @param string $string
     * @param int    $length
     *
     * @return bool|int
     */
    public function fwrite($string, $length = null)
    {
        return fwrite($this->handle, $string, is_null($length) ? strlen($string) : $length);
    }

    /**
     * fgets.
     *
     * @see http://php.net/fgets
     *
     * @param int $length
     *
     * @return string
     */
    public function fgets($length = null)
    {
        return fgets($this->handle, $length);
    }

    /**
     * feof.
     *
     * @see http://php.net/feof
     *
     * @return bool
     */
    public function feof()
    {
        return feof($this->handle);
    }

    /**
     * fclose.
     *
     * @see http://php.net/fclose
     *
     * @return bool
     */
    public function fclose()
    {
        return fclose($this->handle);
    }
}
