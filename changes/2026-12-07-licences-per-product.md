### Added
- **Licences per product:** a licence key can now say which product and edition it opens, such as *ZionEX Pharmacy*.
  - A key for another product (for example the church app) makes the copy read-only, with a message naming the
    product the key is for. So does a key for one edition on another edition's copy (a Restaurant key on Pharmacy).
  - A *ZionEX Suite* key still opens every ZionEX copy, and an edition key opens the Suite with its modules only.
    Keys issued before have no product and read as *ZionEX Suite*, so no client needs a new key.
  - The licence page shows **Licensed for**.
  - The licence generator and `license:issue --edition=…` choose the edition and always include its industry; the
    generator keeps it on renewal.
  - The sync sends the list of products and editions to SES Licensing.

### Fixed
- Licences issued from the licence generator could not include the department modules (online store, logistics).
