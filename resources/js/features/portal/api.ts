import { api } from '@/lib/api';
import type { Provider } from '@/features/payments/api';

/**
 * Portal client. Every call carries `student_id` so a guardian with more than one child can
 * switch — the server validates it against that login's own links and 403s otherwise, so this is
 * a convenience for the UI, never the thing that grants access.
 */

export interface LinkedStudent {
    student_id: number;
    name: string | null;
    student_uid: string | null;
    relation: string;
    active: boolean;
}

export interface PortalProfile {
    student: {
        id: number;
        name: string;
        name_bn: string | null;
        student_uid: string;
        photo_path: string | null;
        sex: string | null;
        dob: string | null;
        blood_group: string | null;
        fathers_name: string | null;
        mothers_name: string | null;
        mobile: string | null;
        present_address: string | null;
        status: string;
    };
    enrollment: {
        academic_year: string | null;
        class_config_id: number;
        class_label: string | null;
        group: string | null;
        roll: string | null;
    } | null;
    guardians: { name: string; relationship: string | null; mobile: string | null; is_emergency_contact: boolean }[];
    branch: { name: string | null };
    linked_students: LinkedStudent[];
}

export interface PortalResult {
    exam_id: number;
    exam_name: string | null;
    class_label: string | null;
    total_marks: number;
    total_obtained: number;
    gpa: number;
    is_pass: boolean;
    failed_subjects_count: number;
    class_position: number | null;
    section_position: number | null;
    published_at: string | null;
}

export interface PortalResultDetail {
    exam_name: string | null;
    gpa: number;
    is_pass: boolean;
    total_marks: number;
    total_obtained: number;
    class_position: number | null;
    subjects: {
        subject: string | null;
        total_marks: number;
        obtained_marks: number;
        grade: string | null;
        grade_point: number;
        is_pass: boolean;
        is_absent: boolean;
    }[];
}

export interface PortalAttendance {
    from: string;
    to: string;
    summary: {
        present: number; late: number; absent: number; leave: number;
        marked_days: number; percentage: number | null;
    };
    days: { date: string; status: string; in_time: string | null; remarks: string | null }[];
    holidays: { date: string; title: string }[];
}

export interface PortalDue {
    student_fee_id: number;
    fee_head_name: string | null;
    fee_sub_head_name: string;
    due_date: string | null;
    is_overdue: boolean;
    projected_fine: number;
    due_amount: number;
    status: string;
}

export interface PortalDues {
    dues: PortalDue[];
    total_due: number;
    providers: { provider: Provider; simulated: boolean }[];
}

export interface PortalReceipt {
    id: number;
    receipt_no: string;
    collected_at: string;
    total_amount: number;
    payment_method: string;
    items: { fee_sub_head_name: string | null; amount: number; fine_paid: number }[];
}

export interface PortalPayment {
    reference: string;
    provider: Provider;
    amount: number;
    status: string;
    receipt_no: string | null;
    created_at: string;
}

export interface PortalNotice {
    id: number;
    title: string;
    slug: string;
    body: string | null;
    notice_date: string | null;
    is_important: boolean;
    published_at: string | null;
}

export interface PortalRoutine {
    class_label: string | null;
    periods: { id: number; name: string; start_time: string | null; end_time: string | null }[];
    entries: { day_of_week: number; period_id: number; subject: string | null; teacher: string | null; room: string | null }[];
    exams: { exam: string | null; subject: string | null; date: string | null; start_time: string | null; end_time: string | null }[];
}

export interface PortalCalendarEntry {
    source: 'holiday' | 'exam' | 'event';
    id: number;
    title: string;
    start: string;
    end: string;
    kind: string | null;
}

const base = '/api/v1/portal';

/** The student a portal screen is looking at, when it isn't the default one. */
function scope(studentId?: number) {
    return studentId ? { student_id: studentId } : undefined;
}

export async function getProfile(studentId?: number): Promise<PortalProfile> {
    const { data } = await api.get(`${base}/profile`, { params: scope(studentId) });
    return data.data as PortalProfile;
}

export async function listResults(studentId?: number): Promise<PortalResult[]> {
    const { data } = await api.get(`${base}/results`, { params: scope(studentId) });
    return data.data as PortalResult[];
}

export async function getResult(examId: number, studentId?: number): Promise<PortalResultDetail> {
    const { data } = await api.get(`${base}/results/${examId}`, { params: scope(studentId) });
    return data.data as PortalResultDetail;
}

export async function getAttendance(params: { from?: string; to?: string; studentId?: number }): Promise<PortalAttendance> {
    const { data } = await api.get(`${base}/attendance`, {
        params: { from: params.from, to: params.to, ...scope(params.studentId) },
    });
    return data.data as PortalAttendance;
}

export async function getDues(studentId?: number): Promise<PortalDues> {
    const { data } = await api.get(`${base}/fees/dues`, { params: scope(studentId) });
    return data.data as PortalDues;
}

export async function listReceipts(studentId?: number): Promise<PortalReceipt[]> {
    const { data } = await api.get(`${base}/fees/collections`, { params: scope(studentId) });
    return data.data as PortalReceipt[];
}

export async function listPayments(studentId?: number): Promise<PortalPayment[]> {
    const { data } = await api.get(`${base}/fees/payments`, { params: scope(studentId) });
    return data.data as PortalPayment[];
}

export async function payDues(payload: {
    provider: Provider;
    items: { student_fee_id: number; amount: number }[];
    studentId?: number;
}): Promise<{ reference: string; amount: number; redirect_url: string }> {
    const { data } = await api.post(`${base}/fees/pay`, {
        provider: payload.provider,
        items: payload.items,
        ...scope(payload.studentId),
    });
    return data.data;
}

export async function listNotices(studentId?: number): Promise<PortalNotice[]> {
    const { data } = await api.get(`${base}/notices`, { params: scope(studentId) });
    return data.data as PortalNotice[];
}

export async function getRoutine(studentId?: number): Promise<PortalRoutine> {
    const { data } = await api.get(`${base}/routine`, { params: scope(studentId) });
    return data.data as PortalRoutine;
}

export async function getCalendar(from: string, to: string, studentId?: number): Promise<{
    from: string; to: string; weekend_days: string[]; entries: PortalCalendarEntry[];
}> {
    const { data } = await api.get(`${base}/calendar`, { params: { from, to, ...scope(studentId) } });
    return data.data;
}

export const DAY_NAMES = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

/** A family's request for their child to be away, and the school's decision on it. */
export interface LeaveRequest {
    id: number;
    from_date: string;
    to_date: string;
    reason: string;
    status: 'pending' | 'approved' | 'rejected';
    decision_note: string | null;
    decided_at: string | null;
}

export async function listLeaveRequests(): Promise<LeaveRequest[]> {
    const { data } = await api.get('/api/v1/portal/leave-requests');
    return data.data as LeaveRequest[];
}

export async function createLeaveRequest(payload: {
    from_date: string;
    to_date: string;
    reason: string;
}): Promise<LeaveRequest> {
    const { data } = await api.post('/api/v1/portal/leave-requests', payload);
    return data.data as LeaveRequest;
}

export async function withdrawLeaveRequest(id: number): Promise<void> {
    await api.delete(`/api/v1/portal/leave-requests/${id}`);
}
