<?php

declare(strict_types=1);

namespace App;

final class ArticleValidator
{
    private const REQUIRED_STRINGS = ['title', 'content', 'author'];

    /**
     * Returns only the editable fields, or throws a 422 listing every problem.
     *
     * @param array<string, mixed> $input
     * @return array{title: string, content: string, author: string}
     */
    public function validate(array $input): array
    {
        $valid = [];
        $errors = [];

        foreach (self::REQUIRED_STRINGS as $field) {
            if (!array_key_exists($field, $input)) {
                $errors[$field] = 'This field is required.';
            } elseif (!is_string($input[$field])) {
                $errors[$field] = 'This field must be a string.';
            } elseif (trim($input[$field]) === '') {
                $errors[$field] = 'This field must not be empty.';
            } else {
                $valid[$field] = $input[$field];
            }
        }

        if ($errors !== []) {
            throw new HttpException(422, 'Validation failed.', $errors);
        }

        return $valid;
    }
}
