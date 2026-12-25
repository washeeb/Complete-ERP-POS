#!/usr/bin/env bash
# Which tests this run needs: prints "server=true|false" and "pos=true|false" (see .github/workflows/ci.yml, job "scope").
# In doubt it says true. Needs the checked-out commit and its parents (fetch-depth: 2).
#   ci-scope.sh <event name> <owner/repo>
set -euo pipefail
event="$1"; repo="${2:-}"
server=true; pos=true; why="everything runs"

# Documents no test reads. Not docs/manual: EditionsTest reads the guide's chapters.
only_documents() {
  local files; files=$(git diff --name-only --no-renames HEAD^1 HEAD) || return 1
  [ -n "$files" ] && ! grep -qvE '^(changes/|CHANGELOG\.md$|docs/)' <<<"$files" && ! grep -qE '^docs/manual/' <<<"$files"
}

# Did this commit's own pull request pass both jobs? (skipped = documents only)
passed() {
  local n; n=$(gh api "repos/$repo/commits/$1/check-runs?per_page=100" \
    --jq '[.check_runs[] | select((.name == "server" or .name == "pos") and (.conclusion == "success" or .conclusion == "skipped")) | .name] | unique | length') || return 1
  [ "$n" = 2 ]
}

case "$event" in
  pull_request) # HEAD is the pull request merged into main; its first parent is main
    if git rev-parse -q --verify HEAD^2 >/dev/null && only_documents; then server=false; why="only documents changed"; fi ;;
  push) # a merge whose files are exactly those the pull request was tested with
    if git rev-parse -q --verify HEAD^2 >/dev/null && git diff --quiet HEAD^2 HEAD && passed "$(git rev-parse HEAD^2)"; then
      server=false; pos=false; why="the same files passed in the pull request"
    fi ;;
esac
echo "$why" >&2
echo "server=$server"
echo "pos=$pos"
