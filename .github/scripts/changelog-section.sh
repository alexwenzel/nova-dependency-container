#!/usr/bin/env bash
# Print the body of one section of a Keep a Changelog file, without its heading.
#
#   changelog-section.sh <version> [file]      (file defaults to CHANGELOG.md)
#
# A release section looks like "## [1.2.0] - 2026-12-18". It must exist exactly once, carry a date
# (YYYY-MM-DD) and contain at least one entry. "### Added"-style subheadings alone do not count.
# The section "Unreleased" ("## [Unreleased]") must exist exactly once and must not carry a date;
# it may be empty, which is its normal state right after a release.
#
# Exit codes: 0 ok, 1 section missing, 2 usage error or unreadable file, 3 date missing (or a date on
# Unreleased), 4 section empty, 5 section found more than once.
#
# Only bash and POSIX awk are used, so the script runs on GitHub runners and macOS alike.
set -euo pipefail

if [ "$#" -lt 1 ] || [ "$#" -gt 2 ] || [ -z "$1" ]; then
  echo "usage: $0 <version> [file]" >&2
  exit 2
fi

version="$1"
file="${2:-CHANGELOG.md}"

if [ ! -r "$file" ]; then
  echo "error: cannot read $file" >&2
  exit 2
fi

awk -v version="$version" -v file="$file" '
  function heading_version(line,   v) {
    v = substr(line, 5)                 # strip "## ["
    return substr(v, 1, index(v, "]") - 1)
  }
  function fail(code, msg) {
    print "error: " msg > "/dev/stderr"
    failed = code
    exit code
  }
  /^## \[[^]]*\]/ {
    if (heading_version($0) == version) {
      found++
      if (found > 1) fail(5, "section [" version "] appears more than once in " file)
      rest = substr($0, index($0, "]") + 1)
      dated = (rest ~ /^ - [0-9][0-9][0-9][0-9]-[0-9][0-9]-[0-9][0-9]([ \t].*)?$/)
      if (version == "Unreleased" && rest !~ /^[ \t]*$/) fail(3, "section [Unreleased] must not carry a date or other text in " file)
      if (version != "Unreleased" && !dated) fail(3, "section [" version "] in " file " has no date, expected \"## [" version "] - YYYY-MM-DD\"")
      inside = 1
      next
    }
    inside = 0
    next
  }
  # Link reference definitions at the end of the file ("[1.1]: https://...") end a section too.
  /^\[[^]]+\]:[ \t]/ { inside = 0 }
  inside { body[++n] = $0 }
  END {
    if (failed) exit failed
    if (!found) {
      print "error: section [" version "] not found in " file > "/dev/stderr"
      exit 1
    }
    first = 1; last = n
    while (first <= last && body[first] ~ /^[ \t]*$/) first++
    while (last >= first && body[last] ~ /^[ \t]*$/) last--
    entries = 0
    for (i = first; i <= last; i++) if (body[i] !~ /^[ \t]*$/ && body[i] !~ /^###/) entries++
    if (!entries && version != "Unreleased") {
      print "error: section [" version "] in " file " is empty" > "/dev/stderr"
      exit 4
    }
    if (!entries) exit 0
    for (i = first; i <= last; i++) print body[i]
  }
' "$file"
