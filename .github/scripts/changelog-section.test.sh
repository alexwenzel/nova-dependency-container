#!/usr/bin/env bash
# Self-test for changelog-section.sh. Run: bash .github/scripts/changelog-section.test.sh
set -uo pipefail

dir="$(cd "$(dirname "$0")" && pwd)"
script="$dir/changelog-section.sh"
fixtures="$dir/fixtures"
failures=0

# expect <exit code> <expected stdout> <args...>
expect() {
  local want_code="$1" want_out="$2" out code
  shift 2
  out="$(bash "$script" "$@" 2>/dev/null)"
  code=$?
  if [ "$code" = "$want_code" ] && [ "$out" = "$want_out" ]; then
    echo "ok   $* -> exit $code"
  else
    echo "FAIL $* -> exit $code (expected $want_code)"
    if [ "$out" != "$want_out" ]; then
      printf '  stdout:\n%s\n  expected:\n%s\n' "$out" "$want_out"
    fi
    failures=$((failures + 1))
  fi
}

# Success cases
expect 0 "$(printf '### Added\n\n- Feature one.\n- Feature [link](https://example.com).\n\n### Fixed\n\n- Bug two.')" 1.2.0 "$fixtures/valid.md"
expect 0 "- Old change." 1.1 "$fixtures/valid.md"
expect 0 "$(printf '### Fixed\n\n- Pending fix.')" Unreleased "$fixtures/valid.md"
expect 0 "- Only entry." 1.2.0 "$fixtures/released.md"
# Unreleased may be empty (only subheadings); output is empty then.
expect 0 "" Unreleased "$fixtures/released.md"
# Default file is CHANGELOG.md in the working directory.
tmp="$(mktemp -d)"
cp "$fixtures/valid.md" "$tmp/CHANGELOG.md"
cd "$tmp"
expect 0 "- Old change." 1.1
cd - > /dev/null
rm -rf "$tmp"

# Failure cases
expect 1 "" 9.9.9 "$fixtures/valid.md"           # section missing
expect 1 "" 1.2 "$fixtures/valid.md"             # prefix of 1.2.0 does not match
expect 1 "" "1.2.0." "$fixtures/valid.md"        # no regex matching on the version
expect 2 "" 1.2.0 "$fixtures/does-not-exist.md"  # unreadable file
expect 2 ""                                      # no arguments
expect 3 "" Unreleased "$fixtures/invalid.md"    # dated Unreleased
expect 3 "" 2.0.0 "$fixtures/invalid.md"         # no date
expect 3 "" 1.7.0 "$fixtures/invalid.md"         # wrong date format
expect 4 "" 1.9.0 "$fixtures/invalid.md"         # only subheadings
expect 5 "" 1.8.0 "$fixtures/invalid.md"         # duplicate section

if [ "$failures" -gt 0 ]; then
  echo "$failures test(s) failed"
  exit 1
fi
echo "all tests passed"
