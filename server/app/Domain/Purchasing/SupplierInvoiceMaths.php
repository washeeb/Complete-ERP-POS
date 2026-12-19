<?php

namespace App\Domain\Purchasing;

use App\Domain\Pricing\TaxCalculator;
use App\Domain\Support\DomainException;
use App\Models\Product;
use App\Models\TaxGroup;
use App\Support\Money;
use App\Support\Qty;

/**
 * A supplier's invoice worked out as it is printed (owner request 2026-12-19), for direct purchases, supplier bills and
 * their corrections:
 *
 *  - VAT one of three ways: not charged at all, added on top of the prices, or already inside them. Only VAT the paper
 *    shows is claimed: "already inside" needs the VAT figure from the invoice;
 *  - a discount on a line, then one on the whole invoice (an amount, or a percentage like "5%"), and delivery or other
 *    charges, shared over the lines by value to the pesewa, so each product's cost is what was really paid for it.
 *
 * The result must agree with the totals printed on the paper: within 10 pesewas, or one per line on a long invoice
 * (VAT is rounded line by line).
 */
final class SupplierInvoiceMaths
{
    public const MODES = ['none' => 'No VAT charged', 'added' => 'VAT added on top of the prices', 'included' => 'VAT already in the prices'];

    public const ROUNDING_MINOR = 10;

    /**
     * @param  list<array{name?: string, qty: int, price: int, discount?: ?string, rates: list<array>}>  $lines  qty in thousandths, what is paid for (free goods left out)
     * @return array{lines: list<array{discount: int, net: int, tax: int, total: int, breakdown: list<array>, listed_net: int}>, subtotal: int, discount: int, charges: int, net: int, tax: int, total: int}
     *                                                                                                                                                                                                       listed_net: the line before tax at its printed price, with no discount or charge
     */
    public static function work(array $lines, string $mode, ?string $discount, int $charges, string $currency): array
    {
        if (! isset(self::MODES[$mode])) {
            throw new DomainException('Choose how the invoice shows VAT: not charged, added on top, or already in the prices.', 'tax_mode');
        }
        $tax = fn (int $amount, array $rates) => TaxCalculator::line($amount, $mode === 'none' ? [] : $rates, $mode === 'included');
        $listed = [];
        $off = [];
        foreach ($lines as $i => $l) {
            $listed[$i] = Qty::divRound($l['qty'] * $l['price'], 1000);
            $off[$i] = self::discount($l['discount'] ?? null, $listed[$i], $currency, $l['name'] ?? 'Line '.($i + 1));
        }
        $after = array_map(fn ($a, $o) => $a - $o, $listed, $off);
        $subtotal = array_sum($after);
        $whole = self::discount($discount, $subtotal, $currency, 'The invoice');
        if ($charges < 0) {
            throw new DomainException('Delivery and other charges cannot be negative: enter a discount instead.');
        }
        if ($charges - $whole !== 0 && $subtotal <= 0) {
            throw new DomainException('The lines come to nothing, so there is nothing to share a discount or charge over.');
        }
        $share = $charges - $whole === 0 ? array_fill(0, count($after), 0) : LandedCostService::spread($charges - $whole, $after);
        $out = [];
        foreach ($after as $i => $amount) {
            $t = $tax($amount + $share[$i], $lines[$i]['rates']);
            $out[] = ['discount' => $off[$i], 'net' => $t['net'], 'tax' => $t['tax'], 'total' => $t['gross'], 'breakdown' => $t['breakdown'],
                'listed_net' => $tax($listed[$i], $lines[$i]['rates'])['net']];
        }

        return ['lines' => $out, 'subtotal' => $subtotal, 'discount' => $whole, 'charges' => $charges, 'net' => array_sum(array_column($out, 'net')),
            'tax' => array_sum(array_column($out, 'tax')), 'total' => array_sum(array_column($out, 'total'))];
    }

    /** "65.44" → that amount; "5%" → 5 % of the amount it comes off. Never more than that amount. */
    public static function discount(?string $typed, int $on, string $currency, string $what): int
    {
        $typed = str_replace([' ', ','], '', trim((string) $typed));
        if ($typed === '') {
            return 0;
        }
        $percent = str_ends_with($typed, '%');
        $figure = rtrim($typed, '%');
        if (! preg_match('/^\d{1,12}(\.\d{1,4})?$/', $figure)) {
            throw new DomainException("{$what}: enter the discount as an amount (50.00) or a percentage (5%).", 'discount');
        }
        $minor = $percent ? Qty::divRound($on * (int) round((float) $figure * 10000), 1000000) : Money::toMinor($figure, $currency);
        if ($minor > max(0, $on)) {
            throw new DomainException("{$what}: the discount is more than the amount it comes off.", 'discount');
        }

        return $minor;
    }

