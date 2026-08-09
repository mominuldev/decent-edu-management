import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { AlertTriangle, Inbox, Loader2, RefreshCw } from 'lucide-react';
import { Badge, Button, Card, type Tone } from '@/components/ui';
import { Modal } from '@/components/Modal';
import { useToast } from '@/components/Toast';
import { toApiError } from '@/lib/api';
import {
    getIntent, listIntents, PROVIDER_LABELS, resettle,
    type IntentStatus, type PaymentIntent,
} from './api';

const statusTone: Record<IntentStatus, Tone> = {
    pending: 'neutral',
    processing: 'sky',
    succeeded: 'success',
    failed: 'danger',
    cancelled: 'warning',
};

const selectClass =
    'rounded-xl border border-border-strong bg-surface px-3.5 py-2.5 text-[14px] text-fg outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-500/25';

export function PaymentsPanel() {
    const qc = useQueryClient();
    const { showToast } = useToast();
    const [onlyUnreconciled, setOnlyUnreconciled] = useState(false);
    const [status, setStatus] = useState('');
    const [viewing, setViewing] = useState<number | null>(null);

    const { data, isLoading } = useQuery({
        queryKey: ['payment-intents', onlyUnreconciled, status],
        queryFn: () => listIntents({
            unreconciled: onlyUnreconciled ? 1 : undefined,
            status: status || undefined,
        }),
    });

    const { data: detail } = useQuery({
        queryKey: ['payment-intent', viewing],
        queryFn: () => getIntent(viewing!),
        enabled: !!viewing,
    });

    const retry = useMutation({
        mutationFn: (id: number) => resettle(id),
        onSuccess: ({ intent, message }) => {
            showToast(message, intent.reconciled ? 'success' : 'warning');
            qc.invalidateQueries({ queryKey: ['payment-intents'] });
        },
        onError: (e) => showToast(toApiError(e).message, 'error'),
    });

    const rows = data?.data ?? [];
    const needsAttention = data?.meta?.unreconciled_count ?? 0;

    return (
        <Card>
            <div className="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                <div>
                    <h3 className="text-[15px] font-semibold text-fg">Online payments</h3>
                    <p className="text-[12.5px] text-muted">
                        Every attempt to pay through a gateway, and whether it became a receipt
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <select value={status} onChange={(e) => setStatus(e.target.value)} className={selectClass}>
                        <option value="">All statuses</option>
                        <option value="processing">Processing</option>
                        <option value="succeeded">Succeeded</option>
                        <option value="failed">Failed</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                    <Button
                        variant={onlyUnreconciled ? 'primary' : 'outline'}
                        onClick={() => setOnlyUnreconciled((v) => !v)}
                    >
                        <AlertTriangle size={15} />
                        Needs reconciling{needsAttention > 0 && ` (${needsAttention})`}
                    </Button>
                </div>
            </div>

            {/* The one state that costs money if ignored: the payer was charged and no receipt exists. */}
            {needsAttention > 0 && !onlyUnreconciled && (
                <div className="mx-5 mb-4 flex items-start gap-2.5 rounded-xl bg-amber-50 px-4 py-3 text-[13px] text-amber-900 ring-1 ring-inset ring-amber-200 dark:bg-amber-500/10 dark:text-amber-200 dark:ring-amber-500/25">
                    <AlertTriangle size={16} className="mt-0.5 shrink-0" />
                    <span>
                        {needsAttention} payment{needsAttention === 1 ? '' : 's'} arrived without producing a receipt.
                        The money has left the payer — these need a person.
                    </span>
                </div>
            )}

            <div className="overflow-x-auto border-t border-border">
                {isLoading ? (
                    <div className="flex items-center justify-center gap-2 py-16 text-muted">
                        <Loader2 size={18} className="animate-spin" /> Loading…
                    </div>
                ) : rows.length === 0 ? (
                    <div className="flex flex-col items-center justify-center gap-2 py-16 text-center">
                        <div className="grid h-12 w-12 place-items-center rounded-2xl bg-surface-2 text-faint"><Inbox size={22} /></div>
                        <p className="text-[14px] font-medium text-fg">Nothing here</p>
                        <p className="text-[13px] text-muted">
                            {onlyUnreconciled ? 'Every payment has a receipt.' : 'No online payments yet.'}
                        </p>
                    </div>
                ) : (
                    <table className="w-full min-w-[820px] text-left text-[13.5px]">
                        <thead>
                            <tr className="border-b border-border text-[11px] uppercase tracking-wide text-faint">
                                <th className="px-5 py-2.5 font-semibold">Reference</th>
                                <th className="px-5 py-2.5 font-semibold">Student</th>
                                <th className="px-5 py-2.5 font-semibold">Provider</th>
                                <th className="px-5 py-2.5 font-semibold">Amount</th>
                                <th className="px-5 py-2.5 font-semibold">Status</th>
                                <th className="px-5 py-2.5 font-semibold">Receipt</th>
                                <th className="px-5 py-2.5 font-semibold">Started</th>
                                <th className="px-5 py-2.5" />
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((r: PaymentIntent) => (
                                <tr
                                    key={r.id}
                                    onClick={() => setViewing(r.id)}
                                    className="cursor-pointer border-b border-border last:border-0 hover:bg-surface-2/50"
                                >
                                    <td className="px-5 py-3 font-mono text-[12px] font-medium text-fg">{r.reference}</td>
                                    <td className="px-5 py-3 text-muted">{r.student_name ?? '—'}</td>
                                    <td className="px-5 py-3 text-muted">{PROVIDER_LABELS[r.provider]}</td>
                                    <td className="tnum px-5 py-3 font-medium text-fg">{r.amount.toFixed(2)}</td>
                                    <td className="px-5 py-3">
                                        <Badge tone={statusTone[r.status]} size="sm">{r.status}</Badge>
                                    </td>
                                    <td className="px-5 py-3">
                                        {r.receipt_no ? (
                                            <span className="font-medium text-fg">{r.receipt_no}</span>
                                        ) : r.status === 'succeeded' ? (
                                            <Badge tone="danger" size="sm">Missing</Badge>
                                        ) : (
                                            <span className="text-faint">—</span>
                                        )}
                                    </td>
                                    <td className="px-5 py-3 text-muted">{new Date(r.created_at).toLocaleString()}</td>
                                    <td className="px-5 py-3 text-right">
                                        {r.status === 'succeeded' && !r.reconciled && (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                disabled={retry.isPending}
                                                onClick={(e) => { e.stopPropagation(); retry.mutate(r.id); }}
                                            >
                                                <RefreshCw size={13} /> Settle
                                            </Button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </div>

            <Modal open={!!viewing} onClose={() => setViewing(null)} title={detail?.reference ?? 'Payment'}>
                {!detail ? (
                    <div className="flex items-center justify-center py-8"><Loader2 size={18} className="animate-spin" /></div>
                ) : (
                    <div className="space-y-3 text-[13.5px]">
                        <Row label="Student" value={detail.student_name ?? '—'} />
                        <Row label="Provider" value={PROVIDER_LABELS[detail.provider]} />
                        <Row label="Provider reference" value={detail.provider_ref ?? '—'} />
                        <Row label="Amount" value={detail.amount.toFixed(2)} />
                        <Row label="Status" value={detail.status} />
                        <Row label="Receipt" value={detail.receipt_no ?? 'Not created'} />
                        {detail.paid_at && <Row label="Paid at" value={new Date(detail.paid_at).toLocaleString()} />}
                        {detail.failure_reason && (
                            <div className="rounded-xl bg-rose-50 px-3.5 py-2.5 text-[13px] text-rose-800 ring-1 ring-inset ring-rose-200 dark:bg-rose-500/10 dark:text-rose-200 dark:ring-rose-500/25">
                                {detail.failure_reason}
                            </div>
                        )}
                        <div className="border-t border-border pt-3">
                            <div className="mb-1.5 text-[11px] font-semibold uppercase tracking-wide text-faint">Covering</div>
                            {detail.items.map((i, idx) => (
                                <div key={idx} className="flex justify-between py-1">
                                    <span className="text-muted">Fee #{i.student_fee_id}</span>
                                    <span className="tnum font-medium text-fg">{Number(i.amount).toFixed(2)}</span>
                                </div>
                            ))}
                        </div>
                    </div>
                )}
            </Modal>
        </Card>
    );
}

function Row({ label, value }: { label: string; value: string }) {
    return (
        <div className="flex justify-between gap-4 text-muted">
            <span>{label}</span>
            <span className="truncate font-medium text-fg">{value}</span>
        </div>
    );
}
