import { api } from '@/lib/api';

export type CalendarSource = 'holiday' | 'exam' | 'event';

export interface CalendarEntry {
    source: CalendarSource;
    id: number;
    title: string;
    title_bn: string | null;
    start: string;
    end: string;
    kind: string;
    subject_count?: number;
    link: string;
}

export interface CalendarFeed {
    from: string;
    to: string;
    weekend_days: string[];
    entries: CalendarEntry[];
}

export async function getCalendar(from: string, to: string): Promise<CalendarFeed> {
    const { data } = await api.get('/api/v1/academic/calendar', { params: { from, to } });
    return data.data as CalendarFeed;
}
