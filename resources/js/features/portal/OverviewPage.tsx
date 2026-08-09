import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { CalendarCheck, Loader2, Trophy, Wallet } from 'lucide-react';
import { Badge, Card } from '@/components/ui';
import { formatDate } from '@/lib/format';
import { getAttendance, getDues, getProfile, listNotices, listResults } from './api';
import { useActiveStudent } from './useActiveStudent';

export default function PortalOverviewPage() {
    const [studentId] = useActiveStudent();

    const { data: profile, isLoading } = useQuery({
        queryKey: ['portal-profile', studentId],
        queryFn: () => getProfile(studentId),
    });
    const { data: dues } = useQuery({ queryKey: ['portal-dues', studentId], queryFn: () => getDues(studentId) });
    const { data: attendance } = useQuery({
        queryKey: ['portal-attendance', 'month', studentId],
        queryFn: () => getAttendance({ studentId }),
    });
    const { data: results } = useQuery({ queryKey: ['portal-results', studentId], queryFn: () => listResults(studentId) });
    const { data: notices } = useQuery({ queryKey: ['portal-notices', studentId], queryFn: () => listNotices(studentId) });

    if (isLoading || !profile) {
        return (
            <div className="flex items-center justify-center gap-2 py-24 text-muted">
                <Loader2 size={18} className="animate-spin" /> Loading…
            </div>
        );
    }

    const student = profile.student;
    const latest = results?.[0];

    return (
        <div className="space-y-5">
            {/* Identity card */}
            <Card>
                <div className="flex flex-wrap items-center gap-4 p-5">
                    <div className="grid h-16 w-16 shrink-0 place-items-center overflow-hidden rounded-2xl bg-brand-100 text-[20px] font-bold text-brand-700 dark:bg-brand-500/15 dark:text-brand-300">
                        {student.photo_path
                            ? <img src={student.photo_path} alt="" className="h-full w-full object-cover" />
                            : student.name.slice(0, 2).toUpperCase()}
                    </div>
                    <div className="min-w-0 flex-1">
                        <h1 className="truncate text-[20px] font-bold tracking-tight text-fg">{student.name}</h1>
                        <p className="mt-0.5 text-[13.5px] text-muted">
                            {profile.enrollment?.class_label ?? 'Not currently enrolled'}
                            {profile.enrollment?.roll && <> · Roll {profile.enrollment.roll}</>}
                        </p>
                        <p className="mt-1 font-mono text-[12px] text-faint">{student.student_uid}</p>
                    </div>
                    <Badge tone={student.status === 'active' ? 'success' : 'neutral'}>{student.status}</Badge>
                </div>
            </Card>

            {/* The three numbers a guardian actually opens this for */}
            <div className="grid gap-4 sm:grid-cols-3">
                <StatCard
                    to="/portal/fees"
                    studentId={studentId}
                    icon={<Wallet size={17} />}
                    label="Outstanding fees"
                    value={dues ? `৳${dues.total_due.toFixed(2)}` : '—'}
                    tone={dues && dues.total_due > 0 ? 'warning' : 'success'}
                    caption={dues && dues.total_due > 0 ? `${dues.dues.length} unpaid item${dues.dues.length === 1 ? '' : 's'}` : 'Nothing due'}
                />
                <StatCard
                    to="/portal/attendance"
                    studentId={studentId}
                    icon={<CalendarCheck size={17} />}
                    label="Attendance this month"
                    value={attendance?.summary.percentage !== null && attendance?.summary.percentage !== undefined
                        ? `${attendance.summary.percentage}%`
                        : '—'}
                    tone={attendance && attendance.summary.absent > 0 ? 'warning' : 'success'}
                    caption={attendance ? `${attendance.summary.absent} absent of ${attendance.summary.marked_days} marked` : 'Not marked yet'}
                />
                <StatCard
                    to="/portal/results"
                    studentId={studentId}
                    icon={<Trophy size={17} />}
                    label="Latest result"
                    value={latest ? `GPA ${latest.gpa.toFixed(2)}` : '—'}
                    tone={latest && !latest.is_pass ? 'danger' : 'brand'}
                    caption={latest?.exam_name ?? 'No published results yet'}
                />
            </div>

            <div className="grid gap-5 lg:grid-cols-2">
                {/* Notices */}
                <Card>
                    <div className="px-5 pb-1 pt-5">
                        <h2 className="text-[15px] font-semibold text-fg">Notices</h2>
                    </div>
                    <div className="px-5 pb-5">
                        {!notices?.length ? (
                            <p className="py-6 text-center text-[13.5px] text-muted">No notices right now.</p>
                        ) : (
                            <ul className="divide-y divide-border">
                                {notices.slice(0, 5).map((n) => (
                                    <li key={n.id} className="flex items-start gap-2.5 py-3">
                                        {n.is_important && <Badge tone="danger" size="sm">Important</Badge>}
                                        <div className="min-w-0">
                                            <div className="truncate text-[13.5px] font-medium text-fg">{n.title}</div>
                                            <div className="text-[12px] text-faint">{formatDate(n.notice_date)}</div>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                </Card>

                {/* Contacts on file — the thing guardians most often need corrected */}
                <Card>
                    <div className="px-5 pb-1 pt-5">
                        <h2 className="text-[15px] font-semibold text-fg">On file</h2>
                        <p className="text-[12.5px] text-muted">Ask the office to update anything that has changed</p>
                    </div>
                    <div className="space-y-2.5 px-5 pb-5 pt-3 text-[13.5px]">
                        <Detail label="Father" value={student.fathers_name} />
                        <Detail label="Mother" value={student.mothers_name} />
                        <Detail label="Mobile" value={student.mobile} />
                        <Detail label="Date of birth" value={formatDate(student.dob)} />
                        <Detail label="Blood group" value={student.blood_group} />

                        {/* Guardian rows are contact records, not a second copy of the parents'
                            names — kept under their own heading so they don't read as duplicates. */}
                        {profile.guardians.length > 0 && (
                            <div className="space-y-2.5 border-t border-border pt-2.5">
                                <div className="text-[11px] font-semibold uppercase tracking-wide text-faint">
                                    Emergency contacts
                                </div>
                                {profile.guardians.map((g, i) => (
                                    <Detail
                                        key={i}
                                        label={(g.relationship ?? 'Guardian').replace(/^./, (c) => c.toUpperCase())}
                                        value={[g.name, g.mobile].filter(Boolean).join(' · ')}
                                    />
                                ))}
                            </div>
                        )}
                    </div>
                </Card>
            </div>
        </div>
    );
}

function StatCard({
    to, studentId, icon, label, value, caption, tone,
}: {
    to: string;
    studentId?: number;
    icon: React.ReactNode;
    label: string;
    value: string;
    caption: string;
    tone: 'brand' | 'success' | 'warning' | 'danger';
}) {
    const tones = {
        brand: 'text-brand-600 dark:text-brand-400',
        success: 'text-emerald-600 dark:text-emerald-400',
        warning: 'text-amber-600 dark:text-amber-400',
        danger: 'text-rose-600 dark:text-rose-400',
    } as const;

    return (
        <Link to={studentId ? `${to}?student=${studentId}` : to} className="block">
            <Card className="h-full transition-colors hover:border-border-strong">
                <div className="p-5">
                    <div className="flex items-center gap-2 text-[12.5px] font-medium text-muted">
                        <span className={tones[tone]}>{icon}</span>
                        {label}
                    </div>
                    <div className="tnum mt-2 text-[26px] font-bold tracking-tight text-fg">{value}</div>
                    <div className="mt-0.5 text-[12.5px] text-faint">{caption}</div>
                </div>
            </Card>
        </Link>
    );
}

function Detail({ label, value }: { label: string; value?: string | null }) {
    return (
        <div className="flex justify-between gap-4">
            <span className="text-muted">{label}</span>
            <span className="truncate font-medium text-fg">{value || '—'}</span>
        </div>
    );
}
