<?php

namespace App\Filament\Pages;

use App\Office\Reports\GroceryMarkdownsData;
use App\Office\Rules\GroceryMarkdownsRules;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Industries → Grocery → Markdowns: near-expiry markdowns and their stickers, and expired stock to write off, for the grocery stores
 * only (PharmacyMarkdowns: the same for the pharmacies). The same work as Stock → Batches & expiry, without the full batch list, where grocery staff look for it.
 */
class GroceryMarkdowns extends BatchesExpiry
{
    use GroceryMarkdownsData;

    /** The rules of this page (App\Office\Rules). */
    protected static function rules(): string
    {
        return GroceryMarkdownsRules::class;
    }

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = 'Grocery';

    protected static ?string $navigationLabel = 'Markdowns';

    protected static ?string $title = 'Near-expiry markdowns';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'grocery/markdowns';

    public bool $markdownsOnly = true; // without the full batch list

    /** Only for people who can see a branch that runs the module (a pharmacist at a pharmacy branch does not get the Grocery link). */
    public static function canAccess(): bool
    {
        return static::rules()::canAccess();
    }
}
