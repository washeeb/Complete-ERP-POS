<?php

namespace App\Filament\Pages;

use App\Office\Rules\PossibleDuplicatesRules;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Setup → Possible duplicates (owner 2026-11-28): the menu entry. The page is the new back office's
 * (/office/duplicates): products, suppliers, customers, categories and brands that look alike, each with Merge into….
 */
class PossibleDuplicates extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentDuplicate;

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Possible duplicates';

    protected static ?string $title = 'Possible duplicates';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'duplicates';

    protected string $view = 'filament.pages.office-page';

    public static function canAccess(): bool
    {
        return PossibleDuplicatesRules::canAccess();
    }
}
