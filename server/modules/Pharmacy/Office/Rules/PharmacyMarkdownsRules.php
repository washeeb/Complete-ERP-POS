<?php

namespace Modules\Pharmacy\Office\Rules;

use App\Office\Rules\GroceryMarkdownsRules;

/** Who may open and use PharmacyMarkdowns's screens, and which records they see (moved from the classic class, part 3). */
class PharmacyMarkdownsRules extends GroceryMarkdownsRules
{
    protected static string $module = 'pharmacy';
}
