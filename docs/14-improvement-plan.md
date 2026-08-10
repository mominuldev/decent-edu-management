# 14 — Improvement Plan (post-review hardening)

> Source of the finding list: [`school-management-app-review.html`](../school-management-app-review.html)
> — a UX, feature, functionality and architecture review of the shipped application. Findings were
> verified against source, a full test run (443 passing), a production frontend build, and runtime
> probes of tenancy and session behaviour; nothing in it is inferred from documentation alone.
>
> Status: **All four phases shipped**, with two workstreams deliberately partial (W7, W15).
> Phase 1 — W1 (dashboard truth), W2 (account/branch lifecycle), W3 (document numbering +
> settlement durability), W4 (fail-closed tenancy).
> Phase 2 — W6 (permission-aware navigation), W8 (code splitting), W9 (hot query paths),
> W13 (queued bulk imports).
> Phase 3 — W5 (employee↔login link + teacher self-service), W11 (global search), W7 (shared UI
> primitives; **migration of the older forms is deliberately incomplete — see its note**).
> Phase 4 — W10 (permission split + record-level policies), W12 (assignments), W15 (leave requests;
> **the rest of the two-way portal is not done — see its note**), W14 (convention + the first money
> path).
> Suite is green at **521 backend tests / 1,971 assertions** and **48 frontend tests**, with Pint,
> PHPStan, `tsc --noEmit` and ESLint all clean.
>
> **The suite runs on SQLite; production runs on MySQL — and that gap has already bitten once.**
> W1's `recentAdmissions()` shipped selecting a column that does not exist (`applicant_name`; the
> column is `name`). Every test passed, because **SQLite silently accepts a SELECT naming an unknown
> column when the table has no rows** and returns `[]`, while MySQL rejects it outright. The
> endpoint 500'd the moment a real database had an application in it, and only a manual run against
> the seeded dev database found it. `DashboardMetricsTest` now exercises the "latest" lists with
> rows in them. **An empty-table assertion is not evidence that a query is valid** — worth
> remembering for every list endpoint in Phase 4, and an argument for running the suite against
> MySQL in CI.
>
> **Deploy note — rebuild, do not alter.** This repo has no `alter`-style migrations and these four
> phases did not introduce one: `employees.user_id` (W5) went into the original
> `create_employees_table`, and the five new tables (`branch_sequences`, `import_batches`,
> `assignments`, `assignment_submissions`, `student_leave_requests`) are ordinary new `create_*`
> files. Verified: `grep -l "Schema::table(" database/migrations/*.php` matches nothing.
>
> So the deployment step is `php artisan migrate:fresh --seed`, which drops and rebuilds. **That
> destroys existing rows** — acceptable while the data is dummy, and the reason the migration rule
> exists in the first place (doc 13: "New columns are added to the original `create_*` migration and
> the database is rebuilt"). Before this application holds records anyone depends on, that rule has
> to be revisited, because at that point a rebuild stops being an option and the alternative —
> hand-written `ALTER`s applied out of band — is worse than having owned the problem earlier.
>
> Receipt and voucher sequences seed themselves from the highest number already present the first
> time each branch issues one, so they need nothing either way.
>
> **One breaking API change**, in W13: `students/bulk-register` and `hr/{teachers,staff}/import`
> now answer **202** with an import batch instead of **200** with the finished result. The payload
> is a superset — `data.summary` and `data.failed` are still there — so a client on a `sync` queue
> sees no behavioural difference, but anything asserting a 200 needs updating.
>
> This plan differs in kind from `13-improvement-plan.md`. Doc 13 closed a *capability* gap against a
> competitor — it added modules. This one closes a **correctness, trust and surface** gap in what was
> already built. Only two workstreams here add a feature (W12, W15); the rest make existing features
> true, safe, fast or reachable.
>
> **Migration rule (unchanged, inherited from doc 13):** this repo has no `alter`-style migrations. New
> columns go into the original `create_*` migration and the database is rebuilt with
> `migrate:fresh --seed`. W5 adds `employees.user_id` **inside**
> `2026_07_23_102921_create_employees_table.php`, not in a new file. New *tables* (W3) are ordinary new
> `create_*` migrations.

---

## Part A — Ground rules

### A1. Architecture is fixed

Nothing here changes the Laravel/React structure in `CLAUDE.md` and docs 03/06/07. Every workstream is
expressed as a change *inside* the existing conventions:

| Invariant | Still applies |
|---|---|
| Feature-first layout | `app/Http/Controllers/Api/<Module>/`, `app/Models/<Module>/` |
| Row-level tenancy | `BelongsToBranch` on every tenant-scoped model; writes use `BranchContext::idOrFail()` |
| RBAC | Spatie teams, team id = branch id |
| Response envelope | `ApiResponse::success()/error()` |
| Trivial lookups | `{Module}\SetupController` slug whitelist, not a new controller |
| Heavy work | Queued jobs + an artifact row to poll (`report_artifacts`, or `import_batches` since W13) |
| Frontend forms | Routed `<Module>FormPage`, registered in `router.tsx` |

Two invariants are **tightened** rather than changed: W4 makes the tenancy scope fail closed instead of
open, and W10 adds Policies alongside route middleware. Neither replaces the existing mechanism.

### A2. Scope decisions

| Decision | Ruling |
|---|---|
| Laravel/React structure | **Unchanged** — corrective and additive only |
| Tenancy model (single DB, `branch_id`) | **Unchanged** — W4 fixes its default, not its design |
| Two-guard staff/family split | **Unchanged** — it is the strongest thing in the codebase |
| React Hook Form + Zod | **Do not adopt. Correct the docs instead** — see A3 |
| CMS | **Freeze, do not extend** — instrument usage first (review F4) |
| Library / transport / hostel / inventory | **Out of scope** — no customer-driven demand established |
| Physical split of `employees` | **Out of scope** — doc 13 §A3 reasoning still holds |
| `data/dashboard.ts` | **Delete, not repair** — see W1 |
| Result-processing correctness | **Unchanged** — W9 changes how it queries, never what it computes |

### A3. The React Hook Form / Zod ruling

`docs/07-frontend-system-design.md` and `CLAUDE.md` both state that forms use React Hook Form + Zod,
"schema-driven, matching API validation rules." **Neither package is installed.** All 122 form files use
`useState`.

**Decision: correct the documentation; do not adopt the libraries in this plan.**

The stated benefit was a schema shared with the API contract. That benefit is unavailable today for a
reason that has nothing to do with the frontend: API validation lives inline in 77 controllers (W14), so
there is no schema to share. Adopting a form library now buys ergonomics on a 122-file migration while
the thing it was chosen for stays impossible.

What the specification was actually reaching for — consistent labels, consistent error rendering,
consistent required-field marking — is delivered by the shared `<Field>` primitive in W7 at a fraction of
the cost.

**Revisit after W14.** Once Form Requests hold the rules, a generated Zod schema per endpoint becomes
worth having, and the migration can be incremental because `<Field>` will already have normalised every
form's shape. Until then, `docs/07` and `CLAUDE.md` should say what the code does.

### A4. Findings that shrink the plan

Six items look larger than they are, because the mechanism they need already exists:

| Looks like | Actually |
|---|---|
| Dashboard needs a new backend | `GET /api/v1/dashboard` **already returns real counts** and is already consumed by `AttentionPanel`. W1 is mostly a frontend rewire plus three `GROUP BY` queries. |
| Nav filtering needs permission plumbing | `can()` **already exists and is unit-tested** in `AuthProvider`, and `/auth/me` already returns `permissions`. It is used in exactly two files. W6 is ~40 lines. |
| Deactivation needs a new guard | `EnsurePortalScope` **already checks `$user->status`**. W2 mirrors one line into `EnsureStaffAccess`, which covers the token path for free. |
| Result processing needs a new query pattern | `ResultController::ownPaperTotals()` **already demonstrates it** — one bulk fetch, grouped in memory. W9 copies a sibling method in the same file. |
| Queued bulk import needs infrastructure | `GenerateReportArtifact` **already gives** dispatch → poll → download. W13 reuses the pattern (though not the table — see its note). |
| Temporary passwords need a delivery mechanism | `Password::sendResetLink()` **is already used** by `UserController::forceReset()`. W2 points `store()` at it. |

And one that shrinks the *severity* rather than the work: receipt-number collisions are backstopped by
the existing unique index `(branch_id, receipt_no)`, so W3 is fixing an availability and
record-loss bug, **not** silent financial corruption.

### A5. New permissions

Added to `DemoSeeder::seedPermissions()` and granted in the same `$grants` map.

**W10 splits the existing 18.** Each `<module>.manage` becomes three:

`<module>.view` · `<module>.manage` · `<module>.configure`

`<module>.manage` is **retained as a grant that implies `.view`**, so no existing role breaks on
deployment. `.configure` is new and starts granted only to `Admin` and `Super Admin`.

**W12 adds one new module permission:** `assignments.manage` — granted to `Admin` and `Teacher`.

---

## Part B — Workstreams

Each workstream states current state, target, backend and frontend changes, and a done-when test.
Review finding ids (C1, U3, P2…) are carried through so the two documents can be read together.

---

### W1 · Make the dashboard tell the truth  <sub>C1, P4 — critical</sub>

**Now.** `features/dashboard/DashboardPage.tsx:16` imports `stats`, `attendanceTrend`,
`collectionByMonth`, `enrollmentByClass`, `notices`, `upcomingExams` and `recentAdmissions` from
`resources/js/data/dashboard.ts` — 73 lines of invented values (1,284 students; ৳184,500 collected today;
91.4% attendance). Only `AttentionPanel` calls the real API. The file's own header says the backend
"will return" these shapes "once the backend module is built" — it was built.

**Target.** Every number on the landing screen comes from the database, and no code path can render a
fabricated one.

**Backend** — `Api/DashboardController`
- Extend the cached payload with three series: `attendance_trend` (present/absent by day, last 14
  working days), `collection_by_month` (last 12 months), `enrollment_by_class` (current year).
  All three are single `GROUP BY` queries over already-indexed columns.
- Replace `StudentAttendance::where('date',$today)->get()->countBy('status')` with
  `selectRaw('status, count(*) as n')->groupBy('status')` — it currently hydrates every attendance row
  for the day to produce four integers **(P4)**.
- Express the pending-results diff in `attention()` as a `whereNotExists` instead of plucking all
  distinct exam ids from two tables and diffing in PHP **(P4)**.
- Keep the 5-minute cache and the existing `attention()` contract untouched.

**Frontend**
- Rewire `DashboardPage` to the extended endpoint.
- **Delete `resources/js/data/dashboard.ts`** so it cannot be re-imported. Deleting rather than emptying
  it is the point: an empty file invites a future "temporary" refill.
- Where a series has no data yet (a new branch, a fresh term), render `<EmptyState>` — never a sample.

**Done when** a freshly seeded branch with no attendance and no collections shows zeros and empty
states, not 1,284 students; and `grep -r "data/dashboard" resources/js` returns nothing.

> **Shipped.** `resources/js/data/dashboard.ts` is deleted. `/api/v1/dashboard` now returns
> `outstanding_dues` plus three real series — `attendance_trend`, `collection_by_month`,
> `enrollment_by_class` — and the latest notices, upcoming exams and recent admissions.
> `DashboardMetricsTest` is the gate: a branch with three students reports three, and an empty
> branch reports zeros and empty arrays rather than sample data.
>
> Two decisions worth recording. **The percentage-change badges are gone**, not recomputed: nothing
> in the data supports a delta for student count or outstanding dues, and inventing one is how this
> page came to report a confident "+4.2%" in the first place. Sparklines survive only on the two
> stats that have genuine history behind them. **A day nobody marked is omitted from the attendance
> series** rather than plotted as zero, which would have drawn a holiday as a day everyone was away.
>
> Three further fabrications were found on the page while rewiring it and removed: an SMS balance
> card reading a hardcoded "14,820 credits", and `Export` / `Quick action` header buttons that had
> no handler. The four quick-action tiles had no handler either — those are now real links, since
> the routes they imply already exist.
>
> P4 landed with it: attendance counting is a `GROUP BY` instead of hydrating every row recorded
> today, and the pending-results check is a `whereNotExists` instead of plucking every distinct exam
> id from two tables and diffing them in PHP. That subquery is a raw builder carrying no global
> scope, so it names `branch_id` itself — without that it would have let another branch's processed
> results suppress this branch's outstanding work.

---

### W2 · Account and branch lifecycle  <sub>C2, S1, S2 — critical</sub>

**Now.** Access is granted well and revoked badly.
- `UserController::deactivate()` sets `status = false` and nothing else. Login checks `status`; no
  middleware re-checks it. **Probed: a deactivated user's existing session returned `200` from
  `/auth/me`.** Sanctum tokens are untouched. `EnsurePortalScope` *does* check status — guardians are
  protected, staff are not.
- `User::canAccessBranch()` requires `branches.status = true`; `User::defaultBranch()` does not filter
  on status at all. **Probed: for a user whose only branch was disabled, `canAccessBranch()` returned
  `false` while `defaultBranch()` returned that branch** — which `EnsureBranchContext` then installs as
  the active context. `AuthPayload` filters by status, so the SPA shows no branch while the API operates
  inside one.
- `UserController::store()` returns the generated temporary password in `data.temporary_password` **and
  interpolated into the response `message`**, which is the field most likely to reach Sentry, an APM
  breadcrumb or a screenshotted toast.

**Target.** Deactivating a user or a branch takes effect on the next request, everywhere, and no
credential is written into a loggable field.

**Backend**
- `EnsureStaffAccess`: `abort_if($user instanceof User && ! $user->status, 403, …)`, mirroring
  `EnsurePortalScope:38`. One line, and it covers cookie sessions and bearer tokens identically.
- `UserController::deactivate()`: `$user->tokens()->delete()` plus deletion of the user's rows in
  `sessions`. Both inside one transaction with the status write.
- `User::defaultBranch()`: add `->where('branches.status', true)`. Express `defaultBranch()` and
  `canAccessBranch()` through one `accessibleBranches()` scope so they cannot diverge again.
- `UserController::store()`: stop interpolating the password into `message`. Prefer
  `Password::sendResetLink()` — already used by `forceReset()`. If offline handover genuinely requires a
  displayed password, keep it in `data.temporary_password` only, and add that key to Sentry scrubbing.

**Frontend** — the user list shows a "deactivated" state that is now truthful; the create-user screen
shows an invitation-sent confirmation instead of a password when the link path is used.

**Done when** three tests pass: a deactivated user's live session returns 401; their bearer token
returns 401; and a user whose only branch is disabled cannot resolve a branch context. Plus: no response
`message` anywhere contains a credential.

> **Shipped, but not where this plan said to put it.** The instruction above — "add a `status` check
> to `EnsureStaffAccess`" — was wrong, and checking before writing it is what caught that. `staff`
> guards **seven routes**: sessions, settings, users, roles, dashboard and portal-accounts.
> `students`, `fees` and `examinations` carry a `permission:` gate and no `staff` gate, so that
> one-line fix would have left the larger half of the API open to a deactivated account and looked
> complete while doing it.
>
> Instead there is a new `EnsureActiveAccount` (alias `active`) on the whole authenticated `v1`
> group, ordered before `branch` so a disabled account is refused before any branch resolution or
> permission lookup happens on its behalf. It covers both populations and both transports.
> `AccountLifecycleTest` asserts the permission-gated route explicitly, so the narrower placement
> cannot be reintroduced without a failure.
>
> The response is **403, not the 401 this plan predicted**: the credential is valid and the account
> is not permitted, and a 401 would invite the SPA to retry a login it will be refused anyway.
>
> `deactivate()` now revokes tokens and deletes the user's session rows in the same transaction as
> the status write. Session deletion is guarded on the `database` driver — on `file` or `redis`
> there is no table to clear and `EnsureActiveAccount` is what does the work.
>
> `defaultBranch()` and `canAccessBranch()` are both expressed through one `accessibleBranches()`
> scope, so they cannot disagree about a disabled branch again.
>
> User creation now **emails an invitation by default and returns no credential at all**; the
> one-time password is returned in `data` only when the caller passes `send_invitation: false`, for
> handover to someone with no working mailbox. It is never in `message` either way. The SPA gained
> the matching checkbox and shows an "invitation sent" confirmation.

---

### W3 · Receipt numbering and settlement durability  <sub>C3 — critical</sub>

**Now.** `FeeCollector::nextReceiptNo()` is
`sprintf('RCPT-%06d', FeeCollection::where('branch_id',$b)->count() + 1)`. The count takes no lock, so
two collections committing concurrently in one branch compute the same number. The unique index
`(branch_id, receipt_no)` refuses the duplicate — so the failure is an unhandled `QueryException` → 500,
not silent corruption.

The sharp edge is online payment. `PaymentSettlement::settle()` catches only `FeeCollectionException`. A
`QueryException` from the duplicate propagates out of the surrounding `DB::transaction`, **rolling back
the intent's `status = 'succeeded'` along with it**. The money has left the payer's account and the
intent is left looking unpaid — so it does not appear on the reconciliation screen built to surface
exactly this case. The one failure the design anticipated is the one it hides. Most likely at the start
of a fee deadline, when concurrency peaks.

**Target.** Receipt numbers are collision-free under concurrency, and no receipt-side failure can ever
erase the record that money arrived.

**Backend**
- New table `branch_sequences` — `branch_id`, `key` (`receipt`, `voucher`), `next_value`, unique on
  (`branch_id`, `key`). Ordinary new `create_*` migration.
- `FeeCollector::nextReceiptNo()` selects that row `lockForUpdate()` inside the existing transaction,
  increments, and returns the formatted number. Sequential, gap-tolerant, and correct under concurrency.
- Seed one row per branch per key; fall back to `MAX(receipt_no) + 1` on first use so existing data
  keeps its numbering.
- **Audit voucher numbering in `Accounting\VoucherController` for the same pattern** and move it onto
  the same table if it shares the defect.
- `PaymentSettlement::settle()`: widen the inner `catch` from `FeeCollectionException` to `\Throwable`.
  This is worth doing **independently of the numbering fix** — it is the difference between "money
  arrived, receipt missing, visible on the reconciliation screen" and "money arrived, no trace."

**Frontend** — none.

**Done when** a concurrency test firing N simultaneous collections in one branch produces N receipts
with N distinct numbers and no 500; and a settlement whose receipt creation throws an arbitrary
exception still leaves the intent `succeeded` with a `failure_reason`, visible in the reconciliation
list.

> **Shipped.** New `branch_sequences` table and `Support\BranchSequence`, claiming the counter row
> with `SELECT ... FOR UPDATE` inside the caller's own transaction. Both `FeeCollector` and
> `Voucher::nextNumber` use it.
>
> The audit this plan asked for found the same defect in `Voucher::nextNumber`, **worse placed**: it
> runs inside `PostFeeCollectionToLedger`, which fires after the fee collection has already
> committed, so a duplicate there threw once the receipt already existed and left a collection with
> no ledger voucher behind it.
>
> Seeding is from **the highest number already present, not `count()`** — counting restarts
> underneath any row that was deleted or entered by hand. Vouchers are soft-deleted, so the seed
> reads `withTrashed()`: a trashed voucher's number is still spent as far as the unique index is
> concerned. The parsing is done in PHP rather than with `SUBSTRING`/`CAST`, so MySQL and the sqlite
> the tests run on agree.
>
> `PaymentSettlement` now catches `\Throwable`, not just `FeeCollectionException`. This is the half
> that actually loses money, and it is worth doing on its own regardless of the numbering fix —
> `OnlinePaymentTest` gained a case that swaps in a collector which throws a `RuntimeException` and
> asserts the intent still ends `succeeded`, with `paid_at` set, no invented receipt, and the
> payment visible on the reconciliation list.

---

### W4 · Make the branch scope fail closed  <sub>A1 — high</sub>

**Now.** `BelongsToBranch` applies its `where branch_id = ?` only `if ($branchId !== null)`. With no
active branch **no filter is applied at all** — probed: two rows belonging to two different branches were
both returned. Separately, `EnsureBranchContext` wraps its whole body in a `try/catch` that swallows
every exception, logs only when `app.debug` is on, and calls `$next($request)` regardless.

The HTTP surface is safe **today**, and that was confirmed: a branchless user hitting `/users` and
`/dashboard` got `409 No active branch selected` from `idOrFail()` (150 call sites), and `/cms/media` got
`403` because Spatie permission checks fail without a team id.

But that is defence-in-depth, not the scope itself. The isolation guarantee currently rests on every
future controller remembering to call `idOrFail()`. The next read-only endpoint written without it — a
lookup, an autocomplete, an addition to `mobile/bootstrap` — silently serves every branch's data. For a
multi-tenant product that is the wrong default.

**Target.** No active branch means no rows, by construction.

**Backend**
- `BelongsToBranch`: when `BranchContext` is unset, apply `whereRaw('1 = 0')`. Prefer a hard failure to
  an unrestricted query.
- Remove the blanket `try/catch` from `EnsureBranchContext` so a resolution error surfaces as a 500
  rather than degrading into an unscoped request. Keep the narrow `try` around session access, which
  legitimately absent in CLI and token contexts.
- Audit the console commands and any un-probed job path for code that legitimately runs without a
  branch; those must use `withoutBranchScope()` explicitly, which is the point.

**Frontend** — none.

**Done when** `BranchScopingTest` gains the negative case — *no active branch ⇒ zero rows* — and it
passes, and the full suite still passes with no test needing a `withoutBranchScope()` it did not need
before.

> **Shipped, and it immediately caught something.** With the scope failing closed, two tests went
> red — and the cause was not the tests. **Five seeders were silently relying on fail-open.**
> `StudentSeeder`, `AcademicSeeder`, `HrSeeder` and `RoutineAttendanceSeeder` read branch-scoped
> models (`AcademicYear`, `ClassConfig`, `Group`, `Designation`, enrolments) with no `BranchContext`
> set, and had been getting every branch's rows back. Under the new scope they got none, so
> `migrate:fresh --seed` produced **zero students** — and the failure surfaced two layers away, as
> "No current enrollments found for this class" thrown by `FeeConfigController::assess()` inside
> `FinanceSeeder`.
>
> That is the finding, not a side effect: the *only* thing that had been making those seeders work
> was the behaviour this workstream removed, and nothing would have told us until a real
> cross-branch read went out over the API. Seven other seeders already set the context per branch;
> these four now match them. `BangladeshHolidaySeeder` needed no change — it already said
> `withoutGlobalScope('branch')` explicitly, which is exactly the shape a deliberate bypass should
> have.
>
> The blanket `try/catch` is gone from `EnsureBranchContext`, leaving only a narrow catch around
> session access, which is legitimately absent for bearer-token and console callers. Seeded
> enrolment counts are byte-identical to the pre-change database (90 enrolments, 75 current), so the
> fix restored the old data rather than merely silencing the error.

---

### W5 · Link employees to logins, and give teachers a system  <sub>C4, M2 — critical</sub>

**Now.** `employees` has **no `user_id` column** (verified), and nothing in `app/` resolves an
`Employee` from the authenticated user. Yet "Teacher" is a seeded role, and teachers are assigned to
subjects (`subject_teacher`), to routines, and as class teachers (`class_teacher_configs`). The two
halves never meet.

Two consequences. **Usability:** a teacher who logs in has no "my classes", "my timetable" or "my
students" — every screen asks them to pick from the full branch-wide list, and
`GET /routines/teachers/{employeeId}` requires them to know their own numeric employee id.
**Security:** because ownership cannot be computed, permissions cannot be scoped to it. A Teacher-role
user with `attendance.manage` can take attendance for *any* class; with `examinations.manage` they can
overwrite marks for subjects they do not teach. The permission model has no way to express "only your
own."

**Target.** An employee can hold a login, that login knows which employee it is, and the teacher-facing
screens are derived from that rather than selected by hand.

**Backend**
- `employees.user_id` — nullable, unique, `constrained('users')->nullOnDelete()`. Added **into**
  `2026_07_23_102921_create_employees_table.php` per the migration rule; rebuild with
  `migrate:fresh --seed`.
- `Employee::user()` / `User::employee()`, and `User::currentEmployee()` resolving within the active
  branch.
- Teacher and Staff `store`/`update` accept an optional "create a login for this employee" — issues a
  `User`, attaches the active branch, assigns a role, and links it. Reuses W2's invitation path so no
  password is displayed.
- New teacher-scoped endpoints, all deriving the employee from the session and taking **no** employee id
  parameter — the same shape as the portal, where the absence of a parameter is what makes widening
  impossible:
  - `GET routines/me` — my timetable
  - `GET hr/me/classes` — class-configs I teach, with subjects
  - `GET attendance/me/pending` — registers I owe today
  - `GET examinations/me/mark-entry` — subject/exam combinations I may enter
- **No permission changes in this workstream.** Enforcing "only your own" is W10; this one supplies the
  ownership fact that W10 needs. Splitting them keeps a schema change and an authorization change out of
  the same deploy.

**Frontend** — new `features/teacher/` with a teacher home (today's classes, registers owed, marks
outstanding), My Timetable, My Classes. Routed and registered in `router.tsx`. The teacher home becomes
the landing route for a user whose role is Teacher.

**Done when** a teacher logs in, sees only their own classes without selecting anything, takes a
register from that screen, and `GET routines/me` returns their routine with no id in the request.

> **Shipped.** `employees.user_id` (nullable, unique, `nullOnDelete`) went into the original
> `create_employees_table` migration per the repo's rule, so this phase needs `migrate:fresh --seed`
> on a dev database — see the deploy note at the top.
>
> The endpoints landed under `me/*` rather than the paths this plan sketched, because they are not
> teacher-only: a member of the office staff has a timetable too. `Api\Teacher\MeController` serves
> `profile`, `routine`, `classes`, `attendance/pending` and `mark-entry`, all gated on `staff` alone
> — holding an employment record is the qualification, and seeing your own timetable needs no module
> permission. `TeacherSelfServiceTest` asserts the property that matters: passing
> `?employee_id=<a colleague>` changes nothing, because no route reads one.
>
> **409, not 404**, for a login with no employment record. The exception handler flattens every 404
> to "Resource not found.", and the whole value of that response is naming what an administrator
> should do — the same reasoning `BranchContext::idOrFail()` already uses.
>
> Login issuance is opt-in per employee on the Teacher/Staff form and reuses W2's invitation path,
> so no password is generated, displayed or logged. It is idempotent: a second save with the box
> ticked does not issue a second account. `HrSeeder` now links one demo teacher
> (`teacher@decentedu.test`), so `migrate:fresh --seed` produces a teacher surface someone can
> actually sign into.
>
> A Teacher-role login lands on `/my` rather than the dashboard — an explicit special case on the
> role name, the same kind `AuthPayload` already makes for 'Super Admin'. Worth noting for W10: the
> dashboard is still only `staff`-gated, so a teacher can reach branch-wide fee totals by typing
> `/`. Splitting that is squarely W10's job, not something to bolt on here.

---

### W6 · Permission-aware navigation and routes  <sub>U1, U2 — high</sub>

**Now.** The sidebar in `DashboardLayout.tsx:17-75` is a static array of 21 items rendered in full for
everyone. `can()` exists in `AuthProvider:54`, works, is unit-tested, and is used in **two** files
(`UsersPanel`, `RolesPanel`). `ProtectedRoute` gates on authentication only.

Three header controls in `Topbar` (lines 219-245) are decorative: the global search field is a bare
`<input>` with no `onChange`; the notification bell has no `onClick` and carries a **hardcoded** red
unread dot; the session chip reads `Session 2026` as a literal string.

**Target.** The interface offers only what the user can actually use, and no control lies about being
interactive.

**Backend** — none. `/auth/me` already returns `permissions`.

**Frontend**
- Add `permission?: string` to each `nav` item; filter items by `can()` and drop groups left empty.
- Extend `page()` in `router.tsx` to accept a required permission and render a proper "no access"
  screen instead of a shell that 403s.
- Bind the session chip to the active academic year — several pages already fetch `academic-years`.
- **Remove** the notification bell until W12's notification surface exists. A removed control is better
  than a permanently-lit one that trains users to ignore it.
- **Remove or wire** the search field. If W11 is not scheduled in the same phase, remove it; global
  search in the most prominent position on screen, leading nowhere, is worse than no search.

**Done when** an Accountant sees Finance, Students and Reports and does not see Users & Roles, CMS,
Question Bank or Audit Log — and cannot reach them by typing the URL.

> **Shipped.** The nav array and its filter moved to `resources/js/app/nav.ts` — out of
> `DashboardLayout.tsx`, so both are plain data that `nav.test.ts` can assert against without
> rendering anything. Six cases cover it, including one that walks every gated item and proves each
> is shown by exactly its own permission.
>
> `router.tsx` gained a `RequirePermission` wrapper and a real `NoAccess` screen, so a bookmark or a
> role that changed under an open tab produces an explanation rather than page chrome that 403s.
>
> Three permissions deliberately stay ungated: Dashboard, Settings and **Users & Roles**. The last
> is not an oversight — the list is readable by any member of staff because the SPA needs role names
> to render itself, its mutations carry `users.manage` of their own, and a forced password reset
> lands on `/users`, so gating the route would trap the user it exists to help.
>
> All three dead header controls are gone. The session chip now reads the branch's current academic
> year, and fetches it only for users who can read academic setup — everyone else gets no chip
> rather than a 403 on every page load.

---

### W7 · Shared UI primitives, accessibility and responsive forms  <sub>A4, U3, U4, U5 — high</sub>

**Now.** `components/ui.tsx` is **93 lines** exporting five primitives (`Card`, `CardHeader`, `Badge`,
`Button`, `IconButton`) against **32,013 lines** of feature code. There is no shared `Input`, `Select`,
`Textarea`, `Field`, `Table`, `Pagination`, `EmptyState` or `Skeleton`. Consequently:

- 245 raw `<input>`, 177 raw `<select>`, 84 raw `<table>` in the feature tree.
- **Six independent re-implementations of `Field`/`SelectField`** with incompatible props — some accept
  `error`, some do not; some pass `htmlFor`, some do not.
- 277 `<label>` against 10 `htmlFor` **(U5)**. Some labels legitimately wrap their input; the pattern is
  simply not uniform, and sibling `<textarea>` blocks in the same files drop it.
- **Zero** `animate-pulse` or skeleton components anywhere, despite 112 files tracking `isLoading` **(U4)**.
- **113 of 146 feature components (77%) contain no responsive utility at all**, with 147 fixed
  `grid-cols-2`…`grid-cols-9` that never collapse. `md:` appears **7 times** in the whole feature tree.
  The shell is responsive and 72 of 77 table files wrap in `overflow-x-auto`, so lists survive; forms do
  not **(U3)**.

This single deficit is the root cause of three separate review findings. Each can be fixed 146 times, or
once.

**Target.** One place to change how an input, a table, a loading state or a form grid behaves.

**Backend** — none.

**Frontend** — extend `components/ui.tsx` (or split into `components/ui/`):
- `<Field>` — generates an id via `useId()`, wires `htmlFor`, `aria-describedby`, `aria-invalid`,
  required marker and error text. Fixes U5 by construction.
- `<Input>`, `<Select>`, `<Textarea>` — the copy-pasted `selectClass` string becomes one definition.
- `<FormGrid>` — defaults to `grid-cols-1 sm:grid-cols-2 lg:grid-cols-N`. Fixes U3 for every form that
  adopts it.
- `<DataTable>` + `<Pagination>` — `overflow-x-auto` and sticky header built in.
- `<EmptyState>`, `<Skeleton>`, `<TableSkeleton rows>`. Fixes U4.
- Add `eslint-plugin-jsx-a11y` so label association cannot regress.

**Migration is by traffic, not by sweep.** Do not touch all 113 files. Order: student admission → fee
collection → attendance → marks entry → the whole portal (phone-first users) → everything else,
opportunistically. Add a Playwright mobile-viewport project — `playwright.config.ts` already exists — so
each migrated screen is pinned.

**Done when** the six local `Field` implementations are gone, the five highest-traffic forms and the
whole portal are usable at 390px, and a mobile Playwright run passes on them.

> **Partially shipped — the primitives are in, the migration is not finished.** Stating that plainly
> rather than claiming the workstream: this is the one item in Phases 1–3 that is not done.
>
> **Done.** `components/form.tsx` (`Field`, `Input`, `Select`, `Textarea`, `Checkbox`, `FormGrid`)
> and `components/data.tsx` (`Table`, `Pagination`, `EmptyState`, `Skeleton`, `TableSkeleton`).
> `Field` generates its id with `useId()` and wires `htmlFor`, `aria-invalid` and
> `aria-describedby`, so label association cannot be forgotten without abandoning the component.
> Twelve tests in `form.test.tsx` assert exactly that — clicking a label focuses its control, an
> error is announced, a required field is announced as required, two fields on a page never collide.
>
> All six duplicate `Field`/`SelectField`/`Select` implementations are gone: `LoginPage` and the new
> employee `LoginCard` are fully migrated, `PortalAccountsPage` and `SiteSettingsFormPage` now use
> the shared `Field`, and the two `SelectField` helpers plus `BlockForms`' `Select` delegate to the
> shared `Select` while keeping their options-array signature (sixteen call sites in `BlockForms`
> would otherwise each spell out an `<option>` loop).
>
> **Not done.** The bulk of the responsive migration. 147 fixed `grid-cols-N` remain, and the five
> highest-traffic forms are not yet on `FormGrid` — student admission, fee collection, attendance,
> marks entry and the portal. That is the long tail this plan explicitly said to migrate *by
> traffic, not by sweep*, and it is the right shape for the next pass now that the primitives exist.
> No mobile Playwright project has been added yet either.
>
> **`eslint-plugin-jsx-a11y` was not installed.** Its newest release (6.10.2) declares
> `eslint@^3 || … || ^9`; this repo is on eslint@10. Forcing it with `--legacy-peer-deps` would put a
> self-declared-incompatible plugin into the CI job W8 just added, which is worse than not having
> the rule. The specific regression it would have guarded — unassociated labels — is covered
> structurally by `Field` and by `form.test.tsx`. Revisit when the plugin supports ESLint 10.

---

### W8 · Code-split the SPA  <sub>P1 — high</sub>

**Now.** Measured: `npm run build` emits `main-*.js` at **2,120.57 KB (532.86 KB gzipped)** plus 103 KB
CSS, and Vite itself warns. `router.tsx` statically imports all 54 page components at the top of a
138-line file; there is not one `React.lazy` in the codebase. Every user downloads TipTap, Recharts,
dnd-kit and the entire CMS block editor before the login screen paints — including guardians, whose
portal uses none of them.

On a mid-range Android over a typical Bangladeshi mobile connection that is several seconds of blank
screen, paid by the users least able to afford it, and undifferentiated because of U4.

**Target.** Initial bundle under 200 KB gzipped; the portal never loads admin code.

**Backend** — none.

**Frontend**
- Convert the route table to `React.lazy` + `Suspense`. Mechanical: every page is already a default
  export and the file is 138 lines.
- Split portal from admin first — biggest win for the least effort.
- Lazily load TipTap and Recharts at point of use.
- `build.rollupOptions.output.manualChunks` for a vendor split, and a bundle-size budget in CI so it
  cannot regress.

**Done when** the built entry chunk is under 200 KB gzipped, a portal login's network waterfall contains
no CMS or chart chunk, and CI fails on a budget breach.

> **Shipped, and comfortably.** Measured: the entry went from **2,120 KB / 533 KB gzipped** to
> **136 KB gzipped** across the entry and the framework chunks it pulls in — a third of the budget.
> TipTap (123 KB gz) and Recharts (inside the 115 KB gz dashboard chunk) are now paid for only by
> the screens that use them.
>
> Two things the plan did not anticipate. The lazy `const`s could not stay in `router.tsx`: mixing
> component definitions with a non-component export breaks Fast Refresh, and ESLint said so 56
> times. They live in `resources/js/app/pages.ts` now. And Vite 8 runs on rolldown, where
> `manualChunks` must be a **function** — the object form the plan implied fails the build outright.
>
> `scripts/check-bundle-size.mjs` enforces the budget, and a new `frontend` CI job runs typecheck,
> lint, Vitest, build and that check. Adding `lint` meant fixing the one pre-existing ESLint error
> first (`portal/FeesPage.tsx`) — handing over a red pipeline would have been worse than no job.

---

### W9 · The three hot query paths  <sub>P2, P3, A3 — high</sub>

**Now.**
- `ResultController::generalProcess()` loops students × subjects issuing a fresh `Mark::where(...)->get()`
  in the inner loop, then an `updateOrCreate` per subject-result. A class of 200 across 12 subjects is
  roughly **2,400 SELECTs plus 2,400 upserts**, inside one `DB::transaction`, inside one HTTP request.
  `meritProcess` has the same shape. `ownPaperTotals()` **in the same file** already shows the correct
  approach.
- `StudentAttendanceController::take()` loops entries running an enrolment lookup, an existing-row
  lookup and an `updateOrCreate` each — ~180 queries for a class of 60 — with **no `DB::transaction`**
  and no `max` on the array. A failure at student 40 of 60 leaves the register half-saved, and the
  absentee-SMS transition logic then sees inconsistent prior state.
- `ResultController` is 461 lines holding `generalProcess`, two distinct final-process weighting
  strategies, `ownPaperTotals` and `meritProcess` — the highest-consequence logic in the product and the
  least isolated **(A3)**.

**Target.** Same results, computed in bounded queries, atomically, off the request thread.

**Backend**
- Extract `Support/Examinations/ResultProcessor` with `general()`, `final()`, `merit()`. Make
  equal-weight and weighted two strategy classes behind one interface. The controller becomes validate →
  delegate → respond.
- Bulk-fetch marks once per class/exam keyed `student_id:subject_id` (copy `ownPaperTotals`); replace
  per-row `updateOrCreate` with chunked `upsert()`.
- Move the pipeline behind a job with a progress artifact — the `GenerateReportArtifact` pattern.
- Attendance `take()`: pre-load enrolments and existing rows in two queries, wrap in a transaction,
  bulk `upsert()`, dispatch absentee notices **after commit**, and add
  `'entries' => ['array', 'max:300']`.

**Frontend** — result processing gains a progress indicator and completion toast instead of a blocking
request; attendance is unchanged apart from the entry cap.

**Done when** `ExaminationResultsTest` and `ExamContributionTest` pass unchanged — the numbers must not
move — with an assertion that processing a 200-student class issues under 20 queries; and an attendance
submission that fails midway leaves zero rows written.

> **Shipped. All 28 result tests pass unchanged.**
>
> `Support/Examinations/` now holds `ResultProcessor` plus `EqualWeightCombination` and
> `WeightedContributionCombination` behind a `FinalCombination` interface, and three small
> collaborators: `GradeBook`, `PassMarkTable` and `SubjectResultWriter`. `ResultController` went
> from **461 lines to 139** and does nothing but validate, delegate and respond.
>
> The audit found **more N+1s than the plan listed**. Beyond the per-student marks query, each
> result row also triggered a `Grade::forPercentage()` query, a `MarkConfig::sum()` for the pass
> mark — called from inside two `avg()` callbacks, so it scaled with students × subjects ×
> component exams — and its own `updateOrCreate`. Merit processing then re-read every summary and
> issued one `UPDATE` per student to write positions; ranking now happens in memory before the
> single upsert, so that second pass is gone entirely.
>
> Attendance was the same story with a twist: after fixing the loop it still issued 32 queries for
> 25 students, and the remainder was in **validation** — `Rule::exists` on `entries.*.student_id`
> runs one SELECT per array element. Replaced with a single membership query that still reports
> failures keyed `entries.{i}.student_id`, because a client should not have to care that a check
> moved for speed.
>
> `ResultProcessingEfficiencyTest` pins all of it by counting queries rather than timing, so it is
> stable on any machine. Two bugs of my own were caught by the suite on the way: upserting positions
> by `id` still needs a valid INSERT tuple (`class_config_id` is NOT NULL), and the attendance
> upsert had to include trashed rows, since the unique key counts them and a resurrected row is an
> update rather than the new absence it would otherwise look like.

---

### W10 · Permission granularity and record-level policies  <sub>F1 — high</sub>

**Now.** All 18 permissions are `<module>.manage` (plus `reports.view`, `audit.view`, `ai.use`).
`fees.manage` is one grant covering: taking cash at the counter, rewriting the fee structure for every
class, deleting waivers, and configuring payment gateway credentials. There is **no `app/Policies`
directory** — authorization is entirely route middleware, which cannot express "this record."

A school cannot describe its own org chart. The clerk who takes cash and the bursar who sets fee policy
need the same permission, so one of them is wrong.

**Depends on W5** — record-level ownership is meaningless until an employee has a login.

**Target.** Permissions describe what a person may do; policies describe which records they may do it to.

**Backend**
- Split each module permission into `.view` / `.manage` / `.configure`. Keep `.manage` as a grant
  implying `.view` so no existing role breaks on deployment.
- Move gateway config, fee structure, mark-config and grading-scale routes to `.configure`.
- Introduce `app/Policies/` for the record-level questions middleware cannot ask:
  - `MarkPolicy` — may this user enter marks for this subject/class? (`subject_teacher`)
  - `StudentAttendancePolicy` — may this user take this register? (`class_teacher_configs`, routine)
  - `EmployeePolicy` — may this user edit this employee, or only themselves?
- Register in `AppServiceProvider`; call via `$this->authorize()` in the affected controllers.

**Frontend** — W6's nav filter picks the split up automatically; the affected panels hide
configure-only actions behind `can('<module>.configure')`.

**Done when** a Teacher-role user can enter marks for a subject they teach and receives 403 for one they
do not; and every existing seeded role retains exactly the access it had before the split.

> **Shipped.** `Support\Permissions` is now the single vocabulary — 16 modules × `.view`/`.manage`/
> `.configure` plus three standalones — and `DemoSeeder` reads it rather than carrying its own list.
>
> **The implication is a Gate rule, not back-filled grants.** A `Gate::before` maps
> `<module>.view` to `<module>.manage`, so an installation that upgrades without re-running the
> seeder keeps working and no data migration is needed. Two mistakes were made and caught writing
> it: calling `$user->can()` inside a `before` callback recurses forever (it must ask
> `hasPermissionTo()`), and returning `false` rather than `null` would have been a hard denial
> overriding the ordinary check.
>
> `.configure` is applied to the routes that change the rules rather than do the work: fee
> heads/sub-heads/waivers, the fee structure, due dates, waiver assignment, **payment gateway
> credentials**, grading scales, mark configs, contribution weighting, and the chart of accounts.
>
> `Policies\TeachingPolicy` answers the question middleware cannot: a teacher may enter marks only
> for subjects in `subject_teacher`, and take a register only for classes in
> `class_teacher_configs`. Holding `.configure` means administrator and lifts the restriction;
> having no employment record means the login is not a teacher at all and is likewise unrestricted.
> A mixed marks submission is refused **entirely** — silently dropping the forbidden rows would
> leave the grid showing marks that were never saved.
>
> **The dashboard is filtered, not gated.** It is every member of staff's landing screen, so
> refusing it outright would be worse than useless; instead a caller without `fees.view` simply has
> no `collection_today`, `outstanding_dues` or `collection_by_month` in their payload, and the
> overdue-fees item is dropped from the attention queue. Filtering happens *after* the cache read —
> the key is per branch and per day, so baking a permission into it would serve one role's payload
> to another.
>
> Worth noting why the suite stayed green through all of this at first: **every existing test acts
> as a Super Admin**, who bypasses the Gate entirely. `TeachingPolicyTest` uses a real Teacher-role
> login, which is the only way to observe the policy at all.

---

### W11 · Global search  <sub>M3, U2 — high</sub>

**Now.** The header search field exists and is inert (W6). Looking up one student by name is the single
most common task in a school office, and it is a dead end in the most prominent position on screen.

**Target.** One keystroke to any student, employee or receipt.

**Backend** — `GET v1/search?q=` behind `staff`, returning a capped, typed, branch-scoped result set
across students (name, uid, roll), employees (name, uid) and receipts (receipt no). Reuses the existing
`search` scopes; results are permission-filtered per type so an Accountant does not get employee records
they cannot open. Rate-limited.

**Frontend** — a ⌘K / Ctrl-K command palette bound to the existing header field, with keyboard
navigation and recent-items memory. Replaces the inert input rather than sitting beside it.

**Done when** typing a student's roll from any screen navigates to that student in two keystrokes, and a
user without `students.view` gets no student results.

> **Shipped.** `GET v1/search` across students, employees and receipts, behind `staff` and
> `throttle:60,1`, with a ⌘K / Ctrl-K command palette. The header field is back — as a *button* that
> opens the palette, not an input, so there is one focus target for one job.
>
> Results are permission-filtered per type rather than merely branch-scoped: types the caller cannot
> read are never queried, so an accountant searching a name finds the receipt and not the
> colleague's personnel record. `GlobalSearchTest` pins that, plus the branch boundary and the
> two-character floor (one character matches most of a school and costs three LIKE scans).
>
> Receipts match on the payer's name as well as the receipt number, because "find Rahim's receipt"
> is how the request actually arrives at a counter.

---

### W12 · Assignments and homework  <sub>M1 — high</sub>

**Now.** No model, table or route. Verified absent.

This is the daily teacher↔student↔guardian loop. Its absence is why the portal has nothing to show
between results days and why teachers have no reason to open the application at all. **The
highest-value single addition in the review.**

**Depends on W5** — an assignment is owned by a teacher, and there is currently no way to say which.

**Target.** A teacher sets work; students and guardians see it; submission and marking are visible.

**Backend** — new module `app/Http/Controllers/Api/Assignments/`, `app/Models/Assignments/`
- `assignments` — branch, class_config, subject, employee (author), title, description, due_at,
  attachment (reuses the media library), status (`draft|published`).
- `assignment_submissions` — assignment, student, submitted_at, attachment, remarks, marks, status.
- `AssignmentController` (CRUD, scoped to the author's classes via `MarkPolicy`-style ownership),
  `SubmissionController` (list per assignment, record a submission, mark it).
- Portal read endpoints: `GET portal/assignments`, `GET portal/assignments/{id}` — scoped through
  `PortalContext` exactly as the existing portal routes are, taking no student id parameter.
- New permission `assignments.manage`.

**Frontend** — `features/assignments/` with a list and a routed `AssignmentFormPage`; teacher home (W5)
surfaces "assignments due to be marked"; portal gains an Assignments page and shows upcoming work on the
overview.

**Done when** a teacher publishes an assignment to one class-config, only guardians of students in that
class-config can see it, and the portal isolation suite still passes with assignments included.

> **Shipped.** `assignments` + `assignment_submissions`, an author who is an `Employee` (the work
> belongs to the teaching post and should outlive the login being deactivated), and the same
> ownership rule as marks entry via `TeachingPolicy`.
>
> Creating an assignment seeds a `pending` row for every currently-enrolled student, so marking is
> a list to work down rather than a form to remember to open. Re-seeding is insert-or-ignore —
> `upsert` with no update columns — because an edit must never wipe work already handed in.
>
> Draft work is invisible to families: a teacher preparing next week's homework tonight must not
> have it appear tonight. The portal endpoint takes no student id and returns exactly one
> submission per assignment — this student's, never the class's.
>
> `PortalIsolationTest` still passes (16 tests) alongside the new suite.
>
> **Two things only the live run against seeded MySQL found.** `me/classes` read `subject_teacher`
> alone, so a class the teacher is class teacher of but teaches no subject in was missing from "my
> classes" while `attendance/pending` still asked for its register — the home screen offered work
> for a class absent from the list above it. It now unions both sources, with a regression test.
> And `HrSeeder` linked the *first* teacher by id, who happened to have no subject assignments at
> all: the record-level policies correctly refused every write, so `migrate:fresh --seed` produced
> a teacher login that could not demonstrate the feature it exists to show. It now prefers a
> teacher who has assignments, falling back to any.

---

### W13 · Queue the bulk imports  <sub>F3 — medium</sub>

**Now.** `StudentController::bulkRegister` validates `'students' => 'required|array|max:100'` and runs
synchronously. Teacher and staff imports are also synchronous — rate-limited by `throttle:bulk-import`,
which correctly prevents abuse but does not help the legitimate case.

A school onboarding to this system imports 1,200 students, not 100. So the first real task a new customer
performs requires twelve sequential uploads, each of which can time out — the worst possible first
impression, delivered exactly once per customer, at the moment they are deciding whether the migration
was a good idea.

**Target.** One upload, whatever the size, with visible progress and a per-row error report.

**Backend**
- Route student, teacher and staff imports through a queued job writing to `report_artifacts` — dispatch,
  poll `artifacts/{id}`, download the error report. The pattern exists in `GenerateReportArtifact`; no new
  infrastructure.
- Raise the row cap to 5,000 behind the queue. Keep `throttle:bulk-import` on the dispatch endpoint.
- Per-row validation failures are collected, not fatal; the artifact is the report.

**Frontend** — `BulkRegisterPage` gains an upload → progress → download-errors flow in place of the
blocking submit.

**Done when** a 1,200-row import completes in one upload, with a downloadable report naming every
rejected row and why.

> **Shipped, with one deviation.** The plan said to write to `report_artifacts`. That table has no
> progress counters, and storing them in its `params` column would have been abuse; imports get
> their own `import_batches` table instead. The *pattern* the plan actually wanted — dispatch, poll,
> download — is reused exactly.
>
> Caps went from 100 rows (students) and 500 (employees) to **5,000** for both.
> `StudentImporter` was extracted so the request and the job run the same code, and
> `EmployeeImporter` gained a progress callback. Parsing and header validation deliberately stay in
> the request, so a malformed spreadsheet is still rejected immediately with a useful message and
> only the slow part is queued.
>
> Extracting the student path fixed a bug its own test had documented as "a pre-existing gap worth
> knowing about, not fixing here": the student and the enrolment were two unwrapped inserts, so a
> row that collided on `(roll, class_config, year)` left an orphaned student behind. They are one
> transaction now, and that test asserts the absence instead.
>
> The finished batch discards its `rows` payload — thousands of student records are personal data
> with no reason to persist once consumed.

---

### W14 · Consolidate validation into Form Requests  <sub>A2 — medium</sub>

**Now.** 18 Form Request classes covering Auth, Users and CMS only. The other **77 controllers call
`$request->validate()` inline**, often several times per class, mixing branch-scoped `Rule::exists()`
constraints into action bodies. This is the largest single reason `ResultController` is 461 lines and
`StudentController` is 409.

Rules cannot be reused between store and update, cannot be unit-tested apart from an HTTP round-trip,
and cannot be introspected — which matters specifically here, because `php artisan api:contract`
generates `docs/openapi.json` from the routes and **deliberately does not infer request bodies**
(doc 13, W13). So the contract a React Native client is being built against cannot describe request
bodies at all. There is drift too: `bulkRegister` interpolates a branch id into a `unique:` string while
neighbouring methods use `Rule::exists()->where()`.

**Target.** Rules live in one testable, introspectable place, and the generated contract can describe
request bodies.

**Backend**
- **Convention first:** all new endpoints use Form Requests. Enforce in review.
- Extract the repeated "exists within the active branch" idiom into a custom `ExistsInBranch` rule — it
  appears dozens of times.
- Convert by value, not alphabetically: Fees, Payments, Payroll → Examinations → Students/HR → the rest.
- Once a module is converted, teach `api:contract` to read its Form Request rules and emit request-body
  schemas for those routes.

**Frontend** — none directly. This is the prerequisite that makes A3's Zod revisit worthwhile.

**Done when** every money-path endpoint validates through a Form Request, `ExistsInBranch` has replaced
the inline idiom in those modules, and `docs/openapi.json` carries request bodies for them.

> **Convention adopted; one money path converted.** This workstream was always described as
> continuous, and it is: 77 controllers validated inline at the start and the count is now 76.
>
> **Done.** `Rules\ExistsInBranch` replaces `Rule::exists(...)->where('branch_id', $branchId)` — it
> asks `BranchContext` itself, so a call site no longer needs `$branchId` in scope purely to build a
> validation rule. It **fails closed** (no active branch matches nothing, matching the global
> scope's posture) and returns identical wording for a foreign id and a fictional one, because the
> difference between those two answers would itself be a cross-branch read. Six tests pin that.
> `StoreFeeCollectionRequest` is the first converted endpoint — taking money at the counter.
>
> **It immediately exposed a real coupling.** `FinanceSeeder` was seeding by calling
> `FeeCollectionController::store()` with a hand-built `Request`, so it broke the moment the action
> took a Form Request. That was always the wrong layer: it now calls `FeeCollector` directly, the
> same service the counter and the payment gateway both use.
>
> **Not done.** The remaining money endpoints (fee assessment, payments, payroll), then
> Examinations, Students/HR and the rest — and teaching `api:contract` to emit request-body schemas
> from Form Request rules, which is the payoff that makes the generated contract describe payloads
> at all.

---

### W15 · Make the portal two-way  <sub>F2 — medium</sub>

**Now.** Guardians can view results, attendance, notices, routine, calendar and dues, and can pay. They
cannot message a class teacher, request leave, acknowledge a notice, download their own marksheet, or
update their contact details.

Portal adoption is what makes an SMS budget shrink and an office phone stop ringing. A read-only portal
gets checked around results day and forgotten; one that handles leave and acknowledgements gets checked
weekly. The isolation groundwork is the hard part and it is already done.

**Target.** The portal handles the routine parent↔school exchanges that currently arrive by phone.

**Backend** — in value order:
- **Leave requests** — `student_leave_requests` (student, dates, reason, status, decided_by). Guardian
  creates; the class teacher (W5) decides. Feeds attendance `leave` status.
- **Notice acknowledgement** — a receipt table; directly reduces follow-up SMS.
- **Self-service marksheet PDF** — `ReportRegistry` already generates it; the portal route just needs to
  scope it through `PortalContext`.
- **Guardian ↔ class teacher messaging** — last, and only if the first three are used.

Every route added here takes **no student id parameter**, exactly as the existing portal routes do.

**Frontend** — portal gains Leave and an acknowledge action on notices; the student view diverges from
the guardian view (assignments due and today's routine, not fee dues).

**Done when** `PortalIsolationTest` passes with every new route included, and a guardian of two children
can file leave for one without the other's data appearing anywhere in the response.

> **Partially shipped — leave requests only.** Being plain about it: this is the second workstream
> in the plan that is not finished.
>
> **Done.** `student_leave_requests`, a portal write path (raise, list, withdraw-while-pending) and
> a staff decision queue. Approving one **writes `leave` into attendance for every day it covers** —
> the status the attendance table has had since the beginning and which nothing ever set
> deliberately, so an authorised absence was indistinguishable from an unexplained one in every
> report. A day already marked `absent` is reclassified rather than skipped, since that is exactly
> the row the decision is about. Deciding is governed by the same class-teacher rule as taking the
> register. Overlapping pending requests are refused so a double tap does not create two things for
> a teacher to decide.
>
> **Not done.** Notice acknowledgement, the self-service marksheet PDF, and guardian↔teacher
> messaging. The plan ordered these by value and leave requests was first; the remaining three are
> straightforward now that the portal has a write path and a decision queue to model on.
>
> One test-only wrinkle worth recording: `actingAs(..., 'portal')` is not enough once a test has
> already acted as staff. `$request->user()` resolves the default `web` guard first, so
> `EnsurePortalScope` correctly refuses what looks like a staff request. A real browser only ever
> holds one of the two — the tests call `forgetGuards()` to model that.

---

## Part C — Sequencing

Dependencies drive the order. W10 needs W5's ownership fact. W12 needs W5 for authorship. W6 should not
ship a search box that W11 has not yet built. W7 and W8 are independent of everything and of each other,
so they parallelise across two people.

| Phase | Workstreams | Why here |
|---|---|---|
| **1** ✅ | W1 dashboard truth · W2 lifecycle · W3 receipts · W4 fail-closed | **Blocked production.** All four shipped. "None touches the others" held for the code but not for the fallout: W4 exposed five seeders that had been living on the fail-open scope, and W3's audit found the same numbering defect in vouchers as in receipts. W2's prescribed fix turned out to cover only seven routes and was replaced with a group-level one — see its note. |
| **2** ✅ | W6 permission-aware UI · W8 code split · W9 hot query paths · W13 queued imports | Highest impact per unit of work, and no dependencies. W6 and W8 are days, not weeks. W9 removes the timeout risk on the busiest day of the term. W13 fixes the first thing a new customer does. |
| **3** ✅ | W5 employee↔user + teacher self-service · W11 global search · W7 UI primitives (partial) | The two foundations everything later rests on, plus the highest-value ergonomic addition. W7 is a long tail — start it here, finish it opportunistically. |
| **4** ✅ | W10 policies · W12 assignments · W15 leave requests · W14 convention | Depth. W10 and W12 both need W5. W14 is continuous background work once its convention is adopted. W15 is what makes the portal worth logging into. |

**Why W5 is not in Phase 1 despite being a critical finding.** It is critical in *impact*, not in
*urgency* — it makes the product much better, but nothing currently in production is unsafe because of
it, whereas W1–W4 each describe something actively wrong with data, money or access. W5 also carries a
schema change and a `migrate:fresh`, which is the wrong thing to bundle into a hotfix phase.

---

## Part D — Cross-cutting

**Migrations.** One new column (`employees.user_id`, W5) folded into its original `create_*` file per the
migration rule, and three new tables: `branch_sequences` (W3, ✅ shipped), `assignments` +
`assignment_submissions` (W12), `student_leave_requests` (W15).

> `branch_sequences` needed no data migration in the end. Rather than backfilling, the sequence
> seeds itself lazily on a branch's first use from the highest number already present in the
> relevant column — so an existing installation needs only `php artisan migrate`, and a branch that
> never issues a receipt never gets a row.

**Permissions.** W10 splits the existing 18 into `.view`/`.manage`/`.configure`, retaining `.manage` as a
grant that implies `.view` so deployment breaks no role. W12 adds `assignments.manage`. Both go in
`DemoSeeder::seedPermissions()` and the same `$grants` map.

**Tests.** Each workstream ships feature tests. Four are release gates rather than ordinary coverage:
- **Deactivation revokes access** (W2) — session and token, both.
- **Receipt concurrency** (W3) — N simultaneous collections, N distinct numbers, no 500.
- **Branch scope fails closed** (W4) — the negative case `BranchScopingTest` currently lacks.
- **Portal isolation still holds** (W12, W15) — re-run with every new portal route included.

W9 carries a standing constraint: `ExaminationResultsTest` and `ExamContributionTest` must pass
**unchanged**. If a result number moves, the refactor is wrong.

**Seeders.** `DemoSeeder` gains a teacher user linked to an employee (W5) so `migrate:fresh --seed`
produces a demonstrable teacher login. `DatabaseSeeder` chains an assignments seeder (W12).

**Docs.** On completion: correct the React Hook Form / Zod claim in `docs/07-frontend-system-design.md`
and `CLAUDE.md` (A3); document the fail-closed scope in `05-multitenancy-and-rbac.md`; document the
permission split there too; add the new endpoints to `06-api-architecture.md`; add the four new tables to
`04-database-architecture.md`.

> **Inherited debt, unchanged.** Doc 13 Part D records that docs 02, 04, 05 and 06 were never updated for
> any of its eight phases — roughly 21 tables and 70 endpoints exist only in doc 13. This plan adds four
> tables and about a dozen endpoints to that backlog. **Recommendation: do the reconciliation pass before
> Phase 3, not after Phase 4.** W5 and W10 both change how tenancy and RBAC work, and updating docs 04/05
> on top of a two-plan backlog is materially harder than updating them once the backlog is cleared.

---

## Part E — Explicitly out of scope

| Item | Reason |
|---|---|
| React Hook Form + Zod adoption | See A3 — revisit after W14, when there is a schema to share |
| Library, transport, hostel, inventory modules | No established demand; do not start before W12 exists |
| CMS extension of any kind | Freeze and instrument first (review F4). Taxonomies, redirects and block types go unmeasured today |
| Physical split of `employees` into two tables | Doc 13 §A3 reasoning still holds |
| Change to the two-guard staff/family model | It is the strongest design decision in the codebase |
| Change to single-DB row-level tenancy | W4 fixes its default; the design is right for this scale |
| Push notification *sending* | `device_tokens` records where a notification could go (doc 13 W13); W12/M6 in-app notifications come first |
| Certificate QR verification | Small and worthwhile, but behind everything above |
| Subscription, plans, billing | Still deferred with the SaaS track |
