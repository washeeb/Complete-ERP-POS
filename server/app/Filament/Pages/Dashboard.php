<?php

namespace App\Filament\Pages;

use Filament\Pages\Dashboard as BaseDashboard;

/**
 * The classic panel's home, kept only while its sign-in steps remain (classic removal part 5): it opens the new back
 * office's Home. The classic dashboard panels are gone (part 4); Home (App\Domain\Office\HomeData) has its own.
 */
class Dashboard extends BaseDashboard
{
    public function mount(): void
    {
        $this->redirect('/office/');
    }

    public function getWidgets(): array
    {
        return [];
    }
}
