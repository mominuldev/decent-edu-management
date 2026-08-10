import { api } from '@/lib/api';

export type AttentionSeverity = 'critical' | 'warning' | 'info';

export interface AttentionItem {
    key: string;
    severity: AttentionSeverity;
    title: string;
    detail: string;
    count: number;
    /** In-app route that clears this item. */
    link: string;
}

/** One marked school day. Days nobody marked are absent from the series, not zeroed. */
export interface AttendanceTrendPoint {
    date: string;
    present: number;
    absent: number;
}

export interface CollectionMonth {
    /** `YYYY-MM`. */
    month: string;
    amount: number;
}

export interface EnrollmentByClass {
    class: string;
    boys: number;
    girls: number;
    other: number;
}

export interface DashboardNotice {
    id: number;
    title: string;
    is_important: boolean;
    published_at: string | null;
}

export interface UpcomingExam {
    id: number;
    exam: string;
    subject: string;
    date: string | null;
    room: string | null;
}

export interface RecentAdmission {
    id: number;
    name: string;
    status: string;
    applied_on: string | null;
}

export interface DashboardSummary {
    total_students: number;
    present_today: number;
    absent_today: number;
    collection_today: number;
    outstanding_dues: number;
    attendance_trend: AttendanceTrendPoint[];
    collection_by_month: CollectionMonth[];
    enrollment_by_class: EnrollmentByClass[];
    notices: DashboardNotice[];
    upcoming_exams: UpcomingExam[];
    recent_admissions: RecentAdmission[];
    attention: AttentionItem[];
}

export async function dashboardSummary(): Promise<DashboardSummary> {
    const { data } = await api.get('/api/v1/dashboard');
    return data.data as DashboardSummary;
}
