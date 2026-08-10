# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

A ground-up rebuild of "Safe Eduman," a multi-branch school/college ERP for the Bangladeshi education
system, currently a legacy Laravel+Livewire+AdminLTE app. This repo is the new stack: **Laravel 13 API +
React 19 SPA (TypeScript) + Tailwind v4 + MySQL**, built as a modular monolith. The legacy app was
reverse-engineered via an authenticated crawler (`analysis-crawler/crawl-output/`) and the findings /
architecture decisions are written up in `docs/01` through `docs/10` (see `docs/README.md` for the
index) — read the relevant doc before touching a module you don't already understand, since the "why"
behind schema and API shape choices lives there, not in code comments.

The original build roadmap (`docs/10-roadmap-risks-open-questions.md`) is **complete** through
Comms/Credentials/CMS. Since then the app was measured against a competitor (`docs/12`) and the
resulting gap list, `docs/13-improvement-plan.md`, has **also shipped in full** — payroll, the
Teacher/Staff split, the exam wizard and weighted contribution, year rollover, the admissions
selection engine, cashbook, campaigns, question bank, online payment, the guardian portal, the AI
assistant, and mobile API readiness. `docs/13` is the best map of what exists and why; read the
workstream note there before changing one of those modules. Routes not yet built still render as
`Placeholder` stubs in `router.tsx`.

## Commands

```bash
# Full dev environment (Laravel server + queue listener + log tailer + Vite), one command:
composer run dev

# Backend only
php artisan serve

# Frontend only
npm run dev
npm run build

# Tests (whole suite, sqlite :memory: — see phpunit.xml)
composer run test
php artisan test

# Single test file / filter
php artisan test --filter=BranchScopingTest
php artisan test tests/Feature/ClassConfigTest.php

# Lint/format PHP
vendor/bin/pint

# DB
php artisan migrate
php artisan migrate:fresh --seed   # DatabaseSeeder chains Organization/Branch, Academic, Student, HR, Routine/Attendance, Exam seeders
```

There is no `test`/`lint` script in `package.json`, but Vitest is installed and there are frontend
tests — run them with `npx vitest run`. Use `npx tsc --noEmit` for type errors.

The API contract is generated, not hand-written: `php artisan api:contract` rewrites
`docs/openapi.json` and `decentedu.postman_collection.json` from the registered routes (example
request bodies already in the collection are preserved). Run it after adding or moving routes.

## Backend architecture

- **Feature-first organization**, not layer-first: controllers under `app/Http/Controllers/Api/<Module>/`
  (Academic, Students, Hr, Routines, Attendance, Examinations) and models under `app/Models/<Module>/`.
  A handful of setup-style resources (academic years, classes, shifts, sections, groups, categories,
  subjects, designations, hr-sections, exams, short-codes) are served through one generic
  `{Module}\SetupController` behind a `{resource}` route parameter constrained to a slug whitelist — see
  `routes/api.php` — rather than one controller per trivial CRUD resource. Add new trivial lookup tables
  to that whitelist instead of writing a new controller.
- **Multi-branch tenancy is row-level, single-DB**: every tenant-scoped model uses the
  `App\Models\Concerns\BelongsToBranch` trait, which adds a global `branch_id` scope and auto-stamps
  `branch_id` on create from `App\Support\BranchContext`. `BranchContext` is a per-request singleton set
  once by the `branch` middleware (`App\Http\Middleware\EnsureBranchContext`, aliased in
  `bootstrap/app.php`), which resolves the active branch from the session (falling back to the user's
  default branch) and also sets it as the Spatie permissions "team id." All authenticated `v1` routes run
  behind `auth:sanctum` + `branch` (see the route group in `routes/api.php`).
  - Cross-branch/reporting queries must opt out explicitly: `Model::withoutGlobalScope('branch')` or the
    `withoutBranchScope()` local scope.
  - Mutations that write `branch_id` should call `BranchContext::idOrFail()` (aborts 409 if no branch is
    active) rather than trusting client input.
