<?php

namespace App\Office\Rules;

use App\Models\Customer;
use App\Models\Tenant;
use App\Support\Erp;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use CustomerResource's screens, and which records they see (moved from the classic class, part 3). */
class CustomerRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('customers.view');
    }

    public static function canCreate(): bool
    {
        return Erp::canAnywhere('customers.manage');
    }

    public static function canEdit(Model $record): bool
    {
        return Erp::canAnywhere('customers.manage');
    }

    public static function canDelete(Model $record): bool
    {
        return false; // set inactive: invoices and sales refer to customers
    }

    public static function getEloquentQuery(): Builder
    {
        return Customer::query()->with('balance', 'priceList');
    }

    public static function money(?int $minor): string
    {
        return $minor === null ? '—' : Money::display($minor, self::currency());
    }

    public static function currency(): string
    {
        return Tenant::find(Erp::user()->tenant_id)->currency_code;
    }

    /** Form data → domain data (consents as booleans, money to minor units). */
    public static function toDomain(array $data): array
    {
        $data['consents'] = array_map(fn ($v) => (bool) $v, $data['consents'] ?? []);
        if (array_key_exists('credit_limit', $data)) {
            $data['credit_limit_minor'] = $data['credit_limit'] === null || $data['credit_limit'] === '' ? null : Money::toMinor((string) $data['credit_limit'], self::currency());
        }
        unset($data['credit_limit'], $data['consent_source']);

        return $data;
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
