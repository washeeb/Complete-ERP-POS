<?php

namespace App\Filament\Pages;

use App\Filament\Support\ExportsPage;
use App\Office\Reports\RestaurantReportData;
use App\Office\Rules\RestaurantReportRules;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use UnitEnum;

/** Tips owed per person (paid with payroll) and voided items, for a period. */
class RestaurantReport extends Page
{
    use ExportsPage;
    use RestaurantReportData;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Restaurant';

    protected static ?string $navigationLabel = 'Tips & voids';

    protected static ?string $title = 'Tips & voids';

    protected static ?string $slug = 'restaurant-report';

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.pages.restaurant-report';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public static function canAccess(): bool
    {
        return RestaurantReportRules::canAccess();
    }

    public function mount(): void
    {
        $this->from = $this->from ?: now()->startOfMonth()->toDateString();
        $this->to = $this->to ?: now()->toDateString();
    }
}
