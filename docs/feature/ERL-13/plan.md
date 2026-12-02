# ERL-13: MCP server for employees

## Context
Employees can only use task-logger through the web app, which is slow for quick questions ("have I logged today?") and quick entries. ERL-13 adds an MCP server inside the app. An employee connects their own AI agent with a personal access token, and the agent reads and writes that employee's own data only. This reverses ADR-0004 and D-25 ("no MCP in v1"). Every decision below was settled with the owner in a grilling session (Q1-Q17).

## Decisions (become D-93 and D-94 in SPEC §3.1, "Confirm: yes")
**D-93: MCP access and tokens**
- Package `laravel/mcp` ^1.3 becomes a direct `require` (v1.3.0 is already in the lock via Boost). `laravel/sanctum` is added for personal access tokens. Bearer header only, no OAuth.
- The endpoint is `/mcp` (`routes/ai.php`, `Mcp::web`). The help and token page is a Filament page at `/app/mcp`.
- Tokens have full access and no expiry. The plain token is shown once, at creation.
- Permission `Permissions::MCP_USE` (`mcp.use`) goes in the `$employee` baseline, so all 6 roles get it, plus the explicit superadmin entry.
- Tokens are **soft-revoked, never deleted** (Q17). Revoke, offboarding (`DeactivateEmployee`) and anonymisation (`AnonymizeEmployee`) set `revoked_at`. `Sanctum::authenticateAccessTokensUsing` rejects revoked tokens and banned or anonymised owners. While impersonating, the token section is hidden and creation is refused **in the Action**, so the rule binds everyone.
- Bearer only: `config/sanctum.php` `'guard' => []`, so a web session cookie never authenticates `/mcp`, and an impersonating session can't use it either.
- Rate limit: a named limiter `mcp`, 60 requests per minute per token (by IP before auth), set in `config/task-logger.php`.
- Audit: a new nullable FK `activity_log.access_token_id` (restrict on delete; tokens are never deleted), stamped like `impersonator_id`.

