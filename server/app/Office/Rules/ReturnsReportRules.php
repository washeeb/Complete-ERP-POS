<?php

namespace App\Office\Rules;

use App\Domain\Pos\ReturnService;
use App\Domain\Support\Actor;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Support\Erp;
use App\Support\Exports\Exporter;
use App\Support\Money;

/** Who may open and use ReturnsReport's screens, and which records they see (moved from the classic class, part 3). */
class ReturnsReportRules
{
    public static function canAccess(): bool
    {
        return Erp::canAnywhere('sales.view');
    }

    /** The return slip as a PDF download (also for the new back office, App\Http\Controllers\Office\ReturnsController). */
    public static function slipPdf(Actor $actor, Sale $sale)
    {
        $m = fn (int $v) => Money::display($v, $sale->currency_code);
        $sale->loadMissing('lines', 'payments', 'branch');
        $original = $sale->original_sale_id ? Sale::find($sale->original_sale_id) : null;

        return app(Exporter::class)->pdf($actor, "Return {$sale->receipt_no}", [
            ['title' => 'Goods returned', 'headings' => ['Item', 'Quantity', 'Went to', 'Refund'], 'numeric' => [3],
                'rows' => $sale->lines->map(fn ($l) => [$l->name, rtrim(rtrim(ltrim((string) $l->qty, '-'), '0'), '.').' '.$l->uom_code, $l->returned_to === 'quarantine' ? 'Quarantine' : 'Shelf', $m(-(int) $l->line_total_minor)])->all(),
                'foot' => ['Refund', '', '', $m(-(int) $sale->total_minor)]],
        ], [], 'portrait', [
            'branch' => $sale->branch?->name,
            'facts' => array_filter(['Original receipt' => $original?->receipt_no, 'Date' => $sale->occurred_at->format('j M Y, H:i'), 'Reason' => (ReturnService::REASONS[$sale->return_reason_code] ?? null) ?: $sale->return_reason,
                'Refunded as' => $sale->payments->pluck('method')->unique()->map(fn ($p) => SalePayment::METHODS[$p] ?? $p)->implode(' + '), 'Taken by' => $sale->cashier_name, 'Approved by' => $sale->discount_approved_by_name]),
            'sign' => ['Customer', "Taken by: {$sale->cashier_name}", 'Approved by'],
        ]);
    }

    protected static bool $shouldRegisterNavigation = true;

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
