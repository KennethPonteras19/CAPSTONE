<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

class SearchTerms
{
    public static function apply(Builder $query, ?string $search, array $columns): Builder
    {
        $terms = preg_split('/\s+/u', $search ?? '', -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach (array_unique($terms) as $term) {
            $query->whereAny($columns, 'like', "%{$term}%");
        }

        return $query;
    }
}
