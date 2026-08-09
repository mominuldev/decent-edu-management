import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { ChevronLeft, ChevronRight, Loader2 } from 'lucide-react';
import { Badge, Card, IconButton, type Tone } from '@/components/ui';
import { getAttendance } from './api';
import { useActiveStudent } from './useActiveStudent';

const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June',
    'July', 'August', 'September', 'October', 'November', 'December'];

const statusTone: Record<string, Tone> = {
    present: 'success',
    late: 'warning',
    absent: 'danger',
    leave: 'sky',
};

/** `YYYY-MM-DD` without going through Date, so a local timezone can't shift the day. */
function iso(year: number, month: number, day: number): string {
    return `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
}

export default function PortalAttendancePage() {
    const [studentId] = useActiveStudent();
    const today = new Date();
    const [cursor, setCursor] = useState({ year: today.getFullYear(), month: today.getMonth() });

    const daysInMonth = new Date(cursor.year, cursor.month + 1, 0).getDate();
    const from = iso(cursor.year, cursor.month, 1);
    const to = iso(cursor.year, cursor.month, daysInMonth);

    const { data, isLoading } = useQuery({
        queryKey: ['portal-attendance', from, to, studentId],
        queryFn: () => getAttendance({ from, to, studentId }),
    });

    const byDate = new Map((data?.days ?? []).map((d) => [d.date, d]));
    const holidays = new Map((data?.holidays ?? []).map((h) => [h.date, h.title]));
    const leadingBlanks = new Date(cursor.year, cursor.month, 1).getDay();

    function shift(delta: number) {
        setCursor((c) => {
            const next = new Date(c.year, c.month + delta, 1);
            return { year: next.getFullYear(), month: next.getMonth() };
        });
    }

    return (
        <div className="space-y-5">
            <Card>
                <div className="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                    <div>
                        <h1 className="text-[16px] font-semibold text-fg">Attendance</h1>
                        <p className="text-[12.5px] text-muted">{MONTHS[cursor.month]} {cursor.year}</p>
                    </div>
                    <div className="flex items-center gap-1">
                        <IconButton aria-label="Previous month" onClick={() => shift(-1)}><ChevronLeft size={18} /></IconButton>
                        <IconButton aria-label="Next month" onClick={() => shift(1)}><ChevronRight size={18} /></IconButton>
                    </div>
                </div>

                {/* Summary first — most guardians want the number, not the grid. */}
                <div className="grid grid-cols-2 gap-px border-y border-border bg-border sm:grid-cols-5">
                    <Stat label="Present" value={data?.summary.present ?? 0} />
                    <Stat label="Late" value={data?.summary.late ?? 0} />
                    <Stat label="Absent" value={data?.summary.absent ?? 0} tone="danger" />
                    <Stat label="Leave" value={data?.summary.leave ?? 0} />
                    <Stat
                        label="Attendance"
                        value={data?.summary.percentage !== null && data?.summary.percentage !== undefined
                            ? `${data.summary.percentage}%`
                            : '—'}
                        emphasis
                    />
                </div>

                <div className="p-5">
                    {isLoading ? (
                        <div className="flex items-center justify-center gap-2 py-12 text-muted">
                            <Loader2 size={18} className="animate-spin" /> Loading…
                        </div>
                    ) : (
                        <>
                            <div className="grid grid-cols-7 gap-1.5 text-center text-[11px] font-semibold uppercase tracking-wide text-faint">
                                {['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].map((d) => <div key={d} className="py-1">{d}</div>)}
                            </div>
                            <div className="mt-1 grid grid-cols-7 gap-1.5">
                                {Array.from({ length: leadingBlanks }, (_, i) => <div key={`blank-${i}`} />)}
                                {Array.from({ length: daysInMonth }, (_, i) => {
                                    const date = iso(cursor.year, cursor.month, i + 1);
                                    const record = byDate.get(date);
                                    const holiday = holidays.get(date);

                                    return (
                                        <div
                                            key={date}
                                            title={holiday ?? record?.status ?? 'Not marked'}
                                            className={[
                                                'aspect-square rounded-xl border p-1.5 text-left text-[12px]',
                                                record?.status === 'present' ? 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-500/25 dark:bg-emerald-500/10 dark:text-emerald-300'
                                                    : record?.status === 'absent' ? 'border-rose-200 bg-rose-50 text-rose-800 dark:border-rose-500/25 dark:bg-rose-500/10 dark:text-rose-300'
                                                        : record?.status === 'late' ? 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-500/25 dark:bg-amber-500/10 dark:text-amber-300'
                                                            : record?.status === 'leave' ? 'border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-500/25 dark:bg-sky-500/10 dark:text-sky-300'
                                                                : holiday ? 'border-border bg-surface-2 text-faint'
                                                                    : 'border-border text-faint',
                                            ].join(' ')}
                                        >
                                            <div className="tnum font-semibold">{i + 1}</div>
                                            {holiday && !record && <div className="truncate text-[10px]">Holiday</div>}
                                        </div>
                                    );
                                })}
                            </div>
                        </>
                    )}
                </div>
            </Card>

            {(data?.days.length ?? 0) > 0 && (
                <Card>
                    <div className="px-5 pb-1 pt-5">
                        <h2 className="text-[15px] font-semibold text-fg">Day by day</h2>
                    </div>
                    <div className="overflow-x-auto px-5 pb-5 pt-3">
                        <table className="w-full text-left text-[13.5px]">
                            <tbody>
                                {data!.days.map((d) => (
                                    <tr key={d.date} className="border-b border-border last:border-0">
                                        <td className="py-2.5 text-muted">{d.date}</td>
                                        <td className="py-2.5">
                                            <Badge tone={statusTone[d.status] ?? 'neutral'} size="sm">{d.status}</Badge>
                                        </td>
                                        <td className="py-2.5 text-muted">{d.in_time ?? ''}</td>
                                        <td className="py-2.5 text-muted">{d.remarks ?? ''}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </Card>
            )}
        </div>
    );
}

function Stat({ label, value, tone, emphasis }: { label: string; value: number | string; tone?: 'danger'; emphasis?: boolean }) {
    return (
        <div className="bg-surface px-4 py-3.5">
            <div className="text-[11px] font-semibold uppercase tracking-wide text-faint">{label}</div>
            <div className={[
                'tnum mt-0.5 font-bold',
                emphasis ? 'text-[20px]' : 'text-[18px]',
                tone === 'danger' && value !== 0 ? 'text-rose-600 dark:text-rose-400' : 'text-fg',
            ].join(' ')}>
                {value}
            </div>
        </div>
    );
}
