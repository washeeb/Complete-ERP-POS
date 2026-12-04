<?php

namespace App\Office\Rules;

use App\Domain\Inventory\InventoryService;
use App\Domain\Inventory\StockAdjustmentService;
use App\Domain\Support\DomainException;
use App\Models\StockAdjustment;
use App\Support\Erp;
use App\Support\Exports\Exporter;
use App\Support\Money;
use App\Support\Qty;
use App\Support\Ui\FinanceUi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use StockAdjustmentResource's screens, and which records they see (moved from the classic class, part 3). */
class StockAdjustmentRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('stock.view');
    }

    public static function canCreate(): bool
    {
        return Erp::canAnywhere('stock.adjust');
    }

    public static function canEdit(Model $record): bool
    {
        return $record->status === 'draft' && Erp::canAnywhere('stock.adjust');
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = Erp::branchIds('stock.view');

        return StockAdjustment::query()->with('warehouse')->withCount('lines')->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
    }

    /** @return array{headings: list<string>, rows: list<list<string>>, total: int} */
    public static function lineRows(StockAdjustment $r): array
    {
        $currency = FinanceUi::currency();
        $rows = [];
        $total = 0;
        if ($r->status === 'posted') {
            foreach ($r->lines()->with('product', 'unit.uom')->get() as $l) {
                $rows[] = [$l->line_no, $l->product->sku, $l->product->name, StockAdjustment::MODES[$l->mode], self::q($l->qty).' '.$l->unit->uom->code,
                    self::q($l->on_hand_before), self::q($l->change_qty), self::q(Qty::format(Qty::toMilli((string) $l->on_hand_before) + Qty::toMilli((string) $l->change_qty))),
                    $l->batch_no ?? '', InventoryService::ADJUSTMENT_REASONS[$l->reason_code ?? $r->reason_code] ?? '', $l->note ?? ''];
            }
            $total = $r->value_minor;
        } else {
            $p = app(StockAdjustmentService::class)->preview($r);
            foreach ($p['lines'] as $x) {
                $l = $x['line'];
                $rows[] = [$l->line_no, $l->product->sku, $l->product->name, StockAdjustment::MODES[$l->mode], self::q($l->qty).' '.$l->unit->uom->code,
                    Qty::format($x['before']), Qty::format($x['change']), Qty::format($x['after']), $l->batch_no ?? '',
                    InventoryService::ADJUSTMENT_REASONS[$l->reason_code ?? $r->reason_code] ?? '', $l->note ?? ''];
            }
            $total = $p['value'];
        }

        return ['headings' => ['#', 'SKU', 'Product', 'Change', 'Quantity', 'On hand before', 'Change (base units)', 'On hand after', 'Batch', 'Reason', 'Note'],
            'rows' => $rows, 'total' => $total, 'currency' => $currency];
    }

    private static function q($v): string
    {
        return $v === null ? '' : Qty::format(Qty::toMilli((string) $v));
    }

    public static function voucher(StockAdjustment $r, string $format)
    {
        $t = self::lineRows($r);
        $sheet = ['title' => "Stock adjustment {$r->number}", 'headings' => $t['headings'], 'rows' => $t['rows'],
            'note' => sprintf('%s · %s · Reason: %s%s · Status: %s · Prepared by %s%s · Value at average cost: %s. Signed (approved by): ______________________',
                $r->warehouse->code, $r->warehouse->name, InventoryService::ADJUSTMENT_REASONS[$r->reason_code] ?? $r->reason_code, $r->reference ? " ({$r->reference})" : '',
                StockAdjustment::STATUSES[$r->status], $r->created_by_name, $r->posted_by_name ? ", posted by {$r->posted_by_name}" : '', Money::format($t['total'], $t['currency']))];

        try {
            $actor = Erp::actor();

            return $format === 'pdf' ? app(Exporter::class)->pdf($actor, "Stock adjustment {$r->number}", [$sheet], branchId: $r->branch_id)
                : app(Exporter::class)->csv($actor, "Stock adjustment {$r->number}", [$sheet]);
        } catch (DomainException) {
            return null; // refused (e.g. a licence without output): the new back office says so
        }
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
