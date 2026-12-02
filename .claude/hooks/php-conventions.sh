#!/usr/bin/env bash
# PostToolUse (Edit|Write), run by post-edit.sh after Pint: report AGENTS.md rules that
# Pint and Rector do not fix, on the lines this change ADDED only.
#
# Reads the hook JSON on stdin and prints one line per hit on stdout. Prints nothing when
# the file is clean, and always exits 0: post-edit.sh turns any output into feedback for
# Claude. Fails open like pint-php.sh (no jq, odd path, not a PHP file: silent exit 0).
#
# Only added lines are checked (the `+` lines of `git diff -U0 HEAD`, or the whole file
# when it is untracked). Older code in app/ has hits of its own; flagging them would push
# Claude into fixes nobody asked for (AGENTS.md: propose refactors, then wait).
#
# Checks:
#   - `?->` on a property chain followed by `??`. `??` already absorbs a null property
#     read, so the `?->` is redundant. A METHOD call (`?->foo() ?? x`) is skipped on
#     purpose: `??` does not absorb a method call on null, so there the `?->` is needed.
#   - is_null(): Pint does not rewrite it, and AGENTS.md says `=== null`.
#   - app/ only: role checks and permission string literals. tests/Architecture/
#     ConventionsTest and tests/Feature/Identity/PermissionsClassTest enforce the same
#     two rules in CI; this is the same feedback a minute after the edit.
#
# Left out on purpose: inline fully qualified names (Pint's global_namespace_import
# fixes them) and now()/today() (whether a use is wrong is a judgement call).

command -v jq >/dev/null 2>&1 || exit 0

root="${CLAUDE_PROJECT_DIR:-$PWD}"
file=$(jq -r '.tool_response.filePath // .tool_input.file_path // empty')

[ -n "$file" ] && [ -f "$file" ] || exit 0

case "$file" in
    *.blade.php) exit 0 ;;
    "$root"/app/*.php | "$root"/database/*.php | "$root"/tests/*.php | "$root"/config/*.php) ;;
    *) exit 0 ;;
esac

rel="${file#"$root"/}"

# "<line>\t<text>" for every added line.
added=$(
    if git -C "$root" ls-files --error-unmatch -- "$rel" >/dev/null 2>&1; then
        git -C "$root" diff -U0 HEAD -- "$rel" 2>/dev/null | awk '
            /^@@/ { match($0, /\+[0-9]+/); n = substr($0, RSTART + 1, RLENGTH - 1) + 0; next }
            /^\+\+\+/ { next }
            /^\+/ { print n "\t" substr($0, 2); n++ }'
    else
        awk '{ print NR "\t" $0 }' "$file"
    fi
)

[ -n "$added" ] || exit 0

hits=""

# report <ERE> <message>: add a line for each added line matching the pattern.
report() {
    local found
    found=$(grep -E -- "$1" <<<"$added" | cut -f1)
    [ -n "$found" ] || return 0
    while IFS= read -r n; do
        hits+="$rel:$n  $2"$'\n'
    done <<<"$found"
}

prop='[A-Za-z_][A-Za-z0-9_]*'
report "\\?->${prop}((\\?)?->${prop})*[[:space:]]*\\?\\?" '`?->` on a property chain with `??`: `??` already absorbs a null dereference, drop the `?->` (AGENTS.md, Coding rules)'
report '(^|[^A-Za-z0-9_>:])is_null\(' 'is_null(): use `=== null` or `!== null` (AGENTS.md, Coding rules)'

case "$rel" in
    app/*)
        case "$rel" in
            app/Domain/Clients/Support/ProjectManagerEligibility.php) ;;
            *) report "->(hasRole|hasAnyRole|hasAllRoles)\\(|['\"]role:|@role\\b|@hasrole\\b" 'role name or role check in app/: check a Permissions:: constant instead (AGENTS.md, Authorisation)' ;;
        esac

        permissions="$root/app/Domain/Identity/Permissions.php"
        if [ "$rel" != "app/Domain/Identity/Permissions.php" ] && [ -f "$permissions" ]; then
            patterns=$(sed -n "s/.*const string [A-Z_]* = '\\([^']*\\)'.*/\\1/p" "$permissions" | awk '{ print "\047" $0 "\047"; print "\"" $0 "\"" }')
            if [ -n "$patterns" ]; then
                found=$(grep -F -f <(printf '%s\n' "$patterns") <<<"$added" | cut -f1)
                if [ -n "$found" ]; then
                    while IFS= read -r n; do
                        hits+="$rel:$n  permission string literal in app/: use the Permissions:: constant (AGENTS.md, Authorisation)"$'\n'
                    done <<<"$found"
                fi
            fi
        fi
        ;;
esac

[ -n "$hits" ] || exit 0

printf 'Convention check (lines this edit added; Pint does not fix these):\n%s' "$hits"
exit 0
