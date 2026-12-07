# Licences per product (2026-12-07)

Branch `licences-per-product` (ERP) and the same branch in SES-Licensing.

- Payload fields `product` and `edition`, optional, written only when given (`LicenseIssuer`, `make_key` in
  `license.rs`). Old keys keep their bytes; old ERPs ignore the fields.
- Checks in `LicenseManager::compute()`: product ≠ `config('editions.product')` → read-only; edition key ≠ edition copy
  (and neither is the Suite) → read-only. Status gains `product` and `edition`.
- `config/editions.php` gains `product` and `products`. `LicenseSync::meta()` sends `products` and `editions`.
- `VendorLicensing::issue()` takes `edition` (else the replaced licence's, else `suite`) and adds the industry to a
  module list. `modules()` now lists all non-core modules (storefront and logistics were missing).
- `LicensePageData::covers()` first row "Licensed for".
- SES Licensing: Product select on the Issue screen (suggested by `editionFor(plan modules)`), Product on the licence,
  certificate and CSV; edition from server `meta.editions`, else the built-in list.
- Next: ZionEX Platform repo, then ZionEX Ecclesia (its key will carry `product: ecclesia`).
