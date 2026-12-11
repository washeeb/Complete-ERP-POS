# Clear review items, stock card, counted words (2026-12-11)

Branch `clear-review-items`.

- `App\Support\Words` (server) and `pos/src/words.ts` (till and office): `count`, `verb`/`word`, `list`, `qty`, `fit`.
  `CountedWordsTest` and `pos/src/words.test.ts` fail on any new "word(s)" in code people read.
- `ReviewQueue::add(..., $group)` brings an open item of the same type and group up to date (occurrences, last_seen_at,
  details.occasions, last 20); `ReviewQueue::negativeStock()` is the one place that words a product below zero (sales
  and node sync both use it). New columns: `group_key`, `occurrences`, `last_seen_at` (migration
  `2027_01_25_100001_clear_review_items`, which also rewords old items; `reword()` is public for its test).
- `SaleService::priceDiffSummary()` words old-price lines; details carry product, sku, line, qty, unit, both prices.
- `App\Domain\Office\ReviewDetails` builds what an opened item shows (facts, table, links, occasions, count action);
  `ReviewQueuePage.tsx` shows it in a dialog. `POST /office-api/counts` takes `product_ids` (spot count).
- `StockScreen::movements` returns `card` (opening/in/out/closing) and per-row `balance` when one product is chosen
  (window SUM over the product's whole history in the warehouses covered), and `found` (products the search found
  with no movement to show: on hand, last moved). `MovementsPage.tsx` shows both.
- Message templates with `{count}`, `{lines}`, `{rows}` placeholders now read "payments: {count}" etc.; templates a
  company already edited are theirs and unchanged.
