import type { ReactNode } from 'react';
import { createBrowserRouter } from 'react-router-dom';
import { DashboardLayout } from '@/layouts/DashboardLayout';
import { PortalLayout } from '@/layouts/PortalLayout';
import { ProtectedRoute, PortalRoute, GuestRoute } from '@/app/ProtectedRoute';
import LoginPage from '@/features/auth/LoginPage';
import ForgotPasswordPage from '@/features/auth/ForgotPasswordPage';
import ResetPasswordPage from '@/features/auth/ResetPasswordPage';
import DashboardPage from '@/features/dashboard/DashboardPage';
import AcademicPage from '@/features/academic/AcademicPage';
import AdmissionsPage from '@/features/admissions/AdmissionsPage';
import ApplicationFormPage from '@/features/admissions/ApplicationFormPage';
import StudentsPage from '@/features/students/StudentsPage';
import StudentFormPage from '@/features/students/StudentFormPage';
import BulkRegisterPage from '@/features/students/BulkRegisterPage';
import StudentPromotionPage from '@/features/students/StudentPromotionPage';
import HrPage from '@/features/hr/HrPage';
import TeachersPage from '@/features/hr/TeachersPage';
import TeacherFormPage from '@/features/hr/TeacherFormPage';
import StaffPage from '@/features/hr/StaffPage';
import StaffFormPage from '@/features/hr/StaffFormPage';
import RoutinesPage from '@/features/routines/RoutinesPage';
import AttendancePage from '@/features/attendance/AttendancePage';
import ExaminationsPage from '@/features/examinations/ExaminationsPage';
import ResultsPage from '@/features/examinations/ResultsPage';
import FeesPage from '@/features/fees/FeesPage';
import AccountingPage from '@/features/accounting/AccountingPage';
import PayrollPage from '@/features/payroll/PayrollPage';
import MessagingPage from '@/features/messaging/MessagingPage';
import CredentialsPage from '@/features/credentials/CredentialsPage';
import QuestionsPage from '@/features/questions/QuestionsPage';
import AssistantPage from '@/features/ai/AssistantPage';
import CmsPage from '@/features/cms/CmsPage';
import PageFormPage from '@/features/cms/PageFormPage';
import PostFormPage from '@/features/cms/PostFormPage';
import NoticeFormPage from '@/features/cms/NoticeFormPage';
import EventFormPage from '@/features/cms/EventFormPage';
import GalleryFormPage from '@/features/cms/GalleryFormPage';
import SiteSettingsFormPage from '@/features/cms/SiteSettingsFormPage';
import UsersPage from '@/features/users/UsersPage';
import AuditLogPage from '@/features/audit/AuditLogPage';
import SettingsPage from '@/features/settings/SettingsPage';
import PortalAccountsPage from '@/features/portal/PortalAccountsPage';
import PortalOverviewPage from '@/features/portal/OverviewPage';
import PortalResultsPage from '@/features/portal/ResultsPage';
import PortalAttendancePage from '@/features/portal/AttendancePage';
import PortalFeesPage from '@/features/portal/FeesPage';
import PortalRoutinePage from '@/features/portal/RoutinePage';
import PortalNoticesPage from '@/features/portal/NoticesPage';
import SimulatePage from '@/features/payments/SimulatePage';
import PaymentResultPage from '@/features/payments/PaymentResultPage';
import PrintClassRoutinePage from '@/features/routines/PrintClassRoutinePage';
import PrintStudentListPage from '@/features/students/PrintStudentListPage';
import Placeholder from '@/features/misc/Placeholder';

// Protected page = auth gate + dashboard chrome.
const page = (el: ReactNode) => (
    <ProtectedRoute>
        <DashboardLayout>{el}</DashboardLayout>
    </ProtectedRoute>
);

const stub = (title: string, phase: string) => page(<Placeholder title={title} phase={phase} />);

// Guardian/student page = portal gate + the lighter portal chrome.
const portalPage = (el: ReactNode) => (
    <PortalRoute>
        <PortalLayout>{el}</PortalLayout>
    </PortalRoute>
);

