#!/usr/bin/env bash
# PostToolUse (Edit|Write), run by post-edit.sh after Pint and the convention check: when
# the edited file is a Pest test, run that one file.
#
# Reads the hook JSON on stdin. Prints nothing when the test passes (or when the file is
# not a test). Prints a short note when it is skipped, and the tail of the output when the
# test fails. Always exits 0: post-edit.sh turns any output into feedback for Claude.
# Fails open like pint-php.sh (no jq, no php, odd path: silent exit 0).
#
# Browser tests are skipped (slow). Tests use one MySQL database, task_logger_testing, so
# two runs at once collide: the hook skips when another test run is going, and takes a
# lock of its own so two edits in a row do not overlap. macOS has no flock or timeout, so
# the lock is an atomic mkdir and the time limit is a perl alarm.

command -v jq >/dev/null 2>&1 || exit 0

root="${CLAUDE_PROJECT_DIR:-$PWD}"
file=$(jq -r '.tool_response.filePath // .tool_input.file_path // empty')

[ -n "$file" ] && [ -f "$file" ] || exit 0

case "$file" in
    "$root"/tests/Browser/*) exit 0 ;;
    "$root"/tests/*Test.php) ;;
    *) exit 0 ;;
esac

command -v php >/dev/null 2>&1 || exit 0
[ -f "$root/artisan" ] || exit 0

rel="${file#"$root"/}"

if pgrep -f 'artisan test|vendor/bin/pest|paratest' >/dev/null 2>&1; then
    echo "Test hook skipped for $rel: another test run is using task_logger_testing. Run it yourself when that one finishes."
    exit 0
fi

lock="${TMPDIR:-/tmp}/task-logger-edited-test.lock"
# A lock left behind by a killed run is older than the time limit: clear it.
[ -d "$lock" ] && [ -n "$(find "$lock" -maxdepth 0 -mmin +3 2>/dev/null)" ] && rmdir "$lock" 2>/dev/null
if ! mkdir "$lock" 2>/dev/null; then
    echo "Test hook skipped for $rel: a previous test hook run is still going."
    exit 0
fi
trap 'rmdir "$lock" 2>/dev/null' EXIT

cd "$root" 2>/dev/null || exit 0

output=$(perl -e 'alarm 120; exec @ARGV' php artisan test --compact "$rel" 2>&1)
status=$?

[ "$status" -eq 0 ] && exit 0

if [ "$status" -eq 142 ]; then
    echo "Test hook: $rel took longer than 120 s and was stopped. Run it yourself."
    exit 0
fi

printf 'Test hook: %s failed (exit %s). If you wrote this test first (TDD red), that is expected. Last lines:\n' "$rel" "$status"
tail -n 40 <<<"$output"
exit 0
