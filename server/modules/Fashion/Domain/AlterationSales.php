<?php

namespace Modules\Fashion\Domain;

use App\Domain\Support\Actor;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Device;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Models\Warehouse;
use App\Modules\Hooks\SaleLinePart;
use App\Modules\Hooks\SaleStep;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** How a till sale meets Fashion: an alteration paid at its agreed charge (outside price lists and promotions), then collected. */
final class AlterationSales implements SaleLinePart, SaleStep
{
    public function __construct(private readonly AlterationService $alterations) {}

    public function line(array $l, ?Customer $customer, Product $product, int $qtyMilli, Branch $branch, Carbon $at, bool $offline, array &$flags): array
    {
        $a = $this->alterations->forLine($l, $branch, $product, $offline);

        return $a ? ['price' => (int) $a->charge_minor, 'key' => 'alteration:'.$a->id, 'columns' => ['alteration_id' => $a->id]] : [];
    }

    public function check(Device $device, User $user, array $p, array $lines, Branch $branch, bool $offline, array &$flags): array
    {
        return [];
    }

    public function tenders(array $found): array
    {
        return [];
    }

    /** After the sale is recorded: the alterations it paid for are collected. */
    public function settle(Actor $actor, Sale $sale, Warehouse $warehouse, array $found, array $p, array $lines, bool $offline, array &$flags): void
    {
        $ids = DB::table('sale_lines')->where('sale_id', $sale->id)->whereNotNull('alteration_id')->orderBy('line_no')->pluck('alteration_id')->all();
        if ($ids) {
            $this->alterations->paidBySale($actor, $sale, $ids, $offline, $flags);
        }
    }
}
