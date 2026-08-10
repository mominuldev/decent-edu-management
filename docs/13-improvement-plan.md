# 13 — Improvement Plan (post-Acadion competitive review)

> Source of the gap list: [`12-acadion-competitive-comparison.html`](./12-acadion-competitive-comparison.html)
> — 45 capability areas compared against `portal.acadion.xyz` (31 screens crawled, 26 create/edit
> flows opened, live data seeded to unlock the exam and fee workflows).
>
> Status: **COMPLETE.** Phase 1 shipped (marks-entry UX, dashboard action queue, class ladder
> ordering, subject type). Phase 2 shipped (W1 — Teacher/Staff separation + bulk import).
> Phase 3 shipped (W2 — Payroll, posting to the GL on approval). Phase 4 backend shipped
> (W3 — exam wizard, bulk component edit, attendance marks, exam fee, weighted contribution).
> Phase 5 shipped (W4.1 promotion, W4.4 calendar, W5 admissions selection engine).
> **Phases 4 and 5 UI shipped** — exam wizard, bulk component edit, contribution editor,
> attendance-marks panel, promotion wizard, academic calendar, admissions selection panel.
> Phase 6 **complete, backend and UI** — W6.1 expenses/funds, W7 campaigns, W8 question bank,
> W11 print designs. Phase 7 **complete, backend and UI** — W6.2 online payment (intents,
> provider adapters, signed public callback, reconciliation) and W9 guardian/student portal.
> Phase 8 **complete** — W10 AI assistant (tool-use over whitelisted branch-scoped lookups,
> streamed to the SPA) and W13 mobile API readiness (bearer tokens, bootstrap, device registry,
> conditional GETs, field trimming, generated contract).
>
> **Every workstream in this plan has now shipped.** What remains is the Future list in
> `10-roadmap-risks-open-questions.md` and legacy data migration.
>
> Open question **Q7** (term weighting) is now **resolved** — see W3.4.
>
> **Migration rule (adopted mid-build):** this repo has no `alter`-style migrations. New columns are
> added to the original `create_*` migration and the database is rebuilt with
> `migrate:fresh --seed`. All eight pre-existing alters were folded back into their create
> migrations in Phase 1.

---

## Part A — Ground rules

### A1. Architecture is fixed

Nothing in this plan changes the Laravel/React structure described in `CLAUDE.md` and docs 03/06/07.
Every workstream below is expressed as an addition *inside* the existing conventions:

| Invariant | Applies to every new module here |
|---|---|
| Feature-first layout | `app/Http/Controllers/Api/<Module>/`, `app/Models/<Module>/` |
| Row-level tenancy | Every new tenant-scoped model uses `BelongsToBranch`; writes use `BranchContext::idOrFail()` |
| RBAC | New `<module>.manage` permission per module, granted through Spatie teams (team id = branch) |
| Response envelope | `ApiResponse::success()/error()` — never raw `response()->json()` |
| Trivial lookups | Added to the `{Module}\SetupController` slug whitelist in `routes/api.php`, not a new controller |
| Heavy work | Queued jobs + `report_artifacts`, never a synchronous heavy loop |
| Frontend forms | Routed `<Module>FormPage` at `/<module>/new` and `/<module>/:id/edit`, registered in `router.tsx` |

### A2. Scope decisions

| Decision | Ruling |
|---|---|
| Laravel structure | **Unchanged** — additive only |
| Login / OTP identity | **Skipped** — email + password + Sanctum cookie session stays as-is |
| File storage (File Drive) | **Skipped** |
| Subscription & billing | **Skipped** |
| Teacher vs. Staff | **Separate them** — see A3 |
| Parity items | **Skipped** — Students, Daily marking, Grading scales, Seat plan, Fee plans, Collection |
| Partial items | **Reviewed individually below**; implement only the part that is genuinely absent |
| Missing items | **Implement all**, except the two skipped above |
| Mobile app | **API-ready only** — no client app in this plan |

### A3. Teacher / Staff separation — the approach

Acadion ships two separate screens (Teachers, Staff) over what is clearly one person record. We have one
`employees` table referenced by `subject_teacher`, `routines`, `attendance`, `class_teacher_configs` and
(soon) payroll.

**Decision: separate at the type + API + UI layer, not at the table layer.**

Add `employees.employee_type enum('teacher','staff')`. Split the API into `hr/teachers` (already exists,
currently read-only — gains full CRUD) and a new `hr/staff`. Split the UI into two list pages with their
own form pages and their own columns.

*Why not two physical tables:* every foreign key above points at `employees`. Splitting the table means
either polymorphic FKs across five modules or duplicated join logic in routines, attendance and payroll —
a structural change, which A1 rules out. A discriminator column gives the user-visible separation Acadion
has at a fraction of the blast radius.

