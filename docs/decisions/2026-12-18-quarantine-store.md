# Quarantine store: never the default (2026-12-18)

- **Found by walking through the sales demo:** *What to order* opened on "Demo Grocery Spintex quarantine". Its code
  (GRSPX-QUAR) sorts before the main store's (GRSPX-W1), and seven places took a branch's first store by code.
- **One rule in the model, not a filter in each place:** `Warehouse::sellable()` is where goods may be sold from without
  anybody choosing (not a van, not the quarantine); `Warehouse::mainFirst()` is the order of every list.
- **The quarantine can still be chosen**, to count it, write it off or send it back to the supplier.
- **A WhatsApp channel made before this fix keeps the store it was given.** If that is a quarantine store, change it on
  the channel (Sales → Channels). It is not changed by the update: the store of a channel is the owner's choice.
