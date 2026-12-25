<?php

declare(strict_types=1);

namespace App;

/** Serves the web page and the API documentation from the public folder. */
final class StaticFiles
{
    // Only these paths are served. File names never come from the client, so a
    // path such as "/../server.php" cannot read other files.
    private const FILES = [
        '/' => ['index.html', 'text/html; charset=utf-8'],
        '/app.js' => ['app.js', 'text/javascript; charset=utf-8'],
        '/style.css' => ['style.css', 'text/css; charset=utf-8'],
        '/docs' => ['docs.html', 'text/html; charset=utf-8'],
        '/openapi.json' => ['openapi.json', 'application/json; charset=utf-8'],
    ];

    public function __construct(private readonly string $directory)
    {
    }

    public function find(string $path): ?Response
    {
        if (!isset(self::FILES[$path])) {
            return null;
        }
        [$name, $contentType] = self::FILES[$path];

        return new Response(200, file_get_contents("{$this->directory}/{$name}"), contentType: $contentType);
    }
}