*Trade-off accepted:* teacher-only fields (`education`, `is_department_head`) sit nullable on a shared
table. Enforced in FormRequests, not in the schema.

### A4. Findings that shrink the plan

Three "Partial" rows in the comparison are narrower than they looked once the schema was read:

| Comparison said | Actually |
|---|---|
| Subjects lack a Bangla name | `subjects.name_bn` **already exists** (uniform academic-reference shape). Only `type` is missing. |
| No grade ordering | `classes.serial` **already exists**. Only the drag-to-reorder UI is missing. |
| Marks entry lacks an absent flag | `marks.is_absent` **already exists**. The whole gap is frontend. |

### A5. New permissions

Added to `DemoSeeder::seedPermissions()` and granted to `Admin`:

`payroll.manage` · `questions.manage` · `campaigns.manage` (or fold into `messaging.manage`) ·
`ai.use` · `portal.access` (portal users only)

---

## Part B — Workstreams

Each workstream states current state, target, the backend and frontend changes, and a done-when test.

---

### W1 · Separate Teachers and Staff  <sub>partial → done</sub>

**Now.** One `employees` resource. `TeacherController` exists but is read-only (`index`, `available`,
`bySubject`, `byClassConfig`, `show`, `classes`). One `HrPage` with a single employee list.

**Target.** Two first-class resources with their own screens, columns and forms — plus bulk import,
which Acadion has and we don't.

**Backend**
- Migration: `employees.employee_type enum('teacher','staff')` (indexed with `branch_id`),
  `education` (string, nullable), `is_department_head` (bool, default false),
  `monthly_salary` (decimal 12,2, nullable — W2 depends on this).
- Backfill: `employee_type = 'teacher'` where the employee appears in `subject_teacher` or
  `class_teacher_configs`, else `'staff'`. Ship as a data migration with a printed count so the split is
  auditable; expect manual correction afterwards.
- `TeacherController`: add `store`, `update`, `destroy`, scoped to `employee_type = 'teacher'`.
- New `Api/Hr/StaffController`: full CRUD scoped to `'staff'`.
- New `POST hr/teachers/bulk-import` and `POST hr/staff/bulk-import` — CSV/XLSX, sample download
  endpoint, row cap 500, 5 MB, per-row error report. Mirror `StudentController::bulkRegister` and reuse
  the `throttle:bulk-import` limiter.
- `EmployeeController` stays as the shared endpoint (routines, attendance and payroll keep using it).

**Frontend**
- `features/hr/` splits into `TeachersPage` + `TeacherFormPage` and `StaffPage` + `StaffFormPage`.
- Routes `/hr/teachers`, `/hr/teachers/new`, `/hr/teachers/:id/edit`, and the same for `/hr/staff`.
- Teacher form shows education, department head, subject assignments; staff form does not.

**Done when** a teacher created through `/hr/teachers/new` never appears in the staff list, subject
assignment still resolves, and a 200-row CSV imports with a per-row error report.

---

### W2 · Payroll  <sub>missing → new module</sub>

**Now.** Nothing. `employees` has no salary column; staff cost is invisible to a system that already runs
double-entry accounting.

**Target.** Monthly salary runs plus an adjustments ledger, posting to the GL like fee collection does.

**Backend** — new module `app/Http/Controllers/Api/Payroll/`, `app/Models/Payroll/`
- `payroll_runs` — branch, year, month, status (`draft|approved|paid`), totals, generated_by, approved_by.
- `payroll_items` — run, employee, gross, allowances (json), deductions (json), net, status.
  Unique on (`payroll_run_id`, `employee_id`) so re-running a month cannot duplicate.
- `payroll_adjustments` — employee, year, month, type (`bonus|deduction|advance`), amount, note.
- `PayrollRunController` (`index`, `store`, `show`, `generate`, `approve`), `PayrollAdjustmentController` (CRUD).
- `POST payroll/runs/{id}/approve` fires `PayrollApproved` → `PostPayrollToLedger` listener, mirroring
  `PostFeeCollectionToLedger`. Salary expense debit, cash/bank credit.
- Generation is queued — a 400-staff branch must not run synchronously.
- Report: `payroll-sheet` added to `ReportRegistry` (PDF + Excel).

**Frontend** — `features/payroll/` with Runs and Adjustments tabs (`?tab=`), a `PayrollRunFormPage`,
and a run detail view showing per-employee lines.

**Done when** generating twice for the same month produces no duplicates, approval posts a balanced
voucher, and trial balance still balances.

---

### W3 · Examinations upgrade  <sub>4 missing + 3 partial → done</sub>

The deepest module and the one with the most gaps. Do these as **one pass** — they share the same config
surface and splitting them means touching `mark_configs` four separate times.

