<?php

namespace Modules\Logistics\Domain;

use App\Domain\Modules\ModuleService;
use App\Domain\Support\DomainException;
use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductUom;
use App\Models\SalesOrder;
use App\Models\Tenant;
use App\Modules\Hooks\ShopDelivery;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Modules\Logistics\Models\DeliverySlot;
use Modules\Logistics\Models\DeliveryZone;

/** Delivery from the online shop: the branch's zones with their fees, and the times that still have room. */
final class HomeDelivery implements ShopDelivery
{
    private const DAYS_AHEAD = 6;

    public function __construct(private readonly ModuleService $modules, private readonly Settings $settings) {}

    public function offer(Branch $branch): ?array
    {
        if (! $this->modules->isEnabled($branch, 'logistics')) {
            return null;
        }
        $zones = $this->zones($branch)->map(fn (DeliveryZone $z) => ['id' => $z->id, 'name' => $z->name, 'places' => implode(', ', $z->areas), 'fee_minor' => $z->fee_minor, 'free_over_minor' => $z->free_over_minor])->all();

        return $zones ? ['zones' => $zones, 'slots' => array_map(fn ($s) => ['value' => $s['value'], 'label' => $s['label']], $this->times($branch))] : null;
    }

    public function choose(Branch $branch, string $zoneId, ?string $slot, int $goodsMinor): array
    {
        if (! $this->modules->isEnabled($branch, 'logistics')) {
            throw new DomainException('This shop does not deliver. Please collect your order.');
        }
        $zone = $this->zones($branch)->firstWhere('id', $zoneId);
        if (! $zone) {
            throw new DomainException('Choose the area to deliver to.');
        }
        $details = ['zone_id' => $zone->id, 'zone' => $zone->name];
        if (DeliverySlot::where('branch_id', $branch->id)->where('is_active', true)->lockForUpdate()->get()->isNotEmpty()) { // two customers at once cannot both take the last place
            $time = collect($this->times($branch))->firstWhere('value', (string) $slot)
                ?? throw new DomainException($slot ? 'That delivery time is full or has passed. Choose another.' : 'Choose a delivery time.');
            $details += ['slot_start' => $time['start']->toIso8601String(), 'slot_end' => $time['end']->toIso8601String()];
        }
        $fee = self::fee($zone, $goodsMinor);

        return ['line' => $fee > 0 ? ['product_uom_id' => $this->feeUnit($branch->tenant_id)->id, 'unit_price_minor' => $fee] : null, 'details' => $details];
    }

    public static function fee(DeliveryZone $zone, int $goodsMinor): int
    {
        return $zone->free_over_minor !== null && $goodsMinor >= $zone->free_over_minor ? 0 : $zone->fee_minor;
    }

    /** The product delivery fees are sold as (Settings → Logistics): its tax and its income account are the product's. */
    public function feeUnit(string $tenantId): ProductUom
    {
        $sku = strtoupper(trim((string) $this->settings->get('logistics.fee_sku', $tenantId)));
        $product = $sku === '' ? null : Product::where('sku', $sku)->where('is_active', true)->first();
        $unit = $product && ! $product->track_stock ? ProductUom::where('product_id', $product->id)->where('is_base', true)->where('is_sellable', true)->first() : null;

        return $unit ?? throw new DomainException('Delivery is not ready in this shop yet. Please collect your order, or call us.', 'fee_product_missing');
    }

    /** @return list<array{value: string, label: string, start: Carbon, end: Carbon}> times a customer can still choose, soonest first */
    private function times(Branch $branch): array
    {
        $slots = DeliverySlot::where('branch_id', $branch->id)->where('is_active', true)->orderBy('starts_at')->get();
        if ($slots->isEmpty()) {
            return [];
        }
        $zone = $branch->timezone ?: (Tenant::find($branch->tenant_id)?->timezone ?: 'UTC');
        $taken = SalesOrder::where('branch_id', $branch->id)->where('fulfilment', 'delivery')->where('status', '<>', 'cancelled')
            ->where('placed_at', '>=', now()->subDays(self::DAYS_AHEAD + 2))->whereRaw("delivery_address->>'slot_start' is not null")
            ->selectRaw("delivery_address->>'slot_start' as slot, count(*) as n")->groupByRaw("delivery_address->>'slot_start'")->pluck('n', 'slot');
        $out = [];
        for ($i = 0; $i <= self::DAYS_AHEAD; $i++) {
            $day = now($zone)->startOfDay()->addDays($i);
            foreach ($slots as $s) {
                $start = $day->copy()->setTimeFromTimeString($s->starts_at);
                $full = $s->capacity !== null && (int) ($taken[$start->toIso8601String()] ?? 0) >= $s->capacity;
                if (in_array($day->dayOfWeekIso, $s->days, true) && ! $full && now()->lte($start->copy()->subMinutes($s->cutoff_minutes))) {
                    $label = match ($i) {
                        0 => 'Today', 1 => 'Tomorrow', default => $day->format('l j M')
                    };
                    $out[] = ['value' => $s->id.'|'.$day->toDateString(), 'label' => "{$label}, {$s->starts_at} to {$s->ends_at}", 'start' => $start, 'end' => $day->copy()->setTimeFromTimeString($s->ends_at)];
                }
            }
        }

        return $out;
    }

    private function zones(Branch $branch)
    {
        return DeliveryZone::where('branch_id', $branch->id)->where('is_active', true)->whereNull('archived_at')->orderBy('name')->get();
    }
}
