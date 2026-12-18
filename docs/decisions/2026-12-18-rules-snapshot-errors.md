# Page-rules snapshot errors (2026-12-18)

- **Found:** the test fetched one sample record per page with `order by id`. Stock levels have no `id` column (their key is the
  product with the store). The failed query was caught and ignored, and PostgreSQL then refuses every later query in the same
  transaction, so every answer after it was frozen as "error", and the record checks after it were skipped. The product itself
  was never affected: only the test's own lookup used `id`.
- **Decided:** each question runs in its own savepoint, so one failure cannot hide the rest; the sample record is found by the
  table's own key and is no longer wrapped in a catch-all, so a broken lookup fails the test with its real message; and an
  answer that is an error fails the test instead of being frozen. Proved by putting the `id` lookup back: the test then fails
  with "column id does not exist".
- **Checked by hand:** the new answers. Pages of modules that are off are closed to everyone; branch staff get branch-limited
  lists; IT Admin gets no business lists; only the owner may change the owner's own user record; the tax-group count is the
  2 tax groups nobody has checked yet in a new company.
