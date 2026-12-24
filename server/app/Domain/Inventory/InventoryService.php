<?php

namespace App\Domain\Inventory;

use App\Domain\Org\OwnLists;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\Product;
use App\Models\ProductUom;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Security\Authorizer;
use App\Support\Money;
use App\Support\Qty;
use App\Support\Words;
use Illuminate\Support\Facades\DB;

/**
 * Manual stock changes from the back office. Opening balances (once per product and warehouse)
 * and adjustments with a reason. Counts, receipts and transfers arrive in Phase 5;
 * approval of large adjustments arrives with them.
 */
final class InventoryService
{
    /** Stock movements that do not stop an opening balance: selling at the till before the count was loaded. */
    public const SELLING = ['sale', 'sale_return'];

    public const ADJUSTMENT_REASONS = [
        'damaged' => 'Damaged',
        'expired' => 'Expired',
        'spoilage' => 'Spoilage (fresh produce)',
        'kitchen_waste' => 'Kitchen waste',
        'consignment_in' => 'Consignment received (no cost)',
        'received_costed' => 'Received with a cost, no supplier invoice',
        'consignment_out' => 'Consignment returned to the consignor',
        'theft' => 'Theft / missing',
        'found' => 'Found / surplus',
        'own_use' => 'Own use / sample',
        'correction' => 'Correction of an earlier mistake',
    ];

    public function __construct(
        private readonly Recorder $recorder,
        private readonly Authorizer $authz,
        private readonly StockLedger $ledger,
    ) {}

    /** $qty is the signed change in the chosen unit, as a decimal string ("-2", "1.5"). */
    /** Correct a batch's expiry date (a mistyped date on receipt). Audited and synced; the batch keeps its stock. */
    public function correctBatchExpiry(Actor $actor, StockBatch $batch, string $expiresOn): StockBatch
    {
        if (! $actor->user || ! $this->authz->allowsAnywhere($actor->user, 'stock.adjust')) {
            throw new AccessDenied;
        }
        $batch->expires_on = $expiresOn;

        return $this->recorder->transaction(fn () => $this->recorder->save($actor, $batch, 'stock_batch.expiry_corrected', 'Expiry date corrected'));
    }

    /**
     * Correct a batch's expiry date from the screen, with the reason (owner request 2026-10-22): a date typed wrongly or
     * missing. The batch number itself is not renamed — a batch's identity comes from its number, on every server — so
     * stock under a wrong number is moved to the right batch with a stock adjustment instead.
     */
    public function correctBatch(Actor $actor, StockBatch $batch, ?string $expiresOn, string $reason): StockBatch
    {
        if (! $actor->user || ! $this->authz->allowsAnywhere($actor->user, 'stock.adjust')) {
            throw new AccessDenied;
        }
        if (mb_strlen(trim($reason)) < 3) {
            throw new DomainException('Say why the date is corrected (for example "mistyped at receiving").');
        }
        $batch->expires_on = $expiresOn ?: null;
        if (! $batch->isDirty()) {
            throw new DomainException('Nothing was changed.');
        }

        return $this->recorder->transaction(fn () => $this->recorder->save($actor, $batch, 'stock_batch.corrected', trim($reason)));
    }

