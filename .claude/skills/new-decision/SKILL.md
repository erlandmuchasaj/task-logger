---
name: new-decision
description: "Record a new or changed business or access rule as the next D-xx in docs/SPEC.md section 3.1, and as an ADR in docs/adr/ when the architecture changes. Use it when AGENTS.md says a change needs a D-xx: the spec is silent and you took the narrowest default (marked 'Confirm: yes'), or the owner asked for a rule change. Writes docs only; never commits."
argument-hint: "<what was decided, or the Linear issue ID>"
---

Record the decision in `$ARGUMENTS` in `docs/SPEC.md` (and `docs/adr/` if it changes the architecture), the way `AGENTS.md` asks: "Where the truth is" and the "Before you say a task is done" list, item 8.

A screen-only change needs neither a D-xx nor an ADR. If that is all this is, say so and stop.

## 1. Get the content. Do not invent it

You need three things, from the caller, the Linear issue (`get_issue`, then `list_comments`) or the code you just built:

- **Source**: what the owner asked or what the spec says, and what it leaves open.
- **Default**: the rule the code implements. Name the config key, enum, policy or Action that holds it, so the owner can see where to change it.
- **Confirm**: the question(s) the owner must answer. A gap you filled yourself is always `Confirm: yes`.

If any of the three is missing, ask. Never add a field, status, enum value or rule the code does not have, and never write a Default the code does not implement.

## 2. Find the next number

```bash
grep -oE '^\*\*D-[0-9]+' docs/SPEC.md | grep -oE '[0-9]+' | sort -n | tail -1
```

The next D-xx is that number plus 1. Grep `docs/` for `D-<next>` to make sure nothing already uses it. Get today's date from `date +%F`; never guess it.

## 3. Write the entry

Insert it after the last D-xx entry in section 3.1, as the last thing before `### 3.2 Confirm before coding`, with one blank line on each side. Read the two or three entries just above it first and copy their shape:

```
**D-NN — Title. Asked by the owner (ISSUE, YYYY-MM-DD). Amends D-xx.**

- Source: ...
- Default: ...
- Confirm: yes. (1) ... (2) ...
```

- When the rule is a gap you filled and no owner asked for it, the heading is just `**D-NN — Title.**`. Add `Asked by the owner (...)` only when the owner did ask.
- Add `Amends D-xx`, `Extends D-xx` or `Builds on D-xx` only for entries you read and know it affects. A later D-xx overrides the earlier text; do not edit the earlier entry.
- Use `- Default, <aspect>:` bullets when the default has parts (access, layout, edge cases), as D-91 does.
- Plain sentences, English spelling as the neighbours write it. Money, days and hours in the units the code uses (minor units, tenths of a day, minutes).
- Do not touch section 3.2 unless the caller asks.

## 4. ADR, only if the architecture changes

A new module boundary, a new outbound service, a new storage or queue mechanism, a changed way of authorising: yes. A new field, rule or screen: no.

1. Next number: the highest `NNNN` in `docs/adr/` plus 1, as four digits. File: `docs/adr/NNNN-kebab-title.md`.
2. Copy the shape of `docs/adr/0011-countries-dev-optional-lookup.md`:

```
# ADR-NNNN: Title

- Status: Accepted (<who asked>, YYYY-MM-DD; recorded as D-NN)
- Context: ...
- Decision: ...
- Consequences: ...
- Rejected: ...
```

3. The D-xx links to it in its Default bullet, for example `(ADR-NNNN)`.

## 5. Find what the decision makes stale

Search `docs/SPEC.md` and `docs/0*.md` for text the new decision contradicts: `grep -n` for the module name, the permission, the field. List each passage as `file:line — what it says now`. Do not rewrite them unless the caller asks. `AGENTS.md` already names the known stale passages (the Directory, `Gate::before`, the folder list in `docs/04-architecture.md` section 3); do not list those again unless this decision touches them.

## 6. Report

Do not commit (commits go through `/commit`). Report:

- the new ID and title, and the file and line where it went;
- each "Confirm: yes" question, word for word, so the owner can answer it;
- the ADR file, if any;
- the stale passages from step 5;
- anything you could not fill in and had to ask about.
