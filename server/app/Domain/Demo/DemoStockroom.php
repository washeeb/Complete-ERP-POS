<?php

namespace App\Domain\Demo;

use App\Domain\Inventory\StockCountService;
use App\Domain\Inventory\TransferService;
use App\Domain\Pos\ReturnService;
use App\Models\Branch;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockTransfer;
use App\Modules\Hooks\DemoLife;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

/**
 * The stockroom of the sales demo: goods moved between a business's branches, a monthly count of a few shelves with a
 * reason for every difference, and goods customers bring back. One transfer is on the road and one count waits for
 * approval at the end.
 */
final class DemoStockroom implements DemoLife
{
    private const WHY = [['changed_mind', 'Wrong size, changed for another later'], ['damaged', 'Packaging was torn'], ['wrong_item', 'Picked the wrong one'], ['changed_mind', 'No longer needed']];

    public function __construct(private readonly TransferService $transfers, private readonly StockCountService $counts, private readonly ReturnService $returns) {}

    public function open(DemoScene $scene): void
    {
        $b = 0;
        foreach ($scene->businesses as $module => $business) {
            $b++;
            $branches = $business['branches'];
            if (count($branches) > 1 && ! in_array($module, ['services', 'manufacturing'], true)) { // the factories send each other what they make (Manufacturing)
                $scene->every(14, 11, fn (CarbonImmutable $when, int $n) => $this->transfer($scene, $module, $branches[$n % count($branches)], $branches[($n + 1) % count($branches)], $when), $b + 3);
                if ($b === 3 || count($scene->businesses) < 3) {
                    $scene->on($scene->today(9), fn () => $this->transfer($scene, $module, $branches[0], $branches[1], $scene->today(9))); // on the road now
                }
            }
            foreach ($branches as $i => $branch) {
                $scene->every(28, 15, fn (CarbonImmutable $when, int $n) => $this->count($scene, $module, $branch, $n), 12 + $b + $i * 3);
                if (in_array($module, ['grocery', 'fashion', 'electronics', 'retail_wholesale'], true)) {
                    $scene->every(5, 9, fn (CarbonImmutable $when, int $n) => $scene->atTill($branch, fn (DemoCounter $till) => $this->bringBack($scene, $module, $till, $n), 11), 4 + $i);
                }
            }
        }
        $first = array_key_first($scene->businesses);
        $scene->on($scene->ago(1, 16), fn () => $this->count($scene, $first, $scene->branches($first)[0], 99, approve: false)); // for the presenter to approve
    }

    private function transfer(DemoScene $scene, string $module, Branch $from, Branch $to, CarbonImmutable $when): void
    {
        $scene->story($when, [
            [0, $when->hour, function (stdClass $s) use ($scene, $module, $from, $to) {
                $store = $scene->store($from);
                $lines = array_map(fn (Product $p) => ['product_uom_id' => $p->units->firstWhere('is_base', true)->id, 'qty' => (string) max(1, min(12, (int) ($scene->onHand($store, $p->id) * 0.15)))],
                    $scene->plenty($module, $store, 3, 12));
                if ($lines === []) {
                    return;
                }
                $s->transfer = $this->transfers->dispatch($scene->manager($module), $this->transfers->saveDraft($scene->manager($module), new StockTransfer,
                    ['from_warehouse_id' => $store->id, 'to_warehouse_id' => $scene->store($to)->id, 'note' => "{$to->name} is running low", 'lines' => $lines]));
                $scene->tally('transfers');
            }],
            [1, 10, fn (stdClass $s) => isset($s->transfer) && $this->transfers->receive($scene->manager($module), $s->transfer->fresh())],
        ]);
    }

    /** Ten products counted; now and then one is short, with its reason. The manager counts, the owner approves. */
    private function count(DemoScene $scene, string $module, Branch $branch, int $n, bool $approve = true): void
    {
        $store = $scene->store($branch);
        $manager = $scene->manager($module);
        $count = $this->counts->start($manager, $store, blind: false, productIds: array_map(fn (Product $p) => $p->id, $scene->plenty($module, $store, 10, 3)), note: 'Monthly shelf count');
        foreach ($count->lines()->with('product.units')->get() as $i => $line) {
            $short = (($i === 2 && $n % 3 !== 1) || ($i === 5 && ! $approve)) && (float) $line->expected_qty >= 1;
            $line = $this->counts->record($manager, $count, $line->product, $line->product->units->firstWhere('is_base', true),
                rtrim(rtrim(number_format((float) $line->expected_qty - ($short ? 1 : 0), 3, '.', ''), '0'), '.'), $line->bin_id);
            if ($short) {
                $this->counts->explain($manager, $count, $line, $n % 2 ? 'damaged' : 'unrecorded_sale', $n % 2 ? 'Found torn at the back of the shelf' : null);
            }
        }
        $count = $this->counts->submit($manager, $count->fresh());
        if ($approve) {
            $this->counts->post($scene->owner, $count);
        }
        $scene->tally('stock counts');
    }

    /** A customer brings back one thing bought for cash in the last week, with the receipt. */
    private function bringBack(DemoScene $scene, string $module, DemoCounter $till, int $n): void
    {
        $line = DB::table('sale_lines as l')->join('sales as s', 's.id', '=', 'l.sale_id')->join('products as p', 'p.id', '=', 'l.product_id')
            ->where('s.branch_id', $till->branch->id)->where('s.kind', 'sale')->where('s.occurred_at', '>=', now()->subDays(6))->where('s.occurred_at', '<', now()->startOfDay())
            ->where('p.track_stock', true)->where('l.line_total_minor', '<', 40000)->whereRaw('l.line_total_minor >= 100 * l.qty') // the drawer has it
            ->whereNotExists(fn ($q) => $q->from('sale_payments as y')->whereColumn('y.sale_id', 's.id')->where('y.method', '<>', 'cash'))
            ->whereNotExists(fn ($q) => $q->from('sales as r')->whereColumn('r.original_sale_id', 's.id'))
            ->orderByDesc('s.occurred_at')->first(['l.id', 'l.sale_id', 'l.qty', 'l.line_total_minor']);
        if (! $line) {
            return;
        }
        $sale = Sale::findOrFail($line->sale_id);
        $amount = $this->returns->totalOf($sale, $this->returns->receiptLines($sale, [['original_line_id' => $line->id, 'qty' => '1']]));
        [$code, $reason] = self::WHY[$n % count(self::WHY)];
        $this->returns->post($till->device, $till->user, ['id' => (string) Str::uuid7(), 'device_seq' => ++$till->seq, 'occurred_at' => now()->toIso8601String(), 'shift_id' => $till->shiftId,
            'original_sale_id' => $line->sale_id, 'reason' => $reason, 'reason_code' => $code, 'lines' => [['original_line_id' => $line->id, 'qty' => '1']],
            'refunds' => [['method' => 'cash', 'amount_minor' => $amount]], 'approval' => ['username' => $scene->manager($module)->user->username, 'pin' => DemoBuilder::managerPin($module)]]);
        $scene->tally('returns');
    }
}
