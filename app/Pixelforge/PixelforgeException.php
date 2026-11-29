<?php

namespace App\Pixelforge;

use Illuminate\Http\Client\Response;
use RuntimeException;
use Throwable;

/**
 * A failed Pixelforge API call. Branch on $errorCode (Pixelforge's `error.code`),
 * or on our own `connection_error` when the request never got a response.
 */
class PixelforgeException extends RuntimeException
{
    /** Errors where nothing was created and the same request may succeed later. */
    private const array RETRYABLE_CODES = [
        'rate_limit_exceeded',
        'concurrency_limit_exceeded',
        'overloaded',
        'connection_error',
    ];

    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly ?int $status = null,
        public readonly ?int $retryAfter = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function fromResponse(Response $response): self
    {
        $error = $response->json('error') ?? [];
        $retryAfter = $response->header('Retry-After');

        return new self(
            message: $error['message'] ?? "Pixelforge responded with HTTP {$response->status()}.",
            errorCode: $error['code'] ?? 'http_'.$response->status(),
            status: $response->status(),
            retryAfter: is_numeric($retryAfter) ? (int) $retryAfter : null,
        );
    }

    public static function connectionFailed(Throwable $previous): self
    {
        return new self(
            message: 'Could not reach Pixelforge: '.$previous->getMessage(),
            errorCode: 'connection_error',
            previous: $previous,
        );
    }

    public function isRetryable(): bool
    {
        return in_array($this->errorCode, self::RETRYABLE_CODES, true)
            || ($this->status !== null && $this->status >= 500);
    }

    /**
     * What to tell the user when we give up on submitting their generation.
     */
    public function userMessage(): string
    {
        return match ($this->errorCode) {
            'content_policy_violation' => 'Pixelforge rejected this prompt under its content policy.',
            'daily_limit_exceeded' => 'The daily generation limit has been reached. Please try again after midnight UTC.',
            'overloaded', 'rate_limit_exceeded', 'concurrency_limit_exceeded', 'connection_error' => 'Pixelforge is too busy right now. We retried several times without success; please try again in a moment.',
            'validation_failed' => 'Pixelforge did not accept these settings: '.$this->getMessage(),
            default => 'Pixelforge could not accept this generation ('.$this->errorCode.').',
        };
    }
}
