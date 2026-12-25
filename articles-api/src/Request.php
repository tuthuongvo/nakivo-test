<?php

declare(strict_types=1);

namespace App;

use JsonException;
use stdClass;

final class Request
{
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly string $body = '',
    ) {
    }

    /** @return array<string, mixed> */
    public function json(): array
    {
        try {
            $data = json_decode($this->body, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new HttpException(400, 'Request body must be valid JSON.');
        }

        // Decoding to an object lets us tell {} apart from [], "text", 1 and null.
        if (!$data instanceof stdClass) {
            throw new HttpException(400, 'Request body must be a JSON object.');
        }

        return (array) $data;
    }
}
