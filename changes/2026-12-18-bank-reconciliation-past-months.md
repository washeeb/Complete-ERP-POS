### Fixed
- **Bank reconciliation for an earlier date** (every client). An item in one month's books that the bank showed in the
  next month made the earlier month's reconciliation show a difference as soon as it was matched. It is now counted as
  outstanding at that month end for good, so a reconciled month stays reconciled.
