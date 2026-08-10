import { useMemo } from 'react';
import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import {
    ResponsiveContainer, AreaChart, Area, XAxis, YAxis, CartesianGrid, Tooltip,
    BarChart, Bar, Legend,
} from 'recharts';
import {
    Users, CalendarCheck, Wallet, TrendingDown, Loader2,
    UserPlus, ClipboardList, MessageSquare, ReceiptText,
} from 'lucide-react';
import { Card, CardHeader, Badge } from '@/components/ui';
import { useAuth } from '@/features/auth/AuthProvider';
import { cn, num, money } from '@/lib/cn';
import { AttentionPanel } from './AttentionPanel';
import { dashboardSummary, type DashboardSummary } from './api';

const chartTooltip = {
    contentStyle: {
        background: 'var(--surface)', border: '1px solid var(--border)',
        borderRadius: '12px', boxShadow: 'var(--shadow-pop)', fontSize: 12,
    },
    labelStyle: { color: 'var(--muted)', fontWeight: 600, marginBottom: 2 },
    itemStyle: { color: 'var(--fg)' },
} as const;

const quickActions = [
    { label: 'Register student', icon: UserPlus, to: '/students/new' },
    { label: 'Collect fee', icon: ReceiptText, to: '/fees?tab=collect' },
    { label: 'Input marks', icon: ClipboardList, to: '/exams?tab=marks' },
    { label: 'Send SMS', icon: MessageSquare, to: '/messaging' },
];

/** `2026-08-05` → `5 Aug`. Rendered on chart axes, so it stays short. */
function shortDate(iso: string) {
    const d = new Date(iso + 'T00:00:00');
    return d.toLocaleDateString(undefined, { day: 'numeric', month: 'short' });
}

/** `2026-08` → `Aug`. */
function shortMonth(ym: string) {
    const [y, m] = ym.split('-');
    return new Date(Number(y), Number(m) - 1, 1).toLocaleDateString(undefined, { month: 'short' });
}

function greeting() {
    const h = new Date().getHours();
    if (h < 12) return 'Good morning';
    if (h < 17) return 'Good afternoon';
    return 'Good evening';
}

/**
 * A stat card shows a number and, where a genuine history exists, a sparkline of it.
 *
 * There is deliberately no percentage-change badge: nothing in the payload supports one for
 * students or outstanding dues, and inventing a "+4.2%" is how this page came to be reporting
 * 1,284 students and a fabricated daily collection to every branch in the first place.
 */
function StatCard({
    label, value, sub, icon: Icon, spark, tone = 'brand', isMoney,
}: {
    label: string;
    value: number;
    sub?: string;
    icon: typeof Users;
    spark?: number[];
    tone?: 'brand' | 'warning';
    isMoney?: boolean;
}) {
    const warn = tone === 'warning';
    return (
        <Card className="p-5">
            <div className="flex items-start justify-between">
                <div className={cn(
                    'grid h-11 w-11 place-items-center rounded-xl',
                    warn ? 'bg-amber-50 text-amber-600 dark:bg-amber-500/10 dark:text-amber-400'
                        : 'bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-400',
                )}>
                    <Icon size={21} strokeWidth={2.1} />
                </div>
                {spark && spark.length > 1 && <Sparkline points={spark} tone={warn ? '#f59e0b' : '#10b981'} />}
            </div>
            <div className="mt-4 text-[13px] font-medium text-muted">{label}</div>
            <div className="mt-1 tnum font-display text-[28px] font-bold leading-none text-fg">
                {isMoney ? money(value) : num(value)}
            </div>
            {sub && <div className="mt-1 text-[12px] text-faint">{sub}</div>}
        </Card>
    );
}

function Sparkline({ points, tone }: { points: number[]; tone: string }) {
    const w = 96, h = 32, min = Math.min(...points), max = Math.max(...points);
    const span = max - min || 1;
    const step = w / (points.length - 1);
    const d = points
        .map((p, i) => `${i === 0 ? 'M' : 'L'}${(i * step).toFixed(1)},${(h - ((p - min) / span) * h).toFixed(1)}`)
        .join(' ');
    return (
        <svg width={w} height={h} className="overflow-visible" aria-hidden>
            <path d={d} fill="none" stroke={tone} strokeWidth={2} strokeLinecap="round" strokeLinejoin="round" />
            <circle cx={w} cy={h - ((points[points.length - 1] - min) / span) * h} r={2.6} fill={tone} />
        </svg>
    );
}

