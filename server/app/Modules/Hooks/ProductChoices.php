<?php

namespace App\Modules\Hooks;

/** A pick list on the back office product form (Module::productChoices()), for example Restaurant's kitchen stations. */
interface ProductChoices
{
    /** @return list<array{id: string, label: string}> empty when the module is not used anywhere */
    public function for(): array;
}
