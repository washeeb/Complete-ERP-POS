# Sales demo: Logistics and Retail & Wholesale (2026-12-19)

`Modules\Logistics\Domain\LogisticsDemoLife` and `Modules\RetailWholesale\Domain\RetailWholesaleDemoLife`, registered
through `Module::demoLives()`. Riders: `'rider'` on a branch in `config/demo.php` (username `rider.<branch>`, PIN 29xx,
employed by `DemoPeople`); a business with logistics and no rider uses an outside courier. `DemoOnline` asks the shop's own
delivery hook (`ModuleParts::shopDelivery()`) for an area and time; such an order is completed by the rider, not by
`DemoOnline`. `DemoScene::lastWorkday()`: where unfinished work is left. Makola's store uses bins, so `DemoStockroom` counts
by bin. `DemoBuildTest` checks what is left for the presenter, and that rider cash agrees with the books.
