<?php

declare(strict_types=1);

namespace App;

final class Response
{
    /**
     * @param array<string, string> $headers
     * @param string|null $contentType When set, $data is sent as is instead of as JSON
     */
    public function __construct(
        public readonly int $status,
        public readonly mixed $data = null,
        public readonly array $headers = [],
        public readonly ?string $contentType = null,
    ) {
    }

    public static function error(HttpException $e): self
    {
        $error = ['message' => $e->getMessage()];
        if ($e->errors !== []) {
            $error['fields'] = $e->errors;
        }

        return new self($e->status, ['error' => $error], $e->headers);
    }

    public function body(): string
    {
        if ($this->status === 204) {
            return '';
        }

        if ($this->contentType !== null) {
            return (string) $this->data;
        }

        return json_encode($this->data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
