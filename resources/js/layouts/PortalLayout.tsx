import { type ReactNode } from 'react';
import { NavLink, useLocation } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import {
    CalendarCheck, CalendarClock, CalendarOff, GraduationCap, LogOut, Megaphone, Moon, NotebookPen, Sun, Trophy, User, Wallet,
} from 'lucide-react';
import { cn } from '@/lib/cn';
import { useTheme } from '@/app/theme';
import { useAuth } from '@/features/auth/AuthProvider';
import { IconButton } from '@/components/ui';
import { getProfile } from '@/features/portal/api';
import { useActiveStudent } from '@/features/portal/useActiveStudent';

const nav = [
    { to: '/portal', label: 'Overview', icon: User, end: true },
    { to: '/portal/assignments', label: 'Homework', icon: NotebookPen },
    { to: '/portal/results', label: 'Results', icon: Trophy },
    { to: '/portal/attendance', label: 'Attendance', icon: CalendarCheck },
    { to: '/portal/fees', label: 'Fees', icon: Wallet },
    { to: '/portal/routine', label: 'Routine', icon: CalendarClock },
    { to: '/portal/leave', label: 'Leave', icon: CalendarOff },
    { to: '/portal/notices', label: 'Notices', icon: Megaphone },
];

/**
 * Chrome for the guardian/student portal. Deliberately not DashboardLayout: no branch switcher,
 * no module sidebar, no search over records this person cannot see — a handful of tabs about one
 * child, and nothing that hints at an administrative surface behind it.
 */
export function PortalLayout({ children }: { children: ReactNode }) {
    const { theme, toggle } = useTheme();
    const { logout } = useAuth();
    const location = useLocation();
    const [studentId, setStudent] = useActiveStudent();

    const { data: profile } = useQuery({
        queryKey: ['portal-profile', studentId],
        queryFn: () => getProfile(studentId),
    });

    const linked = profile?.linked_students ?? [];
    const active = linked.find((s) => s.active) ?? linked[0];

    // Keep the student in the URL as the user moves between tabs.
    const withStudent = (to: string) => (studentId ? `${to}?student=${studentId}` : to);

    return (
        <div className="min-h-screen bg-bg">
            <header className="sticky top-0 z-20 border-b border-border bg-bg/85 backdrop-blur-md">
                <div className="mx-auto flex h-16 max-w-[1100px] items-center gap-3 px-4 sm:px-6">
                    <div className="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-brand-600 text-white shadow-[var(--shadow-soft)]">
                        <GraduationCap size={19} strokeWidth={2.4} />
                    </div>
                    <div className="min-w-0 leading-tight">
                        <div className="truncate font-display text-[15.5px] font-extrabold tracking-tight text-fg">
                            {profile?.branch.name ?? 'Student Portal'}
                        </div>
                        <div className="text-[10.5px] font-medium uppercase tracking-[0.14em] text-faint">
                            Guardian access
                        </div>
                    </div>

                    <div className="ml-auto flex items-center gap-2">
                        {/* Only a guardian with more than one child ever sees a switcher. */}
                        {linked.length > 1 && (
                            <select
                                value={active?.student_id ?? ''}
                                onChange={(e) => setStudent(Number(e.target.value))}
                                aria-label="Choose student"
                                className="max-w-[190px] rounded-xl border border-border-strong bg-surface px-3 py-2 text-[13px] font-medium text-fg outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-500/25"
                            >
                                {linked.map((s) => (
                                    <option key={s.student_id} value={s.student_id}>{s.name}</option>
                                ))}
                            </select>
                        )}
                        <IconButton aria-label="Toggle theme" onClick={toggle}>
                            {theme === 'dark' ? <Sun size={18} /> : <Moon size={18} />}
                        </IconButton>
                        <IconButton aria-label="Sign out" onClick={() => logout()}><LogOut size={18} /></IconButton>
                    </div>
                </div>

                <nav className="mx-auto max-w-[1100px] overflow-x-auto px-4 sm:px-6">
                    <div className="flex gap-1 pb-2">
                        {nav.map((item) => {
                            const isActive = item.end
                                ? location.pathname === item.to
                                : location.pathname.startsWith(item.to);

                            return (
                                <NavLink
                                    key={item.to}
                                    to={withStudent(item.to)}
                                    end={item.end}
                                    className={cn(
                                        'flex shrink-0 items-center gap-2 rounded-xl px-3 py-2 text-[13.5px] font-medium transition-colors',
                                        isActive
                                            ? 'bg-brand-600 text-white shadow-[var(--shadow-soft)]'
                                            : 'text-muted hover:bg-surface-2 hover:text-fg',
                                    )}
                                >
                                    <item.icon size={16} strokeWidth={2.1} />
                                    {item.label}
                                </NavLink>
                            );
                        })}
                    </div>
                </nav>
            </header>

            <main className="mx-auto max-w-[1100px] px-4 py-6 sm:px-6">{children}</main>
        </div>
    );
}
