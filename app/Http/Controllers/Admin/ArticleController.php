<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ArticleRequest;
use App\Repositories\Contracts\ArticleRepositoryInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

final class ArticleController extends Controller
{
    public function __construct(private readonly ArticleRepositoryInterface $articles) {}

    public function index(): JsonResponse
    {
        return response()->json($this->articles->all());
    }

    public function store(ArticleRequest $request): JsonResponse
    {
        return response()->json($this->articles->create($request->attributesForWrite()), 201);
    }

    public function show(string $article): JsonResponse
    {
        $record = $this->articles->findBySlug($article);
        abort_if($record === null, 404);

        return response()->json($record);
    }

    public function update(ArticleRequest $request, string $articleId): JsonResponse
    {
        return response()->json($this->articles->update($this->parseId($articleId), $request->attributesForWrite()));
    }

    public function destroy(string $articleId): Response
    {
        abort_unless($this->articles->delete($this->parseId($articleId)), 404);

        return response()->noContent();
    }

    private function parseId(string $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);

        return $id;
    }
}