    /**
     * Stock in batch OPENING gets its real date (the expiry sheet). With a batch number, the quantity (all that is left if
     * none) moves into that batch, inside the warehouse: no value and no quantity changes, so no adjustment to approve.
     * With none, batch OPENING itself takes the date, for what is left of it in every store.
     */
    public function dateOpeningStock(Actor $actor, Warehouse $warehouse, Product $product, string $expiresOn, string $batchNo = '', ?string $qty = null): void
    {
        if (! $actor->user || ! $this->authz->allows($actor->user, 'stock.adjust', $warehouse)) {
            throw new AccessDenied;
        }
        $opening = StockBatch::where('product_id', $product->id)->where('batch_no', 'OPENING')->first()
            ?? throw new DomainException("{$product->name} has no stock in batch OPENING.");
        if ($batchNo === '' || mb_strtoupper($batchNo) === 'OPENING') {
            $opening->expires_on = $expiresOn;
            if ($opening->isDirty()) {
                $this->recorder->save($actor, $opening, 'stock_batch.dated', 'Expiry sheet');
            }

            return;
        }
        $this->recorder->transaction(function () use ($actor, $warehouse, $product, $expiresOn, $batchNo, $qty, $opening) {
            $left = Qty::toMilli((string) (DB::table('stock_batch_levels')->where('warehouse_id', $warehouse->id)->where('batch_id', $opening->id)->lockForUpdate()->value('on_hand') ?? '0'));
            $milli = $qty === null ? $left : Qty::toMilli($qty);
            if ($milli <= 0 || $milli > $left) {
                throw new DomainException("{$product->name}: ".Qty::format($left).' left in batch OPENING in '.$warehouse->code.($qty === null ? '.' : ", so {$qty} cannot move."));
            }
            $to = app(StockBatches::class)->ensure($actor, $product, $batchNo, $expiresOn);
            $base = ProductUom::where('product_id', $product->id)->where('is_base', true)->firstOrFail();
            $this->ledger->post($actor, $warehouse, 'batch_assign', [
                ['product' => $product, 'unit' => $base, 'qty_milli' => -$milli, 'bin_id' => false, 'batch_id' => $opening->id],
                ['product' => $product, 'unit' => $base, 'qty_milli' => $milli, 'bin_id' => false, 'batch_id' => $to],
            ], "Expiry sheet: batch {$batchNo}", 'product', $product->id, alreadyHappened: true);
            $this->recorder->audit->record($actor, 'stock_batch.dated', $product, ['batch' => [null, $batchNo], 'expires_on' => [null, $expiresOn], 'qty' => [null, Qty::format($milli)]], 'Expiry sheet', $warehouse->branch_id);
        });
    }

    public function adjust(Actor $actor, Warehouse $warehouse, Product $product, ProductUom $unit, string $qty, string $type, string $reasonCode, ?string $note = null, ?string $unitCost = null,
        ?string $batchNo = null, ?string $expiresOn = null, array|string|null $serials = null): StockMovement
    {
        if (! $actor->user || ! $this->authz->allows($actor->user, 'stock.adjust', $warehouse)) {
            throw new AccessDenied;
        }
        if (! in_array($type, ['opening', 'adjustment'], true)) {
            throw new DomainException('Unknown stock change type.');
        }
        if ($type === 'adjustment' && ! OwnLists::has('adjustment_reasons', $reasonCode)) {
            throw new DomainException('Choose a reason for the adjustment.');
        }
        if (! $product->track_stock) {
            throw new DomainException("{$product->name} is not stock-tracked.");
        }
        $milli = Qty::toMilli($qty);
        if ($milli === 0) {
            throw new DomainException('Enter a quantity other than zero.');
        }
        if ($type === 'opening') {
            if ($milli < 0) {
                throw new DomainException('An opening balance cannot be negative.');
            }
            // One opening balance per product, or per batch for a batch-tracked product (several batches at go-live).
            // A receipt, an adjustment, a transfer, or the same batch again means it is too late. Till sales and returns are not:
            // a shop that starts selling before its count is loaded (owner 2026-11-15, SUPBOG: counted before the first sale,
            // loaded after) gets its opening balance, and stock on hand becomes the count less what was sold since.
            $history = StockMovement::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->whereNotIn('type', self::SELLING);
            $batchNo = trim((string) $batchNo);
            if ($product->track_batches && $batchNo !== '') {
                $batchId = StockBatch::where('product_id', $product->id)->where('batch_no', $batchNo)->value('id');
                $history->where(fn ($q) => $q->where('type', '<>', 'opening')->when($batchId, fn ($q2) => $q2->orWhere('batch_id', $batchId)));
            }
            if ($history->exists()) {
                throw new DomainException($product->track_batches && $batchNo !== ''
                    ? "Batch {$batchNo} already has an opening balance here, or this product has already moved (sold, received or adjusted); use an adjustment instead."
                    : 'This product already has stock history here; use an adjustment instead.');
            }
        }
        $decimals = $unit->uom->decimals;
        if ($milli % (10 ** (3 - $decimals)) !== 0) {
            throw new DomainException("{$unit->uom->name} allows ".Words::count($decimals, 'decimal place').'.');
        }
        $cost = $unitCost !== null && $unitCost !== '' ? Money::toMinor($unitCost, $actor->user->tenant->currency_code) : null;

        $received = $type === 'adjustment' && $reasonCode === 'received_costed';
        if ($received && ($cost === null || $cost <= 0 || $milli <= 0)) {
            throw new DomainException('Stock received with a cost: enter the quantity coming in and its cost.');
        }
        $reason = $type === 'opening' ? 'Opening balance' : OwnLists::label('adjustment_reasons', $reasonCode).($note ? ": {$note}" : '');

        return $this->recorder->transaction(function () use ($actor, $warehouse, $product, $unit, $milli, $type, $reason, $cost, $batchNo, $expiresOn, $serials, $received) {
            // Batch-tracked: a named batch (new or existing); without one, stock out is taken earliest expiry first.
            $batch = $product->track_batches && trim((string) $batchNo) !== '' ? ['batch_id' => app(StockBatches::class)->ensure($actor, $product, (string) $batchNo, $expiresOn)] : [];
            [$movement] = $this->ledger->post($actor, $warehouse, $received ? 'stock_received' : $type, [
                ['product' => $product, 'unit' => $unit, 'qty_milli' => $milli, 'unit_cost_minor' => $cost, 'serials' => $serials] + $batch,
            ], $reason, 'manual', null);
            $this->recorder->audit->record($actor, "stock.{$type}", $product, [
                'warehouse' => [null, $warehouse->code],
                'qty' => [null, Qty::format($milli).' '.$unit->uom->code],
            ], $reason, $warehouse->branch_id);

            return $movement;
        });
    }

