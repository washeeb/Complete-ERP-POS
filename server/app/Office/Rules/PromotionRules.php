<?php

namespace App\Office\Rules;

use App\Models\Promotion;
use App\Support\Erp;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use PromotionResource's screens, and which records they see (moved from the classic class, part 3). */
class PromotionRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('promotions.manage') || Erp::canAnywhere('catalog.view');
    }

    public static function canCreate(): bool
    {
        return Erp::canAnywhere('promotions.manage') && config('erp.node.role') !== 'branch';
    }

    public static function canEdit(Model $record): bool
    {
        return self::canCreate();
    }

    public static function canDelete(Model $record): bool
    {
        return false; // switch off instead: sales name the promotions they used
    }

    /** Form ⇄ model: percentages and money are entered as people write them. */
    public static function toForm(Promotion $p): array
    {
        $cur = CustomerRules::currency();

        return ['percent' => $p->value_bp ? rtrim(rtrim(number_format($p->value_bp / 100, 2, '.', ''), '0'), '.') : null,
            'amount' => $p->value_minor ? Money::format($p->value_minor, $cur) : null,
            'min_spend' => $p->min_spend_minor ? Money::format($p->min_spend_minor, $cur) : null];
    }

    public static function toDomain(array $d): array
    {
        $cur = CustomerRules::currency();
        $d['value_bp'] = isset($d['percent']) && $d['percent'] !== '' ? (int) round((float) $d['percent'] * 100) : ($d['type'] === 'buy_x_get_y' ? 10000 : 0);
        $d['value_minor'] = isset($d['amount']) && $d['amount'] !== '' ? Money::toMinor((string) $d['amount'], $cur) : 0;
        $d['min_spend_minor'] = isset($d['min_spend']) && $d['min_spend'] !== '' ? Money::toMinor((string) $d['min_spend'], $cur) : 0;
        foreach (['buy_qty', 'get_qty', 'bundle_qty'] as $f) {
            $d[$f] = (int) ($d[$f] ?? 0);
        }
        unset($d['percent'], $d['amount'], $d['min_spend']);

        return $d;
    }

    public static function describe(Promotion $p): string
    {
        $m = fn ($v) => CustomerRules::money($v);
        $pct = fn () => rtrim(rtrim(number_format($p->value_bp / 100, 2), '0'), '.').' %';

        return match ($p->type) {
            'percent' => $pct().' off',
            'amount_off' => $m($p->value_minor).' off each',
            'buy_x_get_y' => "Buy {$p->buy_qty} get {$p->get_qty} ".($p->value_bp >= 10000 ? 'free' : $pct().' off'),
            'bundle' => "{$p->bundle_qty} for ".$m($p->value_minor),
            default => ($p->value_bp ? $pct() : $m($p->value_minor)).' off'.($p->min_spend_minor ? ' over '.$m($p->min_spend_minor) : ''),
        };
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

    /** The classic framework's default. */
    public static function getEloquentQuery(): Builder
    {
        return Promotion::query();
    }
}
