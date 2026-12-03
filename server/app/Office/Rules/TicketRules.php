<?php

namespace App\Office\Rules;

use App\Models\Ticket;
use App\Support\Erp;
use App\Support\Ui\IndustryScope;
use App\Support\Ui\ServiceUi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use TicketResource's screens, and which records they see (moved from the classic class, part 3). */
class TicketRules
{
    public static function canViewAny(): bool
    {
        return ServiceUi::can('helpdesk.view') || ServiceUi::can('helpdesk.raise');
    }

    public static function canCreate(): bool
    {
        return ServiceUi::can('helpdesk.work') || ServiceUi::can('helpdesk.raise');
    }

    public static function canEdit(Model $record): bool
    {
        return false; // worked from its page (reply, note, pass on, resolve)
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        if (! ServiceUi::can('helpdesk.work')) {
            return null;
        }
        $n = Ticket::where('assigned_to', Erp::user()?->id)->whereIn('status', ['new', 'open'])->count();

        return $n ? (string) $n : null;
    }

    public static function getEloquentQuery(): Builder
    {
        return IndustryScope::branches(ServiceUi::tickets(Ticket::query()->with(['customer', 'assignee'])));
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