    /** What must be copied from the paper before it can be posted. */
    public static function missing(string $mode, ?int $printedTotal, ?int $printedTax): ?string
    {
        return match (true) {
            $printedTotal === null => 'Enter the total printed on the invoice: it is checked against the lines.',
            $mode === 'included' && ! $printedTax => 'Enter the VAT and levies printed on the invoice. If the paper shows none, choose “No VAT charged”.',
            default => null,
        };
    }

    /** @return list<string> where the figures differ from the paper */
    public static function differences(string $mode, int $total, int $tax, int $lines, ?int $printedTotal, ?int $printedTax, string $currency): array
    {
        $ok = max(self::ROUNDING_MINOR, $lines);
        $m = fn (int $v) => Money::display($v, $currency);
        $out = [];
        if ($printedTotal !== null && abs($printedTotal - $total) > $ok) {
            $out[] = "This comes to {$m($total)} but the invoice says {$m($printedTotal)}: ".$m(abs($printedTotal - $total)).($total > $printedTotal ? ' too much.' : ' too little.');
        }
        if ($printedTax !== null && abs($printedTax - $tax) > $ok) {
            $out[] = $mode === 'none' ? "The invoice shows VAT and levies of {$m($printedTax)}, but “No VAT charged” is chosen."
                : "VAT and levies come to {$m($tax)} but the invoice says {$m($printedTax)}: check the tax on each line.";
        }

        return $out;
    }

    /**
     * Which way of showing VAT agrees with the printed total. VAT inside the prices and no VAT at all give the same
     * total, so only the VAT figure on the paper tells them apart.
     *
     * @param  array<string, array>  $worked  mode => work()
     * @return array{mode: string, why: string}|null
     */
    public static function suggest(array $worked, ?int $printedTotal, ?int $printedTax): ?array
    {
        if ($printedTotal === null || ! isset($worked['none'], $worked['added'])) {
            return null;
        }
        $fits = fn (string $mode) => abs($worked[$mode]['total'] - $printedTotal) <= max(self::ROUNDING_MINOR, count($worked[$mode]['lines']));

        return match (true) {
            $fits('none') && $printedTax > 0 => ['mode' => 'included', 'why' => 'The lines already come to the printed total, and the invoice shows VAT: it is inside the prices.'],
            $fits('none') => ['mode' => 'none', 'why' => 'The lines already come to the printed total and no VAT is shown, so the supplier added none.'],
            $fits('added') => ['mode' => 'added', 'why' => 'The lines come to the printed total once VAT and levies are added.'],
            default => null,
        };
    }

    /**
     * The same invoice all three ways, for a form as it is typed.
     *
     * @return array{worked: ?array, problems: list<string>, missing: ?string, suggestion: ?array}
     */
    public static function preview(array $lines, string $mode, ?string $discount, int $charges, string $currency, ?int $printedTotal, ?int $printedTax): array
    {
        $worked = [];
        foreach (array_keys(self::MODES) as $m) {
            $worked[$m] = self::work($lines, $m, $discount, $charges, $currency);
        }
        $w = $worked[$mode] ?? null;
        $suggestion = self::suggest($worked, $printedTotal, $printedTax);

        return ['worked' => $w, 'problems' => $w ? self::differences($mode, $w['total'], $w['tax'], count($lines), $printedTotal, $printedTax, $currency) : [],
            'missing' => $w ? self::missing($mode, $printedTotal, $printedTax) : null, 'suggestion' => $suggestion && $suggestion['mode'] !== $mode ? $suggestion : null];
    }

    /** The active rates of a tax group, as TaxCalculator takes them. */
    public static function rates(?string $taxGroupId): array
    {
        return $taxGroupId ? TaxGroup::with('rates')->find($taxGroupId)?->rates->where('is_active', true)
            ->map(fn ($r) => ['code' => $r->code, 'name' => $r->name, 'rate_bp' => $r->rate_bp])->values()->all() ?? [] : [];
    }

    public static function productRates(?string $productId): array
    {
        return $productId ? self::rates(Product::whereKey($productId)->value('tax_group_id')) : [];
    }

    /** A money box on a form, in minor units; null when empty. */
    public static function money(mixed $typed, string $currency): ?int
    {
        return $typed === null || trim((string) $typed) === '' ? null : Money::toMinor((string) $typed, $currency);
    }
}
