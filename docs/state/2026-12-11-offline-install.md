# Offline install (backup route), 2026-12-11

Done (branch offline-install):
- `release:build` runs `composer install --no-dev --optimize-autoloader` in the release copy (step 6), so the ZIP
  carries `vendor/`; `--without-libraries` (tests), `--composer=<path>` (a .phar runs with this PHP). Removes
  bootstrap/cache/*.php made on the build PC. Proven locally: 19.5 MB ZIP, `vendor/autoload.php`, no pestphp.
- Proven locally: with vendor/ present, `composer install --no-dev` succeeds with the network blocked (dead proxy)
  and an empty Composer cache.
- `install.ps1`: copies `vendor\` from the release (robocopy /MIR); `-OfflinePack <folder>` checks every file against
  `offline-pack.json` and fills the downloads folder, versions from the pack; `Get-Download` gives one clear message.
- `server-setup.iss`: passes `-OfflinePack` when `{src}\offline-pack\offline-pack.json` exists.
- `offline-pack.ps1`: PostgreSQL (fingerprint recorded), PHP (windows.php.net SHA-256), Caddy (SHA-512 list),
  Composer (getcomposer.org SHA-256). Defaults must stay in step with install.ps1's PgVersion/CaddyVersion.
- `install.sh`: rsyncs vendor/ from the release when present.
- Packaging job `windows-offline`: builds a release with vendor/, makes the pack, blocks the download hosts in the
  hosts file, installs with `-OfflinePack`, checks the sign-in page and a backup.

Next (plan in memory `platform-bundling-plan`): platform 0.6.0 (PR 6) → tag → Suite bundles the platform files and
gets the automatic update PR job (owner adds the read-only PLATFORM_READ_TOKEN secret).
