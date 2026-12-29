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

/**
 * reCAPTCHA client.
 */
class ReCaptcha
{
    /**
     * Version of this client library.
     *
     * @var string
     */
    public const VERSION = 'php_2.5.0';

    /**
     * URL for reCAPTCHA siteverify API.
     *
     * @var string
     */
    public const SITE_VERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';

    /**
     * Alternative global URL for reCAPTCHA siteverify API when www.google.com is not accessible.
     *
     * @var string
     */
    public const SITE_VERIFY_URL_ALTERNATIVE = 'https://www.recaptcha.net/recaptcha/api/siteverify';

    /**
     * User response token parameter name.
     *
     * @var string
     */
    public const RESPONSE_KEY = 'g-recaptcha-response';

    /**
     * Invalid JSON received.
     *
     * @var string
     */
    public const E_INVALID_JSON = 'invalid-json';

    /**
     * Could not connect to service.
     *
     * @var string
     */
    public const E_CONNECTION_FAILED = 'connection-failed';

    /**
     * Did not receive a 200 from the service.
     *
     * @var string
     */
    public const E_BAD_RESPONSE = 'bad-response';

    /**
     * Not a success, but no error codes received!
     *
     * @var string
     */
    public const E_UNKNOWN_ERROR = 'unknown-error';

    /**
     * The secret parameter is missing.
     *
     * @var string
     */
    public const E_MISSING_INPUT_SECRET = 'missing-input-secret';

    /**
     * The secret parameter is invalid or malformed.
     *
     * @var string
     */
    public const E_INVALID_INPUT_SECRET = 'invalid-input-secret';

    /**
     * ReCAPTCHA response not provided.
     *
     * @var string
     */
    public const E_MISSING_INPUT_RESPONSE = 'missing-input-response';

    /**
     * The response parameter is invalid or malformed.
     *
     * @var string
     */
    public const E_INVALID_INPUT_RESPONSE = 'invalid-input-response';

    /**
     * The request is invalid or malformed.
     *
     * @var string
     */
    public const E_BAD_REQUEST = 'bad-request';

    /**
     * The response is no longer valid: either is too old or has been used previously.
     *
     * @var string
     */
    public const E_TIMEOUT_OR_DUPLICATE = 'timeout-or-duplicate';

    /**
     * Expected hostname did not match.
     *
     * @var string
     */
    public const E_HOSTNAME_MISMATCH = 'hostname-mismatch';

    /**
     * Expected APK package name did not match.
     *
     * @deprecated SafetyNet reCAPTCHA for Android was shut down in Q3 2025; use google/cloud-recaptcha-enterprise for Android apps. Scheduled for removal in 3.0.0.
     *
     * @var string
     */
    public const E_APK_PACKAGE_NAME_MISMATCH = 'apk_package_name-mismatch';

    /**
     * Expected action did not match.
     *
     * @var string
     */
    public const E_ACTION_MISMATCH = 'action-mismatch';

    /**
     * Score threshold not met.
     *
     * @var string
     */
    public const E_SCORE_THRESHOLD_NOT_MET = 'score-threshold-not-met';

    /**
     * Challenge timeout.
     *
     * @var string
     */
    public const E_CHALLENGE_TIMEOUT = 'challenge-timeout';

    /**
     * Shared secret for the site.
     */
    private readonly string $secret;

    /**
     * Method used to communicate with service. Defaults to CurlPost when cURL is available, otherwise Post.
     */
    private readonly RequestMethod $requestMethod;

    private ?string $hostname = null;
    private ?string $apkPackageName = null;
    private ?string $action = null;
    private ?float $threshold = null;
    private ?int $timeoutSeconds = null;

