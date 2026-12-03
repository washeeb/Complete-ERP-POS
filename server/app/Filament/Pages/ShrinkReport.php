<?php

namespace App\Filament\Pages;

use App\Filament\Support\ExportsPage;
use App\Office\Reports\ShrinkReportData;
use App\Office\Rules\ShrinkReportRules;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use UnitEnum;

/** Stock lost — damaged, expired, spoiled, stolen, count shortages — at cost, by reason and by product. */
class ShrinkReport extends Page
{
    use ExportsPage;
    use ShrinkReportData;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowTrendingDown;

    protected static string|UnitEnum|null $navigationGroup = 'Stock';

    protected static ?string $navigationLabel = 'Shrink';

    protected static ?string $title = 'Shrink and write-offs';

    protected static ?int $navigationSort = 7;

    protected string $view = 'filament.pages.shrink-report';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url]
    public string $warehouse = '';

    public static function canAccess(): bool
    {
        return ShrinkReportRules::canAccess();
    }

    public function mount(): void
    {
        $this->from = $this->from ?: now()->startOfMonth()->toDateString();
        $this->to = $this->to ?: now()->toDateString();
        $this->updatedWarehouse();
    }
}
