<?php

namespace Modules\Pharmacy\Office\Reports;

use App\Office\Reports\GroceryMarkdowns;

/** PharmacyMarkdowns's figures for the new back office, without the classic page around them. */
final class PharmacyMarkdowns extends GroceryMarkdowns
{
    protected static string $module = 'pharmacy';
}
