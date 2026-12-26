# Windows installer: updates that stop, speed, OPENSSL_CONF

- `installer/windows/install.ps1`: the backup before an update runs before anything is stopped; `Die` and unexpected
  errors start the old version's tasks again until the new software goes in; `Expand-Zip` uses Windows' `tar`, with
  `Expand-Archive` as the fallback; `OPENSSL_CONF` is set only in `php-worker.cmd` and the new `scheduler.cmd`, and an
  earlier computer-wide setting is taken back.
- `packaging.yml` (Windows) makes a backup fail on purpose and checks that the update stops and the server still answers.
- `server/tests/TestCase.php` fails a test when an audit row or outbox event is written outside a transaction.
- Clients get this with their next release; nothing to do by hand.
- That test rule found one real fault: `PricingRules::dismiss` (keep the current price) wrote its audit row outside a
  transaction. It and `PriceRepair` now use one.
- The Suite's tests cannot run with `--parallel` on the development PC (its database user may not create databases).
