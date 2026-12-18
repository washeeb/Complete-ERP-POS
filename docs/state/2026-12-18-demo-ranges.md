# Sales demo, part 2: ranges (2026-12-18)

Done: hook `App\Modules\Hooks\DemoRange` (`Module::demoRanges()`, `ModuleParts::demoRanges()`), one per industry module
(`modules/*/Domain/*DemoRange.php`), `App\Domain\Demo\GeneralRange` for Retail & Wholesale (its module has no code yet),
`DemoRanges` (catalogue + prices + cartons + EAN-13 in the 20–29 in-store range + recipes) and `DemoStock` (opening
stock per branch, batches with one product in six near expiry, IMEI-like serials). Business codes in config/demo.php.
Owner authenticator: secret in `server/storage/app/demo-owner-authenticator.txt` (kept across `--fresh`), QR page
`demo-owner-authenticator.html` beside it; never printed.
PC copy: launch entry "demo" now runs `php -S` with `server/storage/app/demo-router.php` (artisan serve dropped the
demo's environment and served the development database; nothing was changed there). Rebuild: about a minute.
Next: part 3, six months of trading.
