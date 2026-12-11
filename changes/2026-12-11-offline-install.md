# Installing without GitHub or internet (backup route)

- **The release ZIP carries the PHP libraries** (`vendor/`, exactly the tested versions, no testing tools). Installing
  or updating no longer downloads about 130 libraries from GitHub and Packagist: `composer install` finds them in place
  and finishes even with no internet. The ZIP is about 15 MB bigger.
- **Offline pack for Windows** (`installer/windows/offline-pack.ps1`): made beforehand on any PC with internet, it holds
  PostgreSQL, PHP, Caddy and Composer, each checked against its maker's fingerprint. Put the `offline-pack` folder
  beside the setup file and the installer uses it by itself; `install.ps1 -OfflinePack <folder>` does the same.
  This is the backup route for when there is no internet at the installation or the download sites cannot be
  reached; the usual online installation is unchanged.
- When a download fails, the Windows installer says which site could not be reached and points to the offline pack,
  instead of a PowerShell error.
- The Ubuntu script copies the libraries from the ZIP too (Ubuntu's own packages still come through `apt`).
- A new packaging check installs from a release and the offline pack with every download site blocked.
- Free (owner 2026-12-11).
