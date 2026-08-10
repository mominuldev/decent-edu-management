<?php

use App\Http\Controllers\Api\Academic\CalendarController;
use App\Http\Controllers\Api\Academic\ClassConfigController;
use App\Http\Controllers\Api\Academic\SetupController;
use App\Http\Controllers\Api\Accounting\AccountingReportController;
use App\Http\Controllers\Api\Accounting\CashbookController;
use App\Http\Controllers\Api\Accounting\LedgerAccountController;
use App\Http\Controllers\Api\Accounting\VoucherController;
use App\Http\Controllers\Api\Admissions\AdmissionYearController;
use App\Http\Controllers\Api\Admissions\ApplicationController;
use App\Http\Controllers\Api\Admissions\QuotaController;
use App\Http\Controllers\Api\Admissions\SelectionController;
use App\Http\Controllers\Api\Ai\AssistantController;
use App\Http\Controllers\Api\Assignments\AssignmentController;
use App\Http\Controllers\Api\Attendance\DeviceController;
use App\Http\Controllers\Api\Attendance\DeviceMapController;
use App\Http\Controllers\Api\Attendance\EmployeeAttendanceController;
use App\Http\Controllers\Api\Attendance\HolidayController;
use App\Http\Controllers\Api\Attendance\LeaveRequestController;
use App\Http\Controllers\Api\Attendance\PunchController;
use App\Http\Controllers\Api\Attendance\StudentAttendanceController;
use App\Http\Controllers\Api\Attendance\TimeConfigController;
use App\Http\Controllers\Api\Audit\AuditLogController;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\BranchController;
use App\Http\Controllers\Api\Cms\AssetController;
use App\Http\Controllers\Api\Cms\EventController;
use App\Http\Controllers\Api\Cms\GalleryController;
use App\Http\Controllers\Api\Cms\MediaFolderController;
use App\Http\Controllers\Api\Cms\MenuController;
use App\Http\Controllers\Api\Cms\NoticeController;
use App\Http\Controllers\Api\Cms\PageController;
use App\Http\Controllers\Api\Cms\PostController;
use App\Http\Controllers\Api\Cms\Public\EventController as PublicEventController;
use App\Http\Controllers\Api\Cms\Public\MenuController as PublicMenuController;
use App\Http\Controllers\Api\Cms\Public\NoticeController as PublicNoticeController;
use App\Http\Controllers\Api\Cms\Public\PageController as PublicPageController;
use App\Http\Controllers\Api\Cms\Public\PostController as PublicPostController;
use App\Http\Controllers\Api\Cms\Public\PublicResultController;
use App\Http\Controllers\Api\Cms\Public\SiteSettingController as PublicSiteSettingController;
use App\Http\Controllers\Api\Cms\Public\TermController as PublicTermController;
use App\Http\Controllers\Api\Cms\RedirectController;
use App\Http\Controllers\Api\Cms\SiteSettingController;
use App\Http\Controllers\Api\Cms\TaxonomyController;
use App\Http\Controllers\Api\Cms\TermController;
use App\Http\Controllers\Api\Credentials\CertificateController;
use App\Http\Controllers\Api\Credentials\IdCardController;
use App\Http\Controllers\Api\Credentials\IdCardTemplateController;
use App\Http\Controllers\Api\Credentials\TestimonialController;
use App\Http\Controllers\Api\Credentials\TransferCertificateController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\Examinations\AdmitController;
use App\Http\Controllers\Api\Examinations\AdmitInstructionController;
use App\Http\Controllers\Api\Examinations\ClassTeacherConfigController;
use App\Http\Controllers\Api\Examinations\ContributionController;
use App\Http\Controllers\Api\Examinations\ExamConfigController;
use App\Http\Controllers\Api\Examinations\ExamRoutineController;
use App\Http\Controllers\Api\Examinations\ExamWizardController;
use App\Http\Controllers\Api\Examinations\FourthSubjectController;
use App\Http\Controllers\Api\Examinations\GradeController;
use App\Http\Controllers\Api\Examinations\MarkConfigController;
use App\Http\Controllers\Api\Examinations\MarksController;
use App\Http\Controllers\Api\Examinations\ResultController;
use App\Http\Controllers\Api\Examinations\SetupController as ExaminationsSetupController;
use App\Http\Controllers\Api\Examinations\SignatureController;
use App\Http\Controllers\Api\Fees\FeeCollectionController;
use App\Http\Controllers\Api\Fees\FeeConfigController;
use App\Http\Controllers\Api\Fees\FeeReportController;
use App\Http\Controllers\Api\Fees\FeeTimeConfigController;
use App\Http\Controllers\Api\Fees\FeeWaiverConfigController;
use App\Http\Controllers\Api\Fees\SetupController as FeesSetupController;
use App\Http\Controllers\Api\Hr\EmployeeController;
use App\Http\Controllers\Api\Hr\SetupController as HrSetupController;
use App\Http\Controllers\Api\Hr\StaffController;
use App\Http\Controllers\Api\Hr\TeacherController;
use App\Http\Controllers\Api\Imports\ImportBatchController;
use App\Http\Controllers\Api\Messaging\CampaignController;
use App\Http\Controllers\Api\Messaging\ContactController;
use App\Http\Controllers\Api\Messaging\SendController;
use App\Http\Controllers\Api\Messaging\TemplateController;
use App\Http\Controllers\Api\Mobile\BootstrapController;
use App\Http\Controllers\Api\Mobile\DeviceTokenController;
use App\Http\Controllers\Api\Mobile\TokenController;
use App\Http\Controllers\Api\Payments\PaymentCallbackController;
use App\Http\Controllers\Api\Payments\PaymentGatewayConfigController;
use App\Http\Controllers\Api\Payments\PaymentIntentController;
use App\Http\Controllers\Api\Payroll\PayrollAdjustmentController;
use App\Http\Controllers\Api\Payroll\PayrollRunController;
use App\Http\Controllers\Api\Portal\AssignmentController as PortalAssignmentController;
use App\Http\Controllers\Api\Portal\AttendanceController as PortalAttendanceController;
use App\Http\Controllers\Api\Portal\FeeController as PortalFeeController;
use App\Http\Controllers\Api\Portal\LeaveRequestController as PortalLeaveRequestController;
use App\Http\Controllers\Api\Portal\NoticeController as PortalNoticeController;
use App\Http\Controllers\Api\Portal\PortalAccountController;
use App\Http\Controllers\Api\Portal\ProfileController as PortalProfileController;
use App\Http\Controllers\Api\Portal\ResultController as PortalResultController;
use App\Http\Controllers\Api\Portal\RoutineController as PortalRoutineController;
use App\Http\Controllers\Api\QuestionBank\QuestionController;
use App\Http\Controllers\Api\QuestionBank\QuestionPaperController;
use App\Http\Controllers\Api\Reporting\DocumentTemplateController;
use App\Http\Controllers\Api\Reporting\ReportController;
use App\Http\Controllers\Api\Routines\ClassRoutineController;
use App\Http\Controllers\Api\Routines\PeriodController;
use App\Http\Controllers\Api\SearchController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\Students\StudentController;
use App\Http\Controllers\Api\Teacher\MeController as TeacherMeController;
use App\Http\Controllers\Api\Users\RoleController;
use App\Http\Controllers\Api\Users\UserController;
use App\Support\Reporting\ReportRegistry;
use Illuminate\Support\Facades\Route;