    /**
     * Serial numbers for units already on hand (stock held before serial tracking was switched on, or count gains):
     * registers them in stock here, up to the quantity on hand that has no number yet. No stock moves.
     */
    public function registerSerials(Actor $actor, Warehouse $warehouse, Product $product, array|string $serials): int
    {
        if (! $actor->user || ! $this->authz->allows($actor->user, 'stock.adjust', $warehouse)) {
            throw new AccessDenied;
        }
        if (! $product->track_serials) {
            throw new DomainException("{$product->name} does not track serial numbers.");
        }
        $list = SerialRegistry::normalise($serials);

        return $this->recorder->transaction(function () use ($actor, $warehouse, $product, $list) {
            $onHand = intdiv(Qty::toMilli((string) (DB::table('stock_levels')->where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->lockForUpdate()->value('on_hand') ?? '0')), 1000);
            $numbered = DB::table('serial_numbers')->where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->where('status', 'in_stock')->count();
            if ($list === [] || count($list) > $onHand - $numbered) {
                throw new DomainException(sprintf('%s: %d on hand here without a serial number; you entered %d.', $product->name, max(0, $onHand - $numbered), count($list)));
            }
            $rows = [];
            foreach ($list as $s) {
                $id = SerialRegistry::idFor($product->tenant_id, $product->id, $s);
                $row = DB::table('serial_numbers')->where('id', $id)->lockForUpdate()->first();
                if ($row && $row->status === 'in_stock') {
                    throw new DomainException("{$product->name} {$s} is already in stock.");
                }
                $values = ['status' => 'in_stock', 'warehouse_id' => $warehouse->id, 'updated_at' => now()];
                $row ? DB::table('serial_numbers')->where('id', $id)->update($values + ['version' => $row->version + 1])
                    : DB::table('serial_numbers')->insert($values + ['id' => $id, 'tenant_id' => $product->tenant_id, 'product_id' => $product->id, 'serial' => $s,
                        'origin_node' => (string) config('erp.node.id'), 'version' => 1, 'created_at' => now()]);
                $rows[] = (array) DB::table('serial_numbers')->where('id', $id)->first();
            }
            $this->recorder->audit->record($actor, 'stock.serials_registered', $product, ['warehouse' => [null, $warehouse->code], 'serials' => [null, count($list)]], null, $warehouse->branch_id);
            $this->recorder->outbox->publishRaw($actor, 'serial_batch', $rows[0]['id'], 1, 'stock.serials_registered', ['serials' => ['rows' => $rows, 'links' => []]]);

            return count($list);
        });
    }
}
