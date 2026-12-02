<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Http\Request;
use App\Http\Response;
use App\Services\CatService;

final class CatController
{
    public function __construct(private readonly CatService $cats)
    {
    }

    public function index(Request $request, array $params = []): Response
    {
        $result = $this->cats->paginate($request->query);
        $meta = $result['meta'];

        return Response::json([
            'data' => $result['items'],
            'meta' => $meta,
            'links' => $this->links($request, $meta),
        ]);
    }

    public function show(Request $request, array $params): Response
    {
        return Response::json([
            'data' => $this->cats->get((int) $params['id']),
        ]);
    }

    public function store(Request $request, array $params = []): Response
    {
        $cat = $this->cats->create($request->jsonBody());

        return Response::json(['data' => $cat], 201, [
            'Location' => '/api/cats/' . $cat['id'],
        ]);
    }

    public function update(Request $request, array $params): Response
    {
        $cat = $this->cats->update((int) $params['id'], $request->jsonBody());

        return Response::json(['data' => $cat]);
    }

    public function destroy(Request $request, array $params): Response
    {
        $this->cats->delete((int) $params['id']);

        return Response::noContent();
    }

    /**
     * @param array{page: int, per_page: int, total: int, total_pages: int} $meta
     * @return array{self: string, first: string, last: string, prev: ?string, next: ?string}
     */
    private function links(Request $request, array $meta): array
    {
        $url = function (int $page) use ($request, $meta): string {
            $query = $request->query;
            $query['page'] = $page;
            $query['per_page'] = $meta['per_page'];

            return $request->path . '?' . http_build_query($query);
        };

        $lastPage = max(1, $meta['total_pages']);

        return [
            'self' => $url($meta['page']),
            'first' => $url(1),
            'last' => $url($lastPage),
            'prev' => $meta['page'] > 1 ? $url($meta['page'] - 1) : null,
            'next' => $meta['page'] < $meta['total_pages'] ? $url($meta['page'] + 1) : null,
        ];
    }
}
