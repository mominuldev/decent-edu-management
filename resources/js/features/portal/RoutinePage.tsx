import { useQuery } from '@tanstack/react-query';
import { Loader2 } from 'lucide-react';
import { Card } from '@/components/ui';
import { formatDate } from '@/lib/format';
import { DAY_NAMES, getRoutine } from './api';
import { useActiveStudent } from './useActiveStudent';

export default function PortalRoutinePage() {
    const [studentId] = useActiveStudent();

    const { data, isLoading } = useQuery({
        queryKey: ['portal-routine', studentId],
        queryFn: () => getRoutine(studentId),
    });

    if (isLoading) {
        return (
            <div className="flex items-center justify-center gap-2 py-24 text-muted">
                <Loader2 size={18} className="animate-spin" /> Loading…
            </div>
        );
    }

    const periods = data?.periods ?? [];
    const entries = data?.entries ?? [];

    // Only render days that actually have classes — a six-day week with two blank rows reads worse
    // than a four-day one.
    const activeDays = [...new Set(entries.map((e) => e.day_of_week))].sort((a, b) => a - b);
    const cell = (day: number, periodId: number) => entries.find((e) => e.day_of_week === day && e.period_id === periodId);

    return (
        <div className="space-y-5">
            <Card>
                <div className="px-5 pb-1 pt-5">
                    <h1 className="text-[16px] font-semibold text-fg">Class routine</h1>
                    <p className="text-[12.5px] text-muted">{data?.class_label ?? 'No class assigned'}</p>
                </div>

                <div className="mt-4 overflow-x-auto border-t border-border">
                    {periods.length === 0 || activeDays.length === 0 ? (
                        <p className="py-14 text-center text-[13.5px] text-muted">No routine has been published yet.</p>
                    ) : (
                        <table className="w-full min-w-[720px] text-left text-[13px]">
                            <thead>
                                <tr className="border-b border-border text-[11px] uppercase tracking-wide text-faint">
                                    <th className="px-5 py-2.5 font-semibold">Day</th>
                                    {periods.map((p) => (
                                        <th key={p.id} className="px-3 py-2.5 font-semibold">
                                            {p.name}
                                            {p.start_time && <div className="mt-0.5 font-normal normal-case tracking-normal text-faint">{p.start_time}</div>}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {activeDays.map((day) => (
                                    <tr key={day} className="border-b border-border last:border-0">
                                        <td className="px-5 py-3 font-medium text-fg">{DAY_NAMES[day] ?? `Day ${day}`}</td>
                                        {periods.map((p) => {
                                            const entry = cell(day, p.id);
                                            return (
                                                <td key={p.id} className="px-3 py-3 align-top">
                                                    {entry ? (
                                                        <>
                                                            <div className="font-medium text-fg">{entry.subject}</div>
                                                            {entry.teacher && <div className="text-[12px] text-muted">{entry.teacher}</div>}
                                                            {entry.room && <div className="text-[11.5px] text-faint">Room {entry.room}</div>}
                                                        </>
                                                    ) : (
                                                        <span className="text-faint">—</span>
                                                    )}
                                                </td>
                                            );
                                        })}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </div>
            </Card>

            {(data?.exams.length ?? 0) > 0 && (
                <Card>
                    <div className="px-5 pb-1 pt-5">
                        <h2 className="text-[15px] font-semibold text-fg">Exam dates</h2>
                    </div>
                    <div className="overflow-x-auto px-5 pb-5 pt-3">
                        <table className="w-full min-w-[480px] text-left text-[13.5px]">
                            <tbody>
                                {data!.exams.map((e, i) => (
                                    <tr key={i} className="border-b border-border last:border-0">
                                        <td className="py-2.5 font-medium text-fg">{e.subject}</td>
                                        <td className="py-2.5 text-muted">{e.exam}</td>
                                        <td className="py-2.5 text-muted">{formatDate(e.date)}</td>
                                        <td className="py-2.5 text-muted">
                                            {[e.start_time, e.end_time].filter(Boolean).join(' – ')}
                                        </td>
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
