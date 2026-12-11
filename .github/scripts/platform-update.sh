#!/usr/bin/env bash
# Swap the ZionEX Platform files kept in this repository for another release's (owner 2026-12-11): the Composer
# package in server/packages and the npm packages in pos/packages, then the lock files. Run from the repository root
# with GH_TOKEN able to read washeeb/zionex-platform. Used by .github/workflows/platform-update.yml; works by hand too:
#   GH_TOKEN=$(gh auth token) bash .github/scripts/platform-update.sh 0.7.0
set -euo pipefail
v="${1:?give the version, e.g. 0.7.0}"
tmp="$(mktemp -d)"
gh release download "v$v" --repo washeeb/zionex-platform --dir "$tmp" \
  --pattern "zionex-platform-$v.zip" --pattern "washeeb-zionex-tokens-$v.tgz" --pattern "washeeb-zionex-office-ui-$v.tgz"
for f in "zionex-platform-$v.zip" "washeeb-zionex-tokens-$v.tgz" "washeeb-zionex-office-ui-$v.tgz"; do
  test -s "$tmp/$f" || { echo "release v$v has no $f"; exit 1; }
done
rm -f server/packages/zionex-platform-*.zip pos/packages/washeeb-zionex-*.tgz
mv "$tmp/zionex-platform-$v.zip" server/packages/
mv "$tmp"/washeeb-zionex-*.tgz pos/packages/
# Composer: the new version, from the file just put in place (only the lock changes; the libraries are not installed here).
sed -i -E "s#(\"synclytics/zionex-platform\": )\"[^\"]+\"#\\1\"$v\"#" server/composer.json
(cd server && composer update synclytics/zionex-platform --no-install --no-scripts --no-interaction)
# npm: the till and back office take the same release.
(cd pos && npm install --package-lock-only --no-audit --no-fund \
  "./packages/washeeb-zionex-tokens-$v.tgz" "./packages/washeeb-zionex-office-ui-$v.tgz")
grep -q "\"synclytics/zionex-platform\": \"$v\"" server/composer.json
grep -q "washeeb-zionex-office-ui-$v.tgz" pos/package.json
echo "Platform files are now $v."
