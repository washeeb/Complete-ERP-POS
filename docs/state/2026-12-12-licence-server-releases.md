# Licence server: releases and Zoe plans (2026-12-12)

- New synced entity `release` (`vendor_releases`: product, number, released_on, notes, is_published), model
  `App\Models\Vendor\VendorRelease`, `latest($product)` = newest published by version_compare.
- `vendor_plans.product` (default `zionex`), synced and validated against `config/editions.php` products.
- `LicenseSync::meta()` adds `product_features` (`VendorLicensing::PRODUCT_FEATURES`, Zoe's extras, kept in step with
  Zoe's `config/zoe.php`).
- Check-in: the report may carry `product`; `CheckinServer::answer` adds `latest` = {version, released_on, notes} or null
  (signed with the rest). Older Suite copies ignore it.
- Pairs with SES Licensing 1.3.0 (its PR 7: Zoe keys, plan product, Releases screen) and Zoe 12a-1 (its check-in reads
  `latest`). Neither is deployed: the licence server VPS is not bought yet.
