<?php

declare(strict_types=1);

namespace ImpulseMail\Sdk;

use InvalidArgumentException;
use JsonException;
use RuntimeException;

final class Client
{
    private const DEFAULT_TIMEOUT_MS = 30000;
    private const SDK_USER_AGENT = 'impulsemail-php/0.3.0';

    /** @var \WeakMap<object, string>|null Stored off-instance keyed by an empty token object so var_export()/serialize() never expose the key while __clone() can safely copy it. */
    private static ?\WeakMap $keyStore = null;

    private object $keyToken;
    private string $baseUrl;
    private int $timeoutMs;
    /** @var callable|null */
    private $transport;
    /** @var array<string, string> */
    private array $defaultHeaders;

    // Non-readonly so __clone() can safely rebind sub-services on PHP 8.1 and 8.2
    // as well as PHP 8.3+ (PHP 8.1/8.2 forbid modifying readonly properties in __clone).
    public Emails $emails;
    public Templates $templates;
    public Domains $domains;
    public Webhooks $webhooks;
    public Events $events;
    public Suppressions $suppressions;
    public Dmarc $dmarc;
    public Settings $settings;
    public Reports $reports;
    public Testing $testing;
    public Credentials $credentials;
    public Inbound $inbound;
    public Team $team;

    /**
     * @param string|null $apiKey Bearer API key (falls back to IMPULSEMAIL_API_KEY).
     * @param string|null $baseUrl Base server URL, e.g. "https://mail.example.com" (falls back to IMPULSEMAIL_BASE_URL).
     * @param int $timeoutMs Request timeout in milliseconds (default: 30000).
     * @param callable|null $transport Optional HTTP transport callable for testing:
     *   `fn(string $method, string $url, array $headers, ?string $body, int $timeoutMs): array{status:int, headers:array<string,string>, body:string}`
     * @param array<string, string> $defaultHeaders Additional headers merged into every request.
     */
    public function __construct(
        #[\SensitiveParameter]
        ?string $apiKey = null,
        ?string $baseUrl = null,
        int $timeoutMs = self::DEFAULT_TIMEOUT_MS,
        ?callable $transport = null,
        array $defaultHeaders = [],
        bool $allowInsecureHttp = false,
    ) {
        $resolvedKey = trim((string) ($apiKey ?? (getenv('IMPULSEMAIL_API_KEY') ?: '')));
        $resolvedUrl = trim((string) ($baseUrl ?? (getenv('IMPULSEMAIL_BASE_URL') ?: '')));
        if ($resolvedUrl === '') {
            $resolvedUrl = 'https://api.impulsemail.io';
        }

        if ($resolvedKey === '') {
            throw new InvalidArgumentException('API key is required (pass $apiKey or set IMPULSEMAIL_API_KEY)');
        }

        if (self::$keyStore === null) {
            self::$keyStore = new \WeakMap();
        }
        $this->keyToken = new \stdClass();
        self::$keyStore[$this->keyToken] = $resolvedKey;
        $this->baseUrl = self::normalizeBaseUrl($resolvedUrl, $allowInsecureHttp);
        $this->timeoutMs = $timeoutMs;
        $this->transport = $transport;
        $this->defaultHeaders = $defaultHeaders;

        $this->bindServices();
    }

    public function __clone(): void
    {
        $existingKey = (self::$keyStore !== null && isset($this->keyToken))
            ? (self::$keyStore[$this->keyToken] ?? '')
            : '';
        if (self::$keyStore === null) {
            self::$keyStore = new \WeakMap();
        }
        $this->keyToken = new \stdClass();
        if ($existingKey !== '') {
            self::$keyStore[$this->keyToken] = $existingKey;
        }
        $this->bindServices();
    }

    private function bindServices(): void
    {
        $this->emails = new Emails($this);
        $this->templates = new Templates($this);
        $this->domains = new Domains($this);
        $this->webhooks = new Webhooks($this);
        $this->events = new Events($this);
        $this->suppressions = new Suppressions($this);
        $this->dmarc = new Dmarc($this);
        $this->settings = new Settings($this);
        $this->reports = new Reports($this);
        $this->testing = new Testing($this);
        $this->credentials = new Credentials($this);
        $this->inbound = new Inbound($this);
        $this->team = new Team($this);
    }

