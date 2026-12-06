<?php

namespace App\Modules\Hooks;

/** A product field a module checks when the product is saved (Module::productFields()), for example a Services prepaid pack. */
interface ProductField
{
    /** The value to store, checked and tidied; throw a DomainException with a plain message when it is wrong. */
    public function normalise(mixed $value): mixed;
}
