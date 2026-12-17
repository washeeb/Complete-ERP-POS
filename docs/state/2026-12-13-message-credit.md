# SyncLytics message credit, part B1: the licence server (2026-12-13)

Branch `message-credit`. Off by default (`MESSAGE_CREDIT=false`); needs SyncLytics' provider accounts in the licence
server's `.env` (see `.env.example`, guide 6.3).

- Tables: `vendor_message_credits` (synced entity `credit`, add-only) and `vendor_message_sends` (server only).
  `vendor_licenses.message_token` (encrypted) and `message_sender` (synced, editable).
- `MessageCredit`:
  - `add`: a paid invoice of the licence's customer, once per invoice and channel; otherwise a note is required. Credit
    is never taken below zero.
  - `grant`: adds `messages: {token, sms, whatsapp, sender}` to the signed check-in answer of an active licence that
    has credit.
  - `authorise` and `send`: `POST /api/license/messages/send` and `/balance`. A batch of up to 100 is refused whole
    when the credit is short; only messages that went are charged (SMS by parts, WhatsApp per message).
  - Sending uses `Gateways::sms` and `Gateways::whatsapp` with SyncLytics' keys from config. WhatsApp uses template
    params [client name, text].
- Sync `meta.message_credit`: `{enabled, balances}` for the app.
- Tests: three new tests in `LicenseSyncTest` (28/28).

Next:
- **B2 Zoe:** a "SyncLytics credit" choice for SMS and WhatsApp that keeps the check-in grant and calls the relay.
- **B3 SES Licensing:** add credit to a licence, set the approved sender, show balances.
- Bundle sizes, prices and SyncLytics' provider are the owner's to decide.
