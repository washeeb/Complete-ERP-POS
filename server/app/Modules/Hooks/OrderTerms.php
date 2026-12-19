<?php

namespace App\Modules\Hooks;

use App\Models\Customer;
use App\Models\CustomerOrder;
use App\Models\Product;
use App\Models\ProductUom;
use App\Models\Warehouse;

/**
 * A module's agreed terms for a customer's quotations and orders (Module::orderTerms()), for example Retail &
 * Wholesale's trade tiers, mixed-carton deals and minimum order. It answers null or nothing for a customer, or a
 * branch, it does not cover. The result is the line's agreed unit price, so deliveries and invoices follow by themselves.
 */
interface OrderTerms
{
    /** The price list for a customer who has none of their own; null for the company's default. */
    public function priceListId(Customer $customer, Warehouse $warehouse): ?string;

    /**
     * The discount on each line, by the line's key; a line without one keeps its list price.
     *
     * @param  array<int, array{product: Product, unit: ProductUom, qty_milli: int, price_minor: int}>  $lines
     * @return array<int, array{bp: int, note: string}>
     */
    public function discounts(Customer $customer, Warehouse $warehouse, array $lines): array;

    /** A standing note for the customer's orders ("deliver before 10"), filled in on a new quotation that has none. */
    public function note(Customer $customer, Warehouse $warehouse): ?string;

    /** Why this quotation is not an order yet (below the customer's minimum), in plain words; null when it may be. */
    public function problem(Customer $customer, CustomerOrder $order): ?string;

    /** The permission that lets someone accept it anyway, with a reason. */
    public function waivePermission(): string;

    /** False when the customer takes no back-orders: what a delivery leaves undelivered is let go instead of waiting. */
    public function backorders(Customer $customer, Warehouse $warehouse): bool;
}
