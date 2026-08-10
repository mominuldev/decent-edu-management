import { Suspense, type ReactNode } from 'react';
import { createBrowserRouter } from 'react-router-dom';
import { DashboardLayout } from '@/layouts/DashboardLayout';
import { PortalLayout } from '@/layouts/PortalLayout';
import { ProtectedRoute, PortalRoute, GuestRoute } from '@/app/ProtectedRoute';
import { useAuth } from '@/features/auth/AuthProvider';
import {
    LoginPage, ForgotPasswordPage, ResetPasswordPage, DashboardPage, AcademicPage,
    AdmissionsPage, ApplicationFormPage, StudentsPage, StudentFormPage, BulkRegisterPage,
    StudentPromotionPage, HrPage, TeachersPage, TeacherFormPage, StaffPage, StaffFormPage,
    RoutinesPage, AttendancePage, ExaminationsPage, ResultsPage, FeesPage, AccountingPage,
    PayrollPage, MessagingPage, CredentialsPage, QuestionsPage, AssistantPage, CmsPage,
    PageFormPage, PostFormPage, NoticeFormPage, EventFormPage, GalleryFormPage,
    SiteSettingsFormPage, UsersPage, AuditLogPage, SettingsPage, PortalAccountsPage,
    PortalOverviewPage, PortalResultsPage, PortalAttendancePage, PortalFeesPage,
    PortalRoutinePage, PortalNoticesPage, SimulatePage, PaymentResultPage,
    PrintClassRoutinePage, PrintStudentListPage, MyWorkPage, MyRoutinePage,
    AssignmentsPage, PortalAssignmentsPage, PortalLeavePage, NoAccess, Placeholder,
} from '@/app/pages';


/** Shown while a route's chunk is in flight. Sits inside the chrome, so the shell never blanks. */
function PageLoading() {
    return (
        <div className="space-y-4" aria-busy="true" aria-live="polite">
            <div className="h-7 w-52 animate-pulse rounded-lg bg-surface-2" />
            <div className="h-4 w-80 animate-pulse rounded-lg bg-surface-2" />
            <div className="h-64 animate-pulse rounded-2xl bg-surface-2" />
            <span className="sr-only">Loading…</span>
        </div>
    );
}

/**
 * Refuses a screen the signed-in role has no permission for.
 *
 * The API has always enforced this; the SPA did not, so a user could open a module, watch the
 * chrome render, and then collect a 403 from every request the page made. `can()` already existed
 * and was tested — it was simply only used in two files.
 */
function RequirePermission({ permission, children }: { permission?: string; children: ReactNode }) {
    const { can } = useAuth();

    if (permission && !can(permission)) return <NoAccess permission={permission} />;

    return <>{children}</>;
}

/** Protected page = auth gate + dashboard chrome + permission gate + lazy boundary. */
const page = (el: ReactNode, permission?: string) => (
    <ProtectedRoute>
        <DashboardLayout>
            <RequirePermission permission={permission}>
                <Suspense fallback={<PageLoading />}>{el}</Suspense>
            </RequirePermission>
        </DashboardLayout>
    </ProtectedRoute>
);

const stub = (title: string, phase: string) => page(<Placeholder title={title} phase={phase} />);

/** Guardian/student page = portal gate + the lighter portal chrome. */
const portalPage = (el: ReactNode) => (
    <PortalRoute>
        <PortalLayout>
            <Suspense fallback={<PageLoading />}>{el}</Suspense>
        </PortalLayout>
    </PortalRoute>
);

/** Unauthenticated screens still need a boundary, since they are lazy too. */
const bare = (el: ReactNode) => <Suspense fallback={null}>{el}</Suspense>;

