<?php

namespace App\Office\Rules;

use App\Domain\Modules\ModuleService;
use App\Models\MessageTemplate;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use MessageTemplateResource's screens, and which records they see (moved from the classic class, part 3). */
class MessageTemplateRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('messaging.templates');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return Erp::canAnywhere('messaging.templates');
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /** Table-booking messages only with Restaurant, appointment messages only with Services. */
    public static function getEloquentQuery(): Builder
    {
        return MessageTemplate::query()
            ->when(! ModuleService::enabledAnywhere('restaurant'), fn ($q) => $q->where('key', 'not like', 'reservation%'))
            ->when(! ModuleService::enabledAnywhere('services'), fn ($q) => $q->where('key', 'not like', 'appointment%'));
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
