# SyncLytics SMS/WhatsApp bundles: provider, sizes and prices (2026-12-17)

**Found:** the owner asked for these to be decided (2026-12-17). Public price lists, checked 2026-12-17:
- **Arkesel:** about GHS 0.025 to 0.031 per SMS on credits that never run out (0.022 to 0.029 on 3-month credits).
  The relay already supports it.
- **mNotify:** GHS 0.027 to 0.035, never running out.
- **Hubtel:** no price per SMS published; about 0.033 reported by a third party.
- **WhatsApp (Meta, Ghana in "Rest of Africa"):** sources disagree, from about US$0.004 to 0.01 for utility
  messages and US$0.02 to 0.04 for marketing. Church and shop notices are most likely billed as **marketing**.

**Decided:**
- **SMS provider: Arkesel** (cheapest, with an API and sender-name approval), on credits that never run out. These
  match the bundles, which never run out either. **mNotify is the fallback:** if Arkesel fails or raises its prices,
  `MESSAGE_CREDIT_SMS_PROVIDER=mnotify` switches over without any code change.
- **SMS bundles** (one unit = one SMS part of 160 letters, or 70 with non-Latin letters), in GHS:

  | Bundle | SMS | Price | Per SMS |
  |---|---|---|---|
  | Starter | 500 | 25 | 0.050 |
  | Standard | 2,000 | 90 | 0.045 |
  | Large | 5,000 | 200 | 0.040 |
  | Bulk | 20,000 | 700 | 0.035 |

- **WhatsApp bundles** (one unit = one message), in GHS:

  | Bundle | Messages | Price | Per message |
  |---|---|---|---|
  | Starter | 100 | 60 | 0.60 |
  | Standard | 500 | 275 | 0.55 |
  | Large | 2,000 | 1,000 | 0.50 |

- **Bundles never run out**, so there is nothing to explain or refund.
- **Prices are before any VAT and levies** SyncLytics must charge.

**Why these prices:**
- **SMS** keeps a 30% to 50% margin over Arkesel's never-run-out rate, after about 2% payment fees. That pays for the
  sender-name requests and for support, and it stays below what a client pays a provider for small amounts.
- **WhatsApp** is priced for the marketing rate at the dearer end (up to about GHS 0.45 a message with the
  exchange rate). The cheapest is still a clear step up from SMS, and a church that wants it cheaper can use its own
  WhatsApp account for free.

**Check before go-live and every quarter:**
- Meta's official rate card for Ghana, and the template's category once Meta approves `client_message`.
- Arkesel's price list and the exchange rate. Change the prices if the margin falls below 25%.