/** What a panel shows before there is anything to show. Never sample data. */
function Empty({ children }: { children: React.ReactNode }) {
    return (
        <div className="grid min-h-[140px] place-items-center px-5 py-8 text-center text-[13px] text-faint">
            {children}
        </div>
    );
}

export default function DashboardPage() {
    const { session } = useAuth();
    const firstName = session?.user.name.split(' ')[0] ?? 'there';
    const branchName = session?.active_branch?.name ?? 'your branch';

    const { data, isLoading, isError } = useQuery({
        queryKey: ['dashboard'],
        queryFn: dashboardSummary,
    });

    const today = useMemo(
        () => new Date().toLocaleDateString(undefined, { weekday: 'long', day: 'numeric', month: 'long' }),
        [],
    );

    const trend = useMemo(
        () => (data?.attendance_trend ?? []).map((p) => ({ ...p, label: shortDate(p.date) })),
        [data],
    );
    const collection = useMemo(
        () => (data?.collection_by_month ?? []).map((c) => ({ ...c, label: shortMonth(c.month) })),
        [data],
    );

    // Only from real history — no series, no sparkline.
    const presentSpark = trend.map((p) => p.present);
    const collectionSpark = collection.map((c) => c.amount);
    const averagePresent = attendanceAverage(data);

    return (
        <div className="space-y-6">
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 className="text-[26px] font-bold tracking-tight text-fg">{greeting()}, {firstName} 👋</h1>
                    <p className="mt-1 text-[14px] text-muted">
                        Here’s what’s happening at <span className="font-semibold text-fg">{branchName}</span> today, {today}.
                    </p>
                </div>
                {isLoading && <Loader2 size={18} className="animate-spin text-faint" />}
            </div>

            <AttentionPanel />

            {isError && (
                <Card className="p-5 text-[13.5px] text-rose-600 dark:text-rose-400">
                    The dashboard could not be loaded. Refresh to try again.
                </Card>
            )}

            {/* KPI row */}
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard label="Total Students" value={data?.total_students ?? 0} icon={Users} />
                <StatCard
                    label="Present Today"
                    value={data?.present_today ?? 0}
                    sub={averagePresent !== null ? `${averagePresent}% average attendance` : undefined}
                    icon={CalendarCheck}
                    spark={presentSpark}
                />
                <StatCard label="Today’s Collection" value={data?.collection_today ?? 0} isMoney icon={Wallet} spark={collectionSpark} />
                <StatCard label="Outstanding Dues" value={data?.outstanding_dues ?? 0} isMoney icon={TrendingDown} tone="warning" />
            </div>

            {/* charts row */}
            <div className="grid grid-cols-1 gap-4 lg:grid-cols-3">
                <Card className="lg:col-span-2">
                    <CardHeader
                        title="Attendance trend"
                        subtitle="Present vs absent on each marked school day"
                        action={averagePresent !== null ? <Badge tone="success">{averagePresent}% avg</Badge> : undefined}
                    />
                    {trend.length === 0 ? (
                        <Empty>No attendance has been marked yet.</Empty>
                    ) : (
                        <div className="px-2 pb-3 pt-4">
                            <ResponsiveContainer width="100%" height={260}>
                                <AreaChart data={trend} margin={{ top: 4, right: 12, left: -14, bottom: 0 }}>
                                    <defs>
                                        <linearGradient id="gPresent" x1="0" y1="0" x2="0" y2="1">
                                            <stop offset="0%" stopColor="#5343e0" stopOpacity={0.32} />
                                            <stop offset="100%" stopColor="#5343e0" stopOpacity={0} />
                                        </linearGradient>
                                    </defs>
                                    <CartesianGrid strokeDasharray="3 3" stroke="var(--border)" vertical={false} />
                                    <XAxis dataKey="label" tick={{ fontSize: 11, fill: 'var(--faint)' }} tickLine={false} axisLine={false} />
                                    <YAxis allowDecimals={false} tick={{ fontSize: 11, fill: 'var(--faint)' }} tickLine={false} axisLine={false} />
                                    <Tooltip {...chartTooltip} />
                                    <Legend wrapperStyle={{ fontSize: 12, color: 'var(--muted)' }} iconType="circle" />
                                    <Area type="monotone" dataKey="present" name="Present" stroke="#5343e0" strokeWidth={2.5} fill="url(#gPresent)" />
                                    <Area type="monotone" dataKey="absent" name="Absent" stroke="#f43f5e" strokeWidth={2} fill="none" />
                                </AreaChart>
                            </ResponsiveContainer>
                        </div>
                    )}
                </Card>

                <Card className="p-5">
                    <h3 className="text-[15px] font-semibold text-fg">Quick actions</h3>
                    <div className="mt-3 grid grid-cols-2 gap-2.5">
                        {quickActions.map((a) => (
                            <Link
                                key={a.label}
                                to={a.to}
                                className="flex flex-col items-start gap-2 rounded-xl border border-border bg-surface-2/50 p-3 text-left transition-colors hover:border-brand-300 hover:bg-brand-50/60 dark:hover:bg-brand-500/10"
                            >
                                <span className="grid h-8 w-8 place-items-center rounded-lg bg-brand-100 text-brand-700 dark:bg-brand-500/15 dark:text-brand-300">
                                    <a.icon size={16} />
                                </span>
                                <span className="text-[12.5px] font-semibold text-fg">{a.label}</span>
                            </Link>
                        ))}
                    </div>
                </Card>
            </div>

            {/* second charts row */}
            <div className="grid grid-cols-1 gap-4 lg:grid-cols-3">
                <Card className="lg:col-span-2">
                    <CardHeader title="Enrollment by class" subtitle="Current enrolment, split by sex" />
                    {(data?.enrollment_by_class.length ?? 0) === 0 ? (
                        <Empty>No students are enrolled in this branch yet.</Empty>
                    ) : (
                        <div className="px-2 pb-3 pt-4">
                            <ResponsiveContainer width="100%" height={240}>
                                <BarChart data={data!.enrollment_by_class} margin={{ top: 4, right: 12, left: -14, bottom: 0 }} barCategoryGap="28%">
                                    <CartesianGrid strokeDasharray="3 3" stroke="var(--border)" vertical={false} />
                                    <XAxis dataKey="class" tick={{ fontSize: 11, fill: 'var(--faint)' }} tickLine={false} axisLine={false} />
                                    <YAxis allowDecimals={false} tick={{ fontSize: 11, fill: 'var(--faint)' }} tickLine={false} axisLine={false} />
                                    <Tooltip {...chartTooltip} cursor={{ fill: 'var(--surface-2)' }} />
                                    <Legend wrapperStyle={{ fontSize: 12, color: 'var(--muted)' }} iconType="circle" />
                                    <Bar dataKey="boys" name="Boys" fill="#5343e0" radius={[5, 5, 0, 0]} maxBarSize={26} />
                                    <Bar dataKey="girls" name="Girls" fill="#f59e0b" radius={[5, 5, 0, 0]} maxBarSize={26} />
                                </BarChart>
                            </ResponsiveContainer>
                        </div>
                    )}
                </Card>

                <Card>
                    <CardHeader title="Fee collection" subtitle="Monthly, last 6 months" />
                    {collection.length === 0 ? (
                        <Empty>Nothing has been collected in the last six months.</Empty>
                    ) : (
                        <div className="px-2 pb-3 pt-4">
                            <ResponsiveContainer width="100%" height={240}>
                                <BarChart data={collection} margin={{ top: 4, right: 12, left: -6, bottom: 0 }}>
                                    <CartesianGrid strokeDasharray="3 3" stroke="var(--border)" vertical={false} />
                                    <XAxis dataKey="label" tick={{ fontSize: 11, fill: 'var(--faint)' }} tickLine={false} axisLine={false} />
                                    <YAxis hide />
                                    <Tooltip {...chartTooltip} cursor={{ fill: 'var(--surface-2)' }} formatter={(v) => money(typeof v === 'number' ? v : Number(v) || 0)} />
                                    <Bar dataKey="amount" name="Collected" fill="#10b981" radius={[5, 5, 0, 0]} maxBarSize={30} />
                                </BarChart>
                            </ResponsiveContainer>
                        </div>
                    )}
                </Card>
            </div>

            {/* activity row */}
            <div className="grid grid-cols-1 gap-4 lg:grid-cols-3">
                <Card className="lg:col-span-2">
                    <CardHeader
                        title="Recent admissions"
                        subtitle="Latest applications"
                        action={<Link to="/admissions" className="text-[13px] font-semibold text-brand-600 dark:text-brand-400">View all</Link>}
                    />
                    {(data?.recent_admissions.length ?? 0) === 0 ? (
                        <Empty>No admission applications yet.</Empty>
                    ) : (
                        <div className="mt-3 overflow-x-auto">
                            <table className="w-full min-w-[420px] text-left text-[13.5px]">
                                <thead>
                                    <tr className="border-y border-border text-[11px] uppercase tracking-wide text-faint">
                                        <th className="px-5 py-2.5 font-semibold">Applicant</th>
                                        <th className="px-5 py-2.5 font-semibold">Applied</th>
                                        <th className="px-5 py-2.5 font-semibold">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {data!.recent_admissions.map((r) => (
                                        <tr key={r.id} className="border-b border-border last:border-0 hover:bg-surface-2/50">
                                            <td className="px-5 py-3 font-medium text-fg">{r.name}</td>
                                            <td className="px-5 py-3 text-muted">{r.applied_on ? shortDate(r.applied_on) : '—'}</td>
                                            <td className="px-5 py-3">
                                                <Badge tone={admissionTone(r.status)}>{r.status}</Badge>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Card>

                <div className="space-y-4">
                    <Card className="p-5">
                        <h3 className="text-[15px] font-semibold text-fg">Notices</h3>
                        {(data?.notices.length ?? 0) === 0 ? (
                            <p className="mt-3 text-[13px] text-faint">No notices have been published.</p>
                        ) : (
                            <ul className="mt-3 space-y-3">
                                {data!.notices.map((n) => (
                                    <li key={n.id} className="flex items-start gap-3">
                                        <span className={cn('mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full', n.is_important ? 'bg-rose-500' : 'bg-brand-500')} />
                                        <div className="min-w-0">
                                            <div className="text-[13px] font-medium leading-snug text-fg">{n.title}</div>
                                            <div className="mt-1 flex items-center gap-2">
                                                {n.is_important && <Badge tone="warning">Important</Badge>}
                                                <span className="text-[11.5px] text-faint">{n.published_at ? shortDate(n.published_at) : '—'}</span>
                                            </div>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                    <Card className="p-5">
                        <h3 className="text-[15px] font-semibold text-fg">Upcoming exams</h3>
                        {(data?.upcoming_exams.length ?? 0) === 0 ? (
                            <p className="mt-3 text-[13px] text-faint">No exams are scheduled.</p>
                        ) : (
                            <ul className="mt-3 space-y-2.5">
                                {data!.upcoming_exams.map((e) => (
                                    <li key={e.id} className="flex items-center gap-3 rounded-xl border border-border bg-surface-2/40 p-2.5">
                                        <div className="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-surface text-center">
                                            <span className="font-display text-[13px] font-bold leading-none text-brand-600 dark:text-brand-400">
                                                {e.date ? new Date(e.date + 'T00:00:00').getDate() : '—'}
                                            </span>
                                            <span className="text-[9px] uppercase text-faint">
                                                {e.date ? shortMonth(e.date.slice(0, 7)) : ''}
                                            </span>
                                        </div>
                                        <div className="min-w-0">
                                            <div className="truncate text-[13px] font-medium text-fg">{e.exam}</div>
                                            <div className="text-[11.5px] text-faint">
                                                {e.subject}{e.room ? ` · Room ${e.room}` : ''}
                                            </div>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                </div>
            </div>
        </div>
    );
}

/** Average present share across the marked days, or null when nothing has been marked. */
function attendanceAverage(data: DashboardSummary | undefined): number | null {
    const trend = data?.attendance_trend ?? [];
    const total = trend.reduce((sum, p) => sum + p.present + p.absent, 0);
    if (total === 0) return null;

    const present = trend.reduce((sum, p) => sum + p.present, 0);
    return Math.round((present / total) * 1000) / 10;
}

function admissionTone(status: string): 'success' | 'warning' | 'sky' | 'neutral' {
    const s = status.toLowerCase();
    if (s === 'admitted' || s === 'selected' || s === 'converted') return 'success';
    if (s === 'pending' || s === 'applied') return 'warning';
    if (s === 'waiting' || s === 'waitlisted') return 'sky';
    return 'neutral';
}
