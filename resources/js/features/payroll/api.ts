import { api } from '@/lib/api';

export type RunStatus = 'draft' | 'approved' | 'paid';
export type AdjustmentType = 'bonus' | 'allowance' | 'deduction' | 'advance';

export interface PayrollRun {
    id: number;
    year: number;
    month: number;
    period_label: string;
    status: RunStatus;
    employee_count: number;
    total_gross: number;
    total_deductions: number;
    total_net: number;
    approved_at: string | null;
    paid_at: string | null;
    created_at: string;
    /** Present only on the response to a generate call. */
    added?: number;
    skipped?: number;
}

export interface PayrollLine {
    label: string;
    amount: number;
    type: AdjustmentType;
    adjustment_id: number;
}

export interface PayrollItem {
    id: number;
    employee_id: number;
    employee_name: string | null;
    employee_uid: string | null;
    employee_type: 'teacher' | 'staff' | null;
    designation: string | null;
    basic_salary: number;
    allowance_total: number;
    deduction_total: number;
    gross_salary: number;
    net_salary: number;
    allowances: PayrollLine[];
    deductions: PayrollLine[];
}

export interface PayrollRunDetail extends PayrollRun {
    voucher_no: string | null;
    items: PayrollItem[];
}

export interface PayrollAdjustment {
    id: number;
    employee_id: number;
    employee_name: string | null;
    employee_uid: string | null;
    year: number;
    month: number;
    type: AdjustmentType;
    label: string;
    amount: number;
    is_credit: boolean;
    note: string | null;
    applied_run_id: number | null;
    created_at: string;
}

interface Paginated<T> {
    data: T[];
    meta: { pagination: { total: number; per_page: number; current_page: number; last_page: number } };
}

const base = '/api/v1/payroll';

export async function listRuns(params?: { year?: number; status?: string; page?: number }): Promise<Paginated<PayrollRun>> {
    const { data } = await api.get(`${base}/runs`, { params });
    return data as Paginated<PayrollRun>;
}

export async function getRun(id: number): Promise<PayrollRunDetail> {
    const { data } = await api.get(`${base}/runs/${id}`);
    return data.data as PayrollRunDetail;
}

export async function generateRun(year: number, month: number): Promise<PayrollRun> {
    const { data } = await api.post(`${base}/runs/generate`, { year, month });
    return data.data as PayrollRun;
}

export async function approveRun(id: number): Promise<PayrollRun> {
    const { data } = await api.post(`${base}/runs/${id}/approve`);
    return data.data as PayrollRun;
}

export async function markRunPaid(id: number): Promise<PayrollRun> {
    const { data } = await api.post(`${base}/runs/${id}/mark-paid`);
    return data.data as PayrollRun;
}

export async function deleteRun(id: number): Promise<void> {
    await api.delete(`${base}/runs/${id}`);
}

export async function listAdjustments(params?: {
    employee_id?: number; year?: number; month?: number; type?: string; page?: number;
}): Promise<Paginated<PayrollAdjustment>> {
    const { data } = await api.get(`${base}/adjustments`, { params });
    return data as Paginated<PayrollAdjustment>;
}

export async function createAdjustment(payload: {
    employee_id: number; year: number; month: number;
    type: AdjustmentType; label: string; amount: number; note?: string;
}): Promise<PayrollAdjustment> {
    const { data } = await api.post(`${base}/adjustments`, payload);
    return data.data as PayrollAdjustment;
}

export async function deleteAdjustment(id: number): Promise<void> {
    await api.delete(`${base}/adjustments/${id}`);
}

export const ADJUSTMENT_TYPES: { value: AdjustmentType; label: string; credit: boolean }[] = [
    { value: 'bonus', label: 'Bonus', credit: true },
    { value: 'allowance', label: 'Allowance', credit: true },
    { value: 'deduction', label: 'Deduction', credit: false },
    { value: 'advance', label: 'Advance', credit: false },
];

export const MONTHS = [
    'January', 'February', 'March', 'April', 'May', 'June',
    'July', 'August', 'September', 'October', 'November', 'December',
];
