<?php

declare(strict_types=1);

namespace App;

use DateTimeImmutable;
use JsonSerializable;

final class Article implements JsonSerializable
{
    public function __construct(
        public readonly int $id,
        public readonly string $title,
        public readonly string $content,
        public readonly string $author,
        public readonly DateTimeImmutable $createdAt,
    ) {
    }

    /** @return array<string, int|string> */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'content' => $this->content,
            'author' => $this->author,
            'created_at' => $this->createdAt->format(DATE_ATOM),
        ];
    }
}
