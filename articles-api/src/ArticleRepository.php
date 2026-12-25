<?php

declare(strict_types=1);

namespace App;

use DateTimeImmutable;
use DateTimeZone;

/** Stores articles in a PHP array, indexed by article id. */
final class ArticleRepository
{
    /** @var array<int, Article> */
    private array $articles = [];

    private int $nextId = 1;

    /** @return list<Article> */
    public function all(): array
    {
        // After a delete the keys have gaps, and json_encode() would turn the
        // array into a JSON object. array_values() guarantees a JSON list.
        return array_values($this->articles);
    }

    public function find(int $id): ?Article
    {
        return $this->articles[$id] ?? null;
    }

    public function create(string $title, string $content, string $author): Article
    {
        $createdAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $article = new Article($this->nextId++, $title, $content, $author, $createdAt);

        return $this->articles[$article->id] = $article;
    }

    /** Replaces the editable fields; id and created_at never change. */
    public function update(Article $article, string $title, string $content, string $author): Article
    {
        return $this->articles[$article->id] =
            new Article($article->id, $title, $content, $author, $article->createdAt);
    }

    public function delete(int $id): void
    {
        unset($this->articles[$id]);
    }
}
