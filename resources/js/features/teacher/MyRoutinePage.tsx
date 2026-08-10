import { useQuery } from '@tanstack/react-query';
import { Card, CardHeader, Badge } from '@/components/ui';
import { cn } from '@/lib/cn';
import { myRoutine, DAY_NAMES, type MyRoutineRow } from './api';

/**
 * My timetable for the week.
 *
 * Grouped by day rather than drawn as a period×day grid: a teacher's slots are sparse, and a grid
 * of mostly-empty cells is harder to read on a phone than a short list per day — which is where
 * this is most often opened.
 */
export default function MyRoutinePage() {
    const { data = [], isLoading, isError } = useQuery({ queryKey: ['me', 'routine'], queryFn: myRoutine, retry: false });

    const today = new Date().getDay();

    const byDay = DAY_NAMES.map((name, day) => ({
        day,
        name,
        rows: data
            .filter((r) => r.day_of_week === day)
            .sort((a, b) => (a.start_time ?? '').localeCompare(b.start_time ?? '')),
    })).filter((d) => d.rows.length > 0);

    return (
        <div className="space-y-6">
            <div>
                <h1 className="text-[26px] font-bold tracking-tight text-fg">My timetable</h1>
                <p className="mt-1 text-[14px] text-muted">Every period assigned to you this week.</p>
            </div>

            {isError && (
                <Card className="p-5 text-[13.5px] text-rose-600 dark:text-rose-400">
                    Your timetable could not be loaded.
                </Card>
            )}

            {!isLoading && byDay.length === 0 && !isError && (
                <Card className="px-6 py-16 text-center text-[13.5px] text-faint">
                    You have no periods on the routine yet.
                </Card>
            )}

            <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                {byDay.map((d) => (
                    <Card key={d.day} className={cn(d.day === today && 'ring-1 ring-brand-500/40')}>
                        <CardHeader
                            title={d.name}
                            subtitle={`${d.rows.length} period${d.rows.length === 1 ? '' : 's'}`}
                            action={d.day === today ? <Badge tone="brand">Today</Badge> : undefined}
                        />
                        <ul className="space-y-2 px-5 pb-5">
                            {d.rows.map((r: MyRoutineRow) => (
                                <li key={r.id} className="flex items-center gap-3 rounded-xl border border-border bg-surface-2/40 p-3">
                                    <div className="w-[86px] shrink-0 text-[12px] font-semibold text-brand-600 dark:text-brand-400">
                                        {r.start_time?.slice(0, 5)}–{r.end_time?.slice(0, 5)}
                                    </div>
                                    <div className="min-w-0">
                                        <div className="truncate text-[13.5px] font-medium text-fg">{r.subject}</div>
                                        <div className="text-[12px] text-faint">
                                            {r.class}{r.room_no ? ` · Room ${r.room_no}` : ''}
                                        </div>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </Card>
                ))}
            </div>
        </div>
    );
}
