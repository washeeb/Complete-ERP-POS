<?php

namespace App\Domain\Demo;

use App\Domain\Inventory\InventoryService;
use App\Domain\Support\Actor;
use App\Models\Branch;
use App\Models\Product;
use App\Models\Warehouse;

/**
 * Opening stock for the sales demo, the way a shop counts it in on its first day: each branch's main store, batches
 * with expiry dates for batch-tracked goods (one product in six with a batch close to expiry, so the expiry screens
 * and markdowns have something to show), serial numbers for serial-tracked goods.
 */
final class DemoStock
{
    private int $serial = 0;

    private int $n = 0;

    public function __construct(private readonly Actor $actor, private readonly InventoryService $inventory) {}

    /** @param list<Branch> $branches */
    public function open(Product $product, array $branches, int $qty, string $cost): void
    {
        if (! $product->track_stock || $qty <= 0) {
            return;
        }
        $this->n++;
        $base = $product->units()->where('is_base', true)->firstOrFail();
        foreach (array_values($branches) as $i => $branch) {
            $warehouse = Warehouse::where('branch_id', $branch->id)->orderBy('code')->firstOrFail();
            $here = max(1, (int) round($qty * [1, 0.7, 0.85][$i % 3]));
            if ($product->track_serials) {
                $this->inventory->adjust($this->actor, $warehouse, $product, $base, (string) $here, 'opening', '', 'Opening stock (sales demo)', $cost,
                    serials: array_map(fn () => $this->nextSerial(), range(1, $here)));
            } elseif ($product->track_batches) {
                $soon = $this->n % 6 === 0; // close to expiry: the expiry list, markdowns and the near-expiry check pick it up
                $first = max(1, (int) round($here * 0.6));
                $this->inventory->adjust($this->actor, $warehouse, $product, $base, (string) $first, 'opening', '', 'Opening stock (sales demo)', $cost,
                    sprintf('B%04d%s', $this->n, chr(65 + $i)), now()->addMonths(14 + $this->n % 10)->endOfMonth()->toDateString());
                if ($here > $first) {
                    $this->inventory->adjust($this->actor, $warehouse, $product, $base, (string) ($here - $first), 'opening', '', 'Opening stock (sales demo)', $cost,
                        sprintf('B%04d%sX', $this->n, chr(65 + $i)), ($soon ? now()->addDays(40) : now()->addMonths(5 + $this->n % 6)->endOfMonth())->toDateString());
                }
            } else {
                $this->inventory->adjust($this->actor, $warehouse, $product, $base, (string) $here, 'opening', '', 'Opening stock (sales demo)', $cost);
            }
        }
    }

    /** 15 digits, like a phone's IMEI. */
    private function nextSerial(): string
    {
        $this->serial++;

        return '3569'.str_pad((string) (40000000000 + $this->serial * 7919), 11, '0', STR_PAD_LEFT);
    }
}
