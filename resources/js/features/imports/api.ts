import { api } from '@/lib/api';

/**
 * A queued bulk import — students, teachers or staff.
 *
 * These used to run inside the request, capped at 100 rows (students) or 500 (employees). The
 * module endpoint that starts one returns this batch; progress is polled from here and the
 * rejected rows come back as a CSV the operator can fix and resend.
 */
export interface ImportBatch {
    id: number;
    type: 'students' | 'teachers' | 'staff';
    status: 'queued' | 'processing' | 'completed' | 'failed';
    total_rows: number;
    processed_rows: number;
    error_message: string | null;
    completed_at: string | null;
    summary: { total: number; created_count: number; failed_count: number };
    failed: Array<{ index?: number; line?: number; student_uid?: string; employee_uid?: string; errors: string[] }>;
}

export function isFinished(batch: ImportBatch | undefined): boolean {
    return batch?.status === 'completed' || batch?.status === 'failed';
}

/** Percentage complete, for a progress bar. Guards against a zero-row batch. */
export function progressPercent(batch: ImportBatch | undefined): number {
    if (!batch || batch.total_rows === 0) return 0;
    if (isFinished(batch)) return 100;
    return Math.min(99, Math.round((batch.processed_rows / batch.total_rows) * 100));
}

export async function getImportBatch(id: number): Promise<ImportBatch> {
    const { data } = await api.get(`/api/v1/imports/${id}`);
    return data.data as ImportBatch;
}

export function importErrorsUrl(id: number): string {
    return `/api/v1/imports/${id}/errors`;
}