#### W3.1 Exam creation wizard *(partial)*
`POST examinations/exams/wizard` — accepts name, date range, grading policy and a list of class-configs;
inside one transaction creates the exam, its `exam_configs`, and one `mark_configs` row per subject per
class-config. Returns a preview payload first (`?dry_run=1`) so the review step can show
"8 components will be created across 2 classes" before committing. Frontend: a 3-step dialog on
`ExaminationsPage`.

#### W3.2 Bulk component edit *(missing)*
`POST examinations/mark-configs/bulk-update` — rename a component label and/or change total and pass
marks across every subject and class in an exam. Must **skip and report** configs whose results are
already processed, label clashes, and invalid marks (pass > total). Returns `{ updated, skipped[] }`.

#### W3.3 Marks-entry ergonomics *(partial — frontend only)*
`marks.is_absent` already exists. Changes are confined to
`features/examinations/MarksInputPanel.tsx`: Enter/↓ advances to the next student, Absent checkbox on the
row clears and locks the mark input, and a live header shows entered / pass / fail / absent counts.
No API change.

#### W3.4 Term weighting — "Contribution" *(partial)*
Adopt Acadion's model, which also resolves roadmap open question **Q7**: earlier exams are pooled into
named groups, each group takes a percentage share, and whatever the groups don't take stays with this
exam's own papers.
- `exam_contribution_groups` — exam_id, label, weight_percent.
- `exam_contribution_group_exam` — pivot to the contributing exams.
- Validation: total group weight ≤ 100.
- `ResultController::finalProcess` consumes it: each group contributes
  `(Σ obtained / Σ total) × weight_percent`; the remainder applies to this exam's own marks.
- Frontend: a Contribution dialog on the exam screen showing "N% own · M% from groups".

#### W3.5 Attendance mark head *(missing)*
A `mark_configs.source enum('manual','attendance')` column plus `attendance_from` / `attendance_to`.
A queued `ComputeAttendanceMarks` job fills `marks` for every student in scope from
`student_attendances` over that window. Recomputable until results are processed.

#### W3.6 Exam fee automation *(missing)*
Optional amount + due date at exam creation → creates `student_fees` rows for every **active** student in
scope, against an `Exam Fee` sub-head resolved (or created) per branch. Idempotent: re-running an exam
wizard must not double-bill. Emits an event so accounting posts normally.

**Done when** the wizard creates a complete exam in one submit, bulk edit reports its skips, final
processing with contribution groups matches a hand-calculated fixture, and exam-fee generation run twice
bills once.

---

### W4 · Academic  <sub>3 partial → done</sub>

#### W4.1 Guided promotion wizard *(partial)*
`POST students/migrate` exists with no UI, and year-rollover is an irreversible bulk operation.
- Add `POST students/migrate/preview` returning the affected students, their source and target
  class-configs, and anything that would be blocked (no target class, inactive status, unpaid dues if you
  want that gate).
- Frontend `StudentPromotionPage` at `/students/promote`: Scope → Review → Confirm. The review step lists
  every student that will move and every one that won't, with the reason.
- Final-year handling: the highest `classes.serial` graduates rather than promoting.

#### W4.2 Grade ladder ordering *(partial — frontend only)*
`classes.serial` already exists. Add drag-to-reorder plus up/down buttons on the Academic → Classes panel,
persisting through a `PATCH academic/classes/reorder` batch endpoint. Show which class is the final year.

#### W4.3 Subject type *(partial — one column)*
`subjects.name_bn` already exists. Add
`subjects.type enum('core','optional','practical','theory')->default('core')`, expose it in the
SetupController validation rules and the subject form, and surface it as a filter on the subject list.

#### W4.4 Unified academic calendar *(partial)*
Holidays live in Attendance, events live in the CMS, exam dates live in Examinations, and none of them
can see each other.
- `GET academic/calendar?from&to` — a single aggregated feed of holidays, CMS events and exam routine
  dates, each tagged with its source and a deep link.
- `branch_settings.weekend_days` (json, default `["friday"]`), honoured by attendance and routine.
- `BangladeshHolidaySeeder` — national holidays per year, marked `source=default` so a branch can
  override or delete them without them being re-seeded.
- Frontend `features/academic/CalendarPanel.tsx`: month grid + list, colour-coded by source.

**Done when** the calendar shows a holiday, an exam and a CMS event in one month view, and attendance
marking refuses a configured weekend day.

---

### W5 · Admissions selection engine  <sub>partial → done</sub>

**Now.** Admission years, quotas, applications, stats and convert-to-student — but no selection method
and no entrance-exam marks.

**Backend**
- `admission_years` gains `selection_method enum('examination','lottery','fcfs')`, `total_seats`,
  `application_fee`.
