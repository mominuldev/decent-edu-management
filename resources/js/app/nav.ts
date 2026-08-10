import {
    LayoutDashboard, UserPlus, GraduationCap, BookOpen, Users, CalendarCheck,
    CalendarClock, ClipboardList, Trophy, Wallet, Landmark, MessageSquare,
    IdCard, Globe, ShieldCheck, Settings, History, Briefcase, Banknote,
    FileQuestion, KeyRound, Sparkles, BriefcaseBusiness, NotebookPen,
} from 'lucide-react';

/**
 * `permission` is the `.view` of the module the item opens. Since `<module>.manage` implies
 * `<module>.view` at the Gate (see AppServiceProvider), a role that can work in a module can
 * always see its nav entry — the split cost nobody an item.
 *
 * An item without a permission is reachable by any member of staff.
 */
export type NavItem = { to: string; label: string; icon: typeof LayoutDashboard; permission?: string };
export type NavGroup = { heading?: string; items: NavItem[] };

/**
 * The sidebar used to render this list in full for everyone, so an accountant saw Users & Roles,
 * CMS, Question Bank and Audit Log, opened them, and collected a 403 from every request the screen
 * made — teaching each non-admin role that a third of the application is broken.
 */
export const nav: NavGroup[] = [
    {
        items: [
            { to: '/', label: 'Dashboard', icon: LayoutDashboard },
            // Ungated: every member of staff has their own timetable and classes, whatever module
            // permissions they hold.
            { to: '/my', label: 'My Work', icon: BriefcaseBusiness },
            { to: '/assistant', label: 'Assistant', icon: Sparkles, permission: 'ai.use' },
        ],
    },
    {
        heading: 'Academic',
        items: [
            { to: '/admissions', label: 'Admissions', icon: UserPlus, permission: 'admissions.view' },
            { to: '/students', label: 'Students', icon: GraduationCap, permission: 'students.view' },
            { to: '/portal-accounts', label: 'Portal Logins', icon: KeyRound, permission: 'students.view' },
            { to: '/academic', label: 'Academic Setup', icon: BookOpen, permission: 'academic.view' },
        ],
    },
    {
        heading: 'People',
        items: [
            { to: '/hr/teachers', label: 'Teachers', icon: GraduationCap, permission: 'hr.view' },
            { to: '/hr/staff', label: 'Staff', icon: Users, permission: 'hr.view' },
            { to: '/hr', label: 'HR Setup', icon: Briefcase, permission: 'hr.view' },
            { to: '/attendance', label: 'Attendance', icon: CalendarCheck, permission: 'attendance.view' },
        ],
    },
    {
        heading: 'Assessment',
        items: [
            { to: '/assignments', label: 'Homework', icon: NotebookPen, permission: 'assignments.view' },
            { to: '/routines', label: 'Routines', icon: CalendarClock, permission: 'routines.view' },
            { to: '/exams', label: 'Examinations', icon: ClipboardList, permission: 'examinations.view' },
            { to: '/results', label: 'Results', icon: Trophy, permission: 'examinations.view' },
            { to: '/questions', label: 'Question Bank', icon: FileQuestion, permission: 'questions.view' },
        ],
    },
    {
        heading: 'Finance',
        items: [
            { to: '/fees', label: 'Fees', icon: Wallet, permission: 'fees.view' },
            { to: '/payroll', label: 'Payroll', icon: Banknote, permission: 'payroll.view' },
            { to: '/accounting', label: 'Accounting', icon: Landmark, permission: 'accounting.view' },
        ],
    },
    {
        heading: 'Engagement',
        items: [
            { to: '/messaging', label: 'SMS & Notices', icon: MessageSquare, permission: 'messaging.view' },
            { to: '/credentials', label: 'Credentials', icon: IdCard, permission: 'credentials.view' },
            { to: '/cms', label: 'CMS', icon: Globe, permission: 'cms.view' },
        ],
    },
    {
        heading: 'System',
        items: [
            // Readable by any member of staff — the SPA needs role names to render itself, and the
            // mutations inside carry `users.manage` of their own. A forced password reset also
            // lands here, so gating it would trap the user it was meant to help.
            { to: '/users', label: 'Users & Roles', icon: ShieldCheck },
            { to: '/audit-log', label: 'Audit Log', icon: History, permission: 'audit.view' },
            { to: '/settings', label: 'Settings', icon: Settings },
        ],
    },
];

/** Drop items the user cannot open, then drop any group left empty. */
export function visibleNav(groups: NavGroup[], can: (permission: string) => boolean): NavGroup[] {
    return groups
        .map((group) => ({ ...group, items: group.items.filter((i) => !i.permission || can(i.permission)) }))
        .filter((group) => group.items.length > 0);
}