export const router = createBrowserRouter([
    { path: '/login', element: <GuestRoute><LoginPage /></GuestRoute> },
    { path: '/forgot-password', element: <GuestRoute><ForgotPasswordPage /></GuestRoute> },
    { path: '/reset-password', element: <GuestRoute><ResetPasswordPage /></GuestRoute> },

    // Payment return screens. Unauthenticated on purpose: a payer can come back from the gateway
    // in a browser that dropped the session, and both screens reveal only whether one payment
    // worked, keyed by a random reference.
    { path: '/payments/simulate/:reference', element: <SimulatePage /> },
    { path: '/payments/:reference/result', element: <PaymentResultPage /> },

    // ---- Guardian / student portal ----
    { path: '/portal', element: portalPage(<PortalOverviewPage />) },
    { path: '/portal/results', element: portalPage(<PortalResultsPage />) },
    { path: '/portal/attendance', element: portalPage(<PortalAttendancePage />) },
    { path: '/portal/fees', element: portalPage(<PortalFeesPage />) },
    { path: '/portal/routine', element: portalPage(<PortalRoutinePage />) },
    { path: '/portal/notices', element: portalPage(<PortalNoticesPage />) },

    { path: '/', element: page(<DashboardPage />) },
    { path: '/admissions', element: page(<AdmissionsPage />) },
    { path: '/admissions/applications/new', element: page(<ApplicationFormPage />) },
    { path: '/admissions/applications/:id/edit', element: page(<ApplicationFormPage />) },
    { path: '/students', element: page(<StudentsPage />) },
    { path: '/students/new', element: page(<StudentFormPage />) },
    { path: '/students/bulk-register', element: page(<BulkRegisterPage />) },
    { path: '/students/promote', element: page(<StudentPromotionPage />) },
    { path: '/students/:id/edit', element: page(<StudentFormPage />) },
    { path: '/portal-accounts', element: page(<PortalAccountsPage />) },
    { path: '/academic', element: page(<AcademicPage />) },
    { path: '/hr', element: page(<HrPage />) },
    { path: '/hr/teachers', element: page(<TeachersPage />) },
    { path: '/hr/teachers/new', element: page(<TeacherFormPage />) },
    { path: '/hr/teachers/:id/edit', element: page(<TeacherFormPage />) },
    { path: '/hr/staff', element: page(<StaffPage />) },
    { path: '/hr/staff/new', element: page(<StaffFormPage />) },
    { path: '/hr/staff/:id/edit', element: page(<StaffFormPage />) },
    { path: '/attendance', element: page(<AttendancePage />) },
    { path: '/routines', element: page(<RoutinesPage />) },
    { path: '/exams', element: page(<ExaminationsPage />) },
    { path: '/results', element: page(<ResultsPage />) },
    { path: '/fees', element: page(<FeesPage />) },
    { path: '/payroll', element: page(<PayrollPage />) },
    { path: '/accounting', element: page(<AccountingPage />) },
    { path: '/messaging', element: page(<MessagingPage />) },
    { path: '/credentials', element: page(<CredentialsPage />) },
    { path: '/questions', element: page(<QuestionsPage />) },
    { path: '/assistant', element: page(<AssistantPage />) },
    { path: '/cms', element: page(<CmsPage />) },
    { path: '/cms/pages/new', element: page(<PageFormPage />) },
    { path: '/cms/pages/:slug/edit', element: page(<PageFormPage />) },
    { path: '/cms/posts/new', element: page(<PostFormPage />) },
    { path: '/cms/posts/:slug/edit', element: page(<PostFormPage />) },
    { path: '/cms/notices/new', element: page(<NoticeFormPage />) },
    { path: '/cms/notices/:slug/edit', element: page(<NoticeFormPage />) },
    { path: '/cms/events/new', element: page(<EventFormPage />) },
    { path: '/cms/events/:slug/edit', element: page(<EventFormPage />) },
    { path: '/cms/galleries/new', element: page(<GalleryFormPage />) },
    { path: '/cms/galleries/:slug/edit', element: page(<GalleryFormPage />) },
    { path: '/cms/settings/edit', element: page(<SiteSettingsFormPage />) },
    { path: '/users', element: page(<UsersPage />) },
    { path: '/audit-log', element: page(<AuditLogPage />) },
    { path: '/print/routine/:classConfigId', element: <ProtectedRoute><PrintClassRoutinePage /></ProtectedRoute> },
    { path: '/print/students', element: <ProtectedRoute><PrintStudentListPage /></ProtectedRoute> },
    { path: '/settings', element: page(<SettingsPage />) },
    { path: '*', element: stub('Page not found', 'Unknown route') },
]);