- New `admission_exam_subjects` — admission_year_id, subject_id, total_marks, weight_percent.
  Validated so weights sum to exactly 100 (Acadion enforces this; so should we).
- New `admission_application_marks` — application_id, admission_exam_subject_id, obtained.
- `POST admissions/years/{id}/select` runs the engine and writes application statuses:
  - **examination** — weighted score descending, quota seats filled first, then general merit.
  - **lottery** — seeded shuffle; the seed is stored on the run so a result is reproducible and defensible.
  - **fcfs** — order by `created_at`.
  Runs queued, produces a result artifact, and is re-runnable only while no applicant has been converted.
- Report: `admission-merit-list` in `ReportRegistry`.

**Frontend** — extend `AdmissionSetupPanel` with the method picker and the weighted subject grid
(live "must total 100%" indicator), and add a marks-entry view plus a Run Selection action.

**Done when** three drives configured with the three methods each produce a defensible ranked list, and a
lottery re-run with the stored seed reproduces the same result.

---

### W6 · Finance  <sub>1 partial + 1 missing → done</sub>

#### W6.1 Expenses & Funds screens *(partial)*
The voucher engine already stores this data; the UI is too heavy for front-office staff recording a ৳400
stationery bill.
- `Api/Accounting/ExpenseController` and `FundController` — thin, purpose-built endpoints that create a
  correctly-formed voucher (purpose, amount, date, cash-or-bank, notes; contributor on funds) and support
  soft delete with a "show removed" filter. Vouchers stay the single source of truth — **no new ledger**.
- Frontend: two simple list + modal screens under `features/accounting/`.

#### W6.2 Online payment *(missing)*
- `payment_intents` — branch, student, amount, provider, provider_ref, status, payload (json).
- Provider adapters behind one `PaymentGateway` contract: bKash, Nagad, SSLCommerz. Credentials per
  branch in settings, encrypted.
- Public signed webhook route (outside `auth:sanctum`, rate-limited, signature-verified, idempotent by
  `provider_ref`).
- On success → create the `FeeCollection` through the existing service so ledger posting happens with no
  new code path.
- Reconciliation screen listing intents with no matching collection.

**Done when** a sandbox payment produces exactly one fee collection and one balanced voucher, a replayed
webhook is a no-op, and a failed payment leaves no collection behind.

> **Shipped, with three deliberate departures from the sketch above.**
>
> 1. **Credentials live in their own `payment_gateway_configs` table, not `branches.settings`.**
>    That blob is returned wholesale by `GET settings/branch`, so merchant secrets stored there
>    would reach the SPA. The table holds one `encrypted:array` column and the API returns only
>    which keys are set — never a value.
> 2. **"The existing service" did not exist.** Building a collection lived inside
>    `FeeCollectionController::store`. It was extracted to `App\Support\Fees\FeeCollector` (and the
>    dues projection to `StudentDues`) so a gateway settlement and a counter payment are literally
>    the same code — same fine handling, same receipt numbering, same `FeeCollected` event and so
>    the same ledger posting.
> 3. **Adapters are written against published sandbox contracts but have not been run against live
>    merchant accounts** — the project has no bKash/Nagad/SSLCommerz credentials. A branch in
>    sandbox mode with no credentials therefore resolves to `SimulatedGateway`, which travels the
>    entire production path (intent → redirect → verified callback → settlement → receipt →
>    ledger) and is what the release-gate tests exercise. Verifying the three real adapters is a
>    first-sandbox-run task, not a code task.
>
> **A pre-existing bug surfaced here.** `PostFeeCollectionToLedger` was registered both explicitly
> in `AppServiceProvider` and by Laravel's listener discovery, so **every fee collection posted two
> identical receive vouchers** and fee income was double-counted in the trial balance. Balance
> assertions never caught it — two balanced duplicates balance. The duplicate registration is gone,
> the listener now no-ops when the collection already has a voucher, and `FinanceTest` counts
> vouchers rather than only summing them.
>
> A second bug was found driving the portal in a browser: dues are quoted *including* the fine an
> overdue fee will attract, but that fine is only written to the row when a payment is taken — so
> validating the payment against the stored balance refused the exact figure the payer had just
> been shown. Initiation now takes its ceiling from `StudentDues`, the same projection that
> produced the quote.

---

### W7 · Marketing campaigns  <sub>missing</sub>

**Target.** Tag-targeted bulk SMS, kept separate from transactional messaging so credits, consent and
throttling can be governed differently.

- `campaigns` — name, body, audience_type (`all|tag|class|custom`), filters (json), status
  (`draft|scheduled|sending|sent|failed`), scheduled_at, counts.
