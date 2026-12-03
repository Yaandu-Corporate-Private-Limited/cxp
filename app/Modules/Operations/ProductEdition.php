<?php

namespace App\Modules\Operations;

class ProductEdition
{
    public function name(): string
    {
        $edition = config('product.edition');

        return is_string($edition) && isset(config('product.editions')[$edition]) ? $edition : 'standard';
    }

    public function features(): array
    {
        $editions = config('product.editions');
        $known = array_fill_keys(array_unique(array_merge(...array_values($editions))), false);
        $selected = array_fill_keys($editions[$this->name()], true);
        $overrides = array_intersect_key(array_filter(config('product.overrides'), is_bool(...)), $known);

        return array_replace($known, $selected, $overrides);
    }

    public function includes(string $feature): bool
    {
        return $this->features()[$feature] ?? false;
    }
}
