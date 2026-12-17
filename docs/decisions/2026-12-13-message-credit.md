# SyncLytics SMS/WhatsApp credit through the licence server (2026-12-13)

**Asked (owner):** clients may pay for SMS and WhatsApp "both ways": through their own provider account, or with
SyncLytics credit bundles. Prices, bundle sizes and SyncLytics' provider are decided later.

**Decided:**
- **The licence server relays the messages and keeps the credit.** It already knows every client installation and
  signs its answers, and it is SyncLytics' only server. Provider keys never leave it.
- **Credit is a ledger.** It is added in SES Licensing as an add-only synced record, like payments. Bought credit
  names a paid invoice of that client and is added once per invoice and channel. Free credit, or credit taken back,
  needs a note. The balance is the credit less what the relay charged. **Why:** an unpaid invoice never becomes credit,
  and every unit can be traced to a payment or a note.
- **The relay token comes in the signed check-in answer,** and only to the installation the licence belongs to, only
  while the licence stands. Each relay request carries the licence, the installation and the token. **Why:** nothing
  new for the owner to hand out, and revoking the licence stops the credit too.
- **A batch that needs more than is left is refused whole, before sending.** Only messages that went are charged:
  SMS by parts (GSM 160/153, otherwise 70/67), WhatsApp per message. The licence row is locked, so two batches cannot
  both spend the last credit.
- **The sender:** SMS goes out with the client's own sender name only once SyncLytics' provider approved it and it is
  on the licence; until then it uses SyncLytics' sender name. WhatsApp comes from SyncLytics' number with an approved
  template "{{1}}: {{2}}" (the client's name as signed in its licence, then the message). **Why:** providers refuse
  unapproved sender names, and members must see which church or business wrote.
- Off by default (`MESSAGE_CREDIT=false`) until the licence server and SyncLytics' accounts exist.
