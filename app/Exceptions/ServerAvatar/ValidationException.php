<?php

namespace App\Exceptions\ServerAvatar;

class ValidationException extends ApiException
{
    public function __construct(string $message, public readonly array $errors)
    {
        parent::__construct($message);
    }

    public function getErrors(): array
    {
        return $this->errors;
    }
}