export const router = createBrowserRouter([
    { path: '/login', element: <GuestRoute>{bare(<LoginPage />)}</GuestRoute> },
    { path: '/forgot-password', element: <GuestRoute>{bare(<ForgotPasswordPage />)}</GuestRoute> },
    { path: '/reset-password', element: <GuestRoute>{bare(<ResetPasswordPage />)}</GuestRoute> },

    // Payment return screens. Unauthenticated on purpose: a payer can come back from the gateway
    // in a browser that dropped the session, and both screens reveal only whether one payment
    // worked, keyed by a random reference.
    { path: '/payments/simulate/:reference', element: bare(<SimulatePage />) },
    { path: '/payments/:reference/result', element: bare(<PaymentResultPage />) },

    // ---- Guardian / student portal ----
    // No permission gates here: a portal login holds none, and what it may read is decided by its
    // portal_accounts rows server-side.
    { path: '/portal', element: portalPage(<PortalOverviewPage />) },
    { path: '/portal/results', element: portalPage(<PortalResultsPage />) },
    { path: '/portal/attendance', element: portalPage(<PortalAttendancePage />) },
    { path: '/portal/fees', element: portalPage(<PortalFeesPage />) },
    { path: '/portal/routine', element: portalPage(<PortalRoutinePage />) },
    { path: '/portal/notices', element: portalPage(<PortalNoticesPage />) },
    { path: '/portal/assignments', element: portalPage(<PortalAssignmentsPage />) },
    { path: '/portal/leave', element: portalPage(<PortalLeavePage />) },

    // The permission on each line is the module's `.view`. `<module>.manage` implies it at the
    // Gate, so anyone who can work in a module can open its screen; what they may then *do* there
    // is decided by the route gates and, for teachers, by the record-level policies.
    { path: '/', element: page(<DashboardPage />) },
    // Self-service. No permission: holding an employment record is the qualification, and these
    // routes return only what the session's own employee row points at.
    { path: '/my', element: page(<MyWorkPage />) },
    { path: '/my/routine', element: page(<MyRoutinePage />) },
    { path: '/assignments', element: page(<AssignmentsPage />, 'assignments.view') },
    { path: '/admissions', element: page(<AdmissionsPage />, 'admissions.view') },
    { path: '/admissions/applications/new', element: page(<ApplicationFormPage />, 'admissions.view') },
    { path: '/admissions/applications/:id/edit', element: page(<ApplicationFormPage />, 'admissions.view') },
    { path: '/students', element: page(<StudentsPage />, 'students.view') },
    { path: '/students/new', element: page(<StudentFormPage />, 'students.view') },
    { path: '/students/bulk-register', element: page(<BulkRegisterPage />, 'students.view') },
    { path: '/students/promote', element: page(<StudentPromotionPage />, 'students.view') },
    { path: '/students/:id/edit', element: page(<StudentFormPage />, 'students.view') },
    { path: '/portal-accounts', element: page(<PortalAccountsPage />, 'students.view') },
    { path: '/academic', element: page(<AcademicPage />, 'academic.view') },
    { path: '/hr', element: page(<HrPage />, 'hr.view') },
    { path: '/hr/teachers', element: page(<TeachersPage />, 'hr.view') },
    { path: '/hr/teachers/new', element: page(<TeacherFormPage />, 'hr.view') },
    { path: '/hr/teachers/:id/edit', element: page(<TeacherFormPage />, 'hr.view') },
    { path: '/hr/staff', element: page(<StaffPage />, 'hr.view') },
    { path: '/hr/staff/new', element: page(<StaffFormPage />, 'hr.view') },
    { path: '/hr/staff/:id/edit', element: page(<StaffFormPage />, 'hr.view') },
    { path: '/attendance', element: page(<AttendancePage />, 'attendance.view') },
    { path: '/routines', element: page(<RoutinesPage />, 'routines.view') },
    { path: '/exams', element: page(<ExaminationsPage />, 'examinations.view') },
    { path: '/results', element: page(<ResultsPage />, 'examinations.view') },
    { path: '/fees', element: page(<FeesPage />, 'fees.view') },
    { path: '/payroll', element: page(<PayrollPage />, 'payroll.view') },
    { path: '/accounting', element: page(<AccountingPage />, 'accounting.view') },
    { path: '/messaging', element: page(<MessagingPage />, 'messaging.view') },
    { path: '/credentials', element: page(<CredentialsPage />, 'credentials.view') },
    { path: '/questions', element: page(<QuestionsPage />, 'questions.view') },
    { path: '/assistant', element: page(<AssistantPage />, 'ai.use') },
    { path: '/cms', element: page(<CmsPage />, 'cms.view') },
    { path: '/cms/pages/new', element: page(<PageFormPage />, 'cms.view') },
    { path: '/cms/pages/:slug/edit', element: page(<PageFormPage />, 'cms.view') },
    { path: '/cms/posts/new', element: page(<PostFormPage />, 'cms.view') },
    { path: '/cms/posts/:slug/edit', element: page(<PostFormPage />, 'cms.view') },
    { path: '/cms/notices/new', element: page(<NoticeFormPage />, 'cms.view') },
    { path: '/cms/notices/:slug/edit', element: page(<NoticeFormPage />, 'cms.view') },
    { path: '/cms/events/new', element: page(<EventFormPage />, 'cms.view') },
    { path: '/cms/events/:slug/edit', element: page(<EventFormPage />, 'cms.view') },
    { path: '/cms/galleries/new', element: page(<GalleryFormPage />, 'cms.view') },
    { path: '/cms/galleries/:slug/edit', element: page(<GalleryFormPage />, 'cms.view') },
    { path: '/cms/settings/edit', element: page(<SiteSettingsFormPage />, 'cms.view') },
    // The users list is readable by any member of staff — the SPA needs role names to render
    // itself, and mutations inside carry `users.manage` of their own. A forced password reset also
    // lands here, so gating the route would trap the user it was meant to help.
    { path: '/users', element: page(<UsersPage />) },
    { path: '/audit-log', element: page(<AuditLogPage />, 'audit.view') },
    { path: '/print/routine/:classConfigId', element: <ProtectedRoute>{bare(<PrintClassRoutinePage />)}</ProtectedRoute> },
    { path: '/print/students', element: <ProtectedRoute>{bare(<PrintStudentListPage />)}</ProtectedRoute> },
    { path: '/settings', element: page(<SettingsPage />) },
    { path: '*', element: stub('Page not found', 'Unknown route') },
]);
