<?php

namespace App\Modules\Hooks;

use App\Models\User;

/** A group a module adds to a person's To-do (Module::todoParts()), such as trade portal orders waiting for them. */
interface TodoPart
{
    /**
     * @return array{key: string, label: string, hint: string, count: int, url: ?string, inline: bool, items: list<array<string, mixed>>}|null
     *                                                                                                                                         null when nothing waits for this person
     */
    public function group(User $user): ?array;
}
