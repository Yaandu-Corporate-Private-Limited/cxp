<?php

namespace App\Modules\Cases;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Str;

final class CaseworkSearch
{
    public static function apply(Builder $query, string $table, string $value, string $prefix): void
    {
        if (Str::isUlid($value)) {
            $query->where($table.'.reference', strtoupper($value));

            return;
        }

        if (preg_match('/^'.preg_quote($prefix, '/').'-([0-9A-Z]{6})$/i', $value, $match)) {
            $query->whereLike($table.'.reference', '%'.strtoupper($match[1]));

            return;
        }

        $literal = strtr($value, ['!' => '!!', '%' => '!%', '_' => '!_']);
        $query->whereRaw('LOWER('.$table.".title) LIKE LOWER(?) ESCAPE '!'", ['%'.$literal.'%']);
    }
}
