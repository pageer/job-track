<?php

declare(strict_types=1);

namespace App\Ai;

/**
 * Thrown by the chat agent when a turn cannot be completed.
 *
 * The status code is the one the HTTP API should return: 422 for bad input,
 * 404 for a conversation the user does not own, 429 when OpenRouter is rate
 * limiting, 502 for upstream failures and 503 when the feature is not
 * configured. `isRetryable()` tells the agent whether another configured model
 * may be tried for the same request.
 */
final class ChatException extends \RuntimeException
{
    public function __construct(
        string $message,
        private readonly int $statusCode = 502,
        private readonly bool $retryable = false,
        private readonly ?int $retryAfterSeconds = null,
        private readonly ?int $conversationId = null,
    ) {
        parent::__construct($message);
    }

    /**
     * Copy of this exception carrying the conversation a failed turn wrote to,
     * so clients can continue it instead of starting over.
     */
    public function withConversationId(int $conversationId): self
    {
        return new self(
            $this->getMessage(),
            $this->statusCode,
            $this->retryable,
            $this->retryAfterSeconds,
            $conversationId,
        );
    }

    public static function invalid(string $message): self
    {
        return new self($message, 422);
    }

    public static function notFound(string $message): self
    {
        return new self($message, 404);
    }

    public static function configuration(string $message): self
    {
        return new self($message, 503);
    }

    public static function rateLimited(string $message, ?int $retryAfterSeconds = null): self
    {
        return new self($message, 429, true, $retryAfterSeconds);
    }

    public static function upstream(string $message, bool $retryable = false): self
    {
        return new self($message, 502, $retryable);
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function isConfigurationProblem(): bool
    {
        return 503 === $this->statusCode;
    }

    public function isRetryable(): bool
    {
        return $this->retryable;
    }

    public function getRetryAfterSeconds(): ?int
    {
        return $this->retryAfterSeconds;
    }

    public function getConversationId(): ?int
    {
        return $this->conversationId;
    }
}
