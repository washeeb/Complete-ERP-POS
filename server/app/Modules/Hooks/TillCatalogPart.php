<?php

namespace App\Modules\Hooks;

use App\Models\Device;

/** Something the till keeps with its catalogue (Module::tillCatalog()), for example Fashion's styles for the size × colour picker. */
interface TillCatalogPart
{
    /** null (or false) when the module is off at the till's branch. */
    public function for(Device $device): mixed;
}
