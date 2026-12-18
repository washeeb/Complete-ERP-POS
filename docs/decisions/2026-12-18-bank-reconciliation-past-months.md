# Bank reconciliation is as at its date (2026-12-18)

Found by the sales demo's six months of statements: June, July, August and October each showed a difference, equal to the
pesewa to the items booked in the month and on the bank's statement in the next. `BankingService::reconciliation` took
"matched today" for "matched at that date". Now a match with any line after the date is counted by its lines up to the
date: outstanding on the ledger side, unrecorded on the statement side. Nothing is stored, so past months correct
themselves; matches and postings are unchanged. Lines cleared as older than the first statement stay cleared.
