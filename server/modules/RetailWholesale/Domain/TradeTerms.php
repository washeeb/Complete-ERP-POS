<?php

namespace Modules\RetailWholesale\Domain;

use App\Domain\Modules\ModuleService;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerOrder;
use App\Models\PriceList;
use App\Models\Tenant;
use App\Models\Warehouse;
use App\Modules\Hooks\OrderTerms;
use App\Support\Money;
use App\Support\Qty;
use Modules\RetailWholesale\Models\TradeAccount;
use Modules\RetailWholesale\Models\TradeDeal;

/**
 * What a trade customer pays. The price comes from their own price list, else their tier's; off it goes the tier's
 * discount or the best mixed deal their order reaches, whichever is more: the two never add up, so nobody gives away
 * more than was meant. Only where Retail & Wholesale is switched on for the branch that supplies the order.
 */
final class TradeTerms implements OrderTerms
{
    public function __construct(private readonly ModuleService $modules) {}

    public function account(Customer $customer, Warehouse $warehouse): ?TradeAccount
    {
        return $this->modules->isEnabled($warehouse->branch_id, 'retail_wholesale')
            ? TradeAccount::with('tier')->where('customer_id', $customer->id)->whereNull('archived_at')->first() : null;
    }

    public function backorders(Customer $customer, Warehouse $warehouse): bool
    {
        return $this->account($customer, $warehouse)?->backorders ?? true;
    }

    public function priceListId(Customer $customer, Warehouse $warehouse): ?string
    {
        $id = $this->account($customer, $warehouse)?->activeTier()?->price_list_id;

        return $id && PriceList::whereKey($id)->whereNull('archived_at')->where('is_active', true)->exists() ? $id : null;
    }

    public function discounts(Customer $customer, Warehouse $warehouse, array $lines): array
    {
        if (! $account = $this->account($customer, $warehouse)) {
            return [];
        }
        $tier = $account->activeTier();
        $out = [];
        if ($tier && $tier->discount_bp > 0) {
            $out = array_map(fn () => ['bp' => $tier->discount_bp, 'note' => "{$tier->name}: ".self::percent($tier->discount_bp).' off'], $lines);
        }
        $parents = null;
        foreach ($this->running($tier?->id) as $deal) {
            $parents ??= Category::withoutIndustryScope()->pluck('parent_id', 'id')->all();
            $mine = array_filter($lines, fn (array $l) => self::covers($deal, $l, $parents));
            $count = array_sum(array_map(fn (array $l) => $deal->count_in === 'pack' ? $l['qty_milli'] : Qty::toBaseMilli($l['qty_milli'], Qty::factorMicro((string) $l['unit']->factor)), $mine));
            $bp = self::step($deal, $count);
            foreach ($bp > 0 ? array_keys($mine) : [] as $i) {
                if ($bp > ($out[$i]['bp'] ?? 0)) {
                    $out[$i] = ['bp' => $bp, 'note' => "{$deal->name}: ".self::percent($bp).' off'];
                }
            }
        }

        return $out;
    }

    public function note(Customer $customer, Warehouse $warehouse): ?string
    {
        return $this->account($customer, $warehouse)?->order_note;
    }

    public function problem(Customer $customer, CustomerOrder $order): ?string
    {
        $min = $this->account($customer, $order->warehouseModel())?->minimum() ?? 0;
        // The minimum is in the company's currency; an order on a price list in another one is not held against it.
        if ($min <= $order->total_minor || $order->currency_code !== Tenant::find($order->tenant_id)->currency_code) {
            return null;
        }

        return "{$customer->name} orders at least ".Money::display($min, $order->currency_code).' at a time. This is '.Money::display($order->total_minor, $order->currency_code).'.';
    }

    public function waivePermission(): string
    {
        return 'trade.below_minimum';
    }

    public static function percent(int $bp): string
    {
        return rtrim(rtrim(number_format($bp / 100, 2, '.', ''), '0'), '.').'%';
    }

    /** @return iterable<TradeDeal> the deals of today for this tier, in a fixed order (an equal one later does not replace an earlier) */
    private function running(?string $tierId): iterable
    {
        $today = now()->toDateString();

        return TradeDeal::whereNull('archived_at')->where(fn ($q) => $q->whereNull('starts_on')->orWhere('starts_on', '<=', $today))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $today))->orderBy('name')->orderBy('id')->get()
            ->filter(fn (TradeDeal $d) => ! $d->tier_ids || in_array($tierId, $d->tier_ids, true));
    }

    /** @param  array<string, ?string>  $parents  category id => the one it is under */
    private static function covers(TradeDeal $deal, array $line, array $parents): bool
    {
        if ($deal->count_in === 'pack' && (float) $line['unit']->factor <= 1) {
            return false; // loose pieces are not cartons
        }
        if (! $deal->product_ids && ! $deal->category_ids) {
            return true;
        }
        if (in_array($line['product']->id, $deal->product_ids ?? [], true)) {
            return true;
        }
        for ($c = $line['product']->category_id, $n = 0; $c && $n < 20; $c = $parents[$c] ?? null, $n++) {
            if (in_array($c, $deal->category_ids ?? [], true)) {
                return true;
            }
        }

        return false;
    }

    private static function step(TradeDeal $deal, int $countMilli): int
    {
        $bp = 0;
        foreach ($deal->steps as $s) {
            if ($countMilli >= (int) $s['from'] * 1000) {
                $bp = max($bp, (int) $s['bp']);
            }
        }

        return $bp;
    }
}
