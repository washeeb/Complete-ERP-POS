<?php

namespace App\Filament\Pages;

use App\Office\Reports\TemperatureLogData;
use App\Office\Rules\TemperatureLogRules;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Stock → Temperature log: a month for one fridge, cold room, freezer or room — each day's lowest, highest and
 * average, minutes out of range, the signed checks, and every alarm with what was done and by whom. Printed (or saved
 * as PDF from the browser) for FDA / Good Pharmacy Practice inspections.
 */
class TemperatureLog extends Page
{
    use TemperatureLogData;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Sensors';

    protected static ?string $navigationLabel = 'Temperature log';

    protected static ?string $title = 'Temperature log';

    protected static ?string $slug = 'temperature-log';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.temperature-log';

    #[Url]
    public ?string $sensor = null;

    #[Url]
    public string $month = '';

    public static function canAccess(): bool
    {
        return TemperatureLogRules::canAccess();
    }
}
