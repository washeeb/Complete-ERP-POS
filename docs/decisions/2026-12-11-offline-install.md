# Installing without GitHub or internet, 2026-12-11

**Found.** The owner asked whether the software can be installed without GitHub. No GitHub account was ever needed,
but every install and update ran `composer install`, which downloads about 130 libraries, nearly all stored on
github.com, and the Windows installer fetched Caddy from GitHub and PHP, PostgreSQL and Composer from their sites.
No internet, or one site down, stopped the installation.

**Decided (owner).**
- The release ZIP carries the PHP libraries. With `vendor/` matching `composer.lock`, `composer install` downloads
  nothing (proven with the network blocked), so the installers keep running it unchanged on both routes.
- A Windows offline pack is the **backup route only**, for when there is no internet at the installation or the
  sites cannot be reached. The usual installation stays online and unchanged.
- Free.

**Why this way.**
- Every install gets exactly the libraries that were tested, and the platform package (next part of the plan) then
  matters only when a release is built, never on a client's server.
- The pack is checked twice: against the makers' fingerprints when it is made, and against its own list when it is
  used, so a damaged USB copy is caught.
- Ubuntu is not covered by the pack: its system packages come through `apt`, and Ubuntu servers are normally online.
  The app's own libraries still come from the ZIP there.
