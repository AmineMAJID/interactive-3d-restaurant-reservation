<?php

namespace App\Service;

final class BookingException extends \RuntimeException
{
    /** @param array<string, string> $errors */
    public function __construct(
        string $message,
        public readonly int $status = 422,
        public readonly array $errors = [],
    ) {
        parent::__construct($message);
    }
}
