# The till's idle lock survives a reload

- **Found** while testing offline mode in Chrome and Edge: the lock lived only in the open page, so F5 or reopening the browser opened a locked till without a PIN.
- **Decided:** keep the lock on the device. localStorage, because it is read before the first screen is drawn, so the sale never shows for a moment. It holds no secret; clearing the browser's data also removes the till's pairing and sign-in.
- **A reload while someone is working does not ask for the PIN.** Only the idle time counts, so nothing changes for a cashier in the middle of a sale.
- A clock set back by more than a minute locks the till, because the idle time cannot be known.