// Slugs handled by the generic setup controller.
$setupSlugs = 'academic-years|classes|shifts|sections|groups|categories|subjects';

Route::prefix('v1')->group(function () use ($setupSlugs) {
    // Public
    Route::post('auth/login', [AuthController::class, 'login']);
    Route::post('auth/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('auth/reset-password', [AuthController::class, 'resetPassword']);

    // Rendered public site (Next.js frontend). Unauthenticated, read-only, serving the
    // published CMS content of the single branch pinned in config('cms.public_branch_id').
    // Reuses the same Public\* controllers as the in-app authenticated preview endpoints;
    // the only difference is how the branch is resolved (config vs. session). The
    // pages/{path} wildcard is last so it can't swallow the sibling collection routes.
    Route::prefix('site')->middleware('public-branch')->group(function () {
        Route::get('settings', [PublicSiteSettingController::class, 'show']);
        Route::get('pages', [PublicPageController::class, 'index']);
        Route::get('posts', [PublicPostController::class, 'index']);
        Route::get('posts/{slug}', [PublicPostController::class, 'show']);
        Route::get('taxonomies/{taxonomy}/terms', [PublicTermController::class, 'index']);
        Route::get('terms/{taxonomy}/{slug}', [PublicTermController::class, 'show']);
        Route::get('notices', [PublicNoticeController::class, 'index']);
        Route::get('notices/{slug}', [PublicNoticeController::class, 'show']);
        Route::get('events', [PublicEventController::class, 'index']);
        Route::get('events/{slug}', [PublicEventController::class, 'show']);
        Route::get('menus/{key}', [PublicMenuController::class, 'show']);

        // Public media files (teacher photos, logos, etc.)
        Route::get('media/{id}/file', [AssetController::class, 'servePublic'])->whereNumber('id');

        // Public result lookup (unauthenticated, rate-limited)
        Route::prefix('results')->middleware('throttle:60,1')->group(function () {
            Route::get('options', [PublicResultController::class, 'options']);
            Route::get('stats', [PublicResultController::class, 'stats']);
            Route::get('grading-scale', [PublicResultController::class, 'gradingScale']);
            Route::post('search', [PublicResultController::class, 'search']);
            Route::post('marksheet/pdf', [PublicResultController::class, 'downloadPdf']);
        });

        Route::get('pages/{path}', [PublicPageController::class, 'show'])->where('path', '.*');
    });

    // Payment provider callbacks. Necessarily public: bKash and Nagad arrive as a browser
    // redirect and SSLCommerz also as a server-to-server IPN, none of them carrying our session.
    // Authenticity is proved per-provider inside the adapter (a signed field, or a second
    // authenticated call back to the provider) — never assumed from the request reaching us.
    Route::prefix('payments')->middleware('throttle:payment-callback')->group(function () {
        Route::match(['get', 'post'], 'callback/{provider}', [PaymentCallbackController::class, 'handle'])
            ->name('payments.callback');
        // Lets the payer's own return screen show an outcome without logging in.
        Route::get('status/{reference}', [PaymentCallbackController::class, 'status']);
    });

    // Bearer-token issue. A second transport for the same credentials, for
    // clients with no cookie jar — not a second way to sign in (plan A2).
    Route::post('auth/token', [TokenController::class, 'store']);

    // Authenticated (Sanctum SPA cookie session) + a still-enabled account + active-branch context.
    // `active` sits before `branch` so a disabled account is refused before any branch resolution
    // or permission lookup happens on its behalf.
    Route::middleware(['auth:sanctum', 'active', 'branch'])->group(function () use ($setupSlugs) {
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::post('auth/change-password', [AuthController::class, 'changePassword']);
        // Staff only: the `sessions` table keys on the default guard's id, so a portal login asking
        // for "its" sessions would be handed those of the member of staff sharing its id.
        Route::get('auth/sessions', [AuthController::class, 'sessions'])->middleware('staff');
        Route::delete('auth/sessions/{id}', [AuthController::class, 'revokeSession'])->middleware('staff');
        Route::post('branch/switch', [BranchController::class, 'switch']);

        // ---- Mobile client surface ------------------------------------------
        // Everything a client needs to start, plus its own session management.
        // Reachable by cookie too — the SPA and a phone are the same API.
        Route::get('mobile/bootstrap', [BootstrapController::class, 'show'])->middleware('etag');
        Route::get('auth/tokens', [TokenController::class, 'index']);
        Route::delete('auth/token', [TokenController::class, 'destroy']);
        Route::delete('auth/tokens/{id}', [TokenController::class, 'revoke'])->whereNumber('id');

        Route::get('mobile/devices', [DeviceTokenController::class, 'index']);
        Route::post('mobile/devices', [DeviceTokenController::class, 'store']);
        Route::delete('mobile/devices', [DeviceTokenController::class, 'destroy']);

        Route::prefix('settings')->group(function () {
            Route::match(['put', 'patch'], 'profile', [SettingsController::class, 'updateProfile']);
        });

        Route::prefix('settings')->middleware('staff')->group(function () {
            Route::get('branch', [SettingsController::class, 'getBranchSettings']);
            Route::match(['put', 'patch'], 'branch', [SettingsController::class, 'updateBranchSettings']);
            Route::get('system', [SettingsController::class, 'getSystemSettings']);
            // Branch management (org-level)
            Route::get('branches', [SettingsController::class, 'listBranches']);
            Route::post('branches', [SettingsController::class, 'createBranch']);
            Route::match(['put', 'patch'], 'branches/{id}', [SettingsController::class, 'updateBranch'])->whereNumber('id');
            Route::delete('branches/{id}', [SettingsController::class, 'deleteBranch'])->whereNumber('id');
        });

        // ---- Users & Roles -----------------------------------------------------
        // GET routes stay open to any authenticated user (the SPA needs role/permission
        // names to render its own nav); only mutations require users.manage.
        Route::prefix('users')->middleware('staff')->group(function () {
            Route::get('/', [UserController::class, 'index']);
            Route::get('{id}', [UserController::class, 'show'])->whereNumber('id');
            Route::middleware('permission:users.manage')->group(function () {
                Route::post('/', [UserController::class, 'store']);
                Route::match(['put', 'patch'], '{id}', [UserController::class, 'update'])->whereNumber('id');
                Route::post('{id}/deactivate', [UserController::class, 'deactivate'])->whereNumber('id');
                Route::post('{id}/force-reset', [UserController::class, 'forceReset'])->whereNumber('id');
            });
        });

        Route::prefix('roles')->middleware('staff')->group(function () {
            Route::get('/', [RoleController::class, 'index']);
            Route::get('permissions', [RoleController::class, 'permissions']);
            Route::match(['put', 'patch'], '{id}/permissions', [RoleController::class, 'updatePermissions'])
                ->whereNumber('id')->middleware('permission:users.manage');
        });

        Route::get('audit-logs', [AuditLogController::class, 'index'])->middleware('permission:audit.view');

        // Jump-to search across students, employees and receipts. Rate-limited because it runs
        // several LIKE queries per keystroke-debounced call; results are filtered by what the
        // caller may read, so the surface is the union of their own permissions and nothing more.
        Route::get('search', [SearchController::class, 'index'])
            ->middleware(['staff', 'throttle:60,1']);

        // ---- My own work (teacher / staff self-service) ---------------------------
        // Every route resolves the employee from the session and takes no employee id, the same
        // shape as the portal: there is no parameter here that could widen what it returns. Gated
        // on `staff` alone — holding an employment record is the qualification, and a member of
        // staff seeing their own timetable needs no module permission.
        Route::prefix('me')->middleware('staff')->group(function () {
            Route::get('profile', [TeacherMeController::class, 'profile']);
            Route::get('routine', [TeacherMeController::class, 'routine']);
            Route::get('classes', [TeacherMeController::class, 'classes']);
            Route::get('attendance/pending', [TeacherMeController::class, 'pendingAttendance']);
            Route::get('mark-entry', [TeacherMeController::class, 'markEntry']);
        });

        // Queued bulk imports: dispatch from the module's own endpoint (students/bulk-register,
        // hr/{teachers,staff}/import), then poll here. Staff-only and branch-scoped; the batch
        // itself carries no permission of its own because it is worthless without the id returned
        // by the gated endpoint that created it.
        Route::prefix('imports')->middleware('staff')->group(function () {
            Route::get('{id}', [ImportBatchController::class, 'show'])->whereNumber('id');
            Route::get('{id}/errors', [ImportBatchController::class, 'errors'])->whereNumber('id');
        });

        Route::get('dashboard', [DashboardController::class, 'index'])->middleware('staff');

        // ---- Academic module -------------------------------------------------
        Route::prefix('academic')->middleware('permission:academic.manage')->group(function () use ($setupSlugs) {
            // Class Config (Class × Shift × Section)
            Route::get('class-configs/options', [ClassConfigController::class, 'options']);
            Route::get('class-configs', [ClassConfigController::class, 'index']);
            Route::post('class-configs', [ClassConfigController::class, 'store']);
            Route::match(['put', 'patch'], 'class-configs/{id}', [ClassConfigController::class, 'update'])->whereNumber('id');
            Route::delete('class-configs/{id}', [ClassConfigController::class, 'destroy'])->whereNumber('id');

            // One feed merging holidays, exam dates and CMS events for a date range.
            Route::get('calendar', [CalendarController::class, 'index']);

            // Uniform setup resources. `reorder` is registered before the {id} routes; it can't
            // collide with them anyway since those are constrained to numeric ids.
            Route::match(['put', 'patch'], '{resource}/reorder', [SetupController::class, 'reorder'])->where('resource', $setupSlugs);
            Route::get('{resource}', [SetupController::class, 'index'])->where('resource', $setupSlugs);
            Route::post('{resource}', [SetupController::class, 'store'])->where('resource', $setupSlugs);
            Route::get('{resource}/{id}', [SetupController::class, 'show'])->where('resource', $setupSlugs)->whereNumber('id');
            Route::match(['put', 'patch'], '{resource}/{id}', [SetupController::class, 'update'])->where('resource', $setupSlugs)->whereNumber('id');
            Route::delete('{resource}/{id}', [SetupController::class, 'destroy'])->where('resource', $setupSlugs)->whereNumber('id');
        });

        // ---- Students module -------------------------------------------------
        Route::prefix('students')->middleware('permission:students.manage')->group(function () {
            Route::get('/', [StudentController::class, 'index'])->middleware('etag');
            Route::post('/', [StudentController::class, 'store']);
            Route::post('bulk-register', [StudentController::class, 'bulkRegister'])->middleware('throttle:bulk-import');
            // Year rollover. Preview first — it names who moves, who graduates and who is
            // blocked, before anything is written.
            Route::post('migrate/preview', [StudentController::class, 'migratePreview']);
            Route::post('migrate', [StudentController::class, 'migrate']);
            Route::get('{id}', [StudentController::class, 'show'])->whereNumber('id');
            Route::match(['put', 'patch'], '{id}', [StudentController::class, 'update'])->whereNumber('id');
            Route::delete('{id}', [StudentController::class, 'destroy'])->whereNumber('id');
        });

        // ---- Admissions module -----------------------------------------------
        // Online admission pipeline: drives (years) + seat quotas + applications, ending in
        // applicant → student conversion (docs/02 §Admission).
        Route::prefix('admissions')->middleware('permission:admissions.manage')->group(function () {
            // Setup: admission years (drives) and seat quotas.
            Route::get('years', [AdmissionYearController::class, 'index']);
            Route::post('years', [AdmissionYearController::class, 'store']);
            Route::match(['put', 'patch'], 'years/{id}', [AdmissionYearController::class, 'update'])->whereNumber('id');
            Route::delete('years/{id}', [AdmissionYearController::class, 'destroy'])->whereNumber('id');

            Route::get('quotas', [QuotaController::class, 'index']);
            Route::post('quotas', [QuotaController::class, 'store']);
            Route::match(['put', 'patch'], 'quotas/{id}', [QuotaController::class, 'update'])->whereNumber('id');
            Route::delete('quotas/{id}', [QuotaController::class, 'destroy'])->whereNumber('id');

            // Entrance papers, applicant marks, and running the ranking.
            Route::get('exam-papers', [SelectionController::class, 'papers']);
            Route::post('exam-papers', [SelectionController::class, 'savePapers']);
            Route::post('application-marks', [SelectionController::class, 'saveMarks']);
            Route::post('years/{id}/select', [SelectionController::class, 'run'])->whereNumber('id');
            Route::get('years/{id}/merit-list', [SelectionController::class, 'meritList'])->whereNumber('id');

            // Applications + pipeline actions.
            Route::get('applications/stats', [ApplicationController::class, 'stats']);
            Route::get('applications', [ApplicationController::class, 'index']);
            Route::post('applications', [ApplicationController::class, 'store']);
            Route::get('applications/{id}', [ApplicationController::class, 'show'])->whereNumber('id');
            Route::match(['put', 'patch'], 'applications/{id}', [ApplicationController::class, 'update'])->whereNumber('id');
            Route::post('applications/{id}/status', [ApplicationController::class, 'updateStatus'])->whereNumber('id');
            Route::post('applications/{id}/convert', [ApplicationController::class, 'convert'])->whereNumber('id');
            Route::delete('applications/{id}', [ApplicationController::class, 'destroy'])->whereNumber('id');
        });

        // ---- HR module -------------------------------------------------------
        $hrSetupSlugs = 'designations|hr-sections';

        Route::prefix('hr')->middleware('permission:hr.manage')->group(function () use ($hrSetupSlugs) {
            // HR setup resources (designations, departments)
            Route::get('{resource}', [HrSetupController::class, 'index'])->where('resource', $hrSetupSlugs);
            Route::post('{resource}', [HrSetupController::class, 'store'])->where('resource', $hrSetupSlugs);
            Route::get('{resource}/{id}', [HrSetupController::class, 'show'])->where('resource', $hrSetupSlugs)->whereNumber('id');
            Route::match(['put', 'patch'], '{resource}/{id}', [HrSetupController::class, 'update'])->where('resource', $hrSetupSlugs)->whereNumber('id');
            Route::delete('{resource}/{id}', [HrSetupController::class, 'destroy'])->where('resource', $hrSetupSlugs)->whereNumber('id');

            // Employees
            Route::prefix('employees')->group(function () {
                Route::get('/', [EmployeeController::class, 'index']);
                Route::post('/', [EmployeeController::class, 'store']);
                Route::get('{id}', [EmployeeController::class, 'show'])->whereNumber('id');
                Route::match(['put', 'patch'], '{id}', [EmployeeController::class, 'update'])->whereNumber('id');
                Route::delete('{id}', [EmployeeController::class, 'destroy'])->whereNumber('id');
                Route::post('{id}/assign-subject', [EmployeeController::class, 'assignSubject'])->whereNumber('id');
                Route::delete('{id}/subject-assignments/{assignmentId}', [EmployeeController::class, 'removeSubject'])
                    ->whereNumber('id')
                    ->whereNumber('assignmentId');
            });

            // Teachers and Staff are the two user-facing employee resources; both write the
            // `employees` table and are separated by employee_type. The shared `employees`
            // endpoints above stay put — routines, attendance and payroll all resolve people
            // through them regardless of type.
            Route::prefix('teachers')->group(function () {
                Route::get('/', [TeacherController::class, 'index']);
                Route::post('/', [TeacherController::class, 'store']);
                Route::get('available', [TeacherController::class, 'available']);
                Route::get('import/sample', [TeacherController::class, 'importSample']);
                Route::post('import', [TeacherController::class, 'import'])->middleware('throttle:bulk-import');
                Route::get('subject/{subjectId}', [TeacherController::class, 'bySubject'])->whereNumber('subjectId');
                Route::get('class/{classConfigId}', [TeacherController::class, 'byClassConfig'])->whereNumber('classConfigId');
                Route::get('{id}', [TeacherController::class, 'show'])->whereNumber('id');
                Route::match(['put', 'patch'], '{id}', [TeacherController::class, 'update'])->whereNumber('id');
                Route::delete('{id}', [TeacherController::class, 'destroy'])->whereNumber('id');
                Route::get('{id}/classes', [TeacherController::class, 'classes'])->whereNumber('id');
            });

            Route::prefix('staff')->group(function () {
                Route::get('/', [StaffController::class, 'index']);
                Route::post('/', [StaffController::class, 'store']);
                Route::get('import/sample', [StaffController::class, 'importSample']);
                Route::post('import', [StaffController::class, 'import'])->middleware('throttle:bulk-import');
                Route::get('{id}', [StaffController::class, 'show'])->whereNumber('id');
                Route::match(['put', 'patch'], '{id}', [StaffController::class, 'update'])->whereNumber('id');
                Route::delete('{id}', [StaffController::class, 'destroy'])->whereNumber('id');
            });
        });

        // ---- Routines module --------------------------------------------------
        Route::prefix('routines')->middleware('permission:routines.manage')->group(function () {
            Route::get('periods', [PeriodController::class, 'index']);
            Route::post('periods', [PeriodController::class, 'store']);
            Route::match(['put', 'patch'], 'periods/{id}', [PeriodController::class, 'update'])->whereNumber('id');
            Route::delete('periods/{id}', [PeriodController::class, 'destroy'])->whereNumber('id');

            Route::get('class-configs/{classConfigId}/options', [ClassRoutineController::class, 'options'])->whereNumber('classConfigId');
            Route::get('class-configs/{classConfigId}', [ClassRoutineController::class, 'forClassConfig'])->whereNumber('classConfigId');
            Route::get('teachers/{employeeId}', [ClassRoutineController::class, 'forTeacher'])->whereNumber('employeeId');
            Route::post('/', [ClassRoutineController::class, 'store']);
            Route::match(['put', 'patch'], '{id}', [ClassRoutineController::class, 'update'])->whereNumber('id');
            Route::delete('{id}', [ClassRoutineController::class, 'destroy'])->whereNumber('id');
        });

        // ---- Attendance module --------------------------------------------------
        Route::prefix('attendance')->middleware('permission:attendance.manage')->group(function () {
            Route::get('holidays', [HolidayController::class, 'index']);
            Route::post('holidays', [HolidayController::class, 'store']);
            Route::match(['put', 'patch'], 'holidays/{id}', [HolidayController::class, 'update'])->whereNumber('id');
            Route::delete('holidays/{id}', [HolidayController::class, 'destroy'])->whereNumber('id');

            Route::get('devices', [DeviceController::class, 'index']);
            Route::post('devices', [DeviceController::class, 'store']);
            Route::match(['put', 'patch'], 'devices/{id}', [DeviceController::class, 'update'])->whereNumber('id');
            Route::delete('devices/{id}', [DeviceController::class, 'destroy'])->whereNumber('id');

            Route::get('device-maps', [DeviceMapController::class, 'index']);
            Route::post('device-maps', [DeviceMapController::class, 'store']);
            Route::delete('device-maps/{id}', [DeviceMapController::class, 'destroy'])->whereNumber('id');

            Route::get('time-configs', [TimeConfigController::class, 'index']);
            Route::post('time-configs', [TimeConfigController::class, 'store']);
            Route::match(['put', 'patch'], 'time-configs/{id}', [TimeConfigController::class, 'update'])->whereNumber('id');
            Route::delete('time-configs/{id}', [TimeConfigController::class, 'destroy'])->whereNumber('id');

            // Leave requests raised in the portal, decided here. The class-teacher rule is the
            // same one that governs taking the register.
            Route::get('leave-requests', [LeaveRequestController::class, 'index']);
            Route::post('leave-requests/{id}/decide', [LeaveRequestController::class, 'decide'])->whereNumber('id');

            Route::post('punches', [PunchController::class, 'store']);
            Route::post('punches/process', [PunchController::class, 'process']);

            Route::prefix('students')->group(function () {
                Route::get('/', [StudentAttendanceController::class, 'index']);
                Route::post('take', [StudentAttendanceController::class, 'take']);
                Route::get('report', [StudentAttendanceController::class, 'report']);
                Route::match(['put', 'patch'], '{id}', [StudentAttendanceController::class, 'update'])->whereNumber('id');
            });

            Route::prefix('employees')->group(function () {
                Route::get('/', [EmployeeAttendanceController::class, 'index']);
                Route::post('take', [EmployeeAttendanceController::class, 'take']);
                Route::get('report', [EmployeeAttendanceController::class, 'report']);
                Route::match(['put', 'patch'], '{id}', [EmployeeAttendanceController::class, 'update'])->whereNumber('id');
            });
        });

        // ---- Examinations module --------------------------------------------
        $examSetupSlugs = 'exams|short-codes';

        Route::prefix('examinations')->middleware('permission:examinations.manage')->group(function () use ($examSetupSlugs) {
            // Setup: exams, short-codes (uniform), grades (per-class scale)
            Route::get('{resource}', [ExaminationsSetupController::class, 'index'])->where('resource', $examSetupSlugs);
            Route::post('{resource}', [ExaminationsSetupController::class, 'store'])->where('resource', $examSetupSlugs);
            Route::get('{resource}/{id}', [ExaminationsSetupController::class, 'show'])->where('resource', $examSetupSlugs)->whereNumber('id');
            Route::match(['put', 'patch'], '{resource}/{id}', [ExaminationsSetupController::class, 'update'])->where('resource', $examSetupSlugs)->whereNumber('id');
            Route::delete('{resource}/{id}', [ExaminationsSetupController::class, 'destroy'])->where('resource', $examSetupSlugs)->whereNumber('id');

            Route::get('grades', [GradeController::class, 'index']);
            Route::post('grades', [GradeController::class, 'store'])->middleware('permission:examinations.configure');
            Route::match(['put', 'patch'], 'grades/{id}', [GradeController::class, 'update'])->whereNumber('id')->middleware('permission:examinations.configure');
            Route::delete('grades/{id}', [GradeController::class, 'destroy'])->whereNumber('id')->middleware('permission:examinations.configure');

            // Config
            Route::get('exam-configs', [ExamConfigController::class, 'index']);
            Route::post('exam-configs', [ExamConfigController::class, 'store']);
            Route::match(['put', 'patch'], 'exam-configs/{id}', [ExamConfigController::class, 'update'])->whereNumber('id');
            Route::delete('exam-configs/{id}', [ExamConfigController::class, 'destroy'])->whereNumber('id');

            Route::get('mark-configs/options', [MarkConfigController::class, 'options']);
            Route::get('mark-configs', [MarkConfigController::class, 'index']);
            Route::post('mark-configs', [MarkConfigController::class, 'save'])->middleware('permission:examinations.configure');
            Route::post('mark-configs/bulk-update', [MarkConfigController::class, 'bulkUpdate'])->middleware('permission:examinations.configure');
            Route::delete('mark-configs/{id}', [MarkConfigController::class, 'destroy'])->whereNumber('id');

            // One-step exam setup: exam + components across many classes, with an optional
            // exam fee and an optional attendance-derived component.
            Route::post('exams/wizard/preview', [ExamWizardController::class, 'preview']);
            Route::post('exams/wizard', [ExamWizardController::class, 'store']);
            Route::post('attendance-marks/compute', [ExamWizardController::class, 'computeAttendance']);

            // How earlier exams are weighted into a combined one (docs/10 open question #7).
            Route::get('contribution', [ContributionController::class, 'index']);
            Route::post('contribution', [ContributionController::class, 'save'])->middleware('permission:examinations.configure');

            Route::get('fourth-subjects', [FourthSubjectController::class, 'index']);
            Route::post('fourth-subjects', [FourthSubjectController::class, 'save']);

            Route::get('class-teacher-configs', [ClassTeacherConfigController::class, 'index']);
            Route::post('class-teacher-configs', [ClassTeacherConfigController::class, 'store']);
            Route::delete('class-teacher-configs/{id}', [ClassTeacherConfigController::class, 'destroy'])->whereNumber('id');

            Route::get('signatures', [SignatureController::class, 'index']);
            Route::post('signatures', [SignatureController::class, 'store']);
            Route::match(['put', 'patch'], 'signatures/{id}', [SignatureController::class, 'update'])->whereNumber('id');
            Route::delete('signatures/{id}', [SignatureController::class, 'destroy'])->whereNumber('id');

            Route::get('admit-instructions', [AdmitInstructionController::class, 'show']);
            Route::match(['put', 'patch'], 'admit-instructions', [AdmitInstructionController::class, 'update']);

            // Exam routine
            Route::get('exam-routine/options', [ExamRoutineController::class, 'options']);
            Route::get('exam-routine', [ExamRoutineController::class, 'index']);
            Route::post('exam-routine', [ExamRoutineController::class, 'store']);
            Route::match(['put', 'patch'], 'exam-routine/{id}', [ExamRoutineController::class, 'update'])->whereNumber('id');
            Route::delete('exam-routine/{id}', [ExamRoutineController::class, 'destroy'])->whereNumber('id');

            // Marks input
            Route::get('marks/grid', [MarksController::class, 'grid']);
            Route::post('marks', [MarksController::class, 'save']);

            // Result processing
            Route::post('results/general-process', [ResultController::class, 'generalProcess']);
            Route::post('results/final-process', [ResultController::class, 'finalProcess']);
            Route::post('results/merit-process', [ResultController::class, 'meritProcess']);

            // Reports
            Route::get('results/marksheet', [ResultController::class, 'marksheet']);
            Route::get('results/tabulation-sheet', [ResultController::class, 'tabulationSheet']);
            Route::get('results/merit-list', [ResultController::class, 'meritList']);
            Route::get('results/fail-list', [ResultController::class, 'failList']);

            // Admit
            Route::get('admit/card', [AdmitController::class, 'admitCard']);
            Route::post('admit/seat-plan', [AdmitController::class, 'seatPlan']);
            Route::get('admit/attendance-sheet', [AdmitController::class, 'attendanceSheet']);
        });

        // ---- Fees module ------------------------------------------------------
        $feeSetupSlugs = 'heads|sub-heads|waivers';

        Route::prefix('fees')->middleware('permission:fees.manage')->group(function () use ($feeSetupSlugs) {
            // Setup, structure, due dates and waiver assignment are `fees.configure`: they change
            // the rules the counter works under. Collecting a payment is `fees.manage`. This is
            // the whole point of the split — the clerk who takes cash and the bursar who sets fee
            // policy were previously the same grant.
            // Setup: heads, sub-heads, waivers (uniform)
            Route::get('{resource}', [FeesSetupController::class, 'index'])->where('resource', $feeSetupSlugs);
            Route::post('{resource}', [FeesSetupController::class, 'store'])->where('resource', $feeSetupSlugs)->middleware('permission:fees.configure');
            Route::get('{resource}/{id}', [FeesSetupController::class, 'show'])->where('resource', $feeSetupSlugs)->whereNumber('id');
            Route::match(['put', 'patch'], '{resource}/{id}', [FeesSetupController::class, 'update'])->where('resource', $feeSetupSlugs)->whereNumber('id')->middleware('permission:fees.configure');
            Route::delete('{resource}/{id}', [FeesSetupController::class, 'destroy'])->where('resource', $feeSetupSlugs)->whereNumber('id')->middleware('permission:fees.configure');

            // Fee structure (payable amount per class_config x sub_head x academic_year)
            Route::get('configs', [FeeConfigController::class, 'index']);
            Route::post('configs', [FeeConfigController::class, 'save'])->middleware('permission:fees.configure');
            Route::post('configs/assess', [FeeConfigController::class, 'assess']);

            // Due date + flat fine per sub_head x academic_year
            Route::get('time-configs', [FeeTimeConfigController::class, 'index']);
            Route::post('time-configs', [FeeTimeConfigController::class, 'save'])->middleware('permission:fees.configure');

            // Per-student waiver assignment
            Route::get('waiver-configs', [FeeWaiverConfigController::class, 'index']);
            Route::post('waiver-configs', [FeeWaiverConfigController::class, 'store'])->middleware('permission:fees.configure');
            Route::delete('waiver-configs/{id}', [FeeWaiverConfigController::class, 'destroy'])->whereNumber('id')->middleware('permission:fees.configure');

            // Dues + collection (receipts)
            Route::get('students/{student}/dues', [FeeCollectionController::class, 'dues'])->whereNumber('student');
            Route::get('collections', [FeeCollectionController::class, 'index']);
            Route::post('collections', [FeeCollectionController::class, 'store']);
            Route::get('collections/{id}', [FeeCollectionController::class, 'show'])->whereNumber('id');

            // Reports
            Route::get('reports/{type}', [FeeReportController::class, 'show'])->where('type', 'daily-collection|dues-summary');
        });

        // ---- Online payment -----------------------------------------------------
        // Settlement is shared with the public callback above; these are the office-side views:
        // which providers are live, starting a payment for a payer, and the reconciliation list
        // of payments that arrived without producing a receipt.
        Route::prefix('payments')->middleware('permission:fees.manage')->group(function () {
            Route::get('gateways', [PaymentGatewayConfigController::class, 'index']);
            Route::match(['put', 'patch'], 'gateways/{provider}', [PaymentGatewayConfigController::class, 'update'])
                ->where('provider', 'bkash|nagad|sslcommerz')
                ->middleware('permission:fees.configure');

            Route::get('providers', [PaymentIntentController::class, 'providers']);
            Route::get('intents', [PaymentIntentController::class, 'index']);
            Route::post('intents', [PaymentIntentController::class, 'store']);
            Route::get('intents/{id}', [PaymentIntentController::class, 'show'])->whereNumber('id');
            Route::post('intents/{id}/resettle', [PaymentIntentController::class, 'resettle'])->whereNumber('id');
        });

        // Issuing student/guardian logins. Governed with the student record itself, since that is
        // what the login grants sight of.
        Route::prefix('portal-accounts')->middleware(['staff', 'permission:students.manage'])->group(function () {
            Route::get('/', [PortalAccountController::class, 'index']);
            Route::post('/', [PortalAccountController::class, 'store']);
            // Give an existing login another child rather than issuing a second one.
            Route::post('link', [PortalAccountController::class, 'link']);
            Route::match(['put', 'patch'], '{id}', [PortalAccountController::class, 'update'])->whereNumber('id');
            Route::post('{id}/reset-password', [PortalAccountController::class, 'resetPassword'])->whereNumber('id');
            Route::delete('{id}', [PortalAccountController::class, 'destroy'])->whereNumber('id');
        });

        // ---- Guardian / student portal -------------------------------------------
        // Read-only apart from starting a payment. `portal` admits only a `portal_users` login,
        // resolves which student it may see and publishes that to PortalContext; no controller
        // below takes a student id from the request, so there is no parameter here that can widen
        // access. The gate is the account's table, not a permission it could be granted by mistake.
        Route::prefix('portal')->middleware(['portal', 'etag'])->group(function () {
            Route::get('profile', [PortalProfileController::class, 'show']);
            Route::get('results', [PortalResultController::class, 'index']);
            Route::get('results/{examId}', [PortalResultController::class, 'show'])->whereNumber('examId');
            Route::get('attendance', [PortalAttendanceController::class, 'index']);
            Route::get('notices', [PortalNoticeController::class, 'index']);
            Route::get('routine', [PortalRoutineController::class, 'index']);
            // Branch-wide dates only (holidays, exam days, events) — nothing student-specific,
            // so the Academic feed is reused rather than duplicated.
            Route::get('calendar', [CalendarController::class, 'index']);

            Route::get('assignments', [PortalAssignmentController::class, 'index']);

            // The portal's first write that is not a payment.
            Route::get('leave-requests', [PortalLeaveRequestController::class, 'index']);
            Route::post('leave-requests', [PortalLeaveRequestController::class, 'store']);
            Route::delete('leave-requests/{id}', [PortalLeaveRequestController::class, 'destroy'])->whereNumber('id');

            Route::get('fees/dues', [PortalFeeController::class, 'dues']);
            Route::get('fees/collections', [PortalFeeController::class, 'collections']);
            Route::get('fees/payments', [PortalFeeController::class, 'payments']);
            Route::post('fees/pay', [PortalFeeController::class, 'pay']);
        });

        // ---- Assignments / homework ----------------------------------------------
        // The daily teacher↔student↔guardian loop. Ownership is enforced per record by
        // TeachingPolicy — `assignments.manage` says you may set homework, not for whose class.
        Route::prefix('assignments')->middleware('permission:assignments.manage')->group(function () {
            Route::get('/', [AssignmentController::class, 'index']);
            Route::post('/', [AssignmentController::class, 'store']);
            Route::get('{id}', [AssignmentController::class, 'show'])->whereNumber('id');
            Route::match(['put', 'patch'], '{id}', [AssignmentController::class, 'update'])->whereNumber('id');
            Route::delete('{id}', [AssignmentController::class, 'destroy'])->whereNumber('id');
            Route::post('{id}/submissions', [AssignmentController::class, 'recordSubmissions'])->whereNumber('id');
        });

        // ---- Payroll module ----------------------------------------------------
        // Salary runs post to the GL on approval (PostPayrollToLedger), the same way fee
        // collection does — Payroll never touches Accounting internals directly.
        Route::prefix('payroll')->middleware('permission:payroll.manage')->group(function () {
            Route::get('runs', [PayrollRunController::class, 'index']);
            Route::post('runs/generate', [PayrollRunController::class, 'generate']);
            Route::get('runs/{id}', [PayrollRunController::class, 'show'])->whereNumber('id');
            Route::post('runs/{id}/approve', [PayrollRunController::class, 'approve'])->whereNumber('id');
            Route::post('runs/{id}/mark-paid', [PayrollRunController::class, 'markPaid'])->whereNumber('id');
            Route::delete('runs/{id}', [PayrollRunController::class, 'destroy'])->whereNumber('id');

            Route::get('adjustments', [PayrollAdjustmentController::class, 'index']);
            Route::post('adjustments', [PayrollAdjustmentController::class, 'store']);
            Route::match(['put', 'patch'], 'adjustments/{id}', [PayrollAdjustmentController::class, 'update'])->whereNumber('id');
            Route::delete('adjustments/{id}', [PayrollAdjustmentController::class, 'destroy'])->whereNumber('id');
        });

        // ---- Accounting module -------------------------------------------------
        Route::prefix('accounting')->middleware('permission:accounting.manage')->group(function () {
            Route::get('ledgers', [LedgerAccountController::class, 'index']);
            Route::post('ledgers', [LedgerAccountController::class, 'store'])->middleware('permission:accounting.configure');
            Route::match(['put', 'patch'], 'ledgers/{id}', [LedgerAccountController::class, 'update'])->whereNumber('id')->middleware('permission:accounting.configure');
            Route::delete('ledgers/{id}', [LedgerAccountController::class, 'destroy'])->whereNumber('id')->middleware('permission:accounting.configure');

            Route::get('vouchers', [VoucherController::class, 'index']);
            Route::post('vouchers', [VoucherController::class, 'store']);
            Route::get('vouchers/{id}', [VoucherController::class, 'show'])->whereNumber('id');

            Route::get('reports/{type}', [AccountingReportController::class, 'show'])->where('type', 'trial-balance|income-statement');

            // Simplified day-to-day money in/out. These write ordinary vouchers — the ledger
            // sees no difference; only the data-entry surface is lighter.
            Route::get('{kind}', [CashbookController::class, 'index'])->where('kind', 'expense|fund');
            Route::post('{kind}', [CashbookController::class, 'store'])->where('kind', 'expense|fund');
            Route::delete('{kind}/{id}', [CashbookController::class, 'destroy'])->where('kind', 'expense|fund')->whereNumber('id');
            Route::post('{kind}/{id}/restore', [CashbookController::class, 'restore'])->where('kind', 'expense|fund')->whereNumber('id');
        });

        // ---- AI assistant --------------------------------------------------------
        // Branch-scoped Q&A. The assistant reaches data only through the
        // whitelisted read-only tools in Services\Ai\ToolRegistry, which query
        // branch-scoped models — there is no prompt that crosses a branch.
        Route::prefix('ai')->middleware(['permission:ai.use', 'throttle:ai'])->group(function () {
            Route::get('conversations', [AssistantController::class, 'index']);
            Route::post('conversations', [AssistantController::class, 'store']);
            Route::get('conversations/{id}', [AssistantController::class, 'show'])->whereNumber('id');
            Route::delete('conversations/{id}', [AssistantController::class, 'destroy'])->whereNumber('id');
            Route::post('conversations/{id}/ask', [AssistantController::class, 'ask'])->whereNumber('id');
            // GET because EventSource can only issue GETs; the session cookie rides along.
            Route::get('conversations/{id}/stream', [AssistantController::class, 'stream'])->whereNumber('id');
        });

        // ---- Question bank module -----------------------------------------------
        Route::prefix('question-bank')->middleware('permission:questions.manage')->group(function () {
            Route::get('questions', [QuestionController::class, 'index']);
            Route::post('questions', [QuestionController::class, 'store']);
            Route::get('questions/{id}', [QuestionController::class, 'show'])->whereNumber('id');
            Route::match(['put', 'patch'], 'questions/{id}', [QuestionController::class, 'update'])->whereNumber('id');
            Route::delete('questions/{id}', [QuestionController::class, 'destroy'])->whereNumber('id');

            Route::get('papers', [QuestionPaperController::class, 'index']);
            Route::post('papers', [QuestionPaperController::class, 'store']);
            Route::get('papers/{id}', [QuestionPaperController::class, 'show'])->whereNumber('id');
            Route::match(['put', 'patch'], 'papers/{id}', [QuestionPaperController::class, 'update'])->whereNumber('id');
            Route::delete('papers/{id}', [QuestionPaperController::class, 'destroy'])->whereNumber('id');
            Route::post('papers/{id}/items', [QuestionPaperController::class, 'setItems'])->whereNumber('id');
            Route::post('papers/{id}/auto-fill', [QuestionPaperController::class, 'autoFill'])->whereNumber('id');
        });

        // ---- Messaging module ---------------------------------------------------
        Route::prefix('messaging')->middleware('permission:messaging.manage')->group(function () {
            Route::get('templates', [TemplateController::class, 'index']);
            Route::post('templates', [TemplateController::class, 'store']);
            Route::match(['put', 'patch'], 'templates/{id}', [TemplateController::class, 'update'])->whereNumber('id');
            Route::delete('templates/{id}', [TemplateController::class, 'destroy'])->whereNumber('id');

            Route::get('contacts', [ContactController::class, 'index']);
            Route::post('contacts', [ContactController::class, 'store']);
            Route::match(['put', 'patch'], 'contacts/{id}', [ContactController::class, 'update'])->whereNumber('id');
            Route::delete('contacts/{id}', [ContactController::class, 'destroy'])->whereNumber('id');

            Route::post('send', [SendController::class, 'send'])->middleware('throttle:sms');
            Route::get('batches', [SendController::class, 'batches']);
            Route::get('batches/{id}', [SendController::class, 'show'])->whereNumber('id');
            Route::get('balance', [SendController::class, 'balance']);
            Route::post('balance/topup', [SendController::class, 'topup'])->middleware('throttle:sms');

            // Bulk marketing sends, governed separately from transactional SMS.
            Route::get('campaigns', [CampaignController::class, 'index']);
            Route::post('campaigns', [CampaignController::class, 'store']);
            Route::match(['put', 'patch'], 'campaigns/{id}', [CampaignController::class, 'update'])->whereNumber('id');
            Route::delete('campaigns/{id}', [CampaignController::class, 'destroy'])->whereNumber('id');
            Route::get('campaigns/{id}/estimate', [CampaignController::class, 'estimate'])->whereNumber('id');
            Route::post('campaigns/{id}/send', [CampaignController::class, 'send'])->whereNumber('id')->middleware('throttle:sms');
        });

        // ---- Credentials module ---------------------------------------------------
        Route::prefix('credentials')->middleware('permission:credentials.manage')->group(function () {
            Route::get('transfer-certificates', [TransferCertificateController::class, 'index']);
            Route::post('transfer-certificates', [TransferCertificateController::class, 'store']);
            Route::get('transfer-certificates/{id}', [TransferCertificateController::class, 'show'])->whereNumber('id');

            Route::get('testimonials', [TestimonialController::class, 'index']);
            Route::post('testimonials', [TestimonialController::class, 'store']);
            Route::get('testimonials/{id}', [TestimonialController::class, 'show'])->whereNumber('id');
            Route::match(['put', 'patch'], 'testimonials/{id}', [TestimonialController::class, 'update'])->whereNumber('id');
            Route::delete('testimonials/{id}', [TestimonialController::class, 'destroy'])->whereNumber('id');

            Route::get('certificates', [CertificateController::class, 'index']);
            Route::post('certificates', [CertificateController::class, 'store']);
            Route::get('certificates/{id}', [CertificateController::class, 'show'])->whereNumber('id');
            Route::match(['put', 'patch'], 'certificates/{id}', [CertificateController::class, 'update'])->whereNumber('id');
            Route::delete('certificates/{id}', [CertificateController::class, 'destroy'])->whereNumber('id');

            Route::get('id-card-templates', [IdCardTemplateController::class, 'index']);
            Route::post('id-card-templates', [IdCardTemplateController::class, 'store']);
            Route::match(['put', 'patch'], 'id-card-templates/{id}', [IdCardTemplateController::class, 'update'])->whereNumber('id');
            Route::delete('id-card-templates/{id}', [IdCardTemplateController::class, 'destroy'])->whereNumber('id');

            Route::post('id-cards/generate', [IdCardController::class, 'generate']);
        });

        // ---- CMS module ---------------------------------------------------
        // Public (rendered-site) read endpoints: any authenticated branch user may read published
        // content — no cms.manage needed. Registered before the admin group so the pages/{path}
        // wildcard here is namespaced under cms/public and can't swallow admin routes.
        Route::prefix('cms/public')->group(function () {
            Route::get('pages', [PublicPageController::class, 'index']);
            Route::get('posts', [PublicPostController::class, 'index']);
            Route::get('posts/{slug}', [PublicPostController::class, 'show']);
            Route::get('taxonomies/{taxonomy}/terms', [PublicTermController::class, 'index']);
            Route::get('terms/{taxonomy}/{slug}', [PublicTermController::class, 'show']);
            Route::get('notices', [PublicNoticeController::class, 'index']);
            Route::get('notices/{slug}', [PublicNoticeController::class, 'show']);
            Route::get('events', [PublicEventController::class, 'index']);
            Route::get('events/{slug}', [PublicEventController::class, 'show']);
            Route::get('menus/{key}', [PublicMenuController::class, 'show']);
            // Registered last: the wildcard swallows any remaining GET path.
            Route::get('pages/{path}', [PublicPageController::class, 'show'])->where('path', '.*');
        });

        // Admin (content management) endpoints — require cms.manage.
        Route::prefix('cms')->middleware('permission:cms.manage')->group(function () {
            // Pages
            Route::get('pages', [PageController::class, 'index']);
            Route::get('pages/meta', [PageController::class, 'meta']);
            Route::post('pages', [PageController::class, 'store']);
            Route::get('pages/{id}', [PageController::class, 'show']);
            Route::match(['put', 'patch'], 'pages/{id}', [PageController::class, 'update']);
            Route::delete('pages/{id}', [PageController::class, 'destroy']);
            Route::post('pages/{id}/restore', [PageController::class, 'restore']);
            Route::delete('pages/{id}/force', [PageController::class, 'forceDelete']);
            Route::post('pages/{id}/duplicate', [PageController::class, 'duplicate']);

            // Posts
            Route::get('posts', [PostController::class, 'index']);
            Route::get('posts/meta', [PostController::class, 'meta']);
            Route::post('posts', [PostController::class, 'store']);
            Route::get('posts/{id}', [PostController::class, 'show']);
            Route::match(['put', 'patch'], 'posts/{id}', [PostController::class, 'update']);
            Route::delete('posts/{id}', [PostController::class, 'destroy']);
            Route::post('posts/{id}/restore', [PostController::class, 'restore']);
            Route::delete('posts/{id}/force', [PostController::class, 'forceDelete']);
            Route::post('posts/{id}/duplicate', [PostController::class, 'duplicate']);

            // Taxonomies & terms
            Route::get('taxonomies', [TaxonomyController::class, 'index']);
            Route::post('taxonomies', [TaxonomyController::class, 'store']);
            Route::get('taxonomies/{id}', [TaxonomyController::class, 'show'])->whereNumber('id');
            Route::put('taxonomies/{id}', [TaxonomyController::class, 'update'])->whereNumber('id');
            Route::delete('taxonomies/{id}', [TaxonomyController::class, 'destroy'])->whereNumber('id');
            Route::post('terms', [TermController::class, 'store']);
            Route::match(['put', 'patch'], 'terms/{id}', [TermController::class, 'update'])->whereNumber('id');
            Route::delete('terms/{id}', [TermController::class, 'destroy'])->whereNumber('id');

            // Media folders (CMS-only concept; the shared asset library itself lives outside
            // this cms.manage-gated group — see below).
            Route::get('media-folders', [MediaFolderController::class, 'index']);
            Route::post('media-folders', [MediaFolderController::class, 'store']);
            Route::match(['put', 'patch'], 'media-folders/{id}', [MediaFolderController::class, 'update'])->whereNumber('id');
            Route::delete('media-folders/{id}', [MediaFolderController::class, 'destroy'])->whereNumber('id');

            // Menus
            Route::get('menus', [MenuController::class, 'index']);
            Route::post('menus', [MenuController::class, 'store']);
            Route::get('menus/{id}', [MenuController::class, 'show'])->whereNumber('id');
            Route::match(['put', 'patch'], 'menus/{id}', [MenuController::class, 'update'])->whereNumber('id');
            Route::put('menus/{id}/tree', [MenuController::class, 'updateTree'])->whereNumber('id');
            Route::delete('menus/{id}', [MenuController::class, 'destroy'])->whereNumber('id');

            // Notices
            Route::get('notices', [NoticeController::class, 'index']);
            Route::get('notices/meta', [NoticeController::class, 'meta']);
            Route::post('notices', [NoticeController::class, 'store']);
            Route::get('notices/{id}', [NoticeController::class, 'show']);
            Route::match(['put', 'patch'], 'notices/{id}', [NoticeController::class, 'update']);
            Route::delete('notices/{id}', [NoticeController::class, 'destroy']);
            Route::post('notices/{id}/restore', [NoticeController::class, 'restore']);
            Route::delete('notices/{id}/force', [NoticeController::class, 'forceDelete']);

            // Events
            Route::get('events', [EventController::class, 'index']);
            Route::get('events/meta', [EventController::class, 'meta']);
            Route::post('events', [EventController::class, 'store']);
            Route::get('events/{id}', [EventController::class, 'show']);
            Route::match(['put', 'patch'], 'events/{id}', [EventController::class, 'update']);
            Route::delete('events/{id}', [EventController::class, 'destroy']);
            Route::post('events/{id}/restore', [EventController::class, 'restore']);
            Route::delete('events/{id}/force', [EventController::class, 'forceDelete']);

            // Galleries
            Route::get('galleries', [GalleryController::class, 'index']);
            Route::post('galleries', [GalleryController::class, 'store']);
            Route::get('galleries/{id}', [GalleryController::class, 'show']);
            Route::match(['put', 'patch'], 'galleries/{id}', [GalleryController::class, 'update']);
            Route::delete('galleries/{id}', [GalleryController::class, 'destroy']);
            Route::post('galleries/{id}/restore', [GalleryController::class, 'restore']);
            Route::delete('galleries/{id}/force', [GalleryController::class, 'forceDelete']);
            Route::post('galleries/{id}/duplicate', [GalleryController::class, 'duplicate']);

            // Redirects
            Route::get('redirects', [RedirectController::class, 'index']);
            Route::post('redirects', [RedirectController::class, 'store']);
            Route::match(['put', 'patch'], 'redirects/{id}', [RedirectController::class, 'update'])->whereNumber('id');
            Route::delete('redirects/{id}', [RedirectController::class, 'destroy'])->whereNumber('id');

            // Site Settings
            Route::get('site-settings', [SiteSettingController::class, 'show']);
            Route::match(['put', 'patch'], 'site-settings', [SiteSettingController::class, 'update']);
            Route::post('site-settings/reset', [SiteSettingController::class, 'reset']);
            Route::get('site-settings/export', [SiteSettingController::class, 'export']);
            Route::post('site-settings/import', [SiteSettingController::class, 'import']);
            Route::get('site-settings/color-schemes', [SiteSettingController::class, 'colorSchemes']);
        });

        // Shared media library — not gated by cms.manage at the route level, since it also
        // backs Student/Employee photo and Branch logo pickers. AssetController checks
        // cms.manage itself, only for the 'cms' category.
        Route::prefix('cms')->group(function () {
            Route::get('media', [AssetController::class, 'index']);
            Route::get('media/picker', [AssetController::class, 'picker']);
            Route::get('media/stats', [AssetController::class, 'stats']);
            Route::post('media', [AssetController::class, 'store']);
            Route::post('media/bulk-destroy', [AssetController::class, 'bulkDestroy']);
            Route::get('media/{id}', [AssetController::class, 'show'])->whereNumber('id');
            Route::match(['put', 'patch'], 'media/{id}', [AssetController::class, 'update'])->whereNumber('id');
            Route::delete('media/{id}', [AssetController::class, 'destroy'])->whereNumber('id');
            Route::get('media/{id}/file', [AssetController::class, 'serve'])->whereNumber('id');
        });

        // ---- Reporting subsystem ------------------------------------------------
        // Generic entry point behind a slug whitelist (ReportRegistry), same pattern as the
        // module SetupControllers — add a new report to the registry, not a new route/controller.
        Route::prefix('reports')->middleware(['permission:reports.view', 'throttle:reports'])->group(function () {
            // Print Settings: which shipped design this branch prints per document type.
            Route::get('print-settings', [DocumentTemplateController::class, 'index']);
            Route::match(['put', 'patch'], 'print-settings', [DocumentTemplateController::class, 'update']);

            Route::get('{report}/pdf', [ReportController::class, 'pdf'])->where('report', ReportRegistry::keys());
            Route::get('{report}/excel', [ReportController::class, 'excel'])->where('report', ReportRegistry::keys());
            Route::get('artifacts/{id}', [ReportController::class, 'artifactStatus'])->whereNumber('id');
            Route::get('artifacts/{id}/download', [ReportController::class, 'download'])->whereNumber('id')->name('reports.artifacts.download');
        });
    });
});
