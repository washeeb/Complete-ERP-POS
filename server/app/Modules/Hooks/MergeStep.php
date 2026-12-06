<?php

namespace App\Modules\Hooks;

use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * What a module does with its records when two duplicates are merged and a plain move is not enough
 * (Module::mergeSteps()), for example a patient record that moves only when the kept customer has none.
 */
interface MergeStep
{
    /** @return list<string> what will happen, in plain words, for the preview ($k = the kept one's name, $c = the copy's) */
    public function moves(Model $copy, Model $keep, string $k, string $c): array;

    /** @param  Closure(class-string, string): void  $move  moves a model's rows from the copy to the kept one, by column */
    public function apply(Model $copy, Model $keep, Closure $move): void;
}