- Reuses `sms_batches` / `sms_messages` / `sms_balances` — no parallel delivery pipeline.
- Audience resolution uses the existing `tag_tables`.
- `Api/Messaging/CampaignController` (CRUD + `estimate` + `send`), queued dispatch, `throttle:sms`.
- Balance guardrail: refuse to schedule a campaign whose estimated cost exceeds the current balance
  (roadmap risk **K6**).
- Frontend: a Campaigns tab on `MessagingPage` plus `CampaignFormPage` with a live recipient estimate.

**Done when** a tag-targeted campaign reaches exactly the tagged contacts, and an over-budget campaign is
refused before any message is sent.

---

### W8 · Question bank  <sub>missing → new module</sub>

**Backend** — `app/Http/Controllers/Api/QuestionBank/`, `app/Models/QuestionBank/`
- `questions` — branch, subject_id, class_id, type (`mcq|short|broad|true_false`), difficulty, marks,
  body, options (json), answer, tags.
- `question_papers` — branch, exam_id (nullable), class_config_id, subject_id, title, total_marks,
  instructions.
- `question_paper_items` — paper, question, order, marks_override.
- `QuestionController` (CRUD + filter + bulk import), `QuestionPaperController` (CRUD + assemble +
  random-pick by difficulty/marks target).
- Report: `question-paper` in `ReportRegistry` (PDF, print-ready, bilingual).
- Permission `questions.manage`.

**Frontend** — `features/questions/` with a filterable bank list, `QuestionFormPage`, and a paper
assembler (pick from bank → reorder → live total-marks counter).

**Done when** a paper assembled from the bank prints with correct marks totalling the declared total.

---

### W9 · Guardian / Student portal  <sub>missing</sub>

The largest new surface in this plan, and the one with real security exposure. Every Acadion paid tier
includes it; our guardian records, results, dues and attendance all already exist.

**Auth — no change to the existing login.** Portal users are `users` rows carrying only the
`portal.access` permission, linked to a student via a new `portal_accounts` table
(user_id, student_id, relation). Credentials are issued by the branch admin; password reset uses the
existing flow. **No OTP, no new guard, no new session mechanism** — per A2.

**Backend** — `Api/Portal/` controllers, all **read-only**, all scoped to the linked student:
`profile` · `results` (published only) · `attendance` · `fees/dues` · `notices` · `routine` · `calendar`.
A dedicated `EnsurePortalScope` middleware asserts `student_id` on every request and rejects any attempt
to read another student. This is a release gate, not a nice-to-have — mirror the branch-isolation test
suite (roadmap risk **K2**) with a portal-isolation suite.

**Frontend** — routes under `/portal/*` with a lighter `PortalLayout`, separate from `DashboardLayout`.

**Done when** the portal-isolation suite proves account A cannot read student B's results, dues,
attendance or documents through any endpoint or parameter.

> **Shipped.** `EnsurePortalScope` (alias `portal`) resolves the student from `portal_accounts`
> and publishes it to `PortalContext` — a scoped singleton mirroring `BranchContext`. No portal
> controller takes a student id from the request, so there is no parameter in the portal that can
> widen access.
>
> One addition to the sketch: a `student_id` parameter **is** accepted, because a guardian with two
> children needs to switch between them. It is matched against that login's own rows and 403s
> otherwise, and `PortalIsolationTest` pushes another student's id into every endpoint to prove it.
>
> The portal is read-only apart from starting a payment, which runs through the same
> `PaymentInitiator` the office screen uses — the portal gets no shortcut past a check the office
> makes. "Published" results means a processed `StudentExamSummary`, matching what the public
> result-lookup screen already treats as published; entered-but-unprocessed marks stay invisible.
>
> Portal logins are ordinary users holding the **Guardian** role, whose only permission is
> `portal.access`. That permission is deliberately excluded from the Admin grant: `AuthPayload`
> keys the portal off it, and granting it to administrators would route them into the portal.
>
> **A leak this workstream shipped, found later.** The isolation suite asked "can account A read
> student B" and never asked "what else can a guardian reach at all". A handful of endpoints carry
> no `permission:` gate — `dashboard`, `users`, `roles`, `settings/branch` — because when they were
> written every authenticated user was staff. Phase 7 broke that assumption, and they were serving
> parents the branch's fee totals and every colleague's name and email. `EnsureStaffAccess`
> (alias `staff`) now rejects an account whose only permission is `portal.access`; a teacher whose
> child attends the school holds other permissions and keeps their staff access. Both cases are
> asserted in `PortalIsolationTest`.
>
> The general lesson: a new *class* of account invalidates every "any authenticated user may…"
> decision made before it existed. Introducing one means auditing those, not only the new surface.

