<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Support\Erp;
use App\Support\IndustryContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Type-ahead finders for the lists' filters (2026-12-03): "find the sales, invoices, counts… with this item on them".
 * Only for people who can see at least one list that filters by item; archived items are offered too, since old
 * documents still carry them.
 */
class FindController extends Controller
{
    /** The permissions of the lists that filter by an item. */
    public const ITEM_LISTS = ['sales.view', 'stock.view', 'stock.count', 'stock.adjust', 'stock.transfer', 'catalog.view', 'catalog.manage',
        'purchasing.view', 'receivables.view', 'payables.view'];

    public function products(Request $request): JsonResponse
    {
        abort_unless(collect(self::ITEM_LISTS)->contains(fn (string $p) => Erp::canAnywhere($p)), 403);
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 60);
        if (mb_strlen($q) < 2) {
            return response()->json(['results' => []]);
        }
        $rows = IndustryContext::productScope(Product::query())
            ->where(fn ($w) => $w->where('sku', 'ilike', "%{$q}%")->orWhere('name', 'ilike', "%{$q}%")->orWhereHas('barcodes', fn ($b) => $b->where('code', $q)))
            ->orderByRaw('archived_at IS NOT NULL')->orderBy('name')->limit(20)->get(['id', 'sku', 'name', 'archived_at']);

        return response()->json(['results' => $rows->map(fn (Product $p) => ['id' => $p->id, 'label' => $p->name,
            'detail' => $p->sku.($p->archived_at ? ' · archived' : '')])->all()]);
    }
}
