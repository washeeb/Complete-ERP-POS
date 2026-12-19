<?php

namespace App\Domain\Office;

use App\Domain\Payables\PurchaseCorrections;
use App\Domain\Purchasing\SupplierInvoiceMaths;
use App\Domain\Support\Actor;
use App\Models\DirectPurchase;
use App\Models\PurchaseCorrection;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Support\Money;
use App\Support\Ui\Fields;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * "Totals on the invoice", the same on a direct purchase, a supplier bill and Correct (owner 2026-12-19): how VAT is
 * shown, the discount, delivery, and the VAT and total printed on the paper, with the answer worked out as it is typed.
 */
final class InvoiceTotals
{
    public const FIELDS = ['tax_mode', 'discount', 'charges', 'printed_tax', 'printed_total'];

    public static function plain(?int $minor, string $currency): string
    {
        return $minor === null ? '' : number_format($minor / (10 ** Money::exponent($currency)), Money::exponent($currency), '.', '');
    }

    /** @return array<string, string> the form's fields, empty for a new document */
    public static function values(DirectPurchase|SupplierBill|null $d, string $currency): array
    {
        return ['tax_mode' => $d?->tax_mode ?? '', 'discount' => $d?->discount ?? '', 'charges' => $d?->charges_minor ? self::plain($d->charges_minor, $currency) : '',
            'printed_tax' => self::plain($d?->printed_tax_minor, $currency), 'printed_total' => self::plain($d?->printed_total_minor, $currency)];
    }

    /** @param  bool  $typing  while the form is being filled in: the VAT choice may still be empty */
    public static function rules(string $in, bool $typing = false): array
    {
        return ["{$in}.tax_mode" => [$typing ? 'nullable' : 'required', Rule::in(array_keys(SupplierInvoiceMaths::MODES))], "{$in}.discount" => ['nullable', 'string', 'max:20'],
            "{$in}.charges" => ['nullable', 'numeric', 'min:0'], "{$in}.printed_tax" => ['nullable', 'numeric', 'min:0'], "{$in}.printed_total" => ['nullable', 'numeric', 'min:0']];
    }

    public static function messages(string $in): array
    {
        return ["{$in}.tax_mode.required" => 'Choose how the invoice shows VAT: not charged, added on top, or already in the prices.',
            "{$in}.printed_total.required" => 'Enter the total printed on the invoice: it is checked against the lines.',
            "{$in}.charges.numeric" => 'Delivery and other charges must be an amount.', "{$in}.printed_tax.numeric" => 'The VAT on the invoice must be an amount.'];
    }

    public static function modes(): array
    {
        return PurchaseOrdersScreen::choices(SupplierInvoiceMaths::MODES);
    }

    /** Suppliers to choose from, each with how their last invoice showed VAT. */
    public static function suppliers(Builder $query): array
    {
        return $query->orderBy('name')->get(['id', 'name', 'invoice_tax_mode'])->map(fn (Supplier $s) => ['id' => $s->id, 'label' => $s->name, 'tax_mode' => $s->invoice_tax_mode])->values()->all();
    }

    /** What the form shows under the fields, from SupplierInvoiceMaths::preview (and the unit cost of each line, where there is one). */
    public static function answer(array $p, string $currency): array
    {
        $s = $p['suggestion'];

        return ['exponent' => Money::exponent($currency), 'totals' => $p['worked'] ? array_diff_key($p['worked'], ['lines' => 1]) : null, 'problems' => $p['problems'], 'missing' => $p['missing'],
            'suggestion' => $s ? $s + ['label' => SupplierInvoiceMaths::MODES[$s['mode']]] : null, 'line_costs' => (object) ($p['line_costs'] ?? [])];
    }

    /** For Correct: the document as it stands now, ready to change; null when this person may not. */
    public static function correct(Actor $actor, ?SupplierBill $bill): ?array
    {
        $svc = app(PurchaseCorrections::class);
        if (! $bill || ! $svc->may($actor, $bill)) {
            return null;
        }
        $cur = $bill->currency_code;
        $now = $svc->state($bill);

        return [
            'values' => ['tax_mode' => $now['tax_mode'], 'discount' => $now['discount'] ?? '', 'charges' => $now['charges_minor'] ? self::plain($now['charges_minor'], $cur) : '',
                'printed_tax' => self::plain($now['printed_tax_minor'], $cur), 'printed_total' => self::plain($now['printed_total_minor'], $cur),
                'paid' => self::plain($now['paid'], $cur), 'reason' => '',
                'lines' => (object) array_map(fn ($l) => ['price' => self::plain($l['price_minor'], $cur), 'discount' => $l['discount'] ?? ''], $now['lines'])],
            'lines' => $bill->lines->map(fn ($l) => ['id' => $l->id, 'what' => $l->description, 'qty' => Fields::qty($l->qty),
                'free' => (float) $l->free_qty > 0 ? Fields::qty($l->free_qty) : null])->values()->all(),
            'modes' => self::modes(), 'paid' => $now['paid'] !== null,
        ];
    }

    public static function correctRules(): array
    {
        return self::rules('values') + ['values' => ['required', 'array'], 'values.paid' => ['nullable', 'numeric', 'min:0'], 'values.reason' => ['nullable', 'string', 'max:255'],
            'values.lines' => ['nullable', 'array', 'max:300'], 'values.lines.*.price' => ['nullable', 'numeric', 'min:0'], 'values.lines.*.discount' => ['nullable', 'string', 'max:20']];
    }

    /** @return list<array> what was put right after posting, oldest first: each figure that changed */
    public static function corrections(?SupplierBill $bill): array
    {
        if (! $bill) {
            return [];
        }
        $m = fn (?int $v) => $v === null ? '—' : Money::display($v, $bill->currency_code);
        $row = fn (string $label, string $from, string $to) => $from === $to ? null : ['label' => $label, 'from' => $from, 'to' => $to];
        $price = fn (array $l) => $m($l['price_minor']).($l['discount'] ? " less {$l['discount']}" : '');

        return $bill->corrections()->with('correctionBill', 'correctionPayment')->get()->map(function (PurchaseCorrection $c) use ($m, $row, $price, $bill) {
            [$old, $new] = [$c->before, $c->after];
            $lines = $bill->lines->map(fn ($l) => isset($old['lines'][$l->id], $new['lines'][$l->id]) ? $row($l->description, $price($old['lines'][$l->id]), $price($new['lines'][$l->id])) : null)->all();

            return ['id' => $c->id, 'on' => $c->created_at->toDateString(), 'by' => $c->created_by_name, 'reason' => $c->reason, 'bill' => $c->correctionBill?->number,
                'payment' => $c->correctionPayment?->number,
                'changes' => array_values(array_filter([
                    $row('VAT', SupplierInvoiceMaths::MODES[$old['tax_mode']], SupplierInvoiceMaths::MODES[$new['tax_mode']]),
                    $row('Discount', $m($old['discount_minor']), $m($new['discount_minor'])),
                    $row('Delivery and other charges', $m($old['charges_minor']), $m($new['charges_minor'])),
                    ...$lines,
                    $row('Before tax', $m($old['net']), $m($new['net'])), $row('VAT and levies', $m($old['tax']), $m($new['tax'])),
                    $row('Total', $m($old['total']), $m($new['total'])), $row('Paid', $m($old['paid']), $m($new['paid'])),
                ]))];
        })->all();
    }
}
