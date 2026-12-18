<?php

namespace Modules\Manufacturing\Domain;

use App\Domain\Demo\DemoScene;
use App\Domain\Inventory\TransferService;
use App\Models\Branch;
use App\Models\Product;
use App\Models\StockTransfer;
use App\Modules\Hooks\DemoLife;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Manufacturing\Models\Bom;
use Modules\Manufacturing\Models\WorkOrder;

/**
 * The demo's factory and bakery at work: what sells is made, batch by batch, at its actual cost (materials, machine time,
 * a little scrap, juice passed by quality control), and each site sends the other what it makes. One run is on the line
 * now and one is planned.
 */
final class ManufacturingDemoLife implements DemoLife
{
    /** [product, the branch that makes it, how long it keeps in days] */
    private const MADE = [['Sliced Bread 800g', 1, null], ['Sugar Bread (large)', 1, null], ['Meat Pie', 1, null], ['Pineapple Juice 500ml', 0, 180], ['Sachet Water (bag of 30)', 0, 365]];

    public function __construct(private readonly WorkOrderService $orders, private readonly TransferService $transfers) {}

    public function open(DemoScene $scene): void
    {
        $branches = $scene->branches('manufacturing');
        if ($branches === []) {
            return;
        }
        $made = [];
        foreach (self::MADE as [$name, $at, $keeps]) {
            $product = $scene->product('manufacturing', $name);
            $made[] = [$product, $branches[$at] ?? $branches[0], $keeps, (int) Bom::where('product_id', $product->id)->where('status', 'active')->value('output_qty')];
        }
        $scene->makes(array_map(fn ($m) => $m[0]->id, $made));
        $scene->weekly([1, 2, 3, 4, 5, 6], 8, function () use ($scene, $branches, $made) {
            foreach ($made as [$product, $home, $keeps, $batch]) {
                $week = $this->weekly($branches, $product);
                $stock = array_sum(array_map(fn (Branch $b) => $scene->onHand($scene->store($b), $product->id), $branches));
                if ($stock < $week * 2) {
                    $this->make($scene, $product, $home, $batch * min(4, max(1, (int) ceil(($week * 3 - $stock) / $batch))), $keeps);
                }
            }
        });
        if (count($branches) > 1) {
            $scene->weekly([2, 6], 12, fn () => $this->share($scene, $branches, $made));
        }
        $scene->on($scene->ago(0, 8, 30), function () use ($scene, $made) { // on the line now
            [$product, $home, , $batch] = $made[0];
            $order = $this->order($scene, $product, $home, $batch, 'For tomorrow\'s bread round');
            $this->orders->reportOutput($scene->manager('manufacturing'), $order, (string) intdiv($batch, 2));
        });
        $scene->on($scene->ago(0, 8, 45), function () use ($scene, $made) { // planned
            [$product, $home, , $batch] = $made[3];
            $this->orders->create($scene->manager('manufacturing'), ['warehouse_id' => $scene->store($home)->id, 'product_id' => $product->id, 'qty' => (string) $batch,
                'due_on' => CarbonImmutable::now()->addDays(2)->toDateString(), 'note' => 'Christmas orders']);
        });
    }

    private function order(DemoScene $scene, Product $product, Branch $home, int $qty, ?string $note = null): WorkOrder
    {
        $manager = $scene->manager('manufacturing');
        $scene->tally('production runs');

        return $this->orders->release($manager, $this->orders->create($manager, ['warehouse_id' => $scene->store($home)->id, 'product_id' => $product->id, 'qty' => (string) $qty,
            'due_on' => CarbonImmutable::now()->toDateString(), 'note' => $note]))->fresh();
    }

    private function make(DemoScene $scene, Product $product, Branch $home, int $qty, ?int $keeps): void
    {
        $manager = $scene->manager('manufacturing');
        $order = $this->order($scene, $product, $home, $qty);
        $scrap = (int) ($qty * $scene->dice->rand() * 0.025);
        $batch = strtoupper(substr($product->name, 0, 2)).CarbonImmutable::now()->format('ymd');
        $expires = $keeps ? CarbonImmutable::now()->addDays($keeps)->toDateString() : null;
        $order = $this->orders->reportOutput($manager, $order, (string) ($qty - $scrap), (string) $scrap, $batch, $expires)->fresh();
        if ($order->qc_required) {
            $failed = $scene->dice->rand() < 0.15 ? 6 : 0;
            $this->orders->inspect($manager, $order, (string) ($qty - $scrap - $failed), (string) $failed, [['check' => 'Taste and colour', 'result' => 'pass'],
                ['check' => 'Seal', 'result' => $failed ? 'fail' : 'pass'], ['check' => 'pH', 'result' => 'pass', 'value' => '3.6']], $failed ? 'Caps not sealed' : null, $batch, $expires);
        }
        $this->orders->finish($manager, $order->fresh());
    }

    /** What both sites (or one) sell of it in a week, from the last two. */
    private function weekly(array $branches, Product $product, ?Branch $only = null): float
    {
        return max(10.0, -(float) DB::table('stock_movements as m')->join('warehouses as w', 'w.id', '=', 'm.warehouse_id')->where('m.product_id', $product->id)->where('m.qty_base', '<', 0)
            ->whereIn('w.branch_id', $only ? [$only->id] : array_map(fn (Branch $b) => $b->id, $branches))->whereNotIn('m.type', ['transfer_out', 'production_issue', 'count'])
            ->where('m.occurred_at', '>=', now()->subDays(14))->sum('m.qty_base') / 2);
    }

    /** Each site sends the other a week and a half of what it makes, as far as it has it. */
    private function share(DemoScene $scene, array $branches, array $made): void
    {
        $manager = $scene->manager('manufacturing');
        foreach ([[$branches[0], $branches[1]], [$branches[1], $branches[0]]] as [$from, $to]) {
            $lines = [];
            foreach ($made as [$product, $home]) {
                $send = (int) floor(min($this->weekly($branches, $product, $to) * 1.5 - $scene->onHand($scene->store($to), $product->id), $scene->onHand($scene->store($from), $product->id) * 0.6));
                if ($home->id === $from->id && $send > 0) {
                    $lines[] = ['product_uom_id' => $product->units->firstWhere('is_base', true)->id, 'qty' => (string) $send];
                }
            }
            if ($lines) {
                $sent = $this->transfers->dispatch($manager, $this->transfers->saveDraft($manager, new StockTransfer, ['from_warehouse_id' => $scene->store($from)->id,
                    'to_warehouse_id' => $scene->store($to)->id, 'note' => 'For the shop', 'lines' => $lines]));
                $this->transfers->receive($manager, $sent->fresh());
                $scene->tally('transfers');
            }
        }
    }
}