    /** @param array<string, mixed> $data */
    public function __unserialize(array $data): void
    {
        throw new RuntimeException('ImpulseMail\\Sdk\\Client cannot be unserialized because API credentials are not serializable.');
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return [
            'apiKey'         => '[REDACTED]',
            'baseUrl'        => $this->baseUrl,
            'timeoutMs'      => $this->timeoutMs,
            'defaultHeaders' => array_keys($this->defaultHeaders),
        ];
    }

    /**
     * Check gateway health (`GET /healthz`).
     *
     * @return array<string, mixed>
     */
    public function health(): array
    {
        return $this->request('GET', '/healthz');
    }

    public static function safePathSegment(string $value, string $label = 'id'): string
    {
        $clean = trim($value);
        if (
            $clean === ''
            || strlen($clean) > 254
            || str_contains($clean, '..')
            || str_contains($clean, '/')
            || str_contains($clean, '\\')
            || preg_match('/[\x00-\x1f\x7f]/', $clean) === 1
        ) {
            throw new InvalidArgumentException('Invalid ' . $label);
        }
        return rawurlencode($clean);
    }

    public static function safeDomain(string $domain): string
    {
        $clean = strtolower(rtrim(trim($domain), '.'));
        if (
            $clean === ''
            || strlen($clean) > 253
            || str_contains($clean, '..')
            || str_contains($clean, '/')
            || str_contains($clean, '\\')
            || preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{2,59})$/', $clean) !== 1
        ) {
            throw new InvalidArgumentException('Invalid domain name');
        }
        return rawurlencode($clean);
    }

    public static function safeIntId(int|string $id, string $label = 'id'): string
    {
        if (is_int($id)) {
            if ($id <= 0) {
                throw new InvalidArgumentException('Invalid ' . $label);
            }
            return (string) $id;
        }
        $clean = trim($id);
        if (preg_match('/^[1-9]\d*$/', $clean) !== 1) {
            throw new InvalidArgumentException('Invalid ' . $label);
        }
        return $clean;
    }

    /**
     * @param array<string, mixed> $params
     */
    public static function buildQuery(array $params): string
    {
        $filtered = [];
        foreach ($params as $k => $v) {
            if ($v !== null && $v !== '') {
                $filtered[(string) $k] = is_bool($v) ? ($v ? 'true' : 'false') : (string) $v;
            }
        }
        if ($filtered === []) {
            return '';
        }
        return '?' . http_build_query($filtered, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string> $extraHeaders
     * @return array<string, mixed>
     */
    public function request(string $method, string $path, ?array $body = null, array $extraHeaders = []): array
    {
        $apiKey = (self::$keyStore !== null && isset($this->keyToken))
            ? (self::$keyStore[$this->keyToken] ?? '')
            : '';
        if ($apiKey === '') {
            throw new RuntimeException('API key is missing for this Client instance.');
        }
        $url = $this->baseUrl . $path;
        $headers = array_merge(
            [
                'Accept' => 'application/json',
                'Authorization' => 'Bearer ' . $apiKey,
                'User-Agent' => self::SDK_USER_AGENT,
            ],
            $this->defaultHeaders,
            $extraHeaders,
        );

        $encodedBody = null;
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
            try {
                $encodedBody = json_encode($body === [] ? new \stdClass() : $body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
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
            CURLOPT_FOLLOWLOCATION => false,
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

    private static function normalizeBaseUrl(string $rawUrl, bool $allowInsecureHttp = false): string
    {
        $clean = rtrim(trim($rawUrl), '/');
        if (str_ends_with($clean, '/v1')) {
            $clean = rtrim(substr($clean, 0, -3), '/');
        }
        $parts = @parse_url($clean);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            throw new InvalidArgumentException('Invalid baseUrl: ' . $clean);
        }
        $scheme = strtolower((string) $parts['scheme']);
        $host = strtolower(trim((string) $parts['host'], '[]'));
        $isLoopback = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
        if ($scheme !== 'https') {
            if (!($scheme === 'http' && ($isLoopback || $allowInsecureHttp))) {
                throw new InvalidArgumentException('baseUrl must use https:// (pass $allowInsecureHttp = true only for local development)');
            }
        }
        return $clean;
    }
}
