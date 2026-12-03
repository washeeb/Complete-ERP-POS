<?php

namespace App\Office\Rules;

use App\Domain\Crm\Crm;
use App\Models\CrmCampaign;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use CrmCampaignResource's screens, and which records they see (moved from the classic class, part 3). */
class CrmCampaignRules
{
    public static function canViewAny(): bool
    {
        return Crm::enabled() && (Erp::canAnywhere('crm.campaigns') || Erp::canAnywhere('crm.view'));
    }

    public static function canCreate(): bool
    {
        return Crm::enabled() && Erp::canAnywhere('crm.campaigns');
    }

    public static function canEdit(Model $record): bool
    {
        return self::canCreate() && in_array($record->status, ['draft', 'scheduled'], true);
    }

    public static function canDelete(Model $record): bool
    {
        return false; // cancelled, kept with what was sent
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
        return CrmCampaign::query();
    }
}
