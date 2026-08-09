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

export interface DashboardSummary {
    total_students: number;
    present_today: number;
    absent_today: number;
    collection_today: number;
    attention: AttentionItem[];
}

export async function dashboardSummary(): Promise<DashboardSummary> {
    const { data } = await api.get('/api/v1/dashboard');
    return data.data as DashboardSummary;
}
