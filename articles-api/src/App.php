<?php

declare(strict_types=1);

namespace App;

use Throwable;

/** Turns a Request into a Response: routing plus central error handling. */
final class App
{
    public function __construct(
        private readonly ArticleController $controller,
        private readonly StaticFiles $files,
    ) {
    }

    public function handle(Request $request): Response
    {
        try {
            return $this->route($request);
        } catch (HttpException $e) {
            return Response::error($e);
        } catch (Throwable $e) {
            // Log the details, but never expose them to the client.
            fwrite(STDERR, $e . PHP_EOL);

            return Response::error(new HttpException(500, 'Internal server error.'));
        }
    }

    private function route(Request $request): Response
    {
        if ($request->path === '/articles') {
            return match ($request->method) {
                'GET' => $this->controller->index(),
                'POST' => $this->controller->create($request),
                default => $this->methodNotAllowed('GET, POST'),
            };
        }

        if (preg_match('#^/articles/(\d+)$#D', $request->path, $matches) === 1) {
            $id = (int) $matches[1];

            return match ($request->method) {
                'GET' => $this->controller->show($id),
                'PUT' => $this->controller->update($id, $request),
                'DELETE' => $this->controller->delete($id),
                default => $this->methodNotAllowed('GET, PUT, DELETE'),
            };
        }

        $file = $this->files->find($request->path);
        if ($file !== null) {
            return $request->method === 'GET' ? $file : $this->methodNotAllowed('GET');
        }

        throw new HttpException(404, 'Route not found.');
    }

    private function methodNotAllowed(string $allowed): never
    {
        throw new HttpException(405, 'Method not allowed.', headers: ['Allow' => $allowed]);
    }
}