> **Superseded: families now have their own table.** The two paragraphs above describe portal
> logins as `users` rows held harmless by a permission check. They are now `portal_users` rows
> behind their own `portal` guard, and `EnsureStaffAccess` asks which table the request
> authenticated against rather than counting permissions. The `Guardian` role and the
> `portal.access` permission are gone.
>
> The reason is the leak above. Keeping families in `users` meant every staff endpoint was safe
> only for as long as someone remembered to gate it, and that memory had already failed once. With
> a separate guard, `$request->user()` on a staff route is a `User` or the request is refused —
> a property no future endpoint can forget to declare.
>
> **One table for both students and guardians**, told apart by `type`: they are the same kind of
> thing here — a person who may read one child's record — and differ only in which `relation` their
> `portal_accounts` rows carry (`self` for a student's own login). `portal_accounts` is unchanged
> apart from `user_id` → `portal_user_id`, so the authorisation story above still holds exactly.
>
> **Login is by `username`, not email.** Most students and many parents have no email address, so
> the identifier is a username — defaulted to the student's UID for their own login and the
> guardian's mobile number for theirs — with email optional and usable as an alternative. One
> endpoint serves both populations (`App\Support\Auth\Credentials` decides which table a typed
> credential belongs to), so there is still one login form and one lockout.
>
> Consequences worth knowing: a `portal_users` row names its single branch directly, so the portal
> needs no `branch_user` pivot; `device_tokens` became polymorphic, because a handset now belongs
> to either population; `auth/sessions` is staff-only, since the `sessions` table keys on the
> default guard's id; and a teacher whose child attends the school has **two** accounts now rather
> than one wearing two hats. There is no password-reset email for a portal login — most have no
> address — so a forgotten password is reset at the office counter.
>
> `PortalUserMigrationTest` runs the data migration against the old shape on purpose: an empty
> `portal_accounts` table has nothing to move, so the branch that matters most to a live
> installation is the one a fresh test database would otherwise skip.

---

### W10 · AI assistant  <sub>missing</sub>

**Target.** Institution Q&A, drafting notices and class material, and guided help — matching Acadion's
add-on, but branch-scoped.

- `Api/Ai/AssistantController`, models in `app/Models/Ai/`, tables `ai_conversations`, `ai_messages`.
- Provider: the Claude API. Default to the latest models (`claude-sonnet-5` for interactive chat,
  `claude-opus-5` where quality matters more than latency). Key in config, never per-branch client-side.
- Data access is **tool-use over read-only, branch-scoped queries** — the assistant calls whitelisted
  tools (student counts, fee dues summary, attendance stats) rather than receiving raw table dumps.
  It must never see another branch's data; `BranchContext` applies inside every tool.
- Rate limited per branch, token usage logged per conversation for cost visibility.
- Permission `ai.use`.

**Frontend** — `features/ai/AssistantPage.tsx`, a chat panel with streaming responses.

**Done when** the assistant answers a question about the active branch, and a prompt asking about another
branch returns nothing about it.

> **Shipped.** `Services\Ai\ToolRegistry` is a name→class whitelist in the same spirit as
> `ReportRegistry`: a tool name that is not in the map does not resolve, so a hallucinated or
> injected tool call fails closed. Six read-only tools ship — student counts, fee dues,
> attendance, exam results, staff, calendar.
>
> **The second half of the gate is structural, not a matter of prompting.** The tools are the
> assistant's only route to data and they query ordinary branch-scoped models, so a prompt naming
> another branch cannot produce another branch's rows however it is phrased. The tools also return
> only aggregates — counts, totals, rates — so there is no shape in which a student's name or
> marks can come back. `AiAssistantTest` asserts both: the same tool run under two branches
> returns two different numbers, and no tool's output contains a seeded student's name.
>
> Two departures worth recording:
> 1. **The loop is written out rather than delegated to the SDK's tool runner.** One code path
>    serves the plain request and the SSE stream — the caller passes an emitter — so the streamed
>    answer and the non-streamed answer cannot drift apart.
> 2. **The plan named `claude-sonnet-5` for chat and `claude-opus-5` where quality matters.** Both
>    are config values (`config/ai.php`), defaulting to Sonnet 5 for the latency the plan asked
>    for; `ANTHROPIC_MODEL` switches it in one line.
>
> Cost controls are two-layered: a per-user request throttle and a per-branch daily call ceiling,
> with token totals stored per conversation. With no `ANTHROPIC_API_KEY` set, every other screen
> works normally and the assistant reports a clear 503.
>
> **Streaming was verified end to end in a browser** against a local stand-in for the Anthropic
> API (`ANTHROPIC_BASE_URL`), so the SSE framing, the tool round trip and the live text rendering
> are all exercised — not just unit-tested.

---

### W11 · Print design variants  <sub>partial → done</sub>

> **Built differently from this plan.** The plan said to generalize `id_card_templates` into a
> shared `document_templates` table. On reading both, they turned out to be different concepts:
> `id_card_templates` is a layout **designer** (the user picks which fields appear, the colour,
> whether to show a QR code, and may create many per branch), whereas this is a **picker** over a
> fixed set of layouts the application ships, with exactly one default per document type. Merging
> them would have put nullable field/colour/QR columns on rows that never use them and a
> `design_key` on rows with no variants. A separate `document_templates` table was added instead
> and `id_card_templates` was left alone — which also avoided touching four frontend files.

We already solved this shape once for ID cards. Generalize it.

- Rename/extend `id_card_templates` → `document_templates` with
  `type enum('transcript','admit_card','exam_routine','seat_plan','id_card')`, `design_key`, `is_default`,
  `config` (json). Migrate existing ID card rows with `type='id_card'`.
- `ReportRegistry` reports resolve the branch's default template for their type and render accordingly.
- Each type ships at least two designs, matching what Acadion offers.
- Frontend: a Print Settings dialog with a live preview per document type.

**Done when** switching the transcript design changes the generated PDF without touching any other
document type.

---

### W12 · Dashboard action queue  <sub>partial → done</sub>

The dashboard reports numbers but never says what to do about them.

Extend `DashboardController::index` with an `attention[]` array, each item carrying a message, a count, a
severity and a deep link:
- students unmarked for attendance today
- staff unmarked for attendance today
- exams with marks complete but results unpublished
- fee instalments overdue past their due date
- (after W2) an unapproved payroll run for the current month

Frontend: a "Needs attention" panel above the KPI cards, each row a link straight to the screen that
clears it. Queries must be indexed and cached — this runs on every dashboard load.

---

### W13 · Mobile API readiness  <sub>API only, no app</sub>

Prepare the API so a client can be built later without reshaping the backend.

- **Token auth alongside cookies.** `POST auth/token` issues a Sanctum personal access token from the
  same email + password credentials, plus `DELETE auth/token` to revoke. This adds a transport for the
  existing credentials — it is *not* a change to the login method (A2).
- **Bootstrap endpoint.** `GET v1/mobile/bootstrap` returns user, branches, permissions, active academic
  year and feature flags in one round trip.
- **Payload discipline.** Consistent pagination meta on every list endpoint, `ETag` / `304` on read-heavy
  endpoints, and `?fields=` trimming on the largest resources.
- **Push registration.** `device_tokens` table (user, platform, token, last_seen) and a register/unregister
  endpoint. No push *sending* in this plan.
- **Contract.** Generate an OpenAPI spec from the routes and regenerate
  `decentedu.postman_collection.json` from it, so the mobile team has one authoritative contract.

**Done when** a client can authenticate, bootstrap and read every module using a bearer token, with no
cookie session involved.

> **Shipped.** `POST auth/token` issues a Sanctum personal access token from the same email and
> password, behind the same lockout and the same account checks as the cookie login — a second
> transport, not a second way to sign in (A2). Signing in again on the same device name replaces
> that device's token, and `GET auth/tokens` / `DELETE auth/tokens/{id}` let someone cut off a
> lost handset from a working one.
>
> `GET mobile/bootstrap` returns user, branches, permissions, active branch, current academic year
> and a **feature map** — which payment gateways this branch can actually charge through, whether
> this login is a portal account, whether the assistant is configured. A client can hide a Pay
> button rather than discovering at tap time that no gateway exists.
>
> Payload discipline: an `etag` middleware answers an unchanged read with a bare 304, and
> `Support\Query\FieldFilter` implements `?fields=` on the students list. Trimming is applied to
> rendered rows rather than the SELECT, so it can never change which rows come back, and an
> unknown field name is ignored rather than rejected — a newer client asking for a field an older
> server lacks should degrade, not fail.
>
> **The contract is generated, not hand-maintained.** `php artisan api:contract` writes
> `docs/openapi.json` and rewrites the Postman collection from the registered routes — 482
> endpoints, with the permission gating each route carries. Request bodies are deliberately *not*
> inferred (validation lives inside controller methods, and a guessed schema would be confidently
> wrong); instead the 109 example bodies already curated in the collection are carried across, so
> regenerating never destroys them.
>
> One thing the plan listed that is intentionally absent: **nothing sends push.** `device_tokens`
> records where a notification could go, which is what the plan asked for.
>
> **A gap this workstream missed, found by writing the client.** Branch switching wrote only to the
> session, so a bearer-token client had no session to keep it in — it would have been pinned to its
> default branch forever while `POST branch/switch` appeared to succeed. `EnsureBranchContext` now
> resolves an `X-Branch-Id` header first, always checked against membership; a foreign or malformed
> id falls through to the normal resolution rather than erroring, so a stale value on a client
> cannot lock someone out. This is the sort of thing only building the client surfaces, which is an
> argument for building a thin one early rather than declaring the API "ready" on inspection.

---

## Part C — Sequencing

Dependencies drive the order. W1 must land before W2 (payroll needs `monthly_salary` and the type split).
W3's sub-items share one config surface and should not be split across phases.

| Phase | Workstreams | Why here |
|---|---|---|
| **1** ✅ | W3.3 marks-entry UX · W12 dashboard queue · W4.2 grade ladder · W4.3 subject type | Frontend-only or one-column changes. Ship in days, largest daily-use impact per unit of work. |
| **2** ✅ | W1 Teacher/Staff split + bulk import | Blocks W2. Landed with `employees.employee_type`, full CRUD on both resources, and CSV/XLSX import. |
| **3** ✅ | W2 Payroll | The only entirely absent core-ERP module. Depends on W1 — `monthly_salary` shipped with it. |
| **4** ✅ | W3 Examinations (wizard, bulk edit, contribution, attendance marks, exam fee) | One pass over `mark_configs`. Resolved roadmap open question Q7. UI shipped alongside. |
| **5** ✅ | W4.1 promotion wizard · W4.4 calendar · W5 admissions engine | The once-a-year operations that currently have no safe UI. UI shipped alongside. `students/migrate` turned out to be a stub, so promotion was built from scratch rather than wrapped. |
| **6** ✅ | W6.1 expenses/funds · W11 print designs · W7 campaigns · W8 question bank | Backend and UI complete. W11 added a separate `document_templates` table rather than generalizing `id_card_templates` — see the note below. |
| **7** ✅ | W6.2 online payment · W9 portal | Two new external surfaces. Both shipped with their release-gate suites (`OnlinePaymentTest`, `PortalIsolationTest`). Building them uncovered a pre-existing double-posting bug in the fee ledger listener — see the note under W6.2. |
| **8** ✅ | W10 AI assistant · W13 mobile API readiness | Neither blocks anything else. Both shipped with their release-gate suites (`AiAssistantTest`, `MobileApiTest`). The assistant added the project's first outbound-AI dependency (`anthropic-ai/sdk`); the mobile work added no dependency at all. |

---

## Part D — Cross-cutting

**Migrations.** Fourteen new tables and eight column additions. Every tenant-scoped table gets
`branch_id` + the `BelongsToBranch` trait. The `employee_type` backfill (W1) is the only data migration
that needs manual review afterwards — it prints its counts and is reversible.

**Permissions.** Add the five new permissions in `DemoSeeder::seedPermissions()` and grant them in the
same `$grants` map. `Accountant` gets `payroll.manage`; `Exam Controller` gets `questions.manage`.

**Tests.** Each workstream ships feature tests in `tests/Feature/`. Two are release gates rather than
ordinary coverage: **portal isolation** (W9) and **payment webhook idempotency** (W6.2). Result
correctness for W3.4 needs a hand-calculated fixture, per roadmap risk **K1**.

**Seeders.** `DatabaseSeeder` chains new seeders for payroll, question bank and Bangladesh holidays so
`migrate:fresh --seed` still produces a demonstrable system.

**Docs.** On completion update `02-feature-inventory.md` (new modules), `04-database-architecture.md`
(new tables), `05-multitenancy-and-rbac.md` (new permissions + portal scope), `06-api-architecture.md`
(new endpoints), and close open questions **Q4** (portal), **Q5** (online payment) and **Q7** (term
weighting) in `10-roadmap-risks-open-questions.md`.

> **Status of this item — outstanding debt.** Q4, Q5 and Q7 are closed in doc 10. Docs 02, 04, 05 and
> 06 have *not* been updated for any phase: they remain the pre-build blueprint, and every delta from
> Phase 1 onward (payroll, question bank, campaigns, document templates, payment, portal — 21 tables
> and roughly 70 endpoints) lives only in this document. Updating one phase's worth would make those
> docs look current when they are not, so they were left whole. Reconciling them is a single deliberate
> pass, best done once Phase 8 lands.

---

## Part E — Explicitly out of scope

| Item | Reason |
|---|---|
| Subscription, plans, entitlements, invoices, metered credits | Deferred with the SaaS track |
| Phone/OTP identity, self-serve signup | Login stays as-is |
| File Drive (general storage + quota) | Skipped |
| Mobile client app | API readiness only (W13). **Decided: the Android app will be built in React Native**, as a separate codebase against the contract in `docs/openapi.json`. Nothing in this repo needs to change for it — W13 shipped bearer tokens, `mobile/bootstrap`, the device registry, conditional GETs and `?fields=` precisely so the client could be written without reshaping the backend. |
| Parity items — Students, Daily marking, Grading scales, Seat plan, Fee plans, Collection | Already at parity |
| Physical split of `employees` into two tables | Structural change; see A3 |
