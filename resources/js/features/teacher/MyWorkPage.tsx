import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { CalendarCheck, ClipboardList, BookOpen, Users, Clock, AlertCircle } from 'lucide-react';
import { Card, CardHeader, Badge, Button } from '@/components/ui';
import { toApiError } from '@/lib/api';
import {
    myProfile, myClasses, myPendingAttendance, myMarkEntry, myRoutine, DAY_NAMES,
} from './api';

/**
 * The teacher's home: what they personally have to do today.
 *
 * Before this screen a teacher who logged in had no "my" anything — every page asked them to pick
 * a class from the full branch-wide list, and the per-teacher routine endpoint wanted their own
 * numeric employee id.
 */
export default function MyWorkPage() {
    const profile = useQuery({ queryKey: ['me', 'profile'], queryFn: myProfile, retry: false });
    const classes = useQuery({ queryKey: ['me', 'classes'], queryFn: myClasses, retry: false });
    const pending = useQuery({ queryKey: ['me', 'attendance-pending'], queryFn: myPendingAttendance, retry: false });
    const marks = useQuery({ queryKey: ['me', 'mark-entry'], queryFn: myMarkEntry, retry: false });
    const routine = useQuery({ queryKey: ['me', 'routine'], queryFn: myRoutine, retry: false });

    // A login with no employment record gets a 409 naming the fix — show it rather than an empty
    // page that looks broken.
    if (profile.isError) {
        return (
            <Card className="grid place-items-center px-6 py-16 text-center">
                <div className="grid h-12 w-12 place-items-center rounded-2xl bg-amber-50 text-amber-600 dark:bg-amber-500/10 dark:text-amber-400">
                    <AlertCircle size={24} />
                </div>
                <h2 className="mt-4 text-[17px] font-semibold text-fg">Your login isn’t linked to a staff record</h2>
                <p className="mt-1 max-w-md text-[13.5px] text-muted">{toApiError(profile.error).message}</p>
            </Card>
        );
    }

    const today = new Date().getDay();
    const todayPeriods = (routine.data ?? [])
        .filter((r) => r.day_of_week === today)
        .sort((a, b) => (a.start_time ?? '').localeCompare(b.start_time ?? ''));

    const name = profile.data?.employee.name.split(' ')[0] ?? 'there';

    return (
        <div className="space-y-6">
            <div>
                <h1 className="text-[26px] font-bold tracking-tight text-fg">My work</h1>
                <p className="mt-1 text-[14px] text-muted">
                    {profile.data
                        ? <>Welcome back, <span className="font-semibold text-fg">{name}</span> — {profile.data.employee.designation ?? 'Staff'}.</>
                        : 'Loading your classes…'}
                </p>
            </div>

            <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <Stat icon={BookOpen} label="Classes" value={profile.data?.counts.classes ?? 0} />
                <Stat icon={ClipboardList} label="Subjects" value={profile.data?.counts.subjects ?? 0} />
                <Stat icon={Clock} label="Periods today" value={profile.data?.counts.periods_today ?? 0} />
            </div>

            {(pending.data?.length ?? 0) > 0 && (
                <Card className="border-amber-200 dark:border-amber-500/25">
                    <CardHeader
                        title="Registers still to take"
                        subtitle="Classes you are the class teacher of"
                        action={<Badge tone="warning">{pending.data!.length}</Badge>}
                    />
                    <div className="space-y-2 px-5 pb-5">
                        {pending.data!.map((p) => (
                            <div
                                key={p.class_config_id}
                                className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-surface-2/40 px-4 py-3"
                            >
                                <div className="text-[13.5px] text-fg">
                                    <span className="font-semibold">
                                        {classes.data?.find((c) => c.class_config_id === p.class_config_id)?.class
                                            ?? `Class ${p.class_config_id}`}
                                    </span>
                                    <span className="ml-2 text-muted">{p.remaining} of {p.enrolled} unmarked</span>
                                </div>
                                <Link to={`/attendance?class_config_id=${p.class_config_id}`}>
                                    <Button variant="outline"><CalendarCheck size={15} /> Take attendance</Button>
                                </Link>
                            </div>
                        ))}
                    </div>
                </Card>
            )}

            <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                <Card>
                    <CardHeader title="Today’s periods" subtitle={DAY_NAMES[today]} />
                    {todayPeriods.length === 0 ? (
                        <Empty>Nothing scheduled for you today.</Empty>
                    ) : (
                        <ul className="space-y-2 px-5 pb-5">
                            {todayPeriods.map((p) => (
                                <li key={p.id} className="flex items-center gap-3 rounded-xl border border-border bg-surface-2/40 p-3">
                                    <div className="w-[86px] shrink-0 text-[12px] font-semibold text-brand-600 dark:text-brand-400">
                                        {p.start_time?.slice(0, 5)}–{p.end_time?.slice(0, 5)}
                                    </div>
                                    <div className="min-w-0">
                                        <div className="truncate text-[13.5px] font-medium text-fg">{p.subject}</div>
                                        <div className="text-[12px] text-faint">
                                            {p.class}{p.room_no ? ` · Room ${p.room_no}` : ''}
                                        </div>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>

                <Card>
                    <CardHeader title="Marks to enter" subtitle="Exams configured for your subjects" />
                    {(marks.data?.length ?? 0) === 0 ? (
                        <Empty>No exams are awaiting your marks.</Empty>
                    ) : (
                        <ul className="space-y-2 px-5 pb-5">
                            {marks.data!.map((m) => (
                                <li
                                    key={`${m.exam_id}-${m.class_config_id}-${m.subject_id}`}
                                    className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-border bg-surface-2/40 p-3"
                                >
                                    <div className="min-w-0">
                                        <div className="truncate text-[13.5px] font-medium text-fg">{m.subject} — {m.class}</div>
                                        <div className="text-[12px] text-faint">{m.exam} · {m.components} component{m.components === 1 ? '' : 's'}</div>
                                    </div>
                                    <Link to={`/exams?tab=marks&class_config_id=${m.class_config_id}&exam_id=${m.exam_id}&subject_id=${m.subject_id}`}>
                                        <Button variant="ghost" className="text-brand-600 dark:text-brand-400">Enter</Button>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
            </div>

            <Card>
                <CardHeader
                    title="My classes"
                    subtitle="Subjects you teach, and where you are class teacher"
                    action={<Link to="/my/routine" className="text-[13px] font-semibold text-brand-600 dark:text-brand-400">Full timetable</Link>}
                />
                {(classes.data?.length ?? 0) === 0 ? (
                    <Empty>You have no subject assignments yet.</Empty>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[520px] text-left text-[13.5px]">
                            <thead>
                                <tr className="border-y border-border text-[11px] uppercase tracking-wide text-faint">
                                    <th className="px-5 py-2.5 font-semibold">Class</th>
                                    <th className="px-5 py-2.5 font-semibold">Subjects</th>
                                    <th className="px-5 py-2.5 font-semibold">Students</th>
                                    <th className="px-5 py-2.5 font-semibold">Role</th>
                                </tr>
                            </thead>
                            <tbody>
                                {classes.data!.map((c) => (
                                    <tr key={c.class_config_id} className="border-b border-border last:border-0 hover:bg-surface-2/50">
                                        <td className="px-5 py-3 font-medium text-fg">{c.class}</td>
                                        <td className="px-5 py-3 text-muted">{c.subjects.map((s) => s.name).join(', ')}</td>
                                        <td className="tnum px-5 py-3 text-muted">{c.student_count}</td>
                                        <td className="px-5 py-3">
                                            {c.is_class_teacher
                                                ? <Badge tone="brand"><Users size={12} /> Class teacher</Badge>
                                                : <span className="text-faint">Subject teacher</span>}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </Card>
        </div>
    );
}

function Stat({ icon: Icon, label, value }: { icon: typeof BookOpen; label: string; value: number }) {
    return (
        <Card className="flex items-center gap-4 p-5">
            <div className="grid h-11 w-11 place-items-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-400">
                <Icon size={21} strokeWidth={2.1} />
            </div>
            <div>
                <div className="text-[13px] font-medium text-muted">{label}</div>
                <div className="tnum font-display text-[24px] font-bold leading-none text-fg">{value}</div>
            </div>
        </Card>
    );
}

function Empty({ children }: { children: React.ReactNode }) {
    return <div className="px-5 py-10 text-center text-[13px] text-faint">{children}</div>;
}
