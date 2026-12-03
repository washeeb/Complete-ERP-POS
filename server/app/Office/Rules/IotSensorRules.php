<?php

namespace App\Office\Rules;

use App\Domain\Iot\Sensors;
use App\Models\IotSensor;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use IotSensorResource's screens, and which records they see (moved from the classic class, part 3). */
class IotSensorRules
{
    public static function allowed(string $permission): bool
    {
        return Sensors::enabled() && Erp::canAnywhere($permission);
    }

    public static function canViewAny(): bool
    {
        return self::allowed('iot.view');
    }

    public static function canCreate(): bool
    {
        return self::allowed('iot.manage');
    }

    public static function canEdit(Model $record): bool
    {
        return self::allowed('iot.view'); // the page shows readings and checks; saving needs iot.manage
    }

    public static function canDelete(Model $record): bool
    {
        return false; // switched off, kept with its log
    }

    public static function getNavigationBadge(): ?string
    {
        if (! self::allowed('iot.view')) {
            return null;
        }
        $n = self::scoped(IotSensor::query())->where('status', 'alarm')->count();

        return $n ? (string) $n : null;
    }

    public static function scoped(Builder $q): Builder
    {
        $b = Erp::branchIds('iot.view');

        return $b === null ? $q : $q->whereIn('branch_id', $b);
    }

    public static function getEloquentQuery(): Builder
    {
        return self::scoped(IotSensor::query()->with(['branch']));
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
