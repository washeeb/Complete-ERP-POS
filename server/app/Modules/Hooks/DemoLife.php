<?php

namespace App\Modules\Hooks;

use App\Domain\Demo\DemoScene;

/**
 * What goes on in a module's businesses during the sales demo's months of trading (`erp:demo-build`, part 5;
 * Module::demoLives()): production runs, van routes, repairs, bookings… Never on a live system. Called once, on the
 * opening day: it sets up what it needs and writes what will happen into the scene's agenda, dated; the build then walks
 * the days. What falls before the opening day or after today simply does not happen, so work is left open at the end.
 */
interface DemoLife
{
    public function open(DemoScene $scene): void;
}
