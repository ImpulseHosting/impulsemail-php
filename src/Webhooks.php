<?php

declare(strict_types=1);

namespace ImpulseMail\Sdk;

use InvalidArgumentException;

final class Webhooks
{
    public const DEFAULT_TOLERANCE_SECONDS = 300;
    private const SIGNATURE_PREFIX = 'sha256=';

    /**
     * Compute the X-Impulse-Signature header value (`sha256=<hex>`) matching the
     * mail gateway's `webhook_signature()` implementation:
     * HMAC-SHA256(secret, "<timestamp>." . rawBody).
     */
    public static function sign(string $rawBody, string|int $timestamp, string $secret): string
    {
        $ts = self::parseTimestamp($timestamp);
        if ($ts === null) {
            throw new InvalidArgumentException('Invalid webhook timestamp');
        }
        if ($secret === '') {
            throw new InvalidArgumentException('Webhook signing secret is required');
        }

        $digest = hash_hmac('sha256', $ts . '.' . $rawBody, $secret);
        return self::SIGNATURE_PREFIX . $digest;
    }

    /**
     * Verify a webhook signature using constant-time comparison and a timestamp replay window.
     */
    public static function verify(
        string $rawBody,
        string|int $timestamp,
        string $signature,
        string $secret,
        int $toleranceSeconds = self::DEFAULT_TOLERANCE_SECONDS,
        ?int $now = null,
    ): bool {
        if ($secret === '' || !str_starts_with($signature, self::SIGNATURE_PREFIX)) {
            return false;
        }
        $ts = self::parseTimestamp($timestamp);
        if ($ts === null) {
            return false;
        }
        if ($toleranceSeconds < 0) {
            return false;
        }
        if ($toleranceSeconds > 0) {
            $current = $now ?? time();
            if (abs($current - $ts) > $toleranceSeconds) {
                return false;
            }
        }

        $expected = self::sign($rawBody, $ts, $secret);
        return hash_equals($expected, trim($signature));
    }

    /**
     * Convenience helper that reads X-Impulse-Timestamp and X-Impulse-Signature
     * case-insensitively from an HTTP headers map.
     *
     * @param array<string, string|array<int, string>> $headers
     */
    public static function verifyHeaders(
        string $rawBody,
        array $headers,
        string $secret,
        int $toleranceSeconds = self::DEFAULT_TOLERANCE_SECONDS,
        ?int $now = null,
    ): bool {
        $ts = '';
        $sig = '';
        foreach ($headers as $name => $value) {
            $lower = strtolower((string) $name);
            $val = is_array($value) ? (string) ($value[0] ?? '') : (string) $value;
            if ($lower === 'x-impulse-timestamp') {
                $ts = $val;
            } elseif ($lower === 'x-impulse-signature') {
                $sig = $val;
            }
        }

        return self::verify($rawBody, $ts, $sig, $secret, $toleranceSeconds, $now);
    }

    private static function parseTimestamp(string|int $timestamp): ?int
    {
        if (is_int($timestamp)) {
            return $timestamp > 0 ? $timestamp : null;
        }
        $trimmed = trim($timestamp);
        if ($trimmed === '' || !ctype_digit($trimmed)) {
            return null;
        }
        $parsed = (int) $trimmed;
        return $parsed > 0 ? $parsed : null;
    }
}
