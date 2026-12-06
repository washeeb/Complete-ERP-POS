<?php

namespace App\Modules\Hooks;

use Illuminate\Database\Eloquent\Model;

/** Why one of a module's records cannot be archived yet (the sixth item of a Module::archiveTypes() entry). */
interface ArchiveGuard
{
    /** @return list<string> the reasons, in plain words; empty when it can be archived */
    public function why(Model $record): array;
}
