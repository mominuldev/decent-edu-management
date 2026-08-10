import { useMemo, useState } from 'react';
import { useMutation, useQuery } from '@tanstack/react-query';
import { AlertTriangle, CreditCard, Loader2, Receipt } from 'lucide-react';
import { Badge, Button, Card } from '@/components/ui';
import { useToast } from '@/components/Toast';
import { toApiError } from '@/lib/api';
import { formatDate } from '@/lib/format';
import { PROVIDER_LABELS, type Provider } from '@/features/payments/api';
import { getDues, listPayments, listReceipts, payDues, type PortalDue } from './api';
import { useActiveStudent } from './useActiveStudent';

export default function PortalFeesPage() {
    const [studentId] = useActiveStudent();
    const { showToast } = useToast();

    const { data: dues, isLoading } = useQuery({ queryKey: ['portal-dues', studentId], queryFn: () => getDues(studentId) });
    const { data: receipts = [] } = useQuery({ queryKey: ['portal-receipts', studentId], queryFn: () => listReceipts(studentId) });
    const { data: payments = [] } = useQuery({ queryKey: ['portal-payments', studentId], queryFn: () => listPayments(studentId) });

    const [selected, setSelected] = useState<Set<number>>(new Set());
    const [provider, setProvider] = useState<Provider | ''>('');

    const rows = dues?.dues ?? [];
    const providers = dues?.providers ?? [];

    const total = useMemo(
        () => rows.filter((d) => selected.has(d.student_fee_id)).reduce((sum, d) => sum + d.due_amount, 0),
        [rows, selected],
    );

    function toggle(id: number) {
        setSelected((prev) => {
            const next = new Set(prev);
            if (next.has(id)) next.delete(id);
            else next.add(id);
            return next;
        });
    }

    const pay = useMutation({
        mutationFn: () => payDues({
            provider: (provider || providers[0]?.provider) as Provider,
            items: rows.filter((d) => selected.has(d.student_fee_id))
                .map((d) => ({ student_fee_id: d.student_fee_id, amount: d.due_amount })),
            studentId,
        }),
        // The gateway owns the next step, so hand the browser over rather than staying here.
        onSuccess: ({ redirect_url }) => { window.location.href = redirect_url; },
        onError: (e) => showToast(toApiError(e).message, 'error'),
    });

    const canPay = selected.size > 0 && providers.length > 0 && !pay.isPending;

    return (
        <div className="space-y-5">
            <Card>
                <div className="flex flex-wrap items-end justify-between gap-3 px-5 py-4">
                    <div>
                        <h1 className="text-[16px] font-semibold text-fg">Fees due</h1>
                        <p className="text-[12.5px] text-muted">Choose what to pay — part payments are allowed</p>
                    </div>
                    <div className="text-right">
                        <div className="text-[11px] font-semibold uppercase tracking-wide text-faint">Total outstanding</div>
                        <div className="tnum text-[22px] font-bold text-fg">৳{(dues?.total_due ?? 0).toFixed(2)}</div>
                    </div>
                </div>

                <div className="border-t border-border">
                    {isLoading ? (
                        <div className="flex items-center justify-center gap-2 py-14 text-muted">
                            <Loader2 size={18} className="animate-spin" /> Loading…
                        </div>
                    ) : rows.length === 0 ? (
                        <p className="py-14 text-center text-[14px] font-medium text-fg">Nothing outstanding. All paid up.</p>
                    ) : (
                        <>
                            <ul className="divide-y divide-border">
                                {rows.map((d: PortalDue) => (
                                    <li key={d.student_fee_id}>
                                        <label className="flex cursor-pointer items-center gap-3 px-5 py-3.5 hover:bg-surface-2/50">
                                            <input
                                                type="checkbox"
                                                checked={selected.has(d.student_fee_id)}
                                                onChange={() => toggle(d.student_fee_id)}
                                                className="h-4 w-4 shrink-0 rounded border-border-strong text-brand-600 focus:ring-brand-500/25"
                                            />
                                            <div className="min-w-0 flex-1">
                                                <div className="truncate text-[13.5px] font-medium text-fg">
                                                    {d.fee_sub_head_name}
                                                    {d.fee_head_name && <span className="text-muted"> · {d.fee_head_name}</span>}
                                                </div>
                                                <div className="mt-0.5 flex flex-wrap items-center gap-2 text-[12px] text-faint">
                                                    {d.due_date && <span>Due {formatDate(d.due_date)}</span>}
                                                    {d.is_overdue && <Badge tone="danger" size="sm">Overdue</Badge>}
                                                    {d.projected_fine > 0 && <span>Includes ৳{d.projected_fine.toFixed(2)} fine</span>}
                                                </div>
                                            </div>
                                            <div className="tnum shrink-0 text-[15px] font-semibold text-fg">
                                                ৳{d.due_amount.toFixed(2)}
                                            </div>
                                        </label>
                                    </li>
                                ))}
                            </ul>

                            <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border px-5 py-4">
                                {providers.length === 0 ? (
                                    <p className="flex items-center gap-2 text-[13px] text-muted">
                                        <AlertTriangle size={15} className="text-amber-600 dark:text-amber-400" />
                                        Online payment isn’t switched on for this school yet — pay at the office.
                                    </p>
                                ) : (
                                    <>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <select
                                                value={provider || providers[0].provider}
                                                onChange={(e) => setProvider(e.target.value as Provider)}
                                                className="min-w-[160px] rounded-xl border border-border-strong bg-surface px-3 py-2 text-[13.5px] text-fg outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-500/25"
                                            >
                                                {providers.map((p) => (
                                                    <option key={p.provider} value={p.provider}>{PROVIDER_LABELS[p.provider]}</option>
                                                ))}
                                            </select>
                                            {providers.some((p) => p.simulated) && <Badge tone="warning">Test mode</Badge>}
                                        </div>

                                        <div className="flex items-center gap-3">
                                            <span className="tnum text-[14px] text-muted">
                                                Paying <strong className="font-semibold text-fg">৳{total.toFixed(2)}</strong>
                                            </span>
                                            <Button disabled={!canPay} onClick={() => pay.mutate()}>
                                                {pay.isPending ? <Loader2 size={15} className="animate-spin" /> : <CreditCard size={15} />}
                                                Pay now
                                            </Button>
                                        </div>
                                    </>
                                )}
                            </div>
                        </>
                    )}
                </div>
            </Card>

            {payments.length > 0 && (
                <Card>
                    <div className="px-5 pb-1 pt-5">
                        <h2 className="text-[15px] font-semibold text-fg">Online payments</h2>
                    </div>
                    <div className="overflow-x-auto px-5 pb-5 pt-3">
                        <table className="w-full min-w-[520px] text-left text-[13.5px]">
                            <tbody>
                                {payments.map((p) => (
                                    <tr key={p.reference} className="border-b border-border last:border-0">
                                        <td className="py-2.5 font-mono text-[12px] text-muted">{p.reference}</td>
                                        <td className="py-2.5 text-muted">{PROVIDER_LABELS[p.provider]}</td>
                                        <td className="tnum py-2.5 font-medium text-fg">৳{p.amount.toFixed(2)}</td>
                                        <td className="py-2.5">
                                            <Badge tone={p.status === 'succeeded' ? 'success' : p.status === 'failed' ? 'danger' : 'sky'} size="sm">
                                                {p.status}
                                            </Badge>
                                        </td>
                                        <td className="py-2.5 text-muted">{p.receipt_no ?? ''}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </Card>
            )}

            <Card>
                <div className="px-5 pb-1 pt-5">
                    <h2 className="flex items-center gap-2 text-[15px] font-semibold text-fg">
                        <Receipt size={16} className="text-muted" /> Receipts
                    </h2>
                </div>
                <div className="px-5 pb-5 pt-3">
                    {receipts.length === 0 ? (
                        <p className="py-6 text-center text-[13.5px] text-muted">No payments recorded yet.</p>
                    ) : (
                        <ul className="divide-y divide-border">
                            {receipts.map((r) => (
                                <li key={r.id} className="py-3">
                                    <div className="flex items-center justify-between gap-3">
                                        <div className="min-w-0">
                                            <div className="text-[13.5px] font-medium text-fg">{r.receipt_no}</div>
                                            <div className="text-[12px] text-faint">
                                                {new Date(r.collected_at).toLocaleDateString()} · {r.payment_method.replace('_', ' ')}
                                            </div>
                                        </div>
                                        <div className="tnum shrink-0 text-[14px] font-semibold text-fg">৳{r.total_amount.toFixed(2)}</div>
                                    </div>
                                    <div className="mt-1 text-[12px] text-muted">
                                        {r.items.map((i) => i.fee_sub_head_name).filter(Boolean).join(', ')}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            </Card>
        </div>
    );
}
