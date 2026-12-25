<?php

declare(strict_types=1);

namespace App;

use RuntimeException;

/** An error that maps directly to an HTTP error response. */
final class HttpException extends RuntimeException
{
    /**
     * @param array<string, string> $errors  Validation messages, by field name
     * @param array<string, string> $headers Extra response headers
     */
    public function __construct(
        public readonly int $status,
        string $message,
        public readonly array $errors = [],
        public readonly array $headers = [],
    ) {
        parent::__construct($message);
    }
}
