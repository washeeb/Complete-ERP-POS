<?php

namespace App\Filament\Pages;

use App\Http\Controllers\Office\CustomerScreenController;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Sales → Customer screen (owner 2026-11-29): the menu entry. The page is the new back office's
 * (/office/customer-screen): promotion slides and the mobile money QR code for the tills' customer screens.
 */
class CustomerScreen extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTv;

    protected static string|UnitEnum|null $navigationGroup = 'Sales';

    protected static ?string $navigationLabel = 'Customer screen';

    protected static ?string $title = 'Customer screen';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'customer-screen';

    protected string $view = 'filament.pages.office-page';

    public static function canAccess(): bool
    {
        return CustomerScreenController::can();
    }
}
