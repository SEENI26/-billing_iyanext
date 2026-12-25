<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/** One shape and one way of searching for every list. */
class Listing
{
    public const PER_PAGE = 50;

    public static function respond(LengthAwarePaginator $page, Closure $payload, array $meta = []): JsonResponse
    {
        return new JsonResponse([
            'data' => array_map($payload, $page->items()),
            'meta' => self::meta($page) + $meta,
        ]);
    }

    /** @return array{page: int, pages: int, total: int} */
    public static function meta(LengthAwarePaginator $page): array
    {
        return ['page' => $page->currentPage(), 'pages' => $page->lastPage(), 'total' => $page->total()];
    }

    /** Every word typed must be somewhere in the record. */
    public static function matching(Builder $query, ?string $text, string $column = 'search_text'): Builder
    {
        foreach (self::words($text) as $word) {
            $query->where($column, 'like', '%'.self::plain($word).'%');
        }

        return $query;
    }

    /** @return list<string> */
    public static function words(?string $text): array
    {
        return array_slice(preg_split('/\s+/u', mb_strtolower(trim((string) $text)), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 8);
    }

    /** % and _ typed by a person mean themselves. */
    public static function plain(string $text): string
    {
        return addcslashes($text, '\\%_');
    }
}
