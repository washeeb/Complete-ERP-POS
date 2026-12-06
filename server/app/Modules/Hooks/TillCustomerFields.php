<?php

namespace App\Modules\Hooks;

use App\Models\User;

/**
 * Fields a module adds to each customer the till keeps for offline lookup (Module::tillCustomers()), for example a
 * patient's allergies and NHIS card for pharmacy staff only.
 */
interface TillCustomerFields
{
    /**
     * Null when this person's till must not receive them. Otherwise `version` (part of the list's version, so the till
     * reloads when they change) and `fields` (customer id => the fields to add).
     *
     * @return array{version: string, fields: \Closure(string): array<string, mixed>}|null
     */
    public function for(User $user, string $tenantId): ?array;
}
