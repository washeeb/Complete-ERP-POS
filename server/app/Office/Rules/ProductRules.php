<?php

namespace App\Office\Rules;

use App\Domain\Catalog\UnitChangeService;
use App\Domain\Pricing\PricingRules;
use App\Domain\Support\Actor;
use App\Models\Industry;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\ProductUom;
use App\Support\Erp;
use App\Support\IndustryContext;
use App\Support\Ui\FinanceUi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use ProductResource's screens, and which records they see (moved from the classic class, part 3). */
class ProductRules
{
    public const BATCHES_NOTE = 'Products already switched on are left as they are. Stock on hand goes into a batch called OPENING with no expiry date, so it gets no expiry warnings; new deliveries need a batch and expiry. This cannot be switched off once batches exist.';

    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('catalog.view');
    }

    public static function canCreate(): bool
    {
        return Erp::canAnywhere('catalog.manage');
    }

    public static function canEdit(Model $record): bool
    {
        return Erp::canAnywhere('catalog.manage');
    }

    public static function canDelete(Model $record): bool
    {
        return false; // sales and stock history reference products; deactivate instead
    }

    /** "Price set by the rule: Cost × 1.40 (whole company); latest cost 10.00 per PC (GRN-HQ-000012 with freight)." */
    public static function pricingNote(Product $product): string
    {
        $rules = app(PricingRules::class);
        $list = PriceList::where('is_default', true)->first();
        $rule = $list ? $rules->ruleFor($product, $list) : null;
        $cost = $rules->latestCost($product);
        $text = match (true) {
            ! $rule => 'No pricing rule: these prices are kept as typed.',
            $rule->method === 'manual' => 'Manual pricing: these prices are kept as typed (a rule says so).',
            default => 'Prices on '.$list->name.' follow the rule '.$rule->describe().' ('.($rule->scope === 'product' ? 'this product' : ($rule->scope === 'category' ? 'its category' : 'whole company')).'): a new delivery\'s cost updates them.',
        };
        if ($cost) {
            $text .= ' Latest cost: '.FinanceUi::money((int) round($cost['cost'])).' per base unit ('.$cost['source'].').';
        }
        if (self::belowCost($product)) {
            $text .= ' Warning: a price is below the cost — each sale loses money.';
        }

        return $text;
    }

    /** Any standard price below the latest cost of its unit (before tax). */
    public static function belowCost(Product $product): bool
    {
        $cost = app(PricingRules::class)->latestCost($product);
        if (! $cost) {
            return false;
        }
        $taxBp = (int) ($product->taxGroup?->rates->where('is_active', true)->sum('rate_bp') ?? 0);

        return $product->prices()->with(['productUom', 'priceList'])->where('min_qty', 1)->get()->contains(function ($p) use ($cost, $taxBp) {
            $net = $p->priceList?->prices_include_tax ? $p->amount_minor * 10000 / (10000 + $taxBp) : $p->amount_minor;

            return $net < $cost['cost'] * (float) ($p->productUom?->factor ?? 1);
        });
    }

    /** Ingredients for recipes: stocked products, by unit. */
    public static function ingredientOptions(string $search): array
    {
        return ProductUom::with(['uom', 'product'])->whereHas('product', fn ($q) => IndustryContext::productScope($q)->where('track_stock', true)->where(fn ($q) => $q->where('name', 'ilike', "%{$search}%")->orWhere('sku', 'ilike', "%{$search}%")))
            ->limit(30)->get()->mapWithKeys(fn ($u) => [$u->id => "{$u->product->name} ({$u->uom->code})"])->all();
    }

    public static function ingredientLabel(?string $id): ?string
    {
        $u = $id ? ProductUom::with(['uom', 'product'])->find($id) : null;

        return $u ? "{$u->product->name} ({$u->uom->code})" : null;
    }

    /** Which industry a product belongs to: required, and only what this person may choose. Used wherever a product is added. */
    /** Screens, links and search stay inside the person's own industries. */
    public static function getEloquentQuery(): Builder
    {
        return IndustryContext::productScope(Product::query());
    }

    public static function changeUnit(Actor $actor, Product $product, array $data): Product
    {
        $svc = app(UnitChangeService::class);

        return ($data['mode'] ?? 'convert') === 'relabel'
            ? $svc->relabel($actor, $product, $data['uom_id'], $data['reason'])
            : $svc->convert($actor, $product, $data['uom_id'], (string) $data['per'], $data['reason']);
    }

    protected static bool $shouldRegisterNavigation = true;

    /** The classic framework's default. */
    public static function canAccess(): bool
    {
        return static::canViewAny();
    }

    /** The classic framework's default. */
    public static function canView(Model $record): bool
    {
        return true;
    }

    /** The classic framework's default. */
    public static function shouldRegisterNavigation(): bool
    {
        return static::$shouldRegisterNavigation;
    }

    /** The classic framework's default. */
    public static function getNavigationBadge(): ?string
    {
        return null;
    }
}
