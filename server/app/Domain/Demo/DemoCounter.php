<?php

namespace App\Domain\Demo;

use App\Domain\Pos\SaleService;
use App\Domain\Pricing\PromotionEngine;
use App\Models\Branch;
use App\Models\Device;
use App\Models\Price;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Str;

/** One till of the sales demo with whoever is on it: rings sales up as the till does, through SaleService. */
final class DemoCounter
{
    public User $user;

    public ?string $shiftId = null;

    public int $seq = 0; // the till's receipt count: sales and returns share it

    public int $sold = 0;

    /** @var array<string, string> price list code => id */
    private static array $lists = [];

    public function __construct(private readonly SaleService $sales, public readonly Device $device, public readonly Branch $branch, public readonly Warehouse $warehouse) {}

    /** A product as a line of a basket, at its price on a list (or an agreed price, e.g. an alteration). */
    public static function item(Product $product, int $qty = 1, ?int $price = null, array $line = [], string $list = 'RETAIL'): array
    {
        $product->loadMissing('taxGroup.rates', 'units');
        $uom = $product->units->firstWhere('is_base', true)->id;

        return ['product' => $product, 'uom' => $uom, 'qty' => $qty, 'line' => $line,
            'price' => $price ?? (int) Price::where('price_list_id', self::list($list))->where('product_uom_id', $uom)->where('min_qty', 1)->value('amount_minor'),
            'tax' => $product->taxGroup?->rates->map(fn ($r) => ['code' => $r->code, 'name' => $r->name, 'rate_bp' => $r->rate_bp])->values()->all() ?? []];
    }

    /**
     * @param  list<array{product: Product, uom: string, price: int, tax: array, qty: int, line?: array}>  $items
     * @param  array<string, mixed>  $extra  what else the till sends (customer_id, prescription, dining_order_id…)
     * @param  float  $chance  0 to 1: how they pay (cash, MoMo or card)
     * @param  int  $nhis  the part NHIS pays
     */
    public function sell(array $items, array $extra = [], float $chance = 0.0, int $nhis = 0, string $list = 'RETAIL'): Sale
    {
        $lines = $engine = [];
        foreach (array_values($items) as $i => $it) {
            $engine[] = ['key' => (string) $i, 'product_id' => $it['product']->id, 'category_id' => null, 'qty_milli' => $it['qty'] * 1000, 'unit_price_minor' => $it['price'],
                'tax' => $it['tax'], 'manual' => null];
            $lines[$i] = ['product_id' => $it['product']->id, 'product_uom_id' => $it['uom'], 'qty' => (string) $it['qty'], 'unit_price_minor' => $it['price']] + ($it['line'] ?? []);
        }
        $calc = PromotionEngine::compute(['lines' => $engine, 'inclusive' => true, 'coupon' => null, 'sale_discount_bp' => 0, 'promotions' => []]);
        foreach ($calc['lines'] as $r) {
            $lines[(int) $r['key']]['line_total_minor'] = $r['total'];
        }
        if (isset($extra['tip_minor'])) {
            $extra['tip_minor'] = min($extra['tip_minor'], $calc['total']);
        }
        $due = $calc['total'] - $nhis + ($extra['tip_minor'] ?? 0);
        $method = $chance < 0.45 ? 'cash' : ($chance < 0.85 ? 'momo' : 'card');
        $payments = $nhis > 0 ? [['method' => 'nhis', 'amount_minor' => $nhis, 'tendered_minor' => $nhis]] : [];
        if ($due > 0) {
            $payments[] = ['method' => $method, 'provider' => $method === 'momo' ? ($chance < 0.7 ? 'mtn' : 'telecel') : null, 'amount_minor' => $due,
                'tendered_minor' => $method === 'cash' ? (int) (ceil($due / 1000) * 1000) : $due, 'reference' => $method === 'cash' ? null : strtoupper(Str::random(10))];
        }
        ['sale' => $sale] = $this->sales->post($this->device, $this->user, ['id' => (string) Str::uuid7(), 'device_seq' => ++$this->seq, 'occurred_at' => now()->toIso8601String(),
            'price_list_id' => self::list($list), 'shift_id' => $this->shiftId, 'lines' => $lines,
            'totals' => ['net_minor' => $calc['net'], 'tax_minor' => $calc['tax'], 'total_minor' => $calc['total']], 'payments' => $payments] + $extra);
        $this->sold++;

        return $sale;
    }

    private static function list(string $code): string
    {
        $id = self::$lists[$code] ?? null;
        if (! $id || ! PriceList::whereKey($id)->exists()) { // another company since (tests)
            $id = self::$lists[$code] = PriceList::where('code', $code)->firstOrFail()->id;
        }

        return $id;
    }
}
