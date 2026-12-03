<?php

namespace App\Filament\Support;

use App\Support\Ui\PanelBrand as BasePanelBrand;
use Filament\Support\Colors\Color;

/**
 * The back office's look for the person signed in: their company's logo, icon and colour (Setup → Branding), or
 * the product's own until the company uploads one. Before signing in, a single-company installation shows that
 * company's logo; otherwise the product's.
 */
final class PanelBrand extends BasePanelBrand
{
    public static function colors(): array
    {
        return ['primary' => Color::hex(self::current()['color'])];
    }
}