    /**
     * Create a configured instance to use the reCAPTCHA service.
     *
     * @param string             $secret        the shared key between your site and reCAPTCHA
     * @param null|RequestMethod $requestMethod method used to send the request. Defaults to CurlPost (or Post if cURL is unavailable).
     *
     * @throws \RuntimeException if $secret is invalid
     */
    public function __construct(#[\SensitiveParameter] string $secret, ?RequestMethod $requestMethod = null)
    {
        if ('' === $secret) {
            throw new \RuntimeException('No secret provided');
        }

        $this->secret = $secret;

        if (null !== $requestMethod) {
            $this->requestMethod = $requestMethod;
        } elseif (
            function_exists('curl_version')
            && function_exists('curl_init')
            && function_exists('curl_setopt_array')
            && function_exists('curl_exec')
            && function_exists('curl_getinfo')
        ) {
            $this->requestMethod = new RequestMethod\CurlPost();
        } else {
            $this->requestMethod = new RequestMethod\Post();
        }
    }

    /**
     * Keep the secret out of var_dump() and print_r() output.
     *
     * @return array<mixed>
     */
    public function __debugInfo(): array
    {
        return ['secret' => new \SensitiveParameterValue($this->secret)] + get_object_vars($this);
    }

    /**
     * Calls the reCAPTCHA siteverify API to verify whether the user passes the
     * CAPTCHA test and, when siteverify succeeds, runs any configured additional checks.
     *
     * @param string      $response the user response token provided by reCAPTCHA, verifying the user on your site
     * @param null|string $remoteIp the end user's IP address
     *
     * @return Response response from the service
     */
    public function verify(string $response, ?string $remoteIp = null): Response
    {
        // Discard empty solution submissions
        if ('' === $response) {
            return new Response(false, [self::E_MISSING_INPUT_RESPONSE]);
        }

        $params = new RequestParameters($this->secret, $response, $remoteIp, self::VERSION);
        $rawResponse = $this->requestMethod->submit($params);
        $initialResponse = Response::fromJson($rawResponse);
        if (!$initialResponse->isSuccess()) {
            return $initialResponse;
        }

        $validationErrors = [];

        if (null !== $this->hostname && ('' === $this->hostname || 0 !== strcasecmp($this->hostname, $initialResponse->getHostname()))) {
            $validationErrors[] = self::E_HOSTNAME_MISMATCH;
        }

        if (null !== $this->apkPackageName && ('' === $this->apkPackageName || 0 !== strcasecmp($this->apkPackageName, $initialResponse->getApkPackageName()))) {
            $validationErrors[] = self::E_APK_PACKAGE_NAME_MISMATCH;
        }

        if (null !== $this->action && ('' === $this->action || 0 !== strcasecmp($this->action, $initialResponse->getAction()))) {
            $validationErrors[] = self::E_ACTION_MISMATCH;
        }

        $score = $initialResponse->getScore();
        if (null !== $this->threshold && (is_nan($this->threshold) || $this->threshold < 0.0 || $this->threshold > 1.0 || null === $score || $this->threshold > $score)) {
            $validationErrors[] = self::E_SCORE_THRESHOLD_NOT_MET;
        }

        if (null !== $this->timeoutSeconds) {
            $challengeTs = self::parseChallengeTimestamp($initialResponse->getChallengeTs());

            if (null === $challengeTs || $challengeTs <= 0 || $this->timeoutSeconds < 0 || time() - $challengeTs > $this->timeoutSeconds) {
                $validationErrors[] = self::E_CHALLENGE_TIMEOUT;
            }
        }

        if ([] === $validationErrors) {
            return $initialResponse;
        }

        return new Response(
            false,
            array_merge($initialResponse->getErrorCodes(), $validationErrors),
            $initialResponse->getHostname(),
            $initialResponse->getChallengeTs(),
            $initialResponse->getApkPackageName(),
            $initialResponse->getScore(),
            $initialResponse->getAction()
        );
    }

    /**
     * Provide a hostname to match against in verify()
     * This should be without a protocol or trailing slash, e.g. www.google.com.
     *
     * @param string $hostname Expected hostname
     *
     * @return ReCaptcha Current instance for fluent interface
     */
    public function setExpectedHostname(string $hostname): self
    {
        $this->hostname = $hostname;

        return $this;
    }

    /**
     * Return a new instance with the expected hostname configured without mutating the current instance.
     *
     * @param string $hostname Expected hostname
     *
     * @return ReCaptcha Cloned instance with the expected hostname set
     */
    public function withExpectedHostname(string $hostname): self
    {
        $clone = clone $this;

        return $clone->setExpectedHostname($hostname);
    }

    /**
     * Provide an APK package name to match against in verify().
     *
     * @deprecated SafetyNet reCAPTCHA for Android was shut down in Q3 2025; use google/cloud-recaptcha-enterprise for Android apps. Scheduled for removal in 3.0.0.
     *
     * @param string $apkPackageName Expected APK package name
     *
     * @return ReCaptcha Current instance for fluent interface
     */
    public function setExpectedApkPackageName(string $apkPackageName): self
    {
        $this->apkPackageName = $apkPackageName;

        return $this;
    }

    /**
     * Return a new instance with the expected APK package name configured without mutating the current instance.
     *
     * @deprecated SafetyNet reCAPTCHA for Android was shut down in Q3 2025; use google/cloud-recaptcha-enterprise for Android apps. Scheduled for removal in 3.0.0.
     *
     * @param string $apkPackageName Expected APK package name
     *
     * @return ReCaptcha Cloned instance with the expected APK package name set
     */
    public function withExpectedApkPackageName(string $apkPackageName): self
    {
        $clone = clone $this;

        return $clone->setExpectedApkPackageName($apkPackageName);
    }

    /**
     * Provide an action to match against in verify()
     * This should be set per page.
     *
     * @param string $action Expected action
     *
     * @return ReCaptcha Current instance for fluent interface
     */
    public function setExpectedAction(string $action): self
    {
        $this->action = $action;

        return $this;
    }

    /**
     * Return a new instance with the expected action configured without mutating the current instance.
     *
     * @param string $action Expected action
     *
     * @return ReCaptcha Cloned instance with the expected action set
     */
    public function withExpectedAction(string $action): self
    {
        $clone = clone $this;

        return $clone->setExpectedAction($action);
    }

    /**
     * Provide a threshold to meet or exceed in verify()
     * Threshold should be a float between 0 and 1 which will be tested as response >= threshold.
     *
     * @param float $threshold Expected threshold
     *
     * @return ReCaptcha Current instance for fluent interface
     */
    public function setScoreThreshold(float $threshold): self
    {
        $this->threshold = $threshold;

        return $this;
    }

    /**
     * Return a new instance with the score threshold configured without mutating the current instance.
     *
     * @param float $threshold Expected threshold
     *
     * @return ReCaptcha Cloned instance with the score threshold set
     */
    public function withScoreThreshold(float $threshold): self
    {
        $clone = clone $this;

        return $clone->setScoreThreshold($threshold);
    }

    /**
     * Provide a timeout in seconds to test against the challenge timestamp in verify().
     *
     * @param int $timeoutSeconds Maximum time (seconds) elapsed since the challenge timestamp
     *
     * @return ReCaptcha Current instance for fluent interface
     */
    public function setChallengeTimeout(int $timeoutSeconds): self
    {
        $this->timeoutSeconds = $timeoutSeconds;

        return $this;
    }

    /**
     * Return a new instance with the challenge timeout configured without mutating the current instance.
     *
     * @param int $timeoutSeconds Maximum time (seconds) elapsed since the challenge timestamp
     *
     * @return ReCaptcha Cloned instance with the challenge timeout set
     */
    public function withChallengeTimeout(int $timeoutSeconds): self
    {
        $clone = clone $this;

        return $clone->setChallengeTimeout($timeoutSeconds);
    }

    /**
     * Parse an RFC 3339 / ISO-8601 challenge timestamp with an explicit timezone offset.
     */
    private static function parseChallengeTimestamp(string $challengeTs): ?int
    {
        // createFromFormat() throws on a NUL byte and takes timezone names for "P", so check the shape first.
        if (1 !== preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-](?:[01]\d|2[0-3]):?[0-5]\d)$/D', $challengeTs)) {
            return null;
        }

        foreach ([\DateTimeInterface::ATOM, 'Y-m-d\TH:i:s.uP'] as $format) {
            $parsed = \DateTimeImmutable::createFromFormat($format, $challengeTs);
            if (false !== $parsed && false === \DateTimeImmutable::getLastErrors()) {
                return $parsed->getTimestamp();
            }
        }

        return null;
    }
}
