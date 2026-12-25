<?php

declare(strict_types=1);

namespace App;

final class ArticleController
{
    public function __construct(
        private readonly ArticleRepository $articles,
        private readonly ArticleValidator $validator,
    ) {
    }

    public function index(): Response
    {
        return new Response(200, $this->articles->all());
    }

    public function show(int $id): Response
    {
        return new Response(200, $this->findOrFail($id));
    }

    public function create(Request $request): Response
    {
        $data = $this->validator->validate($request->json());
        $article = $this->articles->create($data['title'], $data['content'], $data['author']);

        return new Response(201, $article, ['Location' => "/articles/{$article->id}"]);
    }

    public function update(int $id, Request $request): Response
    {
        $article = $this->findOrFail($id);
        $data = $this->validator->validate($request->json());

        return new Response(
            200,
            $this->articles->update($article, $data['title'], $data['content'], $data['author']),
        );
    }

    public function delete(int $id): Response
    {
        $this->findOrFail($id);
        $this->articles->delete($id);

        return new Response(204);
    }

    private function findOrFail(int $id): Article
    {
        return $this->articles->find($id) ?? throw new HttpException(404, 'Article not found.');
    }
}
