import { useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { CalendarDays, ChevronLeft, ChevronRight, Loader2 } from 'lucide-react';
import { Card, Badge } from '@/components/ui';
import { cn } from '@/lib/cn';
import { getCalendar, type CalendarEntry, type CalendarSource } from './calendarApi';

const sourceStyle: Record<CalendarSource, { dot: string; tone: 'success' | 'brand' | 'warning'; label: string }> = {
    holiday: { dot: 'bg-rose-500', tone: 'warning', label: 'Holiday' },
    exam: { dot: 'bg-brand-500', tone: 'brand', label: 'Exam' },
    event: { dot: 'bg-emerald-500', tone: 'success', label: 'Event' },
};

const WEEKDAYS = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
const WEEKDAY_LABELS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

const iso = (d: Date) => d.toISOString().slice(0, 10);

/**
 * Holidays, exam dates and events in one month view. Each is owned by another module, so
 * every entry links back to where it is actually managed rather than being editable here.
 */
export function CalendarPanel() {
    const today = new Date();
    const [cursor, setCursor] = useState(new Date(today.getFullYear(), today.getMonth(), 1));

    const { from, to, days, leadingBlanks } = useMemo(() => {
        const first = new Date(cursor.getFullYear(), cursor.getMonth(), 1);
        const last = new Date(cursor.getFullYear(), cursor.getMonth() + 1, 0);

        return {
            from: iso(first),
            to: iso(last),
            days: Array.from({ length: last.getDate() }, (_, i) => new Date(cursor.getFullYear(), cursor.getMonth(), i + 1)),
            leadingBlanks: first.getDay(),
        };
    }, [cursor]);

    const { data, isLoading } = useQuery({
        queryKey: ['academic-calendar', from, to],
        queryFn: () => getCalendar(from, to),
    });

    // An entry can span days, so it is indexed onto every date it covers.
    const byDate = useMemo(() => {
        const map = new Map<string, CalendarEntry[]>();

        for (const entry of data?.entries ?? []) {
            const start = new Date(entry.start);
            const end = new Date(entry.end || entry.start);

            for (let d = new Date(start); d <= end; d.setDate(d.getDate() + 1)) {
                const key = iso(d);
                map.set(key, [...(map.get(key) ?? []), entry]);
            }
        }

        return map;
    }, [data]);

    const weekend = new Set(data?.weekend_days ?? ['friday']);
    const monthLabel = cursor.toLocaleString(undefined, { month: 'long', year: 'numeric' });

    const shift = (months: number) =>
        setCursor(new Date(cursor.getFullYear(), cursor.getMonth() + months, 1));

    return (
        <div className="space-y-4">
            <Card>
                <div className="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                    <div>
                        <h3 className="text-[15px] font-semibold text-fg">{monthLabel}</h3>
                        <p className="text-[12.5px] text-muted">
                            Holidays, exam dates and events for this branch. Weekend:{' '}
                            {[...weekend].map((d) => d[0].toUpperCase() + d.slice(1)).join(', ') || 'none set'}.
                        </p>
                    </div>
                    <div className="flex items-center gap-1.5">
                        <button onClick={() => shift(-1)} aria-label="Previous month" className="rounded-lg border border-border-strong p-1.5 text-muted hover:text-fg">
                            <ChevronLeft size={16} />
                        </button>
                        <button onClick={() => setCursor(new Date(today.getFullYear(), today.getMonth(), 1))} className="rounded-lg border border-border-strong px-2.5 py-1.5 text-[12.5px] font-medium text-muted hover:text-fg">
                            Today
                        </button>
                        <button onClick={() => shift(1)} aria-label="Next month" className="rounded-lg border border-border-strong p-1.5 text-muted hover:text-fg">
                            <ChevronRight size={16} />
                        </button>
                    </div>
                </div>

                {isLoading ? (
                    <div className="flex items-center justify-center gap-2 border-t border-border py-16 text-muted">
                        <Loader2 size={18} className="animate-spin" /> Loading…
                    </div>
                ) : (
                    <div className="overflow-x-auto border-t border-border p-3">
                        <div className="grid min-w-[680px] grid-cols-7 gap-1.5">
                            {WEEKDAY_LABELS.map((d, i) => (
                                <div key={d} className={cn(
                                    'pb-1 text-center text-[11px] font-semibold uppercase tracking-wide',
                                    weekend.has(WEEKDAYS[i]) ? 'text-rose-500' : 'text-faint',
                                )}>
                                    {d}
                                </div>
                            ))}

                            {Array.from({ length: leadingBlanks }, (_, i) => <div key={`blank-${i}`} />)}

                            {days.map((day) => {
                                const key = iso(day);
                                const entries = byDate.get(key) ?? [];
                                const isWeekend = weekend.has(WEEKDAYS[day.getDay()]);
                                const isToday = key === iso(today);

                                return (
                                    <div
                                        key={key}
                                        className={cn(
                                            'min-h-[86px] rounded-lg border p-1.5',
                                            isToday ? 'border-brand-500 bg-brand-50/40 dark:bg-brand-500/5' : 'border-border',
                                            isWeekend && !isToday && 'bg-surface-2/60',
                                        )}
                                    >
                                        <div className={cn(
                                            'tnum mb-1 text-[12px] font-semibold',
                                            isToday ? 'text-brand-700 dark:text-brand-300' : isWeekend ? 'text-rose-500' : 'text-muted',
                                        )}>
                                            {day.getDate()}
                                        </div>
                                        <div className="space-y-1">
                                            {entries.slice(0, 3).map((e, i) => (
                                                <Link
                                                    key={`${e.source}-${e.id}-${i}`}
                                                    to={e.link}
                                                    title={e.title}
                                                    className="flex items-center gap-1 truncate rounded px-1 py-0.5 text-[11px] text-fg hover:bg-surface-2"
                                                >
                                                    <span className={cn('h-1.5 w-1.5 shrink-0 rounded-full', sourceStyle[e.source].dot)} />
                                                    <span className="truncate">{e.title}</span>
                                                </Link>
                                            ))}
                                            {entries.length > 3 && (
                                                <div className="px-1 text-[10.5px] text-faint">+{entries.length - 3} more</div>
                                            )}
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                )}
            </Card>

            <Card>
                <div className="px-5 py-4">
                    <h3 className="text-[15px] font-semibold text-fg">This month</h3>
                </div>
                <div className="border-t border-border">
                    {(data?.entries ?? []).length === 0 ? (
                        <div className="flex flex-col items-center justify-center gap-2 py-12 text-center">
                            <div className="grid h-11 w-11 place-items-center rounded-2xl bg-surface-2 text-faint"><CalendarDays size={20} /></div>
                            <p className="text-[13.5px] text-muted">Nothing scheduled this month.</p>
                        </div>
                    ) : (
                        (data?.entries ?? []).map((e, i) => (
                            <Link
                                key={`${e.source}-${e.id}-${i}`}
                                to={e.link}
                                className="flex items-center gap-3 border-b border-border px-5 py-2.5 last:border-0 hover:bg-surface-2/50"
                            >
                                <span className="tnum w-24 shrink-0 text-[12.5px] text-muted">{e.start}</span>
                                <Badge tone={sourceStyle[e.source].tone}>{sourceStyle[e.source].label}</Badge>
                                <span className="min-w-0 flex-1 truncate text-[13.5px] text-fg">{e.title}</span>
                                {e.subject_count != null && (
                                    <span className="shrink-0 text-[12px] text-faint">{e.subject_count} subject(s)</span>
                                )}
                            </Link>
                        ))
                    )}
                </div>
            </Card>
        </div>
    );
}
