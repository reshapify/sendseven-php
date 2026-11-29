<?php

declare(strict_types=1);

namespace Reshapify\SendSeven\Http;

/**
 * When and how long to wait before trying a request again.
 *
 * Rate-limited (429) and server-error (5xx) responses are retried, as are
 * connection failures. A request is only retried when repeating it is safe:
 * GET, PUT and DELETE always, POST and PATCH only with an Idempotency-Key.
 */
final readonly class RetryPolicy
{
    public int $maxAttempts;

    public int $baseDelayMilliseconds;

    public int $maxDelayMilliseconds;

    public function __construct(
        int $maxAttempts = 3,
        int $baseDelayMilliseconds = 500,
        int $maxDelayMilliseconds = 20_000,
    ) {
        $this->maxAttempts = max(1, $maxAttempts);
        $this->baseDelayMilliseconds = max(0, $baseDelayMilliseconds);
        $this->maxDelayMilliseconds = max(0, $maxDelayMilliseconds);
    }

    public static function none(): self
    {
        return new self(maxAttempts: 1);
    }

    public function shouldRetry(Request $request, ?Response $response, int $attempt): bool
    {
        if ($attempt >= $this->maxAttempts || ! $this->isSafeToRepeat($request)) {
            return false;
        }

        return ! $response instanceof Response || $response->status === 429 || $response->status >= 500;
    }

    /**
     * Honours Retry-After (seconds or RFC 9110 HTTP-date) when SendSeven sends
     * it, otherwise backs off exponentially with jitter so many clients don't
     * retry in step.
     */
    public function delayMilliseconds(int $attempt, ?Response $response): int
    {
        $retryAfterSeconds = self::parseRetryAfterSeconds($response?->header('retry-after'));

        if ($retryAfterSeconds !== null) {
            return max(0, min((int) ($retryAfterSeconds * 1000), $this->maxDelayMilliseconds));
        }

        $exponential = $this->baseDelayMilliseconds * (2 ** max(0, $attempt - 1));
        $jitter = $this->baseDelayMilliseconds > 0 ? random_int(0, $this->baseDelayMilliseconds) : 0;

        return min($exponential + $jitter, $this->maxDelayMilliseconds);
    }

    /**
     * Parse an RFC 9110 Retry-After value (delta-seconds or HTTP-date).
     */
    public static function parseRetryAfterSeconds(?string $value): ?float
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return null;
        }

        if (is_numeric($trimmed)) {
            return max(0.0, (float) $trimmed);
        }

        $timestamp = strtotime($trimmed);

        return $timestamp === false ? null : max(0.0, (float) ($timestamp - time()));
    }

    private function isSafeToRepeat(Request $request): bool
    {
        return $request->method->isIdempotent() || $request->header('Idempotency-Key') !== null;
    }
}
