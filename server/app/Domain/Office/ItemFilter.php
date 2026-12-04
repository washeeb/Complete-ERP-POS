<?php

namespace App\Domain\Office;

use Illuminate\Database\Eloquent\Builder;

/**
 * "With this item" on the document lists (2026-12-03): the documents with a line for the item picked in the filter
 * panel (the item's id in `item`). Every such document has `lines` with a `product_id`; anything that is not an id is
 * ignored, as the lists ignore any unknown filter.
 */
final class ItemFilter
{
    public static function apply(Builder $q, array $p): Builder
    {
        $id = $p['item'] ?? null;
        if (is_string($id) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $id)) {
            $q->whereHas('lines', fn (Builder $l) => $l->where('product_id', $id));
        }

        return $q;
    }
}
