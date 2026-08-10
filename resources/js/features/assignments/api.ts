import { api } from '@/lib/api';

export interface Assignment {
    id: number;
    title: string;
    description: string | null;
    due_at: string | null;
    status: 'draft' | 'published';
    published_at: string | null;
    class_config_id: number;
    class: string | null;
    subject_id: number;
    subject: string | null;
    teacher: string | null;
    attachment_asset_id: number | null;
    submitted_count: number | null;
}

export interface AssignmentSubmission {
    id: number;
    student_id: number;
    student: string | null;
    student_uid: string | null;
    status: 'pending' | 'submitted' | 'marked';
    submitted_at: string | null;
    marks: string | null;
    remarks: string | null;
}

export interface AssignmentPayload {
    class_config_id: number;
    subject_id: number;
    title: string;
    description?: string | null;
    due_at: string;
    attachment_asset_id?: number | null;
    status?: 'draft' | 'published';
}

const base = '/api/v1/assignments';

/** `mine` is resolved server-side from the session — there is no employee id to pass. */
export async function listAssignments(params?: {
    class_config_id?: number;
    subject_id?: number;
    status?: string;
    mine?: boolean;
}): Promise<Assignment[]> {
    const { data } = await api.get(base, { params });
    return data.data as Assignment[];
}

export async function getAssignment(id: number): Promise<Assignment & { submissions: AssignmentSubmission[] }> {
    const { data } = await api.get(`${base}/${id}`);
    return data.data;
}

export async function createAssignment(payload: AssignmentPayload): Promise<Assignment> {
    const { data } = await api.post(base, payload);
    return data.data as Assignment;
}

export async function updateAssignment(id: number, payload: AssignmentPayload): Promise<Assignment> {
    const { data } = await api.patch(`${base}/${id}`, payload);
    return data.data as Assignment;
}

export async function deleteAssignment(id: number): Promise<void> {
    await api.delete(`${base}/${id}`);
}

export async function recordSubmissions(
    id: number,
    entries: Array<{ student_id: number; status: string; marks?: number | null; remarks?: string | null }>,
): Promise<void> {
    await api.post(`${base}/${id}/submissions`, { entries });
}

/** The family-facing shape. One submission — this student's — never the class's. */
export interface PortalAssignment {
    id: number;
    title: string;
    description: string | null;
    subject: string | null;
    teacher: string | null;
    due_at: string | null;
    is_overdue: boolean;
    attachment_asset_id: number | null;
    submission: {
        status: 'pending' | 'submitted' | 'marked';
        submitted_at: string | null;
        marks: string | null;
        remarks: string | null;
    };
}

export async function portalAssignments(upcoming = false): Promise<PortalAssignment[]> {
    const { data } = await api.get('/api/v1/portal/assignments', { params: upcoming ? { upcoming: 1 } : undefined });
    return data.data as PortalAssignment[];
}
