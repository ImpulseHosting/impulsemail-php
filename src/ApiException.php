<?php

declare(strict_types=1);

namespace ImpulseMail\Sdk;

use RuntimeException;

class ApiException extends RuntimeException
{
    /** @var array<string, string> */
    private array $headers;
    private mixed $responseBody;
    private string $errorCode;
    private string $detail;
    private int $statusCode;
    private ?int $retryAfter;

    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        string $message,
        int $statusCode,
        string $errorCode = 'api_error',
        string $detail = '',
        mixed $responseBody = null,
        array $headers = [],
    ) {
        parent::__construct($message, $statusCode);
        $this->statusCode = $statusCode;
        $this->errorCode = $errorCode;
        $this->detail = $detail;
        $this->responseBody = $responseBody;
        $this->headers = $headers;

        $ra = $headers['retry-after'] ?? null;
        $this->retryAfter = ($ra !== null && ctype_digit(trim($ra))) ? (int) trim($ra) : null;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    public function getDetail(): string
    {
        return $this->detail;
    }

    public function getResponseBody(): mixed
    {
        return $this->responseBody;
    }

    /** @return array<string, string> */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function getRetryAfter(): ?int
    {
        return $this->retryAfter;
    }
}
