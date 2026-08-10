import { lazy } from 'react';

/**
 * Every screen, lazily loaded.
 *
 * These used to be 54 static imports at the top of `router.tsx`, which is why the whole
 * application — TipTap, Recharts, dnd-kit, the CMS block editor — arrived in one 2.1 MB bundle
 * before the login screen could paint, including for guardians whose portal uses none of it.
 *
 * They live here rather than in `router.tsx` so that file exports only its router: mixing
 * component definitions with a non-component export is what breaks Fast Refresh.
 */
export const LoginPage = lazy(() => import('@/features/auth/LoginPage'));
export const ForgotPasswordPage = lazy(() => import('@/features/auth/ForgotPasswordPage'));
export const ResetPasswordPage = lazy(() => import('@/features/auth/ResetPasswordPage'));
export const DashboardPage = lazy(() => import('@/features/dashboard/DashboardPage'));
export const AcademicPage = lazy(() => import('@/features/academic/AcademicPage'));
export const AdmissionsPage = lazy(() => import('@/features/admissions/AdmissionsPage'));
export const ApplicationFormPage = lazy(() => import('@/features/admissions/ApplicationFormPage'));
export const StudentsPage = lazy(() => import('@/features/students/StudentsPage'));
export const StudentFormPage = lazy(() => import('@/features/students/StudentFormPage'));
export const BulkRegisterPage = lazy(() => import('@/features/students/BulkRegisterPage'));
export const StudentPromotionPage = lazy(() => import('@/features/students/StudentPromotionPage'));
export const HrPage = lazy(() => import('@/features/hr/HrPage'));
export const TeachersPage = lazy(() => import('@/features/hr/TeachersPage'));
export const TeacherFormPage = lazy(() => import('@/features/hr/TeacherFormPage'));
export const StaffPage = lazy(() => import('@/features/hr/StaffPage'));
export const StaffFormPage = lazy(() => import('@/features/hr/StaffFormPage'));
export const RoutinesPage = lazy(() => import('@/features/routines/RoutinesPage'));
export const AttendancePage = lazy(() => import('@/features/attendance/AttendancePage'));
export const ExaminationsPage = lazy(() => import('@/features/examinations/ExaminationsPage'));
export const ResultsPage = lazy(() => import('@/features/examinations/ResultsPage'));
export const FeesPage = lazy(() => import('@/features/fees/FeesPage'));
export const AccountingPage = lazy(() => import('@/features/accounting/AccountingPage'));
export const PayrollPage = lazy(() => import('@/features/payroll/PayrollPage'));
export const MessagingPage = lazy(() => import('@/features/messaging/MessagingPage'));
export const CredentialsPage = lazy(() => import('@/features/credentials/CredentialsPage'));
export const QuestionsPage = lazy(() => import('@/features/questions/QuestionsPage'));
export const AssistantPage = lazy(() => import('@/features/ai/AssistantPage'));
export const CmsPage = lazy(() => import('@/features/cms/CmsPage'));
export const PageFormPage = lazy(() => import('@/features/cms/PageFormPage'));
export const PostFormPage = lazy(() => import('@/features/cms/PostFormPage'));
export const NoticeFormPage = lazy(() => import('@/features/cms/NoticeFormPage'));
export const EventFormPage = lazy(() => import('@/features/cms/EventFormPage'));
export const GalleryFormPage = lazy(() => import('@/features/cms/GalleryFormPage'));
export const SiteSettingsFormPage = lazy(() => import('@/features/cms/SiteSettingsFormPage'));
export const UsersPage = lazy(() => import('@/features/users/UsersPage'));
export const AuditLogPage = lazy(() => import('@/features/audit/AuditLogPage'));
export const SettingsPage = lazy(() => import('@/features/settings/SettingsPage'));
export const PortalAccountsPage = lazy(() => import('@/features/portal/PortalAccountsPage'));
export const PortalOverviewPage = lazy(() => import('@/features/portal/OverviewPage'));
export const PortalResultsPage = lazy(() => import('@/features/portal/ResultsPage'));
export const PortalAttendancePage = lazy(() => import('@/features/portal/AttendancePage'));
export const PortalFeesPage = lazy(() => import('@/features/portal/FeesPage'));
export const PortalRoutinePage = lazy(() => import('@/features/portal/RoutinePage'));
export const PortalNoticesPage = lazy(() => import('@/features/portal/NoticesPage'));
export const SimulatePage = lazy(() => import('@/features/payments/SimulatePage'));
export const PaymentResultPage = lazy(() => import('@/features/payments/PaymentResultPage'));
export const PrintClassRoutinePage = lazy(() => import('@/features/routines/PrintClassRoutinePage'));
export const PrintStudentListPage = lazy(() => import('@/features/students/PrintStudentListPage'));
export const AssignmentsPage = lazy(() => import('@/features/assignments/AssignmentsPage'));
export const PortalAssignmentsPage = lazy(() => import('@/features/portal/AssignmentsPage'));
export const PortalLeavePage = lazy(() => import('@/features/portal/LeavePage'));
export const MyWorkPage = lazy(() => import('@/features/teacher/MyWorkPage'));
export const MyRoutinePage = lazy(() => import('@/features/teacher/MyRoutinePage'));
export const NoAccess = lazy(() => import('@/features/misc/NoAccess'));
export const Placeholder = lazy(() => import('@/features/misc/Placeholder'));