- **RBAC**: `spatie/laravel-permission` with branch-scoped roles via the "teams" feature (team id = active
  branch id, wired in `EnsureBranchContext`). See `docs/05-multitenancy-and-rbac.md`.
- **Auth**: Sanctum SPA cookie sessions (not tokens) — `csrf-cookie` then `auth/login`; see
  `resources/js/lib/api.ts` for the client side (`withCredentials`, `withXSRFToken`). Mobile clients
  swap the cookie for a bearer token at `auth/token`; same credentials, same lockout.
  - **Two populations, two tables, two guards.** Staff are `users` on the `web` guard and sign in
    with an email. Students and guardians are `portal_users` on the `portal` guard and sign in with
    a `username` (most have no email), one table for both told apart by `type`. Both arrive through
    the same `auth/login` — `App\Support\Auth\Credentials` decides which table a typed credential
    belongs to, and is the only place that decision is made. `EnsureStaffAccess` (alias `staff`)
    refuses anything that is not a `User`; `EnsurePortalScope` (alias `portal`) refuses anything
    that is not a `PortalUser` and resolves which student it may read from `portal_accounts`.
    Isolation is therefore structural, not a permission an endpoint must remember to check — see
    the W9 note in `docs/13` for why it was changed. Anything a portal login may touch must handle
    both classes (`avatar`, device tokens, profile updates); anything staff-only needs `staff`.
- **API envelope**: every endpoint responds through `App\Support\ApiResponse::success()/error()`, giving a
  consistent `{ success, message, data, meta }` / `{ success:false, message, error_code, errors }` shape.
  Use it rather than raw `response()->json()`.
- **Result processing / reports** (marksheet, tabulation, merit/fail lists, admit cards) live in
  `Examinations\ResultController` / `AdmitController` — these are the highest-complexity module
  (`docs/06-api-architecture.md`, `docs/08-security-performance-reporting.md`) and are meant to be
  queue-backed for anything bulk; check for a `Job` before adding a synchronous heavy loop.

## Frontend architecture

- Entry is `resources/js/main.tsx`; routes are centralized in `resources/js/app/router.tsx` using
  `createBrowserRouter`. Every real page is wrapped via the `page()` helper (`ProtectedRoute` +
  `DashboardLayout`); unbuilt routes use `stub()` → `features/misc/Placeholder` labeled with its phase.
  When building a new module's UI, add its route here rather than leaving it orphaned.
- **Create/edit records on their own routed page, not in a modal.** The established pattern is a
  `<Module>FormPage` component mounted at `/<module>/new` and `/<module>/:id/edit` (see
  `students/StudentFormPage`, `admissions/ApplicationFormPage`, `cms/PageFormPage`, `cms/PostFormPage`);
  the list panel navigates to it with `useNavigate()` and the form navigates back on save/cancel.
  Reserve modals (`components/Modal`) for lightweight confirmations and small single-purpose dialogs.
  When a list panel is a tab inside a hub page (e.g. `CmsPage`), keep the active tab in a `?tab=` search
  param so the form page can return the user to the tab they came from.
- Feature-first layout under `resources/js/features/<module>/` (auth, dashboard, academic, students, hr,
  routines, attendance, examinations) — one folder per backend module, mirroring the API side.
- Path alias `@/*` → `resources/js/*` (configured in both `vite.config.js` and `tsconfig.json`).
- Shared HTTP client is the single axios instance in `resources/js/lib/api.ts` (cookie-based session,
  XSRF header) plus `toApiError()` to normalize failures into the `{ message, error_code?, errors? }`
  shape — use these instead of instantiating axios elsewhere.
- Server state via **TanStack Query**; forms are expected to use React Hook Form + Zod per
  `docs/07-frontend-system-design.md` (schema-driven, matching API validation rules).

## Working with the legacy analysis

`analysis-crawler/` holds the read-only crawl of the production legacy app (`crawl-output/`: page
manifest, rendered HTML, screenshots, network logs, field reports) that grounds every "confirmed" claim
in the `docs/` blueprint. Treat it as historical reference/evidence, not as code to run or modify.