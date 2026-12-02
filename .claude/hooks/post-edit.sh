#!/usr/bin/env bash
# PostToolUse (Edit|Write): one entry that runs, in order,
#   1. pint-php.sh         format the PHP file Claude just wrote
#   2. php-conventions.sh  report AGENTS.md rules Pint does not fix, on the added lines
#   3. run-edited-test.sh  run the file when it is a Pest test
#
# Why one script and not three hook entries: hooks that share a matcher run in parallel,
# so a second entry could read the file, or run the test, while Pint is still rewriting it.
#
# Each step reads the same hook JSON on stdin and prints feedback on stdout. A PostToolUse
# hook that exits 0 shows nothing to the model, so when any step printed something this
# script writes it to stderr and exits 2, which is how the text reaches Claude. When every
# step is silent it exits 0. A step that crashes is ignored: this hook never blocks a
# session (`composer test` in CI is the real gate).

command -v jq >/dev/null 2>&1 || exit 0

dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
input=$(cat)
feedback=""

for step in pint-php.sh php-conventions.sh run-edited-test.sh; do
    [ -f "$dir/$step" ] || continue
    chunk=$(printf '%s' "$input" | bash "$dir/$step" 2>/dev/null) || true
    [ -n "$chunk" ] && feedback+="$chunk"$'\n'
done

[ -n "$feedback" ] || exit 0

printf '%s' "$feedback" >&2
exit 2
