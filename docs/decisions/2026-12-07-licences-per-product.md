# Licences per product (2026-12-07)

**Found:** one signing key signs every key, so a Pharmacy client's key would open the Restaurant edition, and a ZionEX
key would open the coming church app. The key itself has to say what it is for.

**Decided:**
- Two optional payload fields, `product` and `edition`, added only when given. Keeping old keys byte-identical and
  `v=1` means no client needs a new key and older ERP versions accept new keys.
- A key for another product is read-only, not a warning: it is not a licence for this software at all.
- An edition key on another edition's copy is read-only. A Suite key opens any edition copy (the Suite includes it),
  and an edition key opens the Suite copy, where its modules already limit what opens. So moving a client to the Suite
  later needs only the Suite copy, not a new key.
- No plan field: the edition follows from the plan's only industry, and the issuer can change it. One fewer thing to
  keep in step between the server and SES Licensing.
- The industry is always added to an edition key's module list, so a hand-made module list cannot leave the edition
  without its own module (which would make the copy read-only).
- Department modules are now licensable from the generator; leaving them out was an oversight in `modules()`.
