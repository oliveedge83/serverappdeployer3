<?php

namespace App\Exceptions\ServerAvatar;

class RateLimitException extends ApiException
{
    public function __construct(string $message, public readonly ?int $retryAfter = null)
    {
        parent::__construct($message);
    }

    public function getRetryAfter(): ?int
    {
        return $this->retryAfter;
    }
}
