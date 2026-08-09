import { api } from '@/lib/api';

export type Provider = 'bkash' | 'nagad' | 'sslcommerz';
export type IntentStatus = 'pending' | 'processing' | 'succeeded' | 'failed' | 'cancelled';

export const PROVIDER_LABELS: Record<Provider, string> = {
    bkash: 'bKash',
    nagad: 'Nagad',
    sslcommerz: 'SSLCommerz',
};

export interface PaymentIntent {
    id: number;
    reference: string;
    provider: Provider;
    provider_ref: string | null;
    student_id: number;
    student_name: string | null;
    student_uid: string | null;
    amount: number;
    status: IntentStatus;
    failure_reason: string | null;
    receipt_no: string | null;
    fee_collection_id: number | null;
    reconciled: boolean;
    paid_at: string | null;
    created_at: string;
    /** Only on the response that starts a payment. */
    redirect_url?: string;
}

export interface PaymentIntentDetail extends PaymentIntent {
    items: { student_fee_id: number; amount: number }[];
    payload: Record<string, unknown> | null;
}

export interface GatewayConfig {
    provider: Provider;
    is_enabled: boolean;
    mode: 'sandbox' | 'live';
    /** Credential keys this provider needs, in form order. Values are never returned. */
    fields: string[];
    configured_fields: string[];
    /** Sandbox with no credentials runs against the built-in simulator. */
    simulated: boolean;
}

interface Paginated<T> {
    data: T[];
    meta: {
        pagination: { total: number; per_page: number; current_page: number; last_page: number };
        unreconciled_count: number;
    };
}

const base = '/api/v1/payments';

export async function listIntents(params?: {
    unreconciled?: number; status?: string; provider?: string; student_id?: number; page?: number; per_page?: number;
}): Promise<Paginated<PaymentIntent>> {
    const { data } = await api.get(`${base}/intents`, { params });
    return data as Paginated<PaymentIntent>;
}

export async function getIntent(id: number): Promise<PaymentIntentDetail> {
    const { data } = await api.get(`${base}/intents/${id}`);
    return data.data as PaymentIntentDetail;
}

export async function startPayment(payload: {
    student_id: number; provider: Provider; items: { student_fee_id: number; amount: number }[];
}): Promise<PaymentIntent> {
    const { data } = await api.post(`${base}/intents`, payload);
    return data.data as PaymentIntent;
}

export async function resettle(id: number): Promise<{ intent: PaymentIntent; message: string }> {
    const { data } = await api.post(`${base}/intents/${id}/resettle`);
    return { intent: data.data as PaymentIntent, message: data.message as string };
}

export async function listGateways(): Promise<GatewayConfig[]> {
    const { data } = await api.get(`${base}/gateways`);
    return data.data as GatewayConfig[];
}

export async function saveGateway(provider: Provider, payload: {
    is_enabled: boolean; mode: 'sandbox' | 'live'; credentials?: Record<string, string>;
}): Promise<GatewayConfig> {
    const { data } = await api.put(`${base}/gateways/${provider}`, payload);
    return data.data as GatewayConfig;
}

/** Public, unauthenticated — the payer's return screen polls this. */
export async function paymentStatus(reference: string): Promise<{
    reference: string; provider: Provider; amount: number; status: IntentStatus; reconciled: boolean;
}> {
    const { data } = await api.get(`${base}/status/${reference}`);
    return data.data;
}

/**
 * Drives the built-in simulator's checkout page — the same public callback route a real provider
 * posts to, signed by the token carried in the redirect URL.
 */
export async function simulateOutcome(provider: Provider, reference: string, token: string, outcome: 'succeeded' | 'failed') {
    await api.post(`${base}/callback/${provider}`, { reference, token, outcome });
}

export function humanCredentialLabel(field: string): string {
    return field.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
}
