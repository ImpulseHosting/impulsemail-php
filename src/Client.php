<?php

declare(strict_types=1);

namespace ImpulseMail\Sdk;

use InvalidArgumentException;
use JsonException;

final class Client
{
    private const DEFAULT_TIMEOUT_MS = 30000;
    private const SDK_USER_AGENT = 'impulsemail-php/0.1.0';

    private string $apiKey;
    private string $baseUrl;
    private int $timeoutMs;
    /** @var callable|null */
    private $transport;
    /** @var array<string, string> */
    private array $defaultHeaders;

    public readonly Emails $emails;
    public readonly Templates $templates;
    public readonly Domains $domains;
    public readonly Webhooks $webhooks;

    /**
     * @param string|null $apiKey Bearer API key (falls back to IMPULSEMAIL_API_KEY).
     * @param string|null $baseUrl Base server URL, e.g. "https://mail.example.com" (falls back to IMPULSEMAIL_BASE_URL).
     * @param int $timeoutMs Request timeout in milliseconds (default: 30000).
     * @param callable|null $transport Optional HTTP transport callable for testing:
     *   `fn(string $method, string $url, array $headers, ?string $body, int $timeoutMs): array{status:int, headers:array<string,string>, body:string}`
     * @param array<string, string> $defaultHeaders Additional headers merged into every request.
     */
    public function __construct(
        ?string $apiKey = null,
        ?string $baseUrl = null,
        int $timeoutMs = self::DEFAULT_TIMEOUT_MS,
        ?callable $transport = null,
        array $defaultHeaders = [],
    ) {
        $resolvedKey = trim((string) ($apiKey ?? (getenv('IMPULSEMAIL_API_KEY') ?: '')));
        $resolvedUrl = trim((string) ($baseUrl ?? (getenv('IMPULSEMAIL_BASE_URL') ?: '')));
        if ($resolvedUrl === '') {
            $resolvedUrl = 'https://api.impulsemail.io';
        }

        if ($resolvedKey === '') {
            throw new InvalidArgumentException('API key is required (pass $apiKey or set IMPULSEMAIL_API_KEY)');
        }

        $this->apiKey = $resolvedKey;
        $this->baseUrl = self::normalizeBaseUrl($resolvedUrl);
        $this->timeoutMs = $timeoutMs;
        $this->transport = $transport;
        $this->defaultHeaders = $defaultHeaders;

        $this->emails = new Emails($this);
        $this->templates = new Templates($this);
        $this->domains = new Domains($this);
        $this->webhooks = new Webhooks();
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string> $extraHeaders
     * @return array<string, mixed>
     */
    public function request(string $method, string $path, ?array $body = null, array $extraHeaders = []): array
    {
        $url = $this->baseUrl . $path;
        $headers = array_merge(
            [
                'Accept' => 'application/json',
                'Authorization' => 'Bearer ' . $this->apiKey,
                'User-Agent' => self::SDK_USER_AGENT,
            ],
            $this->defaultHeaders,
            $extraHeaders,
        );

        $encodedBody = null;
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
            try {
                $encodedBody = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            } catch (JsonException $e) {
                throw new InvalidArgumentException('Failed to JSON-encode request payload: ' . $e->getMessage(), 0, $e);
            }
        }

        if ($this->transport !== null) {
            $response = ($this->transport)($method, $url, $headers, $encodedBody, $this->timeoutMs);
        } else {
            $response = $this->curlRequest($method, $url, $headers, $encodedBody);
        }

        $status = (int) ($response['status'] ?? 0);
        $rawBody = (string) ($response['body'] ?? '');
        $respHeaders = [];
        foreach (($response['headers'] ?? []) as $k => $v) {
            $respHeaders[strtolower((string) $k)] = (string) $v;
        }

        $decoded = null;
        if ($rawBody !== '') {
            $json = json_decode($rawBody, true);
            $decoded = (json_last_error() === JSON_ERROR_NONE) ? $json : $rawBody;
        }

        if ($status < 200 || $status >= 300) {
            $code = (is_array($decoded) && isset($decoded['error']) && is_string($decoded['error']))
                ? $decoded['error']
                : 'http_' . $status;
            $detail = (is_array($decoded) && isset($decoded['detail']) && is_string($decoded['detail']))
                ? $decoded['detail']
                : (is_string($decoded) ? $decoded : '');
            $message = $detail !== ''
                ? sprintf('%s: %s (HTTP %d)', $code, $detail, $status)
                : sprintf('%s (HTTP %d)', $code, $status);

            throw new ApiException($message, $status, $code, $detail, $decoded, $respHeaders);
        }

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param array<string, string> $headers
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    private function curlRequest(string $method, string $url, array $headers, ?string $body): array
    {
        if (!function_exists('curl_init')) {
            throw new ApiException('ext-curl is required for HTTP transport', 0, 'transport_unavailable');
        }

        $ch = curl_init($url);
        if ($ch === false) {
            throw new ApiException('Failed to initialize cURL handle', 0, 'network_error');
        }

        $headerLines = [];
        foreach ($headers as $k => $v) {
            $headerLines[] = $k . ': ' . $v;
        }

        $respHeaders = [];
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_TIMEOUT_MS => max(1, $this->timeoutMs),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$respHeaders): int {
                $len = strlen($line);
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $respHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return $len;
            },
        ]);

        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $rawBody = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if ($rawBody === false) {
            $code = ($errno === CURLE_OPERATION_TIMEDOUT) ? 'timeout' : 'network_error';
            throw new ApiException(
                sprintf('Transport error calling %s %s: %s', $method, $url, $error),
                0,
                $code,
                $error,
            );
        }

        return [
            'status' => $status,
            'headers' => $respHeaders,
            'body' => (string) $rawBody,
        ];
    }

    private static function normalizeBaseUrl(string $rawUrl): string
    {
        $clean = rtrim(trim($rawUrl), '/');
        if (str_ends_with($clean, '/v1')) {
            $clean = rtrim(substr($clean, 0, -3), '/');
        }
        return $clean;
    }
}
