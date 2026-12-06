<?php

namespace App\Modules\Hooks;

use App\Domain\Support\Actor;
use App\Models\Customer;

/**
 * A section of the back office customer page a module adds (Module::customerParts()), for example Pharmacy's patient
 * record: what it shows, its edit form, and saving it as a page action of the same name.
 */
interface CustomerPart
{
    /** @return array<string, string>|null label => value to show; null when this person may not see it */
    public function show(Customer $customer): ?array;

    /** @return array<string, mixed>|null the edit form's current values; null when this person may not change it */
    public function form(Customer $customer): ?array;

    /** @return array<string, mixed> validation rules for saving */
    public function rules(): array;

    public function save(Actor $actor, Customer $customer, array $data): void;
}
