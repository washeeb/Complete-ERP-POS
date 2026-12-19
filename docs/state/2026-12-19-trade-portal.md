# Retail & Wholesale part 4: the trade portal (2026-12-19)

- **Licence:** add-on `trade_portal` is in `VendorLicensing::FEATURES` + `ADDON_FEATURES`, the `LicensePageData` labels
  and `config/demo.php`. SES Licensing 1.4.1 offers it (its PR 9, PR 10).
- **Core:**
  - `CustomerOrderService::placeForCustomer` holds the order when it is below the minimum or over credit; it never
    throws `below_terms`. `priceFor` prices the basket without saving.
  - `customer_orders.source` (`portal`).
  - `ReceivablesService::recordConfirmedPayment`: in the caller's transaction, no user.
  - `MomoCollections::requestForCustomer` / `customerStatus`. `apply()` records the payment on success when
    `customer_id` is set.
  - `momo_charges`: `device_id` is now nullable, plus `customer_id`, `invoice_ids` and `customer_payment_id`.
  - The MoMo requests list skips portal charges under "unused" and shows them as *Trade portal*.
  - New hook `Modules/Hooks/TodoPart` (`Module::todoParts()`), used by `TodoData`.
  - Three new templates: `trade_portal_code`, `trade_portal_invite`, `trade_portal_order`. The sign-in code is
    replaced by `······` in the message log after sending.
- **Module:**
  - Migration `2027_02_06_100001_trade_portal`: table `trade_portal_contacts` (replicated in the customers group) and
    `trade_accounts.portal_warehouse_id`.
  - `Domain/TradePortal`: sign-in, catalogue, basket, place, orders, statement, pay.
  - `Domain/PortalPeople`: staff add and take off people.
  - `Domain/PortalOrdersTodo`: held portal orders on the To-do of the rep, else of whoever may release.
  - `Http/PortalController`; `routes/public.php` (`/trade/{tenant slug}/…`, named `trade.*`); views
    `resources/views/trade/*`.
  - Office: `GET|POST wholesale/accounts/{id}/portal`, `POST wholesale/accounts/{id}/people/{person?}`, and
    `…/{person}/invite|remove`.
  - Merging customers moves portal people.
- **UI:** `pos/office/src/modules/RetailWholesale/PortalPeople.tsx`; a **Portal** button on Trade accounts rows.
- **Tests:** `modules/RetailWholesale/tests/PortalTest.php` (3).
- **Next:** rebuild the demo with Logistics and Retail & Wholesale (including portal people and a portal order), then
  update the PC copy.
