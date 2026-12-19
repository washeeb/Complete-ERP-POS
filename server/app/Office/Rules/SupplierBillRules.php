<?php

namespace App\Office\Rules;

use App\Domain\Payables\BillService;
use App\Models\GoodsReceipt;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Support\Erp;
use App\Support\Ui\Fields;
use App\Support\Ui\FinanceUi;
use App\Support\Ui\IndustryScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use SupplierBillResource's screens, and which records they see (moved from the classic class, part 3). */
class SupplierBillRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('payables.view') && config('erp.node.role') !== 'branch';
    }

    public static function canCreate(): bool
    {
        return Erp::canAnywhere('payables.manage') && config('erp.node.role') !== 'branch';
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return IndustryScope::branches(SupplierBill::query()->with('supplier'));
    }

    public static function getNavigationBadge(): ?string
    {
        $n = SupplierBill::where('status', 'pending_approval')->count();

        return $n ? (string) $n : null;
    }

    /** "GRN-HQ-000001 · Indomie noodles — 3 CTN to bill" → billable line data, for one supplier. */
    public static function billableLines(?string $supplierId, ?array $grnIds = null): array
    {
        if (! $supplierId) {
            return [];
        }
        $out = [];
        $q = GoodsReceipt::where('supplier_id', $supplierId)->where('status', 'posted')->when($grnIds, fn ($q) => $q->whereIn('id', $grnIds))->orderBy('number');
        foreach ($q->get() as $grn) {
            foreach (app(BillService::class)->billable($grn) as $l) {
                $out[$l['goods_receipt_line_id']] = $l + ['label' => "{$grn->number} · {$l['name']} — ".Fields::qty($l['open_qty'], $l['uom']).' to bill'];
            }
        }

        return $out;
    }

    /** @return array<string, array<string, mixed>> order line id => what can still be billed */
    public static function billableOrderLines(?string $supplierId): array
    {
        $s = $supplierId ? Supplier::find($supplierId) : null;

        return $s ? collect(app(BillService::class)->billableOrderLines($s))->keyBy('purchase_order_line_id')->all() : [];
    }

    public static function toDomain(array $data): array
    {
        $lines = [];
        foreach ($data['stock_lines'] ?? [] as $l) {
            $lines[] = ['goods_receipt_line_id' => $l['goods_receipt_line_id'], 'qty' => (string) $l['qty'], 'price_minor' => FinanceUi::toMinor($l['unit_cost']),
                'free_qty' => $l['free_qty'] ?? null, 'discount' => $l['discount'] ?? null];
        }
        foreach ($data['order_lines'] ?? [] as $l) {
            $lines[] = ['purchase_order_line_id' => $l['purchase_order_line_id'], 'qty' => (string) $l['qty'], 'price_minor' => FinanceUi::toMinor($l['unit_cost']),
                'discount' => $l['discount'] ?? null];
        }
        foreach ($data['expense_lines'] ?? [] as $l) {
            $lines[] = ['account_id' => $l['account_id'], 'description' => $l['description'] ?? null, 'amount_minor' => FinanceUi::toMinor($l['amount']), 'discount' => $l['discount'] ?? null,
                'tax_group_id' => $l['tax_group_id'] ?? null, 'department_id' => $l['department_id'] ?? null, 'project_id' => $l['project_id'] ?? null, 'maintenance_order_id' => $l['maintenance_order_id'] ?? null];
        }

        $minor = fn (string $k) => filled($data[$k] ?? null) ? FinanceUi::toMinor((string) $data[$k]) : null;

        return ['supplier_invoice_no' => $data['supplier_invoice_no'], 'bill_date' => $data['bill_date'], 'due_on' => $data['due_on'] ?? null,
            'note' => $data['note'] ?? null, 'lines' => $lines, 'tax_mode' => $data['tax_mode'] ?? 'added', 'discount' => $data['discount'] ?? null,
            'charges_minor' => $minor('charges') ?? 0, 'printed_total_minor' => $minor('printed_total'), 'printed_tax_minor' => $minor('printed_tax')];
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
}
