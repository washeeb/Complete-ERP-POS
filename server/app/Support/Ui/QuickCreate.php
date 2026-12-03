<?php

namespace App\Support\Ui;

use App\Domain\Customers\CustomerService;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Department;
use App\Models\Supplier;
use App\Models\Uom;
use Illuminate\Database\Eloquent\Model;

/** The record already there under a name, code or phone (adding without duplicates). */
class QuickCreate
{
    /** The record already there under that name, code or phone, if any. */
    public static function existing(string $kind, array $d): ?Model
    {
        $name = mb_strtolower(trim((string) ($d['name'] ?? '')));
        $byName = fn (string $class) => $name === '' ? null : $class::whereRaw('lower(name) = ?', [$name])->first();

        return match ($kind) {
            'category' => Category::whereRaw('lower(name) = ?', [$name])->whereNull('parent_id')->first(),
            'brand' => $byName(Brand::class),
            'uom' => Uom::where('code', strtoupper(trim((string) ($d['code'] ?? ''))))->first(),
            'supplier' => Supplier::where('code', strtoupper(trim((string) ($d['code'] ?? ''))))->first() ?? $byName(Supplier::class),
            'customer' => ($phone = CustomerService::normalisePhone((string) ($d['phone'] ?? ''))) ? Customer::where('phone', $phone)->first() : null,
            'department' => Department::where('code', strtoupper(trim((string) ($d['code'] ?? ''))))->first(),
            default => null,
        };
    }
}
