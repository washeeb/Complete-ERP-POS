<?php

namespace App\Office\Rules;

use App\Domain\Channels\WhatsappOrders;
use App\Models\WhatsappOrder;
use App\Support\Erp;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use WhatsappOrderResource's screens, and which records they see (moved from the classic class, part 3). */
class WhatsappOrderRules
{
    /** Shown once WhatsApp orders are switched on (or some came in), to people who handle online orders. */
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere(WhatsappOrders::PERMISSION)
            && (app(Settings::class)->get('whatsapp.orders', Erp::user()?->tenant_id) || WhatsappOrder::exists());
    }

    public static function canCreate(): bool
    {
        return false; // they come from WhatsApp
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = WhatsappOrder::where('status', 'new')->count();

        return $n ? (string) $n : null;
    }

    public static function from(WhatsappOrder $o): string
    {
        return trim(($o->customer?->name ?? $o->from_name ?? '').' +'.$o->from_phone);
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
    public static function getEloquentQuery(): Builder
    {
        return WhatsappOrder::query();
    }
}