**D-94: MCP tool contracts** (every tool acts as the token's user, never takes a user id, re-checks permissions, and never outputs rates, amounts, budgets, salaries or HR fields)
| Tool | Contract |
|---|---|
| logged-today | Total minutes for the person's today (`WorkCalendar::today`), as yes/no + H:MM |
| my-logs | Optional date (`CalendarInput`), defaulting to today. Each log's task or project, H:MM and description, plus the day total |
| leave-balance | Annual leave only. Mirrors the dashboard (`LeaveOverview` remaining and takenThisYear) and adds pending days. Tenths are formatted with `Days::format` |
| my-manager | Manager name only, via `LeaveApprovers::managerOf` (hides a banned or anonymised manager). "No manager on record" otherwise |
| bank-holiday | Optional date, defaulting to today. Holiday name (with D-62 "observed"), or "not a holiday", plus whether it is a working day (`Country::isWorkingDay`). No country: says so and points to HR |
| my-open-tasks | Top 5 of the person's assigned, not-closed tasks: pinned first, then priority descending, then due date ascending (none last). Returns id, name, project, status and due date |
| log-hours | Task by id or by name among `LogChoices::taskOptions` (own, open). Several matches return the candidates. Integer hours and minutes via `LogData::minutesFrom`. Optional date, defaulting to today. Calls `CreateLog` |
| request-leave | Always `annual_leave`, `DayPart::Full`. Optional start and end dates, defaulting to today. Optional reason. Calls `RequestLeave`; the request stays Pending |

Watch: `RequestLeave` sends notifications that link to Filament screens. Building those URLs outside a panel request must work, and the write-tool tests will show whether it does. `ActivityContext::session()` already returns null without a session, so stateless audited writes are safe.

Refusals: a `ValidationException` returns its messages as tool error text. The locked-month `AuthorizationException` returns "This month is locked for logging".

## Implementation
0. **Pre-flight**: there is no `.ai/rules/index.md`, so that step is skipped. Read `tests/Architecture/ConventionsTest.php` and `tests/Feature/Security/HardeningTest.php`, because they may scan namespaces or routes and need `app/Mcp` and `/mcp` added. Create branch `feature/ERL-13`.
1. **Dependencies**: `composer require laravel/mcp:^1.3 laravel/sanctum` (no `install:api`, so no `routes/api.php`). Before using the APIs, check them with `search-docs` (packages: laravel/mcp, sanctum).
2. **Migrations** (new ones only): Sanctum's `personal_access_tokens` plus a nullable `revoked_at` (publish the tag, then commit as a new migration), and `add_access_token_id_to_activity_log` (FK restrict).
3. **Identity**:
   - `Models/AccessToken` (final) extends Sanctum `PersonalAccessToken` with `#[Fillable]`, `LogsBusinessActivity` and a factory. It overrides `getActivitylogOptions()` with `logExcept(['token', 'last_used_at'])`: the hash must never reach `activity_log`, and Sanctum's per-request `last_used_at` save must not write an activity row on every call. Register it with `Sanctum::usePersonalAccessTokenModel` in `AppServiceProvider`. `User` uses `HasApiTokens`.
   - Actions: `CreateAccessToken` (refuses while impersonating, using the same session check as `ActivityContext::impersonatorId`), `RevokeAccessToken` and `RevokeAllAccessTokens`.
   - `Policies/AccessTokenPolicy` (own token + `MCP_USE`), registered in `AppServiceProvider::boot()`.
   - `ActivityContext::accessTokenId()` and `StampedLogActivityAction` stamp the new column.
   - Add `Permissions::MCP_USE`, update `config/permission.php`, then run `RolesAndPermissionsSeeder`.
4. **People**: `DeactivateEmployee` and `AnonymizeEmployee` call `RevokeAllAccessTokens`.
5. **Domain read queries**: the logic belongs in the Domain, with the tools as thin wrappers.
   - Move the day-logs and day-total query out of `MyDay::dayTotalMinutes` (`app/Filament/Pages/MyDay.php:107`) into `Work/Support/MyWorkSummary` (or a sibling `MyDayLogs`), and have `MyDay` reuse it.
   - Add `topOpenTasks(User, 5)` beside `activeTasks`.
   - Add a single-date helper on `MasterData/Support/BankHolidays` that wraps `dates()`.
6. **MCP layer** (`app/Mcp`, the new top-level folder the owner approved):
   - `Servers/TaskLoggerServer` and `Tools/*` (8 tools).
   - A shared trait for the permission re-check, the `CalendarInput` date parse and the refusal mapping.
   - `routes/ai.php`: `Mcp::web('/mcp', …)->middleware(['auth:sanctum', 'throttle:mcp'])`.
   - The `RateLimiter::for('mcp')` in `AppServiceProvider`.
7. **Filament page** `app/Filament/Pages/ConnectAgent` (slug `mcp`):
   - Access: `canAccess()` on `MCP_USE`, and `abort_unless` in `mount()` and in the create and revoke methods. Both call the Actions.
   - Contents: a token list, create (plain token shown once), revoke, the server URL, copy-paste setup for Claude Code, Claude Desktop (via `mcp-remote` with a header), Cursor and VS Code, and example questions.
   - Styling: Tailwind with `dark:` partners, working at phone width. The token section is hidden while impersonating.
8. **Docs**:
   - SPEC: D-93 and D-94. Mark D-25 superseded and fix the open list at SPEC:671.
   - ADR-0012 "MCP server for employees". ADR-0004 status becomes "Superseded by 0012".
   - Fix `docs/06-api-design.md:5,50` and `docs/04-architecture.md:88`.
   - Create `CONTEXT.md` with the glossary below.

## Glossary (CONTEXT.md)
- **Agent**: the employee's own AI client connected through MCP. Not a coding agent.
- **Access token**: a personal, revocable credential that lets an Agent act as its owner. Full access, no expiry.
- **Task log / Direct log**: a log against an assigned task, or directly against a project that allows it.
- **Open task**: assigned to the person and not completed or cancelled.
- **Person's today**: the date in the person's country timezone.
- **Days left / Days taken**: the annual-leave figures the dashboard shows. **Pending days** are requested but not yet approved.

## Spec, issue and code disagreements (for the report)
1. The issue lists "past date rules" among `RequestLeave` refusals. No such rule exists, and none is added.
2. The issue puts the help page at `/mcp`. The page is at `/app/mcp`, and the endpoint takes `/mcp`.
3. `CreateLog` does not refuse closed tasks; only the screen's `LogChoices` filters them out. The MCP tool filters the same way. **Proposal, not done**: move the rule into `ValidatesLog`.
4. D-25, ADR-0004, `06-api-design.md` and `04-architecture.md:88` ("deferled") become stale and get corrected.

## Verification
- Feature tests in `tests/Feature/Mcp/`, one per tool, using the laravel/mcp test helpers, grouped `D-93` and `D-94`. Run them as `employee` (the lowest role) plus a refused case. Cover: a user without `MCP_USE` is refused; another user's data never appears; a revoked token is rejected (401) and its row and audit link remain; an offboarded user's tokens are revoked; a request with only a session cookie and no bearer gets 401; no `activity_log` row contains the token hash, and a plain read call writes no activity row; creating a token while impersonating is refused (including as root); a locked month blocks logging; a closed task is not matchable; leave defaults to annual and full day and stays Pending; no rate or amount appears in any output, even for `finance`; writes stamp `access_token_id`; the 61st request in a minute is throttled.
- Identity tests: `AccessToken` row in `BusinessActivityTest`, `PermissionGridTest`, a ScreensTest entry for `/app/mcp`, and `HardeningTest` stays green.
- Then: `vendor/bin/pint --dirty --format agent`, re-run the affected tests, `composer test` exit 0, and `npm run build`.
- Manual check: open `/app/mcp` as `employee@test.com` in light and dark mode and at phone width, and check `browser-logs`. Create a token, connect Claude Code (`claude mcp add --transport http task-logger http://task-logger.test/mcp --header "Authorization: Bearer …"`), and ask every example question end to end. Then revoke the token and confirm it is rejected.
